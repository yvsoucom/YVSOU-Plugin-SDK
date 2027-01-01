# __DISPLAY_NAME__ (Java 17+)

Framework-neutral Java plugin scaffold.

1. Build and install the SDK locally from `packages/java` with `mvn install`, or consume the published SDK artifact when a stable release is available.
2. Set `CORE_API_BASE_URL`, `PLUGIN_CORE_PUBLIC_KEY` (pinned out-of-band), and `PLUGIN_IDENTITY_FILE` (durable path outside the web root).
3. Run `mvn package`. Run `PluginMain` once as a deployment registration task.
4. Implement an HTTP server/framework adapter that forwards method, path, headers and body to `PluginApplication.handle()`, then writes the returned status and JSON body.

Do not run registration on every incoming request. Persist the identity file across restarts and restrict it to the plugin service account. Core approval and API enabling are separate administrator decisions. The plugin owns its process, data and business logic.
