<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/plugin.php';

use Yvsou\PluginSdk\NativePhpAdapter;

NativePhpAdapter::emit(plugin_app());
