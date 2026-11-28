<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Support\Contracts\HasLabel;

/**
 * v5's recordTitle() and recordTitleAttribute() on a table: the name of a row link drawn over a
 * blank cell (`_label`), the title closure first, then the attribute, then the model label.
 */
enum RttStage: string implements HasLabel
{
    case Draft = 'draft';

    public function getLabel(): string
    {
        return 'In draft';
    }
}

enum RttCode: string
{
    case Alpha = 'alpha';
}

class RttDocument extends Model
{
    protected $table = 'rtt_documents';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['stage' => RttStage::class, 'code' => RttCode::class];
}

beforeEach(function (): void {
    Schema::create('rtt_documents', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->string('stage')->nullable();
        $table->string('code')->nullable();
    });

    RttDocument::query()->create(['name' => 'Charter', 'stage' => 'draft', 'code' => 'alpha']);
    RttDocument::query()->create(['name' => null, 'stage' => 'draft', 'code' => 'alpha']);
});

/** @return list<mixed> */
function rttLabels(Table $table): array
{
    $rows = $table->query(RttDocument::query()->orderBy('id'))->columns([TextColumn::make('name')])->recordUrl('/documents/{key}')->toNode()['props']['rows'];

    return array_column($rows, '_label');
}

it('names a linked row by the model label when the table names no title, the same on every row', function (): void {
    expect(rttLabels(Table::make('documents')))->toBe(['rtt document', 'rtt document'])
        ->and(rttLabels(Table::make('documents')->modelLabel('paper')))->toBe(['paper', 'paper']);
});

it('names a linked row by its title attribute, falling back to the model label where it is empty', function (): void {
    expect(rttLabels(Table::make('documents')->recordTitleAttribute('name')))->toBe(['Charter', 'rtt document'])
        ->and(rttLabels(Table::make('documents')->recordTitleAttribute(fn (): string => 'name')))->toBe(['Charter', 'rtt document']);
});

it('names a linked row by its title closure first, its attribute answering where the closure gives null', function (): void {
    $table = Table::make('documents')
        ->recordTitle(fn (RttDocument $record): ?string => $record->name === null ? null : "Doc {$record->name}")
        ->recordTitleAttribute('stage');

    expect(rttLabels($table))->toBe(['Doc Charter', 'In draft'])
        ->and(rttLabels(Table::make('documents')->recordTitle('Fixed')))->toBe(['Fixed', 'Fixed']);
});

it('reads an enum title through its label, else its value, as v5 does', function (): void {
    expect(rttLabels(Table::make('documents')->recordTitleAttribute('stage')))->toBe(['In draft', 'In draft'])
        ->and(rttLabels(Table::make('documents')->recordTitleAttribute('code')))->toBe(['alpha', 'alpha']);
});

it('sends no name for a row without a link', function (): void {
    $rows = Table::make('documents')->query(RttDocument::query())->columns([TextColumn::make('name')])->toNode()['props']['rows'];

    expect(array_column($rows, '_label'))->toBe([]);
});

it('answers v5\'s readers', function (): void {
    $table = Table::make('documents')->recordTitleAttribute('name');
    $record = RttDocument::query()->first();

    expect($table->getRecordTitle($record))->toBe('Charter')
        ->and($table->getRecordTitleAttribute())->toBe('name')
        ->and($table->hasCustomRecordTitle())->toBeFalse()
        ->and(Table::make('t')->recordTitle('X')->hasCustomRecordTitle())->toBeTrue();
});
