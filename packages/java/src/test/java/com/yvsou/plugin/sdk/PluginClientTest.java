/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import org.junit.jupiter.api.Test;
import java.net.URI;
import java.nio.file.*;
import static org.junit.jupiter.api.Assertions.*;

final class PluginClientTest {
    @Test
    void createsAndReusesDurableInstallationIdentity() throws Exception {
        var corePair = Protocol.newIdentity();
        String pinned = Protocol.encode(Protocol.rawPublicKey(corePair.getPublic()));
        Path directory = Files.createTempDirectory("yvsou-plugin-sdk");
        Path identity = directory.resolve("identity.json");

        PluginClient first = new PluginClient(URI.create("https://core.example.test"), identity, pinned);
        String firstKeyId = first.keyId();
        assertEquals("unregistered", first.status());
        assertTrue(Files.exists(identity));

        PluginClient second = new PluginClient(URI.create("https://core.example.test"), identity, pinned);
        assertEquals(firstKeyId, second.keyId());
        assertEquals("unregistered", second.status());
    }

    @Test
    void rejectsNonHttpsCoreOrigin() throws Exception {
        var pair = Protocol.newIdentity();
        String pinned = Protocol.encode(Protocol.rawPublicKey(pair.getPublic()));
        Path identity = Files.createTempDirectory("yvsou-plugin-sdk").resolve("identity.json");
        assertThrows(IllegalArgumentException.class,
            () -> new PluginClient(URI.create("http://core.example.test"), identity, pinned));
    }
}
