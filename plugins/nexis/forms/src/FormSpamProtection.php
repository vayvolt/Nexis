<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use Nexis\Plugin\PluginSettings;
use Nexis\Plugin\SettingsSchemaRegistry;
use Nexis\Site\PdoSiteSettingsRepository;
use Nexis\Site\SiteId;

/**
 * Site-level honeypot + Cloudflare Turnstile settings for nexis/forms.
 * Default honeypot names: website, company_url, contact_fax.
 */
final class FormSpamProtection
{
    public const DEFAULT_HONEYPOT_FIELDS = 'website, company_url, contact_fax';

    /** @var list<string> */
    private const RESERVED_FIELDS = [
        '_csrf',
        'locale',
        '_idempotency_key',
        'form_slug',
        'form_id',
        'cf-turnstile-response',
    ];

    /**
     * Default labels for known honeypot names (bots that ignore CSS).
     *
     * @var array<string, string>
     */
    private const DEFAULT_LABELS = [
        'website' => 'Website',
        'company_url' => 'Company',
        'contact_fax' => 'Fax',
    ];

    private PluginSettings $settings;

    public function __construct(
        SettingsSchemaRegistry $schema,
        PdoSiteSettingsRepository $store,
    ) {
        $this->settings = new PluginSettings(FormMailNotifier::PLUGIN_ID, $schema, $store);
    }

    public function honeypotEnabled(SiteId $siteId): bool
    {
        return $this->truthy($this->settings->get($siteId, 'honeypot_enabled', true));
    }

    /**
     * Configured honeypot input names (any filled value rejects silently).
     *
     * @return list<string>
     */
    public function honeypotFields(SiteId $siteId): array
    {
        $raw = (string) $this->settings->get($siteId, 'honeypot_fields', self::DEFAULT_HONEYPOT_FIELDS);
        $parsed = self::parseHoneypotFields($raw);
        if ($parsed === null || $parsed === []) {
            return self::parseHoneypotFields(self::DEFAULT_HONEYPOT_FIELDS) ?? ['website', 'company_url', 'contact_fax'];
        }

        return $parsed;
    }

    /**
     * @return array<string, string> name => label
     */
    public function honeypotLabeledFields(SiteId $siteId): array
    {
        $out = [];
        foreach ($this->honeypotFields($siteId) as $name) {
            $out[$name] = self::DEFAULT_LABELS[$name] ?? self::labelFor($name);
        }

        return $out;
    }

    /**
     * @return list<string>|null null = invalid
     */
    public static function parseHoneypotFields(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $name = self::normalizeHoneypotField((string) $part);
            if ($name === null) {
                return null;
            }
            if (!in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    public static function normalizeHoneypotField(string $name): ?string
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 40) {
            return null;
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            return null;
        }
        if (in_array($name, self::RESERVED_FIELDS, true)) {
            return null;
        }

        return $name;
    }

    public static function labelFor(string $name): string
    {
        if (isset(self::DEFAULT_LABELS[$name])) {
            return self::DEFAULT_LABELS[$name];
        }
        $pretty = str_replace('_', ' ', $name);

        return $pretty !== '' ? ucwords($pretty) : $name;
    }

    public function turnstileEnabled(SiteId $siteId): bool
    {
        if (!$this->truthy($this->settings->get($siteId, 'turnstile_enabled', false))) {
            return false;
        }

        return $this->turnstileSiteKey($siteId) !== '' && $this->turnstileSecretKey($siteId) !== '';
    }

    public function turnstileSiteKey(SiteId $siteId): string
    {
        return trim((string) $this->settings->get($siteId, 'turnstile_site_key', ''));
    }

    public function turnstileSecretKey(SiteId $siteId): string
    {
        return trim((string) $this->settings->get($siteId, 'turnstile_secret_key', ''));
    }

    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value !== 0.0;
        }
        if (!is_string($value)) {
            return false;
        }

        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }
}
