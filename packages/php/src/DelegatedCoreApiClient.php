<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use RuntimeException;

/**
 * Calls shared Core business APIs with plugin identity, plugin credential,
 * and a fresh one-time user proxy token for every operation.
 */
final class DelegatedCoreApiClient
{
    private readonly DelegationSessionClient $sessions;

    public function __construct(
        private readonly RegistrationClient $registration,
        private readonly string $pluginNamespace,
    ) {
        $this->sessions = new DelegationSessionClient($registration);
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $pluginNamespace)) {
            throw new RuntimeException('Invalid plugin namespace.');
        }
    }

    /** @param array<string,mixed>|string $payload */
    public function request(
        string $sessionHandle,
        string $scope,
        string $method,
        string $path,
        array|string $payload = [],
    ): array {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !preg_match('~\A/api/v1/[A-Za-z0-9_/-]+\z~D', $path)) {
            throw new RuntimeException('Invalid delegated Core API target.');
        }
        $body = is_string($payload) ? $payload : (($method === 'GET' && $payload === []) ? '' : Protocol::canonicalJson($payload));
        $resource = 'api:' . $method . ':' . $path;
        $issued = $this->sessions->requestToken($this->pluginNamespace, $sessionHandle, $scope, $resource);
        $proxyToken = $issued['delegation_token'] ?? null;
        if (!is_string($proxyToken) || $proxyToken === '') {
            throw new RuntimeException('Core did not issue a valid one-time user proxy token.');
        }
        $credential = $this->registration->issueCredential();
        $pluginToken = $credential['access_token'] ?? null;
        if (!is_string($pluginToken) || $pluginToken === '') {
            throw new RuntimeException('Core did not issue a valid plugin credential.');
        }
        return $this->registration->callDelegatedApi($method, $path, $body, $pluginToken, $proxyToken);
    }
}
