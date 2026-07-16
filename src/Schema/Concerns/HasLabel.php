<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

/**
 * The visible label prop, shared by the builders that carry one: a form field,
 * an action, and an action group. It is a plain string prop set through the
 * shared prop() helper.
 */
trait HasLabel
{
    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }
}
