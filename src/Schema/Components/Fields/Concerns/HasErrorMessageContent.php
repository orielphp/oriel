<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Oriel\Oriel\Schema\Component;

/**
 * The two extra-content positions a FIELD adds over the eight in
 * `HasExtraContent`, around the error message.
 *
 * They are separate because the asymmetry is v5's and it is structural rather
 * than an oversight: `Field.php:47-65` declares ten position constants and
 * `Entry.php:40-54` declares eight, and the two a Field adds are exactly
 * `ABOVE_ERROR_MESSAGE` and `BELOW_ERROR_MESSAGE`. An infolist entry displays a
 * resolved value and has no error message to sit around (ADR-0036 E5), so
 * handing it these two would be the inert control the doctrine omits.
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
