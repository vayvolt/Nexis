<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use Nexis\Http\SimpleHttpClient;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Server-side Cloudflare Turnstile siteverify.
 */
final class TurnstileVerifier
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private SimpleHttpClient $http,
        private LoggerInterface $logger,
    ) {
    }

    public function verify(string $secret, string $token, string $remoteIp = ''): bool
    {
        $secret = trim($secret);
        $token = trim($token);
        if ($secret === '' || $token === '') {
            return false;
        }

        $fields = [
            'secret' => $secret,
            'response' => $token,
        ];
        if ($remoteIp !== '') {
            $fields['remoteip'] = $remoteIp;
        }

        try {
            $result = $this->http->request(
                'POST',
                self::VERIFY_URL,
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query($fields),
            );
        } catch (Throwable $e) {
            $this->logger->warning('Turnstile siteverify request failed', ['error' => $e->getMessage()]);

            return false;
        }

        if ($result['status'] < 200 || $result['status'] >= 300) {
            $this->logger->warning('Turnstile siteverify HTTP error', ['status' => $result['status']]);

            return false;
        }

        try {
            $decoded = json_decode($result['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }
        if (!is_array($decoded)) {
            return false;
        }

        return ($decoded['success'] ?? false) === true;
    }
}
