<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\TextEntry;

// The author attribute bag, raw. Five landing points and no sixth, which this file guards hardest:
// the surface set is a trust boundary decision recorded in docs/security-audit.md, so widening it
// must cost a test rather than a line.

/**
 * The surfaces that expose a public bag setter, pinned by class and method.
 *
 * The security audit's fifth outbound-sink row cites this constant by name. A
 * sixth surface added without an entry here turns the last test in this file
 * red, which is the point: the row in that document would otherwise silently
 * stop describing the channel it is supposed to describe.
 */
const ORIEL_EXTRA_ATTRIBUTE_SURFACES = [
    'Oriel\Oriel\Schema\Components\Action::extraAttributes',
    'Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes::extraAttributes',
    'Oriel\Oriel\Schema\Columns\Column::extraAttributes',
    'Oriel\Oriel\Schema\Columns\Layout\Component::extraAttributes',
    'Oriel\Oriel\Schema\Columns\Summarizers\Summarizer::extraAttributes',
    'Oriel\Oriel\Schema\Components\ActionGroup::extraAttributes',
    'Oriel\Oriel\Schema\Concerns\CanOpenModal::extraModalOverlayAttributes',
    'Oriel\Oriel\Schema\Concerns\CanOpenModal::extraModalWindowAttributes',
    'Oriel\Oriel\Schema\Components\Fields\Field::extraFieldWrapperAttributes',
    'Oriel\Oriel\Schema\Components\FusedGroup::extraFieldWrapperAttributes',
    'Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes::extraInputAttributes',
    'Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordUrl::extraRecordLinkAttributes',
    'Oriel\Oriel\Schema\Components\Table\Concerns\HasChromeAttributes::extraAttributes',
    'Oriel\Oriel\Schema\Components\Table\Concerns\HasChromeAttributes::extraToolbarAttributes',
    'Oriel\Oriel\Schema\Components\Table\Concerns\HasChromeAttributes::extraPaginationAttributes',
    'Oriel\Oriel\Schema\Components\Fields\Concerns\HasTriggerAttributes::extraTriggerAttributes',
    'Oriel\Oriel\Schema\Entries\Entry::extraEntryWrapperAttributes',
    'Oriel\Oriel\Navigation\NavigationGroup::extraSidebarAttributes',
    'Oriel\Oriel\Navigation\NavigationGroup::extraTopbarAttributes',
    'Oriel\Oriel\Schema\Columns\ColumnGroup::extraHeaderAttributes',
    'Oriel\Oriel\Schema\Columns\Column::extraHeaderAttributes',
    'Oriel\Oriel\Schema\Columns\Column::extraCellAttributes',
    'Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay::extraImgAttributes',
];

it('carries a bulk action trigger bag on the wire and omits it when the author set none', function () {
    expect(BulkAction::make('Archive')->action('/archive')->toNode()['props'])->not->toHaveKey('extraAttributes');

    $props = BulkAction::make('Archive')->action('/archive')->extraAttributes(['data-testid' => 'archive'])->toNode()['props'];

    expect((array) $props['extraAttributes'])->toBe(['data-testid' => 'archive']);
});

it('carries a trigger bag and omits it when the author set none', function () {
    expect(Action::make('Save')->action('/save')->toNode()['props'])
        ->not->toHaveKey('extraAttributes');

    $props = Action::make('Save')
        ->action('/save')
        ->extraAttributes(['data-testid' => 'save'])
        ->toNode()['props'];

    expect((array) $props['extraAttributes'])->toBe(['data-testid' => 'save']);
});

it('carries the field and entry wrapper bags and omits them when unset', function () {
    expect(TextInput::make('name')->toNode()['props'])
        ->not->toHaveKey('extraFieldWrapperAttributes');

    expect((array) TextInput::make('name')
        ->extraFieldWrapperAttributes(['data-col' => 'name'])
        ->toNode()['props']['extraFieldWrapperAttributes'])
        ->toBe(['data-col' => 'name']);

    $entry = Infolist::make()
        ->record(['name' => 'Atlas'])
        ->schema([TextEntry::make('name')->extraEntryWrapperAttributes(['data-col' => 'name'])])
        ->toNode()['children'][0]['props'];

    expect((array) $entry['extraEntryWrapperAttributes'])->toBe(['data-col' => 'name']);

    $bare = Infolist::make()
        ->record(['name' => 'Atlas'])
        ->schema([TextEntry::make('name')])
        ->toNode()['children'][0]['props'];

    expect($bare)->not->toHaveKey('extraEntryWrapperAttributes');
});

it('keeps the modal window and overlay bags apart', function () {
    $modal = (array) Action::make('Archive')
        ->action('/archive')
        ->requiresConfirmation()
        ->extraModalWindowAttributes(['data-testid' => 'window'])
        ->extraModalOverlayAttributes(['data-testid' => 'overlay'])
        ->toNode()['props']['modal'];

    expect((array) $modal['windowAttributes'])->toBe(['data-testid' => 'window'])
        ->and((array) $modal['overlayAttributes'])->toBe(['data-testid' => 'overlay']);
});

it('refuses a modal bag on an action that opens no modal', function () {
    Action::make('Save')
        ->action('/save')
        ->extraModalWindowAttributes(['data-testid' => 'window'])
        ->toNode();
})->throws(InvalidArgumentException::class, 'extraModalWindowAttributes()');

it('replaces by default and merges on request, later keys winning', function () {
    $replaced = (array) Action::make('Save')
        ->action('/save')
        ->extraAttributes(['data-a' => '1'])
        ->extraAttributes(['data-b' => '2'])
        ->toNode()['props']['extraAttributes'];

    expect($replaced)->toBe(['data-b' => '2']);

    $merged = (array) Action::make('Save')
        ->action('/save')
        ->extraAttributes(['data-a' => '1', 'data-shared' => 'first'])
        ->extraAttributes(['data-b' => '2', 'data-shared' => 'second'], merge: true)
        ->toNode()['props']['extraAttributes'];

    expect($merged)->toBe(['data-a' => '1', 'data-shared' => 'second', 'data-b' => '2']);
});

it('resolves a closure bag like any other prop', function () {
    $props = TextInput::make('name')
        ->extraFieldWrapperAttributes(fn (): array => ['data-computed' => 'yes'])
        ->toNode()['props'];

    expect((array) $props['extraFieldWrapperAttributes'])->toBe(['data-computed' => 'yes']);
});

// The raw property itself, asserted: this goes red if anyone adds a belt. An event-handler
// attribute name is exactly what the raw channel lets through, and a future filter would have to
// break this test on its way in.
it('passes an event handler attribute through verbatim', function () {
    $props = Action::make('Save')
        ->action('/save')
        ->extraAttributes(['onclick' => 'alert(1)', 'style' => 'position:fixed'])
        ->toNode()['props'];

    expect((array) $props['extraAttributes'])->toBe([
        'onclick' => 'alert(1)',
        'style' => 'position:fixed',
    ]);
});

it('refuses an attribute name that cannot be one', function () {
    Action::make('Save')->action('/save')->extraAttributes(['data-flag']);
})->throws(InvalidArgumentException::class, 'non-empty string');

it('refuses a closure that returns something other than an array', function () {
    Action::make('Save')
        ->action('/save')
        ->extraAttributes(fn (): string => 'data-flag')
        ->toNode();
})->throws(InvalidArgumentException::class, 'must return an array');

it('exposes a bag setter on exactly the pinned surfaces', function () {
    $found = [];

    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)),
        '/\.php$/',
    );

    foreach ($files as $file) {
        $source = file_get_contents($file->getPathname());
        $namespace = preg_match('/^namespace\s+([^;]+);/m', $source, $m) === 1 ? $m[1] : '';
        $unit = preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|trait)\s+(\w+)/m', $source, $m) === 1 ? $m[1] : null;

        if ($unit === null) {
            continue;
        }

        preg_match_all('/public function (extra\w*Attributes)\(/', $source, $methods);

        foreach ($methods[1] as $method) {
            $found[] = $namespace.'\\'.$unit.'::'.$method;
        }
    }

    sort($found);
    $pinned = ORIEL_EXTRA_ATTRIBUTE_SURFACES;
    sort($pinned);

    expect($found)->toBe($pinned);
});

it('refuses a name that cannot be an HTML attribute, because it would crash the render', function (string $name): void {
    expect(fn () => Action::make('Save')->action('/save')->extraAttributes([$name => 'x']))
        ->toThrow(InvalidArgumentException::class, 'cannot be an HTML attribute');
})->with(['a b', 'a"b', "a'b", 'a>b', 'a/b', 'a=b', "a\tb", "a\nb"]);

it('refuses a key that is a framework prop and not an attribute, which would act on the component or replace its content', function (string $name): void {
    expect(fn () => Action::make('Save')->action('/save')->extraAttributes([$name => 'x']))
        ->toThrow(InvalidArgumentException::class, 'is not an attribute');
})->with(['ref', 'key', 'ref_for', 'ref_key', 'onVnodeMounted', 'innerHTML', 'textContent', 'outerHTML', 'className', 'modelValue', '__proto__']);

it('still accepts every ordinary attribute name, including data, aria, event handler and namespaced ones', function (): void {
    $names = ['data-testid', 'aria-label', 'onclick', 'style', 'class', 'href', 'srcdoc', 'formaction', 'xlink:href', 'x-data', '@click', ':foo', 'value', 'checked'];

    $props = Action::make('Save')->action('/save')->extraAttributes(array_fill_keys($names, 'x'))->toNode()['props'];

    expect(array_keys((array) $props['extraAttributes']))->toBe($names);
});
