<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

/**
 * A record created in a nested modal, routed back to the one select that asked for it.
 *
 * Routed by token rather than field name: the client mints a correlation token when it opens the
 * create modal, carries it in the create request, and this echoes it back, so only the select that
 * opened the modal can consume the result. Field names are not unique on a page (a parent form and
 * a stacked modal form can both own `team_id`).
 *
 * Not an effect: effects are page-global and the modal host consumes all of them, while a created
 * pair concerns one field, so it rides its own key in the `oriel` bag.
 *
 * The {value, label} pair is what selectedOptions already consumes, so the label renders on
 * arrival with no fetch. v5 cannot do that: with no response body to carry a label, it dispatches
 * a browser event whose listener makes a second RPC to re-read it.
 *
 * What is specific to a create is the flash key, which tells the field to append the pair and
 * select it.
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
