<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

/**
 * An option EDITED in a nested modal, routed back to the one select that asked
 * (ADR-0053 D2). The second message type on the field-scoped channel ADR-0046
 * built, and it needed no new plumbing: the token routing, the shape guard and
 * the refusal are `OptionResult`'s, shared with the created half.
 *
 * WHAT THE FIELD DOES WITH IT, and the whole reason it is not a CreatedOption: it
 * REPLACES the pair whose value matches, in the option list and in the label map
 * alike, rather than appending a second one. The value identifies WHICH option was
 * edited; the label is the new one. It then commits through the same path a pick
 * writes through, so a stale validation verdict retires and a `live()` field
 * re-checks (ADR-0043, ADR-0046 S2), because the label the reader is looking at
 * has changed even though the key has not.
 *
 * THE KEY DOES NOT CHANGE, and that is v5's semantics rather than a shortcut
 * (verified at v5.7.5): its edit action calls only `refreshSelectedOptionLabel()`
 * and never `$component->state()`, so the selected value survives the edit. A
 * route that changes the key is describing a different record, which is a create
 * followed by a delete rather than an edit.
 *
 *     $team->update($request->validated());
 *
 *     UpdatedOption::make($team->getKey(), $team->name)->send();
 *
 *     return back();
 *
 * Filament needs a second RPC here for the same reason it does after a create: a
 * Livewire action has no response body to carry a label in. Oriel's edit submit is
 * an ordinary visit whose flashed payload IS the new pair, so there is no re-read.
 */
final class UpdatedOption extends OptionResult
{
    public const string FLASH_KEY = 'oriel::updated-options';

    protected static function flashKey(): string
    {
        return self::FLASH_KEY;
    }
}
