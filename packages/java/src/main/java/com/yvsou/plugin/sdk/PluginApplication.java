/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import java.util.*;
import java.util.function.BiFunction;

/** High-level Java plugin facade; business handlers remain in the plugin application. */
public final class PluginApplication {
    private final String namespace;
    private final PluginClient client;
    private final LinkedHashMap<String,Object> details;
    private final Map<String,BiFunction<Map<String,Object>,Map<String,Object>,String>> actions = new LinkedHashMap<>();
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

    public PluginApplication menu(List<Map<String,Object>> tree) {
        this.menu = List.copyOf(tree);
        return this;
    }

    public PluginApplication action(String id, BiFunction<Map<String,Object>,Map<String,Object>,String> handler) {
        if (id == null || !id.matches("[a-z][a-z0-9_-]{0,63}") || handler == null)
            throw new IllegalArgumentException("Invalid plugin action.");
        actions.put(id, handler);
        return this;
    }

    public PluginApiKernel.Response handle(String method, String path, Map<String,String> headers, String rawBody) {
        return new PluginApiKernel(namespace, client, menu, actions).handle(method, path, headers, rawBody);
    }

    public PluginClient client() { return client; }
}
