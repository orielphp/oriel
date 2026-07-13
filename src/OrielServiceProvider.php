<?php

namespace Oriel\Oriel;

use Oriel\Oriel\Commands\OrielCommand;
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
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_oriel_table')
            ->hasCommand(OrielCommand::class);
    }
}
