<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Envelope;

class PollableRow extends Model
{
    protected $table = 'pollable_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('pollable_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->integer('position')->nullable();
    });

    PollableRow::insert([['id' => 1, 'name' => 'alpha', 'position' => 1]]);
});

afterEach(function (): void {
    Schema::dropIfExists('pollable_rows');
});

function pollableTable(): Table
{
    return Table::make('rows')
        ->query(PollableRow::query())
        ->columns([TextColumn::make('name')]);
}

/**
 * ADR-0094, the live half of the table's async-and-live row. The capability is
 * a mount of the SAME shared concern rather than a table-shaped poll, which is
 * what the gap read's "node-agnostic" finding actually buys: no new prop key,
 * no new guard, no new renderer mechanism.
 *
 * v5's is `Table::poll('10s')` (`tables/src/Table/Concerns/CanPollRecords.php:11`
 * at v5.8.4) and Oriel's is `pollingInterval()`, which is the spelling this
 * project already shipped on two other nodes; rule 1 puts the author-facing
 * name with Filament, and here Filament has two of its own (`poll()` on a Table,
 * `pollingInterval()` nowhere), so the shipped name wins over a second one.
 */
it('polls a table through the same concern the widgets carry', function () {
    app()->instance('request', Request::create('/rows'));

    $props = pollableTable()->pollingInterval('15s')->toNode()['props'];

    expect($props['pollingInterval'])->toBe(15000)
        ->and(pollableTable()->toNode()['props'])->not->toHaveKey('pollingInterval');
});

it('suppresses a table poll while the reader is reordering, as v5 does', function () {
    // v5 gates the same way at index.blade.php:899. A poll landing mid-drag
    // would replace the rows under the reader's hand.
    app()->instance('request', Request::create('/rows', 'GET', ['reordering' => '1']));

    $table = pollableTable()
        ->reorderable('position')
        ->reorderUsing('/rows/reorder')
        ->pollingInterval('15s');

    expect($table->toNode()['props'])->not->toHaveKey('pollingInterval');

    // The positive control: the same table with the mode off keeps its poll, so
    // the suppression is the mode's doing and not the reorder declaration's.
    app()->instance('request', Request::create('/rows'));

    expect($table->toNode()['props']['pollingInterval'])->toBe(15000);
});

it('refuses a polling table outside every region, with no guard written for it', function () {
    app()->instance('request', Request::create('/rows'));

    $envelope = Envelope::make(
        Stack::make()->schema([pollableTable()->pollingInterval('10s')]),
    );

    expect(fn () => $envelope->toArray())
        ->toThrow(LogicException::class, 'declares pollingInterval() outside any region');
});

it('refuses a below-floor interval on a table exactly as on a widget', function () {
    expect(fn () => pollableTable()->pollingInterval('200ms'))
        ->toThrow(InvalidArgumentException::class, 'below the 1000ms floor');
});
