<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The horizontal alignment vocabulary a column carries on the wire (ADR-0024 D4,
 * typed by the 2026-07-18 ADR-0016 amendment M3). The member set mirrors the
 * verified Filament v5 `Filament\Support\Enums\Alignment`, and each case is
 * backed by the exact string the wire emits, so a typed `Alignment::Center` and
 * a tolerant bare `'center'` normalise to the same value and the fixtures stay
 * byte identical.
 *
 * Unlike `color()` (which stays a free string per ADR-0008's tolerance, so any
 * renderer can map an open, named palette), alignment is a small closed CSS
 * vocabulary, so an enum both documents the set and lets `alignment()` reject an
 * unknown string at build time in place of the old hand-rolled `in_array` guard.
 * The reference renderer maps `start`/`center`/`end`; the remaining members ride
 * the wire and degrade per the ADR-0002 tolerant runtime until a renderer maps
 * them.
 */
enum Alignment: string
{
    case Start = 'start';
    case Left = 'left';
    case Center = 'center';
    case End = 'end';
    case Right = 'right';
    case Justify = 'justify';
    case Between = 'between';
}
