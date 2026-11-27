<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use ReflectionFunction;

/**
 * The state a column's cell or an entry draws, set outright in place of the record's attribute,
 * and the state a blank one gives way to. Every formatter, decoration and closure downstream then
 * sees that state, as in v5.
 */
trait HasCellState
{
    protected mixed $getStateUsing = null;

    protected mixed $defaultState = null;

    /**
     * The state outright: a value, or a closure over `record`. The record's attribute is not read.
     */
    public function state(mixed $state): static
    {
        if ($state instanceof Closure) {
            $this->guardStateClosure($state);
        }

        $this->getStateUsing = $state;

        return $this;
    }

    public function getStateUsing(mixed $callback): static
    {
        return $this->state($callback);
    }

    /** The state drawn when the resolved one is blank (null, an empty string or an empty list). */
    public function default(mixed $state): static
    {
        $this->defaultState = $state;

        return $this;
    }

    /**
     * The state one record draws: state() when set, else what `$fromRecord` reads, then default()
     * over a blank result. With no default() a blank state passes through untouched.
     */
    public function cellState(mixed $record, Closure $fromRecord): mixed
    {
        $injections = ['record' => $record, $this->selfInjectionName() => $this];

        $state = $this->getStateUsing === null ? $fromRecord() : $this->evaluate($this->getStateUsing, $injections);

        if ($this->defaultState === null || ! blank($state)) {
            return $state;
        }

        return $this->evaluate($this->defaultState, $injections);
    }

    /** Whether state() or default() is set, so the state can stand without a record, as v5's. */
    protected function declaresState(): bool
    {
        return $this->getStateUsing !== null || $this->defaultState !== null;
    }

    /** A `$state` or `$rawState` parameter would recurse: it is the state this closure computes. */
    private function guardStateClosure(Closure $state): void
    {
        foreach (new ReflectionFunction($state)->getParameters() as $parameter) {
            if (in_array($parameter->getName(), ['state', 'rawState'], true)) {
                throw new InvalidArgumentException(sprintf(
                    'The state() closure on "%s" asks for $%s, which is the state it is computing. Read the record instead: fn ($record) => ...',
                    $this->stateOwnerName(),
                    $parameter->getName(),
                ));
            }
        }
    }

    abstract protected function stateOwnerName(): string;
}
