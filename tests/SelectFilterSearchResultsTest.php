<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * v5's SelectFilter::getSearchResultsUsing() and getOptionLabelUsing() over a source that is not a
 * relationship: the typed term answered by the author's closure through the page's options route,
 * no list riding the node, and the applied value named by the label closure.
 */

class SfsEntry extends Model
{
    protected $table = 'sfs_entries';

    protected $guarded = [];

    public $timestamps = false;
}

final class SfsSource
{
    /** @var array<string, string> */
    public const array PEOPLE = ['ada' => 'Ada Lovelace', 'alan' => 'Alan Turing', 'alonzo' => 'Alonzo Church', 'grace' => 'Grace Hopper'];

    /** @var list<string> */
    public static array $searched = [];
}

function sfsFilter(): SelectFilter
{
    return SelectFilter::make('owner')
        ->searchable()
        ->optionsLimit(2)
        ->getSearchResultsUsing(function (string $search): array {
            SfsSource::$searched[] = $search;

            return array_filter(SfsSource::PEOPLE, fn (string $name): bool => str_contains(strtolower($name), strtolower($search)));
        })
        ->getOptionLabelUsing(fn (string $value): ?string => SfsSource::PEOPLE[$value] ?? null);
}

class SfsPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('entries')
                ->query(SfsEntry::query())
                ->columns([TextColumn::make('title'), TextColumn::make('owner')])
                ->filters([sfsFilter()]),
        ];
    }
}

beforeEach(function (): void {
    SfsSource::$searched = [];

    Schema::create('sfs_entries', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('owner');
    });

    SfsEntry::query()->insert([
        ['title' => 'Engine notes', 'owner' => 'ada'],
        ['title' => 'Machine paper', 'owner' => 'alan'],
        ['title' => 'Compiler', 'owner' => 'grace'],
    ]);

    Page::route('sfs', SfsPage::class);
});

/** @return array<string, mixed> */
function sfsTable(mixed $test, string $query = ''): array
{
    return $test->get('/sfs'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0');
}

it('sends no option list and names the page\'s options route, so the term is answered on the server', function (): void {
    $wire = sfsTable($this)['props']['filters'][0];

    expect($wire['options'])->toBe([])
        ->and($wire['lazyOptions'])->toBeTrue()
        ->and($wire['searchable'])->toBeTrue()
        ->and($wire['optionsUrl'])->toBe('/sfs/'.Page::OPTIONS_SEGMENT.'/owner')
        ->and(SfsSource::$searched)->toBe([]);
});

it('answers a typed term through the closure on the options route, bounded by optionsLimit()', function (): void {
    // Every one of the four names holds an "a", so only the cap keeps the answer at two.
    $this->getJson('/sfs/'.Page::OPTIONS_SEGMENT.'/owner?search=a')
        ->assertOk()
        ->assertExactJson([['value' => 'ada', 'label' => 'Ada Lovelace'], ['value' => 'alan', 'label' => 'Alan Turing']]);

    $this->getJson('/sfs/'.Page::OPTIONS_SEGMENT.'/owner?search=gra')
        ->assertOk()
        ->assertExactJson([['value' => 'grace', 'label' => 'Grace Hopper']]);

    expect(SfsSource::$searched)->toBe(['a', 'gra']);
});

it('applies a value no list declared, and names it through getOptionLabelUsing() on the field and the chip', function (): void {
    $table = sfsTable($this, '?filter[owner][value]=grace');

    expect(array_column($table['props']['rows'], 'title'))->toBe(['Compiler'])
        ->and($table['props']['filters'][0]['selectedOptions'])->toBe([['value' => 'grace', 'label' => 'Grace Hopper']])
        ->and($table['props']['filters'][0]['indicators'][0]['label'])->toBe('Owner: Grace Hopper');
});

it('draws no chip for a value the label closure cannot name, and still applies it', function (): void {
    $table = sfsTable($this, '?filter[owner][value]=nobody');

    expect($table['props']['rows'] ?? [])->toBe([])
        ->and($table['props']['filters'][0])->not->toHaveKey('selectedOptions');
});

it('refuses getSearchResultsUsing() on a filter that is not searchable(), which has no term to answer', function (): void {
    Table::make('t')
        ->records(fn (): array => [])
        ->columns([TextColumn::make('owner')])
        ->filters([SelectFilter::make('owner')->getSearchResultsUsing(fn (): array => [])->optionsUrl('/owners')])
        ->toNode();
})->throws(InvalidArgumentException::class, 'not searchable()');

it('keeps a declared-options filter eager and whitelisted, the positive control', function (): void {
    $wire = Table::make('t')
        ->records(fn (): array => [])
        ->columns([TextColumn::make('owner')])
        ->filters([SelectFilter::make('owner')->options(SfsSource::PEOPLE)->searchable()])
        ->toNode()['props']['filters'][0];

    expect($wire['options'])->toHaveCount(4)
        ->and($wire)->not->toHaveKey('lazyOptions');
});

it('runs a query() closure over the applied value, as a host\'s filter tray does', function (): void {
    $applied = [];

    $table = Table::make('t')
        ->query(SfsEntry::query())
        ->columns([TextColumn::make('title')])
        ->filters([sfsFilter()->optionsUrl('/owners')->query(function (Builder $query, array $data) use (&$applied): Builder {
            $applied[] = $data['value'];

            return $query->where('owner', $data['value']);
        })]);

    request()->query->set('filter', ['owner' => ['value' => 'alan']]);

    expect(array_column($table->toNode()['props']['rows'], 'title'))->toBe(['Machine paper'])
        ->and($applied)->toContain('alan');
});
