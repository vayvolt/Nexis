<?php

declare(strict_types=1);

namespace Nexis\Tests\Webhook;

use Nexis\Event\EventDispatcher;
use Nexis\Event\MediaDeleted;
use Nexis\Event\PageUpdated;
use Nexis\Event\UserInvited;
use Nexis\Event\UserRegistered;
use Nexis\Tests\Support\BootsApplication;
use PHPUnit\Framework\TestCase;

final class WebhookEventWiringTest extends TestCase
{
    use BootsApplication;

    public function testContainerListensForNewWebhookEvents(): void
    {
        $dispatcher = $this->bootApp()->container->get(EventDispatcher::class);
        $listeners = (new \ReflectionProperty(EventDispatcher::class, 'listeners'))->getValue($dispatcher);
        self::assertIsArray($listeners);

        foreach ([MediaDeleted::class, PageUpdated::class, UserInvited::class, UserRegistered::class] as $event) {
            self::assertNotEmpty($listeners[$event] ?? [], $event);
        }
    }
}
