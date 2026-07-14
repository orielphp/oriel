<?php

use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

it('sets the field name from make sugar', function () {
    expect(TextInput::make('email')->toNode())->toBe([
        'type' => 'text-input',
        'props' => ['name' => 'email'],
    ]);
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
    expect(TextInput::make('email')->required(false)->disabled(false)->live(false)->toNode())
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
    expect(Form::make('/contact')->toNode())->toBe([
        'type' => 'form',
        'props' => ['action' => '/contact'],
    ]);
});

it('omits the post method but emits other verbs', function () {
    expect(Form::make('/contact')->method('post')->toNode()['props'])
        ->toBe(['action' => '/contact'])
        ->and(Form::make('/contact')->method('put')->toNode()['props'])
        ->toBe(['action' => '/contact', 'method' => 'put']);
});

it('builds the form id and submit label', function () {
    expect(Form::make('/contact')->id('contact')->submitLabel('Send')->toNode()['props'])
        ->toBe(['action' => '/contact', 'id' => 'contact', 'submitLabel' => 'Send']);
});

it('emits resetOnSuccess when opted in and omits it otherwise', function () {
    expect(Form::make('/contact')->resetOnSuccess()->toNode()['props'])
        ->toBe(['action' => '/contact', 'resetOnSuccess' => true])
        ->and(Form::make('/contact')->resetOnSuccess(false)->toNode()['props'])
        ->toBe(['action' => '/contact'])
        ->and(Form::make('/contact')->toNode()['props'])
        ->toBe(['action' => '/contact']);
});
