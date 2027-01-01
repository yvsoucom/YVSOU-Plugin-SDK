# YVSOU Plugin Registration and Authentication Protocol v1

Copyright 2027 Hangzhou Domain Zones Technology Co., Ltd. Licensed under the Apache License, Version 2.0. See [../LICENSE](../LICENSE) and [../NOTICE](../NOTICE).

Status: normative language-neutral contract for independent plugins.

SDKs are convenience implementations. Core remains the sole registration authority, user identity authority, permission authority and issuer of user-delegation tokens. Plugins remain independent applications and own their business logic, data, menus, actions, APIs and process lifecycle.

## Security model

- Each plugin installation generates its own Ed25519 keypair. The private key belongs only to that installation and is stored durably outside its web root with owner-only permissions.
- Core generates a UUID `registration_id`. A plugin slug, display name, IP address, hostname or URL is never an identity or authenticator.
- HTTPS with normal certificate and hostname validation is mandatory. mTLS is not required.
- The Core Ed25519 public key MUST be pinned out-of-band. A key returned in a response is informational and MUST match the pin before its receipt signature is trusted.
- Approval and API enablement are distinct: `pending` -> `registered` (human approval) -> `enabled` (separate human action). `disabled` is reversible; `revoked` is terminal.
- A plugin may poll indefinitely using separate short-lived outbound requests. It must not hold a connection open while waiting.
- Every protected request has a fresh Ed25519 signature, timestamp and nonce. Core checks current durable status and scopes on every request. Bearer credentials are short-lived and registration-bound.
- Plugins are separate processes and deployments. Core does not start, stop, restart, signal or supervise plugin processes. Plugins do not share Core storage, database tables or private keys.

## Encoding and common rules

- UTF-8; Base64url uses the URL-safe alphabet without padding.
- Ed25519 public keys are 32 raw bytes; detached signatures are 64 raw bytes.
- `key_id` is the first 32 lowercase hexadecimal characters of SHA-256 over the raw public key.
- JSON transcripts are compact UTF-8 JSON with no insignificant whitespace, unescaped slashes and unescaped Unicode. Object member order is exactly the order shown. Floating-point values are forbidden.
- HTTP signatures cover the exact request target (path plus query, including query ordering) and SHA-256 of the exact transmitted body bytes.
- Timestamps are Unix seconds. Nonces are cryptographically random Base64url values and are retained by Core for replay protection.
- Core audience is configured `APP_URL` with trailing slash removed, never the plugin URL.

## 1. Initial registration

Plugin generates its keypair and sends `POST /api/v1/plugins/registrations`. The signed transcript binds display name, description, version, operator, deployment type, requested scopes, public key, nonce and timestamp. Core verifies proof of possession, enforces nonce uniqueness, and creates or returns the matching pending registration. Repeating the same key does not create another identity. A revoked key cannot register again.

Successful response is HTTP 202 with `success: true` and a Core-signed registration receipt (see §6). Registration does not enable API access.

## 2. Approval polling

`GET /api/v1/plugins/registrations/{registration_id}/status?key_id=...&nonce=...&timestamp=...&signature=...`

Query parameters are RFC 3986 encoded and ordered `key_id`, `nonce`, `timestamp`, `signature`. The signed transcript is:

```json
{"protocol":"yvsou-plugin-registration-poll-v1","registration_id":"CORE_UUID","key_id":"KEY_ID","nonce":"NONCE","timestamp":1800000000}
```

The plugin signs with its registered private key. Pending may remain pending for days or months. Polling is outbound, short-lived and can use backoff.

## 3. Runtime metadata

`POST /api/v1/plugins/runtime-metadata` publishes signed informational metadata such as the plugin's HTTPS endpoint. Metadata never establishes identity, grants access, or authorizes Core to initiate a connection to the plugin. The observed source IP is recorded separately.

## 4. Signed Core API requests and plugin credentials

Protected plugin requests include `X-Plugin-Registration-Id`, `X-Plugin-Key-Id`, `X-Plugin-Timestamp`, `X-Plugin-Nonce` and `X-Plugin-Signature`. The Ed25519 signature binds protocol version, uppercase method, exact path/query, body hash, registration UUID, key ID, timestamp, nonce and Core audience.

After enablement, `POST /api/v1/plugins/credentials` issues a short-lived bearer (10–300 seconds) and granted scopes. Do not log or persist plaintext bearer credentials. The bearer is bound to the signed registration/key identity. Core intersects credential scopes with current approved scopes and rejects disabled/revoked identities immediately.

## 5. Core-issued user delegation

A Core shortcode or filter dispatch may provide the plugin a short-lived `delegation_session_handle`. This handle is an opaque, short-lived session reference, not a bearer token and MUST NOT be sent to a business API or exposed to the browser.

For each individual Core business API operation, the plugin SDK requests a new single-use token:

`POST /api/v1/plugins/{plugin}/delegation-sessions/token`

The request is signed by the plugin identity and contains `session_handle`, `operation` and `resource`. Core verifies the session handle, current plugin registration and enabled state, approved plugin scope, exact resource, and the authenticated user's Core permission/policy. Only then does Core issue a short-lived, single-use user proxy token.

The plugin sends the token to the same shared Core business API route used by Vue, together with its plugin bearer credential and signed plugin identity, in `X-User-Proxy-Token`. The token is bound to one exact HTTP method and path and consumed once. Plugins MUST request a fresh token for every operation; they MUST NOT mint, reuse, persist or forward user tokens. Vue continues using its normal user bearer token. Invalid plugin identity headers never fall back to user-token authentication. Core remains the only authority for user permissions.

## 6. Core-signed receipts

Registration and polling responses contain `registration`, `core_public_key` and `signature`. The returned public key must match the out-of-band pin. Verify the Ed25519 signature over compact JSON serialization of the registration object, preserving member order, and verify protocol, Core key ID, registration ID, plugin key ID, deployment type, status, approved scopes and issue time before accepting any state.

Receipt member order: `protocol`, `core_key_id`, `registration_id`, `plugin_key_id`, `deployment_type`, `status`, `approved_scopes`, `issued_at`. Protocol value: `yvsou-plugin-approval-v1`.

## 7. Plugin Start menus and actions

Menus and actions are plugin-owned. Core requests a menu using `POST /api/v1/core/menu/tree`; the plugin returns a nested JSON menu manifest. Each node has a stable `id` and human-readable `label`. A branch has non-empty `children` and no `action`; a leaf has an `action` identifier and no children. IDs are unique within the tree. Maximum depth is 8 and maximum nodes per sibling list is 100. Every leaf action MUST be registered by the plugin. The SDK validates the full tree before returning it.

Core dispatches a selected leaf using `POST /api/v1/core/actions/execute` with `action` and bounded `arguments`. The plugin must independently verify the Core delegation, exact action resource and required scope, and execute only a locally registered handler. A menu entry is navigation metadata, not authorization. The plugin must enforce its own business rules on every action. Core sanitizes any HTML response before rendering it.

The menu tree is not persisted by Core. A plugin can change its menu without a Core release. Core renders the returned menu but does not implement plugin-specific menu items, business logic or workflows.

## 8. Shortcodes and filters

The SDK exposes delegated shortcode and filter endpoints. Each request binds the operation and exact registered shortcode/filter identifier into the Core-issued delegation. The plugin verifies the delegation before dispatching a locally registered handler. Unknown handlers and mismatched resources fail closed.

## 9. State transitions

| Current state | Action | New state | API access |
|---|---|---|---|
| pending | Admin approves | registered | No |
| registered | Admin enables | enabled | Yes, granted scopes only |
| enabled | Admin disables | disabled | No |
| disabled | Admin enables | enabled | Yes, granted scopes only |
| any non-revoked state | Admin revokes | revoked | No, terminal |

Approval never implies enablement. Revocation requires a new keypair and new registration. Plugin process lifecycle remains owner-managed.

## 10. Conformance requirements

Every SDK MUST test canonical transcript bytes; registration/poll/metadata signatures; receipt pinning and binding; durable identity reuse and fail-closed corruption; invalid signatures, stale timestamps, nonce replay, wrong audience/key/registration; credential identity binding, expiry, disablement and revocation; delegation session authorization, exact method/path binding and one-time consumption; and menu tree validation/action registration. SDKs must never bypass Core verification.
