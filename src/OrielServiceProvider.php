<?php

namespace Oriel\Oriel;

use Inertia\Inertia;
use Oriel\Oriel\Commands\OrielCommand;
use Oriel\Oriel\Notifications\Notification;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class OrielServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('oriel')
            ->hasTranslations()
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_oriel_table')
            ->hasCommand(OrielCommand::class);
    }

    /**
     * Auto-shares flashed notifications to Inertia when the host application
     * uses it (ADR-0007). Guarded by a class-existence check, so it is a no-op
     * when Inertia is absent and the notification API is simply unused.
     */
    public function packageBooted(): void
    {
        if (! class_exists(Inertia::class)) {
            return;
        }

        Inertia::share('oriel', fn (): array => [
            'notifications' => Notification::flashed(),
        ]);
    }
}
