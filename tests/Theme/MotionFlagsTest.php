<?php

declare(strict_types=1);

namespace Nexis\Tests\Theme;

use Nexis\Theme\ThemeService;
use PHPUnit\Framework\TestCase;

final class MotionFlagsTest extends TestCase
{
    public function testDefaultsWhenUnset(): void
    {
        $flags = ThemeService::motionFlags([]);
        self::assertTrue($flags['reveals']);
        self::assertTrue($flags['hover']);
        self::assertTrue($flags['scrolledHeader']);
        self::assertTrue($flags['backTop']);
        self::assertFalse($flags['footerReveal']);
        self::assertTrue($flags['smoothScroll']);
        self::assertTrue($flags['headerGlass']);
        self::assertTrue($flags['navUnderline']);
        self::assertTrue($flags['heroEntrance']);
        self::assertFalse($flags['readingProgress']);
    }

    public function testOverridesDisableAndEnable(): void
    {
        $flags = ThemeService::motionFlags([
            'motion.reveals' => 'false',
            'motion.footerReveal' => 'true',
            'motion.headerGlass' => 'false',
            'motion.readingProgress' => 'true',
        ]);
        self::assertFalse($flags['reveals']);
        self::assertTrue($flags['footerReveal']);
        self::assertTrue($flags['backTop']);
        self::assertFalse($flags['headerGlass']);
        self::assertTrue($flags['readingProgress']);
    }
}
