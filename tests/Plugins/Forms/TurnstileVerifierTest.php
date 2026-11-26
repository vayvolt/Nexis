<?php

declare(strict_types=1);

namespace Nexis\Tests\Plugins\Forms;

use Nexis\Http\SimpleHttpClient;
use Nexis\Plugins\Forms\TurnstileVerifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 3) . '/plugins/nexis/forms/src/TurnstileVerifier.php';

final class TurnstileVerifierTest extends TestCase
{
    public function testAcceptsSuccessfulResponse(): void
    {
        $http = $this->createMock(SimpleHttpClient::class);
        $http->expects(self::once())->method('request')->with(
            'POST',
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            self::anything(),
            self::callback(static function (string $body): bool {
                parse_str($body, $fields);

                return ($fields['secret'] ?? '') === 'sec'
                    && ($fields['response'] ?? '') === 'tok'
                    && ($fields['remoteip'] ?? '') === '203.0.113.10';
            }),
        )->willReturn(['status' => 200, 'body' => '{"success":true}']);

        $verifier = new TurnstileVerifier($http, new NullLogger());
        self::assertTrue($verifier->verify('sec', 'tok', '203.0.113.10'));
    }

    public function testRejectsEmptyToken(): void
    {
        $http = $this->createMock(SimpleHttpClient::class);
        $http->expects(self::never())->method('request');
        $verifier = new TurnstileVerifier($http, new NullLogger());
        self::assertFalse($verifier->verify('sec', ''));
    }

    public function testRejectsUnsuccessfulResponse(): void
    {
        $http = $this->createMock(SimpleHttpClient::class);
        $http->method('request')->willReturn(['status' => 200, 'body' => '{"success":false}']);
        $verifier = new TurnstileVerifier($http, new NullLogger());
        self::assertFalse($verifier->verify('sec', 'tok'));
    }
}
