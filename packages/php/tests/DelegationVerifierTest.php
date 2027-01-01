<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yvsou\PluginSdk\DelegationVerifier;

final class DelegationVerifierTest extends TestCase
{
    public function test_valid_claims_are_accepted_for_exact_plugin_and_scope(): void
    {
        $claims = DelegationVerifier::validateClaims([
            'success' => true,
            'subject_id' => 42,
            'plugin' => 'eduplugin',
            'scopes' => ['shortcodes.render'],
            'expires_at' => date(DATE_ATOM, time() + 60),
            'resource' => 'shortcode:course-list',
        ], 'eduplugin', 'shortcodes.render', 'shortcode:course-list');

        self::assertSame(42, $claims['subject_id']);
        self::assertSame('eduplugin', $claims['plugin']);
        self::assertSame(['shortcodes.render'], $claims['scopes']);
    }

    public function test_wrong_plugin_audience_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        DelegationVerifier::validateClaims([
            'success' => true,
            'subject_id' => 42,
            'plugin' => 'moneyplugin',
            'scopes' => ['shortcodes.render'],
            'expires_at' => date(DATE_ATOM, time() + 60),
            'resource' => 'shortcode:course-list',
        ], 'eduplugin', 'shortcodes.render', 'shortcode:course-list');
    }

    public function test_missing_required_scope_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        DelegationVerifier::validateClaims([
            'success' => true,
            'subject_id' => 42,
            'plugin' => 'eduplugin',
            'scopes' => ['filters.apply'],
            'expires_at' => date(DATE_ATOM, time() + 60),
            'resource' => 'shortcode:course-list',
        ], 'eduplugin', 'shortcodes.render', 'shortcode:course-list');
    }

    public function test_expired_delegation_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        DelegationVerifier::validateClaims([
            'success' => true,
            'subject_id' => 42,
            'plugin' => 'eduplugin',
            'scopes' => ['shortcodes.render'],
            'expires_at' => date(DATE_ATOM, time() - 60),
            'resource' => 'shortcode:course-list',
        ], 'eduplugin', 'shortcodes.render', 'shortcode:course-list');
    }

    public function test_wrong_resource_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        DelegationVerifier::validateClaims([
            'success' => true,
            'subject_id' => 42,
            'plugin' => 'eduplugin',
            'scopes' => ['shortcodes.render'],
            'expires_at' => date(DATE_ATOM, time() + 60),
            'resource' => 'shortcode:course-list',
        ], 'eduplugin', 'shortcodes.render', 'shortcode:admin-export');
    }

}
