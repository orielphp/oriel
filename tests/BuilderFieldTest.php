<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * A Builder is a Repeater whose items are typed, built on ExpandsItemSchemas so it shares every
 * common mechanism (RepeaterTest.php) and differs in the one thing typing forces: a stored block
 * is `{type, data}` (v5's shape, Builder.php:182), so a block's fields sit one segment deeper, at
 * `content.0.data.text` rather than `items.0.title`. There is no `defaultItems()`: an unfilled
 * Builder starts with zero blocks, since no type is the obvious default, and it ships one template
 * per declared type so the client can add any without a round trip.
 */
function contentField(string $name = 'content'): Builder
{
    return Builder::make($name)->blocks([
        Block::make('heading')->schema([TextInput::make('text')]),
        Block::make('paragraph')->schema([Textarea::make('body')]),
    ]);
}

/** The item subtrees, unwrapped from their `builder-item` containers. */
function blockNodes(Builder $field): array
{
    return $field->toNode()['children'] ?? [];
}

/** Every declared block's blank template, in declaration order. */
function templateNodes(Builder $field): array
{
    return $field->toNode()['slots']['template'] ?? [];
}

/** Every field name in a node subtree, in document order. */
function fieldNamesInNode(array $node, array &$into = []): array
{
    if (isset($node['props']['name'])) {
        $into[] = $node['props']['name'];
    }

    foreach ($node['children'] ?? [] as $child) {
        fieldNamesInNode($child, $into);
    }

    foreach ($node['slots'] ?? [] as $region) {
        foreach ($region as $child) {
            fieldNamesInNode($child, $into);
        }
    }

    return $into;
}

describe('wire shape and minimisation (B1)', function (): void {
    it('has no children at all when unfilled, but still carries every declared template', function (): void {
        $node = contentField()->toNode();

        expect($node)->not->toHaveKey('children')
            ->and($node['slots']['template'])->toHaveCount(2);
    });

    it('emits no chrome props and exactly the seven default translation keys with no chrome opted in', function (): void {
        $node = contentField()->toNode();

        expect($node['props'])->not->toHaveKey('reorderable')
            ->and($node['props'])->not->toHaveKey('collapsible')
            ->and($node['props'])->not->toHaveKey('collapsed')
            ->and($node['props'])->not->toHaveKey('cloneable')
            ->and($node['props'])->not->toHaveKey('minItems')
            ->and($node['props'])->not->toHaveKey('maxItems')
            ->and($node['props']['translations'])->toHaveKeys([
                'remove', 'add_first', 'item_position', 'removed_item', 'picker_label', 'unknown_block', 'reorder',
            ])
            ->and($node['props']['translations'])->toHaveCount(7);
    });

    it('carries the reorder key by default and drops it under reorderable(false)', function (): void {
        expect(contentField()->reorderable()->toNode()['props']['translations'])->toHaveCount(7)->toHaveKey('reorder')
            ->and(contentField()->reorderable(false)->toNode()['props']['translations'])->toHaveCount(6)->not->toHaveKey('reorder');
    });

    it('adds only the clone key when cloneable is opted in', function (): void {
        $translations = contentField()->cloneable()->toNode()['props']['translations'];

        expect($translations)->toHaveCount(8)->toHaveKey('clone');
    });

    it('adds both the collapse and expand keys when collapsible is opted in', function (): void {
        $translations = contentField()->collapsible()->toNode()['props']['translations'];

        expect($translations)->toHaveCount(9)->toHaveKeys(['collapse', 'expand']);
    });

    it('makes collapsed imply collapsible, as v5 does', function (): void {
        expect(contentField()->collapsed()->toNode()['props']['collapsible'])->toBeTrue();
    });

    it('does not imply collapsible when collapsed(false) is asked for', function (): void {
        $props = contentField()->collapsed(false)->toNode()['props'];

        expect($props)->not->toHaveKey('collapsed')
            ->and($props)->not->toHaveKey('collapsible');
    });
});

describe('the per-block templates (B1)', function (): void {
    it('emits one template per declared block, in declaration order, each naming its own blockType', function (): void {
        $templates = templateNodes(contentField());

        expect($templates)->toHaveCount(2)
            ->and($templates[0]['props']['blockType'])->toBe('heading')
            ->and($templates[1]['props']['blockType'])->toBe('paragraph');
    });

    it('names a template field with the wildcard AND the data segment', function (): void {
        $templates = templateNodes(contentField());

        expect($templates[0]['children'][0]['props']['name'])->toBe('content.*.data.text')
            ->and($templates[1]['children'][0]['props']['name'])->toBe('content.*.data.body');
    });

    it('carries no default on a template field even when items were filled, because the template is blank', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill([
            'content' => [['type' => 'heading', 'data' => ['text' => 'Hi']]],
        ]);

        expect(templateNodes($field)[0]['children'][0]['props'])->not->toHaveKey('default');
    });

    it('reaches icon(), per-block maxItems(), and per-block columns(2) on the template', function (): void {
        $field = Builder::make('sections')->blocks([
            Block::make('hero')->icon('image')->maxItems(1)->columns(2)->schema([TextInput::make('headline')]),
        ]);

        $props = templateNodes($field)[0]['props'];

        expect($props['icon'])->toBe('image')
            ->and($props['maxItems'])->toBe(1)
            ->and($props['columns'])->toBe(2);
    });

    it('omits columns(1) as the wire default, matching how a block lays out like a repeater item', function (): void {
        $field = Builder::make('sections')->blocks([
            Block::make('hero')->columns(1)->schema([TextInput::make('headline')]),
        ]);

        expect(templateNodes($field)[0]['props'])->not->toHaveKey('columns');
    });

    it('derives a label from the block name via Str::headline when none was set', function (): void {
        $field = Builder::make('content')->blocks([
            Block::make('pull-quote')->schema([TextInput::make('quote')]),
        ]);

        expect(templateNodes($field)[0]['props']['label'])->toBe('Pull Quote');
    });

    it('lets an explicit label win over the derived one', function (): void {
        $field = Builder::make('content')->blocks([
            Block::make('pull-quote')->label('Quote Block')->schema([TextInput::make('quote')]),
        ]);

        expect(templateNodes($field)[0]['props']['label'])->toBe('Quote Block');
    });
});

describe('item naming at the deeper segment (B1)', function (): void {
    it('names each filled block field content.<index>.data.<field>, one extra segment past a repeater', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill([
            'content' => [
                ['type' => 'heading', 'data' => ['text' => 'Hi']],
                ['type' => 'paragraph', 'data' => ['body' => 'World']],
            ],
        ]);

        expect(fieldNamesInNode($field->toNode()))->toBe([
            'content',
            'content.0.data.text',
            'content.1.data.body',
            'content.*.data.text',
            'content.*.data.body',
        ]);
    });

    it('gives each field its own slice of that block data as its default, and a real value round-trips', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill([
            'content' => [['type' => 'heading', 'data' => ['text' => 'Welcome aboard']]],
        ]);

        expect(blockNodes($field)[0]['children'][0]['props']['default'])->toBe('Welcome aboard');
    });

    it('expands two blocks of the SAME type with distinct indices, proving the clone is per item not shared', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill([
            'content' => [
                ['type' => 'heading', 'data' => ['text' => 'First']],
                ['type' => 'heading', 'data' => ['text' => 'Second']],
            ],
        ]);

        $items = blockNodes($field);

        expect($items[0]['children'][0]['props']['name'])->toBe('content.0.data.text')
            ->and($items[0]['children'][0]['props']['default'])->toBe('First')
            ->and($items[1]['children'][0]['props']['name'])->toBe('content.1.data.text')
            ->and($items[1]['children'][0]['props']['default'])->toBe('Second');
    });

    it('serializes identically twice, rebuilt from the declared blocks rather than from the last call items', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill([
            'content' => [['type' => 'heading', 'data' => ['text' => 'Hi']]],
        ]);

        expect($field->toNode())->toBe($field->toNode());
    });
});

describe('the guards (B1)', function (): void {
    it('refuses serializing a builder with no blocks at all', function (): void {
        expect(fn (): array => Builder::make('content')->toNode())
            ->toThrow(InvalidArgumentException::class, 'requires blocks()');
    });

    it('refuses two blocks sharing a name, and names the duplicate', function (): void {
        expect(fn (): Builder => Builder::make('content')->blocks([
            Block::make('heading')->schema([TextInput::make('a')]),
            Block::make('heading')->schema([TextInput::make('b')]),
        ]))->toThrow(InvalidArgumentException::class, 'named [heading]');
    });

    it('refuses a non-Block component passed to blocks()', function (): void {
        expect(fn (): Builder => Builder::make('content')->blocks([TextInput::make('x')]))
            ->toThrow(InvalidArgumentException::class, 'takes Block instances');
    });

    it('refuses Block::make(null)', function (): void {
        expect(fn (): Block => Block::make(null))
            ->toThrow(InvalidArgumentException::class, 'non-empty name');
    });

    it('refuses Block::make(\'\')', function (): void {
        expect(fn (): Block => Block::make(''))
            ->toThrow(InvalidArgumentException::class, 'non-empty name');
    });

    it('refuses a block name carrying a dot', function (): void {
        expect(fn (): Block => Block::make('a.b'))
            ->toThrow(InvalidArgumentException::class, 'cannot carry a path segment');
    });

    it('refuses a field inside a block whose own name carries a path segment', function (): void {
        expect(fn (): array => Builder::make('content')->blocks([
            Block::make('heading')->schema([TextInput::make('a.b')]),
        ])->toNode())->toThrow(InvalidArgumentException::class, 'needs a plain name');
    });

    it('refuses maxItems below minItems', function (): void {
        expect(fn (): array => contentField()->minItems(3)->maxItems(2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'is below minItems');
    });

    it('refuses a Builder nested inside one of its own blocks', function (): void {
        $inner = Builder::make('inner')->blocks([Block::make('b')->schema([TextInput::make('x')])]);

        expect(fn (): Builder => Builder::make('outer')->blocks([
            Block::make('outer-block')->schema([$inner]),
        ]))->toThrow(InvalidArgumentException::class, 'cannot nest');
    });

    it('refuses a Repeater nested inside a Builder block', function (): void {
        $inner = Repeater::make('rows')->schema([TextInput::make('x')]);

        expect(fn (): Builder => Builder::make('outer')->blocks([
            Block::make('outer-block')->schema([$inner]),
        ]))->toThrow(InvalidArgumentException::class, 'cannot nest');
    });

    it('refuses a Builder nested inside a Repeater schema', function (): void {
        $inner = Builder::make('inner')->blocks([Block::make('b')->schema([TextInput::make('x')])]);

        expect(fn (): Repeater => Repeater::make('outer')->schema([$inner]))
            ->toThrow(InvalidArgumentException::class, 'cannot nest');
    });

    it('refuses a Builder buried inside a Grid inside a block, proving the guard walks the whole subtree', function (): void {
        $inner = Builder::make('inner')->blocks([Block::make('b')->schema([TextInput::make('x')])]);

        expect(fn (): Builder => Builder::make('outer')->blocks([
            Block::make('outer-block')->schema([Grid::make()->schema([$inner])]),
        ]))->toThrow(InvalidArgumentException::class, 'cannot nest');
    });
});

describe('tolerance for an unknown stored type (BD5)', function (): void {
    it('marks an unknown stored type unknown, keeps its original type and data verbatim, and produces no children', function (): void {
        $field = Builder::make('content')->blocks([Block::make('heading')->schema([TextInput::make('text')])]);

        Form::make('/p')->schema([$field])->fill([
            'content' => [
                ['type' => 'marquee', 'data' => ['speed' => 'fast', 'text' => 'Scrolling news from a plugin nobody installs any more']],
            ],
        ]);

        $item = blockNodes($field)[0];

        expect($item['props']['unknown'])->toBeTrue()
            ->and($item['props']['blockType'])->toBe('marquee')
            ->and($item['props']['itemData'])->toBe(['speed' => 'fast', 'text' => 'Scrolling news from a plugin nobody installs any more'])
            ->and($item)->not->toHaveKey('children');
    });

    it('still expands the surrounding known blocks normally beside an unknown one', function (): void {
        // Positive control: the previous test's "no children" assertion would pass if expansion
        // were simply broken, so this proves a known block beside the unknown one still expands
        // its fields.
        $field = Builder::make('content')->blocks([Block::make('heading')->schema([TextInput::make('text')])]);

        Form::make('/p')->schema([$field])->fill([
            'content' => [
                ['type' => 'heading', 'data' => ['text' => 'Still a heading']],
                ['type' => 'marquee', 'data' => ['speed' => 'fast']],
            ],
        ]);

        $items = blockNodes($field);

        expect($items[0]['props'])->not->toHaveKey('unknown')
            ->and($items[0]['children'][0]['props']['default'])->toBe('Still a heading')
            ->and($items[1]['props']['unknown'])->toBeTrue();
    });

    it('tolerates a row with a missing or non-string type instead of dropping it', function (): void {
        $field = Builder::make('content')->blocks([Block::make('heading')->schema([TextInput::make('text')])]);

        Form::make('/p')->schema([$field])->fill([
            'content' => [
                ['data' => ['text' => 'no type at all']],
                ['type' => 123, 'data' => ['text' => 'numeric type']],
            ],
        ]);

        $items = blockNodes($field);

        expect($items[0]['props']['unknown'])->toBeTrue()
            ->and($items[0]['props']['blockType'])->toBe('')
            ->and($items[1]['props']['unknown'])->toBeTrue()
            ->and($items[1]['props']['blockType'])->toBe('');
    });

    it('ignores a non-list record value entirely, the fill tolerance contract', function (): void {
        $field = contentField();
        Form::make('/p')->schema([$field])->fill(['content' => 'nonsense']);

        expect($field->toNode())->not->toHaveKey('children');
    });
});

class BuilderProbeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'array'],
            'content.*.type' => ['required', 'string', Rule::in(['heading', 'paragraph', 'quote'])],
            'content.*' => Rule::forEach(static function (mixed $value): array {
                $type = is_array($value) ? ($value['type'] ?? null) : null;

                return match ($type) {
                    'heading' => ['data.text' => ['required', 'string'], 'data.level' => ['required', 'integer', 'between:2,6']],
                    'paragraph' => ['data.body' => ['required', 'string']],
                    'quote' => ['data.quote' => ['required', 'string']],
                    default => [],
                };
            }),
        ];
    }
}

beforeEach(function (): void {
    Route::middleware(['web', HandlePrecognitiveRequests::class])
        ->post('/builder-probe', fn (BuilderProbeRequest $request) => response()->noContent())
        ->name('builder-probe');
});

/**
 * The routing design rests on Rule::forEach resolving each item's rules from that item's own
 * discriminator, so this is pinned against a real request rather than reasoned about.
 */
describe('the error keys a real request produces, per block type (Rule::forEach)', function (): void {
    it('produces exactly the key content.1.data.body for an invalid paragraph at index 1', function (): void {
        $response = test()->postJson('/builder-probe', [
            'content' => [
                ['type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => 2]],
                ['type' => 'paragraph', 'data' => []],
            ],
        ]);

        $response->assertStatus(422);

        expect(array_keys($response->json('errors')))->toBe(['content.1.data.body']);
    });

    it('never leaks rules across types: the right item OF THE RIGHT TYPE reports its own failure only', function (): void {
        // A heading missing `text` and a paragraph missing `body`, in the same
        // request. If Rule::forEach resolved rules by POSITION rather than by
        // each item's own `type`, this would report `data.body` on the heading
        // or `data.text` on the paragraph. It never does either.
        $response = test()->postJson('/builder-probe', [
            'content' => [
                ['type' => 'heading', 'data' => ['level' => 2]],
                ['type' => 'paragraph', 'data' => []],
            ],
        ]);

        $response->assertStatus(422);

        $errors = $response->json('errors');

        expect(array_keys($errors))->toBe(['content.0.data.text', 'content.1.data.body'])
            ->and($errors)->not->toHaveKey('content.0.data.body')
            ->and($errors)->not->toHaveKey('content.1.data.text');
    });

    it('orders the error bag ITEM-major, unlike the repeater flat wildcard rules which are RULE-major', function (): void {
        // Measured on Laravel 13.20.0. Rule::forEach runs each submitted item's own rule set to
        // completion before the next item, so both of item 0's failures land before item 1's.
        // RepeaterTest.php pins the opposite order for a flat wildcard rule (`items.*.title`):
        // Laravel walks the rule list there and expands each wildcard across every item, so every
        // title failure precedes any qty failure. A renderer assuming one ordering for the other
        // field type would attach an error to the wrong row.
        $response = test()->postJson('/builder-probe', [
            'content' => [
                ['type' => 'heading', 'data' => []],
                ['type' => 'paragraph', 'data' => []],
            ],
        ]);

        $response->assertStatus(422);

        expect(array_keys($response->json('errors')))
            ->toBe(['content.0.data.text', 'content.0.data.level', 'content.1.data.body']);
    });

    it('fails an unknown stored type only on content.N.type via the in: rule, with no data.* errors', function (): void {
        $response = test()->postJson('/builder-probe', [
            'content' => [
                ['type' => 'marquee', 'data' => ['speed' => 'fast']],
            ],
        ]);

        $response->assertStatus(422);

        expect(array_keys($response->json('errors')))->toBe(['content.0.type']);
    });

    it('reports an array-level failure under content alone', function (): void {
        $response = test()->postJson('/builder-probe', ['unrelated' => 'fine']);

        $response->assertStatus(422);

        expect(array_keys($response->json('errors')))->toBe(['content']);
    });

    it('documents a trap: sometimes(\'content.*.data.text\', ..., $callback) cannot condition on type for this shape', function (): void {
        // Measured on Laravel 13.20.0 (Validator.php:1323-1360): the sometimes() callback gets two
        // arguments, the whole payload and, per matched wildcard rule key,
        // dataForSometimesIteration(), which strips the last path segment before data_get(). For
        // `content.*.data.text` that resolves `content.0.data`, not `content.0`, and `type` sits
        // beside `data`, so a condition written as `($item['type'] ?? null) === 'heading'` never
        // fires. An author reaching for sometimes() as a per-type shortcut instead of
        // Rule::forEach would ship a rule that silently never runs.
        $observed = [];

        $validator = Validator::make(
            ['content' => [['type' => 'heading', 'data' => ['text' => '']]]],
            ['content' => ['array']],
        );

        $validator->sometimes('content.*.data.text', ['required'], function (mixed $payload, mixed $item) use (&$observed): bool {
            $observed[] = $item;

            return ($item['type'] ?? null) === 'heading';
        });

        $validator->fails(); // Forces evaluation; sometimes() rules are lazy until this runs.

        expect($observed)->not->toBeEmpty();

        foreach ($observed as $item) {
            expect($item)->toBeInstanceOf(Fluent::class)
                ->and($item->toArray())->not->toHaveKey('type');
        }

        // The condition never fired, so the required rule was never applied,
        // even though `data.text` is empty on a `heading` row.
        expect($validator->errors()->keys())->toBe([]);
    });
});

describe('the block picker levers (ADR-0063 V2)', function (): void {
    it('emits neither picker prop until one is declared', function (): void {
        $props = contentField()->toNode()['props'];

        expect($props)->not->toHaveKey('blockPickerColumns')
            ->and($props)->not->toHaveKey('blockPickerWidth');
    });

    it('carries a bare column count through, with the width derived from it, and defaults the argument to 2 as v5 does', function (): void {
        $props = contentField()->blockPickerColumns()->toNode()['props'];

        expect($props['blockPickerColumns'])->toBe(2)
            ->and($props['blockPickerWidth'])->toBe('md');
    });

    it('carries a breakpoint-keyed count and derives the width from the LARGEST declared count', function (): void {
        $props = contentField()->blockPickerColumns(['default' => 2, 'lg' => 3])->toNode()['props'];

        expect($props['blockPickerColumns'])->toBe(['default' => 2, 'lg' => 3])
            ->and($props['blockPickerWidth'])->toBe('2xl');
    });

    it('derives exactly the v5 table, and nothing outside it', function (): void {
        // Builder.php:1192-1214 at v5.7.6: 2 to md, 3 to 2xl, 4 to 4xl,
        // 5 to 6xl, 6 to 7xl, anything else to no width at all.
        $widthFor = fn (int $count): mixed => contentField()->blockPickerColumns($count)
            ->toNode()['props']['blockPickerWidth'] ?? null;

        expect($widthFor(2))->toBe('md')
            ->and($widthFor(3))->toBe('2xl')
            ->and($widthFor(4))->toBe('4xl')
            ->and($widthFor(5))->toBe('6xl')
            ->and($widthFor(6))->toBe('7xl')
            ->and($widthFor(1))->toBeNull()
            ->and($widthFor(7))->toBeNull();
    });

    it('lets a declared width win over the derivation', function (): void {
        $props = contentField()
            ->blockPickerColumns(3)
            ->blockPickerWidth(Width::Small)
            ->toNode()['props'];

        expect($props['blockPickerWidth'])->toBe('sm');
    });

    it('accepts a width with no columns, widening the single-column menu', function (): void {
        $props = contentField()->blockPickerWidth(Width::Large)->toNode()['props'];

        expect($props['blockPickerWidth'])->toBe('lg')
            ->and($props)->not->toHaveKey('blockPickerColumns');
    });

    it('refuses a column count outside the bounded vocabulary at the call site', function (): void {
        expect(fn (): Builder => contentField()->blockPickerColumns(0))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn (): Builder => contentField()->blockPickerColumns(13))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn (): Builder => contentField()->blockPickerColumns(['huge' => 2]))
            ->toThrow(InvalidArgumentException::class);
    });
});

// v5.9.0's block picker search. The flag and a non-zero debounce travel as props, and the two words
// ride the translations block only when there is a search box to say them.
describe('the block picker search', function (): void {
    it('carries the flag and the two localized words, and nothing while it is off', function () {
        $on = contentField()->searchable()->toNode()['props'];
        $off = contentField()->toNode()['props'];

        expect($on['searchable'])->toBeTrue()
            ->and($on)->not->toHaveKey('searchDebounce')
            ->and($on['translations']['search_prompt'])->toBe('Search blocks')
            ->and($on['translations']['no_search_results'])->toBe('No blocks match your search.')
            ->and($off)->not->toHaveKey('searchable')
            ->and($off['translations'])->not->toHaveKeys(['search_prompt', 'no_search_results'])
            ->and(contentField()->searchable(false)->toNode()['props'])->not->toHaveKey('searchable')
            ->and(contentField()->searchable(fn (): bool => true)->toNode()['props']['searchable'])->toBeTrue();
    });

    it('replaces either word in place, from a string or a closure', function () {
        $translations = contentField()
            ->searchable()
            ->searchPrompt('Find a block')
            ->noSearchResultsMessage(fn (): string => 'Nothing here')
            ->toNode()['props']['translations'];

        expect($translations['search_prompt'])->toBe('Find a block')
            ->and($translations['no_search_results'])->toBe('Nothing here');
    });

    it('carries a debounce only off v5\'s default of none', function () {
        expect(contentField()->searchable()->searchDebounce(300)->toNode()['props']['searchDebounce'])->toBe(300)
            ->and(contentField()->searchable()->searchDebounce(0)->toNode()['props'])->not->toHaveKey('searchDebounce')
            ->and(contentField()->searchable()->searchDebounce(fn (): int => 150)->toNode()['props']['searchDebounce'])->toBe(150);
    });

    it('refuses a search lever on a picker with no search box', function () {
        expect(fn () => contentField()->searchPrompt('Find a block')->toNode())
            ->toThrow(InvalidArgumentException::class, "Builder::make('content') declares searchPrompt() without searchable()")
            ->and(fn () => contentField()->noSearchResultsMessage('Nothing')->searchDebounce(200)->toNode())
            ->toThrow(InvalidArgumentException::class, 'declares noSearchResultsMessage() and searchDebounce() without searchable()')
            ->and(fn () => contentField()->searchable(false)->searchDebounce(200)->toNode())
            ->toThrow(InvalidArgumentException::class, 'searchDebounce() without searchable()')
            // Positive control: a zero debounce is v5's default, so it asks for nothing.
            ->and(contentField()->searchDebounce(0)->toNode()['props'])->not->toHaveKey('searchDebounce');
    });
});

describe('the item-container flags', function (): void {
    it('shares the Repeater\'s reorder pair and delete flag', function (): void {
        $props = contentField()->reorderableWithButtons()->reorderableWithDragAndDrop(false)->deletable(false)->toNode()['props'];

        expect($props['reorderableWithButtons'])->toBeTrue()
            ->and($props['reorderableWithDragAndDrop'])->toBeFalse()
            ->and($props['deletable'])->toBeFalse()
            ->and($props['translations'])->toHaveKeys(['move_up', 'move_down'])
            ->and($props['translations'])->not->toHaveKeys(['reorder', 'remove']);
    });

    it('drops the whole picker\'s chrome under addable(false), add-between and search included', function (): void {
        $props = contentField()
            ->addable(fn (): bool => false)
            ->addBetweenAction()
            ->searchable()
            ->blockPickerColumns(2)
            ->toNode()['props'];

        expect($props['addable'])->toBeFalse()
            ->and($props)->not->toHaveKeys(['addActionLabel', 'addBetween', 'searchable', 'blockPickerColumns', 'blockPickerWidth'])
            ->and($props['translations'])->not->toHaveKeys(['picker_label', 'add_between', 'search_prompt', 'no_search_results']);
    });

    it('refuses picker levers beside a plain addable(false)', function (string $lever, Closure $build): void {
        expect(fn (): array => $build(contentField()->addable(false))->toNode())
            ->toThrow(InvalidArgumentException::class, $lever);
    })->with([
        'add between' => ['addBetweenAction()', fn (Builder $field): Builder => $field->addBetweenAction()],
        'search' => ['searchable()', fn (Builder $field): Builder => $field->searchable()],
        'columns' => ['blockPickerColumns()', fn (Builder $field): Builder => $field->blockPickerColumns(3)],
        'width' => ['blockPickerWidth()', fn (Builder $field): Builder => $field->blockPickerWidth(Width::Large)],
        'duplicate' => ['cloneable()', fn (Builder $field): Builder => $field->cloneable()],
    ]);

    it('emits blockIcons only when asked for', function (): void {
        $iconic = Builder::make('content')->blocks([
            Block::make('heading')->icon('type')->schema([TextInput::make('text')]),
            Block::make('paragraph')->schema([Textarea::make('body')]),
        ]);

        expect($iconic->blockIcons()->toNode()['props']['blockIcons'])->toBeTrue()
            ->and(contentField()->toNode()['props'])->not->toHaveKey('blockIcons');
    });

    it('refuses blockIcons() when no block declares an icon, since it would draw nothing', function (): void {
        expect(fn (): array => contentField()->blockIcons()->toNode())
            ->toThrow(InvalidArgumentException::class, 'blockIcons()');
    });

    it('refuses blockIcons() beside blockHeaders(false), the icon being drawn in the header', function (): void {
        expect(fn (): array => Builder::make('content')->blocks([
            Block::make('heading')->icon('type')->schema([TextInput::make('text')]),
        ])->blockHeaders(false)->reorderable(false)->blockIcons()->toNode())
            ->toThrow(InvalidArgumentException::class, 'blockIcons()');
    });

    it('offers no inset(), which v5.9.0 keeps only as a deprecated no-op', function (): void {
        expect(method_exists(Builder::class, 'inset'))->toBeFalse()
            ->and(method_exists(Builder::class, 'blockIcons'))->toBeTrue();
    });
});

describe('the refusal policy after the review', function (): void {
    it('follows a blockIcons() closure rather than refusing it', function (): void {
        expect(contentField()->blockIcons(fn (): bool => true)->toNode()['props'])->not->toHaveKey('blockIcons')
            ->and(Builder::make('content')->blocks([
                Block::make('heading')->icon('type')->schema([TextInput::make('text')]),
            ])->blockHeaders(false)->reorderable(false)->blockIcons(fn (): bool => true)->toNode()['props'])->not->toHaveKey('blockIcons')
            ->and(contentField()->addable(false)->searchable(fn (): bool => false)->toNode()['props'])->not->toHaveKey('searchable');
    });
});

it('drops a search lever a searchable() closure leaves without a box, and refuses one beside no searchable() at all', function (): void {
    $props = contentField()->searchable(fn (): bool => false)->searchPrompt('Find')->searchDebounce(200)->toNode()['props'];

    expect($props)->not->toHaveKeys(['searchable', 'searchDebounce'])
        ->and($props['translations'])->not->toHaveKey('search_prompt');

    expect(fn (): array => contentField()->searchPrompt('Find')->toNode())->toThrow(InvalidArgumentException::class, 'searchPrompt()');
});
