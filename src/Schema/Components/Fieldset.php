<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * A labelled, bordered group with its own column grid (ADR-0028), mirroring
 * the verified Filament v5 Fieldset. The two column default is applied
 * renderer side and omitted from the wire per canonical form.
 */
final class Fieldset extends Component
{
    use HasColumns;
    use HasLabel;

    public static function make(?string $label = null): static
    {
        $fieldset = self::instantiate();

        if ($label !== null) {
            $fieldset->label($label);
        }

        $fieldset->configure();

        return $fieldset;
    }

    protected function columnsWireDefault(): int
    {
        return 2;
    }

    protected function type(): string
    {
        return 'fieldset';
    }
}
