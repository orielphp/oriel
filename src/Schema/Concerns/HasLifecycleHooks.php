<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Support\Exceptions\Cancel;
use Oriel\Oriel\Support\Exceptions\Halt;

/**
 * v5's six lifecycle closures (`Filament\Actions\Concerns\HasLifecycleHooks`), run wherever Oriel
 * runs the action server side: a resource's and a relation manager's preset routes, the page's
 * call route (through ActionLifecycle) and a closure that writes form state. An action posting to the application's own route runs none of them, as
 * the route is the action. Any of them may `halt()` or `cancel()`.
 */
trait HasLifecycleHooks
{
    private ?Closure $before = null;

    private ?Closure $after = null;

    private ?Closure $beforeFormFilled = null;

    private ?Closure $afterFormFilled = null;

    private ?Closure $beforeFormValidated = null;

    private ?Closure $afterFormValidated = null;

    public function before(?Closure $callback): static
    {
        $this->before = $callback;

        return $this;
    }

    public function after(?Closure $callback): static
    {
        $this->after = $callback;

        return $this;
    }

    public function beforeFormFilled(?Closure $callback): static
    {
        $this->beforeFormFilled = $callback;

        return $this;
    }

    public function afterFormFilled(?Closure $callback): static
    {
        $this->afterFormFilled = $callback;

        return $this;
    }

    public function beforeFormValidated(?Closure $callback): static
    {
        $this->beforeFormValidated = $callback;

        return $this;
    }

    public function afterFormValidated(?Closure $callback): static
    {
        $this->afterFormValidated = $callback;

        return $this;
    }

    /** @param  array<string, mixed>  $named */
    public function callBefore(array $named = []): mixed
    {
        return $this->evaluate($this->before, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function callAfter(array $named = []): mixed
    {
        return $this->evaluate($this->after, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function callBeforeFormFilled(array $named = []): mixed
    {
        return $this->evaluate($this->beforeFormFilled, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function callAfterFormFilled(array $named = []): mixed
    {
        return $this->evaluate($this->afterFormFilled, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function callBeforeFormValidated(array $named = []): mixed
    {
        return $this->evaluate($this->beforeFormValidated, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function callAfterFormValidated(array $named = []): mixed
    {
        return $this->evaluate($this->afterFormValidated, $named);
    }

    /** Stops the action and keeps its modal open, as v5's. */
    public function halt(bool $shouldRollBackDatabaseTransaction = false): never
    {
        throw (new Halt)->rollBackDatabaseTransaction($shouldRollBackDatabaseTransaction);
    }

    /** Stops the action and closes its modal, as v5's. */
    public function cancel(bool $shouldRollBackDatabaseTransaction = false): never
    {
        throw (new Cancel)->rollBackDatabaseTransaction($shouldRollBackDatabaseTransaction);
    }
}
