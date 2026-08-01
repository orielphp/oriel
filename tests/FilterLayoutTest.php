<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;

/**
 * ADR-0051 D2: where a table's filters render, the filter form's column count,
 * and the width of the layouts that render the form inside a bounded box.
 */
function filterLayoutTable(): Table
{
    return Table::make('members')
        ->records([['name' => 'Ada']])
        ->columns([TextColumn::make('name')])
        ->filters([Filter::make('recent')->query(fn (Builder $query): Builder => $query)]);
}

it('carries each live layout as its kebab wire value', function () {
    // A list of pairs rather than an enum-keyed map: an enum instance cannot be
    // an array key in PHP.
    $cases = [
        [FiltersLayout::AboveContent, 'above-content'],
        [FiltersLayout::AboveContentCollapsible, 'above-content-collapsible'],
        [FiltersLayout::BelowContent, 'below-content'],
        [FiltersLayout::BeforeContent, 'before-content'],
        [FiltersLayout::BeforeContentCollapsible, 'before-content-collapsible'],
        [FiltersLayout::AfterContent, 'after-content'],
        [FiltersLayout::AfterContentCollapsible, 'after-content-collapsible'],
        [FiltersLayout::Modal, 'modal'],
    ];

    foreach ($cases as [$layout, $wire]) {
        expect(filterLayoutTable()->filtersLayout($layout)->toNode()['props']['filtersLayout'])->toBe($wire);
    }
});

it('omits the dropdown default whether it was left unset or set explicitly', function () {
    expect(filterLayoutTable()->toNode()['props'])->not->toHaveKey('filtersLayout')
        ->and(filterLayoutTable()->filtersLayout(FiltersLayout::Dropdown)->toNode()['props'])->not->toHaveKey('filtersLayout');
});

it('does not reproduce v5 inert tenth layout case', function () {
    // v5's FiltersLayout carries a tenth case, Hidden, that no code reads
    // (ADR-0051). Oriel omits it, so the enum has exactly nine cases.
    expect(FiltersLayout::cases())->toHaveCount(9)
        ->and(array_map(static fn (FiltersLayout $case): string => $case->name, FiltersLayout::cases()))
        ->not->toContain('Hidden');
});

it('carries the filter form columns in the shared grid vocabulary', function () {
    expect(filterLayoutTable()->filtersFormColumns(3)->toNode()['props']['filtersFormColumns'])->toBe(3)
        // The shared vocabulary treats a `default` of 1 as implicit and drops it
        // (GridVocabulary's implicitBase), so the canonical form of
        // ['default' => 1, 'sm' => 2] is ['sm' => 2]. Asserted rather than
        // worked around: reusing the vocabulary means inheriting its
        // minimisation, and a filters form is not special.
        ->and(filterLayoutTable()->filtersFormColumns(['default' => 1, 'sm' => 2])->toNode()['props']['filtersFormColumns'])
        ->toBe(['sm' => 2])
        ->and(filterLayoutTable()->filtersFormColumns(['default' => 2, 'lg' => 4])->toNode()['props']['filtersFormColumns'])
        ->toBe(['default' => 2, 'lg' => 4]);
});

it('refuses a column count outside the shared grid vocabulary', function () {
    expect(fn () => filterLayoutTable()->filtersFormColumns(13))->toThrow(InvalidArgumentException::class)
        ->and(fn () => filterLayoutTable()->filtersFormColumns(['nope' => 2]))->toThrow(InvalidArgumentException::class);
});

it('omits an unset column count rather than pre-computing the per-layout default', function () {
    // The renderer receives the layout and derives v5's default from it, so
    // nothing is written here. That is what keeps a table that never calls this
    // method byte-identical to before the method existed (ADR-0051 D2).
    expect(filterLayoutTable()->filtersLayout(FiltersLayout::AboveContent)->toNode()['props'])
        ->not->toHaveKey('filtersFormColumns');
});

it('carries a width for each layout that renders the form in a box', function () {
    foreach ([FiltersLayout::Dropdown, FiltersLayout::Modal, FiltersLayout::BeforeContent, FiltersLayout::BeforeContentCollapsible, FiltersLayout::AfterContent, FiltersLayout::AfterContentCollapsible] as $layout) {
        expect(filterLayoutTable()->filtersLayout($layout)->filtersFormWidth(Width::FourExtraLarge)->toNode()['props']['filtersFormWidth'])
            ->toBe('4xl');
    }
});

it('refuses a width on each always-visible layout, in either declaration order', function () {
    foreach ([FiltersLayout::AboveContent, FiltersLayout::AboveContentCollapsible, FiltersLayout::BelowContent] as $layout) {
        expect(fn () => filterLayoutTable()->filtersLayout($layout)->filtersFormWidth(Width::TwoExtraLarge)->toNode())
            ->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::')
            ->and(fn () => filterLayoutTable()->filtersFormWidth(Width::TwoExtraLarge)->filtersLayout($layout)->toNode())
            ->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::');
    }
});

it('refuses the two ends of the shared width scale a filters form cannot use', function () {
    foreach ([Width::ExtraSmall, Width::SevenExtraLarge, Width::Screen] as $width) {
        expect(fn () => filterLayoutTable()->filtersFormWidth($width))
            ->toThrow(InvalidArgumentException::class, 'is not a usable filters form width');
    }

    expect(fn () => filterLayoutTable()->filtersFormWidth(Width::Small))->not->toThrow(InvalidArgumentException::class)
        ->and(fn () => filterLayoutTable()->filtersFormWidth(Width::SixExtraLarge))->not->toThrow(InvalidArgumentException::class);
});

it('carries nothing at all when no layout control was set', function () {
    $props = filterLayoutTable()->toNode()['props'];

    expect($props)->not->toHaveKey('filtersLayout')
        ->and($props)->not->toHaveKey('filtersFormColumns')
        ->and($props)->not->toHaveKey('filtersFormWidth');
});
