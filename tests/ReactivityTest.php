<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;
use Oriel\Oriel\Testing\SchemaAssertions;

/**
 * Field conditionality and reactive state.
 *
 * Every visibility assertion here ships beside its positive control: "the field is absent" passes
 * just as happily when the field is merely broken, so each one is paired with the state that
 * should produce it.
 */

/**
 * @param  array<string, mixed>  $state
 * @return array<string, mixed>
 */
function reactiveNode(Form $form, array $state = [], ?string $updated = null): array
{
    return $form->reactive('/re-evaluate')->state(FormState::make($state, $updated))->toNode();
}

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function fieldNamed(array $node, string $name): ?array
{
    if (($node['props']['name'] ?? null) === $name) {
        return $node;
    }

    foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? []) ?: [[]])] as $child) {
        $found = fieldNamed($child, $name);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

function conditionalForm(): Form
{
    return Form::make('/store')->schema([
        Select::make('type')->options(['individual' => 'Individual', 'company' => 'Company'])->live(),
        TextInput::make('company_name')->visible(fn (Get $get): bool => $get('type') === 'company'),
        // The other side of the same condition, so a mutation that forces one
        // answer is distinguishable from one that forces the other.
        TextInput::make('national_id')->visible(fn (Get $get): bool => $get('type') === 'individual'),
    ]);
}

// $get, and the pair of controls that makes the omission meaningful.

it('reveals the field the state selects and omits the other one', function () {
    expect(SchemaAssertions::schemaComponentNames(reactiveNode(conditionalForm(), ['type' => 'company'])))
        ->toBe(['type', 'company_name']);
});

it('reveals the opposite field for the opposite state', function () {
    expect(SchemaAssertions::schemaComponentNames(reactiveNode(conditionalForm(), ['type' => 'individual'])))
        ->toBe(['type', 'national_id']);
});

it('omits both when the state selects neither', function () {
    expect(SchemaAssertions::schemaComponentNames(reactiveNode(conditionalForm(), ['type' => null])))->toBe(['type']);
});

it('seeds the state from literal defaults so the first render is already correct', function () {
    // No state posted at all: the seed is the fields' own defaults, which on an
    // edit screen is the record, because fill() has written it by then.
    $form = Form::make('/store')->schema([
        Select::make('type')->options(['individual' => 'I', 'company' => 'C'])->default('company')->live(),
        TextInput::make('company_name')->visible(fn (Get $get): bool => $get('type') === 'company'),
    ])->reactive('/re-evaluate');

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->toBe(['type', 'company_name']);
});

it('reads a value fill() wrote, so an edit screen opens on the right branch', function () {
    $form = Form::make('/store')
        ->schema([
            Select::make('type')->options(['individual' => 'I', 'company' => 'C'])->live(),
            TextInput::make('company_name')->visible(fn (Get $get): bool => $get('type') === 'company'),
        ])
        ->fill(['type' => 'company'])
        ->reactive('/re-evaluate');

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->toBe(['type', 'company_name']);
});

it('lets a condition read a field another condition has hidden, as v5 does', function () {
    // v5's Get resolves paths withHidden: true, so a hidden field's value is
    // still readable. The chain here only works if that holds.
    $form = Form::make('/store')->schema([
        Select::make('type')->options(['company' => 'C'])->live(),
        TextInput::make('vat')->default('GB1')->visible(fn (Get $get): bool => $get('type') === 'company'),
        TextInput::make('vat_note')->visible(fn (Get $get): bool => $get('vat') !== null),
    ]);

    expect(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['type' => 'individual', 'vat' => 'GB1'])))
        ->toBe(['type', 'vat_note']);
});

it('re-evaluates disabled() against the posted state', function () {
    $form = Form::make('/store')->schema([
        Select::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])->live(),
        TextInput::make('seats')->disabled(fn (Get $get): bool => $get('plan') === 'free'),
    ]);

    expect(fieldNamed(reactiveNode($form, ['plan' => 'free']), 'seats')['props']['disabled'])->toBeTrue();
});

it('omits disabled entirely when the same closure resolves false', function () {
    $form = Form::make('/store')->schema([
        Select::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])->live(),
        TextInput::make('seats')->disabled(fn (Get $get): bool => $get('plan') === 'free'),
    ]);

    expect(fieldNamed(reactiveNode($form, ['plan' => 'pro']), 'seats')['props'])
        ->not->toHaveKey('disabled');
});

it('fires the updated field hooks and nothing else', function () {
    $fired = [];

    $form = Form::make('/store')->schema([
        TextInput::make('a')->live()->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'a';
        }),
        TextInput::make('b')->live()->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'b';
        }),
    ]);

    reactiveNode($form, ['a' => 'x', 'b' => 'y'], 'a');

    expect($fired)->toBe(['a']);
});

it('fires no hook at all on an ordinary render', function () {
    $fired = false;

    $form = Form::make('/store')->schema([
        TextInput::make('a')->live()->afterStateUpdated(function () use (&$fired): void {
            $fired = true;
        }),
    ]);

    reactiveNode($form, ['a' => 'x']);

    expect($fired)->toBeFalse();
});

it('injects state, old, get and operation into the hook', function () {
    $seen = [];

    $form = Form::make('/store')
        ->operation(Operation::Edit)
        ->schema([
            TextInput::make('slug')->default('was')->live()->afterStateUpdated(
                function (mixed $state, mixed $old, Get $get, ?string $operation) use (&$seen): void {
                    $seen = ['state' => $state, 'old' => $old, 'sibling' => $get('other'), 'operation' => $operation];
                }
            ),
            TextInput::make('other')->default('sib'),
        ]);

    reactiveNode($form, ['slug' => 'now', 'other' => 'sib'], 'slug');

    expect($seen)->toBe(['state' => 'now', 'old' => 'was', 'sibling' => 'sib', 'operation' => 'edit']);
});

it('appends hooks rather than replacing them, and null clears them', function () {
    $fired = [];

    $field = TextInput::make('a')->live()
        ->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'first';
        })
        ->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'second';
        });

    reactiveNode(Form::make('/store')->schema([$field]), ['a' => 'x'], 'a');

    expect($fired)->toBe(['first', 'second']);

    $fired = [];
    $field->afterStateUpdated(null);

    reactiveNode(Form::make('/store')->schema([$field]), ['a' => 'y'], 'a');

    expect($fired)->toBe([]);
});

it('serializes what $set wrote', function () {
    $form = Form::make('/store')->schema([
        Select::make('country')->options(['gb' => 'GB', 'fr' => 'FR'])->live()
            ->afterStateUpdated(fn (Set $set, Get $get) => $set('currency', $get('country') === 'gb' ? 'GBP' : 'EUR')),
        TextInput::make('currency'),
    ]);

    expect(fieldNamed(reactiveNode($form, ['country' => 'gb', 'currency' => ''], 'country'), 'currency')['props']['default'])
        ->toBe('GBP');
});

it('serializes a null $set as no default, over a value the form already held', function () {
    $form = Form::make('/store')->schema([
        Select::make('kind')->options(['a' => 'A', 'b' => 'B'])->live()
            ->afterStateUpdated(fn (Set $set) => $set('record', null)),
        Select::make('record')->options([1 => 'One', 2 => 'Two']),
        Select::make('other')->options([1 => 'One', 2 => 'Two']),
    ]);

    $node = reactiveNode($form, ['kind' => 'b', 'record' => 1, 'other' => 2], 'kind');

    expect(fieldNamed($node, 'record')['props'])->not->toHaveKey('default')
        ->and($node['props']['reactiveWrites'])->toBe(['record'])
        ->and(fieldNamed($node, 'other')['props']['default'])->toBe(2);
});

it('lets $set drive another field visibility in the same pass', function () {
    $form = Form::make('/store')->schema([
        TextInput::make('trigger')->live()->afterStateUpdated(fn (Set $set) => $set('flag', 'on')),
        TextInput::make('revealed')->visible(fn (Get $get): bool => $get('flag') === 'on'),
    ]);

    expect(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['trigger' => 'x', 'flag' => ''], 'trigger')))
        ->toContain('revealed');
});

it('does not cascade hooks through $set by default', function () {
    $fired = [];

    $form = Form::make('/store')->schema([
        TextInput::make('a')->live()->afterStateUpdated(fn (Set $set) => $set('b', 'written')),
        TextInput::make('b')->live()->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'b';
        }),
    ]);

    reactiveNode($form, ['a' => 'x', 'b' => ''], 'a');

    expect($fired)->toBe([]);
});

it('cascades when the author opts in', function () {
    $fired = [];

    $form = Form::make('/store')->schema([
        TextInput::make('a')->live()->afterStateUpdated(fn (Set $set) => $set('b', 'written', shouldCallUpdatedHooks: true)),
        TextInput::make('b')->live()->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'b';
        }),
    ]);

    reactiveNode($form, ['a' => 'x', 'b' => ''], 'a');

    expect($fired)->toBe(['b']);
});

it('converges when two opted-in hooks set each other', function () {
    $calls = 0;

    $form = Form::make('/store')->schema([
        TextInput::make('a')->live()->afterStateUpdated(function (Set $set) use (&$calls): void {
            $calls++;
            $set('b', 'from-a', shouldCallUpdatedHooks: true);
        }),
        TextInput::make('b')->live()->afterStateUpdated(function (Set $set) use (&$calls): void {
            $calls++;
            $set('a', 'from-b', shouldCallUpdatedHooks: true);
        }),
    ]);

    reactiveNode($form, ['a' => '', 'b' => ''], 'a');

    // Bounded rather than merely "did not hang": each hook runs once per distinct
    // state, so a mutual cascade terminates in a handful of calls.
    expect($calls)->toBeGreaterThan(1)->toBeLessThan(10);
});

it('resolves a condition inside a repeater item against that item own row', function () {
    // `$get('kind')` inside an item means that item's kind, because a path is relative to the
    // calling component's container exactly as v5's is. The author cannot write the row index,
    // so nothing else would do.
    $form = Form::make('/store')
        ->schema([
            Repeater::make('items')->schema([
                Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
                TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind') === 'hours'),
            ]),
        ])
        ->fill(['items' => [['kind' => 'hours'], ['kind' => 'fixed']]]);

    $names = SchemaAssertions::schemaComponentNames(reactiveNode($form, [
        'items.0.kind' => 'hours',
        'items.1.kind' => 'fixed',
    ]));

    // Row 0 charges by the hour and shows its rate; row 1 does not. Each row is the
    // other's positive control, so a condition stuck on one answer fails this.
    expect($names)->toContain('items.0.rate')
        ->and($names)->not->toContain('items.1.rate');
});

it('reads an absolute path from inside an item when asked', function () {
    $form = Form::make('/store')
        ->schema([
            Select::make('mode')->options(['all' => 'All'])->live(),
            Repeater::make('items')->schema([
                TextInput::make('note')->visible(fn (Get $get): bool => $get('mode', isAbsolute: true) === 'all'),
            ]),
        ])
        ->fill(['items' => [['note' => 'x']]]);

    expect(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['mode' => 'all', 'items.0.note' => 'x'])))
        ->toContain('items.0.note')
        ->and(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['mode' => 'none', 'items.0.note' => 'x'])))
        ->not->toContain('items.0.note');
});

it('reads a value outside the row with v5\'s leading slash and parent segments', function (string $path) {
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Select::make('mode')->options(['all' => 'All', 'none' => 'None'])->live(),
            Repeater::make('items')->schema([
                TextInput::make('note')->visible(fn (Get $get): bool => $get($path) === 'all'),
            ]),
        ])
        ->fill(['items' => [['note' => 'x']]]);

    expect(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['mode' => 'all', 'items.0.note' => 'x'])))
        ->toContain('items.0.note')
        ->and(SchemaAssertions::schemaComponentNames(reactiveNode($form, ['mode' => 'none', 'items.0.note' => 'x'])))
        ->not->toContain('items.0.note');
})->with(['/mode', '../../mode']);

it('resolves a path the way v5 resolves it, from the calling container', function (string $prefix, string $path, string $resolved) {
    expect(StatePath::resolve($prefix, $path, false))->toBe($resolved);
})->with([
    'bare in a row' => ['lines.2', 'kind', 'lines.2.kind'],
    'leading slash' => ['lines.2', '/total', 'total'],
    'one level up' => ['lines.2', '../count', 'lines.count'],
    'two levels up' => ['lines.2', '../../total', 'total'],
    'past the root' => ['lines.2', '../../../total', 'total'],
    'the container itself' => ['lines.2', '../', 'lines'],
    'empty stays empty' => ['lines.2', '', ''],
    'top level' => ['', '../total', 'total'],
]);

it('hides a conditional field in the blank template, since a new row has chosen nothing', function () {
    $form = Form::make('/store')->schema([
        Repeater::make('items')->schema([
            Select::make('kind')->options(['hours' => 'Hours'])->live(),
            TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind') === 'hours'),
        ]),
    ]);

    // The template's own prefix is `items.*`, which holds no state, so the
    // conditional field is absent from the blank row a reader adds. That is the
    // right answer rather than an accident of the wildcard: a new row has chosen
    // nothing yet, and the next re-evaluation reveals the field once it has.
    expect(SchemaAssertions::schemaComponentNames(reactiveNode($form)))->not->toContain('items.*.rate');
});

it('routes a $set cascade on an item path to the template field that declares it', function () {
    $fired = false;

    $form = Form::make('/store')->schema([
        // The trigger is top level, so its prefix is empty and this path is
        // absolute either way.
        TextInput::make('trigger')->live()->afterStateUpdated(
            fn (Set $set) => $set('items.2.detail', 'x', shouldCallUpdatedHooks: true)
        ),
        Repeater::make('items')->schema([
            TextInput::make('detail')->live()->afterStateUpdated(function () use (&$fired): void {
                $fired = true;
            }),
        ]),
    ]);

    reactiveNode($form, ['trigger' => 'y'], 'trigger');

    expect($fired)->toBeTrue();
});

it('bubbles a $set cascade on an item path to its repeater\'s hooks after the item field\'s, as v5\'s callAfterStateUpdated() does', function () {
    $fired = [];

    $form = Form::make('/store')->schema([
        TextInput::make('trigger')->live()->afterStateUpdated(
            fn (Set $set) => $set('items.0.detail', 'x', shouldCallUpdatedHooks: true)
        ),
        Repeater::make('items')->schema([
            TextInput::make('detail')->afterStateUpdated(function () use (&$fired): void {
                $fired[] = 'detail';
            }),
        ])->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'items';
        }),
        TextInput::make('plain')->afterStateUpdated(function () use (&$fired): void {
            $fired[] = 'plain';
        }),
    ]);

    reactiveNode($form, ['trigger' => 'y', 'items' => [['detail' => '']]], 'trigger');

    expect($fired)->toBe(['detail', 'items']);
});

it('emits live per keystroke for a bare live(), matching v5', function () {
    expect(TextInput::make('a')->live()->toNode()['props'])
        ->toBe(['name' => 'a', 'label' => 'A', 'live' => true]);
});

it('emits liveOnBlur for live(onBlur: true)', function () {
    expect(TextInput::make('a')->live(onBlur: true)->toNode()['props'])
        ->toBe(['name' => 'a', 'label' => 'A', 'live' => true, 'liveOnBlur' => true]);
});

it('emits liveDebounce for live(debounce:), in both accepted spellings', function () {
    expect(TextInput::make('a')->live(debounce: 500)->toNode()['props']['liveDebounce'])->toBe(500)
        ->and(TextInput::make('b')->live(debounce: '750ms')->toNode()['props']['liveDebounce'])->toBe('750ms');
});

it('refuses onBlur and debounce together rather than letting one go inert', function () {
    expect(fn () => TextInput::make('a')->live(onBlur: true, debounce: 500))
        ->toThrow(InvalidArgumentException::class, 'either debounced or committed on blur');
});

it('refuses a debounce that is neither a number nor a duration', function () {
    expect(fn () => TextInput::make('a')->live(debounce: 'soon'))
        ->toThrow(InvalidArgumentException::class, 'number of milliseconds');
});

it('drops the live modifiers when the condition resolves false', function () {
    expect(TextInput::make('a')->live(onBlur: true, condition: false)->toNode()['props'])
        ->toBe(['name' => 'a', 'label' => 'A']);
});

it('accepts a closure live condition', function () {
    expect(TextInput::make('a')->live(condition: fn (): bool => true)->toNode()['props']['live'])->toBeTrue();
});

it('shows and hides by operation', function () {
    $build = fn (Operation $operation): array => SchemaAssertions::schemaComponentNames(
        Form::make('/store')->operation($operation)->schema([
            TextInput::make('password')->visibleOn(Operation::Create),
            TextInput::make('slug')->hiddenOn(Operation::Create),
        ])->toNode()
    );

    expect($build(Operation::Create))->toBe(['password'])
        ->and($build(Operation::Edit))->toBe(['slug']);
});

it('accepts a string, an enum, and a mixed list', function () {
    $names = SchemaAssertions::schemaComponentNames(
        Form::make('/store')->operation('view')->schema([
            TextInput::make('a')->visibleOn('view'),
            TextInput::make('b')->visibleOn([Operation::Edit, 'view']),
            TextInput::make('c')->visibleOn([Operation::Create, 'edit']),
        ])->toNode()
    );

    expect($names)->toBe(['a', 'b']);
});

it('disables by operation', function () {
    $props = fn (Operation $operation): array => fieldNamed(
        Form::make('/store')->operation($operation)->schema([
            TextInput::make('email')->disabledOn(Operation::Edit),
        ])->toNode(),
        'email',
    )['props'];

    expect($props(Operation::Edit))->toHaveKey('disabled')
        ->and($props(Operation::Create))->not->toHaveKey('disabled');
});

it('refuses an unknown operation by name', function () {
    expect(fn () => TextInput::make('a')->visibleOn('publish'))
        ->toThrow(InvalidArgumentException::class, 'Unknown operation "publish"');

    expect(fn () => Form::make('/store')->operation('publish'))
        ->toThrow(InvalidArgumentException::class, 'Unknown operation "publish"');
});

it('resolves $operation to null outside a resource rather than dying', function () {
    $seen = 'untouched';

    Form::make('/store')->reactive('/re-evaluate')->schema([
        TextInput::make('a')->visible(function (?string $operation) use (&$seen): bool {
            $seen = $operation;

            return true;
        }),
    ])->toNode();

    expect($seen)->toBeNull();
});

it('serializes a form with no reactivity and no operation exactly as before', function () {
    expect(Form::make('/store')->schema([TextInput::make('a')])->toNode())
        ->toBe([
            'type' => 'form',
            'props' => ['action' => '/store', 'submitLabel' => 'Submit', ...formChrome()],
            'children' => [['type' => 'text-input', 'props' => ['name' => 'a', 'label' => 'A']]],
        ]);
});

it('names the missing piece when a closure reads state on a non-reactive form', function () {
    expect(fn () => Form::make('/store')->schema([
        TextInput::make('a')->visible(fn (Get $get): bool => $get('other') === 'x'),
    ])->toNode())->toThrow(LogicException::class, 'Form::reactive($url)');
});

it('refuses a reactive form with no re-evaluation url', function () {
    expect(fn () => Form::make('/store')->reactive(''))
        ->toThrow(InvalidArgumentException::class, 'URL its state posts to');
});

it('carries the re-evaluation url on the wire', function () {
    expect(Form::make('/store')->reactive('/pages/1')->toNode()['props']['reactive'])->toBe('/pages/1');
});

// Every case here asserts a paint that happens before any round trip. The reactive cases
// above post state explicitly, which is the second render onward; these pass none, which is
// what a reader's first paint actually is.

it('resolves a prefilled row condition on the FIRST render, with no state posted', function () {
    // `items.0` charges by the hour, so its rate belongs on screen the moment the page paints, not
    // after the first reactive round trip. Row 1 is the positive control: it charges a fixed
    // price, so it must not gain one, which fails a seed that simply reveals everything.
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Repeater::make('items')->schema([
                Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
                TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind') === 'hours'),
            ]),
        ])
        ->fill(['items' => [['kind' => 'hours'], ['kind' => 'fixed']]]);

    $names = SchemaAssertions::schemaComponentNames($form->toNode());

    expect($names)->toContain('items.0.rate')
        ->and($names)->not->toContain('items.1.rate');
});

it('keeps a top-level seed a repeater child of the same name used to overwrite', function () {
    // The repeater's `kind` is an authoring name, never a state path, so it must not be seeded as
    // a top-level key, where it would replace the real top-level `kind`. The condition that would
    // break has nothing to do with the repeater.
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Select::make('kind')->options(['hours' => 'Hours'])->live(),
            TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind', isAbsolute: true) === 'hours'),
            Repeater::make('items')->schema([
                Select::make('kind')->options(['a' => 'A'])->live(),
            ]),
        ])
        ->fill(['kind' => 'hours', 'items' => [['kind' => 'a']]]);

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->toContain('rate');
});

it('leaves the top-level condition false when the top-level value really is other', function () {
    // The positive control for the assertion above: `rate` appearing is only
    // meaningful if it stays away when the value it reads does not match.
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
            TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind', isAbsolute: true) === 'hours'),
            Repeater::make('items')->schema([
                Select::make('kind')->options(['a' => 'A'])->live(),
            ]),
        ])
        ->fill(['kind' => 'fixed', 'items' => [['kind' => 'a']]]);

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->not->toContain('rate');
});

it('seeds a simple repeater row at its bare path', function () {
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag')),
            TextInput::make('note')->visible(fn (Get $get): bool => $get('tags.0', isAbsolute: true) === 'urgent'),
        ])
        ->fill(['tags' => ['urgent', 'later']]);

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->toContain('note');

    $other = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag')),
            TextInput::make('note')->visible(fn (Get $get): bool => $get('tags.0', isAbsolute: true) === 'urgent'),
        ])
        ->fill(['tags' => ['later']]);

    expect(SchemaAssertions::schemaComponentNames($other->toNode()))->not->toContain('note');
});

it('resolves a prefilled block condition on the FIRST render, one segment deeper', function () {
    // A Builder's fields sit under `data` beside the type discriminator, so its
    // seed is `content.0.data.tone` where a repeater's is `items.0.kind`.
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Builder::make('content')->blocks([
                Block::make('hero')->schema([
                    Select::make('tone')->options(['loud' => 'Loud', 'soft' => 'Soft'])->live(),
                    TextInput::make('sub')->visible(fn (Get $get): bool => $get('tone') === 'loud'),
                ]),
            ]),
        ])
        ->fill(['content' => [['type' => 'hero', 'data' => ['tone' => 'loud']]]]);

    expect(SchemaAssertions::schemaComponentNames($form->toNode()))->toContain('content.0.data.sub');

    $soft = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Builder::make('content')->blocks([
                Block::make('hero')->schema([
                    Select::make('tone')->options(['loud' => 'Loud', 'soft' => 'Soft'])->live(),
                    TextInput::make('sub')->visible(fn (Get $get): bool => $get('tone') === 'loud'),
                ]),
            ]),
        ])
        ->fill(['content' => [['type' => 'hero', 'data' => ['tone' => 'soft']]]]);

    expect(SchemaAssertions::schemaComponentNames($soft->toNode()))->not->toContain('content.0.data.sub');
});

it('hands a condition the whole value of an array-valued field in a row, not a fragment', function () {
    // The seed stops at the fields. Descending into a KeyValue's map or a
    // TagsInput's list would hand `$get('tags')` a piece of itself.
    $form = Form::make('/store')
        ->reactive('/re-evaluate')
        ->schema([
            Repeater::make('items')->schema([
                TagsInput::make('tags')->live(),
                TextInput::make('why')->visible(fn (Get $get): bool => $get('tags') === ['red', 'blue']),
            ]),
        ])
        ->fill(['items' => [['tags' => ['red', 'blue']], ['tags' => ['red']]]]);

    $names = SchemaAssertions::schemaComponentNames($form->toNode());

    expect($names)->toContain('items.0.why')
        ->and($names)->not->toContain('items.1.why');
});
