<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * A labelled, bordered group with its own grid. The two-column default is the renderer's.
 */
final class Fieldset extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use CanReceiveExtraAttributes;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;
    use HasInlineLabel;
    use HasLabel;

    #[\Override]
    public static function make(?string $label = null): static
    {
        $fieldset = self::instantiate();

        if ($label !== null) {
            $fieldset->label($label);
        }

        $fieldset->configure();

        return $fieldset;
    }

    /** Refused: the label is the grouping itself, and the renderer always draws it. */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a fieldset: its label is the visible grouping affordance, and the renderer keeps drawing it regardless, so suppressing it server side would put the wire and the render out of step.');
    }

    #[\Override]
    protected function columnsWireDefault(): int
    {
        return 2;
    }

    #[\Override]
    protected function type(): string
    {
        return 'fieldset';
    }
}
