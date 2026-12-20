<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Tests\Contextify;

use Faustoff\Contextify\Contextify;
use Faustoff\Contextify\ContextifyServiceProvider;
use Faustoff\Contextify\Tests\TestCase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

class EmptyNotificationConfigurationTest extends TestCase
{
    public function testApplicationBootsAndDoesNotNotifyWithEmptyNotificationFlag(): void
    {
        Notification::fake();
        (new ContextifyServiceProvider($this->app))->register();

        app(Contextify::class)->error('Disabled notification')->notify();

        $this->assertFalse(Contextify::isNotificationsEnabled());
        Notification::assertNothingSent();
    }

    protected function defineEnvironment(mixed $app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('contextify.enabled', true);
        $app['config']->set('contextify.notifications.enabled', '');
        $app['config']->set('contextify.notifications.notifiable', AnonymousNotifiable::class);
    }
}
