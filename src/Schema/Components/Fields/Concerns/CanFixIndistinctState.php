<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\BooleanField;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/** v5's fixIndistinctState(), on the four option fields, Checkbox and Toggle (ADR-0158). */
trait CanFixIndistinctState
{
    /**
     * distinct() and live(), then a pick clears it from every sibling item: an equal value
     * becomes null, a true boolean false, and a list loses the overlap.
     */
    public function fixIndistinctState(bool|Closure $condition = true): static
    {
        $this->distinct($condition);
        $this->live(condition: $condition);

        return $this->afterStateUpdated(static function (Field $component, mixed $state, Get $get, Set $set) use ($condition): void {
            if (blank($state) || ! $component->evaluate($condition)) {
                return;
            }

            foreach ($component->siblingItemStates($get) ?? [] as $siblingPath => $sibling) {
                if (is_array($state)) {
                    $kept = array_values(array_filter((array) $sibling, static fn (mixed $value): bool => ! in_array($value, $state, true)));

                    if (count($kept) !== count((array) $sibling)) {
                        $set($siblingPath, $kept, isAbsolute: true);
                    }

                    continue;
                }

                if ($component instanceof BooleanField) {
                    if (filter_var($state, FILTER_VALIDATE_BOOL) && filter_var($sibling, FILTER_VALIDATE_BOOL)) {
                        $set($siblingPath, false, isAbsolute: true);
                    }

                    continue;
                }

                if (! blank($sibling) && $sibling === $state) {
                    $set($siblingPath, null, isAbsolute: true);
                }
            }
        });
    }
}
