<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Oriel\Oriel\Schema\Entries\ColorEntry;
use Oriel\Oriel\Schema\Entries\Entry;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\KeyValueEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

// v5's base extraAttributes() on every infolist entry, one shape for the family: the bag rides the
// entry's props as `extraAttributes` and lands on the element that holds the entry's content, which
// is a different element from the wrapper bag (`extraEntryWrapperAttributes()`).

function entryNodeProps(Entry $entry): array
{
    $node = Infolist::make()->schema([$entry])->record(['name' => 'Ada', 'code' => '1', 'color' => '#fff', 'icon' => 'x', 'meta' => ['a' => 'b'], 'items' => [['name' => 'a']], 'avatar' => '/a.png'])->toNode()['children'][0];

    return json_decode((string) json_encode($node['props'] ?? []), true);
}

function entryMakers(): array
{
    return [
        'text' => fn () => TextEntry::make('name'),
        'code' => fn () => CodeEntry::make('code'),
        'color' => fn () => ColorEntry::make('color'),
        'icon' => fn () => IconEntry::make('icon'),
        'image' => fn () => ImageEntry::make('avatar'),
        'key value' => fn () => KeyValueEntry::make('meta'),
        'repeatable' => fn () => RepeatableEntry::make('items')->schema([TextEntry::make('name')]),
    ];
}

dataset('entries', array_map(static fn (Closure $make): array => [$make], entryMakers()));

it('covers every entry builder, so a new one without the bag fails here', function (): void {
    $builders = [];

    foreach (glob(__DIR__.'/../src/Schema/Entries/*.php') as $file) {
        $class = 'Oriel\\Oriel\\Schema\\Entries\\'.basename($file, '.php');

        if ($class !== Entry::class && is_subclass_of($class, Entry::class)) {
            $builders[] = $class;
        }
    }

    expect($builders)->toHaveCount(7)
        ->and(array_map(static fn (Closure $make): string => $make()::class, array_values(entryMakers())))->toEqualCanonicalizing($builders);
});

it('carries an entry bag and omits it when the author set none', function (Closure $make): void {
    expect(entryNodeProps($make()))->not->toHaveKey('extraAttributes')
        ->and(entryNodeProps($make()->extraAttributes(['data-testid' => 'content']))['extraAttributes'])->toBe(['data-testid' => 'content']);
})->with('entries');

it('keeps the content bag apart from the wrapper bag', function (Closure $make): void {
    $props = entryNodeProps($make()->extraAttributes(['data-a' => 'content'])->extraEntryWrapperAttributes(['data-b' => 'wrapper']));

    expect($props['extraAttributes'])->toBe(['data-a' => 'content'])
        ->and($props['extraEntryWrapperAttributes'])->toBe(['data-b' => 'wrapper']);
})->with('entries');

it('replaces by default, merges on request and resolves a closure once', function (Closure $make): void {
    $props = entryNodeProps(
        $make()
            ->extraAttributes(['data-a' => '1'])
            ->extraAttributes(['data-b' => '2'])
            ->extraAttributes(fn (): array => ['data-computed' => 'yes'], merge: true),
    );

    expect($props['extraAttributes'])->toBe(['data-b' => '2', 'data-computed' => 'yes']);
})->with('entries');

it('passes hostile attributes through raw and runs the belt on every name', function (Closure $make): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'href' => 'javascript:alert(2)', 'srcdoc' => '<b>'];

    expect(entryNodeProps($make()->extraAttributes($hostile))['extraAttributes'])->toBe($hostile);

    foreach (['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__', 'ref', 'key'] as $name) {
        expect(fn () => $make()->extraAttributes([$name => 'x']), $name)->toThrow(InvalidArgumentException::class);
    }

    expect(fn () => $make()->extraAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
})->with('entries');
