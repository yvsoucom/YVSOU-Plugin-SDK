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

## Development

Run PHP and Java package test suites independently. Releases are versioned and immutable; consumers should pin released versions.
