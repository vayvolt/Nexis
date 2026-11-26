<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use Nexis\Plugin\PluginAssetRegistry;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;

final class FormsAssets
{
    public function __construct(
        private PluginAssetRegistry $assets,
        private FormSpamProtection $spam,
        private SiteRepository $sites,
    ) {
    }

    /**
     * @param array<string, mixed> $ctx
     */
    public function headHtml(array $ctx): string
    {
        $basePath = htmlspecialchars((string) ($ctx['basePath'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $css = $basePath . $this->assets->url('nexis/forms', 'forms.css');
        $js = $basePath . $this->assets->url('nexis/forms', 'forms.js');

        $html = '<link rel="stylesheet" href="' . $css . '">' . "\n"
            . '<script src="' . $js . '" defer></script>';

        $site = $this->sites->installed();
        if ($site instanceof Site && $this->spam->turnstileEnabled($site->id)) {
            $html .= "\n"
                . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
        }

        return $html;
    }
}
