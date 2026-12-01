<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** v5's `CanBeAutocapitalized`: true sends `on`, false `off`, a string as the value, null nothing. */
trait CanBeAutocapitalized
{
    private bool|string|Closure|null $autocapitalize = null;

    public function autocapitalize(bool|string|Closure|null $autocapitalize = true): static
    {
        $this->autocapitalize = $autocapitalize;

        return $this->propUnlessResolved('autocapitalize', fn (): ?string => $this->getAutocapitalize(), null);
    }

    public function getAutocapitalize(): ?string
    {
        $autocapitalize = $this->evaluate($this->autocapitalize, $this->evaluationBag());

        return match (true) {
            $autocapitalize === true => 'on',
            $autocapitalize === false => 'off',
            is_string($autocapitalize) && $autocapitalize !== '' => $autocapitalize,
            default => null,
        };
    }
}
