<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\Package;

use Illuminate\Support\ServiceProvider;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;

/** A package's provider, living outside every path the application's config scans. */
class PackageServiceProvider extends ServiceProvider
{
    /** The page of the application the package places a notice on. */
    public static string $hookedPage;

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'pkgfix');

        Oriel::translations('pkgfix');
        Oriel::resources([PackageInvoiceResource::class]);
        Oriel::pages([PackageSummaryPage::class]);

        PackageStat::configureUsing(fn (PackageStat $stat): PackageStat => $stat->label(__('pkgfix::messages.revenue')));

        OrielView::registerRenderHook(
            PanelsRenderHook::PageStart,
            fn (): Callout => Callout::make(__('pkgfix::messages.overdue')),
            scopes: self::$hookedPage,
        );
    }

    /** What the application calls from its routes file. */
    public static function routes(): void
    {
        PackageInvoiceResource::routes();
        Page::route('pkg-summary', PackageSummaryPage::class, 'pkg.summary');
    }
}
