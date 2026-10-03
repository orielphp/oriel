<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\ImageEntry;

// `extraImgAttributes()`, v5's bag for the <img> itself, one setter on the shared image trait so a
// column and an entry cannot drift. It is a bag of its own: the image is not the cell or the
// entry's wrapper, and a key set here must reach neither.

function imageColumnProps(ImageColumn $column): array
{
    $table = Table::make('people')->columns([$column, TextColumn::make('name')])->records([['_key' => '1', 'avatar' => '/a.png', 'name' => 'Ada']]);

    return json_decode((string) json_encode($table->toNode()['props']), true)['columns'][0];
}

function imageEntryProps(ImageEntry $entry): array
{
    $node = Infolist::make()->schema([$entry])->record(['avatar' => '/a.png'])->toNode()['children'][0];

    return json_decode((string) json_encode($node['props']), true);
}

it('carries an image bag on a column and on an entry, and omits it when the author set none', function (): void {
    expect(imageColumnProps(ImageColumn::make('avatar')))->not->toHaveKey('extraImgAttributes')
        ->and(imageEntryProps(ImageEntry::make('avatar')))->not->toHaveKey('extraImgAttributes')
        ->and(imageColumnProps(ImageColumn::make('avatar')->extraImgAttributes(['data-testid' => 'avatar']))['extraImgAttributes'])->toBe(['data-testid' => 'avatar'])
        ->and(imageEntryProps(ImageEntry::make('avatar')->extraImgAttributes(['data-testid' => 'avatar']))['extraImgAttributes'])->toBe(['data-testid' => 'avatar']);
});

it('keeps the image bag apart from the cell bag and the entry wrapper bag', function (): void {
    $column = imageColumnProps(ImageColumn::make('avatar')->extraImgAttributes(['data-a' => 'img'])->extraCellAttributes(['data-b' => 'cell']));
    $entry = imageEntryProps(ImageEntry::make('avatar')->extraImgAttributes(['data-a' => 'img'])->extraEntryWrapperAttributes(['data-b' => 'wrapper']));

    expect($column['extraImgAttributes'])->toBe(['data-a' => 'img'])
        ->and($column['extraCellAttributes'])->toBe(['data-b' => 'cell'])
        ->and($entry['extraImgAttributes'])->toBe(['data-a' => 'img'])
        ->and($entry['extraEntryWrapperAttributes'])->toBe(['data-b' => 'wrapper']);
});

it('replaces by default, merges on request, and resolves a closure once with the component', function (): void {
    $column = imageColumnProps(
        ImageColumn::make('avatar')
            ->extraImgAttributes(['data-a' => '1'])
            ->extraImgAttributes(['data-b' => '2'])
            ->extraImgAttributes(fn (ImageColumn $column): array => ['data-column' => $column->key], merge: true),
    );

    expect($column['extraImgAttributes'])->toBe(['data-b' => '2', 'data-column' => 'avatar']);
});

it('passes hostile image attributes through raw, which is the rule of the channel', function (): void {
    $hostile = [
        'onerror' => 'alert(1)',
        'onload' => 'alert(2)',
        'src' => 'javascript:alert(3)',
        'srcset' => 'https://evil.test/a.png 1x',
        'style' => 'position:fixed;inset:0',
        'alt' => '',
        'referrerpolicy' => 'unsafe-url',
    ];

    expect(imageColumnProps(ImageColumn::make('avatar')->extraImgAttributes($hostile))['extraImgAttributes'])->toBe($hostile)
        ->and(imageEntryProps(ImageEntry::make('avatar')->extraImgAttributes($hostile))['extraImgAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant', function (): void {
    expect(fn () => ImageColumn::make('avatar')->extraImgAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string')
        ->and(fn () => ImageEntry::make('avatar')->extraImgAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses an image bag closure that asks for the record, which an image bag cannot read', function (): void {
    expect(fn () => imageColumnProps(ImageColumn::make('avatar')->extraImgAttributes(fn (array $record): array => ['data-id' => $record['id']])))
        ->toThrow(InvalidArgumentException::class, 'cannot read a record')
        ->and(fn () => imageEntryProps(ImageEntry::make('avatar')->extraImgAttributes(fn (?Model $record = null): array => [])))
        ->toThrow(InvalidArgumentException::class, 'cannot read a record');
});
