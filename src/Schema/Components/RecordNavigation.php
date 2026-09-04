<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * ADR-0075: previous and next record, inside the table's own filtered, ordered
 * set, with the reader's position in it.
 *
 * A reader who opened one record from a filtered, sorted list wants to move to
 * the record beside it in THAT list, not in the whole table. The consumer this
 * comes from does it on five surfaces; Filament v5 does not do it at all, and
 * structurally cannot as written — its `EditRecord` and `ViewRecord` use only
 * `InteractsWithRecord`, whose `resolveRecord()` resolves one model by key with
 * no query, filter or order context, and only `ListRecords` carries the table
 * machinery (verified at v5.7.8, `c75e0a9`). So this is an Oriel capability
 * measured against a consumer rather than a port measured against Filament.
 *
 * THE DESCRIPTOR IS SERVER COMPUTED, following ADR-0058 D1's precedent for the
 * same reason at one remove: a group's title closure cannot travel, so its
 * boundaries are server work by construction; here the ORDER cannot travel — it
 * is SQL — so the neighbours are, and the position may as well be.
 *
 * WHAT RIDES THE WIRE IS TWO URLS AND TWO NUMBERS. Absent `previousUrl` or
 * `nextUrl` means the reader is at that edge, and the renderer draws the control
 * disabled rather than removing it: the project's posture is to make a state
 * legible rather than delete the affordance that would announce it (the
 * pending-versus-applied Apply button, the `(continued)` group heading, an
 * applied view's drift notice). That is a DELIBERATE DIVERGENCE from the
 * consumer, which wraps — previous from the first record goes to the last — and
 * the falsifier is the position readout this node also draws: "Next" from
 * "340 of 340" landing on "1 of 340" contradicts the number beside it. Wrapping
 * is coherent only for chrome that shows no position, which is what the
 * consumer has.
 *
 * A RECORD THAT HAS LEFT THE SET draws no neighbours at all and says why. The
 * reader was looking at it while a filter stopped matching it, or while it was
 * deleted; a key anchor can SEE that where a stored offset cannot, and the drift
 * contract's answer everywhere else is to report what stopped applying rather
 * than apply something wrong (ADR-0069 D2).
 */
final class RecordNavigation extends Component
{
    private ?Table $table = null;

    private ?string $record = null;

    private string|Closure|null $url = null;

    /**
     * The set this navigates. The table is not serialized: only the neighbours
     * and the position it resolves are, so passing the list page's own table
     * here costs the wire nothing and guarantees the set is the one the reader
     * saw rather than a second description of it.
     */
    public function table(Table $table): static
    {
        $this->table = $table;

        return $this;
    }

    /** The row key of the record the reader is looking at. */
    public function record(string $key): static
    {
        if ($key === '') {
            throw new InvalidArgumentException('A record navigation needs the current record\'s row key; an empty one cannot be located in the set.');
        }

        $this->record = $key;

        return $this;
    }

    /**
     * Where a neighbour is opened. A literal carries `{key}` and nothing else,
     * the same `PlaceholderScope::Row` contract a record url and a column url
     * obey; a Closure receives the neighbour's key and returns its url, which is
     * the form a resource route needs.
     */
    public function url(string|Closure $url): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
        }

        $this->url = $url;

        return $this;
    }

    protected function type(): string
    {
        return 'record-navigation';
    }

    /**
     * Resolves the descriptor at serialization, which is the only moment all
     * three of the request, the table's state and the current key are in hand.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $this->assertComplete();

        /** @var Table $table */
        $table = $this->table;
        /** @var string $record */
        $record = $this->record;

        $neighbours = $table->recordNeighbours(request(), $record);

        $this->prop('labels', [
            // The landmark's own name. Two controls could live in a bare div,
            // but this IS navigation, and a nav landmark with no accessible
            // name is the defect the doctrine says to fix rather than inherit.
            'label' => $this->chrome('resources.navigation_label'),
            'previous' => $this->chrome('resources.navigation_previous'),
            'next' => $this->chrome('resources.navigation_next'),
            // The interpolating string travels as its TEMPLATE and the renderer
            // substitutes, exactly as the pagination summary does: `chrome()`
            // takes no replacement parameter, and the two numbers are on the
            // wire anyway because the edges are derived from them.
            'position' => $this->chrome('resources.navigation_position'),
            'stale' => $this->chrome('resources.navigation_stale'),
        ]);

        if ($neighbours === null) {
            // Canonical minimisation: the stale case carries the marker and
            // nothing else, so no position is claimed for a record that has no
            // position.
            $this->prop('stale', true);

            return parent::resolveProps();
        }

        $this->prop('position', $neighbours['position']);
        $this->prop('total', $neighbours['total']);

        foreach (['previous', 'next'] as $side) {
            $key = $neighbours[$side];

            if ($key !== null) {
                $this->prop($side.'Url', $this->resolveUrl($key));
            }
        }

        return parent::resolveProps();
    }

    /**
     * A neighbour's url, with the table's own state carried onto it.
     *
     * The state rides EVERY step rather than only the first. A neighbour url
     * without it lands on a page whose set is the whole table, so the reader's
     * second Next walks a different order and the position readout jumps — which
     * is a break the author cannot see and should not have to remember to
     * prevent, so the node does it rather than the `url()` closure.
     */
    private function resolveUrl(string $key): string
    {
        /** @var Table $table */
        $table = $this->table;

        if (is_string($this->url)) {
            return $table->carryStateOnUrl(str_replace('{key}', rawurlencode($key), $this->url));
        }

        $url = $this->evaluate($this->url, ['key' => $key]);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException('A record navigation url() closure must return the neighbour\'s url as a non-empty string.');
        }

        // The scope guard runs again on the resolved value, per the ADR-0017
        // amendment: registration only ever saw a literal.
        PlaceholderScope::Row->assert($url);

        return $table->carryStateOnUrl(str_replace('{key}', rawurlencode($key), $url));
    }

    private function assertComplete(): void
    {
        if ($this->table === null) {
            throw new LogicException('A record navigation needs the table that defines the set: call table().');
        }

        if ($this->record === null) {
            throw new LogicException('A record navigation needs the current record\'s row key: call record().');
        }

        if ($this->url === null) {
            throw new LogicException('A record navigation needs somewhere to open a neighbour: call url().');
        }
    }
}
