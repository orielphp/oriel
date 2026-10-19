<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;

/**
 * A field whose children are variable in number and whose item schema is a template the client can
 * instantiate without a round trip.
 *
 * Existing items are server-expanded exactly like every other node, and one blank template rides a
 * named slot for the add path. An item's fields are named by index, because the submitted value is
 * an ordered list, and the client is what maps a returned index back to the item it belonged to at
 * submit time.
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
     * A KeyValue at depth. Filament v5 never nests one inside a Repeater item or Builder block, so
     * these assertions define the contract rather than mirroring one.
     *
     * A repeater's leaf write replaces at the row's top level and never descends, and a KeyValue
     * is the first repeater value that is itself an object, so it is the case a clone-aliasing
     * defect would reach.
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
            // An empty map minimises away, so the second item's field carries no default at all
            // rather than an empty object. That is the canonical form, not a fill that missed.
            ->and($second['name'])->toBe('items.1.meta')
            ->and($second)->not->toHaveKey('default');

        // And the template's copy is blank and wildcard-named, so a row the reader
        // adds with no round trip gets an empty map rather than the first item's.
        $template = $field->toNode()['slots']['template'][0]['children'][1]['props'];

        expect($template['name'])->toBe('items.*.meta')
            ->and($template)->not->toHaveKey('default');
    });

    it('keeps a KeyValue at depth independent per item, so two rows cannot share one map', function (): void {
        // The aliasing question: two items whose object-valued fields are the same object would
        // write through to each other. Asserted on the serialized nodes, which is where a shared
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
            ->toThrow(InvalidArgumentException::class, 'defaultItems() takes a count of zero items or more; got -1.');
    });

    it('takes a closure count, resolved at serialization with the ordinary bag', function (): void {
        $field = fn (): Repeater => itemsField()->defaultItems(fn (?string $operation): int => $operation === null ? 3 : 1);

        expect(itemNodes($field()))->toHaveCount(3)
            ->and(itemNodes(itemsField()->defaultItems(fn (): int => 0)))->toHaveCount(0)
            ->and(fn (): array => itemsField()->defaultItems(fn (): int => -2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'defaultItems() takes a count of zero items or more; got -2.')
            ->and(fn (): array => itemsField()->defaultItems(fn (): int => 5)->maxItems(2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'defaultItems(5) is above maxItems(2), so the field would render over its own limit.');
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

        // reorderable() asks for the default, so it stays off the wire.
        expect($props)->not->toHaveKey('reorderable')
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
            ->and($props['translations'])->not->toHaveKey('clone');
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

    // v5 injects `index` alongside `state` (Repeater::getItemLabel(), 5.x :1264-1277), so an
    // author can write a positional label server side. The template has no index, so it receives
    // null.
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
 * The whole routing design rests on one fact about Laravel, so it is pinned against a real request
 * rather than reasoned about: a wildcard rule reports its failure under the index that was
 * submitted.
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
 * A wizard step containing a repeater has to send patterns that actually reach the item rules, and
 * the obvious guess does not: Laravel turns a pattern into `/^...$/` with `*` replaced by `[^.]+`,
 * which spans exactly one segment. These assert the request's effect, because the DOM after a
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
        // The `name` and `name.*` rule of thumb silently validates nothing inside a repeater:
        // `items.*` is a two-segment pattern and `items.*.title` is a three-segment rule key.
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

describe('simple mode (ADR-0064 D1)', function (): void {
    function simpleField(string $name = 'attendees'): Repeater
    {
        return Repeater::make($name)
            ->simple(TextInput::make('email')->label('Email address'));
    }

    it('names the one field with the BARE path, so the node name is the rule key', function (): void {
        $field = simpleField();

        Form::make('/p')->schema([$field])->fill(['attendees' => ['a@x.test', 'b@x.test']]);

        expect(fieldNamesIn($field->toNode()))->toBe(['attendees', 'attendees.0', 'attendees.1', 'attendees.*']);
    });

    it('marks the node simple and hands each row its bare value', function (): void {
        $field = simpleField();

        Form::make('/p')->schema([$field])->fill(['attendees' => ['a@x.test', 'b@x.test']]);

        $node = $field->toNode();

        expect($node['props']['simple'])->toBeTrue()
            ->and($node['children'][0]['children'][0]['props']['default'])->toBe('a@x.test')
            ->and($node['children'][1]['children'][0]['props']['default'])->toBe('b@x.test');
    });

    it('keeps a non-scalar row verbatim, because a TagsInput row IS a list', function (): void {
        $field = Repeater::make('tag_sets')->simple(
            TagsInput::make('tags')->label('Tags'),
        );

        Form::make('/p')->schema([$field])->fill(['tag_sets' => [['a', 'b'], ['c']]]);

        $node = $field->toNode();

        expect($node['children'][0]['children'][0]['props']['default'])->toBe(['a', 'b'])
            ->and($node['children'][1]['children'][0]['props']['default'])->toBe(['c']);
    });

    it('leaves a blank row to the field\'s own default rather than filling it', function (): void {
        // v5 is inconsistent here: its Add button applies the inner field's
        // default while its defaultItems() seeds null over it. Oriel resolves
        // both the same way: a blank row is simply not filled, so the clone
        // keeps the author's default and the client's per-type machinery
        // covers the rest.
        $field = Repeater::make('attendees')
            ->simple(TextInput::make('email')->label('Email address')->default('me@x.test'))
            ->defaultItems(2);

        $node = $field->toNode();

        expect($node['children'])->toHaveCount(2)
            ->and($node['children'][0]['children'][0]['props']['default'])->toBe('me@x.test')
            ->and($node['children'][1]['children'][0]['props']['default'])->toBe('me@x.test');
    });

    it('expands a filled empty list to zero items', function (): void {
        $field = simpleField();

        Form::make('/p')->schema([$field])->fill(['attendees' => []]);

        expect($field->toNode()['children'] ?? [])->toBeEmpty();
    });

    it('serializes twice byte-identically', function (): void {
        $field = simpleField();

        Form::make('/p')->schema([$field])->fill(['attendees' => ['a@x.test']]);

        expect(json_encode($field->toNode()))->toBe(json_encode($field->toNode()));
    });

    it('refuses schema() after simple(), which v5 lets silently desync', function (): void {
        simpleField()->schema([TextInput::make('title')]);
    })->throws(InvalidArgumentException::class, 'schema() cannot follow simple()');

    it('refuses simple() after schema()', function (): void {
        itemsField()->simple(TextInput::make('email')->label('Email'));
    })->throws(InvalidArgumentException::class, 'simple() cannot follow schema()');

    it('refuses a label-less simple field: the label is each row\'s accessible name', function (): void {
        Repeater::make('attendees')->simple(TextInput::make('email'));
    })->throws(InvalidArgumentException::class, 'needs a label');

    it('refuses a simple field that owns subtree state', function (): void {
        Repeater::make('outer')->simple(simpleField('inner'));
    })->throws(InvalidArgumentException::class, 'cannot nest');

    it('refuses table() after simple()', function (): void {
        simpleField()->table([RepeaterTableColumn::make('Email')]);
    })->throws(InvalidArgumentException::class, 'table() cannot combine with simple()');

    it('refuses simple() after table()', function (): void {
        Repeater::make('attendees')
            ->table([RepeaterTableColumn::make('Email')])
            ->simple(TextInput::make('email')->label('Email'));
    })->throws(InvalidArgumentException::class, 'simple() cannot combine with table()');
});

describe('the mode legality guards (ADR-0064 D3)', function (): void {
    it('refuses a lever neither mode can draw', function (callable $configure, string $expected): void {
        $field = $configure();

        expect(fn (): array => $field->toNode())
            ->toThrow(InvalidArgumentException::class, $expected);
    })->with([
        'simple × collapsible' => [
            fn (): Repeater => simpleField()->collapsible(),
            'simple() draws no item header, so collapsible()',
        ],
        'simple × collapsed' => [
            fn (): Repeater => simpleField()->collapsed(),
            'simple() draws no item header, so collapsed()',
        ],
        'simple × itemLabel' => [
            fn (): Repeater => simpleField()->itemLabel('Row'),
            'simple() draws no item header, so itemLabel()',
        ],
        'simple × itemHeaders(false)' => [
            fn (): Repeater => simpleField()->itemHeaders(false),
            'simple() draws no item header, so itemHeaders(false)',
        ],
        'simple × truncateItemLabel(false)' => [
            fn (): Repeater => simpleField()->truncateItemLabel(false),
            'simple() draws no item header, so truncateItemLabel(false)',
        ],
        'table × collapsible' => [
            fn (): Repeater => tableField()->collapsible(),
            'table() draws no item header, so collapsible()',
        ],
        'table × collapsed' => [
            fn (): Repeater => tableField()->collapsed(),
            'table() draws no item header, so collapsed()',
        ],
        'table × itemLabel' => [
            fn (): Repeater => tableField()->itemLabel('Row'),
            'table() draws no item header, so itemLabel()',
        ],
        'table × itemHeaders(false)' => [
            fn (): Repeater => tableField()->itemHeaders(false),
            'table() draws no item header, so itemHeaders(false)',
        ],
        'table × truncateItemLabel(false)' => [
            fn (): Repeater => tableField()->truncateItemLabel(false),
            'table() draws no item header, so truncateItemLabel(false)',
        ],
    ]);

    it('keeps reorderable and cloneable legal in both modes: both are drawn', function (): void {
        // Reorder is on by default, so only the duplicate reaches the wire.
        foreach ([simpleField(), tableField()] as $field) {
            $props = $field->reorderable()->cloneable()->toNode()['props'];

            expect($props)->toHaveKey('cloneable')->not->toHaveKey('reorderable')
                ->and($props['translations'])->toHaveKeys(['reorder', 'clone']);
        }
    });
});

describe('table mode (ADR-0064 D2)', function (): void {
    function tableField(string $name = 'lines'): Repeater
    {
        return Repeater::make($name)
            ->schema([
                TextInput::make('item')->label('Item'),
                TextInput::make('amount')->label('Amount'),
            ])
            ->table([
                RepeaterTableColumn::make('Item'),
                RepeaterTableColumn::make('Amount'),
            ]);
    }

    it('is a presentation prop: the children and template do not move', function (): void {
        $stacked = Repeater::make('lines')->schema([
            TextInput::make('item')->label('Item'),
            TextInput::make('amount')->label('Amount'),
        ]);

        $tabled = tableField();

        Form::make('/p')->schema([$stacked])->fill(['lines' => [['item' => 'Venue', 'amount' => '1200']]]);
        Form::make('/p')->schema([$tabled])->fill(['lines' => [['item' => 'Venue', 'amount' => '1200']]]);

        $stackedNode = $stacked->toNode();
        $tabledNode = $tabled->toNode();

        expect(json_encode($tabledNode['children']))->toBe(json_encode($stackedNode['children']))
            ->and(json_encode($tabledNode['slots']))->toBe(json_encode($stackedNode['slots']))
            ->and($tabledNode['props']['tableColumns'])->toBe([['label' => 'Item'], ['label' => 'Amount']]);
    });

    it('carries the two chrome keys only a table can reach, and the reorder one only with a handle', function (): void {
        $plain = tableField()->reorderable(false)->toNode();
        $reorderable = tableField()->toNode();
        $stacked = itemsField()->toNode();

        expect($plain['props']['translations'])->toHaveKey('actions_column')
            ->and($plain['props']['translations'])->not->toHaveKey('reorder_column')
            ->and($reorderable['props']['translations'])->toHaveKey('reorder_column')
            ->and($stacked['props']['translations'])->not->toHaveKey('actions_column');
    });

    it('refuses a column count that does not match the schema, naming both sides', function (): void {
        Repeater::make('lines')
            ->schema([
                TextInput::make('item')->label('Item'),
                TextInput::make('amount')->label('Amount'),
                TextInput::make('note')->label('Note'),
            ])
            ->table([
                RepeaterTableColumn::make('Item'),
                RepeaterTableColumn::make('Amount'),
            ])
            ->toNode();
    })->throws(InvalidArgumentException::class, 'declares 2 table column(s) for 3 non-hidden schema field');

    it('excludes a Hidden field from the pairing and keeps emitting it', function (): void {
        $field = Repeater::make('lines')
            ->schema([
                TextInput::make('item')->label('Item'),
                Hidden::make('kind')->default('line'),
            ])
            ->table([RepeaterTableColumn::make('Item')]);

        $node = $field->toNode();

        // One column for one non-hidden field is accepted, and the Hidden node still rides the
        // item; v5 drops a trailing Hidden from the DOM entirely once the columns run out
        // (Repeater.php:2059-2061, v5.7.6).
        expect($node['props']['tableColumns'])->toHaveCount(1)
            ->and(fieldNamesIn($node))->toContain('lines.0.kind');
    });

    it('refuses table() with no columns', function (): void {
        itemsField()->table([])->toNode();
    })->throws(InvalidArgumentException::class, 'calls table() with no columns');

    it('refuses a column that is not a TableColumn', function (): void {
        itemsField()->table(['Item'])->toNode();
    })->throws(InvalidArgumentException::class, 'which takes TableColumn instances');

    it('resolves a closure column list at serialization', function (): void {
        $field = Repeater::make('lines')
            ->schema([TextInput::make('item')->label('Item')])
            ->table(fn (): array => [RepeaterTableColumn::make('Item')]);

        expect($field->toNode()['props']['tableColumns'])->toBe([['label' => 'Item']]);
    });

    it('minimises the column descriptor to the keys that were set', function (): void {
        $column = RepeaterTableColumn::make('Amount')
            ->alignment('end')
            ->verticalAlignment('center')
            ->width('8rem')
            ->wrapHeader()
            ->hiddenHeaderLabel();

        expect($column->toArray())->toBe([
            'label' => 'Amount',
            'alignment' => 'end',
            'verticalAlignment' => 'center',
            'width' => '8rem',
            'wrapHeader' => true,
            'hiddenHeaderLabel' => true,
        ])->and(RepeaterTableColumn::make('Item')->toArray())->toBe(['label' => 'Item']);
    });

    it('refuses a column whose label resolves empty', function (): void {
        RepeaterTableColumn::make(fn (): string => '')->toArray();
    })->throws(InvalidArgumentException::class, 'requires a label');
});

describe('repeater table column vertical alignment', function (): void {
    // v5.7.6 reads getVerticalAlignment() in exactly one place, on the cell (Repeater.php:2070),
    // where the header reads getAlignment()/getWidth() at :1966-67, so this is cell-only.
    it('carries each of the three cross-axis values on the wire', function (string $value): void {
        $column = RepeaterTableColumn::make('Notes')->verticalAlignment($value);

        expect($column->toArray())->toBe(['label' => 'Notes', 'verticalAlignment' => $value]);
    })->with(['center', 'end']);

    it('omits "start", which is what the cells already paint', function (): void {
        // The negative control for the two positives above: start is the wire
        // default because the renderer's cells carry align-top unconditionally,
        // so a column that names it explicitly must serialize identically to one
        // that says nothing at all.
        expect(RepeaterTableColumn::make('Notes')->verticalAlignment('start')->toArray())
            ->toBe(['label' => 'Notes'])
            ->toBe(RepeaterTableColumn::make('Notes')->toArray());
    });

    it('reaches the field node beside the alignment it does not replace', function (): void {
        $node = Repeater::make('lines')
            ->schema([TextInput::make('item')->label('Item'), Textarea::make('note')->label('Note')])
            ->table([
                RepeaterTableColumn::make('Item')->alignment('end'),
                RepeaterTableColumn::make('Note')->verticalAlignment('center'),
            ])
            ->toNode();

        // Both axes travel independently: the first column carries only the
        // horizontal key and the second only the vertical one, so neither
        // setter is quietly writing the other's slot.
        expect($node['props']['tableColumns'])->toBe([
            ['label' => 'Item', 'alignment' => 'end'],
            ['label' => 'Note', 'verticalAlignment' => 'center'],
        ]);
    });

    it('refuses a value outside the bounded vocabulary', function (): void {
        RepeaterTableColumn::make('Notes')->verticalAlignment('middle');
    })->throws(InvalidArgumentException::class, 'Unknown flex vertical alignment "middle"');

    it('refuses a value a closure resolves to outside the vocabulary', function (): void {
        // A Closure escapes the setter, so the guard has to run again at serialization. Without
        // this the renderer would receive a value with no class-table row.
        RepeaterTableColumn::make('Notes')->verticalAlignment(fn (): string => 'baseline')->toArray();
    })->throws(InvalidArgumentException::class, 'Unknown flex vertical alignment "baseline"');

    it('resolves a closure value and folds a resolved start onto the default', function (): void {
        expect(RepeaterTableColumn::make('Notes')->verticalAlignment(fn (): string => 'end')->toArray())
            ->toBe(['label' => 'Notes', 'verticalAlignment' => 'end'])
            ->and(RepeaterTableColumn::make('Notes')->verticalAlignment(fn (): string => 'start')->toArray())
            ->toBe(['label' => 'Notes']);
    });

    it('tolerates the two writing-direction aliases FlexVocabulary folds', function (): void {
        // A deliberate tolerance. This is FlexVocabulary's third consumer and it takes the concern
        // whole, aliases included, so Flex::verticalAlignment() and this method behave
        // identically. v5 is narrower here (VerticalAlignment::tryFrom('left') fails, and its
        // string branch then emits "left" as a raw CSS class), but one shared normaliser beats two
        // that disagree on two values nobody writes.
        expect(RepeaterTableColumn::make('Notes')->verticalAlignment('right')->toArray())
            ->toBe(['label' => 'Notes', 'verticalAlignment' => 'end'])
            ->and(RepeaterTableColumn::make('Notes')->verticalAlignment('left')->toArray())
            ->toBe(['label' => 'Notes']);
    });
});

describe('the item-container flags', function (): void {
    it('reorders by default, as v5 does, with the grip and no buttons', function (): void {
        $props = itemsField()->toNode()['props'];

        expect($props)->not->toHaveKey('reorderable')
            ->and($props)->not->toHaveKey('reorderableWithButtons')
            ->and($props)->not->toHaveKey('reorderableWithDragAndDrop')
            ->and($props['translations'])->toHaveKey('reorder')
            ->and($props['translations'])->not->toHaveKeys(['move_up', 'move_down']);
    });

    it('emits reorderable: false when turned off, with none of its chrome', function (): void {
        $props = itemsField()->reorderable(false)->toNode()['props'];

        expect($props['reorderable'])->toBeFalse()
            ->and($props['translations'])->not->toHaveKey('reorder');
    });

    it('adds the button pair beside the grip under reorderableWithButtons()', function (): void {
        $props = itemsField()->reorderableWithButtons()->toNode()['props'];

        expect($props['reorderableWithButtons'])->toBeTrue()
            ->and($props)->not->toHaveKey('reorderableWithDragAndDrop')
            ->and($props['translations'])->toHaveKeys(['reorder', 'move_up', 'move_down']);
    });

    it('drops the grip and its word under reorderableWithDragAndDrop(false), keeping the buttons', function (): void {
        $props = itemsField()->reorderableWithButtons()->reorderableWithDragAndDrop(false)->toNode()['props'];

        expect($props['reorderableWithDragAndDrop'])->toBeFalse()
            ->and($props['reorderableWithButtons'])->toBeTrue()
            ->and($props['translations'])->not->toHaveKey('reorder')
            ->and($props['translations'])->toHaveKeys(['move_up', 'move_down']);
    });

    it('refuses a reorder left with neither control, which v5 draws as nothing', function (): void {
        expect(fn (): array => itemsField()->reorderableWithDragAndDrop(false)->toNode())
            ->toThrow(InvalidArgumentException::class, 'no way to reorder');
    });

    it('follows a closure that leaves neither control on rather than refusing it', function (): void {
        $props = itemsField()->reorderableWithDragAndDrop(fn (): bool => false)->toNode()['props'];

        expect($props['reorderable'])->toBeFalse()
            ->and($props)->not->toHaveKey('reorderableWithDragAndDrop');
    });

    it('refuses the buttons beside a reorder that is plainly off', function (): void {
        expect(fn (): array => itemsField()->reorderable(false)->reorderableWithButtons()->toNode())
            ->toThrow(InvalidArgumentException::class, 'reorderableWithButtons()');
    });

    it('lets the buttons follow a reorder closure, the permission pattern, without refusing', function (): void {
        $off = itemsField()->reorderable(fn (): bool => false)->reorderableWithButtons()->toNode()['props'];
        $on = itemsField()->reorderable(fn (): bool => true)->reorderableWithButtons()->toNode()['props'];

        expect($off['reorderable'])->toBeFalse()
            ->and($off)->not->toHaveKey('reorderableWithButtons')
            ->and($on)->not->toHaveKey('reorderable')
            ->and($on['reorderableWithButtons'])->toBeTrue();
    });

    it('emits addable: false and drops the add control\'s chrome, literal or closure', function (): void {
        foreach ([false, fn (): bool => false] as $condition) {
            $props = itemsField()->addable($condition)->toNode()['props'];

            expect($props['addable'])->toBeFalse()
                ->and($props)->not->toHaveKey('addActionLabel');
        }

        expect(itemsField()->toNode()['props'])->not->toHaveKey('addable')
            ->and(itemsField()->toNode()['props'])->toHaveKey('addActionLabel');
    });

    it('refuses add chrome beside a plain addable(false)', function (string $lever, Closure $build): void {
        expect(fn (): array => $build(itemsField()->addable(false))->toNode())
            ->toThrow(InvalidArgumentException::class, $lever);
    })->with([
        'label' => ['addActionLabel()', fn (Repeater $field): Repeater => $field->addActionLabel('Add a line')],
        'alignment' => ['addActionAlignment()', fn (Repeater $field): Repeater => $field->addActionAlignment('center')],
        'duplicate' => ['cloneable()', fn (Repeater $field): Repeater => $field->cloneable()],
    ]);

    it('counts a duplicate as an add, so a closure turning adding off takes the duplicate too', function (): void {
        $off = itemsField()->addable(fn (): bool => false)->cloneable()->toNode()['props'];
        $on = itemsField()->addable(fn (): bool => true)->cloneable()->toNode()['props'];

        expect($off)->not->toHaveKey('cloneable')
            ->and($off['translations'])->not->toHaveKey('clone')
            ->and($on['cloneable'])->toBeTrue()
            ->and($on['translations'])->toHaveKey('clone');
    });

    it('emits deletable: false and drops the remove word', function (): void {
        $props = itemsField()->deletable(false)->toNode()['props'];

        expect($props['deletable'])->toBeFalse()
            ->and($props['translations'])->not->toHaveKey('remove')
            ->and(itemsField()->toNode()['props']['translations'])->toHaveKey('remove');
    });

    it('lets the default reorder yield to itemHeaders(false), and refuses a declared one', function (): void {
        expect(itemsField()->itemHeaders(false)->toNode()['props']['reorderable'])->toBeFalse();

        expect(fn (): array => itemsField()->itemHeaders(false)->reorderable()->toNode())
            ->toThrow(InvalidArgumentException::class, 'reorderable()');
        expect(fn (): array => itemsField()->itemHeaders(false)->reorderableWithButtons()->toNode())
            ->toThrow(InvalidArgumentException::class, 'reorderableWithButtons()');
    });

    it('keeps the default reorder in simple and table modes, whose controls need no header', function (): void {
        $simple = Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag'))->reorderableWithButtons()->toNode()['props'];
        $table = itemsField()->table([RepeaterTableColumn::make('Title')])->toNode()['props'];

        expect($simple)->not->toHaveKey('reorderable')
            ->and($simple['reorderableWithButtons'])->toBeTrue()
            ->and($table)->not->toHaveKey('reorderable')
            ->and($table['translations'])->toHaveKeys(['reorder', 'reorder_column', 'actions_column']);
    });

    it('drops the table\'s actions column word when no row control would fill it', function (): void {
        $props = itemsField()->table([RepeaterTableColumn::make('Title')])->deletable(false)->toNode()['props'];

        expect($props['translations'])->not->toHaveKey('actions_column');
    });

    it('offers no inset(), which v5.9.0 keeps only as a deprecated no-op', function (): void {
        expect(method_exists(Repeater::class, 'inset'))->toBeFalse()
            ->and(method_exists(Repeater::class, 'addable'))->toBeTrue();
    });
});

describe('the refusal policy after the review', function (): void {
    it('follows a closure on either side of a guard rather than refusing it', function (): void {
        $headerless = itemsField()->itemHeaders(fn (): bool => false)->reorderable()->cloneable()->collapsible()->toNode()['props'];

        expect($headerless['reorderable'])->toBeFalse()
            ->and($headerless)->not->toHaveKeys(['cloneable', 'collapsible'])
            ->and(itemsField()->itemHeaders(false)->reorderableWithButtons(fn (): bool => true)->toNode()['props']['reorderable'])->toBeFalse()
            ->and(itemsField()->addable(false)->cloneable(fn (): bool => false)->toNode()['props'])->not->toHaveKey('cloneable')
            ->and(itemsField()->reorderable(false)->reorderableWithButtons(fn (): bool => false)->toNode()['props']['reorderable'])->toBeFalse();
    });

    it('drops the remove word where no header draws the remove control', function (): void {
        expect(itemsField()->itemHeaders(false)->toNode()['props']['translations'])->not->toHaveKey('remove');
    });
});

describe('the re-review\'s closure residuals', function (): void {
    it('refuses a reorder with neither control only when every side is plain', function (): void {
        expect(itemsField()->reorderable(fn (): bool => true)->reorderableWithDragAndDrop(false)->toNode()['props']['reorderable'])->toBeFalse()
            ->and(itemsField()->itemHeaders(fn (): bool => true)->reorderableWithDragAndDrop(false)->toNode()['props']['reorderable'])->toBeFalse();

        expect(fn (): array => itemsField()->reorderable()->reorderableWithDragAndDrop(false)->toNode())
            ->toThrow(InvalidArgumentException::class, 'no way to reorder');
    });

    it('folds a mode-dead lever a closure turns on, and refuses a plain one', function (): void {
        $table = fn (): Repeater => itemsField()->table([RepeaterTableColumn::make('Title')]);

        expect($table()->collapsible(fn (): bool => true)->toNode()['props'])->not->toHaveKey('collapsible')
            ->and($table()->itemHeaders(fn (): bool => false)->toNode()['props'])->not->toHaveKey('itemHeaders')
            ->and($table()->truncateItemLabel(fn (): bool => false)->toNode()['props'])->not->toHaveKey('truncateLabel');

        expect(fn (): array => $table()->collapsible()->toNode())->toThrow(InvalidArgumentException::class, 'collapsible()');
    });
});

it('refuses a table reorder with neither control whatever an itemHeaders() closure says, headers being irrelevant there', function (): void {
    expect(fn (): array => itemsField()
        ->table([RepeaterTableColumn::make('Title')])
        ->itemHeaders(fn (): bool => true)
        ->reorderableWithDragAndDrop(false)
        ->toNode())->toThrow(InvalidArgumentException::class, 'no way to reorder');
});
