<?php

declare(strict_types=1);

namespace Nexis\Tests\Install;

use Nexis\Install\DefaultSiteContent;
use PHPUnit\Framework\TestCase;

final class DefaultSiteContentTest extends TestCase
{
    public function testHomeDocumentIncludesFeatureSectionsInBothLocales(): void
    {
        $content = new DefaultSiteContent('Nexis Demo', 'admin@nexis.test');

        $de = $content->homeDocument('/nexis', true, '/de/kontakt', 'de');
        $en = $content->homeDocument('/nexis', true, '/en/contact', 'en');

        self::assertContains('Was Sie mit Nexis machen können', $this->headingTexts($de));
        self::assertContains('Typische Bausteine', $this->headingTexts($de));
        self::assertContains('What you can do with Nexis', $this->headingTexts($en));
        self::assertContains('Typical building blocks', $this->headingTexts($en));
        self::assertNotContains('Nächste Schritte', $this->headingTexts($de));
        self::assertNotContains('Next steps', $this->headingTexts($en));
        self::assertSame(2, $this->countBlocksOfType($de, 'core/columns'));
        self::assertSame(2, $this->countBlocksOfType($en, 'core/columns'));
        self::assertSame(1, $this->countBlocksOfType($de, 'nexis/faq/accordion'));
        self::assertSame(1, $this->countBlocksOfType($de, 'nexis/location/place'));
        self::assertSame(0, $this->countBlocksOfType($de, 'nexis/workshop/services'));
        self::assertSame(0, $this->countBlocksOfType($de, 'nexis/workshop/request'));
    }

    public function testLegalAndAboutDocumentsArePresent(): void
    {
        $content = new DefaultSiteContent('Nexis Demo', 'admin@nexis.test');

        self::assertSame('Impressum', $this->headingTexts($content->imprintDocument('de'))[0] ?? null);
        self::assertSame('Legal notice', $this->headingTexts($content->imprintDocument('en'))[0] ?? null);
        self::assertSame('Datenschutzerklärung', $this->headingTexts($content->privacyDocument('de'))[0] ?? null);
        self::assertSame('Allgemeine Geschäftsbedingungen', $this->headingTexts($content->termsDocument('de'))[0] ?? null);
        self::assertContains('Über uns & Kontakt', $this->headingTexts($content->aboutDocument(true, 'de')));
        self::assertSame(1, $this->countBlocksOfType($content->aboutDocument(true, 'de'), 'nexis/forms/contact'));
    }

    /**
     * @param array<string, mixed> $document
     * @return list<string>
     */
    private function headingTexts(array $document): array
    {
        $texts = [];
        $walk = static function ($node) use (&$walk, &$texts): void {
            if (!is_array($node)) {
                return;
            }
            if (($node['type'] ?? '') === 'core/heading') {
                $texts[] = (string) ($node['props']['text'] ?? '');
            }
            foreach ($node['children'] ?? [] as $child) {
                $walk($child);
            }
            if (isset($node['root'])) {
                $walk($node['root']);
            }
        };
        $walk($document);

        return $texts;
    }

    /**
     * @param array<string, mixed> $document
     */
    private function countBlocksOfType(array $document, string $type): int
    {
        $count = 0;
        $walk = static function ($node) use (&$walk, &$count, $type): void {
            if (!is_array($node)) {
                return;
            }
            if (($node['type'] ?? '') === $type) {
                $count++;
            }
            foreach ($node['children'] ?? [] as $child) {
                $walk($child);
            }
            if (isset($node['root'])) {
                $walk($node['root']);
            }
        };
        $walk($document);

        return $count;
    }
}
