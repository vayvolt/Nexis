<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use Nexis\Http\ContentSecurityPolicy;
use Nexis\Http\CspContributor;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;

/**
 * Widens CSP for Cloudflare Turnstile when Forms has it enabled.
 */
final class FormsCspContributor implements CspContributor
{
    public function __construct(
        private SiteRepository $sites,
        private FormSpamProtection $spam,
    ) {
    }

    public function contribute(ContentSecurityPolicy $csp): void
    {
        $site = $this->sites->installed();
        if (!$site instanceof Site) {
            return;
        }
        if (!$this->spam->turnstileEnabled($site->id)) {
            return;
        }

        $csp->allowScript('https://challenges.cloudflare.com');
        $csp->allowFrame('https://challenges.cloudflare.com');
        $csp->allowConnect('https://challenges.cloudflare.com');
    }
}
