<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\\PluginSdk;

use InvalidArgumentException;

/**
 * Requests one fresh, operation-bound user delegation token from Core.
 *
 * The session handle is not an API bearer and must never be sent to a
 * business endpoint. It is sent only to the signed token-issuance endpoint.
 */
final class DelegationSessionClient
{
    public function __construct(private readonly RegistrationClient $registration)
    {
    }

    /**
     * @return array<string,mixed> Core-issued one-time delegation token response.
     */
    public function requestToken(string $pluginNamespace, string $sessionHandle, string $operation, string $resource): array
    {
        if (!preg_match('/\\A[a-z][a-z0-9_-]{1,63}\\z/D', $pluginNamespace)) {\n            throw new InvalidArgumentException('Invalid plugin namespace.');\n        }\n        if ($sessionHandle === '' || strlen($sessionHandle) > 256
            || !preg_match('/\\A[A-Za-z0-9_-]{32,256}\\z/D', $sessionHandle)) {
            throw new InvalidArgumentException('Invalid delegation session handle.');
        }
        if (!in_array($operation, ['shortcodes.render', 'filters.apply'], true)) {
            throw new InvalidArgumentException('Unsupported delegated operation.');
        }
        $prefix = $operation === 'shortcodes.render' ? 'shortcode:' : 'filter:';
        if (!str_starts_with($resource, $prefix)
            || !preg_match('/\\A(?:shortcode|filter):[a-z][a-z0-9_-]{0,63}\\z/D', $resource)) {
            throw new InvalidArgumentException('Delegation resource does not match its operation.');
        }

        $body = Protocol::canonicalJson([
            'session_handle' => $sessionHandle,
            'operation' => $operation,
            'resource' => $resource,
        ]);

        return $this->registration->signedRequest(
            'POST',
            '/api/v1/plugins/' . rawurlencode($pluginNamespace) . '/delegation-sessions/token',
            $body,
        );
    }
}
