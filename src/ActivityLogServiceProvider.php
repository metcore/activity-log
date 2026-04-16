<?php

namespace Herca\ActivityLog;

use Herca\ActivityLog\Services\ActivityLogger;
use Illuminate\Support\ServiceProvider;

/**
 * Register bindings, configuration, and assets for the activity log package.
 */
class ActivityLogServiceProvider extends ServiceProvider
{
    /**
     * Register the package configuration and main logger in the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/activity-log.php',
            'activity-log'
        );

        $this->app->singleton(ActivityLogger::class, fn () => new ActivityLogger());
        $this->app->alias(ActivityLogger::class, 'activity-log');
    }

    /**
     * Publish package files and enable the package's default migrations.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/activity-log.php' => config_path('activity-log.php'),
            ], 'activity-log-config');

            $this->publishes([
                __DIR__ . '/Database/Migrations/' => database_path('migrations'),
            ], 'activity-log-migrations');
        }

        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');
    }
}
