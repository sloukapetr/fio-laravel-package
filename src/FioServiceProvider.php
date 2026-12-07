<?php

declare(strict_types=1);

namespace SloukaPetr\Fio;

use Illuminate\Support\ServiceProvider;
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\Fio\Bank\FioDriver;
use SloukaPetr\Fio\Console\FioCheckCommand;

final class FioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/fio.php', 'fio');

        $this->app->singleton(FioManager::class, fn (): FioManager => new FioManager);
        $this->app->alias(FioManager::class, 'fio');
    }

    public function boot(): void
    {
        $this->publishes([
            dirname(__DIR__).'/config/fio.php' => config_path('fio.php'),
        ], 'fio-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                FioCheckCommand::class,
            ]);
        }

        Bank::extend('fio', fn ($app): FioDriver => new FioDriver($app->make(FioManager::class)));
    }
}
