<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A row action's url() closure reading the row's record, as v5's url(Closure) does: resolved per
 * row onto the row's `_actionUrls`, while a `{key}` template stays one string the renderer fills.
 */
class RecordUrlMethod extends Model
{
    protected $table = 'record_url_methods';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('record_url_methods', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('slug');
    });

    RecordUrlMethod::insert([
        ['name' => 'Card', 'slug' => 'card-x1'],
        ['name' => 'Invoice', 'slug' => 'invoice-y2'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('record_url_methods');
});

/** @param  list<Action|ActionGroup>  $actions */
function recordUrlTable(array $actions): Table
{
    return Table::make('methods')
        ->query(RecordUrlMethod::query()->orderBy('id'))
        ->columns([TextColumn::make('name')])
        ->recordActions($actions);
}

it('resolves a row action url closure over the record per row, by the action key', function () {
    $node = recordUrlTable([
        Action::make('Edit')->url(fn (RecordUrlMethod $record): string => "/methods/{$record->slug}/edit"),
    ])->toNode();

    $rows = $node['props']['rows'];

    expect($node['props']['recordActions'][0]['props'])->not->toHaveKey('url')
        ->and($node['props']['recordActions'][0]['key'])->toBe('edit')
        ->and($rows[0]['_actionUrls'])->toBe(['edit' => '/methods/card-x1/edit'])
        ->and($rows[1]['_actionUrls'])->toBe(['edit' => '/methods/invoice-y2/edit']);
});

it('keeps the {key} template one string with no per-row urls', function () {
    $node = recordUrlTable([Action::make('View')->url('/methods/{key}')])->toNode();

    expect($node['props']['recordActions'][0]['props']['url'])->toBe('/methods/{key}')
        ->and($node['props']['rows'][0])->not->toHaveKey('_actionUrls');
});

it('resolves a closure that does not read the record once for the table', function () {
    $node = recordUrlTable([Action::make('View')->url(fn (): string => '/methods/{key}')])->toNode();

    expect($node['props']['recordActions'][0]['props']['url'])->toBe('/methods/{key}')
        ->and($node['props']['rows'][0])->not->toHaveKey('_actionUrls');
});

it('reads the record by name as well as by type', function () {
    $node = recordUrlTable([Action::make('Edit')->url(fn ($record): string => '/m/'.$record->slug)])->toNode();

    expect($node['props']['rows'][1]['_actionUrls'])->toBe(['edit' => '/m/invoice-y2']);
});

it('resolves a grouped action per row', function () {
    $node = recordUrlTable([
        ActionGroup::make([
            Action::make('Edit')->url(fn (RecordUrlMethod $record): string => "/methods/{$record->slug}/edit"),
            Action::make('View')->url('/methods/{key}'),
        ]),
    ])->toNode();

    expect($node['props']['rows'][0]['_actionUrls'])->toBe(['edit' => '/methods/card-x1/edit']);
});

it('substitutes a {key} the per-row url carries, encoded as the renderer would', function () {
    $node = recordUrlTable([
        Action::make('Edit')->url(fn (RecordUrlMethod $record): string => "/methods/{key}/{$record->slug}"),
    ])->toNode();

    expect($node['props']['rows'][0]['_actionUrls'])->toBe(['edit' => '/methods/1/card-x1']);
});

it('leaves out the url of an action the row hides', function () {
    $node = recordUrlTable([
        Action::make('Edit')
            ->url(fn (RecordUrlMethod $record): string => "/methods/{$record->slug}/edit")
            ->hidden(fn (RecordUrlMethod $record): bool => $record->slug === 'card-x1'),
    ])->toNode();

    expect($node['props']['rows'][0])->not->toHaveKey('_actionUrls')
        ->and($node['props']['rows'][0]['_hiddenActions'])->toBe(['edit'])
        ->and($node['props']['rows'][1]['_actionUrls'])->toBe(['edit' => '/methods/invoice-y2/edit']);
});

it('refuses a per-row url carrying a placeholder other than key', function () {
    recordUrlTable([
        Action::make('Edit')->url(fn (RecordUrlMethod $record): string => '/methods/{id}'),
    ])->toNode();
})->throws(InvalidArgumentException::class, 'may only use the {key} placeholder');

it('refuses a per-row url closure that resolves to something other than a string', function () {
    recordUrlTable([
        Action::make('Edit')->url(fn (RecordUrlMethod $record): ?string => null),
    ])->toNode();
})->throws(InvalidArgumentException::class, 'resolved to null');

it('refuses a per-row url on an action with no key to name it by', function () {
    recordUrlTable([
        Action::make()->icon('heroicon-o-pencil')->url(fn (RecordUrlMethod $record): string => '/m/'.$record->slug),
    ]);
})->throws(InvalidArgumentException::class, 'must carry key()');

it('hands a record page header action its record as before', function () {
    $record = RecordUrlMethod::query()->firstOrFail();

    $node = Action::make('Edit')
        ->url(fn (RecordUrlMethod $record): string => "/methods/{$record->slug}/edit")
        ->record($record)
        ->toNode();

    expect($node['props']['url'])->toBe('/methods/card-x1/edit');
});
