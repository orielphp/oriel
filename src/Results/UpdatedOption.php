<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

/**
 * An option edited in a nested modal, routed back to the one select that asked, over
 * `OptionResult`'s token routing.
 *
 * The field replaces the pair whose value matches, in the option list and the label map, rather
 * than appending. The value says which option was edited and the label is the new one. It then
 * commits through the path a pick writes through, so a stale validation verdict retires and a
 * `live()` field re-checks, because the label the reader sees changed even though the key did not.
 *
 * The key does not change, as in v5, whose edit action calls only `refreshSelectedOptionLabel()`
 * and never `$component->state()`. A route that changes the key describes a different record.
 *
 *     $team->update($request->validated());
 *
 *     UpdatedOption::make($team->getKey(), $team->name)->send();
 *
 *     return back();
 *
 * v5 needs a second RPC here, as after a create; Oriel's edit submit is an ordinary visit whose
 * flashed payload is the new pair.
 */
final class UpdatedOption extends OptionResult
{
    public const string FLASH_KEY = 'oriel::updated-options';

    protected static function flashKey(): string
    {
        return self::FLASH_KEY;
    }
}
