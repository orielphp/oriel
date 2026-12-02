<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\ColorEntry;
use Oriel\Oriel\Schema\Entries\Entry;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\KeyValueEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

/** The serialized node of a single-entry infolist, resolved against $record. */
function entryNode(Entry $entry, mixed $record): array
{
    $node = Infolist::make()->schema([$entry])->record($record)->toNode();

    return $node['children'][0];
}

// IconEntry, ImageEntry and ColorEntry mirror the column display types through the shared
// concerns.

it('emits an icon-entry node with the boolean cell and omits size until set', function () {
    $bare = entryNode(IconEntry::make('subscribed'), ['subscribed' => true]);
    $sized = entryNode(IconEntry::make('subscribed')->size('lg'), ['subscribed' => true]);

    expect($bare['type'])->toBe('icon-entry')
        ->and($bare['props'])->not->toHaveKey('size')
        ->and($bare['props']['value'])->toBe(['icon' => 'circle-check', 'color' => 'success', 'label' => 'Yes'])
        ->and($sized['props']['size'])->toBe('lg');
});

it('emits an image-entry node with a structured value and omits circular until set', function () {
    $bare = entryNode(ImageEntry::make('avatar')->label('Avatar'), ['avatar' => '/a.png']);
    $circular = entryNode(ImageEntry::make('avatar')->label('Avatar')->circular(), ['avatar' => '/a.png']);

    expect($bare['type'])->toBe('image-entry')
        ->and($bare['props'])->not->toHaveKey('circular')
        ->and($bare['props']['value'])->toBe(['value' => '/a.png', 'alt' => 'Avatar'])
        ->and($circular['props']['circular'])->toBeTrue();
});

it('defaults the image-entry alt to the derived label when there is no label', function () {
    // The same fallback the column takes: the derived label, never the raw attribute name. Shared
    // through HasImageDisplay.
    $bare = entryNode(ImageEntry::make('avatar_url'), ['avatar_url' => '/a.png']);

    expect($bare['props']['value'])->toBe(['value' => '/a.png', 'alt' => 'Avatar url']);
});

it('emits a color-entry node with a structured swatch value and omits copy flags until set', function () {
    $bare = entryNode(ColorEntry::make('hex'), ['hex' => '#0f172a']);
    $copyable = entryNode(ColorEntry::make('hex')->copyable()->copyMessage('Copied'), ['hex' => '#0f172a']);

    expect($bare['type'])->toBe('color-entry')
        ->and($bare['props'])->not->toHaveKey('copyable')
        ->and($bare['props'])->not->toHaveKey('copyMessage')
        ->and($bare['props']['value'])->toBe(['value' => '#0f172a', 'label' => '#0f172a'])
        ->and($copyable['props'])->toMatchArray(['copyable' => true, 'copyMessage' => 'Copied']);
});

it('emits a key-value-entry node as an ordered pair list and omits the label overrides until set', function () {
    $node = entryNode(KeyValueEntry::make('meta'), ['meta' => ['plan' => 'pro', 'seats' => 5]]);

    expect($node['type'])->toBe('key-value-entry')
        ->and($node['props'])->not->toHaveKey('keyLabel')
        ->and($node['props'])->not->toHaveKey('valueLabel')
        ->and($node['props']['value'])->toBe([
            ['key' => 'plan', 'value' => 'pro'],
            ['key' => 'seats', 'value' => '5'],
        ]);
});

it('emits a repeatable-entry node with expanded children and no raw value prop', function () {
    $record = ['comments' => [['body' => 'Hi'], ['body' => 'Bye']]];

    $node = entryNode(
        RepeatableEntry::make('comments')->schema([TextEntry::make('body')]),
        $record,
    );

    expect($node['type'])->toBe('repeatable-entry')
        ->and($node['props'])->not->toHaveKey('value')
        ->and($node['children'])->toHaveCount(2)
        ->and($node['children'][0]['type'])->toBe('stack')
        ->and($node['children'][0]['children'][0]['props']['value'])->toBe('Hi')
        ->and($node['children'][1]['children'][0]['props']['value'])->toBe('Bye');
});

it('gives a decorated TextEntry a structured value while a plain one stays scalar', function () {
    $plain = entryNode(TextEntry::make('role'), ['role' => 'Member']);

    $decorated = entryNode(
        TextEntry::make('role')->badge()->color(fn (mixed $state): string => $state === 'Owner' ? 'success' : 'gray'),
        ['role' => 'Owner'],
    );

    expect($plain['props']['value'])->toBe('Member')
        ->and($decorated['props']['value'])->toBe(['value' => 'Owner', 'color' => 'success']);
});

it('resolves a dotted attribute path inside an entry', function () {
    $node = entryNode(TextEntry::make('owner.name'), ['owner' => ['name' => 'Ada']]);

    expect($node['props']['value'])->toBe('Ada');
});

it('injects state, record, and the entry itself into formatStateUsing', function () {
    $entry = TextEntry::make('name')->formatStateUsing(
        fn (mixed $state, array $record, TextEntry $entry): string => "{$state}-{$record['id']}-".$entry->getLabel(),
    );

    expect(entryNode($entry, ['id' => 7, 'name' => 'Ada'])['props']['value'])->toBe('Ada-7-Name');
});

// A TextColumn and a TextEntry given the same value and decorations must produce the same cell
// payload, because both delegate to one shared trait rather than to two copies of the rule.

it('produces the identical cell payload from a TextColumn and a TextEntry given the same decorations', function () {
    $decorate = fn (TextColumn|TextEntry $field): TextColumn|TextEntry => $field
        ->badge()
        ->color(fn (mixed $state): string => $state === 'Owner' ? 'success' : 'gray')
        ->tooltip(fn (mixed $state): string => "full: {$state}");

    $column = $decorate(TextColumn::make('role'));
    $entry = $decorate(TextEntry::make('role'));

    expect($column->serializeCell('Owner'))->toBe($entry->serializeCell('Owner'))
        ->and($column->serializeCell('Owner'))->toBe(['value' => 'Owner', 'tooltip' => 'full: Owner', 'color' => 'success']);
});

// The wire carries a list rather than an object so insertion order always survives: the renderer
// never assumes anything about the order object keys arrive in.

it('preserves the pairs in insertion order and serializes a non-array state as an empty list', function () {
    $entry = KeyValueEntry::make('meta')->keyLabel('Field')->valueLabel('Value');

    $ordered = entryNode($entry, ['meta' => ['z' => '1', 'a' => '2', 'm' => '3']])['props'];

    expect($ordered['keyLabel'])->toBe('Field')
        ->and($ordered['valueLabel'])->toBe('Value')
        ->and($ordered['value'])->toBe([
            ['key' => 'z', 'value' => '1'],
            ['key' => 'a', 'value' => '2'],
            ['key' => 'm', 'value' => '3'],
        ]);

    expect(entryNode(KeyValueEntry::make('meta'), ['meta' => null])['props']['value'])->toBe([]);
});

// One Stack per item, and the template schema is cloned so it survives a second serialization
// unmutated: the output must be byte identical both times.

it('expands one child group per item and serializes identically the second time', function () {
    $entry = RepeatableEntry::make('comments')->schema([TextEntry::make('body')]);
    $record = ['comments' => [['body' => 'Hi'], ['body' => 'Bye']]];

    $infolist = Infolist::make()->schema([$entry])->record($record);

    $first = $infolist->toNode();
    $second = $infolist->toNode();

    expect($first)->toBe($second)
        ->and($first['children'][0]['children'])->toHaveCount(2)
        ->and($first['children'][0]['children'][0]['children'][0]['props']['value'])->toBe('Hi')
        ->and($first['children'][0]['children'][1]['children'][0]['props']['value'])->toBe('Bye');
});

it('emits no children at all for an empty collection', function () {
    $node = entryNode(RepeatableEntry::make('comments')->schema([TextEntry::make('body')]), ['comments' => []]);

    expect($node['type'])->toBe('repeatable-entry')
        ->and($node)->not->toHaveKey('children');
});

it('emits no items for an associative array, which is not a list, and one per item for a list', function () {
    $entry = fn (): RepeatableEntry => RepeatableEntry::make('meta')->schema([TextEntry::make('body')]);

    expect(entryNode($entry(), ['meta' => ['colour' => 'teal', 'size' => 'lg']]))->not->toHaveKey('children')
        ->and(entryNode($entry(), ['meta' => [['body' => 'Hi'], ['body' => 'Bye']]])['children'])->toHaveCount(2);
});

// An entry with no record in scope throws and names itself, rather than resolving null and
// rendering a detail page of blanks that reads as a data problem and is a wiring problem.
it('throws, naming the entry, when it serializes with no record in scope', function () {
    expect(fn () => TextEntry::make('name')->toNode())
        ->toThrow(RuntimeException::class, 'The entry "name" has no record to resolve against');
});

it('throws for an entry nested in a container that never received a record', function () {
    // The container walk is what provides the record, so an Infolist built
    // WITHOUT record() must fail the same way rather than silently emitting
    // nulls for its whole subtree.
    expect(fn () => Infolist::make()->schema([
        Grid::make(2)->schema([TextEntry::make('email')]),
    ])->toNode())
        ->toThrow(RuntimeException::class, 'The entry "email" has no record to resolve against');
});

// The positive control for both suppression-shaped assertions above: the same
// entry, given a record, resolves rather than throwing. Without this, the two
// tests would pass just as happily against an Entry that always threw.
it('resolves normally once a record is in scope', function () {
    $node = Infolist::make()->record(['name' => 'Ada'])->schema([TextEntry::make('name')])->toNode();

    expect($node['children'][0]['props']['value'])->toBe('Ada');
});

// A copyable swatch is a button, so wrapping it in a link or another action nests two interactive
// controls. ColorColumn refuses that too, and the rule is about the swatch's own click target, not
// the row anchor, so it applies to an entry identically.
it('refuses a copyable colour entry that also links or acts', function () {
    expect(fn () => ColorEntry::make('colour')->copyable()->url('/x'))
        ->toThrow(InvalidArgumentException::class, 'already the')
        ->and(fn () => ColorEntry::make('colour')->url('/x')->copyable())
        ->toThrow(InvalidArgumentException::class, 'already the');
});

it('still allows a colour entry that links without being copyable', function () {
    expect(ColorEntry::make('colour')->url('/x')->hasCellUrl())->toBeTrue();
});

// hiddenLabel() is v5's name for label suppression. It hides the label visually (`fi-sr-only`)
// rather than dropping it, so the accessible name survives. Oriel keeps the label on the wire
// for that reason and carries the suppression as its own flag, canonically omitted until set.
it('carries hiddenLabel only once set, and keeps the label on the wire beside it', function () {
    $bare = entryNode(TextEntry::make('label'), ['label' => 'Draft the brief']);
    $hidden = entryNode(TextEntry::make('label')->hiddenLabel(), ['label' => 'Draft the brief']);
    $explicitlyShown = entryNode(TextEntry::make('label')->hiddenLabel(false), ['label' => 'Draft the brief']);

    expect($bare['props'])->not->toHaveKey('hiddenLabel')
        ->and($hidden['props']['hiddenLabel'])->toBeTrue()
        ->and($hidden['props']['label'])->toBe('Label')
        ->and($explicitlyShown['props'])->not->toHaveKey('hiddenLabel');
});

it('resolves a hiddenLabel closure at serialization like every other prop', function () {
    $node = entryNode(TextEntry::make('label')->hiddenLabel(fn (): bool => true), ['label' => 'Draft the brief']);

    expect($node['props']['hiddenLabel'])->toBeTrue();
});

it('suppresses a child entry label per item inside a repeatable', function () {
    // A repeatable renders its item schema once per item, labels and all. The suppression rides
    // the cloned template, so it reaches each item.
    $node = entryNode(
        RepeatableEntry::make('items')->label('Steps')->schema([
            TextEntry::make('label')->hiddenLabel(),
            TextEntry::make('state')->hiddenLabel(),
        ]),
        ['items' => [['label' => 'One', 'state' => 'Done'], ['label' => 'Two', 'state' => 'Open']]],
    );

    expect($node['props']['label'])->toBe('Steps');

    foreach ($node['children'] as $group) {
        foreach ($group['children'] as $child) {
            expect($child['props']['hiddenLabel'])->toBeTrue()
                ->and($child['props']['label'])->not->toBeEmpty();
        }
    }
});

it('emits a repeatable placeholder for an empty collection, and drops it once there are items', function () {
    // The placeholder survives on an empty collection, which is the one case the renderer draws
    // it.
    $empty = entryNode(
        RepeatableEntry::make('items')->placeholder('No steps yet')->schema([TextEntry::make('label')]),
        ['items' => []],
    );
    $filled = entryNode(
        RepeatableEntry::make('items')->placeholder('No steps yet')->schema([TextEntry::make('label')]),
        ['items' => [['label' => 'One']]],
    );

    expect($empty['props']['placeholder'])->toBe('No steps yet')
        ->and($empty)->not->toHaveKey('children')
        ->and($filled['props']['placeholder'])->toBe('No steps yet')
        ->and($filled['children'])->toHaveCount(1);
});

it('hands an entry\'s visible() and hidden() closures the infolist\'s record', function () {
    $node = Infolist::make()->record(['name' => 'Ada', 'archived' => true])->schema([
        TextEntry::make('name')->visible(fn (mixed $record): bool => ($record['archived'] ?? null) === true),
        TextEntry::make('archived')->hidden(fn (mixed $record): bool => ($record['archived'] ?? null) === true),
    ])->toNode();

    expect(array_column(array_column($node['children'] ?? [], 'props'), 'label'))->toBe(['Name']);
});

it('resolves a repeatable entry\'s state once, and sends no value of its own (C4-08)', function () {
    $asked = 0;
    $entry = RepeatableEntry::make('comments')
        ->state(static function () use (&$asked): array {
            $asked++;

            return [['body' => 'Hi'], ['body' => 'Bye']];
        })
        ->schema([TextEntry::make('body')]);

    $node = Infolist::make()->schema([$entry])->record([])->toNode()['children'][0];

    // The positive control: both items drew, and the entry itself has no value.
    expect($node['children'])->toHaveCount(2)
        ->and($node['props'] ?? [])->not->toHaveKey('value')
        ->and($asked)->toBe(1);
});

it('reads no display closure of a repeatable entry, whose value is never sent', function () {
    $ran = 0;
    $entry = RepeatableEntry::make('comments')
        ->state([['body' => 'Hi']])
        ->formatStateUsing(static function () use (&$ran): string {
            $ran++;

            return 'formatted';
        })
        ->schema([TextEntry::make('body')]);

    $node = Infolist::make()->schema([$entry])->record([])->toNode()['children'][0];

    expect($node['children'])->toHaveCount(1)
        ->and($ran)->toBe(0);
});
