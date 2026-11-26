<?php

declare(strict_types=1);

namespace Nexis\Tests\Webhook;

use Nexis\Webhook\WebhookEventRegistry;
use PHPUnit\Framework\TestCase;

final class WebhookEventRegistryTest extends TestCase
{
    public function testCoreEventsIncludePageDeletedAndMediaUploaded(): void
    {
        $all = (new WebhookEventRegistry())->all();

        foreach ([
            'page.published',
            'page.unpublished',
            'page.deleted',
            'page.review_submitted',
            'page.review_rejected',
            'media.uploaded',
            'page.updated',
            'media.deleted',
            'user.invited',
            'user.registered',
            'plugin.enabled',
            'plugin.disabled',
        ] as $event) {
            self::assertContains($event, $all);
        }
    }

    public function testPluginEventsAreAddedOnceAfterTheCoreEvents(): void
    {
        $registry = new WebhookEventRegistry();
        $registry->register('form.submitted');
        $registry->register('form.submitted');
        $registry->register('page.deleted');
        $registry->register('  ');

        $all = $registry->all();
        self::assertSame(1, count(array_keys($all, 'form.submitted', true)));
        self::assertSame(1, count(array_keys($all, 'page.deleted', true)));
        self::assertSame('form.submitted', end($all));
    }
}
