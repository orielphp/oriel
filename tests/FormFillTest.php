<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;

/** Form::fill() maps record state onto field defaults by name, eagerly and compound-aware. */

/** @return array<string, mixed> The props of the field node named $name, searched depth-first. */
function fillFieldProps(array $node, string $name): ?array
{
    if (($node['props']['name'] ?? null) === $name) {
        return $node['props'];
    }

    foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
        $found = fillFieldProps($child, $name);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

it('fills scalar, boolean, date, and compound fields by name, through nested layout', function () {
    $form = Form::make('/projects/1')
        ->schema([
            Grid::make(2)->schema([
                TextInput::make('name'),
                Select::make('status')->options(['active' => 'Active', 'done' => 'Done']),
                Section::make('Details')->schema([
                    Textarea::make('description'),
                    DatePicker::make('due_date'),
                ]),
            ]),
            Toggle::make('archived'),
            TagsInput::make('tags'),
            CheckboxList::make('channels')->options(['email' => 'Email', 'sms' => 'SMS']),
            KeyValue::make('settings'),
        ])
        ->fill([
            'name' => 'Wire protocol',
            'status' => 'active',
            'description' => 'A demo record.',
            'due_date' => CarbonImmutable::parse('2026-08-01 12:34:56'),
            'archived' => true,
            'tags' => ['sdui', 'laravel'],
            'channels' => ['email'],
            'settings' => ['retries' => '3'],
        ]);

    $node = $form->toNode();

    expect(fillFieldProps($node, 'name')['default'])->toBe('Wire protocol')
        ->and(fillFieldProps($node, 'status')['default'])->toBe('active')
        ->and(fillFieldProps($node, 'description')['default'])->toBe('A demo record.')
        ->and(fillFieldProps($node, 'due_date')['default'])->toBe('2026-08-01')
        ->and(fillFieldProps($node, 'archived')['default'])->toBeTrue()
        ->and(fillFieldProps($node, 'tags')['default'])->toBe(['sdui', 'laravel'])
        ->and(fillFieldProps($node, 'channels')['default'])->toBe(['email'])
        ->and(fillFieldProps($node, 'settings')['default'])->toBe(['retries' => '3']);
});

it('skips null values and ignores unknown keys and unfitting shapes', function () {
    $form = Form::make('/projects/1')
        ->schema([
            TextInput::make('name'),
            TagsInput::make('tags'),
            DatePicker::make('due_date'),
        ])
        ->fill([
            'name' => null,
            'tags' => 'not-a-list',
            'due_date' => ['not' => 'a-date'],
            'id' => 7,
            'created_at' => '2026-01-01',
        ]);

    $node = $form->toNode();

    expect(fillFieldProps($node, 'name'))->not->toHaveKey('default')
        ->and(fillFieldProps($node, 'tags'))->not->toHaveKey('default')
        ->and(fillFieldProps($node, 'due_date'))->not->toHaveKey('default');
});

it('keeps canonical minimisation: empty fill values serialize as no default', function () {
    $form = Form::make('/projects/1')
        ->schema([
            TextInput::make('name'),
            TagsInput::make('tags'),
            KeyValue::make('settings'),
            Checkbox::make('archived'),
        ])
        ->fill([
            'name' => '',
            'tags' => [],
            'settings' => [],
            'archived' => false,
        ]);

    $node = $form->toNode();

    expect(fillFieldProps($node, 'name'))->not->toHaveKey('default')
        ->and(fillFieldProps($node, 'tags'))->not->toHaveKey('default')
        ->and(fillFieldProps($node, 'settings'))->not->toHaveKey('default')
        ->and(fillFieldProps($node, 'archived'))->not->toHaveKey('default');
});

it('overrides a closure default on a filled field and leaves one on an unfilled field evaluating', function () {
    $form = Form::make('/projects/1')
        ->schema([
            TextInput::make('name')->default(fn (): string => 'from-closure'),
            TextInput::make('code')->default(fn (): string => 'still-a-closure'),
        ])
        ->fill(['name' => 'from-record']);

    $node = $form->toNode();

    expect(fillFieldProps($node, 'name')['default'])->toBe('from-record')
        ->and(fillFieldProps($node, 'code')['default'])->toBe('still-a-closure');
});

it('coerces loose record scalars onto their field shapes', function () {
    $form = Form::make('/projects/1')
        ->schema([
            TextInput::make('count'),
            Toggle::make('active'),
            Radio::make('priority')->options([1 => 'High', 2 => 'Low']),
            Radio::make('confirmed')->boolean(),
        ])
        ->fill([
            'count' => 42,
            'active' => 1,
            'priority' => 2,
            'confirmed' => true,
        ]);

    $node = $form->toNode();

    expect(fillFieldProps($node, 'count')['default'])->toBe('42')
        ->and(fillFieldProps($node, 'active')['default'])->toBeTrue()
        ->and(fillFieldProps($node, 'priority')['default'])->toBe(2)
        ->and(fillFieldProps($node, 'confirmed')['default'])->toBe(1);
});

it('returns the components schema() declared from getComponents(), the default slot only', function (): void {
    $name = TextInput::make('name');
    $email = TextInput::make('email');

    expect(Form::make('/f')->schema([$name, $email])->getComponents())->toBe([$name, $email])
        ->and(Form::make('/f')->getComponents())->toBe([]);
});

it('fills a dotted field from the nested array a record hands over, and from an exact dotted key first', function (): void {
    $node = fn (array $state): array => Form::make('/x')->schema([TextInput::make('meta.nickname'), TextInput::make('meta.motto')])->fill($state)->toNode();

    // EditRecord hands attributesToArray(), where a JSON attribute is one nested array.
    expect(fillFieldProps($node(['meta' => ['nickname' => 'Whiskers']]), 'meta.nickname')['default'])->toBe('Whiskers')
        ->and(fillFieldProps($node(['meta' => ['nickname' => 'Whiskers']]), 'meta.motto'))->not->toHaveKey('default')
        ->and(fillFieldProps($node(['meta.nickname' => 'Exact', 'meta' => ['nickname' => 'Nested']]), 'meta.nickname')['default'])->toBe('Exact');
});
