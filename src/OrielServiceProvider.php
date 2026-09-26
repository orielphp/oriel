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
        $package
            ->name('oriel')
            ->hasTranslations()
            ->hasConfigFile()
            ->hasViews()
            ->hasCommand(PruneUploadsCommand::class)
            ->hasMigrations(['create_exports_table', 'create_imports_table', 'create_failed_import_rows_table']);
    }

    /**
     * Shares the flashed side channels to Inertia when the application uses it: notifications,
     * effects and the modal host's localized chrome. A no-op without Inertia. The prop is one
     * merged bag; add new channels here, since a second share() call would replace this one by
     * key.
     *
     * The bag is wrapped in Inertia::always() because a partial reload filters shared props like
     * page props: on an only:['envelope'] visit the bag would be dropped while the flash aged out,
     * destroying a notification raised just before a sort. The cost is this closure on every table
     * state change: two session reads and a few translations, no queries.
     */
    public function packageBooted(): void
    {
        if (! class_exists(Inertia::class)) {
            return;
        }

        Inertia::share('oriel', Inertia::always(fn (): array => [
            'notifications' => Notification::flashed(),
            'effects' => Effect::flashed(),
            // A created option concerns one field and an effect concerns the page, so it rides its
            // own key. The edited counterpart rides a separate key rather than a mode on this one,
            // because appending a pair and replacing one are different instructions.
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
            // A deferred region's three states. Shared rather than node-owned, like the `modals`
            // bag above: identical host chrome on every instance, where a bag on every region node
            // would weigh on the ones nobody defers. Riding always() matters: a region's failure
            // state is reached on a partial.
            'regions' => [
                'loading' => trans('oriel::regions.loading'),
                'failed' => trans('oriel::regions.failed'),
                'retry' => trans('oriel::regions.retry'),
            ],
            // The non-visit failure vocabulary, shared once and read by all three non-visit calls.
            'errors' => [
                'expired' => trans('oriel::notifications.expired'),
                'throttled' => trans('oriel::notifications.throttled'),
                'forbidden' => trans('oriel::notifications.forbidden'),
            ],
        ]));
    }
}
