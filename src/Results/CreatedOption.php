<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

/**
 * A record created in a nested modal, routed back to the ONE select that asked
 * for it (ADR-0046). The third member of the scoped result prop family, and the
 * first that is scoped to a field rather than to the page or to a table.
 *
 * WHY A TOKEN RATHER THAN A FIELD NAME. The client mints a correlation token
 * when it opens the create modal, carries it in the create request, and this
 * helper echoes it back in the flashed payload, so the select that opened the
 * modal is the only one that can consume the result. Field names are not unique
 * on a page: a parent form and a stacked modal form can both own a `team_id`,
 * and two forms on one page routinely do. Addressing by name would have needed
 * a page-wide notion of form identity that nothing in the protocol has, and a
 * token needs none.
 *
 * WHY IT IS NOT AN EFFECT. An effect (ADR-0018 D1) is page-global: the modal
 * host consumes every one of them, whichever component they concern. A created
 * pair concerns exactly one field, and the survivor prop's own record already
 * refused the shared bag for the same reason at table scope (ADR-0026 D4
 * amendment). So this rides its own namespaced key inside the `oriel` bag,
 * never an entry in the page-global effects list.
 *
 * The pair IS the display contract: {value, label} is precisely what ADR-0031's
 * selectedOptions guarantee already consumes, so a created option renders its
 * label on arrival with no fetch. Filament v5 cannot do that (verified at
 * v5.7.4, unchanged at v5.7.5): with no response body to carry a label, it
 * dispatches a scoped browser event whose listener fires a second RPC to re-read
 * the label from the still-alive Livewire component.
 *
 * The mechanism moved to `OptionResult` when ADR-0053 added the edit half. What
 * is specific to a CREATE is exactly this class's one line: the key it flashes
 * under, which tells the field to APPEND the pair and select it.
 *
 *     $team = Team::create($request->validated());
 *
 *     CreatedOption::make($team->getKey(), $team->name)->send();
 *
 *     return back();
 */
final class CreatedOption extends OptionResult
{
    public const string FLASH_KEY = 'oriel::created-options';

    protected static function flashKey(): string
    {
        return self::FLASH_KEY;
    }
}
