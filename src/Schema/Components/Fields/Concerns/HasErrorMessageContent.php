<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Oriel\Oriel\Schema\Component;

/**
 * The two positions a Field adds over HasExtraContent's eight, as in v5; an entry has no error
 * message to sit around.
 */
trait HasErrorMessageContent
{
    /** @param  array<Component>  $components */
    public function aboveErrorMessage(array $components): static
    {
        return $this->slot('above-error-message', $components);
    }

    /** @param  array<Component>  $components */
    public function belowErrorMessage(array $components): static
    {
        return $this->slot('below-error-message', $components);
    }
}
