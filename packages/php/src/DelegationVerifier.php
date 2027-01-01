<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use RuntimeException;

/** Validates one-time Core user-delegation claims inside an independent plugin process. */
final class DelegationVerifier
{
    public function __construct(
        private readonly RegistrationClient $registration,
        private readonly string $pluginNamespace,
    ) {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $pluginNamespace)) {
            throw new RuntimeException('Invalid plugin namespace.');
        }
    }

    /** @return array{subject_id:int,plugin:string,scopes:list<string>,expires_at:string} */
    public function verify(string $delegationToken, string $requiredScope, string $requiredResource): array
    {
        if (!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $requiredScope)) {
            throw new RuntimeException('Invalid required delegation scope.');
        }
        $response = $this->registration->introspectDelegation($this->pluginNamespace, $delegationToken);
        return self::validateClaims($response, $this->pluginNamespace, $requiredScope, $requiredResource);
    }

    /** @param array<string,mixed> $response
     *  @return array{subject_id:int,plugin:string,scopes:list<string>,expires_at:string}
     */
    public static function validateClaims(array $response, string $pluginNamespace, string $requiredScope, string $requiredResource): array
    {
        if (($response['success'] ?? null) !== true
            || !is_int($response['subject_id'] ?? null) || $response['subject_id'] < 1
            || !is_string($response['plugin'] ?? null)
            || !hash_equals($pluginNamespace, $response['plugin'])
            || !is_array($response['scopes'] ?? null)
            || !is_string($response['expires_at'] ?? null)
            || !is_string($response['resource'] ?? null)
            || !hash_equals($requiredResource, $response['resource'])) {
            throw new RuntimeException('Core returned invalid user-delegation claims.');
        }

        $scopes = array_values($response['scopes']);
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)) {
                throw new RuntimeException('Core returned invalid delegation scopes.');
            }
        }
        if (!in_array($requiredScope, $scopes, true)) {
            throw new RuntimeException('User delegation does not grant the required plugin scope.');
        }

        try {
            $expiry = new \DateTimeImmutable($response['expires_at']);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Core returned an invalid delegation expiry.', 0, $exception);
        }
        if ($expiry->getTimestamp() <= time()) {
            throw new RuntimeException('User delegation has expired.');
        }

        return [
            'subject_id' => $response['subject_id'],
            'plugin' => $pluginNamespace,
            'scopes' => $scopes,
            'expires_at' => $expiry->format(DATE_ATOM),
        ];
    }
}
