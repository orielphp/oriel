<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;

/**
 * ADR-0043. A field whose children are variable in number and whose item schema
 * is a TEMPLATE the client can instantiate without a round trip.
 *
 * The two things under test are the two things the ADR decided. N1: existing
 * items are server-expanded exactly like every other node, and one blank
 * template rides a named slot for the add path. N2: an item's fields are named
 * by INDEX, because the submitted value is an ordered list, and the client is
 * what maps a returned index back to the item it belonged to at submit time.
 */
function itemsField(string $name = 'items'): Repeater
{
    return Repeater::make($name)->schema([TextInput::make('title')]);
}

/** The item subtrees, unwrapped from their `repeater-item` containers. */
function itemNodes(Repeater $field): array
{
    return $field->toNode()['children'] ?? [];
}

function templateNode(Repeater $field): ?array
{
    return $field->toNode()['slots']['template'][0] ?? null;
}

/** Every field name in a node subtree, in document order. */
function fieldNamesIn(array $node, array &$into = []): array
{
    if (isset($node['props']['name'])) {
        $into[] = $node['props']['name'];
    }

    foreach ($node['children'] ?? [] as $child) {
        fieldNamesIn($child, $into);
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            fieldNamesIn($child, $into);
        }
    }

    return $into;
}

describe('the node shape (N1)', function (): void {
    it('is a repeater whose items are repeater-item containers', function (): void {
        $node = itemsField()->toNode();

        expect($node['type'])->toBe('repeater')
            ->and($node['props']['name'])->toBe('items')
            ->and($node['children'])->toHaveCount(1)
            ->and($node['children'][0]['type'])->toBe('repeater-item');
    });

    it('expands one item by default, matching v5 defaultItems', function (): void {
        expect(itemNodes(itemsField()))->toHaveCount(1);
    });

    it('expands exactly as many blank items as defaultItems asks for', function (): void {
        expect(itemNodes(itemsField()->defaultItems(3)))->toHaveCount(3);
    });

    it('expands no items at all when defaultItems is zero, and emits no children key', function (): void {
        expect(itemsField()->defaultItems(0)->toNode())->not->toHaveKey('children');
    });

    it('carries the template in its own slot, not in children', function (): void {
        $node = itemsField()->toNode();

        expect($node['slots'])->toHaveKey('template')
            ->and($node['slots']['template'])->toHaveCount(1)
            ->and($node['slots']['template'][0]['type'])->toBe('repeater-item');
    });

    it('ships a template even when there are no items to expand', function (): void {
        // The add path is the whole reason the template exists, so an empty
        // repeater is exactly the case that must still be able to grow.
        $node = itemsField()->defaultItems(0)->toNode();

        expect($node['slots']['template'])->toHaveCount(1);
    });

    it('resolves each item like any other node, so a closure prop still runs per item', function (): void {
        $field = Repeater::make('items')
            ->schema([TextInput::make('title')->helperText(fn (): string => 'resolved')])
            ->defaultItems(2);

        foreach (itemNodes($field) as $item) {
            expect($item['children'][0]['props']['helperText'])->toBe('resolved');
        }
    });

    it('serializes identically twice, so the expansion never accumulates', function (): void {
        $field = itemsField()->defaultItems(2);

        expect($field->toNode())->toBe($field->toNode());
    });
});

describe('item naming (N2)', function (): void {
    it('names an expanded item field by its index', function (): void {
        $field = itemsField()->defaultItems(2);

        expect(fieldNamesIn($field->toNode()))
            ->toBe(['items', 'items.0.title', 'items.1.title', 'items.*.title']);
    });

    it('names the template field with the wildcard, so it IS the rule key', function (): void {
        // Elected deliberately: `items.*.title` is simultaneously the Laravel
        // rule key, the Precognition pattern a wizard step must send, and the
        // client's instantiation blueprint. One string, three jobs.
        expect(templateNode(itemsField())['children'][0]['props']['name'])->toBe('items.*.title');
    });

    it('prefixes a field nested inside a layout component too', function (): void {
        $field = Repeater::make('rows')
            ->schema([Grid::make()->schema([TextInput::make('a'), TextInput::make('b')])])
            ->defaultItems(1);

        expect(fieldNamesIn($field->toNode()))
            ->toBe(['rows', 'rows.0.a', 'rows.0.b', 'rows.*.a', 'rows.*.b']);
    });

    it('never mutates the authored template while renaming its clones', function (): void {
        $title = TextInput::make('title');
        Repeater::make('items')->schema([$title])->defaultItems(3)->toNode();

        expect($title->toNode()['props']['name'])->toBe('title');
    });

    it('refuses an item field whose name already carries a path segment', function (): void {
        expect(fn (): array => Repeater::make('items')->schema([TextInput::make('a.b')])->toNode())
            ->toThrow(InvalidArgumentException::class, 'a plain name');
    });
});

describe('fill (ADR-0029)', function (): void {
    it('expands one item per record row and seeds each field from it', function (): void {
        $field = Repeater::make('items')->schema([TextInput::make('title'), TextInput::make('note')]);

        Form::make('/p')->schema([$field])->fill([
            'items' => [
                ['title' => 'First', 'note' => 'one'],
                ['title' => 'Second', 'note' => 'two'],
            ],
        ]);

        $items = itemNodes($field);

        expect($items)->toHaveCount(2)
            ->and($items[0]['children'][0]['props']['default'])->toBe('First')
            ->and($items[0]['children'][1]['props']['default'])->toBe('one')
            ->and($items[1]['children'][0]['props']['default'])->toBe('Second')
            ->and($items[1]['children'][1]['props']['default'])->toBe('two');
    });

    it('routes each value through the field own fillDefault, so a compound field still works', function (): void {
        // The reason items are cloned COMPONENTS rather than copied nodes: a
        // FileUpload turns a stored path into a retained token, and only the
        // field itself knows how.
        Storage::fake('public');
        Storage::disk('public')->put('shots/a.png', 'bytes');

        $field = Repeater::make('items')->schema([
            FileUpload::make('photo')->uploadUrl('/upload')->disk('public'),
        ]);

        Form::make('/p')->schema([$field])->fill(['items' => [['photo' => 'shots/a.png']]]);

        $photo = itemNodes($field)[0]['children'][0]['props'];

        expect($photo['name'])->toBe('items.0.photo')
            ->and($photo['default'])->toBeString()
            ->and($photo['default'])->not->toBe('shots/a.png')
            ->and($photo['files'][0]['name'])->toBe('a.png');
    });

    /**
     * ADR-0062 D5, built in ADR-0063. Carried across three sessions and closed
     * here. KeyValue appeared nowhere inside a Repeater item or Builder block in
     * any of the three repos, and Filament v5 never nests it either — verified
     * with a command-backed negative across its tests, its demo app and its docs —
     * so these assertions DEFINE the contract rather than mirroring one.
     *
     * It is the interesting compound field at depth for a reason ADR-0062 named
     * without following up: a repeater's leaf write replaces at the row's top
     * level and never descends, which is exactly why the Builder's clone defect
     * spared the Repeater. A KeyValue is the first repeater value that is itself
     * an OBJECT, so it is the case that would have joined that defect, and it is
     * now covered rather than reasoned about.
     */
    it('carries a KeyValue at depth: an object-valued field inside an item', function (): void {
        $field = Repeater::make('items')->schema([
            TextInput::make('title'),
            KeyValue::make('meta')->keyLabel('Attribute'),
        ]);

        Form::make('/p')->schema([$field])->fill([
            'items' => [
                ['title' => 'First', 'meta' => ['colour' => 'red', 'size' => 'L']],
                ['title' => 'Second', 'meta' => []],
            ],
        ]);

        $items = itemNodes($field);
        $first = $items[0]['children'][1]['props'];
        $second = $items[1]['children'][1]['props'];

        // The name is the item's path, so the object sits at items.0.meta and the
        // pairs below it are that object's own keys rather than form state keys.
        expect($first['name'])->toBe('items.0.meta')
            ->and($first['default'])->toBe(['colour' => 'red', 'size' => 'L'])
            // Its own chrome resolves at depth exactly as it does at the top
            // level: an authored label wins, the rest fall back to translations.
            ->and($first['keyLabel'])->toBe('Attribute')
            ->and($first['valueLabel'])->toBeString()
            ->and($first['translations'])->toHaveKey('duplicate')
            // An empty map minimises away per ADR-0002, so the second item's
            // field carries no default at all rather than an empty object. That
            // is the canonical form, not a fill that missed.
            ->and($second['name'])->toBe('items.1.meta')
            ->and($second)->not->toHaveKey('default');

        // And the template's copy is blank and wildcard-named, so a row the reader
        // adds with no round trip gets an empty map rather than the first item's.
        $template = $field->toNode()['slots']['template'][0]['children'][1]['props'];

        expect($template['name'])->toBe('items.*.meta')
            ->and($template)->not->toHaveKey('default');
    });

    it('keeps a KeyValue at depth independent per item, so two rows cannot share one map', function (): void {
        // The aliasing question the Builder's clone defect was: two items whose
        // object-valued fields are the SAME object would write through to each
        // other. Asserted on the serialized nodes, which is where a shared
        // reference would show up as a shared value.
        $field = Repeater::make('items')->schema([KeyValue::make('meta')]);

        Form::make('/p')->schema([$field])->fill([
            'items' => [['meta' => ['a' => '1']], ['meta' => ['b' => '2']]],
        ]);

        $items = itemNodes($field);

        expect($items[0]['children'][0]['props']['default'])->toBe(['a' => '1'])
            ->and($items[1]['children'][0]['props']['default'])->toBe(['b' => '2']);
    });

    it('keeps the template blank when the record filled the items', function (): void {
        $field = Repeater::make('items')->schema([TextInput::make('title')->default('authored')]);
        Form::make('/p')->schema([$field])->fill(['items' => [['title' => 'From record']]]);

        expect(itemNodes($field)[0]['children'][0]['props']['default'])->toBe('From record')
            ->and(templateNode($field)['children'][0]['props']['default'])->toBe('authored');
    });

    it('ignores a record value that is not a list of rows', function (): void {
        $field = itemsField()->defaultItems(1);
        Form::make('/p')->schema([$field])->fill(['items' => 'nonsense']);

        expect(itemNodes($field))->toHaveCount(1)
            ->and(itemNodes($field)[0]['children'][0]['props'])->not->toHaveKey('default');
    });

    it('expands an empty record list to no items, because defaultItems is a DEFAULT', function (): void {
        // Verified against v5 rather than assumed: defaultItems() there is
        // implemented on top of default() (Repeater.php:725-740), so it never
        // applies once hydrated state exists. A record with an empty collection
        // therefore shows an empty repeater and the reader adds the first row; a
        // create form, which has no state at all, gets its blank item.
        $field = itemsField()->defaultItems(2);
        Form::make('/p')->schema([$field])->fill(['items' => []]);

        expect(itemNodes($field))->toHaveCount(0)
            ->and($field->toNode()['slots']['template'])->toHaveCount(1);
    });
});

describe('the guards', function (): void {
    it('refuses a repeater with no item schema', function (): void {
        expect(fn (): array => Repeater::make('items')->toNode())
            ->toThrow(InvalidArgumentException::class, 'requires schema()');
    });

    it('refuses maxItems below minItems', function (): void {
        expect(fn (): array => itemsField()->minItems(3)->maxItems(2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'maxItems');
    });

    it('refuses defaultItems above maxItems', function (): void {
        expect(fn (): array => itemsField()->defaultItems(5)->maxItems(2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'defaultItems');
    });

    it('refuses a negative defaultItems', function (): void {
        expect(fn (): Repeater => itemsField()->defaultItems(-1))
            ->toThrow(InvalidArgumentException::class, 'defaultItems');
    });

    it('refuses a nested repeater at construction (I2)', function (): void {
        expect(fn (): Repeater => Repeater::make('outer')->schema([
            Repeater::make('inner')->schema([TextInput::make('x')]),
        ]))->toThrow(InvalidArgumentException::class, 'cannot nest');
    });

    it('refuses a nested repeater however deeply it is buried', function (): void {
        expect(fn (): Repeater => Repeater::make('outer')->schema([
            Grid::make()->schema([Repeater::make('inner')->schema([TextInput::make('x')])]),
        ]))->toThrow(InvalidArgumentException::class, 'cannot nest');
    });

    it('allows a select with async options inside an item (I2)', function (): void {
        $field = Repeater::make('items')->schema([
            Select::make('tag')->searchable()->optionsUrl('/options'),
        ]);

        expect(itemNodes($field)[0]['children'][0]['props']['name'])->toBe('items.0.tag')
            ->and(itemNodes($field)[0]['children'][0]['props']['optionsUrl'])->toBe('/options');
    });
});

describe('the wire props', function (): void {
    it('omits every default and emits only what was asked for', function (): void {
        $props = itemsField()->toNode()['props'];

        expect($props)->not->toHaveKey('reorderable')
            ->and($props)->not->toHaveKey('collapsible')
            ->and($props)->not->toHaveKey('collapsed')
            ->and($props)->not->toHaveKey('cloneable')
            ->and($props)->not->toHaveKey('minItems')
            ->and($props)->not->toHaveKey('maxItems')
            ->and($props)->not->toHaveKey('defaultItems');
    });

    it('never puts defaultItems on the wire, because the server already expanded it', function (): void {
        expect(itemsField()->defaultItems(4)->toNode()['props'])->not->toHaveKey('defaultItems');
    });

    it('emits the opted-in flags', function (): void {
        $props = itemsField()
            ->reorderable()
            ->collapsible()
            ->collapsed()
            ->cloneable()
            ->minItems(1)
            ->maxItems(9)
            ->toNode()['props'];

        expect($props['reorderable'])->toBeTrue()
            ->and($props['collapsible'])->toBeTrue()
            ->and($props['collapsed'])->toBeTrue()
            ->and($props['cloneable'])->toBeTrue()
            ->and($props['minItems'])->toBe(1)
            ->and($props['maxItems'])->toBe(9);
    });

    it('makes collapsed imply collapsible, as v5 does', function (): void {
        expect(itemsField()->collapsed()->toNode()['props']['collapsible'])->toBeTrue();
    });

    it('carries a translated add label and the setterless row chrome', function (): void {
        $props = itemsField()->toNode()['props'];

        expect($props['addActionLabel'])->toBeString()
            ->and($props['translations'])->toHaveKeys(['remove', 'add_first'])
            ->and($props['translations'])->not->toHaveKey('reorder');
    });

    it('adds the reorder and clone chrome only when those are on', function (): void {
        $props = itemsField()->reorderable()->cloneable()->collapsible()->toNode()['props'];

        expect($props['translations'])->toHaveKeys(['reorder', 'clone', 'collapse', 'expand']);
    });

    it('resolves itemLabel against each item state', function (): void {
        $field = Repeater::make('items')
            ->schema([TextInput::make('title')])
            ->itemLabel(fn (array $state): string => strtoupper((string) ($state['title'] ?? 'blank')));

        Form::make('/p')->schema([$field])->fill(['items' => [['title' => 'one'], ['title' => 'two']]]);

        expect(array_map(static fn (array $item): string => $item['props']['label'], itemNodes($field)))
            ->toBe(['ONE', 'TWO']);
    });

    it('leaves an item unlabelled when no itemLabel was set', function (): void {
        expect(itemNodes(itemsField())[0])->not->toHaveKey('props');
    });

    // ADR-0043 amendment (D3). v5 injects `index` alongside `state`
    // (Repeater::getItemLabel(), 5.x :1264-1277) and Oriel injected only
    // `state`, so an author could not write a positional label server side at
    // all. The template has no index, so it receives null.
    it('injects the item index into an itemLabel closure, and null for the template', function (): void {
        $field = Repeater::make('items')
            ->schema([TextInput::make('title')])
            ->itemLabel(fn (?int $index): string => $index === null ? 'Template' : 'Item '.($index + 1));

        Form::make('/p')->schema([$field])->fill(['items' => [['title' => 'one'], ['title' => 'two']]]);

        $node = $field->toNode();

        expect(array_map(static fn (array $item): string => $item['props']['label'], itemNodes($field)))
            ->toBe(['Item 1', 'Item 2'])
            ->and($node['slots']['template'][0]['props']['label'])->toBe('Template');
    });

    // v5's signature is `string | Htmlable | Closure | null` and its blade
    // guards the heading with filled(), so a null return means no heading. The
    // renderer draws its positional fallback there instead of a blank header.
    it('accepts a null itemLabel and a closure that returns null, leaving the item unlabelled', function (): void {
        $field = Repeater::make('items')
            ->schema([TextInput::make('title')])
            ->itemLabel(fn (array $state): ?string => is_string($state['title'] ?? null) && $state['title'] !== ''
                ? $state['title']
                : null);

        Form::make('/p')->schema([$field])->fill(['items' => [['title' => 'kept'], ['title' => '']]]);

        $items = itemNodes($field);

        expect($items[0]['props']['label'])->toBe('kept')
            ->and($items[1])->not->toHaveKey('props')
            ->and(Repeater::make('other')->schema([TextInput::make('t')])->itemLabel(null))
            ->toBeInstanceOf(Repeater::class);
    });
});

class RepeaterProbeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'unrelated' => ['required', 'string'],
        ];
    }
}

beforeEach(function (): void {
    Route::middleware(['web', HandlePrecognitiveRequests::class])
        ->post('/repeater-probe', fn (RepeaterProbeRequest $request) => response()->noContent())
        ->name('repeater-probe');
});

/**
 * ADR-0043 N2. The whole routing design rests on ONE fact about Laravel, so it
 * is pinned against a real request rather than reasoned about: a wildcard rule
 * reports its failure under the index that was SUBMITTED.
 */
describe('the error keys a real request produces (N2)', function (): void {
    it('keys a wildcard failure by the submitted index', function (): void {
        $response = test()->postJson('/repeater-probe', [
            'unrelated' => 'fine',
            'items' => [
                ['title' => 'fine', 'qty' => 1],
                ['title' => '', 'qty' => 1],
                ['title' => 'also fine', 'qty' => 1],
            ],
        ]);

        $response->assertStatus(422);

        expect(array_keys($response->json('errors')))->toBe(['items.1.title']);
    });

    it('keys every failing item separately, and orders the bag by RULE not by item', function (): void {
        $response = test()->postJson('/repeater-probe', [
            'unrelated' => 'fine',
            'items' => [['title' => '', 'qty' => 0], ['title' => 'ok', 'qty' => 1], ['title' => '', 'qty' => 1]],
        ]);

        // Rule-major, which is worth pinning rather than discovering: Laravel
        // walks the rule list and expands each wildcard, so every title failure
        // is reported before any qty failure regardless of item order. A renderer
        // that assumed item-major order would attach the second error to the
        // wrong row.
        expect(array_keys($response->json('errors')))
            ->toBe(['items.0.title', 'items.2.title', 'items.0.qty']);
    });

    it('reports an array-level failure under the field itself, not under an item', function (): void {
        $response = test()->postJson('/repeater-probe', ['unrelated' => 'fine', 'items' => []]);

        expect(array_keys($response->json('errors')))->toBe(['items']);
    });
});

/**
 * ADR-0043 I1. A wizard step containing a repeater has to send patterns that
 * actually reach the item rules, and the obvious guess does not: Laravel turns a
 * pattern into `/^...$/` with `*` replaced by `[^.]+`, which spans exactly one
 * segment. Rule 9 - these assert the REQUEST's effect, because the DOM after a
 * gated step looks the same whether the rules ran or not.
 */
describe('the Precognition patterns a step containing a repeater must send (I1)', function (): void {
    function validateRepeaterOnly(array $only, array $payload): TestResponse
    {
        return test()->withHeaders([
            'Precognition' => 'true',
            'Precognition-Validate-Only' => implode(',', $only),
        ])->postJson('/repeater-probe', $payload);
    }

    it('reaches the item rules when the template names are sent verbatim', function (): void {
        // `items.*.title` is exactly what the template slot carries as a field
        // name, so the client sends the string the server already gave it.
        validateRepeaterOnly(
            ['items', 'items.*.title', 'items.*.qty'],
            ['items' => [['title' => '', 'qty' => 1]]],
        )->assertStatus(422);

        // Read out of the decoded body rather than through assertJsonPath: the
        // error KEY contains dots, which that helper would read as a path.
        expect(array_keys(validateRepeaterOnly(
            ['items', 'items.*.title', 'items.*.qty'],
            ['items' => [['title' => '', 'qty' => 1]]],
        )->json('errors')))->toBe(['items.0.title']);
    });

    it('passes the step when every scoped item rule is satisfied, ignoring the rest of the form', function (): void {
        validateRepeaterOnly(
            ['items', 'items.*.title', 'items.*.qty'],
            ['items' => [['title' => 'ok', 'qty' => 2]]],
        )->assertNoContent()->assertHeader('Precognition-Success', 'true');
    });

    it('does NOT reach the item rules from the parent name alone', function (): void {
        // The ADR-0041 rule of thumb (send `name` and `name.*`) silently
        // validates nothing inside a repeater: `items.*` is a two-segment
        // pattern and `items.*.title` is a three-segment rule key.
        validateRepeaterOnly(['items', 'items.*'], ['items' => [['title' => '', 'qty' => 1]]])
            ->assertNoContent();
    });

    it('still refuses an array-level violation under the parent name', function (): void {
        // The positive control for the suppression above: `items` alone does
        // reach the array rule, so the previous test proves scoping rather than
        // a dead pattern list.
        validateRepeaterOnly(['items'], ['items' => []])->assertStatus(422);
    });
});
