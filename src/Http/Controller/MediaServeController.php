<?php

declare(strict_types=1);

namespace Nexis\Http\Controller;

use Nexis\Http\ResponseFactory;
use Nexis\I18n\PublicUi;
use Nexis\Media\MediaId;
use Nexis\Media\MediaLibrary;
use Nexis\Media\MediaRepository;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use PDOException;
use RuntimeException;

final class MediaServeController
{
    public function __construct(
        private ResponseFactory $responses,
        private SiteRepository $sites,
        private MediaRepository $media,
        private MediaLibrary $library,
        private PublicUi $ui,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            try {
                $site = $this->sites->installed();
            } catch (PDOException) {
                $site = null;
            }
        }
        if (!$site instanceof Site) {
            return $this->notFound($request);
        }

        try {
            $id = new MediaId((string) $request->getAttribute('id', ''));
        } catch (InvalidArgumentException) {
            return $this->notFound($request);
        }

        $asset = $this->media->findById($id, $site->id);
        if ($asset === null) {
            return $this->notFound($request);
        }

        $handle = trim((string) $request->getAttribute('handle', ''));
        if ($handle !== '') {
            if (!in_array($handle, ['thumb', 'webp'], true)) {
                return $this->notFound($request);
            }
            $variant = $this->media->findVariant($asset->id, $handle);
            if ($variant === null) {
                return $this->notFound($request);
            }
            try {
                $path = $this->library->pathForVariant($variant);
            } catch (RuntimeException) {
                return $this->notFound($request);
            }

            // Variants are immutable per handle once generated — cache longer than originals.
            return $this->fileResponse($request, $path, $variant->mime, 604800);
        }

        try {
            $path = $this->library->pathForAsset($asset);
        } catch (RuntimeException) {
            return $this->notFound($request);
        }

        return $this->fileResponse($request, $path, $asset->mime, 86400);
    }

    private function fileResponse(
        ServerRequestInterface $request,
        string $path,
        string $mime,
        int $maxAge,
    ): ResponseInterface {
        $mtime = @filemtime($path);
        $size = @filesize($path);
        $etag = '"' . hash('sha256', $path . '|' . (string) $mtime . '|' . (string) $size) . '"';

        $inm = trim((string) ($request->getHeaderLine('If-None-Match') ?: ''));
        if ($inm !== '' && $this->etagMatches($inm, $etag)) {
            return $this->responses->empty(304)
                ->withHeader('ETag', $etag)
                ->withHeader('Cache-Control', 'public, max-age=' . $maxAge);
        }

        if ($mtime !== false) {
            $ims = trim((string) ($request->getHeaderLine('If-Modified-Since') ?: ''));
            if ($ims !== '') {
                $since = strtotime($ims);
                if ($since !== false && $mtime <= $since) {
                    return $this->responses->empty(304)
                        ->withHeader('ETag', $etag)
                        ->withHeader('Cache-Control', 'public, max-age=' . $maxAge)
                        ->withHeader('Last-Modified', gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
                }
            }
        }

        $response = $this->responses->fileStream($path, $mime)
            ->withHeader('Cache-Control', 'public, max-age=' . $maxAge)
            ->withHeader('ETag', $etag);

        if ($mtime !== false) {
            $response = $response->withHeader('Last-Modified', gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        }

        return $response;
    }

    private function etagMatches(string $ifNoneMatch, string $etag): bool
    {
        foreach (explode(',', $ifNoneMatch) as $part) {
            $candidate = trim($part);
            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/' . $etag) {
                return true;
            }
        }

        return false;
    }

    private function notFound(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responses->html($this->ui->getRequest($request, 'http.not_found'), 404);
    }
}
