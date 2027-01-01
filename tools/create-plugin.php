<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This command must run in CLI mode.\n");
    exit(2);
}

[$script, $kind, $namespace, $destination] = array_pad($argv, 4, null);
$templates = ['php-native', 'php-laravel', 'java'];
if (!in_array($kind, $templates, true) || !is_string($namespace)
    || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $namespace)
    || !is_string($destination) || trim($destination) === '') {
    fwrite(STDERR, "Usage: php tools/create-plugin.php <php-native|php-laravel|java> <namespace> <destination>\n");
    exit(2);
}

$root = dirname(__DIR__);
$source = $root . '/templates/' . $kind;
$target = rtrim($destination, DIRECTORY_SEPARATOR);
if (!is_dir($source)) {
    fwrite(STDERR, "Template not found: {$kind}\n");
    exit(2);
}
if (file_exists($target)) {
    fwrite(STDERR, "Destination already exists; refusing to overwrite: {$target}\n");
    exit(2);
}

$display = ucwords(str_replace(['-', '_'], ' ', $namespace));
$replace = ['__NAMESPACE__' => $namespace, '__DISPLAY_NAME__' => $display];
$copy = function (string $from, string $to) use (&$copy, $replace): void {
    if (is_dir($from)) {
        if (!mkdir($to, 0755, true) && !is_dir($to)) {
            throw new RuntimeException("Cannot create directory: {$to}");
        }
        foreach (scandir($from) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $copy($from . DIRECTORY_SEPARATOR . $entry, $to . DIRECTORY_SEPARATOR . $entry);
        }
        return;
    }
    $content = file_get_contents($from);
    if (!is_string($content)) throw new RuntimeException("Cannot read template: {$from}");
    $content = strtr($content, $replace);
    if (file_put_contents($to, $content, LOCK_EX) === false) {
        throw new RuntimeException("Cannot write generated file: {$to}");
    }
};
try {
    $copy($source, $target);
    fwrite(STDOUT, "Created {$kind} plugin at {$target}\n");
    fwrite(STDOUT, "Next: read {$target}/README.md and configure the Core URL, pinned Core key, and durable identity path.\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
