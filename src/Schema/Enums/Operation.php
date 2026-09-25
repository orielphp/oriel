<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * What a schema is being rendered for: v5's three cases and values
 * (`Filament\Support\Enums\Operation`). It resolves into any schema closure by the parameter name
 * `$operation` and gates `visibleOn()`, `hiddenOn()` and `disabledOn()`, v5's complete set of
 * per-operation helpers (it has no `requiredOn()`, `dehydratedOn()`, `onlyOn()` or `exceptOn()`).
 *
 * No `Index` case, though `Resource::PAGE_NAMES` has four members: a page name and an operation
 * are different axes. An operation belongs to a schema, and an index page's schema is a Table,
 * which never asks. A create modal on an index page renders to create, so it reports Create as the
 * create page does. v5 draws the line in the same place.
 */
enum Operation: string
{
    case Create = 'create';

    case Edit = 'edit';

    case View = 'view';
}
