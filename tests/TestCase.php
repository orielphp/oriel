<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use Oriel\Oriel\OrielServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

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

        // The flash-channel tests drive real requests through the web middleware group, which
        // encrypts cookies, so Testbench needs a key.
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }
}
