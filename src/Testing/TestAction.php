<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Names the action a test calls and where the page draws it, as v5's `TestAction` does:
 * `TestAction::make('send')->table($invoice)` is a row action, `->bulk($invoices)` a bulk action
 * over a selection, `->region('aside')` an action drawn in a declared region. A bare key is a page
 * action. Oriel has no mounted component to read the selection from, so the records ride `bulk()`.
 */
final class TestAction
{
    private ?string $row = null;

    /** @var list<string>|null */
    private ?array $selection = null;

    private ?string $region = null;

    private function __construct(public readonly string $key) {}

    public static function make(string $key): self
    {
        return new self($key);
    }

    /**
     * The row the action is drawn on: a model, an array row with a `_key`, or the row key itself.
     *
     * @param  Model|array<string, mixed>|string|int  $record
     */
    public function table(Model|array|string|int $record): self
    {
        $this->row = self::keyOf($record);

        return $this;
    }

    /**
     * The selection a bulk action runs over, each a model, an array row or a row key.
     *
     * @param  iterable<Model|array<string, mixed>|string|int>  $records
     */
    public function bulk(iterable $records): self
    {
        $this->selection = [];

        foreach ($records as $record) {
            $this->selection[] = self::keyOf($record);
        }

        return $this;
    }

    public function region(string $region): self
    {
        $this->region = $region;

        return $this;
    }

    /** @internal */
    public function rowKey(): ?string
    {
        return $this->row;
    }

    /**
     * @internal
     *
     * @return list<string>|null
     */
    public function selectedKeys(): ?array
    {
        return $this->selection;
    }

    /** @internal */
    public function regionName(): ?string
    {
        return $this->region;
    }

    /** @param  Model|array<string, mixed>|string|int  $record */
    private static function keyOf(Model|array|string|int $record): string
    {
        $key = match (true) {
            $record instanceof Model => $record->getKey(),
            is_array($record) => $record['_key'] ?? null,
            default => $record,
        };

        return is_scalar($key) ? (string) $key : throw new InvalidArgumentException('A row is a model, an array row with a "_key" or its key.');
    }
}
