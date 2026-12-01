<?php

namespace Alal\Zkteco\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'zkteco:install
        {--views : Also publish the Blade views}
        {--migrations : Publish the migrations instead of loading them from the package}
        {--no-migrate : Do not run the migrations}';

    protected $description = 'Publish the ZKTeco config (and optionally views / migrations) and run the migrations';

    public function handle(): int
    {
        $this->call('vendor:publish', ['--tag' => 'zkteco-config']);

        if ($this->option('views')) {
            $this->call('vendor:publish', ['--tag' => 'zkteco-views']);
        }

        if ($this->option('migrations')) {
            $this->call('vendor:publish', ['--tag' => 'zkteco-migrations']);
            $this->warn("Set 'run_migrations' => false in config/zkteco.php so they are not loaded twice.");
        }

        if (! $this->option('no-migrate') && $this->confirm('Run the migrations now?', true)) {
            $this->call('migrate');
        }

        $prefix = trim((string) config('zkteco.routes.prefix', 'zkteco'), '/');

        $this->newLine();
        $this->info('ZKTeco installed.');
        $this->line('  Dashboard:     ' . url($prefix));
        $this->line('  Push (ADMS):   set the device Cloud Server to this server IP:port (path /iclock is automatic)');
        $this->line('  Sync now:      php artisan zkteco:sync --today');
        $this->line('  Scheduler:     php artisan schedule:work   (or the schedule:run cron entry)');

        return self::SUCCESS;
    }
}
