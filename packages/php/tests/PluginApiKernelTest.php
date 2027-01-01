<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Tests;

use PHPUnit\Framework\TestCase;
use Yvsou\PluginSdk\PluginApiKernel;

final class PluginApiKernelTest extends TestCase
{
    public function test_shortcode_endpoint_verifies_scope_and_returns_plugin_html(): void
    {
        $verified = [];
        $kernel = new PluginApiKernel(
            'eduplugin',
            static function (string $token, string $scope, string $resource) use (&$verified): array {
                $verified = [$token, $scope, $resource];
                return ['subject_id' => 42, 'plugin' => 'eduplugin', 'scopes' => ['shortcodes.render'], 'resource' => $resource];
            },
            ['sdk-status' => static fn (array $attributes, string $content, array $claims): string =>
                '<span>EduPlugin connected for user ' . $claims['subject_id'] . '</span>'],
        );

        $result = $kernel->handle(
            'POST',
            '/api/v1/core/shortcodes/render',
            ['Authorization' => 'Bearer ' . str_repeat('a', 80)],
            json_encode(['tag' => 'sdk-status', 'attributes' => [], 'content' => ''], JSON_THROW_ON_ERROR),
        );

        self::assertSame(200, $result['status']);
        self::assertSame('<span>EduPlugin connected for user 42</span>', $result['body']['html']);
        self::assertSame([str_repeat('a', 80), 'shortcodes.render', 'shortcode:sdk-status'], $verified);
    }

    public function test_missing_delegation_is_rejected(): void
    {
        $kernel = new PluginApiKernel('eduplugin', static fn () => []);
        $result = $kernel->handle('POST', '/api/v1/core/shortcodes/render', [], '{}');
        self::assertSame(401, $result['status']);
    }

    public function test_wrong_plugin_or_scope_is_rejected(): void
    {
        $kernel = new PluginApiKernel(
            'eduplugin',
            static fn () => ['subject_id' => 42, 'plugin' => 'moneyplugin', 'scopes' => ['shortcodes.render'], 'resource' => 'shortcode:sdk-status'],
        );
        $result = $kernel->handle(
            'POST',
            '/api/v1/core/shortcodes/render',
            ['Authorization' => 'Bearer ' . str_repeat('b', 80)],
            '{"tag":"sdk-status","attributes":[],"content":""}',
        );
        self::assertSame(403, $result['status']);
    }

    public function test_unknown_shortcode_is_not_executed(): void
    {
        $kernel = new PluginApiKernel(
            'eduplugin',
            static fn () => ['subject_id' => 42, 'plugin' => 'eduplugin', 'scopes' => ['shortcodes.render'], 'resource' => 'shortcode:not-registered'],
        );
        $result = $kernel->handle(
            'POST',
            '/api/v1/core/shortcodes/render',
            ['Authorization' => 'Bearer ' . str_repeat('c', 80)],
            '{"tag":"not-registered","attributes":[],"content":""}',
        );
        self::assertSame(404, $result['status']);
    }

    public function test_filter_endpoint_requires_its_own_scope(): void
    {
        $kernel = new PluginApiKernel(
            'eduplugin',
            static fn () => ['subject_id' => 42, 'plugin' => 'eduplugin', 'scopes' => ['filters.apply'], 'resource' => 'filter:append'],
            [],
            ['append' => static fn (mixed $value): mixed => (string) $value . '-plugin'],
        );
        $result = $kernel->handle(
            'POST',
            '/api/v1/core/filters/apply',
            ['Authorization' => 'Bearer ' . str_repeat('d', 80)],
            '{"tag":"append","value":"hello","arguments":[]}',
        );
        self::assertSame(200, $result['status']);
        self::assertSame('hello-plugin', $result['body']['value']);
    }
}
