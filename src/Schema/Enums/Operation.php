<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * What a schema is being rendered FOR (ADR-0048 D5).
 *
 * The three cases and their backing values are Filament v5's exactly
 * (`Filament\Support\Enums\Operation`, verified at v5.7.4). It resolves into any
 * schema closure by the parameter name `$operation`, and gates the
 * `visibleOn()` / `hiddenOn()` / `disabledOn()` sugar, which is the complete set
 * of per-operation helpers v5 has: `requiredOn()`, `dehydratedOn()`, `onlyOn()`
 * and `exceptOn()` were all verified ABSENT at v5.7.4, so they are not invented
 * here either.
 *
 * WHY THERE IS NO `Index` CASE, though `Resource::PAGE_NAMES` has four members.
 * A page name and an operation are different axes rather than the same list seen
 * twice. An operation belongs to a SCHEMA, and an index page's schema is a
 * Table, whose columns and filters never ask this question. When an index page
 * hosts a create modal (ADR-0018), the schema inside that modal is being
 * rendered to create, so it reports Create exactly as the dedicated create page
 * does. Adding an `Index` case would give authors a value no form could ever
 * see. v5 draws the line in the same place and for the same reason.
 */
enum Operation: string
{
    case Create = 'create';

    case Edit = 'edit';

    case View = 'view';
}
