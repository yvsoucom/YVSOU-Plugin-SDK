<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use RuntimeException;
use Yvsou\PluginSdk\Protocol;

/**
 * Durable Ed25519 identity and signed Core registration transport.
 * The Core verification key is pinned out-of-band; a key supplied by Core
 * inside an untrusted response is never trusted on its own.
 */
class RegistrationClient
{
    private string $baseUrl;
    private string $statePath;
    private string $corePublicKey;
    private array $state;

    public function __construct(?string $baseUrl = null, ?string $statePath = null, ?string $corePublicKey = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) getenv('CORE_API_BASE_URL'), '/');
        $parts = parse_url($this->baseUrl);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('CORE_API_BASE_URL must be an HTTPS origin.');
        }
        $this->statePath = $statePath ?? (string) (getenv('PLUGIN_IDENTITY_FILE') ?: getcwd() . '/storage/plugin-identity.json');
        $pinned = $corePublicKey ?? (string) getenv('PLUGIN_CORE_PUBLIC_KEY');
        $decoded = self::decode($pinned);
        if ($decoded === null || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('PLUGIN_CORE_PUBLIC_KEY must contain the pinned Core Ed25519 public key.');
        }
        $this->corePublicKey = $decoded;
        $this->state = $this->loadOrCreateIdentity();
    }

    /** @param array<string,mixed> $details */
    public function register(array $details): array
    {
        if (!empty($this->state['registration_id'])) {
            return $this->poll();
        }
        $normalized = [
            'display_name' => trim(strip_tags((string) ($details['display_name'] ?? ''))),
            'description' => trim(strip_tags((string) ($details['description'] ?? ''))),
            'version' => trim(strip_tags((string) ($details['version'] ?? ''))),
            'operator' => trim(strip_tags((string) ($details['operator'] ?? ''))),
            'deployment_type' => (string) ($details['deployment_type'] ?? 'remote'),
            'requested_scopes' => array_values(array_unique(array_map('strval', $details['requested_scopes'] ?? []))),
        ];
        if ($normalized['display_name'] === '' || !in_array($normalized['deployment_type'], ['local', 'remote'], true)) {
            throw new RuntimeException('Invalid plugin registration details.');
        }
        foreach ($normalized['requested_scopes'] as $scope) {
            if (!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)) {
                throw new RuntimeException('Invalid requested scope.');
            }
        }
        $nonce = self::nonce();
        $timestamp = time();
        $public = self::encode($this->state['public_key']);
        $keyId = $this->keyId();
        $transcript = Protocol::registrationTranscript($normalized, $public, $nonce, $timestamp);
        $signature = Protocol::sign($transcript, $this->state['secret_key']);
        $payload = $normalized + [
            'public_key' => $public,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ];
        $response = $this->send('POST', '/api/v1/plugins/registrations', self::canonical($payload));
        $this->acceptReceipt($response, null, $keyId, $normalized['deployment_type'], $normalized['requested_scopes']);
        $this->state['registration_id'] = (string) $response['registration']['registration_id'];
        $this->state['status'] = (string) $response['registration']['status'];
        $this->state['approved_scopes'] = $response['registration']['approved_scopes'];
        $this->state['requested_scopes'] = $normalized['requested_scopes'];
        $this->state['deployment_type'] = $normalized['deployment_type'];
        $this->save();
        return $response['registration'];
    }

    /** Poll from a cron/scheduler; pending registrations may remain pending indefinitely. */
    public function poll(): array
    {
        $id = (string) ($this->state['registration_id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Plugin has not submitted its initial registration.');
        }
        $nonce = self::nonce();
        $timestamp = time();
        $keyId = $this->keyId();
        $transcript = Protocol::pollTranscript($id, $keyId, $nonce, $timestamp);
        $signature = Protocol::sign($transcript, $this->state['secret_key']);
        $query = http_build_query([
            'key_id' => $keyId, 'nonce' => $nonce, 'timestamp' => $timestamp, 'signature' => $signature,
        ], '', '&', PHP_QUERY_RFC3986);
        $response = $this->send('GET', '/api/v1/plugins/registrations/' . rawurlencode($id) . '/status?' . $query, '');
        $this->acceptReceipt(
            $response,
            $id,
            $keyId,
            isset($this->state['deployment_type']) ? (string) $this->state['deployment_type'] : null,
            isset($this->state['requested_scopes']) && is_array($this->state['requested_scopes'])
                ? $this->state['requested_scopes'] : null,
        );
        $registration = $response['registration'];
        $this->state['status'] = (string) $registration['status'];
        $this->state['approved_scopes'] = $registration['approved_scopes'];
        $this->state['last_poll_at'] = time();
        $this->save();
        return $registration;
    }

    /**
     * Publish this independent process's HTTPS API endpoint as signed metadata.
     * This is a one-time/runtime self-report, not a Core health check.
     *
     * @param array<string,mixed> $metadata
     * @return array<string,mixed>
     */
    public function updateRuntimeMetadata(array $metadata): array
    {
        $registrationId = (string) ($this->state['registration_id'] ?? '');
        if ($registrationId === '') {
            throw new RuntimeException('Plugin registration is not initialized.');
        }
        $nonce = self::nonce();
        $timestamp = time();
        $keyId = $this->keyId();
        $transcript = Protocol::metadataTranscript($registrationId, $keyId, $metadata, $nonce, $timestamp);
        $payload = [
            'key_id' => $keyId,
            'metadata' => $metadata,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
            'signature' => Protocol::sign($transcript, $this->state['secret_key']),
        ];
        $response = $this->send('POST', '/api/v1/plugins/runtime-metadata', self::canonical($payload));
        $this->acceptReceipt(
            $response,
            $registrationId,
            $keyId,
            isset($this->state['deployment_type']) ? (string) $this->state['deployment_type'] : null,
            isset($this->state['requested_scopes']) && is_array($this->state['requested_scopes'])
                ? $this->state['requested_scopes'] : null,
        );
        $this->state['status'] = (string) $response['registration']['status'];
        $this->state['approved_scopes'] = $response['registration']['approved_scopes'];
        $this->save();
        return $response['registration'];
    }

    /**
     * Verify a Core-issued, one-time user delegation from this registered plugin identity.
     * The delegation token is placed in the signed request body, never in a URL.
     *
     * @return array<string,mixed>
     */
    public function introspectDelegation(string $pluginNamespace, string $delegationToken): array
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $pluginNamespace)
            || $delegationToken === '' || strlen($delegationToken) > 256) {
            throw new RuntimeException('Invalid plugin delegation introspection request.');
        }
        $body = self::canonical(['delegation_token' => $delegationToken]);
        return $this->signedRequest(
            'POST',
            '/api/v1/plugins/' . rawurlencode($pluginNamespace) . '/introspect',
            $body,
        );
    }

    /** Obtain a short-lived Core bearer only after the identity has been enabled. */
    public function issueCredential(): array
    {
        if (($this->state['status'] ?? '') !== 'enabled') {
            throw new RuntimeException('Core API access is not enabled for this registration.');
        }
        return $this->signedRequest('POST', '/api/v1/plugins/credentials', '', null);
    }

    /** Send a signed, registration-bound Core API request. */
    public function signedRequest(string $method, string $pathAndQuery, string $body = '', ?string $bearer = null, array $extraHeaders = []): array
    {
        if (empty($this->state['registration_id'])) {
            throw new RuntimeException('Plugin registration is not initialized.');
        }
        if ($pathAndQuery === '' || $pathAndQuery[0] !== '/' || str_contains($pathAndQuery, '#')
            || str_contains($pathAndQuery, "\r") || str_contains($pathAndQuery, "\n")) {
            throw new RuntimeException('Invalid Core request target.');
        }
        $timestamp = time();
        $nonce = self::nonce();
        $keyId = $this->keyId();
        $message = Protocol::requestTranscript(
            $method,
            $pathAndQuery,
            $body,
            $this->state['registration_id'],
            $keyId,
            $timestamp,
            $nonce,
            $this->baseUrl,
        );
        $headers = [
            'X-Plugin-Registration-Id: ' . $this->state['registration_id'],
            'X-Plugin-Key-Id: ' . $keyId,
            'X-Plugin-Timestamp: ' . $timestamp,
            'X-Plugin-Nonce: ' . $nonce,
            'X-Plugin-Signature: ' . Protocol::sign($message, $this->state['secret_key']),
        ];
        if ($bearer !== null && $bearer !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        foreach ($extraHeaders as $name => $value) {
            if (!is_string($name) || !is_string($value)
                || !preg_match('/\\A[A-Za-z0-9-]{1,64}\\z/D', $name)
                || str_contains($value, "\r") || str_contains($value, "\n")) {
                throw new RuntimeException('Invalid additional Core request header.');
            }
            $headers[] = $name . ': ' . $value;
        }
        return $this->send($method, $pathAndQuery, $body, $headers);
    }


    /** Call a shared Core business API using plugin identity plus one single-use user proxy token. */
    public function callDelegatedApi(
        string $method,
        string $pathAndQuery,
        string $body,
        string $pluginCredential,
        string $userProxyToken,
    ): array {
        if ($pluginCredential === '' || $userProxyToken === '' || strlen($userProxyToken) > 256) {
            throw new RuntimeException('Plugin credential and user proxy token are required.');
        }
        return $this->signedRequest(
            $method,
            $pathAndQuery,
            $body,
            $pluginCredential,
            ['X-User-Proxy-Token' => $userProxyToken],
        );
    }

    public function keyId(): string
    {
        return Protocol::keyId($this->state['public_key']);
    }

    /**
     * Verify the Core signature, pinned key, receipt protocol, and binding to
     * this plugin identity before accepting any status or scope information.
     *
     * @param array<string,mixed> $response
     * @param list<string>|null $expectedScopes
     */
    private function acceptReceipt(
        array $response,
        ?string $expectedRegistrationId = null,
        ?string $expectedKeyId = null,
        ?string $expectedDeploymentType = null,
        ?array $expectedScopes = null,
    ): void {
        $registration = $response['registration'] ?? null;
        $signature = (string) ($response['signature'] ?? '');
        $returnedKey = self::decode((string) ($response['core_public_key'] ?? ''));
        $keyId = $expectedKeyId ?? $this->keyId();

        if (!is_array($registration) || $returnedKey === null
            || !hash_equals($this->corePublicKey, $returnedKey)
            || !Protocol::verifyReceipt($registration, $signature, $this->corePublicKey)) {
            throw new RuntimeException('Core registration receipt signature, protocol, or pinned key is invalid.');
        }

        $registrationId = $registration['registration_id'] ?? null;
        $pluginKeyId = $registration['plugin_key_id'] ?? null;
        $deploymentType = $registration['deployment_type'] ?? null;
        $status = $registration['status'] ?? null;
        $approvedScopes = $registration['approved_scopes'] ?? null;

        if (!is_string($registrationId) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $registrationId)
            || !is_string($pluginKeyId) || !hash_equals($keyId, $pluginKeyId)
            || !in_array($deploymentType, ['local', 'remote'], true)
            || !in_array($status, ['pending', 'registered', 'enabled', 'disabled', 'revoked'], true)
            || !is_array($approvedScopes)
            || !is_int($registration['issued_at'] ?? null) || $registration['issued_at'] <= 0) {
            throw new RuntimeException('Core approval receipt fields are invalid or not bound to this plugin identity.');
        }

        if ($expectedRegistrationId !== null && !hash_equals($expectedRegistrationId, $registrationId)) {
            throw new RuntimeException('Core approval receipt is bound to a different registration.');
        }
        if ($expectedDeploymentType !== null && $expectedDeploymentType !== $deploymentType) {
            throw new RuntimeException('Core approval receipt deployment type does not match the registration request.');
        }

        $seen = [];
        foreach ($approvedScopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope) || isset($seen[$scope])) {
                throw new RuntimeException('Core approval receipt contains invalid scopes.');
            }
            $seen[$scope] = true;
        }
        if ($expectedScopes !== null && array_diff($approvedScopes, $expectedScopes) !== []) {
            throw new RuntimeException('Core approval receipt grants a scope that this plugin did not request.');
        }
    }

    /** @param list<string> $headers */
    private static function serializeHeaders(array $headers): string
    {
        foreach ($headers as $header) {
            if (str_contains($header, "\r") || str_contains($header, "\n")) {
                throw new RuntimeException('Invalid HTTP header value.');
            }
        }

        return implode("\r\n", $headers) . "\r\n";
    }

    private function send(string $method, string $target, string $body, array $headers = []): array
    {
        $headers = array_merge(['Accept: application/json'], $headers);
        if ($body !== '') {
            $headers[] = 'Content-Type: application/json';
        }
        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => self::serializeHeaders($headers),
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'SNI_enabled' => true,
                'disable_compression' => true,
            ],
        ]);
        $responseBody = @file_get_contents($this->baseUrl . $target, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        if (!is_string($responseBody) || strlen($responseBody) > 1048576
            || !preg_match('/\s([1-5][0-9]{2})\s/', $statusLine, $match)) {
            throw new RuntimeException('Core request failed without a valid HTTP response.');
        }
        try {
            $decoded = json_decode($responseBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            throw new RuntimeException('Core returned invalid JSON.', 0, $error);
        }
        if ((int) $match[1] < 200 || (int) $match[1] >= 300 || !is_array($decoded) || ($decoded['success'] ?? false) !== true) {
            throw new RuntimeException('Core rejected the plugin request with HTTP ' . $match[1] . '.');
        }
        return $decoded;
    }

    private function loadOrCreateIdentity(): array
    {
        $directory = dirname($this->statePath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create plugin identity directory.');
        }
        if (is_file($this->statePath)) {
            $raw = file_get_contents($this->statePath);
            $state = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($state) || !isset($state['public_key'], $state['secret_key'])) {
                throw new RuntimeException('Plugin identity state is corrupt; refusing to replace it.');
            }
            $public = self::decode((string) $state['public_key']);
            $secret = self::decode((string) $state['secret_key']);
            if ($public === null || $secret === null || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
                || !hash_equals($public, sodium_crypto_sign_publickey_from_secretkey($secret))) {
                throw new RuntimeException('Plugin identity keypair is invalid.');
            }
            $state['public_key'] = $public;
            $state['secret_key'] = $secret;
            return $state;
        }
        $pair = sodium_crypto_sign_keypair();
        $state = [
            'public_key' => sodium_crypto_sign_publickey($pair),
            'secret_key' => sodium_crypto_sign_secretkey($pair),
            'registration_id' => null,
            'status' => 'unregistered',
            'approved_scopes' => [],
            'requested_scopes' => [],
            'deployment_type' => null,
        ];
        $this->state = $state;
        $this->save();
        return $state;
    }

    private function save(): void
    {
        $stored = $this->state;
        $stored['public_key'] = self::encode($this->state['public_key']);
        $stored['secret_key'] = self::encode($this->state['secret_key']);
        $path = $this->statePath;
        $temp = $path . '.tmp.' . bin2hex(random_bytes(6));
        $json = self::canonical($stored);
        $handle = fopen($temp, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create plugin identity state.');
        }
        try {
            if (!chmod($temp, 0600) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new RuntimeException('Cannot persist plugin identity state.');
            }
            if (function_exists('fsync')) {
                fsync($handle);
            }
        } finally {
            fclose($handle);
        }
        if (!rename($temp, $path)) {
            @unlink($temp);
            throw new RuntimeException('Cannot atomically replace plugin identity state.');
        }
        @chmod($path, 0600);
    }

    private static function canonical(array $value): string
    {
        return Protocol::canonicalJson($value);
    }

    private static function nonce(): string
    {
        return self::encode(random_bytes(24));
    }

    private static function encode(string $value): string
    {
        return Protocol::encode($value);
    }

    private static function decode(string $value): ?string
    {
        if ($value === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/D', $value)) {
            return null;
        }
        try {
            return Protocol::decode($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
