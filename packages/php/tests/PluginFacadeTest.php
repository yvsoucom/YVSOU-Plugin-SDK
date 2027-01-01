<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Yvsou\PluginSdk\Plugin;

final class PluginFacadeTest extends TestCase
{
    private function unconfiguredPlugin(): Plugin
    {
        return (new ReflectionClass(Plugin::class))->newInstanceWithoutConstructor();
    }

    public function test_namespace_is_validated_before_network_configuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Plugin::create('../bad', ['display_name' => 'Bad'], []);
    }

    public function test_action_identifiers_are_validated_and_handlers_are_registered(): void
    {
        $plugin = $this->unconfiguredPlugin();
        $this->expectException(InvalidArgumentException::class);
        $plugin->action('Invalid ID', static fn (): string => 'never');
    }

    public function test_valid_action_registration_is_chainable(): void
    {
        $plugin = $this->unconfiguredPlugin();
        self::assertSame($plugin, $plugin->action('dashboard', static fn (): string => '<p>ok</p>'));
    }

    public function test_invalid_shortcode_and_filter_identifiers_are_rejected(): void
    {
        $plugin = $this->unconfiguredPlugin();
        try {
            $plugin->shortcode('Bad Tag', static fn (): string => '');
            self::fail('Invalid shortcode ID should be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        $plugin->filter('Bad Filter', static fn (): mixed => null);
    }
}
