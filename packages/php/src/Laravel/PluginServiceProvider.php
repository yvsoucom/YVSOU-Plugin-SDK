<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk\Laravel;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Yvsou\PluginSdk\Plugin;

/**
 * Extend this provider in a Laravel plugin application. Put plugin identity
 * and Core settings in config/yvsou-plugin.php, then define menus/actions in
 * configurePlugin(); the SDK registers the protocol routes.
 */
abstract class PluginServiceProvider extends ServiceProvider
{
    protected function configurePlugin(Plugin $plugin): void {}

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config.php', 'yvsou-plugin-defaults');
        $this->app->singleton(Plugin::class, function ($app): Plugin {
            $config = $app['config']->get('yvsou-plugin', []);
            if (!is_array($config) || !is_array($config['registration'] ?? null)) {
                throw new \RuntimeException('Configure yvsou-plugin.registration in the Laravel application.');
            }
            $plugin = Plugin::create(
                (string) ($config['namespace'] ?? ''),
                $config['registration'],
                is_array($config['core'] ?? null) ? $config['core'] : [],
            );
            $this->configurePlugin($plugin);
            return $plugin;
        });
    }

    public function boot(): void
    {
        foreach ([
            '/api/v1/core/menu/tree',
            '/api/v1/core/actions/execute',
            '/api/v1/core/shortcodes/render',
            '/api/v1/core/filters/apply',
        ] as $path) {
            Route::post($path, function (Request $request) {
                $headers = [];
                foreach ($request->headers->all() as $name => $values) {
                    $headers[$name] = is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
                }
                $result = $this->app->make(Plugin::class)->handle(
                    $request->method(),
                    $request->getPathInfo(),
                    $headers,
                    $request->getContent(),
                );
                return response()->json($result['body'], $result['status'])
                    ->header('Cache-Control', 'no-store');
            })->withoutMiddleware(['web']);
        }
    }
}
