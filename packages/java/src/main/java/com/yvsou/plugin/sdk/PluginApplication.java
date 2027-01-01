/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import java.util.*;
import java.util.function.BiFunction;

/** High-level Java plugin facade; business handlers remain plugin-owned. */
public final class PluginApplication {
    @FunctionalInterface public interface ShortcodeHandler {
        String render(Map<String,Object> attributes, String content, Map<String,Object> user);
    }
    @FunctionalInterface public interface FilterHandler {
        Object apply(Object value, Map<String,Object> arguments, Map<String,Object> user);
    }

    private final String namespace;
    private final PluginClient client;
    private final LinkedHashMap<String,Object> details;
    private final Map<String,BiFunction<Map<String,Object>,Map<String,Object>,String>> actions = new LinkedHashMap<>();
    private final Map<String,ShortcodeHandler> shortcodes = new LinkedHashMap<>();
    private final Map<String,FilterHandler> filters = new LinkedHashMap<>();
    private List<Map<String,Object>> menu = List.of();

    public PluginApplication(String namespace, PluginClient client, LinkedHashMap<String,Object> details) {
        if (namespace == null || !namespace.matches("[a-z][a-z0-9_-]{1,63}") || client == null)
            throw new IllegalArgumentException("Invalid plugin application configuration.");
        this.namespace = namespace;
        this.client = client;
        this.details = new LinkedHashMap<>(details);
    }

    public Map<String,Object> register() { return client.register(details); }
    public Map<String,Object> poll() { return client.poll(); }
    public Map<String,Object> publishEndpoint(String httpsEndpoint) {
        if (httpsEndpoint == null || !httpsEndpoint.matches("https://[^/\\s]+(?:/[^?#]*)?"))
            throw new IllegalArgumentException("Plugin endpoint must be HTTPS.");
        LinkedHashMap<String,Object> metadata = new LinkedHashMap<>();
        metadata.put("endpoint", httpsEndpoint.replaceAll("/+$", ""));
        return client.updateRuntimeMetadata(metadata);
    }

    public PluginApplication menu(List<Map<String,Object>> tree) {
        this.menu = List.copyOf(tree);
        return this;
    }

    public PluginApplication action(String id, BiFunction<Map<String,Object>,Map<String,Object>,String> handler) {
        assertId(id);
        actions.put(id, Objects.requireNonNull(handler));
        return this;
    }

    public PluginApplication shortcode(String id, ShortcodeHandler handler) {
        assertId(id);
        shortcodes.put(id, Objects.requireNonNull(handler));
        return this;
    }

    public PluginApplication filter(String id, FilterHandler handler) {
        assertId(id);
        filters.put(id, Objects.requireNonNull(handler));
        return this;
    }

    public PluginApiKernel.Response handle(String method, String path, Map<String,String> headers, String rawBody) {
        return new PluginApiKernel(namespace, client, menu, actions, shortcodes, filters)
            .handle(method, path, headers, rawBody);
    }

    public PluginClient client() { return client; }

    private static void assertId(String id) {
        if (id == null || !id.matches("[a-z][a-z0-9_-]{0,63}"))
            throw new IllegalArgumentException("Invalid plugin handler identifier.");
    }
}
