# YVSOU Plugin SDK

Language-neutral protocol specification and framework-independent SDK implementations for independent YVSOU plugins.

## Packages

- PHP: `packages/php` — PHP 8.2+, Composer, ext-sodium.
- Java: `packages/java` — Java 17+, Maven.
- Protocol: `protocol/protocol-v1.md` — normative wire contract.
- Conformance: `protocol/sdk-conformance-v1.json` — shared transcript fixtures.

Core and plugin applications consume released SDK packages. This repository is not a runtime service and does not manage plugin processes.

## Development

Run PHP and Java package test suites independently. Releases are versioned and immutable; consumers should pin released versions.
