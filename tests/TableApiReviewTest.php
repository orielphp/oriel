<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\FiltersResetPosition;
use Oriel\Oriel\Schema\Enums\VerticalAlignment;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;

/**
 * The 2026-10-19 API review's table entries that are one assertion each: the VerticalAlignment
 * enum, completeEdit()'s body, searchDebounce()'s duration, per row money(), the actions column
 * label, plain string filter buttons, the filter layout setters, the closure sweep over the table
 * booleans, reorderable()'s v5 positions and the saved view delete control.
 */
function reviewTable(): Table
{
    return Table::make('members')
        ->records([['_key' => '1', 'name' => 'Ada', 'amount' => 1250, 'currency' => 'EUR']])
        ->columns([TextColumn::make('name')]);
}

/** @return array<string, mixed> */
function reviewProps(Table $table, ?Request $request = null): array
{
    app()->instance('request', $request ?? Request::create('/members'));

    return $table->toNode()['props'];
}

// ---------------------------------------------------------------------------
// VerticalAlignment
// ---------------------------------------------------------------------------

it('takes the VerticalAlignment enum or its string on a column, omitting the centre default', function (): void {
    $alignment = static fn (mixed $value): mixed => TextColumn::make('a')->verticalAlignment($value)->toArray()['verticalAlignment'] ?? null;

    expect(array_map(static fn (VerticalAlignment $case): string => $case->value, VerticalAlignment::cases()))->toBe(['start', 'center', 'end'])
        ->and($alignment(VerticalAlignment::End))->toBe('end')
        ->and($alignment('end'))->toBe('end')
        ->and($alignment(fn (): VerticalAlignment => VerticalAlignment::Start))->toBe('start')
        ->and($alignment(fn (): string => 'end'))->toBe('end')
        ->and($alignment(VerticalAlignment::Center))->toBeNull()
        ->and(fn () => TextColumn::make('a')->verticalAlignment('top'))->toThrow(InvalidArgumentException::class, 'Unknown flex vertical alignment "top"');
});

// ---------------------------------------------------------------------------
// completeEdit() returns the cell body
// ---------------------------------------------------------------------------

class ReviewEditedTask extends Model
{
    protected $guarded = [];
}

function reviewEditableTable(?Closure $after = null): Table
{
    return Table::make('tasks')
        ->columns([
            TextInputColumn::make('title')
                ->updateStateUsing('/cell')
                ->tooltip(fn (mixed $state): string => 'Was '.$state)
                ->afterStateUpdated($after),
        ])
        ->records([['_key' => '1', 'title' => 'a']]);
}

it('answers completeEdit() with the {cell} body the response is, decorations included', function (): void {
    $table = reviewEditableTable();

    expect($table->completeEdit('title', 'b', ['_key' => '1', 'title' => 'b']))
        ->toBe(['cell' => ['value' => 'b', 'tooltip' => 'Was b']]);
});

it('serializes the cell from the record after the hook ran, so a hook that touched the record shows', function (): void {
    $table = reviewEditableTable(function (mixed $state, ReviewEditedTask $record): void {
        $record->title = strtoupper((string) $state);
    });

    $record = new ReviewEditedTask(['title' => 'b']);

    expect($table->completeEdit('title', 'b', $record)['cell'])->toBe(['value' => 'B', 'tooltip' => 'Was B'])
        ->and($record->title)->toBe('B');
});

it('still refuses a column the table never made editable, naming it', function (): void {
    expect(fn () => reviewEditableTable()->completeEdit('missing', 'x', ['_key' => '1']))
        ->toThrow(InvalidArgumentException::class, 'The table declares no editable column named "missing"');
});

// ---------------------------------------------------------------------------
// searchDebounce() takes v5's duration string
// ---------------------------------------------------------------------------

it('takes milliseconds or a duration string for the search debounce, a string equal to its number', function (): void {
    $debounce = static fn (int|string|Closure $value): ?int => reviewProps(reviewTable()->searchable()->searchDebounce($value))['search']['debounce'] ?? null;

    expect($debounce('1s'))->toBe(1000)
        ->and($debounce('500ms'))->toBe(500)
        ->and($debounce(750))->toBe(750)
        ->and($debounce('0ms'))->toBe(0)
        ->and($debounce(fn (): string => '2s'))->toBe(2000);

    expect(fn () => reviewTable()->searchDebounce('fast'))
        ->toThrow(InvalidArgumentException::class, 'a duration such as "500ms" or "1s", but "fast" was given')
        ->and(fn () => reviewTable()->searchDebounce('1m'))
        ->toThrow(InvalidArgumentException::class, 'but "1m" was given')
        ->and(fn () => reviewProps(reviewTable()->searchable()->searchDebounce(fn (): string => 'soon')))
        ->toThrow(InvalidArgumentException::class, 'but "soon" was given');

    // The positive control: no debounce declared leaves the key off the wire.
    expect(reviewProps(reviewTable()->searchable())['search'])->not->toHaveKey('debounce');
});

// ---------------------------------------------------------------------------
// money() and numeric()
// ---------------------------------------------------------------------------

it('asks a money() currency Closure per row, and never for a row with no amount', function (): void {
    $asked = 0;
    $column = TextColumn::make('amount')->money(function (array $record) use (&$asked): string {
        $asked++;

        return $record['currency'];
    });

    expect($column->serializeCell(1250, ['currency' => 'EUR']))->toBe('€1,250.00')
        ->and($column->serializeCell(1250, ['currency' => 'USD']))->toBe('$1,250.00')
        ->and($asked)->toBe(2);

    expect($column->serializeCell(null, ['currency' => 'EUR']))->toBeNull()
        ->and($column->serializeCell('n/a', ['currency' => 'EUR']))->toBe('n/a')
        ->and($asked)->toBe(2);
});

it('resolves the other money() and numeric() arguments per row as well', function (): void {
    $money = TextColumn::make('amount')->money('USD', fn (array $record): int => $record['divide'], decimalPlaces: fn (): int => 0);
    $numeric = TextColumn::make('n')->numeric(fn (array $record): int => $record['places'], fn (): string => 'en');

    expect($money->serializeCell(1260, ['divide' => 100]))->toBe('$13')
        ->and($money->serializeCell(1250, ['divide' => 0]))->toBe('$1,250')
        ->and($numeric->serializeCell(1234.5678, ['places' => 1]))->toBe('1,234.6')
        ->and($numeric->serializeCell(1234.5678, ['places' => 3]))->toBe('1,234.568');
});

it('names numeric()\'s first parameter decimalPlaces, as v5 does', function (): void {
    expect(TextColumn::make('n')->numeric(decimalPlaces: 2)->serializeCell(3))->toBe('3.00')
        ->and(fn () => TextColumn::make('n')->numeric(decimals: 2))->toThrow(Error::class, 'Unknown named parameter $decimals');
});

// ---------------------------------------------------------------------------
// recordActionsColumnLabel()
// ---------------------------------------------------------------------------

it('lets recordActionsColumnLabel() name the actions column, over the translation', function (): void {
    $table = fn (): Table => reviewTable()->recordActions([Action::make('View')->url('/members/{key}')]);

    expect(reviewProps($table())['translations']['actions'])->toBe('Actions')
        ->and(reviewProps($table()->recordActionsColumnLabel('Operations'))['translations']['actions'])->toBe('Operations')
        ->and(reviewProps($table()->recordActionsColumnLabel(fn (): string => 'Tools'))['translations']['actions'])->toBe('Tools')
        ->and(reviewProps($table()->recordActionsColumnLabel(null))['translations']['actions'])->toBe('Actions')
        ->and(reviewProps($table()->recordActionsColumnLabel(fn (): string => ''))['translations']['actions'])->toBe('Actions');
});

// ---------------------------------------------------------------------------
// filtersApplyAction() and siblings take a string
// ---------------------------------------------------------------------------

it('takes the replacement text itself for the three label-only filter buttons', function (): void {
    $filtered = fn (): Table => reviewFilteredTable();

    $labels = reviewProps(
        $filtered()
            ->filtersApplyAction('Save filters')
            ->filtersResetAction('Start fresh')
            ->filtersRemoveAllAction(fn (string $default): string => $default.'!'),
    )['translations'];

    expect($labels['filtersApply'])->toBe('Save filters')
        ->and($labels['filtersReset'])->toBe('Start fresh')
        ->and($labels['clearFilters'])->toBe('Clear filters!');

    // The positive control: left alone, the defaults stay.
    $defaults = reviewProps($filtered()->filtersResetAction(null))['translations'];

    expect($defaults['filtersReset'])->toBe('Reset filters')
        ->and($defaults['filtersApply'])->toBe('Apply');

    expect(fn () => reviewTable()->filtersApplyAction(''))
        ->toThrow(InvalidArgumentException::class, 'filtersApplyAction() takes the replacement text')
        ->and(fn () => reviewTable()->filtersResetAction(''))
        ->toThrow(InvalidArgumentException::class, 'filtersResetAction() takes the replacement text')
        ->and(fn () => reviewTable()->filtersRemoveAllAction(''))
        ->toThrow(InvalidArgumentException::class, 'filtersRemoveAllAction() takes the replacement text');
});

// ---------------------------------------------------------------------------
// The filter layout setters
// ---------------------------------------------------------------------------

function reviewFilteredTable(): Table
{
    return reviewTable()->filters([Filter::make('recent')->query(fn (Builder $query): Builder => $query)]);
}

it('takes the layout as a case, a string or a Closure, and null clears it', function (): void {
    $layout = static fn (mixed $value): mixed => reviewProps(reviewFilteredTable()->filtersLayout($value))['filtersLayout'] ?? null;

    expect($layout(FiltersLayout::AboveContent))->toBe('above-content')
        ->and($layout('below-content'))->toBe('below-content')
        ->and($layout(fn (): FiltersLayout => FiltersLayout::Modal))->toBe('modal')
        ->and($layout(fn (): string => 'after-content'))->toBe('after-content')
        ->and($layout(fn (): ?string => null))->toBeNull()
        ->and(reviewProps(reviewFilteredTable()->filtersLayout(FiltersLayout::Modal)->filtersLayout(null)))->not->toHaveKey('filtersLayout');

    expect(fn () => reviewFilteredTable()->filtersLayout('sideways'))
        ->toThrow(InvalidArgumentException::class, 'The filters layout "sideways" is not one of above-content')
        ->and(fn () => reviewProps(reviewFilteredTable()->filtersLayout(fn (): string => 'sideways')))
        ->toThrow(InvalidArgumentException::class, 'The filters layout "sideways" is not one of');
});

it('takes the form columns as a number, a map, a Closure or null', function (): void {
    $columns = static fn (mixed $value): mixed => reviewProps(reviewFilteredTable()->filtersFormColumns($value))['filtersFormColumns'] ?? null;

    expect($columns(3))->toBe(3)
        ->and($columns(['sm' => 2]))->toBe(['sm' => 2])
        ->and($columns(fn (): int => 4))->toBe(4)
        ->and($columns(fn (): array => ['default' => 1, 'sm' => 2]))->toBe(['sm' => 2])
        ->and($columns(null))->toBeNull()
        ->and(reviewProps(reviewFilteredTable()->filtersFormColumns(3)->filtersFormColumns(null)))->not->toHaveKey('filtersFormColumns')
        ->and(fn () => reviewFilteredTable()->filtersFormColumns(13))->toThrow(InvalidArgumentException::class);
});

it('takes the form width as a case, a string, a Closure or null, and a configureUsing() width clears on an inline layout', function (): void {
    $width = static fn (mixed $value, FiltersLayout $layout = FiltersLayout::Modal): mixed => reviewProps(reviewFilteredTable()->filtersLayout($layout)->filtersFormWidth($value))['filtersFormWidth'] ?? null;

    expect($width(Width::ThreeExtraLarge))->toBe('3xl')
        ->and($width('2xl'))->toBe('2xl')
        ->and($width(fn (): Width => Width::Large))->toBe('lg')
        ->and($width(fn (): string => 'xl'))->toBe('xl')
        ->and($width(null))->toBeNull();

    // The inline layouts refuse a width, and null is what clears one a default set.
    $inline = fn (mixed $value): Table => reviewFilteredTable()->filtersLayout(FiltersLayout::AboveContent)->filtersFormWidth(Width::Large)->filtersFormWidth($value);

    expect(fn () => reviewProps($inline(Width::Large)))->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::AboveContent')
        ->and(fn () => reviewProps($inline(fn (): string => 'md')))->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::AboveContent')
        ->and(reviewProps($inline(null)))->not->toHaveKey('filtersFormWidth');

    expect(fn () => reviewFilteredTable()->filtersFormWidth(Width::Screen))->toThrow(InvalidArgumentException::class, 'Width::Screen is not a usable filters form width')
        ->and(fn () => reviewFilteredTable()->filtersFormWidth('7xl'))->toThrow(InvalidArgumentException::class, 'Width::SevenExtraLarge is not a usable')
        ->and(fn () => reviewFilteredTable()->filtersFormWidth('wide'))->toThrow(InvalidArgumentException::class, 'The filters form width "wide" is not one of')
        ->and(fn () => reviewProps(reviewFilteredTable()->filtersFormWidth(fn (): string => 'screen')))->toThrow(InvalidArgumentException::class, 'Width::Screen is not a usable');
});

it('reads the resolved layout when it decides whether the reset position applies', function (): void {
    expect(fn () => reviewProps(reviewFilteredTable()->filtersLayout(fn (): string => 'modal')->filtersResetActionPosition(FiltersResetPosition::Footer)))
        ->toThrow(InvalidArgumentException::class, 'filtersResetActionPosition() has no effect on FiltersLayout::Modal');
});

// ---------------------------------------------------------------------------
// The closure sweep over table booleans
// ---------------------------------------------------------------------------

it('resolves deferFilters() and splitSearchTerms() when they are Closures', function (): void {
    expect(reviewProps(reviewFilteredTable()->deferFilters(fn (): bool => false)))->toHaveKey('liveFilters')
        ->and(reviewProps(reviewFilteredTable()->deferFilters(fn (): bool => true)))->not->toHaveKey('liveFilters')
        ->and(reviewProps(reviewFilteredTable()->deferFilters(false)))->toHaveKey('liveFilters');
});

class ReviewSearchedPerson extends Model
{
    protected $table = 'review_searched_people';

    protected $guarded = [];

    public $timestamps = false;
}

it('splits the search term only while the splitSearchTerms() condition holds, true or a Closure', function (): void {
    Schema::create('review_searched_people', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('team');
    });

    ReviewSearchedPerson::insert([
        ['name' => 'Ada', 'team' => 'platform'],
        ['name' => 'Grace', 'team' => 'ops'],
    ]);

    $matching = fn (bool|Closure $split): array => (function () use ($split): array {
        $table = Table::make('people')
            ->query(ReviewSearchedPerson::query())
            ->columns([TextColumn::make('name')->searchable(), TextColumn::make('team')->searchable()])
            ->splitSearchTerms($split);

        return $table->matchingKeys(Request::create('/people', 'GET', ['search' => 'ada platform']));
    })();

    // Split, each word is its own group and each may land on a different column.
    expect($matching(true))->toBe(['1'])
        ->and($matching(fn (): bool => true))->toBe(['1'])
        // Whole, the phrase must sit inside one column's value, which none does.
        ->and($matching(false))->toBe([])
        ->and($matching(fn (): bool => false))->toBe([]);

    Schema::dropIfExists('review_searched_people');
});

// ---------------------------------------------------------------------------
// reorderable() in v5's positions
// ---------------------------------------------------------------------------

function reviewReorderable(string $column = 'position'): Table
{
    return reviewTable()->reorderUsing('/members/reorder');
}

it('takes the column, then the condition, then the direction, as v5 does', function (): void {
    expect(reviewProps(reviewReorderable()->reorderable('position'))['reorder']['url'])->toBe('/members/reorder')
        ->and(reviewProps(reviewReorderable()->reorderable('position', true, 'desc')))->toHaveKey('reorder')
        ->and(reviewProps(reviewReorderable()->reorderable('position', direction: 'desc')))->toHaveKey('reorder');
});

it('turns the reorder off when the condition is false or a Closure that says so', function (): void {
    expect(reviewProps(reviewReorderable()->reorderable('position', false)))->not->toHaveKey('reorder')
        ->and(reviewProps(reviewReorderable()->reorderable('position', fn (): bool => false)))->not->toHaveKey('reorder')
        ->and(reviewProps(reviewReorderable()->reorderable('position', fn (): bool => true)))->toHaveKey('reorder')
        ->and(reviewReorderable()->reorderable('position', false)->isReorderable())->toBeFalse()
        ->and(reviewReorderable()->reorderable('position', fn (): bool => true)->isReorderable())->toBeTrue();

    // A switched-off reorder with half a declaration is the author's own state, not an error.
    expect(fn () => reviewProps(reviewTable()->reorderable('position', false)))->not->toThrow(InvalidArgumentException::class);

    // The positive control: the same half declaration while it is on is refused.
    expect(fn () => reviewProps(reviewTable()->reorderable('position')))
        ->toThrow(InvalidArgumentException::class, 'calls reorderable() but no reorderUsing()');
});

it('refuses the old positional direction with the migration written out, rather than coercing it to true', function (): void {
    expect(fn () => reviewTable()->reorderable('position', 'desc'))
        ->toThrow(InvalidArgumentException::class, 'The second argument of reorderable() is the condition, as in v5, and "desc" is not one. The direction is the third: reorderable(\'position\', direction: \'desc\').');
});

it('resolves a Closure direction and refuses what it returns when it is not a direction', function (): void {
    expect(fn () => reviewTable()->reorderable('position', direction: 'up'))->toThrow(InvalidArgumentException::class, 'The reorder direction "up" is not one of asc, desc')
        ->and(fn () => reviewTable()->reorderable('position; drop', true))->toThrow(InvalidArgumentException::class, 'not a plain identifier');
});

// ---------------------------------------------------------------------------
// Saved views omit the delete control the closure refuses
// ---------------------------------------------------------------------------

function reviewViewsTable(?Closure $authorize): Table
{
    $table = reviewTable()
        ->savedViews([
            SavedView::make('mine', 'Mine')->parameters(['sort' => 'name']),
            SavedView::make('theirs', 'Theirs')->shared()->parameters(['sort' => '-name']),
        ])
        ->deleteViewUsing('/views/{key}');

    return $authorize === null
        ? $table->savedViewsWithoutAuthorization()
        : $table->authorizeSavedViewsUsing($authorize);
}

it('marks a view undeletable where the authorization closure refuses this reader, and only there', function (): void {
    $table = reviewViewsTable(fn (?SavedView $configuration): bool => $configuration?->key() === 'mine');

    expect(reviewProps($table)['savedViews']['items'])->toBe([
        ['key' => 'mine', 'label' => 'Mine'],
        ['key' => 'theirs', 'label' => 'Theirs', 'shared' => true, 'undeletable' => true],
    ]);
});

it('treats anything but a literal true as a refusal, the boundary\'s own rule', function (): void {
    $items = reviewProps(reviewViewsTable(fn (): ?bool => null))['savedViews']['items'];

    expect($items[0])->toHaveKey('undeletable')
        ->and($items[1])->toHaveKey('undeletable');
});

it('hands the closure the viewer, the view and the request, as the boundary does', function (): void {
    $seen = [];
    $request = Request::create('/members');

    reviewProps(reviewViewsTable(function (mixed $viewer, ?SavedView $configuration, Request $request) use (&$seen): bool {
        $seen[] = [$viewer, $configuration?->key(), $request->path()];

        return true;
    }), $request);

    expect($seen)->toBe([[null, 'mine', 'members'], [null, 'theirs', 'members']]);
});

it('marks nothing when the closure allows every delete, when authorization is waived, or when no delete endpoint exists', function (): void {
    foreach ([fn (): bool => true, null] as $authorize) {
        $items = reviewProps(reviewViewsTable($authorize))['savedViews']['items'];

        expect($items)->toBe([
            ['key' => 'mine', 'label' => 'Mine'],
            ['key' => 'theirs', 'label' => 'Theirs', 'shared' => true],
        ]);
    }

    $noEndpoint = reviewTable()
        ->savedViews([SavedView::make('mine', 'Mine')->parameters(['sort' => 'name'])])
        ->saveViewUsing('/views')
        ->authorizeSavedViewsUsing(fn (): bool => false);

    expect(reviewProps($noEndpoint)['savedViews']['items'])->toBe([['key' => 'mine', 'label' => 'Mine']]);
});

it('still refuses the delete request itself, which the omitted control never replaced', function (): void {
    $table = reviewViewsTable(fn (?SavedView $configuration): bool => $configuration?->key() === 'mine');

    expect($table->validateSavedViewDeletion(Request::create('/views/mine', 'DELETE'), 'mine')->key())->toBe('mine')
        ->and(fn () => $table->validateSavedViewDeletion(Request::create('/views/theirs', 'DELETE'), 'theirs'))
        ->toThrow(AuthorizationException::class);
});
