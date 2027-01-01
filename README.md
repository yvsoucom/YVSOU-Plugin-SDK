# YVSOU Plugin SDK

Copyright 2027 Hangzhou Domain Zones Technology Co., Ltd. Licensed under the Apache License, Version 2.0. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

Language-neutral protocol specification and framework-independent SDK implementations for independent YVSOU plugins.

## Packages

- PHP: `packages/php` — PHP 8.2+, Composer, ext-sodium. Includes signed registration, runtime metadata publication, signed user-delegation introspection, claim verification, and a framework-neutral HTTP kernel for plugin shortcode/filter endpoints.
- Java: `packages/java` — Java 17+, Maven.
- Protocol: `protocol/protocol-v1.md` — normative wire contract.
- Conformance: `protocol/sdk-conformance-v1.json` — shared transcript fixtures.

The SDK implementations and protocol documentation are licensed under Apache-2.0. This repository is not a runtime service and does not manage plugin processes.


## Independent PHP plugin HTTP boundary

`RegistrationClient::updateRuntimeMetadata()` publishes the plugin's namespace and HTTPS endpoint as signed metadata after approval. `RegistrationClient::introspectDelegation()` lets the plugin authenticate a one-time user delegation with its registered Ed25519 identity. `DelegationVerifier` checks the exact plugin audience, expiry, and required scope. `PluginApiKernel` exposes only the delegated shortcode and filter routes; it does not provide process supervision or a health endpoint.


## Shared Core business APIs with delegated user context

A plugin handler receives the short-lived `delegation_session_handle` in its verified claims when Core dispatches a shortcode or filter. The handle is not a bearer token and must never be sent to a business API. Use it only to request a fresh token for one explicitly approved Core API scope and exact HTTP resource:

```php
use Yvsou\PluginSdk\DelegatedCoreApiClient;
use Yvsou\PluginSdk\RegistrationClient;

$registration = new RegistrationClient();
$core = new DelegatedCoreApiClient($registration, 'exampleplugin');

// Each call requests a fresh single-use token from Core, then sends:
// - signed plugin identity
// - plugin credential
// - X-User-Proxy-Token bound to this method and path
$result = $core->request(
    $claims['delegation_session_handle'],
    'posts.read',
    'GET',
    '/api/v1/posts',
);
```

Core checks the plugin's current approved scope and the user's Core policy before issuing the token. The shared Core route then verifies plugin identity, plugin credential, token replay state, exact method/path binding, and user scope. Vue continues using its normal user access token on that same route. A plugin must request the required API scopes at registration, and an administrator must explicitly approve them. Missing Core policies deny delegated access.

## Development

Run PHP and Java package test suites independently. Releases are versioned and immutable; consumers should pin released versions.


## Plugin-owned Start menus and actions

The PHP `PluginApiKernel` supports two additional delegated endpoints:

- `POST /api/v1/core/menu/tree` — returns the plugin-owned nested menu manifest.
- `POST /api/v1/core/actions/execute` — dispatches a stable plugin-owned action identifier.

Both endpoints require a Core-issued one-time delegation whose operation and exact resource match `menus.read` / `menu:tree` or `actions.execute` / `action:<id>`. The kernel validates menu depth, node count, identifiers, labels, and leaf-action structure. It executes only action IDs explicitly registered by the plugin. Core should sanitize returned HTML before rendering it. Menu data is not persisted by Core; the plugin remains the source of truth.
