<?php

declare(strict_types=1);

namespace Nexis\Install;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Standalone installer UI catalogues (`resources/lang/install/*.json`) before full app boot.
 */
final class InstallUi
{
    /** @var list<string>|null */
    private static ?array $locales = null;

    /** @var array<string, string> */
    private array $messages;

    /**
     * @param array<string, string> $messages
     */
    private function __construct(
        public readonly string $locale,
        array $messages,
    ) {
        $this->messages = $messages;
    }

    /**
     * @return list<string>
     */
    public static function supportedLocales(string $rootPath): array
    {
        if (self::$locales !== null) {
            return self::$locales;
        }
        $dir = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'resources'
            . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'install';
        $found = [];
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $code = basename((string) $file, '.json');
            if (preg_match('/^[a-z]{2}(?:-[A-Za-z0-9]+)?$/', $code) === 1) {
                $found[] = $code;
            }
        }
        $found = array_values(array_unique($found));
        usort(
            $found,
            static function (string $a, string $b): int {
                $rank = static fn (string $c): int => match ($c) {
                    'de' => 0,
                    'en' => 1,
                    default => 2,
                };

                return $rank($a) <=> $rank($b) ?: strcmp($a, $b);
            },
        );

        return self::$locales = $found !== [] ? $found : ['de', 'en'];
    }

    /** @internal */
    public static function resetSupportedLocalesForTests(): void
    {
        self::$locales = null;
    }

    public static function forLocale(string $locale, string $rootPath): self
    {
        $allowed = self::supportedLocales($rootPath);
        if (!in_array($locale, $allowed, true)) {
            $locale = 'de';
        }
        $path = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'resources'
            . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'install'
            . DIRECTORY_SEPARATOR . $locale . '.json';
        $raw = is_file($path) ? file_get_contents($path) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $messages = [];
        if (is_array($decoded)) {
            foreach ($decoded as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $messages[$key] = $value;
                }
            }
        }
        if ($messages === [] && $locale !== 'de') {
            return self::forLocale('de', $rootPath);
        }

        return new self($locale, $messages);
    }

    /**
     * Persist ?lang= in session (caller must have started the install session).
     */
    public static function resolveLocale(ServerRequestInterface $request, string $rootPath = ''): string
    {
        $allowed = $rootPath !== '' ? self::supportedLocales($rootPath) : ['de', 'en'];
        $query = $request->getQueryParams();
        $fromQuery = isset($query['lang']) ? strtolower(trim((string) $query['lang'])) : '';
        if (in_array($fromQuery, $allowed, true)) {
            $_SESSION['_nexis_install_lang'] = $fromQuery;

            return $fromQuery;
        }
        $fromSession = isset($_SESSION['_nexis_install_lang'])
            ? strtolower((string) $_SESSION['_nexis_install_lang'])
            : '';
        if (in_array($fromSession, $allowed, true)) {
            return $fromSession;
        }

        return self::fromAcceptLanguage($request->getHeaderLine('Accept-Language'), $allowed);
    }

    /**
     * @param array<string, scalar|null> $replace
     */
    public function get(string $key, array $replace = []): string
    {
        $text = $this->messages[$key] ?? $key;
        foreach ($replace as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }

        return $text;
    }

    /**
     * @param list<string> $allowed
     */
    private static function fromAcceptLanguage(string $header, array $allowed): string
    {
        if ($header === '') {
            return 'de';
        }
        $best = 'de';
        $bestQ = -1.0;
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $bits = explode(';', $part);
            $tag = strtolower(trim($bits[0]));
            $q = 1.0;
            if (isset($bits[1]) && preg_match('/q\s*=\s*([0-9.]+)/i', $bits[1], $m) === 1) {
                $q = (float) $m[1];
            }
            $code = explode('-', $tag)[0];
            if (!in_array($code, $allowed, true)) {
                continue;
            }
            if ($q > $bestQ) {
                $bestQ = $q;
                $best = $code;
            }
        }

        return $best;
    }
}
