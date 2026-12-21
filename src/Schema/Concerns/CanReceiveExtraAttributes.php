<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * v5's base `extraAttributes()` on a component that draws one element for it. `Component` sends the
 * bag as the `extraAttributes` prop for any component that holds one, so a class gains the setter
 * by using this trait and its adapter has to bind the prop where v5 binds the bag. A closure
 * resolves once when the component serializes.
 *
 * The slot is `root`. An action, an action group and a table keep their own setters and slots.
 */
trait CanReceiveExtraAttributes
{
    /**
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('root', $attributes, $merge);
    }
}
