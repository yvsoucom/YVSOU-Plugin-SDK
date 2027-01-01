# __DISPLAY_NAME__ (native PHP)

Independent PHP 8.2 plugin scaffold using the YVSOU Plugin SDK.

## Setup

1. Install PHP 8.2+, Composer and the Sodium extension.
2. Copy `.env.example` to your process environment. Set the real HTTPS Core URL, the Core public key obtained through a trusted out-of-band channel, and an identity-file path outside the web root.
3. Install dependencies: `composer install`.
4. Register once from the deployment environment: `php bin/register.php`. Registration can remain pending until a Core administrator approves it. Polling the same registration is safe by running this command again.
5. Run behind an HTTPS reverse proxy: `php -S 127.0.0.1:8080 -t public` (development only).

The SDK persists its Ed25519 identity. Back up and protect that file; do not regenerate it during deployment. Core approval and enabling are separate administrator decisions.

## Implement your plugin

Edit `src/plugin.php`. Add actions and menu nodes, and request only the scopes actually required. The plugin owns its database, business logic, storage and process. Never expose plugin credentials, identity material, delegation handles or one-time tokens to browsers.

For shared Core business APIs, use `DelegatedCoreApiClient` and request a new one-time token for each exact method/path operation. Core remains the authority for user identity and permissions.
