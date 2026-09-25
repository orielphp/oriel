<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;

it('sets the field name from make sugar', function () {
    expect(TextInput::make('email')->toNode())->toBe([
        'type' => 'text-input',
        'props' => ['name' => 'email'],
    ]);
});

it('rejects a field made without a name', function () {
    expect(fn () => TextInput::make())
        ->toThrow(InvalidArgumentException::class, 'A field requires a non-empty name.');

    expect(fn () => TextInput::make(''))
        ->toThrow(InvalidArgumentException::class, 'A field requires a non-empty name.');
});

it('builds the shared field props', function () {
    $node = TextInput::make('email')
        ->label('Email')
        ->placeholder('you@example.com')
        ->helperText('No spam.')
        ->toNode();

    expect($node)->toBe([
        'type' => 'text-input',
        'props' => [
            'name' => 'email',
            'label' => 'Email',
            'placeholder' => 'you@example.com',
            'helperText' => 'No spam.',
        ],
    ]);
});

it('emits boolean field indicators only when true', function () {
    expect(TextInput::make('email')->required()->disabled()->live()->toNode()['props'])
        ->toBe(['name' => 'email', 'required' => true, 'disabled' => true, 'live' => true]);
});

it('omits boolean field indicators when false', function () {
    // live(condition: false) is the ADR-0048 D3 spelling of "not live". The bare
    // positional form used to mean this and now means onBlur, which is why the
    // signature change is recorded as BREAKING; this is the entire migration.
    expect(TextInput::make('email')->required(false)->disabled(false)->live(condition: false)->toNode())
        ->toBe(['type' => 'text-input', 'props' => ['name' => 'email']]);
});

it('emits a non-empty text default and omits an empty one', function () {
    expect(TextInput::make('name')->default('Ada')->toNode()['props'])
        ->toBe(['name' => 'name', 'default' => 'Ada'])
        ->and(TextInput::make('name')->default('')->toNode())
        ->toBe(['type' => 'text-input', 'props' => ['name' => 'name']]);
});

it('builds textarea rows', function () {
    expect(Textarea::make('message')->rows(6)->toNode())->toBe([
        'type' => 'textarea',
        'props' => ['name' => 'message', 'rows' => 6],
    ]);
});

it('emits a checked checkbox default and omits an unchecked one', function () {
    expect(Checkbox::make('subscribe')->default()->toNode())
        ->toBe(['type' => 'checkbox', 'props' => ['name' => 'subscribe', 'default' => true]])
        ->and(Checkbox::make('subscribe')->default(false)->toNode())
        ->toBe(['type' => 'checkbox', 'props' => ['name' => 'subscribe']]);
});

it('sets the form action from make sugar and omits the default method', function () {
    // The submit label is an always-present translated default (ADR-0014).
    expect(Form::make('/contact')->toNode())->toBe([
        'type' => 'form',
        'props' => ['action' => '/contact', 'submitLabel' => 'Submit', ...formChrome()],
    ]);
});

it('omits the post method but emits other verbs', function () {
    expect(Form::make('/contact')->method('post')->toNode()['props'])
        ->toBe(['action' => '/contact', 'submitLabel' => 'Submit', ...formChrome()])
        ->and(Form::make('/contact')->method('put')->toNode()['props'])
        ->toBe(['action' => '/contact', 'method' => 'put', 'submitLabel' => 'Submit', ...formChrome()]);
});

it('builds the form id and submit label', function () {
    expect(Form::make('/contact')->id('contact')->submitLabel('Send')->toNode()['props'])
        ->toBe(['action' => '/contact', 'id' => 'contact', 'submitLabel' => 'Send', ...formChrome()]);
});

it('emits resetOnSuccess when opted in and omits it otherwise', function () {
    expect(Form::make('/contact')->resetOnSuccess()->toNode()['props'])
        ->toBe(['action' => '/contact', 'resetOnSuccess' => true, 'submitLabel' => 'Submit', ...formChrome()])
        ->and(Form::make('/contact')->resetOnSuccess(false)->toNode()['props'])
        ->toBe(['action' => '/contact', 'submitLabel' => 'Submit', ...formChrome()])
        ->and(Form::make('/contact')->toNode()['props'])
        ->toBe(['action' => '/contact', 'submitLabel' => 'Submit', ...formChrome()]);
});

it('builds a select from an associative options map', function () {
    expect(Select::make('country')
        ->label('Country')
        ->placeholder('Select a country')
        ->options(['us' => 'United States', 'gb' => 'United Kingdom'])
        ->toNode())
        ->toBe([
            'type' => 'select',
            'props' => [
                'name' => 'country',
                'label' => 'Country',
                'placeholder' => 'Select a country',
                'options' => [
                    ['value' => 'us', 'label' => 'United States'],
                    ['value' => 'gb', 'label' => 'United Kingdom'],
                ],
            ],
        ]);
});

it('preserves option order and value types from explicit pairs', function () {
    expect(Select::make('rating')
        ->options([['value' => 1, 'label' => 'One'], ['value' => 2, 'label' => 'Two']])
        ->default(2)
        ->toNode()['props'])
        ->toBe([
            'name' => 'rating',
            'options' => [
                ['value' => 1, 'label' => 'One'],
                ['value' => 2, 'label' => 'Two'],
            ],
            'default' => 2,
        ]);
});

it('treats a scalar option list as value-equals-label, a deliberate divergence from Filament', function () {
    expect(Select::make('size')->options(['Small', 'Large'])->toNode()['props']['options'])
        ->toBe([
            ['value' => 'Small', 'label' => 'Small'],
            ['value' => 'Large', 'label' => 'Large'],
        ]);
});

it('emits an on toggle default and omits an off one', function () {
    expect(Toggle::make('notifications')->default()->toNode())
        ->toBe(['type' => 'toggle', 'props' => ['name' => 'notifications', 'default' => true]])
        ->and(Toggle::make('notifications')->default(false)->toNode())
        ->toBe(['type' => 'toggle', 'props' => ['name' => 'notifications']]);
});

// hiddenLabel() ships on the shared Schema\Concerns\HasLabel concern (2026-07-26),
// so every field inherits it alongside label(). It hides the label VISUALLY, not
// from the wire: the label is the accessible name, and canonical minimisation
// omits the flag until set, matching the entry-side precedent in
// InfolistEntriesTest.php.
it('carries hiddenLabel only once set, and keeps the label on the wire beside it', function () {
    $bare = TextInput::make('email')->label('Email')->toNode();
    $hidden = TextInput::make('email')->label('Email')->hiddenLabel()->toNode();
    $explicitlyShown = TextInput::make('email')->label('Email')->hiddenLabel(false)->toNode();

    expect($bare['props'])->not->toHaveKey('hiddenLabel')
        ->and($hidden['props']['hiddenLabel'])->toBeTrue()
        ->and($hidden['props']['label'])->toBe('Email')
        ->and($explicitlyShown['props'])->not->toHaveKey('hiddenLabel');
});

it('resolves a field hiddenLabel closure at serialization like every other prop', function () {
    $node = TextInput::make('email')->label('Email')->hiddenLabel(fn (): bool => true)->toNode();

    expect($node['props']['hiddenLabel'])->toBeTrue();
});

// The last call wins, so a setter called with its wire default after another
// value clears it, as a second literal call replaces the first. It used to keep
// the earlier value, which a slider required by its own setup exposed (ADR-0105).
it('clears a prop when a later call passes its default', function () {
    $props = fn (TextInput $field): array => $field->toNode()['props'];

    expect($props(TextInput::make('email')->required()->required(false)))->not->toHaveKey('required')
        ->and($props(TextInput::make('email')->required(fn (): bool => true)->required(false)))->not->toHaveKey('required')
        ->and($props(TextInput::make('email')->required(false)->required()))->toHaveKey('required', true);
});
