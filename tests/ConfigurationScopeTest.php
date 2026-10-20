<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\Foundation\Application;
use Oriel\Oriel\OrielServiceProvider;
use Oriel\Oriel\Schema\Components\Action;

/** A service provider registering a default in boot(), as the configuration page teaches. */
class ConfigurationScopeGrayActionsProvider extends ServiceProvider
{
    public function boot(): void
    {
        Action::configureUsing(fn (Action $action) => $action->color('gray'));
    }
}

function configurationScopeActionColor(): mixed
{
    return Action::make('Save')->toNode()['props']['color'] ?? null;
}

it('ends a default registered during a request with that request', function (): void {
    Action::configureUsing(fn (Action $action) => $action->color('gray'));

    expect(configurationScopeActionColor())->toBe('gray');

    // What Octane and the queue worker do between lifecycles.
    $this->app->forgetScopedInstances();

    expect(configurationScopeActionColor())->toBeNull();
});

it('carries a default a service provider registers at boot into every lifecycle, and flushes only the current one', function (): void {
    $app = Application::create(options: ['extra' => [
        'providers' => [OrielServiceProvider::class, ConfigurationScopeGrayActionsProvider::class],
        'dont-discover' => ['*'],
    ]]);

    try {
        expect(configurationScopeActionColor())->toBe('gray');

        Action::configureUsing(fn (Action $action) => $action->color('danger'));

        expect(configurationScopeActionColor())->toBe('danger');

        $app->forgetScopedInstances();

        expect(configurationScopeActionColor())->toBe('gray');

        Action::flushConfiguration();

        expect(configurationScopeActionColor())->toBeNull();

        $app->forgetScopedInstances();

        expect(configurationScopeActionColor())->toBe('gray');
    } finally {
        $app->flush();
        Container::setInstance($this->app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
    }
});
