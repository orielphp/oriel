<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * Copy one record (ADR-0082). v5's `Filament\Actions\ReplicateAction`, ported
 * to the shape the five presets before it already use.
 *
 * THE SEVENTH PRESET, not the sixth. The gap map called it "the preset
 * pattern's sixth instance"; counted by hand against the class declarations,
 * six already ship (`DeleteAction`, `ForceDeleteAction`, `RestoreAction` and
 * their three bulk twins, all ADR-0080), so this is the seventh.
 *
 * WHAT THIS PRESET IS, and it is smaller than v5's class by design. v5's
 * `ReplicateAction` DOES THE WRITE: its `setUp()` installs an action closure
 * that calls `$record->replicate($excluded)`, fills it from the form data and
 * saves it, inside a warm Livewire component (`actions/src/ReplicateAction.php`
 * at v5.8.2). Oriel has no warm component and an action posts to a route the
 * application owns, so the copying is the application's line of code, exactly
 * as a restore and a detach already are. What the preset carries is the part
 * that is the same on every screen: the localized label, the key v5 names the
 * action by, and the verb.
 *
 * THE THREE MEMBERS THAT DO NOT COME WITH IT, each refused on a record rather
 * than omitted. `mutateRecordDataUsing()` and `beforeReplicaSaved()` are
 * closures that run midway through v5's own copy step; there is no such step
 * here to run them in, and a closure cannot cross the wire (ADR-0046/0053), so
 * they are ordinary lines in the handler that already does the copying.
 * `excludeAttributes()` is refused for a sharper reason than either: it would
 * put an attribute list the CLIENT sends in charge of which columns the server
 * copies, which is an authorization decision handed to the request. The list
 * belongs in the handler beside the copy it governs.
 *
 * No icon, because `Action` has none to give (`Action::hiddenLabel()` refuses
 * on that ground at `Action.php:294`), and v5's own default here is a plain
 * two-squares glyph that carries no meaning the label does not.
 */
class ReplicateAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'replicate';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        // No ->method() call: a copy is a POST, which is already the default,
        // and writing it would serialize nothing while reading as though it set
        // something. Its two siblings name a verb because theirs are not the
        // default (`delete` and `put`).
        return $action
            ->label(self::chrome('actions.replicate'))
            ->key(self::KEY);
    }
}
