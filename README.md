# YVSOU Plugin SDK

Copyright 2027 Hangzhou Domain Zones Technology Co., Ltd. Licensed under the Apache License, Version 2.0. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

Language-neutral protocol specification and framework-independent SDKs for independent YVSOU plugins.

## Packages

- PHP: `packages/php` — PHP 8.2+, Composer, Sodium; high-level plugin facade, registration, signed identity, delegation, Core API client, nested menu/action kernel, shortcode and filter handlers.
- Java: `packages/java` — Java 17+ protocol primitives; framework-neutral Java support is being expanded toward PHP feature parity.
- Protocol: `protocol/protocol-v1.md` — normative language-neutral wire contract.
- Conformance: `protocol/sdk-conformance-v1.json` — shared protocol fixtures.

This repository is an SDK, not a runtime service. It does not manage plugin processes, share plugin databases, or move plugin business logic into Core.

## Generate a plugin project

Use the scaffold generator from a checkout of this repository:

```bash
php tools/create-plugin.php php-native myplugin ../myplugin
php tools/create-plugin.php php-laravel myplugin ../myplugin
php tools/create-plugin.php java myplugin ../myplugin
```

The destination must not already exist. Review the generated README and replace all example operator, Core URL and pinned-key values before deployment. PHP scaffolds currently reference the `dev-4` branch; switch to a published immutable SDK version when one is released. The Java scaffold uses the SDK's current Maven snapshot coordinates and can be built after installing `packages/java` locally.

## PHP quick start

```bash
composer require yvsou/plugin-sdk
```

Configure `CORE_API_BASE_URL`, `PLUGIN_CORE_PUBLIC_KEY` (pinned out-of-band), and `PLUGIN_IDENTITY_FILE` (durable path outside the web root). Then:

```php
use Yvsou\PluginSdk\Plugin;

$plugin = Plugin::create('myplugin', [
    'display_name' => 'My Plugin',
    'version' => '1.0.0',
    'deployment_type' => 'remote',
    'requested_scopes' => ['menus.read', 'actions.execute'],
]);

$plugin->register();
$plugin
    ->menu([['id' => 'workspace', 'label' => 'Workspace', 'action' => 'workspace.home']])
    ->action('workspace.home', static fn(array $input, array $user): string =>
        '<main><h2>My plugin</h2></main>'
    );
```

A framework adapter forwards the four SDK HTTP endpoints to `$plugin->handle()` and converts its status/body into an HTTP response. The same facade works in Laravel or native PHP; adapters do not change the protocol.

## Security and shared Core APIs

The SDK verifies Core-issued one-time delegation for each plugin endpoint. Menu leaves must refer to registered action handlers. Core remains responsible for user authentication, scope approval, authorization and the shared business API. For a shared Core API call, `DelegatedCoreApiClient` obtains a fresh single-use user proxy token for the exact method/path on every operation; plugins never mint user tokens.

See [PHP guide](packages/php/README.md), [protocol](protocol/protocol-v1.md), and [conformance fixtures](protocol/sdk-conformance-v1.json).

## Development

Run `composer install && composer test` at repository root and `mvn test` in `packages/java`. Pin immutable releases in plugin applications. The SDK does not supervise local or remote plugin processes.
