/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import java.time.Instant;
import java.util.*;
import java.util.function.BiFunction;

/** Delegation-verifying menu, action, shortcode and filter HTTP boundary. */
public final class PluginApiKernel {
    private static final ObjectMapper JSON = new ObjectMapper();
    private static final TypeReference<LinkedHashMap<String,Object>> MAP = new TypeReference<>() {};
    public record Response(int status, Map<String,Object> body) {}
    private final String namespace;
    private final PluginClient client;
    private final List<Map<String,Object>> menu;
    private final Map<String,BiFunction<Map<String,Object>,Map<String,Object>,String>> actions;
    private final Map<String,PluginApplication.ShortcodeHandler> shortcodes;
    private final Map<String,PluginApplication.FilterHandler> filters;

    public PluginApiKernel(String namespace, PluginClient client, List<Map<String,Object>> menu,
            Map<String,BiFunction<Map<String,Object>,Map<String,Object>,String>> actions,
            Map<String,PluginApplication.ShortcodeHandler> shortcodes,
            Map<String,PluginApplication.FilterHandler> filters) {
        this.namespace = Objects.requireNonNull(namespace);
        this.client = Objects.requireNonNull(client);
        this.menu = List.copyOf(menu);
        this.actions = Map.copyOf(actions);
        this.shortcodes = Map.copyOf(shortcodes);
        this.filters = Map.copyOf(filters);
    }

    public Response handle(String method, String path, Map<String,String> headers, String rawBody) {
        if (!"POST".equalsIgnoreCase(method)) return response(405, "method_not_allowed");
        if (rawBody == null || rawBody.getBytes(java.nio.charset.StandardCharsets.UTF_8).length > 262144)
            return response(413, "request_too_large");
        String authorization = headers.entrySet().stream()
            .filter(e -> e.getKey().equalsIgnoreCase("Authorization")).map(Map.Entry::getValue).findFirst().orElse("");
        if (!authorization.matches("Bearer [A-Za-z0-9_-]{32,256}")) return response(401, "delegation_required");
        String token = authorization.substring(7);
        LinkedHashMap<String,Object> payload;
        try { payload = JSON.readValue(rawBody, MAP); }
        catch (Exception e) { return response(400, "invalid_json"); }

        String operation, resource, tag = Objects.toString(payload.get("tag"), "");
        if ("/api/v1/core/menu/tree".equals(path)) {
            operation = "menus.read"; resource = "menu:tree";
        } else if ("/api/v1/core/actions/execute".equals(path)) {
            String action = Objects.toString(payload.get("action"), "");
            if (!validId(action)) return response(400, "invalid_resource");
            operation = "actions.execute"; resource = "action:" + action;
        } else if ("/api/v1/core/shortcodes/render".equals(path)) {
            if (!validId(tag)) return response(400, "invalid_resource");
            operation = "shortcodes.render"; resource = "shortcode:" + tag;
        } else if ("/api/v1/core/filters/apply".equals(path)) {
            if (!validId(tag)) return response(400, "invalid_resource");
            operation = "filters.apply"; resource = "filter:" + tag;
        } else return response(404, "not_found");

        Map<String,Object> claims;
        try { claims = verify(token, operation, resource); }
        catch (RuntimeException e) { return response(401, "delegation_invalid"); }

        if ("menus.read".equals(operation)) {
            if (!validTree(menu, 0, new HashSet<>()) || !actionsRegistered(menu))
                return response(500, "invalid_menu_manifest");
            return new Response(200, Map.of("menu", menu));
        }
        if ("actions.execute".equals(operation)) {
            Object rawArgs = payload.getOrDefault("arguments", Map.of());
            if (!(rawArgs instanceof Map<?,?> map) || map.size() > 32) return response(400, "invalid_action_arguments");
            @SuppressWarnings("unchecked") Map<String,Object> args = (Map<String,Object>) map;
            var handler = actions.get(Objects.toString(payload.get("action")));
            if (handler == null) return response(404, "action_not_found");
            try {
                String html = handler.apply(args, claims);
                if (html == null || html.getBytes(java.nio.charset.StandardCharsets.UTF_8).length > 131072)
                    return response(500, "invalid_action_result");
                return new Response(200, Map.of("html", html));
            } catch (RuntimeException e) { return response(500, "action_failed"); }
        }
        if ("shortcodes.render".equals(operation)) {
            Object attrs = payload.getOrDefault("attributes", Map.of());
            String content = Objects.toString(payload.getOrDefault("content", ""));
            if (!(attrs instanceof Map<?,?> map) || content.length() > 65536) return response(400, "invalid_shortcode_payload");
            @SuppressWarnings("unchecked") Map<String,Object> attributes = (Map<String,Object>) map;
            var handler = shortcodes.get(tag);
            if (handler == null) return response(404, "shortcode_not_found");
            try {
                String html = handler.render(attributes, content, claims);
                if (html == null || html.getBytes(java.nio.charset.StandardCharsets.UTF_8).length > 131072)
                    return response(500, "invalid_shortcode_result");
                return new Response(200, Map.of("html", html));
            } catch (RuntimeException e) { return response(500, "shortcode_failed"); }
        }
        Object value = payload.get("value");
        Object rawArgs = payload.getOrDefault("arguments", Map.of());
        if (!payload.containsKey("value") || !(rawArgs instanceof Map<?,?> map) || map.size() > 32)
            return response(400, "invalid_filter_payload");
        @SuppressWarnings("unchecked") Map<String,Object> args = (Map<String,Object>) map;
        var handler = filters.get(tag);
        if (handler == null) return response(404, "filter_not_found");
        try {
            LinkedHashMap<String,Object> result = new LinkedHashMap<>();
            result.put("value", handler.apply(value, args, claims));
            return new Response(200, result);
        } catch (RuntimeException e) { return response(500, "filter_failed"); }
    }

    private Map<String,Object> verify(String token, String operation, String resource) {
        Map<String,Object> claims = client.introspectDelegation(namespace, token);
        if (!Boolean.TRUE.equals(claims.get("success")) || !namespace.equals(claims.get("plugin"))
                || !(claims.get("subject_id") instanceof Number n) || n.longValue() < 1
                || !(claims.get("scopes") instanceof List<?> scopes) || !scopes.contains(operation)
                || !resource.equals(claims.get("resource")))
            throw new IllegalArgumentException("Delegation claims do not authorize this operation.");
        try {
            if (Instant.parse(Objects.toString(claims.get("expires_at"))).getEpochSecond() <= Instant.now().getEpochSecond())
                throw new IllegalArgumentException("Delegation expired.");
        } catch (java.time.DateTimeException e) { throw new IllegalArgumentException("Invalid delegation expiry.", e); }
        return claims;
    }

    private boolean validTree(List<Map<String,Object>> nodes, int depth, Set<String> ids) {
        if (depth > 8 || nodes.size() > 100) return false;
        for (Map<String,Object> node : nodes) {
            Object id = node.get("id"), label = node.get("label");
            if (!(id instanceof String s) || !validId(s) || !ids.add(s)
                    || !(label instanceof String text) || text.isBlank() || text.length() > 120) return false;
            Object children = node.getOrDefault("children", List.of());
            Object action = node.get("action");
            if (!(children instanceof List<?> list)) return false;
            if (!list.isEmpty()) {
                if (action != null) return false;
                List<Map<String,Object>> nested = new ArrayList<>();
                for (Object child : list) {
                    if (!(child instanceof Map<?,?> map)) return false;
                    @SuppressWarnings("unchecked") Map<String,Object> typed = (Map<String,Object>) map;
                    nested.add(typed);
                }
                if (!validTree(nested, depth + 1, ids)) return false;
            } else if (!(action instanceof String a) || !validId(a)) return false;
        }
        return true;
    }

    private boolean actionsRegistered(List<Map<String,Object>> nodes) {
        for (Map<String,Object> node : nodes) {
            Object children = node.getOrDefault("children", List.of());
            if (children instanceof List<?> list && !list.isEmpty()) {
                List<Map<String,Object>> nested = new ArrayList<>();
                for (Object child : list) {
                    @SuppressWarnings("unchecked") Map<String,Object> typed = (Map<String,Object>) child;
                    nested.add(typed);
                }
                if (!actionsRegistered(nested)) return false;
            } else if (!actions.containsKey(node.get("action"))) return false;
        }
        return true;
    }

    private boolean validId(String value) { return value != null && value.matches("[a-z][a-z0-9_-]{0,63}"); }
    private Response response(int status, String error) { return new Response(status, Map.of("error", error)); }
}
