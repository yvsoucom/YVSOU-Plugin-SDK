# YVSOU Plugin SDK for PHP

PHP 8.2+, Composer and the Sodium extension are required.

Install the SDK:

```bash
composer require yvsou/plugin-sdk
```

Configure `CORE_API_BASE_URL`, `PLUGIN_CORE_PUBLIC_KEY` (pinned out-of-band),
and `PLUGIN_IDENTITY_FILE` (durable path outside the web root). The SDK
creates the Ed25519 identity file with owner-only permissions.

## Native PHP

```php
use Yvsou\PluginSdk\Plugin;
use Yvsou\PluginSdk\NativePhpAdapter;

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
        '<main><h2>Workspace</h2></main>'
    );

NativePhpAdapter::emit($plugin);
```

## Laravel

Extend `Yvsou\\PluginSdk\\Laravel\\PluginServiceProvider`, register your
provider with Laravel, and override `configurePlugin()` to declare your
plugin's menu and action handlers. The SDK registers its four protocol routes.
Publish/copy the configuration template from
`src/Laravel/config.php` to `config/yvsou-plugin.php` and fill in namespace,
registration details and Core settings.

The provider is an optional Laravel integration; the core SDK remains
framework-independent. Both native PHP and Laravel use the same Plugin facade
and protocol implementation.

## Shared Core APIs

Use `DelegatedCoreApiClient` inside an action handler. It obtains a fresh,
single-use user proxy token for each exact Core API operation and resource.
The plugin must have the relevant scope approved and the user must have the
corresponding Core permission.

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

Never expose delegation handles, plugin credentials or proxy tokens to the
browser. Never treat a menu item as authorization. The plugin must enforce its
own business permissions on every action.
