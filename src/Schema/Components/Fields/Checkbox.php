<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/**
 * A checkbox field (ADR-0006). Wire-identical to the toggle, sharing its
 * boolean default through BooleanField; it defaults to unchecked, so only a
 * pre-checked default (true) is emitted per ADR-0005.
 */
final class Checkbox extends BooleanField
{
    protected function type(): string
    {
        return 'checkbox';
    }
}
