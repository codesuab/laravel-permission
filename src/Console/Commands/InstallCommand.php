<?php

namespace Codesuab\Permission\Console\Commands;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'permission:install {--force} {--seed}';
    protected $description = 'Install Laravel Permission';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        $this->call('vendor:publish', [
            '--tag' => 'permission-config',
            '--force' => $force,
        ]);

        $this->call('migrate', $force ? ['--force' => true] : []);

        if ($this->option('seed')) {
            $this->call('permission:seed');
        }

        $this->info('Laravel Permission installed.');

        return self::SUCCESS;
    }
}
