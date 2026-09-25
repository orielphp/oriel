<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The horizontal alignment vocabulary a column carries, v5's `Filament\Support\Enums\Alignment`
 * member set, each case backed by the exact wire string, so `Alignment::Center` and a bare
 * `'center'` normalise to the same value.
 *
 * Unlike `color()`, a free string so any renderer can map an open palette, alignment is a small
 * closed CSS vocabulary, so an enum documents the set and lets `alignment()` reject an unknown
 * string at build time. The reference renderer maps `start`, `center` and `end`; the rest ride the
 * wire and degrade per the tolerant runtime.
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
