# YVSOU Plugin SDK for PHP

PHP 8.2+, Composer and the Sodium extension are required.

Install the SDK in an independent plugin application:

```bash
composer require yvsou/plugin-sdk
```

Configure the Core HTTPS origin, the out-of-band pinned Core Ed25519 public key,
and a durable identity file outside the web root:

```dotenv
CORE_API_BASE_URL=https://core.example.test
PLUGIN_CORE_PUBLIC_KEY=BASE64URL_PINNED_CORE_PUBLIC_KEY
PLUGIN_IDENTITY_FILE=/var/lib/my-plugin/plugin-identity.json
```

The identity file is created with owner-only permissions. Back it up securely;
losing it means losing that plugin installation's registered identity.

## Minimal plugin

```php
use Yvsou\PluginSdk\Plugin;

$plugin = Plugin::create('myplugin', [
    'display_name' => 'My Plugin',
    'description' => 'An independent YVSOU plugin',
    'version' => '1.0.0',
    'operator' => 'Example',
    'deployment_type' => 'remote',
    'requested_scopes' => ['menus.read', 'actions.execute'],
]);

$plugin->register(); // First call submits; later calls poll the same registration.

$plugin
    ->menu([
        ['id' => 'workspace', 'label' => 'Workspace', 'children' => [
            ['id' => 'overview', 'label' => 'Overview', 'action' => 'workspace.overview'],
        ]],
    ])
    ->action('workspace.overview', static function (array $input, array $user): string {
        return '<main><h2>Workspace</h2><p>Plugin-owned page content.</p></main>';
    });
```

Your HTTP framework only needs to route the plugin protocol paths to
`$plugin->handle($method, $path, $headers, $rawBody)` and translate the
returned `status` and `body` to an HTTP response. The SDK verifies the
Core-issued delegation and dispatches only handlers registered by your app.
Laravel and native PHP use the same facade; framework-specific adapters can
be layered on top without changing the protocol or business code.

Supported SDK routes:

- `POST /api/v1/core/menu/tree`
- `POST /api/v1/core/actions/execute`
- `POST /api/v1/core/shortcodes/render`
- `POST /api/v1/core/filters/apply`

Each request requires a Core-issued one-time delegation token in the Bearer
header. Do not accept plugin-supplied user IDs or trust a menu selection as
authorization. Every action must validate its own business permissions.

## Shared Core APIs

Use `DelegatedCoreApiClient` from a handler to call a shared Core API. It
requests a fresh, single-use user proxy token for each exact operation and
resource. The plugin must have the relevant scope approved and the user must
have the corresponding Core permission.

```php
use Yvsou\PluginSdk\DelegatedCoreApiClient;

$core = new DelegatedCoreApiClient($plugin->registration(), 'myplugin');
$result = $core->request(
    $user['delegation_session_handle'],
    'posts.read',
    'GET',
    '/api/v1/posts',
);
```

See the repository root README and normative protocol specification for the
complete registration, credential, signature, delegation and conformance model.
