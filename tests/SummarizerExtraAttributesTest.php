<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// v5 binds a summarizer's base bag on its own element, the div holding its label and value. Oriel
// draws one such div per summarizer in the column's summary cell, so the bag rides that summarizer's
// entry. A bare, unlabelled entry stays a bare string, so a table that sets none sends nothing new.

function summarizerMakers(): array
{
    return [
        'sum' => fn () => Sum::make(),
        'average' => fn () => Average::make(),
        'count' => fn () => Count::make(),
        'range' => fn () => Range::make(),
        'custom' => fn () => Summarizer::make()->using(fn (): int => 3),
    ];
}

function summaryOf(Summarizer ...$summarizers): array|string
{
    $table = Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(array_values($summarizers))])
        ->records([['_key' => '1', 'name' => 'A', 'budget' => 5], ['_key' => '2', 'name' => 'B', 'budget' => 7]]);

    return json_decode((string) json_encode($table->toNode()['props']['summaries'][0]['values']['budget']), true);
}

dataset('summarizers', array_map(static fn (Closure $make): array => [$make], summarizerMakers()));

it('covers every summarizer builder', function (): void {
    $builders = [];

    foreach (glob(__DIR__.'/../src/Schema/Columns/Summarizers/*.php') as $file) {
        $builders[] = 'Oriel\\Oriel\\Schema\\Columns\\Summarizers\\'.basename($file, '.php');
    }

    expect(array_values(array_unique(array_map(static fn (Closure $make): string => $make()::class, array_values(summarizerMakers())))))->toEqualCanonicalizing($builders)
        ->and($builders)->toHaveCount(5);
});

it('sends nothing new when no bag is set', function (Closure $make): void {
    expect(summaryOf($make()))->toBeString();
})->with('summarizers');

it('rides the entry, which then stops being a bare string', function (Closure $make): void {
    $cell = summaryOf($make()->extraAttributes(['data-testid' => 'sum']));

    expect($cell)->toBeArray()
        ->and($cell[0]['extraAttributes'])->toBe(['data-testid' => 'sum'])
        ->and($cell[0])->toHaveKey('value');
})->with('summarizers');

it('keeps one summarizer apart from its sibling', function (): void {
    $cell = summaryOf(Sum::make()->extraAttributes(['data-a' => '1']), Count::make()->label('Rows'));

    expect($cell[0]['extraAttributes'])->toBe(['data-a' => '1'])
        ->and($cell[1])->not->toHaveKey('extraAttributes');
});

it('runs the belt and passes hostile values raw', function (Closure $make): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed'];

    expect(summaryOf($make()->extraAttributes($hostile))[0]['extraAttributes'])->toBe($hostile);

    foreach (['a b', 'innerHTML', 'onVnodeMounted', '__proto__'] as $name) {
        expect(fn () => $make()->extraAttributes([$name => 'x']), $name)->toThrow(InvalidArgumentException::class);
    }
})->with('summarizers');
