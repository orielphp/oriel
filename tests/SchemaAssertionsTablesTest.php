<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Testing\SchemaAssertions;
use PHPUnit\Framework\AssertionFailedError;

class SatOrder extends Model
{
    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;
}

function satOrders(): Table
{
    return Table::make('orders')
        ->records([
            ['_key' => 'a1', 'reference' => 'ORD-1', 'status' => 'Shipped', 'tags' => ['rush', 'gift']],
            ['_key' => 'a2', 'reference' => 'ORD-2', 'status' => 'Pending', 'tags' => []],
        ])
        ->columns([
            TextColumn::make('reference'),
            TextColumn::make('status')->formatStateUsing(static fn (string $state): string => strtoupper($state)),
            TextColumn::make('tags'),
            TextColumn::make('secret')->hidden(),
        ]);
}

function satProducts(): Table
{
    return Table::make('products')
        ->records([['_key' => 7, 'name' => 'Kettle']])
        ->columns([TextColumn::make('name')]);
}

function satTwoTables(): Stack
{
    return Stack::make()->schema([Heading::make('Shop'), satOrders(), satProducts()]);
}

function satFails(Closure $assertion, string $message = ''): void
{
    expect($assertion)->toThrow(AssertionFailedError::class, $message);
}

it('sees records by key and by model, and fails naming what the table draws', function (): void {
    $orders = satOrders();

    SchemaAssertions::assertCanSeeTableRecords($orders, ['a1', 'a2']);
    SchemaAssertions::assertCanSeeTableRecords($orders, collect([new SatOrder(['id' => 'a1'])]));

    satFails(fn () => SchemaAssertions::assertCanSeeTableRecords($orders, ['a1', 'zz']), 'with key [zz]. Drawn keys: a1, a2');
});

it('does not see a record the page leaves out, and fails on one it draws', function (): void {
    $orders = satOrders();

    SchemaAssertions::assertCanNotSeeTableRecords($orders, ['zz']);

    satFails(fn () => SchemaAssertions::assertCanNotSeeTableRecords($orders, ['zz', 'a2']), 'with key [a2]');
});

it('counts the records on the drawn page', function (): void {
    SchemaAssertions::assertCountTableRecords(satOrders(), 2);

    satFails(fn () => SchemaAssertions::assertCountTableRecords(satOrders(), 3), 'draws [3] records on this page. It draws [2]');
});

it('finds a column by name, hands the closure the serialized column, and lists the columns on failure', function (): void {
    $orders = satOrders();

    SchemaAssertions::assertTableColumnExists($orders, 'reference');
    SchemaAssertions::assertTableColumnExists($orders, 'reference', static fn (array $column): bool => $column['label'] === 'Reference');

    satFails(fn () => SchemaAssertions::assertTableColumnExists($orders, 'missing'), 'Columns: reference, status, tags');
    satFails(fn () => SchemaAssertions::assertTableColumnExists($orders, 'reference', static fn (): bool => false), 'matches the provided configuration');
});

it('says a column does not exist, a hidden one included, or that it does not match', function (): void {
    $orders = satOrders();

    SchemaAssertions::assertTableColumnDoesNotExist($orders, 'missing');
    SchemaAssertions::assertTableColumnDoesNotExist($orders, 'secret');
    SchemaAssertions::assertTableColumnDoesNotExist($orders, 'reference', static fn (array $column): bool => isset($column['sortable']));

    satFails(fn () => SchemaAssertions::assertTableColumnDoesNotExist($orders, 'reference'), 'has no column named [reference]');
    satFails(fn () => SchemaAssertions::assertTableColumnDoesNotExist($orders, 'reference', static fn (): bool => true), 'does not match');
});

it('asserts a cell as the column formatted it, for a model or a key', function (): void {
    $orders = satOrders();

    SchemaAssertions::assertTableColumnStateSet($orders, 'status', 'SHIPPED', 'a1');
    SchemaAssertions::assertTableColumnStateSet($orders, 'status', 'PENDING', new SatOrder(['id' => 'a2']));
    SchemaAssertions::assertTableColumnStateSet($orders, 'tags', ['rush', 'gift'], 'a1');
    SchemaAssertions::assertTableColumnStateNotSet($orders, 'status', 'Shipped', 'a1');
    SchemaAssertions::assertTableColumnStateNotSet($orders, 'tags', ['rush'], 'a1');

    satFails(fn () => SchemaAssertions::assertTableColumnStateSet($orders, 'status', 'Shipped', 'a1'), 'expected state for record [a1]');
    satFails(fn () => SchemaAssertions::assertTableColumnStateNotSet($orders, 'status', 'SHIPPED', 'a1'), 'does not have the given state');
    satFails(fn () => SchemaAssertions::assertTableColumnStateSet($orders, 'nope', 'x', 'a1'), 'column named [nope]');
    satFails(fn () => SchemaAssertions::assertTableColumnStateSet($orders, 'status', 'x', 'zz'), 'draws the record with key [zz]');
});

it('reads a decorated cell as its value', function (): void {
    $table = Table::make('orders')
        ->records([['_key' => '1', 'status' => 'Shipped']])
        ->columns([TextColumn::make('status')->tooltip(static fn (): string => 'On its way')]);

    SchemaAssertions::assertTableColumnStateSet($table, 'status', 'Shipped', '1');
});

it('names the tables when a schema draws several and none is named', function (): void {
    satFails(fn () => SchemaAssertions::assertCountTableRecords(satTwoTables(), 2), 'several tables [orders, products]');
    satFails(fn () => SchemaAssertions::assertTableColumnExists(satTwoTables(), 'name'), 'several tables [orders, products]');
});

it('addresses one of several tables by its id, and an integer key reads as its string', function (): void {
    $schema = satTwoTables();

    SchemaAssertions::assertCountTableRecords($schema, 2, 'orders');
    SchemaAssertions::assertCanSeeTableRecords($schema, [7], 'products');
    SchemaAssertions::assertCanNotSeeTableRecords($schema, ['a1'], 'products');
    SchemaAssertions::assertTableColumnExists($schema, 'name', null, 'products');
    SchemaAssertions::assertTableColumnDoesNotExist($schema, 'name', null, 'orders');
    SchemaAssertions::assertTableColumnStateSet($schema, 'name', 'Kettle', 7, 'products');

    satFails(fn () => SchemaAssertions::assertCountTableRecords($schema, 1, 'users'), 'draws a table [users]. Tables: orders, products');
});

it('fails on a schema with no table', function (): void {
    satFails(fn () => SchemaAssertions::assertCountTableRecords(Heading::make('Shop'), 0), 'draws none');
});

it('refuses a record that is neither a model nor a key', function (): void {
    expect(fn () => SchemaAssertions::assertCanSeeTableRecords(satOrders(), [['a1']]))->toThrow(InvalidArgumentException::class);
});
