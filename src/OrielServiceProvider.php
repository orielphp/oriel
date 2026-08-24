<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Inertia\Inertia;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;
use Oriel\Oriel\Uploads\PruneUploadsCommand;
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
            ->hasCommand(PruneUploadsCommand::class)
            ->hasMigration('create_oriel_table');
    }

    /**
     * Auto-shares the flashed oriel side channels to Inertia when the host
     * application uses it: notifications (ADR-0007) and effects (ADR-0018), plus
     * the modal host's localized chrome. Guarded by a class-existence check, so
     * it is a no-op when Inertia is absent and the APIs are simply unused. The
     * shared prop is one merged bag; new channels are added here rather than in a
     * second share() call, which would replace this one by key.
     *
     * The bag is wrapped in Inertia::always() (ADR-0035 N2a), which corrects
     * ADR-0021 D5. A partial reload filters shared props exactly like page props,
     * so on an only:['envelope'] visit this prop was dropped AND the flash aged
     * out on that same request: a notification raised just before a sort or a
     * filter was destroyed, not delayed. D5 reasoned the loss window away rather
     * than testing it. always() bypasses partial filtering, so the bag rides
     * every response and a notification can never be eaten by a scoped visit.
     * The cost is this closure on every table state change: reading two session
     * keys and resolving a handful of translations, with no queries.
     */
    public function packageBooted(): void
    {
        if (! class_exists(Inertia::class)) {
            return;
        }

        Inertia::share('oriel', Inertia::always(fn (): array => [
            'notifications' => Notification::flashed(),
            'effects' => Effect::flashed(),
            // The third scoped result prop (ADR-0046), namespaced rather than
            // merged into the effects list, because a created pair concerns one
            // field and an effect concerns the page. Its edited counterpart
            // (ADR-0053 D2) rides its own key beside it rather than a mode on
            // this one: appending a pair and replacing one are different
            // instructions, and one key would have had to say which.
            'createdOptions' => CreatedOption::flashed(),
            'updatedOptions' => UpdatedOption::flashed(),
            'modals' => [
                'close' => trans('oriel::modals.close'),
                'loading' => trans('oriel::modals.loading'),
                'fetchError' => trans('oriel::modals.fetch_error'),
                'fetchRetry' => trans('oriel::modals.fetch_retry'),
            ],
            'toasts' => [
                'container' => trans('oriel::notifications.container'),
            ],
            // A deferred region's three states (ADR-0070 D3). Shared rather than
            // node-owned, which is a deliberate departure from ADR-0014 and rests
            // on the `modals` bag two lines up being the same shape of thing:
            // host chrome for a surface that fetches and can fail, identical on
            // every instance. Putting it on the node instead would have added a
            // bag to EVERY region node including the ones nobody defers, which
            // breaks ADR-0039's byte-identical additivity proof outright, and a
            // dashboard of six deferred cards would carry six copies of three
            // strings. Riding always() also matters here rather than being
            // incidental: a region's failure state is reached ON a partial, and a
            // filtered-out bag would leave it with nothing to say.
            'regions' => [
                'loading' => trans('oriel::regions.loading'),
                'failed' => trans('oriel::regions.failed'),
                'retry' => trans('oriel::regions.retry'),
            ],
            // The Part B non-visit failure vocabulary, shared once and read by
            // all three non-visit calls rather than restated per surface.
            'errors' => [
                'expired' => trans('oriel::notifications.expired'),
                'throttled' => trans('oriel::notifications.throttled'),
                'forbidden' => trans('oriel::notifications.forbidden'),
            ],
        ]));
    }
}
