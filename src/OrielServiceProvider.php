<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Faker\Generator;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Commands\CacheComponentsCommand;
use Oriel\Oriel\Commands\ClearCachedComponentsCommand;
use Oriel\Oriel\Commands\MakeClusterCommand;
use Oriel\Oriel\Commands\MakeExporterCommand;
use Oriel\Oriel\Commands\MakeImporterCommand;
use Oriel\Oriel\Commands\MakePageCommand;
use Oriel\Oriel\Commands\MakeRelationManagerCommand;
use Oriel\Oriel\Commands\MakeResourceCommand;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;
use Oriel\Oriel\Schema\ComponentConfiguration;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\Registrations;
use Oriel\Oriel\Testing\NotificationAssertions;
use Oriel\Oriel\Translation\LanguageFallbackLoader;
use Oriel\Oriel\Uploads\PruneUploadsCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class OrielServiceProvider extends PackageServiceProvider
{
    /**
     * `fakerphp/faker` is a suggested dev dependency (`composer.json`), so a consumer without it
     * still boots. Idempotent against every already-resolved `Generator` binding, then
     * `afterResolving` for every one resolved later, so the provider lands whichever `fake()` a
     * consumer already has.
     */
    #[\Override]
    public function packageRegistered(): void
    {
        $this->registerComponentConfiguration();

        // A package registers before the application's providers, so this wraps the loader before
        // any of them resolves the translator.
        $this->app->extend('translation.loader', static fn (Loader $loader): Loader => new LanguageFallbackLoader($loader));

        if (! class_exists(Generator::class)) {
            return;
        }

        $registerFakerProvider = static function (Generator $faker): void {
            foreach ($faker->getProviders() as $provider) {
                if ($provider instanceof FakerProvider) {
                    return;
                }
            }

            $faker->addProvider(new FakerProvider($faker));
        };

        $fakerBindings = [
            Generator::class,
            ...array_filter(
                array_keys($this->app->getBindings()),
                static fn (string $binding): bool => str_starts_with($binding, Generator::class.':'),
            ),
        ];

        foreach ($fakerBindings as $fakerBinding) {
            if (! $this->app->resolved($fakerBinding)) {
                continue;
            }

            $registerFakerProvider($this->app->make($fakerBinding));
        }

        $this->app->afterResolving(Generator::class, $registerFakerProvider);
    }

    /**
     * Wires the configuration registry: `configureUsing()` before boot lands on the singleton, and
     * from `booted()` on each lifecycle works on a scoped clone of it. It is not re-resolved on
     * Octane's `RequestReceived`, because the container remembers the resolution past Octane's
     * scope reset and the next lookup clones afresh.
     */
    private function registerComponentConfiguration(): void
    {
        $this->app->scoped(
            ComponentConfiguration::SCOPED,
            static fn (Application $app): ComponentConfiguration => clone $app->make(ComponentConfiguration::class),
        );

        $this->app->booted(static fn (Application $app): mixed => $app->make(ComponentConfiguration::SCOPED));

        // The render hook registry, wired the same way: boot-time registrations are the singleton's, a lifecycle's own end with it.
        $this->app->scoped(
            OrielView::SCOPED,
            static fn (Application $app): OrielView => clone $app->make(OrielView::class),
        );

        $this->app->booted(static fn (Application $app): mixed => $app->make(OrielView::SCOPED));

        // Package registrations (resources, pages, translation namespaces), wired the same way.
        $this->app->scoped(
            Registrations::SCOPED,
            static fn (Application $app): Registrations => clone $app->make(Registrations::class),
        );

        $this->app->booted(static fn (Application $app): mixed => $app->make(Registrations::SCOPED));
    }

    #[\Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name('oriel')
            ->hasTranslations()
            ->hasConfigFile()
            ->hasCommands([
                PruneUploadsCommand::class, CacheComponentsCommand::class, ClearCachedComponentsCommand::class,
                MakeResourceCommand::class, MakePageCommand::class, MakeRelationManagerCommand::class,
                MakeClusterCommand::class, MakeExporterCommand::class, MakeImporterCommand::class,
            ])
            ->hasMigrations(['create_exports_table', 'create_imports_table', 'create_failed_import_rows_table']);
    }

    /**
     * Shares the flashed side channels and the host chrome strings to Inertia when the application
     * uses it: notifications, effects, created and updated options, and the localized chrome of the
     * modal host, toasts, deferred regions and non-visit failures. A no-op without Inertia. The
     * prop is one merged bag; add new channels here, since a second share() call would replace this
     * one by key.
     *
     * The bag is wrapped in Inertia::always() because a partial reload filters shared props like
     * page props: on an only:['envelope'] visit the bag would be dropped while the flash aged out,
     * destroying a notification raised just before a sort. The cost is this closure on every table
     * state change: two session reads and a few translations, no queries.
     */
    #[\Override]
    public function packageBooted(): void
    {
        if ($this->app->runningInConsole()) {
            $this->optimizes(optimize: 'oriel:cache-components', clear: 'oriel:clear-cached-components', key: 'oriel');
        }

        if (class_exists(TestResponse::class)) {
            TestResponse::macro('assertNotified', fn (string|Notification|null $notification = null): TestResponse => NotificationAssertions::assertNotified($this, $notification));
            TestResponse::macro('assertNotNotified', fn (string|Notification|null $notification = null): TestResponse => NotificationAssertions::assertNotNotified($this, $notification));
        }

        Inertia::share('oriel', Inertia::always(fn (): array => [
            // Taken, not read: a toast, effect or option sent while this answer was built is drawn
            // now, and left in the flash it would be drawn again on the next request.
            'notifications' => session()->pull(Notification::FLASH_KEY, []),
            'effects' => Effect::pull(),
            // Only after a halt: the form modal that submitted stays open.
            ...(ActionLifecycle::pullHalted() ? ['halted' => true] : []),
            // A created option concerns one field and an effect concerns the page, so it rides its
            // own key. The edited counterpart rides a separate key rather than a mode on this one,
            // because appending a pair and replacing one are different instructions.
            'createdOptions' => CreatedOption::pull(),
            'updatedOptions' => UpdatedOption::pull(),
            'modals' => [
                'close' => trans('oriel::modals.close'),
                'loading' => trans('oriel::modals.loading'),
                'fetchError' => trans('oriel::modals.fetch_error'),
                'fetchRetry' => trans('oriel::modals.fetch_retry'),
                'cancel' => trans('oriel::modals.cancel'),
            ],
            // The application's locale as a BCP 47 tag: what the server drew the first paint in, so a
            // client formatter (the relative time of since()) speaks it, not the browser's.
            'locale' => str_replace('_', '-', app()->getLocale()),
            'toasts' => [
                'container' => trans('oriel::notifications.container'),
            ],
            // A deferred region's three states. Shared rather than node-owned, like the `modals`
            // bag above: identical host chrome on every instance, where a bag on every region node
            // would weigh on the ones nobody defers. Riding always() matters: a region's failure
            // state is reached on a partial.
            'regions' => [
                'loading' => trans('oriel::regions.loading'),
                'failed' => trans('oriel::regions.failed'),
                'retry' => trans('oriel::regions.retry'),
            ],
            // A select's default placeholder and its clear button's name, v5's, shared once rather
            // than carried by every select node.
            'forms' => [
                'selectPlaceholder' => trans('oriel::forms.select_placeholder'),
                'selectClear' => trans('oriel::forms.select_clear'),
            ],
            // The non-visit failure vocabulary, shared once and read by all three non-visit calls.
            'errors' => [
                'expired' => trans('oriel::notifications.expired'),
                'throttled' => trans('oriel::notifications.throttled'),
                'forbidden' => trans('oriel::notifications.forbidden'),
                'failed' => trans('oriel::notifications.failed'),
            ],
        ]));
    }
}
