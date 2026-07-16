<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Columns\TextColumn;

class ColumnClosureTestRecord
{
    public function __construct(public string $role) {}
}

it('formats a cell using formatStateUsing with the raw state injected by name', function () {
    expect(TextColumn::make('name')->formatStateUsing(fn ($state) => strtoupper((string) $state))->format('ada'))
        ->toBe('ADA');
});

it('injects the record into formatStateUsing when the parameter is named record', function () {
    $result = TextColumn::make('name')
        ->formatStateUsing(fn ($state, $record) => $record['role'])
        ->format('Ada', ['role' => 'Owner']);

    expect($result)->toBe('Owner');
});

it('injects the record into formatStateUsing by type when the parameter name differs from record', function () {
    $result = TextColumn::make('name')
        ->formatStateUsing(fn ($state, ColumnClosureTestRecord $user) => $user->role)
        ->format('Ada', new ColumnClosureTestRecord('Owner'));

    expect($result)->toBe('Owner');
});

it('injects the column itself into formatStateUsing', function () {
    $column = TextColumn::make('name')->label('Name');
    $result = $column->formatStateUsing(fn ($state, $column) => $column->toArray()['label'])->format('Ada');

    expect($result)->toBe('Name');
});

it('falls back to the real container for an unresolvable typed closure parameter', function () {
    $result = TextColumn::make('name')
        ->formatStateUsing(fn ($state, Request $request) => $request::class)
        ->format('Ada');

    expect($result)->toBe(Request::class);
});

it('falls back to a closure parameter declared default when nothing else resolves it', function () {
    $result = TextColumn::make('name')
        ->formatStateUsing(fn ($state, string $suffix = '!') => $state.$suffix)
        ->format('Ada');

    expect($result)->toBe('Ada!');
});

it('throws naming the parameter when a closure parameter cannot be resolved', function () {
    TextColumn::make('name')
        ->formatStateUsing(fn ($state, $mystery) => $mystery)
        ->format('Ada');
})->throws(InvalidArgumentException::class, 'mystery');

it('lets the most recently called formatter win, matching Filament single-slot precedence', function () {
    expect(TextColumn::make('n')->date('Y-m-d')->numeric(2)->format('1234.5'))->toBe('1,234.50');
    expect(TextColumn::make('d')->numeric(2)->date('Y-m-d')->format('2026-07-15 10:30:00'))->toBe('2026-07-15');

    $overridden = TextColumn::make('d')->date('Y-m-d')->formatStateUsing(fn ($state) => 'overridden');
    expect($overridden->format('2026-07-15 10:30:00'))->toBe('overridden');
});
