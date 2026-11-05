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
 * The key does not change, as in v5: a route that changes the key describes a different record.
 *
 *     $team->update($request->validated());
 *
 *     UpdatedOption::make($team->getKey(), $team->name)->send();
 *
 *     return back();
 */
final class UpdatedOption extends OptionResult
{
    public const string FLASH_KEY = 'oriel::updated-options';

    #[\Override]
    protected static function flashKey(): string
    {
        return self::FLASH_KEY;
    }
}
