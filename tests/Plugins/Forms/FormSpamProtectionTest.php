<?php

declare(strict_types=1);

namespace Nexis\Tests\Plugins\Forms;

use Nexis\Plugins\Forms\FormSpamProtection;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/plugins/nexis/forms/src/FormSpamProtection.php';

final class FormSpamProtectionTest extends TestCase
{
    public function testParsesDefaultHoneypotFields(): void
    {
        self::assertSame(
            ['website', 'company_url', 'contact_fax'],
            FormSpamProtection::parseHoneypotFields(FormSpamProtection::DEFAULT_HONEYPOT_FIELDS),
        );
    }

    public function testRejectsReservedAndInvalidNames(): void
    {
        self::assertNull(FormSpamProtection::parseHoneypotFields('website, _csrf'));
        self::assertNull(FormSpamProtection::parseHoneypotFields('bad-name'));
        self::assertSame(['fax'], FormSpamProtection::parseHoneypotFields('fax'));
    }

    public function testLabelForKnownAndCustom(): void
    {
        self::assertSame('Website', FormSpamProtection::labelFor('website'));
        self::assertSame('Company Url Extra', FormSpamProtection::labelFor('company_url_extra'));
    }
}
