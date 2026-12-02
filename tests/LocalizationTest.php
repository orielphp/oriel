<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

it('resolves the table chrome strings through the app locale at serialization', function (): void {
    app('translator')->addLines([
        'tables.per_page' => 'Zeilen pro Seite',
        'tables.search' => 'Suchen',
        'tables.filters' => 'Filter',
    ], 'de', 'oriel');

    app()->setLocale('de');

    $translations = Table::make('members')
        ->columns([TextColumn::make('name')->searchable()])
        ->filters([SelectFilter::make('role')->options(['admin' => 'Admin'])])
        ->records(static fn (): array => [])
        ->toNode()['props']['translations'];

    expect($translations['perPage'])->toBe('Zeilen pro Seite')
        ->and($translations['search'])->toBe('Suchen')
        ->and($translations['filters'])->toBe('Filter')
        // A key with no German override falls back to the English default,
        // proving each string resolves independently through trans().
        ->and($translations['filtersReset'])->toBe('Reset filters');
});

it('resolves the form submit label through the app locale', function (): void {
    app('translator')->addLines(['forms.submit' => 'Absenden'], 'de', 'oriel');
    app()->setLocale('de');

    expect(Form::make('/contact')->toNode()['props']['submitLabel'])->toBe('Absenden');
});

it('resolves the confirm dialog labels through the app locale', function (): void {
    app('translator')->addLines(['actions.confirm_description' => 'Bist du sicher?'], 'de', 'oriel');
    app()->setLocale('de');

    $modal = Action::make('Go')->action('/x')->requiresConfirmation()->toNode()['props']['modal'];

    expect($modal->description)->toBe('Bist du sicher?')
        // Submit and cancel have no German override, so they fall back to English.
        ->and($modal->submitLabel)->toBe('Confirm')
        ->and($modal->cancelLabel)->toBe('Cancel');
});

it('keeps the English defaults under the default locale', function (): void {
    expect(Form::make('/contact')->toNode()['props']['submitLabel'])->toBe('Submit')
        ->and(Table::make('t')->columns([TextColumn::make('name')])->records(onePage([]))->toNode()['props']['translations']['perPage'])
        ->toBe('Rows per page');
});
