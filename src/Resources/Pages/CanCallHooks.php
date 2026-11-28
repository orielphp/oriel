<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Support\Exceptions\Halt;

/**
 * v5's page lifecycle hooks (`Filament\Support\Concerns\CanCallHooks`): a hook is a method the page
 * declares, `beforeCreate()` say, called by name when it exists; and `halt()` from
 * `Filament\Pages\BasePage`, which stops the write and the rest of the hooks.
 */
trait CanCallHooks
{
    protected function callHook(string $hook): void
    {
        if (method_exists($this, $hook)) {
            $this->{$hook}();
        }
    }

    /** Commits what ran unless asked to roll back; the reader stays on the form, as typed. */
    protected function halt(bool $shouldRollbackDatabaseTransaction = false): never
    {
        throw (new Halt)->rollBackDatabaseTransaction($shouldRollbackDatabaseTransaction);
    }
}
