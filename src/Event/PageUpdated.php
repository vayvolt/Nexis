<?php

declare(strict_types=1);

namespace Nexis\Event;

use Nexis\Auth\UserId;
use Nexis\Content\PageId;
use Nexis\Site\SiteId;

/**
 * Page metadata (title, path, parent, SEO fields) was persisted by an admin save.
 */
final readonly class PageUpdated
{
    public function __construct(
        public SiteId $siteId,
        public PageId $pageId,
        public string $locale,
        public string $path,
        public string $title,
        public ?PageId $parentId,
        public UserId $actorId,
    ) {
    }
}
