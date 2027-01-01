/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import java.util.*;

/** Shared Core API client that requests a fresh one-time user token per call. */
public final class DelegatedCoreApiClient {
    private final PluginClient plugin;
    private final String namespace;

    public DelegatedCoreApiClient(PluginClient plugin, String namespace) {
        if (plugin == null || namespace == null || !namespace.matches("[a-z][a-z0-9_-]{1,63}"))
            throw new IllegalArgumentException("Invalid delegated Core API client configuration.");
        this.plugin = plugin;
        this.namespace = namespace;
    }

    public Map<String,Object> request(String sessionHandle, String scope, String method, String path, Object payload) {
        String verb = method.toUpperCase(Locale.ROOT);
        if (!Set.of("GET","POST","PUT","PATCH","DELETE").contains(verb)
                || path == null || !path.matches("/api/v1/[A-Za-z0-9_/-]+")
                || sessionHandle == null || !sessionHandle.matches("[A-Za-z0-9_-]{32,256}")
                || scope == null || !scope.matches("[a-z][a-z0-9._-]{0,95}"))
            throw new IllegalArgumentException("Invalid delegated Core API request.");
        LinkedHashMap<String,Object> tokenRequest = new LinkedHashMap<>();
        tokenRequest.put("session_handle", sessionHandle);
        tokenRequest.put("operation", scope);
        tokenRequest.put("resource", "api:" + verb + ":" + path);
        Map<String,Object> issued = plugin.signedRequest("POST",
            "/api/v1/plugins/" + namespace + "/delegation-sessions/token",
            Protocol.canonicalJson(tokenRequest), null, Map.of());
        String proxy = Objects.toString(issued.get("delegation_token"), "");
        if (proxy.isEmpty()) throw new IllegalStateException("Core did not issue a one-time user token.");
        String credential = Objects.toString(plugin.issueCredential().get("access_token"), "");
        if (credential.isEmpty()) throw new IllegalStateException("Core did not issue a plugin credential.");
        String body = verb.equals("GET") && payload == null ? "" : Protocol.canonicalJson(payload);
        return plugin.signedRequest(verb, path, body, credential, Map.of("X-User-Proxy-Token", proxy));
    }
}
