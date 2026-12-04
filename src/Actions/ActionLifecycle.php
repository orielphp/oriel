<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Support\Exceptions\Cancel;
use Oriel\Oriel\Support\Exceptions\Halt;
use Throwable;

/**
 * v5's call order around a write Oriel runs (`InteractsWithActions::callMountedAction()`):
 * beforeFormValidated, the validation, afterFormValidated, before, the write, after, all in one
 * transaction. A Halt or a Cancel stops the rest and commits what ran unless it asked to roll
 * back; any other throwable rolls back. Authorization runs before this, in the handler.
 */
final class ActionLifecycle
{
    /**
     * The flash a halt leaves, shared as `oriel.halted`: the form modal that submitted stays open
     * instead of closing on the success branch.
     */
    public const string HALTED_FLASH_KEY = 'oriel::halted';

    /**
     * Returns false when a hook halted or cancelled, so the handler skips its success notification
     * and redirect, as v5 does.
     *
     * @param  Closure(): array<string, mixed>|null  $validate  the validation, returning the data
     * @param  Closure(array<string, mixed>): mixed  $write  receives the named values, `data` included; its return is unused
     * @param  array<string, mixed>  $named  what the hooks are injected with (`record`, `records`)
     */
    public static function run(?Action $action, ConnectionInterface $connection, Closure $write, ?Closure $validate = null, array $named = []): bool
    {
        $connection->beginTransaction();

        try {
            if ($validate !== null) {
                $action?->callBeforeFormValidated($named);
                $named['data'] = $validate();
                $action?->callAfterFormValidated($named);
            }

            $action?->callBefore($named);
            $write($named);
            $action?->callAfter($named);
        } catch (Halt|Cancel $exception) {
            $exception->shouldRollbackDatabaseTransaction() ? $connection->rollBack() : $connection->commit();

            if ($exception instanceof Halt) {
                session()->flash(self::HALTED_FLASH_KEY, true);
            }

            return false;
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        $connection->commit();

        return true;
    }

    /**
     * The end of a record write that answers a redirect, as v5 ends an action. A write that took
     * effect ends as `success()`: the drawn action's own success notification when its author set
     * one (else `$fixedNotification` sends the write's own), then the action's own success redirect
     * url. A write that did not (a veto, a falsy result) ends as `failure()`: the action's failure
     * notification, which is sent only when it carries a title, then its failure redirect url, and
     * never the fixed success toast. The url is returned, null for none. Closures are given
     * `$named`, the values the action's hooks got on the same route.
     *
     * @param  array<string, mixed>  $named
     * @param  Closure(): mixed  $fixedNotification
     */
    public static function ended(?Action $action, bool $succeeded, array $named, Closure $fixedNotification): ?string
    {
        if (! $succeeded) {
            $action?->sendFailureNotification($named);

            return $action?->resolveFailureRedirectUrl($named);
        }

        if ($action?->hasAuthoredSuccessNotification()) {
            $action->sendSuccessNotification($named);
        } else {
            $fixedNotification();
        }

        return $action?->resolveSuccessRedirectUrl($named);
    }

    /** Whether the response being built follows a halt. Taken, so a halt drawn on this answer is not drawn again on the next. */
    public static function pullHalted(): bool
    {
        return session()->pull(self::HALTED_FLASH_KEY) === true;
    }
}
