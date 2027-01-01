<?php
declare(strict_types=1);

use Yvsou\PluginSdk\Plugin;

function plugin_app(): Plugin
{
    $plugin = Plugin::create('__NAMESPACE__', [
        'display_name' => '__DISPLAY_NAME__',
        'description' => '__DISPLAY_NAME__ independent plugin',
        'version' => '1.0.0',
        'operator' => 'REPLACE_WITH_OPERATOR',
        'deployment_type' => 'remote',
        'requested_scopes' => ['menus.read', 'actions.execute'],
    ], [
        'core_url' => getenv('CORE_API_BASE_URL') ?: null,
        'identity_file' => getenv('PLUGIN_IDENTITY_FILE') ?: null,
        'core_public_key' => getenv('PLUGIN_CORE_PUBLIC_KEY') ?: null,
    ]);

    return $plugin
        ->menu([[
            'id' => 'home',
            'label' => 'Home',
            'action' => 'home.show',
        ]])
        ->action('home.show', static function (array $input, array $user): string {
            // Replace this with your plugin-owned business logic.
            return '<main><h2>__DISPLAY_NAME__</h2><p>Your plugin is running.</p></main>';
        });
}
