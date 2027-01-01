<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use Throwable;

/**
 * Small framework-neutral HTTP dispatcher for independently hosted PHP plugins.
 * It owns no process lifecycle and exposes no health endpoint.
 */
final class PluginApiKernel
{
    /**
     * @param callable(string,string,string):array $verifyDelegation
     * @param array<string,callable(array,string,array):string> $shortcodes
     * @param array<string,callable(mixed,array,array):mixed> $filters
     */
    public function __construct(
        private readonly string $pluginNamespace,
        private readonly mixed $verifyDelegation,
        private readonly array $shortcodes = [],
        private readonly array $filters = [],
    ) {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $pluginNamespace) || !is_callable($verifyDelegation)) {
            throw new \InvalidArgumentException('Invalid plugin API kernel configuration.');
        }
    }

    /** @return array{status:int,body:array<string,mixed>} */
    public function handle(string $method, string $path, array $headers, string $rawBody): array
    {
        if (strtoupper($method) !== 'POST') return $this->response(405, ['error' => 'method_not_allowed']);
        if (strlen($rawBody) > 262144) return $this->response(413, ['error' => 'request_too_large']);

        $authorization = '';
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'authorization' && is_string($value)) {
                $authorization = $value;
                break;
            }
        }
        if (!preg_match('/\ABearer ([A-Za-z0-9_-]{32,256})\z/D', $authorization, $match)) {
            return $this->response(401, ['error' => 'delegation_required']);
        }

        $operation = match ($path) {
            '/api/v1/core/shortcodes/render' => 'shortcodes.render',
            '/api/v1/core/filters/apply' => 'filters.apply',
            default => null,
        };
        if ($operation === null) return $this->response(404, ['error' => 'not_found']);

        try {
            $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->response(400, ['error' => 'invalid_json']);
        }
        if (!is_array($payload)) return $this->response(400, ['error' => 'invalid_payload']);

        $tag = $payload['tag'] ?? null;
        if (!is_string($tag) || !preg_match('/\\A[a-z][a-z0-9_-]{0,63}\\z/D', $tag)) {
            return $this->response(400, ['error' => 'invalid_resource']);
        }
        $resource = ($operation === 'shortcodes.render' ? 'shortcode:' : 'filter:') . $tag;

        try {
            $claims = ($this->verifyDelegation)($match[1], $operation, $resource);
        } catch (Throwable) {
            return $this->response(401, ['error' => 'delegation_invalid']);
        }
        $sessionHandle = null;
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'x-plugin-delegation-session' && is_string($value)) {
                $sessionHandle = $value;
                break;
            }
        }
        if ($sessionHandle !== null && !preg_match('/\\A[A-Za-z0-9_-]{32,256}\\z/D', $sessionHandle)) {
            return $this->response(401, ['error' => 'delegation_session_invalid']);
        }

        if (!is_array($claims) || ($claims['plugin'] ?? null) !== $this->pluginNamespace
            || !in_array($operation, (array) ($claims['scopes'] ?? []), true)
            || !is_string($claims['resource'] ?? null)
            || !hash_equals($resource, $claims['resource'])) {
            return $this->response(403, ['error' => 'delegation_scope_denied']);
        }

        if (is_string($sessionHandle)) {\n            $claims['delegation_session_handle'] = $sessionHandle;\n        }\n\n        if ($operation === 'shortcodes.render') {
            $tag = $payload['tag'] ?? null;
            $attributes = $payload['attributes'] ?? [];
            $content = $payload['content'] ?? '';
            if (!is_string($tag) || !preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $tag)
                || !is_array($attributes) || !is_string($content) || strlen($content) > 65536) {
                return $this->response(400, ['error' => 'invalid_shortcode_payload']);
            }
            $handler = $this->shortcodes[$tag] ?? null;
            if (!is_callable($handler)) return $this->response(404, ['error' => 'shortcode_not_found']);
            try {
                $html = $handler($attributes, $content, $claims);
            } catch (Throwable) {
                return $this->response(500, ['error' => 'shortcode_failed']);
            }
            if (!is_string($html) || strlen($html) > 131072) return $this->response(500, ['error' => 'invalid_shortcode_result']);
            return $this->response(200, ['html' => $html]);
        }

        $tag = $payload['tag'] ?? null;
        if (!is_string($tag) || !preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $tag)
            || !array_key_exists('value', $payload) || !is_array($payload['arguments'] ?? [])) {
            return $this->response(400, ['error' => 'invalid_filter_payload']);
        }
        $handler = $this->filters[$tag] ?? null;
        if (!is_callable($handler)) return $this->response(404, ['error' => 'filter_not_found']);
        try {
            $value = $handler($payload['value'], $payload['arguments'] ?? [], $claims);
        } catch (Throwable) {
            return $this->response(500, ['error' => 'filter_failed']);
        }
        return $this->response(200, ['value' => $value]);
    }

    private function response(int $status, array $body): array
    {
        return ['status' => $status, 'body' => $body];
    }
}
