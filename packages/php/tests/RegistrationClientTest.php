<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use Yvsou\PluginSdk\Protocol;
use Yvsou\PluginSdk\RegistrationClient;

final class RegistrationClientTest extends TestCase
{
    private string $directory;
    private string $path;
    private string $corePublic;
    private string $coreSecret;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/yvsou-plugin-sdk-' . bin2hex(random_bytes(8));
        $this->path = $this->directory . '/identity.json';
        $pair = sodium_crypto_sign_keypair();
        $this->corePublic = Protocol::encode(sodium_crypto_sign_publickey($pair));
        $this->coreSecret = sodium_crypto_sign_secretkey($pair);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @rmdir($this->directory);
    }

    public function test_identity_is_durable_and_reused_after_restart(): void
    {
        $first = new RegistrationClient('https://core.example.test', $this->path, $this->corePublic);
        $keyId = $first->keyId();
        self::assertFileExists($this->path);
        self::assertSame(0600, fileperms($this->path) & 0777);

        unset($first);
        $second = new RegistrationClient('https://core.example.test', $this->path, $this->corePublic);
        self::assertSame($keyId, $second->keyId());
    }

    public function test_http_header_serialization_uses_real_crlf_and_rejects_injection(): void
    {
        $method = new ReflectionMethod(RegistrationClient::class, 'serializeHeaders');
        $method->setAccessible(true);
        $serialized = $method->invoke(null, ['Accept: application/json', 'X-Test: value']);

        self::assertSame("Accept: application/json\r\nX-Test: value\r\n", $serialized);
        self::assertStringNotContainsString('\\r\\n', $serialized);

        $this->expectException(RuntimeException::class);
        $method->invoke(null, ["X-Test: safe\r\nInjected: yes"]);
    }

    public function test_non_https_core_origin_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new RegistrationClient('http://core.example.test', $this->path, $this->corePublic);
    }

    public function test_invalid_pinned_core_key_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new RegistrationClient('https://core.example.test', $this->path, 'not-a-key');
    }

    public function test_initial_receipt_must_match_the_plugin_key_and_deployment_type(): void
    {
        $client = $this->client();
        $receipt = $this->receipt($client->keyId());
        $this->invokeAcceptReceipt($client, $receipt, null, $client->keyId(), 'remote', ['identity.read']);

        $wrongKey = $this->receipt(str_repeat('a', 32));
        $this->expectException(RuntimeException::class);
        $this->invokeAcceptReceipt($client, $wrongKey, null, $client->keyId(), 'remote', ['identity.read']);
    }

    public function test_receipt_cannot_grant_scopes_the_plugin_did_not_request(): void
    {
        $client = $this->client();
        $receipt = $this->receipt($client->keyId(), ['identity.read', 'users.write']);

        $this->expectException(RuntimeException::class);
        $this->invokeAcceptReceipt($client, $receipt, null, $client->keyId(), 'remote', ['identity.read']);
    }

    public function test_poll_receipt_must_match_the_existing_registration_id(): void
    {
        $client = $this->client();
        $receipt = $this->receipt($client->keyId());

        $this->expectException(RuntimeException::class);
        $this->invokeAcceptReceipt(
            $client,
            $receipt,
            '123e4567-e89b-12d3-a456-426614174099',
            $client->keyId(),
            'remote',
            ['identity.read'],
        );
    }

    public function test_receipt_protocol_and_signature_are_verified_against_the_pinned_key(): void
    {
        $client = $this->client();
        $receipt = $this->receipt($client->keyId());
        $receipt['registration']['protocol'] = 'yvsou-plugin-approval-v2';
        $receipt['signature'] = Protocol::sign(
            Protocol::canonicalJson($receipt['registration']),
            $this->coreSecret,
        );

        $this->expectException(RuntimeException::class);
        $this->invokeAcceptReceipt($client, $receipt, null, $client->keyId(), 'remote', ['identity.read']);
    }

    private function client(): RegistrationClient
    {
        return new RegistrationClient('https://core.example.test', $this->path, $this->corePublic);
    }

    /** @param list<string> $scopes */
    private function receipt(string $pluginKeyId, array $scopes = ['identity.read']): array
    {
        $registration = [
            'protocol' => Protocol::RECEIPT_VERSION,
            'core_key_id' => substr(hash('sha256', Protocol::decode($this->corePublic)), 0, 32),
            'registration_id' => '123e4567-e89b-12d3-a456-426614174000',
            'plugin_key_id' => $pluginKeyId,
            'deployment_type' => 'remote',
            'status' => 'pending',
            'approved_scopes' => $scopes,
            'issued_at' => time(),
        ];

        return [
            'registration' => $registration,
            'core_public_key' => $this->corePublic,
            'signature' => Protocol::sign(Protocol::canonicalJson($registration), $this->coreSecret),
        ];
    }

    private function invokeAcceptReceipt(
        RegistrationClient $client,
        array $response,
        ?string $registrationId,
        string $keyId,
        ?string $deploymentType,
        ?array $requestedScopes,
    ): void {
        $method = new ReflectionMethod(RegistrationClient::class, 'acceptReceipt');
        $method->setAccessible(true);
        $method->invoke($client, $response, $registrationId, $keyId, $deploymentType, $requestedScopes);
    }
}
