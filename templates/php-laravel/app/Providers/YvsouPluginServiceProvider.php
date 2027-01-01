<?php
declare(strict_types=1);

namespace App\Providers;

use Yvsou\PluginSdk\Plugin;
use Yvsou\PluginSdk\Laravel\PluginServiceProvider;

final class YvsouPluginServiceProvider extends PluginServiceProvider
{
    protected function configurePlugin(Plugin $plugin): void
    {
        $plugin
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
}
