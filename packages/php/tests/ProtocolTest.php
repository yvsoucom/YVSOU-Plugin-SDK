<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Tests;

use PHPUnit\Framework\TestCase;
use Yvsou\PluginSdk\Protocol;

final class ProtocolTest extends TestCase
{
    public function test_request_transcript_and_ed25519_signature(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $nonce = Protocol::encode(random_bytes(24));
        $transcript = Protocol::requestTranscript('get', '/api/v1/plugins/core/identity', '', '00000000-0000-4000-8000-000000000001', Protocol::keyId($public), 1800000000, $nonce, 'https://core.example.test');
        self::assertStringContainsString('"yvsou-plugin-request-v1","GET","/api/v1/plugins/core/identity"', $transcript);
        $signature = Protocol::sign($transcript, $secret);
        self::assertTrue(Protocol::verify($transcript, $signature, $public));
        self::assertFalse(Protocol::verify($transcript . 'x', $signature, $public));
    }

    public function test_request_transcript_matches_core_shared_conformance_vector_byte_for_byte(): void
    {
        $transcript = Protocol::requestTranscript(
            'get',
            '/api/v1/plugins/core/identity',
            '',
            '00000000-0000-4000-8000-000000000001',
            '0123456789abcdef0123456789abcdef',
            1800000000,
            'AAECAwQFBgcICQoLDA0ODxAREhMUFRYX',
            'https://core.example.test',
        );

        self::assertSame(
            '["yvsou-plugin-request-v1","GET","/api/v1/plugins/core/identity","e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855","00000000-0000-4000-8000-000000000001","0123456789abcdef0123456789abcdef","1800000000","AAECAwQFBgcICQoLDA0ODxAREhMUFRYX","https://core.example.test"]',
            $transcript,
        );
    }

    public function test_registration_and_poll_transcripts_match_protocol_order(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $nonce = Protocol::encode(random_bytes(24));
        $details = ['display_name' => 'Example', 'description' => '', 'version' => '1.0.0', 'operator' => '', 'deployment_type' => 'remote', 'requested_scopes' => ['identity.read']];
        $registration = Protocol::registrationTranscript($details, Protocol::encode($public), $nonce, 1800000000);
        self::assertStringStartsWith('{"protocol":"yvsou-plugin-registration-v1","details":', $registration);
        $poll = Protocol::pollTranscript('00000000-0000-4000-8000-000000000001', Protocol::keyId($public), $nonce, 1800000000);
        self::assertStringStartsWith('{"protocol":"yvsou-plugin-registration-poll-v1","registration_id":', $poll);
    }

    public function test_pinned_core_receipt_signature_is_verified(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $receipt = ['protocol' => Protocol::RECEIPT_VERSION, 'core_key_id' => Protocol::keyId($public), 'registration_id' => '00000000-0000-4000-8000-000000000001', 'plugin_key_id' => '0123456789abcdef0123456789abcdef', 'deployment_type' => 'remote', 'status' => 'registered', 'approved_scopes' => ['identity.read'], 'issued_at' => 1800000000];
        $signature = Protocol::sign(Protocol::canonicalJson($receipt), $secret);
        self::assertTrue(Protocol::verifyReceipt($receipt, $signature, $public));
        self::assertFalse(Protocol::verifyReceipt($receipt, $signature, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
    }
}
