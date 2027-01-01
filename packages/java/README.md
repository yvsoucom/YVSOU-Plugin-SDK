# YVSOU Plugin SDK for Java

Java 17+ and Maven are required. The Java package uses the JDK Ed25519 and
HTTP client implementations plus Jackson for JSON parsing.

The `Protocol` class provides language-neutral transcript construction and
cryptographic primitives. `PluginClient` adds durable identity, HTTPS signed
registration, approval polling, receipt verification, plugin credentials and
signed Core requests. `DelegatedCoreApiClient` requests a fresh single-use
user proxy token for each Core business API operation. `PluginApplication`
and `PluginApiKernel` provide a framework-neutral Start menu/action facade.

The host HTTP framework maps the SDK's `handle(method, path, headers, body)`
result to its own response. The plugin still owns its business logic and must
enforce its own business permissions. Core remains the only user identity and
authorization authority.

Use an HTTPS Core origin and a Core Ed25519 public key pinned out-of-band.
Store the identity file outside the web root and restrict it to the service
account. Never expose or log private keys, plugin bearer credentials,
delegation handles or one-time proxy tokens.

See [the normative protocol](../../protocol/protocol-v1.md). Run
`mvn --batch-mode test` in this directory.
