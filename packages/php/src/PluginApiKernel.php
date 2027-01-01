<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use Throwable;

/** Framework-neutral HTTP boundary for an independently hosted plugin. */
final class PluginApiKernel
{
    /**
     * @param callable(string,string,string):array $verifyDelegation
     * @param array<string,callable(array,string,array):string> $shortcodes
     * @param array<string,callable(mixed,array,array):mixed> $filters
     * @param array<string,mixed>|callable(array):array $menu
     * @param array<string,callable(array,array):string> $actions
     */
    public function __construct(
        private readonly string $pluginNamespace,
        private readonly mixed $verifyDelegation,
        private readonly array $shortcodes = [],
        private readonly array $filters = [],
        private readonly mixed $menu = [],
        private readonly array $actions = [],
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

        try {
            $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->response(400, ['error' => 'invalid_json']);
        }
        if (!is_array($payload)) return $this->response(400, ['error' => 'invalid_payload']);

        $tag = $payload['tag'] ?? null;
        if ($path === '/api/v1/core/shortcodes/render') {
            $operation = 'shortcodes.render';
            if (!is_string($tag) || !$this->validId($tag)) return $this->response(400, ['error' => 'invalid_resource']);
            $resource = 'shortcode:' . $tag;
        } elseif ($path === '/api/v1/core/filters/apply') {
            $operation = 'filters.apply';
            if (!is_string($tag) || !$this->validId($tag)) return $this->response(400, ['error' => 'invalid_resource']);
            $resource = 'filter:' . $tag;
        } elseif ($path === '/api/v1/core/menu/tree') {
            $operation = 'menus.read';
            $resource = 'menu:tree';
        } elseif ($path === '/api/v1/core/actions/execute') {
            $operation = 'actions.execute';
            $action = $payload['action'] ?? null;
            if (!is_string($action) || !$this->validId($action)) return $this->response(400, ['error' => 'invalid_resource']);
            $resource = 'action:' . $action;
        } else {
            return $this->response(404, ['error' => 'not_found']);
        }

        try {
            $claims = ($this->verifyDelegation)($match[1], $operation, $resource);
        } catch (Throwable) {
            return $this->response(401, ['error' => 'delegation_invalid']);
        }
        if (!is_array($claims) || ($claims['plugin'] ?? null) !== $this->pluginNamespace
            || !in_array($operation, (array) ($claims['scopes'] ?? []), true)
            || !is_string($claims['resource'] ?? null) || !hash_equals($resource, $claims['resource'])) {
            return $this->response(403, ['error' => 'delegation_scope_denied']);
        }

        if ($operation === 'menus.read') {
            try {
                $tree = is_callable($this->menu) ? ($this->menu)($claims) : $this->menu;
                if (!is_array($tree) || !$this->validMenuTree($tree) || !$this->menuActionsRegistered($tree)) {
                    return $this->response(500, ['error' => 'invalid_menu_manifest']);
                }
                return $this->response(200, ['menu' => $tree]);
            } catch (Throwable) {
                return $this->response(500, ['error' => 'menu_unavailable']);
            }
        }

        if ($operation === 'actions.execute') {
            $action = (string) $payload['action'];
            $arguments = $payload['arguments'] ?? [];
            if (!is_array($arguments) || count($arguments) > 32) return $this->response(400, ['error' => 'invalid_action_arguments']);
            $handler = $this->actions[$action] ?? null;
            if (!is_callable($handler)) return $this->response(404, ['error' => 'action_not_found']);
            try { $html = $handler($arguments, $claims); }
            catch (Throwable) { return $this->response(500, ['error' => 'action_failed']); }
            if (!is_string($html) || strlen($html) > 131072) return $this->response(500, ['error' => 'invalid_action_result']);
            return $this->response(200, ['html' => $html]);
        }

        if ($operation === 'shortcodes.render') {
            $attributes = $payload['attributes'] ?? [];
            $content = $payload['content'] ?? '';
            if (!is_array($attributes) || !is_string($content) || strlen($content) > 65536) return $this->response(400, ['error' => 'invalid_shortcode_payload']);
            $handler = $this->shortcodes[$tag] ?? null;
            if (!is_callable($handler)) return $this->response(404, ['error' => 'shortcode_not_found']);
            try { $html = $handler($attributes, $content, $claims); }
            catch (Throwable) { return $this->response(500, ['error' => 'shortcode_failed']); }
            if (!is_string($html) || strlen($html) > 131072) return $this->response(500, ['error' => 'invalid_shortcode_result']);
            return $this->response(200, ['html' => $html]);
        }

        $value = $payload['value'] ?? null;
        $arguments = $payload['arguments'] ?? [];
        if (!array_key_exists('value', $payload) || !is_array($arguments)) return $this->response(400, ['error' => 'invalid_filter_payload']);
        $handler = $this->filters[$tag] ?? null;
        if (!is_callable($handler)) return $this->response(404, ['error' => 'filter_not_found']);
        try { $value = $handler($value, $arguments, $claims); }
        catch (Throwable) { return $this->response(500, ['error' => 'filter_failed']); }
        return $this->response(200, ['value' => $value]);
    }

    private function validId(string $id): bool
    {
        return (bool) preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $id);
    }

    /** @param array<mixed> $nodes */
    private function validMenuTree(array $nodes, int $depth = 0, array &$ids = []): bool
    {
        if ($depth > 8 || count($nodes) > 100) return false;
        foreach ($nodes as $node) {
            if (!is_array($node) || !is_string($node['id'] ?? null) || !$this->validId($node['id'])
                || isset($ids[$node['id']]) || !is_string($node['label'] ?? null)
                || trim($node['label']) === '' || strlen($node['label']) > 120) return false;
            $ids[$node['id']] = true;
            $children = $node['children'] ?? [];
            $action = $node['action'] ?? null;
            if (!is_array($children) || ($children !== [] && $action !== null)
                || ($children === [] && (!is_string($action) || !$this->validId($action)))) return false;
            if ($children !== [] && !$this->validMenuTree($children, $depth + 1, $ids)) return false;
        }
        return true;
    }

    /** @param array<mixed> $nodes */
    private function menuActionsRegistered(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (($node['children'] ?? []) !== []) {
                if (!$this->menuActionsRegistered($node['children'])) return false;
            } elseif (!isset($this->actions[$node['action']]) || !is_callable($this->actions[$node['action']])) {
                return false;
            }
        }
        return true;
    }

    private function response(int $status, array $body): array
    {
        return ['status' => $status, 'body' => $body];
    }
}
