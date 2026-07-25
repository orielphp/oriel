<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use Oriel\Oriel\OrielServiceProvider;
use Oriel\Oriel\Schema\Component;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // Global configuration (ADR-0013) lives in a process-wide static
        // registry, so each test starts from a clean slate. This is the
        // documented equivalent-global-hook that keeps a configureUsing() call
        // in one test from leaking a default into the next.
        Component::flushConfiguration();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Oriel\\Oriel\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            OrielServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        // The flash-channel tests (ADR-0035 N2) drive real requests through the
        // web middleware group, which encrypts cookies, so Testbench needs a key.
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        /*
         foreach (\Illuminate\Support\Facades\File::allFiles(__DIR__ . '/../database/migrations') as $migration) {
            (include $migration->getRealPath())->up();
         }
         */
    }
}
