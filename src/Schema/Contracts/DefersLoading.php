<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

use Oriel\Oriel\Schema\Component;

/**
 * A node that can leave its expensive part out of a full response and fetch it
 * with a follow-up (ADR-0099): a table withholds its records, a display
 * container withholds its content.
 *
 * The page asks every such node on every request, through `Page`'s
 * request-aware pass, which is the only caller of `withhold()`.
 */
interface DefersLoading
{
    /**
     * The one wire prop a withheld node carries, holding the trigger its
     * follow-up waits for. Not `deferred`: a region's placeholder, the column
     * manager and the filters already use that word for other things.
     */
    public const string WITHHELD_PROP = 'withheld';

    public function isLoadingDeferred(): bool;

    /**
     * Whether deferLoading() was called with anything but false, WITHOUT
     * evaluating a closure. A refusal that runs before a form serializes uses
     * this, because a closure there may read form state that does not exist yet.
     */
    public function declaresLoadingDeferral(): bool;

    /**
     * What this node withholds while it is withheld (its children's subtrees;
     * named slots are sent at once).
     *
     * @return list<Component>
     */
    public function withheldSubtree(): array;

    /**
     * The key the renderer names this node by in the loaded set, or null when
     * the node has none and so cannot be addressed.
     */
    public function deferredLoadingKey(): ?string;

    /**
     * Leave the withheld part out of this serialization. Framework internal:
     * called by `Page`, never by an author.
     */
    public function withhold(): static;

    /**
     * Undoes withhold() for this response, for a node whose content a hook has
     * just written into (ADR-0103).
     */
    public function release(): static;
}
