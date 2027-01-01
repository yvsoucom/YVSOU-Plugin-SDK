<?php
declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Yvsou\PluginSdk\Plugin;

final class RegisterPlugin extends Command
{
    protected $signature = 'yvsou:plugin-register';
    protected $description = 'Submit or poll this plugin registration with YVSOU Core';

    public function handle(Plugin $plugin): int
    {
        try {
            $this->line(json_encode($plugin->register(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}
