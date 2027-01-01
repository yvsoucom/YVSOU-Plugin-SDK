package com.example.plugins;

import com.yvsou.plugin.sdk.*;
import java.net.URI;
import java.nio.file.Path;
import java.util.*;

public final class PluginMain {
    public static void main(String[] args) throws Exception {
        String coreUrl = required("CORE_API_BASE_URL");
        String coreKey = required("PLUGIN_CORE_PUBLIC_KEY");
        Path identity = Path.of(required("PLUGIN_IDENTITY_FILE"));

        PluginClient client = new PluginClient(URI.create(coreUrl), identity, coreKey);
        LinkedHashMap<String,Object> details = new LinkedHashMap<>();
        details.put("display_name", "__DISPLAY_NAME__");
        details.put("description", "__DISPLAY_NAME__ independent plugin");
        details.put("version", "1.0.0");
        details.put("operator", "REPLACE_WITH_OPERATOR");
        details.put("deployment_type", "remote");
        details.put("requested_scopes", List.of("menus.read", "actions.execute"));

        PluginApplication plugin = new PluginApplication("__NAMESPACE__", client, details)
            .menu(List.of(Map.of("id", "home", "label", "Home", "action", "home.show")))
            .action("home.show", (input, user) ->
                "<main><h2>__DISPLAY_NAME__</h2><p>Your plugin is running.</p></main>");

        // Register/poll as a deployment task, not on every HTTP request.
        System.out.println(plugin.register());
        // Connect plugin.handle(...) to your chosen HTTP server/framework.
        // The SDK is framework-neutral and does not own your web server.
    }

    private static String required(String name) {
        String value = System.getenv(name);
        if (value == null || value.isBlank()) throw new IllegalStateException("Missing " + name);
        return value;
    }
}
