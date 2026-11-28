<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Exceptions;

use Exception;

/** Thrown by `Action::halt()`: the action stops and its modal stays open, as v5's. */
class Halt extends Exception
{
    protected bool $shouldRollbackDatabaseTransaction = false;

    public function rollBackDatabaseTransaction(bool $condition = true): static
    {
        $this->shouldRollbackDatabaseTransaction = $condition;

        return $this;
    }

    public function shouldRollbackDatabaseTransaction(): bool
    {
        return $this->shouldRollbackDatabaseTransaction;
    }
}
