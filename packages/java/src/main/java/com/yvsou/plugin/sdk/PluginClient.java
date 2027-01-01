/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
package com.yvsou.plugin.sdk;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import java.io.IOException;
import java.net.URI;
import java.net.URLEncoder;
import java.net.http.*;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.nio.file.attribute.PosixFilePermission;
import java.security.*;
import java.security.spec.*;
import java.time.Duration;
import java.util.*;

/** Java client for durable identity, signed registration, polling and Core requests. */
public final class PluginClient {
    private static final ObjectMapper JSON = new ObjectMapper();
    private static final TypeReference<LinkedHashMap<String,Object>> MAP = new TypeReference<>() {};
    private static final byte[] ED25519_PREFIX = new byte[] {0x30,0x2a,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,0x03,0x21,0x00};
    private final URI core;
    private final Path identityFile;
    private final PublicKey pinnedCoreKey;
    private final HttpClient http;
    private KeyPair identity;
    private String registrationId;
    private String status = "unregistered";
    private String deploymentType = "remote";
    private List<String> requestedScopes = List.of();
    private List<String> approvedScopes = List.of();

    public PluginClient(URI core, Path identityFile, String pinnedCoreKey) {
        if (core == null || !"https".equalsIgnoreCase(core.getScheme()) || core.getHost() == null
                || core.getUserInfo() != null || core.getQuery() != null || core.getFragment() != null)
            throw new IllegalArgumentException("Core URL must be an HTTPS origin.");
        this.core = URI.create(core.toString().replaceAll("/+$", ""));
        this.identityFile = Objects.requireNonNull(identityFile);
        try {
            byte[] raw = Protocol.decode(pinnedCoreKey);
            if (raw.length != 32) throw new IllegalArgumentException("Invalid pinned Core public key.");
            this.pinnedCoreKey = KeyFactory.getInstance("Ed25519").generatePublic(new X509EncodedKeySpec(concat(ED25519_PREFIX, raw)));
            this.http = HttpClient.newBuilder().connectTimeout(Duration.ofSeconds(10))
                .followRedirects(HttpClient.Redirect.NEVER).build();
            loadOrCreateIdentity();
        } catch (GeneralSecurityException | IOException e) {
            throw new IllegalStateException("Cannot initialize plugin identity.", e);
        }
    }

    public synchronized Map<String,Object> register(LinkedHashMap<String,Object> details) {
        if (registrationId != null) return poll();
        List<String> scopes = stringList(details.getOrDefault("requested_scopes", List.of()));
        String deployment = Objects.toString(details.getOrDefault("deployment_type", "remote"));
        if (!Set.of("local", "remote").contains(deployment)) throw new IllegalArgumentException("Invalid deployment type.");
        LinkedHashMap<String,Object> normalized = new LinkedHashMap<>();
        normalized.put("display_name", clean(details.get("display_name")));
        normalized.put("description", clean(details.getOrDefault("description", "")));
        normalized.put("version", clean(details.getOrDefault("version", "")));
        normalized.put("operator", clean(details.getOrDefault("operator", "")));
        normalized.put("deployment_type", deployment);
        normalized.put("requested_scopes", scopes);
        String nonce = nonce();
        long timestamp = java.time.Instant.now().getEpochSecond();
        String publicKey = Protocol.encode(Protocol.rawPublicKey(identity.getPublic()));
        String transcript = Protocol.registrationTranscript(normalized, publicKey, nonce, timestamp);
        LinkedHashMap<String,Object> payload = new LinkedHashMap<>(normalized);
        payload.put("public_key", publicKey);
        payload.put("nonce", nonce);
        payload.put("timestamp", timestamp);
        payload.put("signature", Protocol.sign(transcript, identity.getPrivate()));
        Map<String,Object> response = send("POST", "/api/v1/plugins/registrations", Protocol.canonicalJson(payload), Map.of());
        acceptReceipt(response, null, deployment, scopes);
        return receipt(response);
    }

    public synchronized Map<String,Object> poll() {
        if (registrationId == null) throw new IllegalStateException("Plugin registration is not initialized.");
        String nonce = nonce();
        long timestamp = java.time.Instant.now().getEpochSecond();
        String keyId = Protocol.keyId(identity.getPublic());
        String transcript = Protocol.pollTranscript(registrationId, keyId, nonce, timestamp);
        String query = "key_id=" + enc(keyId) + "&nonce=" + enc(nonce) + "&timestamp=" + timestamp
            + "&signature=" + enc(Protocol.sign(transcript, identity.getPrivate()));
        Map<String,Object> response = send("GET", "/api/v1/plugins/registrations/" + enc(registrationId) + "/status?" + query, "", Map.of());
        acceptReceipt(response, registrationId, deploymentType, requestedScopes);
        return receipt(response);
    }

    public synchronized Map<String,Object> updateRuntimeMetadata(LinkedHashMap<String,Object> metadata) {
        if (registrationId == null) throw new IllegalStateException("Plugin registration is not initialized.");
        String nonce = nonce();
        long timestamp = java.time.Instant.now().getEpochSecond();
        String keyId = keyId();
        String transcript = Protocol.metadataTranscript(registrationId, keyId, metadata, nonce, timestamp);
        LinkedHashMap<String,Object> payload = new LinkedHashMap<>();
        payload.put("key_id", keyId);
        payload.put("metadata", metadata);
        payload.put("nonce", nonce);
        payload.put("timestamp", timestamp);
        payload.put("signature", Protocol.sign(transcript, identity.getPrivate()));
        Map<String,Object> response = send("POST", "/api/v1/plugins/runtime-metadata", Protocol.canonicalJson(payload), Map.of());
        acceptReceipt(response, registrationId, deploymentType, requestedScopes);
        return receipt(response);
    }

    public synchronized Map<String,Object> issueCredential() {
        if (!"enabled".equals(status)) throw new IllegalStateException("Core API access is not enabled.");
        return signedRequest("POST", "/api/v1/plugins/credentials", "", null, Map.of());
    }

    public synchronized Map<String,Object> signedRequest(String method, String path, String body,
                                                           String bearer, Map<String,String> extraHeaders) {
        if (registrationId == null) throw new IllegalStateException("Plugin is not registered.");
        String verb = method.toUpperCase(Locale.ROOT);
        long timestamp = java.time.Instant.now().getEpochSecond();
        String nonce = nonce();
        String keyId = Protocol.keyId(identity.getPublic());
        String transcript = Protocol.requestTranscript(verb, path, body.getBytes(StandardCharsets.UTF_8),
            registrationId, keyId, timestamp, nonce, core.toString());
        Map<String,String> headers = new LinkedHashMap<>();
        headers.put("X-Plugin-Registration-Id", registrationId);
        headers.put("X-Plugin-Key-Id", keyId);
        headers.put("X-Plugin-Timestamp", Long.toString(timestamp));
        headers.put("X-Plugin-Nonce", nonce);
        headers.put("X-Plugin-Signature", Protocol.sign(transcript, identity.getPrivate()));
        if (bearer != null) headers.put("Authorization", "Bearer " + bearer);
        headers.putAll(extraHeaders);
        return send(verb, path, body, headers);
    }

    public synchronized Map<String,Object> callDelegatedApi(String method, String path, String body,
            String pluginCredential, String userProxyToken) {
        if (pluginCredential == null || pluginCredential.isBlank() || userProxyToken == null
                || userProxyToken.isBlank() || userProxyToken.length() > 256)
            throw new IllegalArgumentException("Plugin credential and one-time user token are required.");
        return signedRequest(method, path, body, pluginCredential, Map.of("X-User-Proxy-Token", userProxyToken));
    }

    public synchronized Map<String,Object> introspectDelegation(String namespace, String token) {
        if (namespace == null || !namespace.matches("[a-z][a-z0-9_-]{1,63}") || token == null || token.isBlank() || token.length() > 256)
            throw new IllegalArgumentException("Invalid delegation introspection request.");
        return signedRequest("POST", "/api/v1/plugins/" + enc(namespace) + "/introspect",
            Protocol.canonicalJson(Map.of("delegation_token", token)), null, Map.of());
    }

    public String registrationId() { return registrationId; }
    public String status() { return status; }
    public List<String> approvedScopes() { return List.copyOf(approvedScopes); }
    public String keyId() { return Protocol.keyId(identity.getPublic()); }

    private Map<String,Object> send(String method, String target, String body, Map<String,String> headers) {
        try {
            HttpRequest.Builder request = HttpRequest.newBuilder(core.resolve(target))
                .timeout(Duration.ofSeconds(15)).header("Accept", "application/json");
            headers.forEach(request::header);
            if (!body.isEmpty()) request.header("Content-Type", "application/json");
            request.method(method, body.isEmpty() ? HttpRequest.BodyPublishers.noBody()
                : HttpRequest.BodyPublishers.ofString(body, StandardCharsets.UTF_8));
            HttpResponse<String> response = http.send(request.build(), HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
            if (response.body().length() > 1_048_576 || response.statusCode() < 200 || response.statusCode() >= 300)
                throw new IllegalStateException("Core rejected plugin request (HTTP " + response.statusCode() + ").");
            LinkedHashMap<String,Object> parsed = JSON.readValue(response.body(), MAP);
            if (!Boolean.TRUE.equals(parsed.get("success"))) throw new IllegalStateException("Core returned an unsuccessful response.");
            return parsed;
        } catch (IOException e) {
            throw new IllegalStateException("Core returned invalid JSON or the request failed.", e);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
            throw new IllegalStateException("Core request interrupted.", e);
        }
    }

    private void acceptReceipt(Map<String,Object> response, String expectedId, String expectedDeployment, List<String> expectedScopes) {
        Object raw = response.get("registration");
        if (!(raw instanceof LinkedHashMap<?,?>)) throw new IllegalStateException("Missing Core registration receipt.");
        @SuppressWarnings("unchecked") LinkedHashMap<String,Object> receipt = (LinkedHashMap<String,Object>) raw;
        String returnedKey = Objects.toString(response.get("core_public_key"), "");
        if (!MessageDigest.isEqual(Protocol.decode(returnedKey), Protocol.rawPublicKey(pinnedCoreKey))
                || !Protocol.verifyReceipt(receipt, Objects.toString(response.get("signature"), ""), pinnedCoreKey))
            throw new IllegalStateException("Core receipt signature or pinned key is invalid.");
        String id = Objects.toString(receipt.get("registration_id"), "");
        String pluginKey = Objects.toString(receipt.get("plugin_key_id"), "");
        String deployment = Objects.toString(receipt.get("deployment_type"), "");
        String newStatus = Objects.toString(receipt.get("status"), "");
        List<String> scopes = stringList(receipt.get("approved_scopes"));
        if (!id.matches("[0-9a-fA-F-]{36}") || !keyId().equals(pluginKey)
                || !Set.of("local", "remote").contains(deployment)
                || !Set.of("pending", "registered", "enabled", "disabled", "revoked").contains(newStatus)
                || (expectedId != null && !expectedId.equals(id))
                || (expectedDeployment != null && !expectedDeployment.equals(deployment))
                || !new HashSet<>(expectedScopes).containsAll(scopes))
            throw new IllegalStateException("Core receipt is not bound to this plugin identity/request.");
        registrationId = id;
        deploymentType = deployment;
        status = newStatus;
        approvedScopes = scopes;
        requestedScopes = List.copyOf(expectedScopes);
        persist();
    }

    @SuppressWarnings("unchecked")
    private Map<String,Object> receipt(Map<String,Object> response) { return (Map<String,Object>) response.get("registration"); }

    private void loadOrCreateIdentity() throws IOException, GeneralSecurityException {
        Path parent = identityFile.toAbsolutePath().getParent();
        if (parent != null) Files.createDirectories(parent);
        if (Files.exists(identityFile)) {
            Map<String,Object> state = JSON.readValue(Files.readString(identityFile), MAP);
            byte[] pub = Base64.getDecoder().decode(Objects.toString(state.get("public_key")));
            byte[] priv = Base64.getDecoder().decode(Objects.toString(state.get("private_key")));
            KeyFactory factory = KeyFactory.getInstance("Ed25519");
            PublicKey publicKey = factory.generatePublic(new X509EncodedKeySpec(pub));
            PrivateKey privateKey = factory.generatePrivate(new PKCS8EncodedKeySpec(priv));
            byte[] challenge = "yvsou-plugin-identity-check".getBytes(StandardCharsets.UTF_8);
            String proof = Protocol.sign(Base64.getEncoder().encodeToString(challenge), privateKey);
            if (!Protocol.verify(Base64.getEncoder().encodeToString(challenge), proof, publicKey))
                throw new IllegalStateException("Persisted Ed25519 keypair is invalid.");
            identity = new KeyPair(publicKey, privateKey);
            registrationId = (String) state.get("registration_id");
            status = Objects.toString(state.getOrDefault("status", "unregistered"));
            deploymentType = Objects.toString(state.getOrDefault("deployment_type", "remote"));
            requestedScopes = stringList(state.getOrDefault("requested_scopes", List.of()));
            approvedScopes = stringList(state.getOrDefault("approved_scopes", List.of()));
            return;
        }
        identity = Protocol.newIdentity();
        persist();
    }

    private void persist() {
        try {
            LinkedHashMap<String,Object> state = new LinkedHashMap<>();
            state.put("public_key", Base64.getEncoder().encodeToString(identity.getPublic().getEncoded()));
            state.put("private_key", Base64.getEncoder().encodeToString(identity.getPrivate().getEncoded()));
            state.put("registration_id", registrationId);
            state.put("status", status);
            state.put("deployment_type", deploymentType);
            state.put("requested_scopes", requestedScopes);
            state.put("approved_scopes", approvedScopes);
            Path temp = identityFile.resolveSibling(identityFile.getFileName() + ".tmp-" + UUID.randomUUID());
            Files.writeString(temp, Protocol.canonicalJson(state), StandardCharsets.UTF_8, StandardOpenOption.CREATE_NEW);
            try { Files.setPosixFilePermissions(temp, EnumSet.of(PosixFilePermission.OWNER_READ, PosixFilePermission.OWNER_WRITE)); }
            catch (UnsupportedOperationException ignored) { /* Protect this file using platform ACLs. */ }
            try { Files.move(temp, identityFile, StandardCopyOption.ATOMIC_MOVE, StandardCopyOption.REPLACE_EXISTING); }
            catch (AtomicMoveNotSupportedException e) { Files.move(temp, identityFile, StandardCopyOption.REPLACE_EXISTING); }
        } catch (IOException e) { throw new IllegalStateException("Cannot securely persist plugin identity.", e); }
    }

    private static String clean(Object value) { return Objects.toString(value, "").strip(); }
    private static List<String> stringList(Object value) {
        if (!(value instanceof List<?> list)) throw new IllegalArgumentException("Expected a string list.");
        List<String> result = new ArrayList<>();
        for (Object item : list) {
            if (!(item instanceof String s) || !s.matches("[a-z][a-z0-9._-]{0,95}") || result.contains(s))
                throw new IllegalArgumentException("Invalid or duplicate scope.");
            result.add(s);
        }
        return List.copyOf(result);
    }
    private static String nonce() { byte[] bytes = new byte[24]; new SecureRandom().nextBytes(bytes); return Protocol.encode(bytes); }
    private static String enc(String value) { return URLEncoder.encode(value, StandardCharsets.UTF_8).replace("+", "%20"); }
    private static byte[] concat(byte[] a, byte[] b) { byte[] out = Arrays.copyOf(a, a.length + b.length); System.arraycopy(b,0,out,a.length,b.length); return out; }
}
