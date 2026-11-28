<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Exceptions;

use Exception;

/** Thrown by `Action::cancel()`: the action stops and its modal closes, as v5's. */
class Cancel extends Exception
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
