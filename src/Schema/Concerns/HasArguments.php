<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\SealedArguments;

/**
 * v5's arguments (`packages/actions/src/Concerns/HasArguments.php:15-60`), for an action the page
 * builds per instance (ADR-0117). Its closures read them as `$arguments` from the declaration, and
 * its handler through the request, sealed on the wire to the request the action makes.
 */
trait HasArguments
{
    /** @var array<string, mixed>|null */
    private ?array $arguments = null;

    /**
     * @param  array<string, mixed>|null  $arguments
     */
    public function arguments(?array $arguments): static
    {
        if ($arguments === null) {
            $this->arguments = null;

            return $this;
        }

        $this->arguments = [];

        return $this->mergeArguments($arguments);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function mergeArguments(array $arguments): static
    {
        $this->arguments = [
            ...$this->arguments ?? [],
            ...$arguments,
        ];

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getArguments(): array
    {
        return $this->arguments ?? [];
    }

    public function resetArguments(): static
    {
        return $this->arguments(null);
    }

    public function hasArguments(): bool
    {
        return $this->arguments !== null;
    }

    /**
     * What v5 injects into an action's handler as `$arguments`: the arguments this action's request
     * carries, opened against the request this action makes, so the handler builds the action as
     * the page builds it, as it names a parent through MountedAction. Empty when the request
     * carries none.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when they were changed or issued for another route
     */
    public function argumentsFromRequest(Request $request): array
    {
        return SealedArguments::open($this->requireArgumentsTarget(), $request->input(SealedArguments::REQUEST_KEY));
    }
}
