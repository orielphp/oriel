<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

it('resolves a closure label at serialization', function () {
    expect(Action::make()->label(fn () => 'Save')->toNode())->toBe([
        'type' => 'action',
        'props' => ['label' => 'Save'],
    ]);
});

it('resolves a closure placeholder at serialization', function () {
    expect(TextInput::make('email')->placeholder(fn () => 'you@example.com')->toNode()['props']['placeholder'])
        ->toBe('you@example.com');
});

it('resolves a closure helperText at serialization', function () {
    expect(TextInput::make('email')->helperText(fn () => 'We never share your email.')->toNode()['props']['helperText'])
        ->toBe('We never share your email.');
});

it('resolves a closure content at serialization for heading and text', function () {
    expect(Heading::make()->content(fn () => 'Hello')->toNode()['props']['content'])->toBe('Hello')
        ->and(Text::make()->content(fn () => 'Hello')->toNode()['props']['content'])->toBe('Hello');
});

it('resolves closure options on a select at serialization', function () {
    $options = Select::make('country')->options(fn () => ['us' => 'United States'])->toNode()['props']['options'];

    expect($options)->toBe([['value' => 'us', 'label' => 'United States']]);
});

it('resolves a closure submitLabel at serialization, winning over the translated default', function () {
    expect(Form::make('/x')->submitLabel(fn () => 'Send it')->toNode()['props']['submitLabel'])->toBe('Send it');
});

it('falls back to the translated submitLabel default when a closure resolves to null', function () {
    $node = Form::make('/x')->submitLabel(fn (): ?string => null)->toNode();

    expect($node['props']['submitLabel'])->toBe('Submit');
});

it('defers the omit-when-false disabled check to serialization for a closure', function () {
    expect(TextInput::make('email')->disabled(fn () => false)->toNode())->toBe([
        'type' => 'text-input',
        'props' => ['name' => 'email', 'label' => 'Email'],
    ]);

    expect(TextInput::make('email')->disabled(fn () => true)->toNode()['props']['disabled'])->toBeTrue();
});

it('defers the omit-when-empty text default check to serialization for a closure', function () {
    expect(TextInput::make('email')->default(fn () => '')->toNode())->toBe([
        'type' => 'text-input',
        'props' => ['name' => 'email', 'label' => 'Email'],
    ]);

    expect(TextInput::make('email')->default(fn () => 'ada@example.com')->toNode()['props']['default'])
        ->toBe('ada@example.com');
});

it('defers the omit-when-false boolean default check to serialization for a closure', function () {
    expect(Checkbox::make('subscribe')->default(fn () => false)->toNode())->toBe([
        'type' => 'checkbox',
        'props' => ['name' => 'subscribe', 'label' => 'Subscribe'],
    ]);

    expect(Toggle::make('notify')->default(fn () => true)->toNode()['props']['default'])->toBeTrue();
});

it('keeps the url() / action() exclusivity guard evaluated at set time regardless of closure use', function () {
    Action::make('x')->url(fn () => '/a')->action(fn () => '/b');
})->throws(InvalidArgumentException::class);

it('resolves a closure empty state heading and description at serialization', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->emptyStateHeading(fn () => 'Nothing here')
        ->emptyStateDescription(fn () => 'Add a member to get started.')
        ->records([])
        ->toNode();

    expect($node['props']['emptyStateHeading'])->toBe('Nothing here')
        ->and($node['props']['emptyStateDescription'])->toBe('Add a member to get started.');
});

it('falls back to the translated empty state heading default when a closure resolves to null', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->emptyStateHeading(fn (): ?string => null)
        ->records([])
        ->toNode();

    expect($node['props']['emptyStateHeading'])->toBe('No records');
});
