<?php

declare(strict_types=1);

namespace Nexis\Media;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Strips active content from SVG uploads so they can be served as images safely.
 */
final class SvgSanitizer
{
    /** @var list<string> */
    private const BLOCKED_TAGS = [
        'script',
        'foreignObject',
        'iframe',
        'object',
        'embed',
        'link',
        'meta',
        'style', // keep presentation via attributes; avoid CSS expression / @import
    ];

    public static function looksLikeSvg(string $binary): bool
    {
        $trim = ltrim($binary);
        if ($trim === '') {
            return false;
        }
        if (str_starts_with($trim, "\xEF\xBB\xBF")) {
            $trim = ltrim(substr($trim, 3));
        }
        if (str_starts_with($trim, '<?xml')) {
            $end = strpos($trim, '?>');
            if ($end !== false) {
                $trim = ltrim(substr($trim, $end + 2));
            }
        }

        return (bool) preg_match('/^<svg\b/i', $trim);
    }

    public static function sanitize(string $binary): string
    {
        if (!self::looksLikeSvg($binary)) {
            throw new InvalidArgumentException('media.type');
        }
        if (strlen($binary) > 2_000_000) {
            throw new InvalidArgumentException('media.too_large');
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        // NONET blocks network entity fetches; do not enable NOENT (XXE expansion).
        $loaded = $dom->loadXML($binary, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($loaded !== true || $dom->documentElement === null) {
            throw new InvalidArgumentException('media.corrupt');
        }
        if (strtolower($dom->documentElement->tagName) !== 'svg'
            && !str_ends_with(strtolower($dom->documentElement->tagName), ':svg')) {
            throw new InvalidArgumentException('media.type');
        }

        self::stripNode($dom->documentElement);

        $out = $dom->saveXML($dom->documentElement);
        if (!is_string($out) || $out === '') {
            throw new InvalidArgumentException('media.corrupt');
        }

        return $out . "\n";
    }

    private static function stripNode(DOMElement $el): void
    {
        $tag = strtolower($el->localName ?? $el->tagName);
        if (str_contains($tag, ':')) {
            $tag = substr($tag, (int) strrpos($tag, ':') + 1);
        }
        if (in_array($tag, self::BLOCKED_TAGS, true)) {
            $el->parentNode?->removeChild($el);

            return;
        }

        if ($el->hasAttributes()) {
            /** @var list<string> $remove */
            $remove = [];
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->name);
                $value = trim($attr->value);
                if (str_starts_with($name, 'on')) {
                    $remove[] = $attr->name;
                    continue;
                }
                if (in_array($name, ['href', 'xlink:href', 'src'], true)
                    || str_ends_with($name, ':href')) {
                    $lower = strtolower($value);
                    if (str_starts_with($lower, 'javascript:')
                        || str_starts_with($lower, 'data:text/html')
                        || str_starts_with($lower, 'data:image/svg')) {
                        $remove[] = $attr->name;
                        continue;
                    }
                    // Block external resource references.
                    if (preg_match('#^(https?:|//)#i', $value) === 1) {
                        $remove[] = $attr->name;
                    }
                }
            }
            foreach ($remove as $name) {
                $el->removeAttribute($name);
            }
        }

        $children = [];
        foreach ($el->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                self::stripNode($child);
            }
        }
    }
}
