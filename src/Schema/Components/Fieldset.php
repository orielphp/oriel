<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * A labelled, bordered group with its own column grid (ADR-0028), mirroring
 * the verified Filament v5 Fieldset. The two column default is applied
 * renderer side and omitted from the wire per canonical form.
 */
final class Fieldset extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanDeferLoading;
    use EntanglesStateWithSingularRelationship;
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

    /**
     * Refused: a fieldset's label IS the visible grouping affordance, unlike
     * a form field's label which sits beside its own control. Suppressing it
     * server side while the renderer keeps drawing it regardless would put
     * the wire and the render out of step with each other.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a fieldset: its label is the visible grouping affordance, and the renderer keeps drawing it regardless, so suppressing it server side would put the wire and the render out of step.');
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
