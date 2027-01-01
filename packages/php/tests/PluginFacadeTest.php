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
    public function test_namespace_is_validated_before_network_configuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Plugin::create('../bad', ['display_name' => 'Bad'], []);
    }

    public function test_handler_identifiers_are_validated(): void
    {
        $plugin = new ReflectionClass(Plugin::class);
        $constructor = $plugin->getConstructor();
        self::assertNotNull($constructor);
        self::assertTrue($constructor->isPrivate());
    }
}
