# YVSOU Plugin SDK

Copyright 2027 Hangzhou Domain Zones Technology Co., Ltd. Licensed under the Apache License, Version 2.0. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

Language-neutral protocol specification and framework-independent SDK implementations for independent YVSOU plugins.

## Packages

- PHP: `packages/php` — PHP 8.2+, Composer, ext-sodium.
- Java: `packages/java` — Java 17+, Maven.
- Protocol: `protocol/protocol-v1.md` — normative wire contract.
- Conformance: `protocol/sdk-conformance-v1.json` — shared transcript fixtures.

The SDK implementations and protocol documentation are licensed under Apache-2.0. This repository is not a runtime service and does not manage plugin processes.

## Development

Run PHP and Java package test suites independently. Releases are versioned and immutable; consumers should pin released versions.
