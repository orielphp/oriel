<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\Layout\Split as LayoutSplit;
use Oriel\Oriel\Schema\Columns\Layout\Stack as LayoutStack;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// A column or a layout container the reader's screen takes off, a table that stacks below sm,
// and a grid of record cards. The first is a different question from hidden(), the author's
// condition, and from the column manager's toggle, the reader's own choice: the screen is the
// reader's, the server never sees it, and so none of it may gate what the server answers.

function responsiveTable(TextColumn ...$columns): Table
{
    return Table::make('members')
        ->columns($columns === [] ? [TextColumn::make('name')->label('Name')] : $columns)
        ->records([['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com', 'plan' => 'Pro']]);
}

function responsiveColumns(Table $table): array
{
    return $table->toNode()['props']['columns'];
}

it('puts hiddenFrom and visibleFrom on the column, each omitted when unset', function (): void {
    $plain = TextColumn::make('name')->label('Name')->toArray();
    $both = TextColumn::make('email')->label('Email')->visibleFrom('md')->hiddenFrom('2xl')->toArray();

    expect($plain)->not->toHaveKey('hiddenFrom')->not->toHaveKey('visibleFrom')
        ->and($both['hiddenFrom'])->toBe('2xl')
        ->and($both['visibleFrom'])->toBe('md')
        ->and(TextColumn::make('a')->hiddenFrom('lg')->toArray())->not->toHaveKey('visibleFrom');
});

it('takes the five breakpoints v5 has a rule for and refuses any other', function (string $breakpoint): void {
    expect(TextColumn::make('a')->hiddenFrom($breakpoint)->toArray()['hiddenFrom'])->toBe($breakpoint);
})->with(['sm', 'md', 'lg', 'xl', '2xl']);

it('refuses a breakpoint that would hide nothing, where v5 accepts it silently', function (string $method, string $breakpoint): void {
    expect(fn () => TextColumn::make('a')->{$method}($breakpoint))
        ->toThrow(InvalidArgumentException::class, $method.'() takes one of sm, md, lg, xl, 2xl');
})->with([
    ['hiddenFrom', 'tablet'],
    ['visibleFrom', 'base'],
    ['hiddenFrom', 'default'],
    ['visibleFrom', 'MD'],
    ['hiddenFrom', ''],
]);

it('resolves a closure at serialization, and refuses what it resolves to just as loudly', function (): void {
    $width = new ArrayObject(['breakpoint' => 'md']);
    $column = TextColumn::make('a')->label('A')->hiddenFrom(fn (): string => $width['breakpoint']);

    expect($column->toArray()['hiddenFrom'])->toBe('md');

    $width['breakpoint'] = 'tablet';

    expect(fn () => $column->toArray())->toThrow(InvalidArgumentException::class, 'hiddenFrom() takes one of');
    expect(TextColumn::make('a')->label('A')->hiddenFrom(fn (): ?string => null)->toArray())->not->toHaveKey('hiddenFrom');
    expect(fn () => TextColumn::make('a')->label('A')->hiddenFrom(fn (): int => 3)->toArray())
        ->toThrow(InvalidArgumentException::class, 'resolved to int');
});

it('clears with null, as v5 does', function (): void {
    expect(TextColumn::make('a')->label('A')->hiddenFrom('md')->hiddenFrom(null)->toArray())->not->toHaveKey('hiddenFrom');
});

it('rides a layout container as well as a column, as v5 carries the trait on both', function (): void {
    $columns = responsiveColumns(
        Table::make('members')
            ->columns([
                LayoutSplit::make([
                    TextColumn::make('name')->label('Name')->hiddenFrom('lg'),
                    LayoutStack::make([TextColumn::make('email')->label('Email')])->visibleFrom('md'),
                ]),
            ])
            ->records([['_key' => '1', 'name' => 'Ada', 'email' => 'x']]),
    );

    $stack = $columns[0]['children'][1];

    expect($columns[0]['children'][0]['hiddenFrom'])->toBe('lg')
        ->and($stack['visibleFrom'])->toBe('md')
        ->and($columns[0])->not->toHaveKey('hiddenFrom');
});

it('does not gate the sort, the search or the summary, which the screen has no say in', function (): void {
    $table = Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('plan')->label('Plan')->sortable()->searchable()->summarize(Sum::make())->hiddenFrom('md'),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'plan' => 4]]);

    $plan = collect(responsiveColumns($table))->firstWhere('key', 'plan');

    // The column is still on the wire, still sortable and searchable: the data is there, the
    // viewport is not. A records() array sends no search and no sortable header (ADR-0011 amendments of 2026-12-02), so both are read on a closure source.
    $closure = collect(responsiveColumns(Table::make('members')->columns([TextColumn::make('plan')->sortable()->searchable()->hiddenFrom('md')])->records(onePage([]))))->firstWhere('key', 'plan');

    expect($closure['sortable'])->toBeTrue()
        ->and($closure['searchable'])->toBeTrue()
        ->and($plan['hiddenFrom'])->toBe('md')
        ->and($table->toNode()['props'])->toHaveKey('summaries')
        // POSITIVE CONTROL: hidden() is the author's drop, and does take the column off all of it.
        ->and(array_column(responsiveColumns(
            Table::make('members')
                ->columns([TextColumn::make('name')->label('Name'), TextColumn::make('plan')->label('Plan')->sortable()->hidden()])
                ->records([['_key' => '1', 'name' => 'Ada', 'plan' => 4]]),
        ), 'key'))->toBe(['name']);
});

it('keeps a hiddenFrom column in the set an export starts ticked, and drops hidden() from it', function (): void {
    $table = Table::make('members')->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('plan')->label('Plan')->hiddenFrom('md'),
        TextColumn::make('email')->label('Email')->visibleFrom('lg'),
        TextColumn::make('secret')->label('Secret')->hidden(),
        TextColumn::make('draft')->label('Draft')->toggleable(isToggledHiddenByDefault: true),
    ]);

    $keys = (new ReflectionMethod($table, 'exportVisibleColumnKeys'))->invoke($table);

    expect($keys)->toBe(['name', 'plan', 'email']);
});

describe('stackedOnMobile', function (): void {
    it('is one flag on the table, absent by default', function (): void {
        expect(responsiveTable()->toNode()['props'])->not->toHaveKey('stackedOnMobile')
            ->and(responsiveTable()->stackedOnMobile()->toNode()['props']['stackedOnMobile'])->toBeTrue()
            ->and(responsiveTable()->stackedOnMobile(false)->toNode()['props'])->not->toHaveKey('stackedOnMobile')
            ->and(responsiveTable()->stackedOnMobile(fn (): bool => true)->toNode()['props']['stackedOnMobile'])->toBeTrue();
    });

    it('is refused beside layout columns, whose records are already blocks, where v5 ignores it', function (): void {
        $layout = fn (): Table => Table::make('members')
            ->columns([LayoutStack::make([TextColumn::make('name')->label('Name')])])
            ->records([['_key' => '1', 'name' => 'Ada']]);

        expect(fn () => $layout()->stackedOnMobile()->toNode())->toThrow(InvalidArgumentException::class, 'stackedOnMobile() and declares layout columns')
            ->and($layout()->toNode()['props']['columnsLayout'])->toBeTrue();
    });
});

describe('contentGrid', function (): void {
    function gridTable(): Table
    {
        return Table::make('members')
            ->columns([LayoutStack::make([TextColumn::make('name')->label('Name')])])
            ->records([['_key' => '1', 'name' => 'Ada']]);
    }

    it('carries the breakpoint map, collapsing to a bare count when only lg is set', function (): void {
        expect(gridTable()->toNode()['props'])->not->toHaveKey('contentGrid')
            ->and(gridTable()->contentGrid(['md' => 2, 'xl' => 3])->toNode()['props']['contentGrid'])->toBe(['md' => 2, 'xl' => 3])
            ->and(gridTable()->contentGrid(['lg' => 3])->toNode()['props']['contentGrid'])->toBe(3)
            ->and(gridTable()->contentGrid(['default' => 2, 'md' => 4])->toNode()['props']['contentGrid'])->toBe(['default' => 2, 'md' => 4])
            ->and(gridTable()->contentGrid(['md' => 2, 'xl' => null])->toNode()['props']['contentGrid'])->toBe(['md' => 2])
            ->and(gridTable()->contentGrid(null)->toNode()['props'])->not->toHaveKey('contentGrid')
            ->and(gridTable()->contentGrid(fn (): array => ['sm' => 2])->toNode()['props']['contentGrid'])->toBe(['sm' => 2]);
    });

    it('refuses a count or a breakpoint the renderer has no class for', function (): void {
        expect(fn () => gridTable()->contentGrid(['md' => 13]))->toThrow(InvalidArgumentException::class)
            ->and(fn () => gridTable()->contentGrid(['md' => 0]))->toThrow(InvalidArgumentException::class)
            ->and(fn () => gridTable()->contentGrid(['huge' => 2]))->toThrow(InvalidArgumentException::class)
            ->and(fn () => gridTable()->contentGrid(fn (): int => 3)->toNode())->toThrow(InvalidArgumentException::class, 'resolved to int');
    });

    it('is refused on a headed table, which has no record list to arrange, where v5 ignores it', function (): void {
        expect(fn () => responsiveTable()->contentGrid(['md' => 2])->toNode())
            ->toThrow(InvalidArgumentException::class, 'contentGrid() but declares no layout columns')
            // POSITIVE CONTROL: the same grid is fine on a layout table.
            ->and(gridTable()->contentGrid(['md' => 2])->toNode()['props'])->toHaveKey('contentGrid');
    });
});
