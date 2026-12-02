<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * Decision D2, "Hide the controls" (ADR-0011 amendment 2026-12-02): a table fed a records() array
 * is request blind (ADR-0011 D2), so it sends no search, column search or filter control, and a
 * search or filter in the query string changes nothing, the selection included. Before, the
 * controls drew and changed no row, while "Select all" resolved the bulk action against the
 * search or filter the renderer copies from the address onto the bulk request.
 */
final class RaicLog
{
    /** @var list<list<string>> */
    public static array $archived = [];
}

final class RaicPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('crew')
                ->columns([TextColumn::make('name')->searchable(isIndividual: true), TextColumn::make('status')])
                ->filters([SelectFilter::make('status')->options(['active' => 'Active', 'away' => 'Away'])])
                ->records([
                    ['_key' => 'a', 'name' => 'Apollo', 'status' => 'active'],
                    ['_key' => 'b', 'name' => 'Borealis', 'status' => 'away'],
                ])
                ->toolbarActions([
                    BulkAction::make('Archive')->key('archive')->action(static function (Collection $records): void {
                        RaicLog::$archived[] = $records->pluck('_key')->all();
                    }),
                ]),
        ];
    }
}

beforeEach(function (): void {
    RaicLog::$archived = [];
    Page::route('raic', RaicPage::class);
});

/** @return array<string, mixed> */
function raicTable(string $query = ''): array
{
    return test()->get('/raic'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props');
}

it('acts on every row under "Select all", whatever search or filter the bulk request carries', function (string $query): void {
    $this->post('/raic/'.Page::CALL_SEGMENT.'/archive?bulk=1&'.$query, ['mode' => 'all'])->assertRedirect();

    expect(RaicLog::$archived)->toBe([['a', 'b']]);
})->with([
    'a search' => ['search=Apollo'],
    'a column search' => ['column_search[name]=Apollo'],
    'a filter' => ['filter[status][value]=away'],
]);

it('keeps an explicit selection whatever search or filter the bulk request carries', function (): void {
    $this->post('/raic/'.Page::CALL_SEGMENT.'/archive?bulk=1&search=Apollo&filter[status][value]=active', ['records' => ['b']])->assertRedirect();

    expect(RaicLog::$archived)->toBe([['b']]);
});

it('sends no search, column search or filter control on a records() array table, whatever the query string', function (): void {
    $props = raicTable('?search=Apollo&column_search[name]=Apollo&filter[status][value]=away');

    expect($props)->not->toHaveKeys(['search', 'columnSearches', 'filters', 'liveFilters'])
        ->and(array_column($props['columns'], 'individuallySearchable'))->toBe([])
        ->and(array_column($props['columns'], 'searchable'))->toBe([])
        ->and(array_column($props['rows'], '_key'))->toBe(['a', 'b']);
});

it('sends the controls on the same table fed by a records() closure, which reads the request, the positive control', function (): void {
    $props = Table::make('crew')
        ->columns([TextColumn::make('name')->searchable(isIndividual: true)])
        ->filters([SelectFilter::make('status')->options(['active' => 'Active'])])
        ->records(static fn (): array => [['_key' => 'a', 'name' => 'Apollo']])
        ->toNode()['props'];

    expect($props)->toHaveKeys(['search', 'filters'])
        ->and(array_column($props['columns'], 'individuallySearchable'))->toBe([true]);
});

it('sends no strings for the controls a records() array table does not draw', function (): void {
    $translations = raicTable()['translations'];

    expect(array_keys($translations))->not->toContain('search', 'filteredEmptyHeading', 'filteredEmptyDescription', 'filteredEmptyReset', 'filters', 'filterAny', 'filtersApply', 'clearFilters', 'removeFilter');
});

it('sends the strings on the same table fed by a records() closure, the positive control', function (): void {
    $translations = Table::make('crew')
        ->columns([TextColumn::make('name')->searchable()])
        ->filters([SelectFilter::make('status')->options(['active' => 'Active'])])
        ->records(static fn (): array => [['_key' => 'a', 'name' => 'Apollo']])
        ->toNode()['props']['translations'];

    expect($translations)->toHaveKeys(['search', 'filteredEmptyHeading', 'filters']);
});
