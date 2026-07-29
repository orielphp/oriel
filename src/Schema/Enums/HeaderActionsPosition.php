<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's header actions sit relative to its heading (ADR-0044 H1).
 *
 * The member set mirrors the verified Filament v5
 * `Filament\Tables\Actions\HeaderActionsPosition`, which has exactly these two
 * cases and no others, and each is backed by the string the wire emits.
 *
 * Its entire effect in v5 is one CSS class toggle, verified by reading every
 * reference to the enum in the v5.7.3 tree: `Adaptive` adds
 * `sm:flex-row sm:items-center` to the header box and `sm:ms-auto` to the
 * action row, so the actions sit beside the heading from the `sm` breakpoint up
 * and stack under it below; `Bottom` omits the toggle, leaving the header's
 * default `flex-col` in force at every width. Nothing else in v5 reads it.
 * Oriel emits the prop only for `Bottom`, since `Adaptive` is the default that
 * every table shipped before this record already renders.
 */
enum HeaderActionsPosition: string
{
    case Adaptive = 'adaptive';
    case Bottom = 'bottom';
}
