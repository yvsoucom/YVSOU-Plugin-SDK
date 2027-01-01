<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use InvalidArgumentException;

/** Requests fresh, one-time user proxy tokens from Core. */
final class DelegationSessionClient
{
    public function __construct(private readonly RegistrationClient $registration) {}

    /** @return array<string,mixed> */
    public function requestToken(string $pluginNamespace, string $sessionHandle, string $operation, string $resource): array
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $pluginNamespace)) {
            throw new InvalidArgumentException('Invalid plugin namespace.');
        }
        if ($sessionHandle === '' || strlen($sessionHandle) > 256
            || !preg_match('/\A[A-Za-z0-9_-]{32,256}\z/D', $sessionHandle)) {
            throw new InvalidArgumentException('Invalid delegation session handle.');
        }
        if (!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $operation)) {
            throw new InvalidArgumentException('Invalid delegated Core API scope.');
        }
        $validResource = in_array($operation, ['shortcodes.render', 'filters.apply'], true)
            ? (($operation === 'shortcodes.render' && str_starts_with($resource, 'shortcode:'))
                || ($operation === 'filters.apply' && str_starts_with($resource, 'filter:')))
                && (bool) preg_match('/\A(?:shortcode|filter):[a-z][a-z0-9_-]{0,63}\z/D', $resource)
            : (bool) preg_match('~\Aapi:(?:GET|POST|PUT|PATCH|DELETE):/api/v1/[A-Za-z0-9_/-]+\z~D', $resource);
        if (!$validResource) {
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
