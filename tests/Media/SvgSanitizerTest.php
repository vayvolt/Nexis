<?php

declare(strict_types=1);

namespace Nexis\Tests\Media;

use Nexis\Media\SvgSanitizer;
use PHPUnit\Framework\TestCase;

final class SvgSanitizerTest extends TestCase
{
    public function testStripsScriptAndEventHandlers(): void
    {
        $raw = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">
  <script>alert(1)</script>
  <circle cx="5" cy="5" r="4" onclick="alert(1)" fill="red"/>
  <a href="javascript:alert(1)"><text>x</text></a>
</svg>
SVG;
        $clean = SvgSanitizer::sanitize($raw);
        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringNotContainsString('javascript:', $clean);
        self::assertStringContainsString('<circle', $clean);
    }

    public function testRejectsNonSvg(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SvgSanitizer::sanitize('<html><body>nope</body></html>');
    }
}
