<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use InvalidArgumentException;
use RuntimeException;

/**
 * High-level, framework-neutral plugin facade.
 *
 * The SDK owns registration, identity, delegation verification and protocol
 * endpoints. The plugin owns its menu, handlers and business logic.
 */
final class Plugin
{
    private RegistrationClient $registration;
    private array $shortcodes = [];
    private array $filters = [];
    private array $actions = [];
    private mixed $menu = [];

    private function __construct(
        private readonly string $namespace,
        private readonly array $details,
        array $config,
    ) {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $namespace)) {
            throw new InvalidArgumentException('Invalid plugin namespace.');
        }
        $this->registration = new RegistrationClient(
            $config['core_url'] ?? null,
            $config['identity_file'] ?? null,
            $config['core_public_key'] ?? null,
        );
    }

    /** @param array{core_url?:?string,identity_file?:?string,core_public_key?:?string} $config */
    public static function create(string $namespace, array $details, array $config = []): self
    {
        return new self($namespace, $details, $config);
    }

    /** Submit registration once, then poll the existing registration on later calls. */
    public function register(): array
    {
        return $this->registration->register($this->details);
    }

    public function poll(): array
    {
        return $this->registration->poll();
    }

    public function publishEndpoint(string $httpsEndpoint): array
    {
        $parts = parse_url($httpsEndpoint);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Plugin endpoint must be an HTTPS origin or base URL.');
        }
        return $this->registration->updateRuntimeMetadata(['endpoint' => rtrim($httpsEndpoint, '/')]);
    }

    /** Define the complete plugin-owned nested Start menu. */
    public function menu(array|callable $tree): self
    {
        $this->menu = $tree;
        return $this;
    }

    /** @param callable(array<string,mixed>,array<string,mixed>):string $handler */
    public function action(string $id, callable $handler): self
    {
        $this->assertHandlerId($id);
        $this->actions[$id] = $handler;
        return $this;
    }

    /** @param callable(array<string,mixed>,string,array<string,mixed>):string $handler */
    public function shortcode(string $tag, callable $handler): self
    {
        $this->assertHandlerId($tag);
        $this->shortcodes[$tag] = $handler;
        return $this;
    }

    /** @param callable(mixed,array<string,mixed>,array<string,mixed>):mixed $handler */
    public function filter(string $tag, callable $handler): self
    {
        $this->assertHandlerId($tag);
        $this->filters[$tag] = $handler;
        return $this;
    }

    /**
     * Framework adapters pass the incoming HTTP request here and translate
     * the returned status/body into their framework's response object.
     *
     * @param array<string,string> $headers
     * @return array{status:int,body:array<string,mixed>}
     */
    public function handle(string $method, string $path, array $headers, string $rawBody): array
    {
        $verifier = function (string $token, string $operation, string $resource): array {
            $response = $this->registration->introspectDelegation($this->namespace, $token);
            return DelegationVerifier::validateClaims(
                $response,
                $this->namespace,
                $operation,
                $resource,
            );
        };

        $kernel = new PluginApiKernel(
            $this->namespace,
            $verifier,
            $this->shortcodes,
            $this->filters,
            $this->menu,
            $this->actions,
        );
        return $kernel->handle($method, $path, $headers, $rawBody);
    }

    public function registration(): RegistrationClient
    {
        return $this->registration;
    }

    private function assertHandlerId(string $id): void
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid plugin handler identifier.');
        }
    }
}
