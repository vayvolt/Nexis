<?php

declare(strict_types=1);

namespace Nexis\Theme;

use Nexis\Content\GlobalContent;
use Nexis\Kernel\Nexis;
use Nexis\Plugin\PluginKernel;
use Nexis\Site\Site;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class ThemeViewRenderer
{
    /** @var array<string, Environment> */
    private array $twigByDir = [];

    /** @var array<string, mixed>|null */
    private ?array $slotContext = null;

    public function __construct(
        private ContainerInterface $container,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderFile(string $file, array $data): string
    {
        if (!is_file($file)) {
            throw new RuntimeException('Theme-View fehlt: ' . $file);
        }

        $data['slot'] = function (string $name) use ($data): string {
            return $this->renderSlot($name, $data);
        };

        if (str_ends_with(strtolower($file), '.twig')) {
            return $this->renderTwig($file, $data);
        }

        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $render = static function (string $file, array $data, callable $e): void {
            extract($data, EXTR_SKIP);
            require $file;
        };
        ob_start();
        $render($file, $data, $e);

        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function renderSlot(string $name, array $context = []): string
    {
        $html = '';
        if ($name === 'theme.head') {
            $html .= $this->coreHeadAssets($context);
        }
        $html .= $this->coreGlobalContent($name, $context);
        $plugins = $this->plugins();
        if ($plugins === null) {
            return $html;
        }
        foreach ($plugins->slots($name) as $slot) {
            try {
                $html .= $slot->render($context);
            } catch (\Throwable) {
                // Slot failures must not break the page.
            }
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function coreGlobalContent(string $name, array $context): string
    {
        if ($name !== 'theme.header-actions' && $name !== 'theme.footer') {
            return '';
        }
        $site = $context['site'] ?? null;
        $locale = (string) ($context['locale'] ?? '');
        if (!$site instanceof Site || $locale === '') {
            return '';
        }
        try {
            if (!$this->container->has(GlobalContent::class)) {
                return '';
            }
            /** @var GlobalContent $globals */
            $globals = $this->container->get(GlobalContent::class);
        } catch (\Throwable) {
            return '';
        }
        $basePath = (string) ($context['basePath'] ?? '');
        if ($name === 'theme.header-actions') {
            return $globals->renderHeaderCta($site, $locale, $basePath);
        }

        return $globals->renderFooterTeaser($site, $locale);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function coreHeadAssets(array $context): string
    {
        $basePath = (string) ($context['basePath'] ?? '');
        $icon = htmlspecialchars(Nexis::brandUrl($basePath, Nexis::BRAND_ICON), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<link rel="icon" type="image/svg+xml" href="' . $icon . '">' . "\n"
            . '<link rel="stylesheet" href="' . $this->coreAssetHref($basePath, 'core/faq.css') . '">' . "\n"
            . '<link rel="stylesheet" href="' . $this->coreAssetHref($basePath, 'core/location.css') . '">' . "\n"
            . '<link rel="stylesheet" href="' . $this->coreAssetHref($basePath, 'core/content-blocks.css') . '">' . "\n";

        if ($this->motionAssetsNeeded($context)) {
            $html .= '<link rel="stylesheet" href="' . $this->coreAssetHref($basePath, 'core/theme-motion.css') . '">' . "\n"
                . '<script src="' . $this->coreAssetHref($basePath, 'core/theme-motion.js') . '" defer></script>' . "\n";
        }

        $html .= '<script src="' . $this->coreAssetHref($basePath, 'core/locale-menu.js') . '" defer></script>' . "\n"
            . '<script src="' . $this->coreAssetHref($basePath, 'core/location-map.js') . '" defer></script>' . "\n"
            . (string) ($context['jsonLdScript'] ?? '');

        return $html;
    }

    /**
     * Skip motion CSS/JS when every Admin → Effekte flag is off.
     *
     * @param array<string, mixed> $context
     */
    private function motionAssetsNeeded(array $context): bool
    {
        $layout = $context['layout'] ?? null;
        if (!is_array($layout)) {
            return true;
        }
        $motion = $layout['motion'] ?? null;
        if (!is_array($motion)) {
            return true;
        }
        foreach ($motion as $enabled) {
            if ($enabled === true) {
                return true;
            }
        }

        return false;
    }

    /** Public core asset URL with mtime fingerprint for long-lived browser caches. */
    private function coreAssetHref(string $basePath, string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        $absolute = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $version = is_file($absolute) ? (string) filemtime($absolute) : '0';
        $url = rtrim($basePath, '/') . '/assets/' . $relative . '?v=' . rawurlencode($version);

        return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function plugins(): ?PluginKernel
    {
        try {
            if (!$this->container->has(PluginKernel::class)) {
                return null;
            }

            return $this->container->get(PluginKernel::class);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTwig(string $file, array $data): string
    {
        $dir = dirname($file);
        $name = basename($file);
        $this->slotContext = $data;
        try {
            return $this->twigForDir($dir)->render($name, $data);
        } finally {
            $this->slotContext = null;
        }
    }

    private function twigForDir(string $dir): Environment
    {
        if (isset($this->twigByDir[$dir])) {
            return $this->twigByDir[$dir];
        }

        $cacheDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR
            . 'cache' . DIRECTORY_SEPARATOR . 'twig';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $loader = new FilesystemLoader($dir);
        $twig = new Environment($loader, [
            'cache' => is_dir($cacheDir) ? $cacheDir : false,
            'auto_reload' => true,
            'autoescape' => 'html',
            'strict_variables' => false,
        ]);
        $twig->addFunction(new TwigFunction(
            'slot',
            function (string $slotName): string {
                return $this->renderSlot($slotName, $this->slotContext ?? []);
            },
            ['is_safe' => ['html']],
        ));
        if ($this->container->has(TwigExtensionRegistry::class)) {
            foreach ($this->container->get(TwigExtensionRegistry::class)->all() as $extension) {
                $twig->addExtension($extension);
            }
        }

        return $this->twigByDir[$dir] = $twig;
    }
}
