/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import java.util.*;

/** Shared Core API client that requests a fresh one-time user token per call. */
public final class DelegatedCoreApiClient {
    private final PluginClient plugin;
    private final DelegationSessionClient sessions;

    public DelegatedCoreApiClient(PluginClient plugin, String namespace) {
        this.plugin = Objects.requireNonNull(plugin);
        this.sessions = new DelegationSessionClient(plugin, namespace);
    }

    public Map<String,Object> request(String sessionHandle, String scope, String method, String path, Object payload) {
        String verb = method.toUpperCase(Locale.ROOT);
        if (!Set.of("GET","POST","PUT","PATCH","DELETE").contains(verb)
                || path == null || !path.matches("/api/v1/[A-Za-z0-9_/?=&%.-]+"))
            throw new IllegalArgumentException("Invalid delegated Core API request.");
        String body = verb.equals("GET") && payload == null ? "" : Protocol.canonicalJson(payload);
        String resource = "api:" + verb + ":" + path;
        Map<String,Object> issued = sessions.requestToken(sessionHandle, scope, resource);
        String proxy = Objects.toString(issued.get("delegation_token"), "");
        if (proxy.isEmpty()) throw new IllegalStateException("Core did not issue a one-time user token.");
        String credential = Objects.toString(plugin.issueCredential().get("access_token"), "");
        if (credential.isEmpty()) throw new IllegalStateException("Core did not issue a plugin credential.");
        return plugin.callDelegatedApi(verb, path, body, credential, proxy);
    }
}
