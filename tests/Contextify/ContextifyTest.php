<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Tests\Contextify;

use Faustoff\Contextify\Contextify;
use Faustoff\Contextify\Tests\TestCase;

class ContextifyTest extends TestCase
{
    public function testIsEnabledReturnsTrueByDefault(): void
    {
        $this->assertTrue(Contextify::isEnabled());
    }

    public function testIsEnabledReturnsFalseWhenDisabled(): void
    {
        $this->app['config']->set('contextify.enabled', false);

        $this->assertFalse(Contextify::isEnabled());
    }

    public function testIsNotificationsEnabledReturnsTrueByDefault(): void
    {
        $this->assertTrue(Contextify::isNotificationsEnabled());
    }

    public function testIsNotificationsEnabledReturnsFalseWhenDisabled(): void
    {
        $this->app['config']->set('contextify.notifications.enabled', false);

        $this->assertFalse(Contextify::isNotificationsEnabled());
    }
    public function testFlagGettersPreserveConfigurationTruthiness(): void
    {
        $values = [
            [false, false],
            [0, false],
            ['', false],
            ['0', false],
            [null, false],
            [true, true],
            [1, true],
            ['false', true],
        ];
        $getters = [
            'contextify.enabled' => 'isEnabled',
            'contextify.notifications.enabled' => 'isNotificationsEnabled',
        ];
        foreach ($getters as $key => $method) {
            foreach ($values as [$value, $expected]) {
                $this->app['config']->set($key, $value);

                $this->assertSame($expected, Contextify::$method());
            }
        }
    }
}
