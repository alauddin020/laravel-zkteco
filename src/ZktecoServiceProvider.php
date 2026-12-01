<?php

namespace Alal\Zkteco;

use Alal\Zkteco\Console\InstallCommand;
use Alal\Zkteco\Console\SyncCommand;
use Alal\Zkteco\Console\TestConnectionCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ZktecoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/zkteco.php', 'zkteco');

        $this->app->singleton(ZktecoManager::class, fn ($app) => new ZktecoManager($app['config']->get('zkteco', [])));
        $this->app->alias(ZktecoManager::class, 'zkteco');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'zkteco');

        if (config('zkteco.run_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }

        $this->registerRoutes();
        $this->registerSchedule();

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                SyncCommand::class,
                TestConnectionCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/zkteco.php' => config_path('zkteco.php'),
            ], 'zkteco-config');

            // publishesMigrations() (Laravel 11+) renames the files with the current date
            $migrations = [__DIR__ . '/../database/migrations' => database_path('migrations')];
            method_exists($this, 'publishesMigrations')
                ? $this->publishesMigrations($migrations, 'zkteco-migrations')
                : $this->publishes($migrations, 'zkteco-migrations');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/zkteco'),
            ], 'zkteco-views');

            $this->publishes([
                __DIR__ . '/../routes/web.php'    => base_path('routes/zkteco.php'),
                __DIR__ . '/../routes/iclock.php' => base_path('routes/zkteco-iclock.php'),
            ], 'zkteco-routes');
        }
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        if (config('zkteco.routes.enabled', true)) {
            Route::middleware(config('zkteco.routes.middleware', ['web', 'auth']))
                ->prefix(trim((string) config('zkteco.routes.prefix', 'zkteco'), '/'))
                ->name(config('zkteco.routes.name', 'zkteco.'))
                ->group(__DIR__ . '/../routes/web.php');
        }

        // Device firmware always calls /iclock/..., so no prefix here.
        if (config('zkteco.iclock.enabled', true)) {
            Route::middleware(config('zkteco.iclock.middleware', []))
                ->group(__DIR__ . '/../routes/iclock.php');
        }
    }

    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (! config('zkteco.schedule.enabled', true)) {
                return;
            }

            if ($cron = config('zkteco.schedule.today')) {
                $schedule->command('zkteco:sync --today')
                    ->cron($cron)
                    ->withoutOverlapping()
                    ->runInBackground();
            }

            if ($at = config('zkteco.schedule.yesterday')) {
                $schedule->command('zkteco:sync --date=yesterday')
                    ->dailyAt($at)
                    ->withoutOverlapping();
            }
        });
    }
}
