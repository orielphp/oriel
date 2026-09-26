<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;

/**
 * v5's table arguments: values a ModalTableSelect hands its table configuration.
 */
trait HasArguments
{
    /** @var array<array-key, mixed>|Closure */
    private array|Closure $arguments = [];

    /**
     * @param  array<array-key, mixed>|Closure  $arguments
     */
    public function arguments(array|Closure $arguments): static
    {
        $this->arguments = $arguments;

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getArguments(): array
    {
        $arguments = $this->evaluate($this->arguments);

        return is_array($arguments) ? $arguments : [];
    }
}
