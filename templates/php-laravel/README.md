# __DISPLAY_NAME__ (Laravel)

Laravel integration scaffold for an independent YVSOU plugin.

1. Install PHP 8.2+, Composer and Sodium.
2. Run `composer install` and copy `.env.example` to your environment.
3. Set `CORE_API_BASE_URL`, the out-of-band pinned `PLUGIN_CORE_PUBLIC_KEY`, and a durable `PLUGIN_IDENTITY_FILE` outside the web root.
4. Add `App\\Providers\\YvsouPluginServiceProvider::class` to the Laravel provider list.
5. Keep the supplied `config/yvsou-plugin.php` and edit registration metadata/scopes.
6. Run `php artisan yvsou:plugin-register` from the deployment environment. It submits the initial registration and polls the same registration on subsequent runs.

The SDK service provider exposes the four plugin protocol endpoints. Put application-specific business routes behind your own Laravel middleware and authorization. Do not expose SDK credentials or delegation secrets to browsers.

Core approval and API enabling are separate administrator decisions. The plugin owns its process, data and business logic.
