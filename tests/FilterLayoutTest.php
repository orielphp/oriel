<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Support\GridVocabulary;

function filterLayoutTable(): Table
{
    return Table::make('members')
        ->records(fn (): array => [['name' => 'Ada']])
        ->columns([TextColumn::make('name')])
        ->filters([Filter::make('recent')]);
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

it('carries v5\'s tenth layout, Hidden, which draws no filter control while the filters still apply', function () {
    expect(FiltersLayout::cases())->toHaveCount(10)
        ->and(filterLayoutTable()->filtersLayout(FiltersLayout::Hidden)->toNode()['props']['filtersLayout'])->toBe('hidden')
        ->and(fn () => filterLayoutTable()->filtersLayout(FiltersLayout::Hidden)->filtersFormWidth(Width::TwoExtraLarge)->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::Hidden');
});

it('carries a filters form max height for the dropdown only, as a plain CSS length', function () {
    expect(filterLayoutTable()->filtersFormMaxHeight('20rem')->toNode()['props']['filtersFormMaxHeight'])->toBe('20rem')
        ->and(filterLayoutTable()->filtersLayout(FiltersLayout::Dropdown)->filtersFormMaxHeight(fn (): string => '50vh')->toNode()['props']['filtersFormMaxHeight'])->toBe('50vh')
        ->and(filterLayoutTable()->filtersFormMaxHeight(null)->toNode()['props'])->not->toHaveKey('filtersFormMaxHeight')
        ->and(fn () => filterLayoutTable()->filtersFormMaxHeight('calc(100vh - 2rem); color: red')->toNode())->toThrow(InvalidArgumentException::class, 'takes a plain CSS length')
        ->and(fn () => filterLayoutTable()->filtersLayout(FiltersLayout::Modal)->filtersFormMaxHeight('20rem')->toNode())->toThrow(InvalidArgumentException::class, 'reads it only in the dropdown');
});

it('carries a filter column start beside its span, omitted when unset', function () {
    $wire = fn (Filter $filter): array => filterLayoutTable()->filters([$filter])->toNode()['props']['filters'][0];

    expect($wire(Filter::make('a')->columnStart(2)))->toHaveKey('columnStart', 2)
        ->and($wire(Filter::make('a')->columnStart(['lg' => 3])))->toHaveKey('columnStart', GridVocabulary::normalizeStart(['lg' => 3]))
        ->and($wire(Filter::make('a')->columnStart(fn (): int => 4)))->toHaveKey('columnStart', 4)
        ->and($wire(Filter::make('a')))->not->toHaveKey('columnStart');
});

it('places the filters in an author schema, appending the ones it does not name in declaration order', function () {
    $table = filterLayoutTable()
        ->filters([Filter::make('recent'), Filter::make('mine'), Filter::make('open')])
        ->filtersFormSchema(fn (array $filters): array => [
            Section::make('Visibility')->schema([$filters['open']])->columns(2),
        ]);

    $schema = $table->toNode()['props']['filtersFormSchema'];

    expect($schema[0]['type'])->toBe('section')
        ->and($schema[0]['children'][0])->toBe(['type' => 'table-filter-slot', 'props' => ['name' => 'open']])
        ->and(array_column(array_column(array_slice($schema, 1), 'props'), 'name'))->toBe(['recent', 'mine']);
});

it('hands the closure only the filters the table would draw in its form', function () {
    $seen = [];
    filterLayoutTable()
        ->filters([Filter::make('shown'), Filter::make('gone')->hidden(), Filter::make('placed')->placement('toolbar-end')])
        ->filtersFormSchema(function (array $filters) use (&$seen): array {
            $seen = array_keys($filters);

            return [];
        })
        ->toNode();

    expect($seen)->toBe(['shown']);
});

it('refuses a filter named twice, a closure returning something else, and no filtersFormSchema on a hidden layout', function () {
    expect(fn () => filterLayoutTable()->filtersFormSchema(fn (array $filters): array => [$filters['recent'], $filters['recent']])->toNode())
        ->toThrow(InvalidArgumentException::class, 'places the filter "recent" twice')
        ->and(fn () => filterLayoutTable()->filtersFormSchema(fn (array $filters): array => [Section::make('x')->schema([TextInput::make('stray')])])->toNode())
        ->toThrow(InvalidArgumentException::class, 'only layout components and filters')
        ->and(fn () => filterLayoutTable()->filtersLayout(FiltersLayout::Hidden)->filtersFormSchema(fn (array $filters): array => [])->toNode())
        ->toThrow(InvalidArgumentException::class, 'draws no form');
});

it('sends no filters form schema unless one was declared', function () {
    expect(filterLayoutTable()->toNode()['props'])->not->toHaveKey('filtersFormSchema');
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
    // The renderer receives the layout and derives v5's default from it, so nothing is written
    // here and a table that never calls this method keeps its wire shape.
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
