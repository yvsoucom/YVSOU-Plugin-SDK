/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import java.util.*;

/** Obtains a fresh Core-issued single-use user token for one exact API resource. */
public final class DelegationSessionClient {
    private final PluginClient plugin;
    private final String namespace;

    public DelegationSessionClient(PluginClient plugin, String namespace) {
        if (plugin == null || namespace == null || !namespace.matches("[a-z][a-z0-9_-]{1,63}"))
            throw new IllegalArgumentException("Invalid delegation session client configuration.");
        this.plugin = plugin;
        this.namespace = namespace;
    }

    public Map<String,Object> requestToken(String sessionHandle, String operation, String resource) {
        if (sessionHandle == null || !sessionHandle.matches("[A-Za-z0-9_-]{32,256}")
                || operation == null || !operation.matches("[a-z][a-z0-9._-]{0,95}")
                || resource == null || !resource.matches("api:(GET|POST|PUT|PATCH|DELETE):/api/v1/[A-Za-z0-9_/?=&%.-]+"))
            throw new IllegalArgumentException("Invalid delegation token request.");
        LinkedHashMap<String,Object> payload = new LinkedHashMap<>();
        payload.put("session_handle", sessionHandle);
        payload.put("operation", operation);
        payload.put("resource", resource);
        return plugin.signedRequest("POST", "/api/v1/plugins/" + namespace + "/delegation-sessions/token",
            Protocol.canonicalJson(payload), null, Map.of());
    }
}
