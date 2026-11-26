<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages\Dashboard\Concerns;

use Oriel\Oriel\Schema\Components\Form;

/**
 * v5's `HasFiltersForm`: `filtersForm()` declares the fields, and `getFiltersForm()` draws them as a
 * live GET form under `filters[...]` filled from `$filters`, so each change visits the page with
 * the new filters and every widget the page builds reads them (ADR-0161).
 */
trait HasFiltersForm /** @phpstan-ignore trait.unused */
{
    use HasFilters;

    public function filtersForm(Form $form): Form
    {
        return $form;
    }

    public function getFiltersForm(): Form
    {
        return $this->filtersForm(
            Form::make($this->request()->fullUrlWithoutQuery(['filters']))
                ->method('get')
                ->live()
                ->statePath('filters'),
        )->fill($this->filters ?? []);
    }
}
