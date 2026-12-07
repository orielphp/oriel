<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Table assertions over the drawn tree, named as v5's `TestsRecords` and `TestsColumns` name them.
 * A table is addressed by its id, which only has to be given when the schema draws more than one.
 * What is asserted is what the node carries: the page of rows the request drew, and each cell as
 * the column formatted it.
 */
trait AssertsTables
{
    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  iterable<mixed>  $records  models, or their row keys
     */
    public static function assertCanSeeTableRecords(array|Component|Envelope|Page|TestResponse $schema, iterable $records, ?string $table = null): void
    {
        $props = self::tableProps($schema, $table);
        $drawn = self::tableRowKeys($props);
        $missing = array_values(array_diff(self::recordKeys($records), $drawn));

        Assert::assertSame(
            [],
            $missing,
            sprintf('Failed asserting that the table [%s] draws the record(s) with key [%s]. Drawn keys: %s.', self::tableId($props), implode(', ', $missing), self::listed($drawn)),
        );
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  iterable<mixed>  $records  models, or their row keys
     */
    public static function assertCanNotSeeTableRecords(array|Component|Envelope|Page|TestResponse $schema, iterable $records, ?string $table = null): void
    {
        $props = self::tableProps($schema, $table);
        $seen = array_values(array_intersect(self::recordKeys($records), self::tableRowKeys($props)));

        Assert::assertSame(
            [],
            $seen,
            sprintf('Failed asserting that the table [%s] does not draw the record(s) with key [%s].', self::tableId($props), implode(', ', $seen)),
        );
    }

    /**
     * Counts the rows on the drawn page, which is not the table's total: a paginated table draws
     * one page of its records.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertCountTableRecords(array|Component|Envelope|Page|TestResponse $schema, int $count, ?string $table = null): void
    {
        $props = self::tableProps($schema, $table);
        $drawn = count(self::tableRowKeys($props));

        Assert::assertSame(
            $count,
            $drawn,
            sprintf('Failed asserting that the table [%s] draws [%d] records on this page. It draws [%d].', self::tableId($props), $count, $drawn),
        );
    }

    /**
     * The closure receives the serialized column.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  (Closure(array<string, mixed>): bool)|null  $checkColumnUsing
     */
    public static function assertTableColumnExists(array|Component|Envelope|Page|TestResponse $schema, string $name, ?Closure $checkColumnUsing = null, ?string $table = null): void
    {
        $props = self::tableProps($schema, $table);
        $column = self::tableColumn($props, $name);

        Assert::assertNotNull(
            $column,
            sprintf('Failed asserting that the table [%s] has a column named [%s]. Columns: %s.', self::tableId($props), $name, self::listed(self::tableColumnKeys($props))),
        );

        if ($checkColumnUsing !== null) {
            Assert::assertTrue(
                $checkColumnUsing($column),
                sprintf('Failed asserting that the column [%s] of the table [%s] matches the provided configuration.', $name, self::tableId($props)),
            );
        }
    }

    /**
     * Without a closure, the column is absent, which a column hidden at serialization is. With
     * one, the column may exist but must not match.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  (Closure(array<string, mixed>): bool)|null  $checkColumnUsing
     */
    public static function assertTableColumnDoesNotExist(array|Component|Envelope|Page|TestResponse $schema, string $name, ?Closure $checkColumnUsing = null, ?string $table = null): void
    {
        $props = self::tableProps($schema, $table);
        $column = self::tableColumn($props, $name);

        if ($column === null) {
            return;
        }

        Assert::assertNotNull(
            $checkColumnUsing,
            sprintf('Failed asserting that the table [%s] has no column named [%s].', self::tableId($props), $name),
        );

        Assert::assertFalse(
            $checkColumnUsing($column),
            sprintf('Failed asserting that the column [%s] of the table [%s] does not match the provided configuration.', $name, self::tableId($props)),
        );
    }

    /**
     * The state is the cell as drawn, so what the column's formatting produced, compared loosely
     * as v5 compares; an array on either side is compared as its JSON.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertTableColumnStateSet(array|Component|Envelope|Page|TestResponse $schema, string $column, mixed $state, mixed $record, ?string $table = null): void
    {
        [$props, $key, $actual] = self::cellState($schema, $column, $record, $table);

        Assert::assertEquals(
            self::comparable($state),
            self::comparable($actual),
            sprintf('Failed asserting that the column [%s] of the table [%s] has the expected state for record [%s].', $column, self::tableId($props), $key),
        );
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertTableColumnStateNotSet(array|Component|Envelope|Page|TestResponse $schema, string $column, mixed $state, mixed $record, ?string $table = null): void
    {
        [$props, $key, $actual] = self::cellState($schema, $column, $record, $table);

        Assert::assertNotEquals(
            self::comparable($state),
            self::comparable($actual),
            sprintf('Failed asserting that the column [%s] of the table [%s] does not have the given state for record [%s].', $column, self::tableId($props), $key),
        );
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return array<string, mixed>
     */
    private static function tableProps(array|Component|Envelope|Page|TestResponse $schema, ?string $id): array
    {
        $tables = array_map(
            static fn (array $table): array => self::asSchemaNode($table['props'] ?? null) ?? [],
            self::schemaComponentsOfType($schema, 'table'),
        );
        $ids = array_map(self::tableId(...), $tables);

        if ($id === null) {
            Assert::assertNotSame([], $tables, 'Failed asserting that the schema draws a table: it draws none.');
            Assert::assertCount(1, $tables, sprintf('The schema draws several tables [%s]. Name the one to assert on.', implode(', ', $ids)));

            return $tables[0];
        }

        $index = array_search($id, $ids, true);

        Assert::assertNotFalse($index, sprintf('Failed asserting that the schema draws a table [%s]. Tables: %s.', $id, self::listed($ids)));

        return $tables[$index];
    }

    /** @param  array<string, mixed>  $props */
    private static function tableId(array $props): string
    {
        return is_string($props['id'] ?? null) ? $props['id'] : '';
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<array<string, mixed>>
     */
    private static function tableRows(array $props): array
    {
        return array_values(array_filter(array_map(self::asSchemaNode(...), (array) ($props['rows'] ?? []))));
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private static function tableRowKeys(array $props): array
    {
        return array_map(static fn (array $row): string => is_scalar($row['_key'] ?? null) ? (string) $row['_key'] : '', self::tableRows($props));
    }

    /**
     * Every column, a layout container's children included, in document order.
     *
     * @param  array<string, mixed>  $props
     * @return list<array<string, mixed>>
     */
    private static function tableColumns(array $props): array
    {
        return self::flattenColumns($props['columns'] ?? []);
    }

    /** @return list<array<string, mixed>> */
    private static function flattenColumns(mixed $columns): array
    {
        $flat = [];

        foreach ((array) $columns as $column) {
            $node = self::asSchemaNode($column);

            if ($node === null) {
                continue;
            }

            array_push($flat, ...(isset($node['children']) ? self::flattenColumns($node['children']) : [$node]));
        }

        return $flat;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private static function tableColumnKeys(array $props): array
    {
        return array_map(static fn (array $column): string => is_string($column['key'] ?? null) ? $column['key'] : '', self::tableColumns($props));
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>|null
     */
    private static function tableColumn(array $props, string $name): ?array
    {
        return array_find(self::tableColumns($props), static fn (array $column): bool => ($column['key'] ?? null) === $name);
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return array{array<string, mixed>, string, mixed} the table props, the record key and the cell's state
     */
    private static function cellState(array|Component|Envelope|Page|TestResponse $schema, string $column, mixed $record, ?string $table): array
    {
        $props = self::tableProps($schema, $table);

        Assert::assertNotNull(
            self::tableColumn($props, $column),
            sprintf('Failed asserting that the table [%s] has a column named [%s]. Columns: %s.', self::tableId($props), $column, self::listed(self::tableColumnKeys($props))),
        );

        [$key] = self::recordKeys([$record]);
        $row = array_find(self::tableRows($props), static fn (array $row): bool => ($row['_key'] ?? null) === $key);

        Assert::assertNotNull(
            $row,
            sprintf('Failed asserting that the table [%s] draws the record with key [%s]. Drawn keys: %s.', self::tableId($props), $key, self::listed(self::tableRowKeys($props))),
        );

        $cell = $row[$column] ?? null;

        if (is_array($cell) && array_key_exists('value', $cell)) {
            $cell = $cell['value'];
        } elseif (is_array($cell) && array_key_exists('html', $cell)) {
            $cell = $cell['html'];
        }

        return [$props, $key, $cell];
    }

    /**
     * @param  iterable<mixed>  $records
     * @return list<string>
     */
    private static function recordKeys(iterable $records): array
    {
        $keys = [];

        foreach ($records as $record) {
            $key = $record instanceof Model ? $record->getKey() : $record;

            if (! is_scalar($key)) {
                throw new InvalidArgumentException('A table record is a model or its row key.');
            }

            $keys[] = (string) $key;
        }

        return $keys;
    }

    private static function comparable(mixed $state): mixed
    {
        return is_array($state) ? json_encode($state) : $state;
    }

    /** @param  list<string>  $items */
    private static function listed(array $items): string
    {
        return $items === [] ? '(none)' : implode(', ', $items);
    }
}
