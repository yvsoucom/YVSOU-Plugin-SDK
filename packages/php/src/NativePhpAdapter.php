<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

/** Minimal adapter for a native PHP front controller. */
final class NativePhpAdapter
{
    public static function emit(Plugin $plugin): void
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) $headers = [];
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $body = file_get_contents('php://input', false, null, 0, 262145);
        $result = $plugin->handle($method, is_string($path) ? $path : '/', $headers, is_string($body) ? $body : '');
        http_response_code($result['status']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($result['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
