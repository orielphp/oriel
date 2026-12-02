<?php

declare(strict_types=1);

use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

it('applies a global default to every instance of a type', function (): void {
    Action::configureUsing(fn (Action $action) => $action->color('gray'));

    expect(Action::make('Save')->toNode()['props']['color'])->toBe('gray');
});

it('lets a per-instance setter override a global default', function (): void {
    Action::configureUsing(fn (Action $action) => $action->color('gray'));

    // The per-instance color() is chained after make() returns, so it runs
    // after the global closure and wins.
    expect(Action::make('Delete')->color('danger')->toNode()['props']['color'])->toBe('danger');
});

it('applies globals after construction sugar so the make() argument is set', function (): void {
    // The closure reads the label the make() argument set, proving configure()
    // runs after the construction sugar rather than before it.
    $seen = null;

    Action::configureUsing(function (Action $action) use (&$seen): void {
        $seen = $action->toNode()['props']['label'] ?? null;
    });

    Action::make('Publish');

    expect($seen)->toBe('Publish');
});

it('reaches every subclass from a base-class configurator', function (): void {
    Field::configureUsing(fn (Field $field) => $field->required());

    expect(TextInput::make('email')->toNode()['props']['required'] ?? false)->toBeTrue()
        ->and(Select::make('role')->toNode()['props']['required'] ?? false)->toBeTrue();
});

it('applies ancestor configurators before the concrete class', function (): void {
    $order = [];

    Field::configureUsing(function () use (&$order): void {
        $order[] = 'field';
    });
    TextInput::configureUsing(function () use (&$order): void {
        $order[] = 'text-input';
    });

    TextInput::make('email');

    expect($order)->toBe(['field', 'text-input']);
});

it('configures a table with a global default that a fixture-shaped instance carries', function (): void {
    Table::configureUsing(fn (Table $table) => $table->paginationPageOptions([15, 30, 50]));

    $pagination = Table::make('users')
        ->columns([TextColumn::make('name')])
        ->records(onePage([]))
        ->toNode()['props']['pagination'];

    expect($pagination['pageOptions'])->toBe([15, 30, 50]);
});

it('shares the mechanism with the notification builder', function (): void {
    Notification::configureUsing(fn (Notification $notification) => $notification->duration(5000));

    expect(Notification::make()->title('Saved')->toArray()['duration'])->toBe(5000);
});

it('clears every registration with flushConfiguration', function (): void {
    Action::configureUsing(fn (Action $action) => $action->color('gray'));
    Notification::configureUsing(fn (Notification $notification) => $notification->duration(5000));

    Action::flushConfiguration();

    expect(Action::make('Save')->toNode()['props'])->not->toHaveKey('color')
        ->and(Notification::make()->title('Saved')->toArray())->not->toHaveKey('duration');
});
