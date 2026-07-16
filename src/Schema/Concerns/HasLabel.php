<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The visible label prop, shared by the builders that carry one: a form field,
 * an action, and an action group. Set through the shared prop() helper, which
 * resolves a Closure at serialization (ADR-0017 D2).
 */
trait HasLabel
{
    public function label(string|Closure $label): static
    {
        return $this->prop('label', $label);
    }
}
