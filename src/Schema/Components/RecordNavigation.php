<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * Previous and next record inside the table's own filtered, ordered set, with the reader's
 * position. v5 has no equivalent (its record pages resolve one model with no list context). Server
 * computed, since the order is SQL. Two urls and two numbers travel; a missing url means an edge,
 * drawn disabled rather than removed. It does not wrap, unlike the consumer: "Next" from "340 of
 * 340" landing on "1 of 340" would contradict the readout. A record that has left the set draws no
 * neighbours and says why.
 */
final class RecordNavigation extends Component
{
    private ?Table $table = null;

    private ?string $record = null;

    private string|Closure|null $url = null;

    /**
     * The table is not serialized, only what it resolves, so passing the list page's table
     * guarantees the reader's own set.
     */
    public function table(Table $table): static
    {
        $this->table = $table;

        return $this;
    }

    /** The current record, or its row key. */
    public function record(Model|int|string $key): static
    {
        $key = match (true) {
            $key instanceof Model => is_scalar($key->getKey()) ? (string) $key->getKey() : '',
            default => (string) $key,
        };

        if ($key === '') {
            throw new InvalidArgumentException('A record navigation needs the current record\'s row key; an empty one cannot be located in the set.');
        }

        $this->record = $key;

        return $this;
    }

    /**
     * A literal carries `{key}` only (the Row placeholder scope); a closure receives the
     * neighbour's key.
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
     * At serialization, the only moment the request, the table state and the key are all in hand.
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
            // A nav landmark needs an accessible name.
            'label' => $this->chrome('resources.navigation_label'),
            'previous' => $this->chrome('resources.navigation_previous'),
            'next' => $this->chrome('resources.navigation_next'),
            // The template travels and the renderer substitutes, as the pagination summary does.
            'position' => $this->chrome('resources.navigation_position'),
            'stale' => $this->chrome('resources.navigation_stale'),
        ]);

        if ($neighbours === null) {
            // A stale record claims no position.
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

    /** The table state rides every step, or the second Next would walk the whole table's order. */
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

        // The resolved value is checked again: registration saw only the literal.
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
