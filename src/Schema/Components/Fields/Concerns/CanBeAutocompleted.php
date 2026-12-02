<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** v5's `CanBeAutocompleted`: true sends `on`, false `off`, a string as the token, null nothing. */
trait CanBeAutocompleted
{
    use ResolvesOnOffToken;

    private bool|string|Closure|null $autocomplete = null;

    public function autocomplete(bool|string|Closure|null $autocomplete = true): static
    {
        $this->autocomplete = $autocomplete;

        return $this->propUnlessResolved('autocomplete', fn (): ?string => $this->getAutocomplete(), null);
    }

    public function getAutocomplete(): ?string
    {
        return $this->onOffToken($this->evaluate($this->autocomplete));
    }
}
