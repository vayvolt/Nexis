<?php

declare(strict_types=1);

namespace Nexis\Http\Controller\Api;

use Nexis\Api\ApiGuard;
use Nexis\Api\ApiSerializer;
use Nexis\Builder\SnapshotRepository;
use Nexis\Content\MenuItem;
use Nexis\Content\MenuRepository;
use Nexis\Content\Page;
use Nexis\Content\PageId;
use Nexis\Content\PageRepository;
use Nexis\Http\RequestInput;
use Nexis\Site\Site;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Read-only public API (`/api/v1/public`). No authentication, published content only.
 */
final class PublicApiController
{
    /** @var array<string, string> */
    private const MENU_HANDLES = ['primary' => 'Primary navigation', 'footer' => 'Footer'];

    public function __construct(
        private ApiGuard $guard,
        private PageRepository $pages,
        private SnapshotRepository $snapshots,
        private MenuRepository $menus,
    ) {
    }

    public function sitesCurrent(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->guard->site($request);
        if ($site instanceof ResponseInterface) {
            return $site;
        }

        return $this->guard->ok($request, ApiSerializer::site($site));
    }

    public function pagesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->guard->site($request);
        if ($site instanceof ResponseInterface) {
            return $site;
        }
        $locale = $this->locale($request, $site);
        if ($locale === null) {
            return $this->guard->invalid($request, 'api.error.locale_unknown');
        }

        $type = RequestInput::query($request, 'type');
        $pages = $type !== ''
            ? $this->pages->listPublishedByTypeForLocale($site->id, $locale, $type)
            : $this->pages->listPublishedForLocale($site->id, $locale);

        return $this->guard->okList(
            $request,
            array_map(static fn (Page $page): array => ApiSerializer::page($page), $pages),
            ['locale' => $locale, 'count' => count($pages)],
        );
    }

    /**
     * `GET /api/v1/public/pages/by-path?path=/team/jobs&locale=de` — avoids
     * matching multi-segment page paths in the route pattern.
     */
    public function pagesByPath(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->guard->site($request);
        if ($site instanceof ResponseInterface) {
            return $site;
        }
        $locale = $this->locale($request, $site);
        if ($locale === null) {
            return $this->guard->invalid($request, 'api.error.locale_unknown');
        }
        $path = RequestInput::query($request, 'path');
        if (trim($path) === '') {
            return $this->guard->invalid($request, 'api.error.path_required');
        }

        $page = $this->pages->findByPath($site->id, $locale, '/' . trim($path, '/'));
        if ($page === null || !$this->isPublic($page)) {
            return $this->guard->notFound($request, 'page.not_found');
        }

        return $this->guard->ok($request, $this->detail($page));
    }

    public function pagesShow(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->guard->site($request);
        if ($site instanceof ResponseInterface) {
            return $site;
        }
        $page = $this->findById($request, $site);
        if ($page === null || !$this->isPublic($page)) {
            return $this->guard->notFound($request, 'page.not_found');
        }

        return $this->guard->ok($request, $this->detail($page));
    }

    /**
     * Headless nav: same flat `items` shape as admin `GET /menus`. Page links
     * without a published snapshot are omitted; missing menus return an empty list
     * (nothing is created).
     */
    public function menusShow(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->guard->site($request);
        if ($site instanceof ResponseInterface) {
            return $site;
        }
        $handle = trim(RequestInput::query($request, 'handle', 'primary'));
        if (!isset(self::MENU_HANDLES[$handle])) {
            return $this->guard->invalid($request, 'api.error.menu_handle_invalid', [
                'allowed' => array_keys(self::MENU_HANDLES),
            ]);
        }
        $locale = $this->locale($request, $site);
        if ($locale === null) {
            return $this->guard->invalid($request, 'api.error.locale_unknown');
        }

        $menu = $this->menus->findByHandle($site->id, $handle, $locale);
        if ($menu === null) {
            return $this->guard->ok($request, [
                'id' => null,
                'handle' => $handle,
                'name' => self::MENU_HANDLES[$handle],
                'locale' => $locale,
                'items' => [],
            ]);
        }

        $tree = $this->filterPublicMenuTree($this->menus->itemsFor($menu->id));

        return $this->guard->ok($request, ApiSerializer::menu($menu, $tree));
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Page $page): array
    {
        $document = null;
        if ($page->publishedSnapshotId !== null) {
            $snapshot = $this->snapshots->findById($page->publishedSnapshotId);
            if ($snapshot !== null) {
                $document = $snapshot->payload;
            }
        }

        $alternates = [];
        foreach ($this->pages->alternates($page) as $alternate) {
            if ($this->isPublic($alternate)) {
                $alternates[] = ApiSerializer::alternate($alternate);
            }
        }

        return ApiSerializer::page($page) + [
            'metadata' => ApiSerializer::metadata($page),
            'document' => $document,
            'alternates' => $alternates,
        ];
    }

    private function findById(ServerRequestInterface $request, Site $site): ?Page
    {
        $id = (string) $request->getAttribute('id', '');
        try {
            $page = $this->pages->findById(new PageId($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $page !== null && $page->siteId->equals($site->id) ? $page : null;
    }

    private function isPublic(Page $page): bool
    {
        return $page->isPublished && $page->publishedSnapshotId !== null;
    }

    /**
     * @param list<MenuItem> $tree
     * @return list<MenuItem>
     */
    private function filterPublicMenuTree(array $tree): array
    {
        $out = [];
        foreach ($tree as $item) {
            $children = $this->filterPublicMenuTree($item->children);
            if (!$this->menuItemVisible($item)) {
                // Drop unpublished page roots; keep their public children as roots.
                foreach ($children as $child) {
                    $out[] = $child;
                }
                continue;
            }
            $out[] = new MenuItem(
                $item->id,
                $item->label,
                $item->pageId,
                $item->url,
                $item->sortOrder,
                $item->parentId,
                $children,
            );
        }

        return $out;
    }

    private function menuItemVisible(MenuItem $item): bool
    {
        if ($item->pageId === null) {
            return true;
        }
        $page = $this->pages->findById($item->pageId);

        return $page !== null && $this->isPublic($page);
    }

    private function locale(ServerRequestInterface $request, Site $site): ?string
    {
        $requested = trim(RequestInput::query($request, 'locale'));
        if ($requested === '') {
            return $site->defaultSiteLocale()->locale;
        }

        return $site->locale($requested)?->locale;
    }
}
