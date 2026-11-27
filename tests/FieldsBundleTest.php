<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * ADR-0164, the fields bundle: each member as v5 5.x names and behaves it.
 */

describe('TextInput minValue() and maxValue()', function () {
    it('sends the bounds as the input attributes and derives v5\'s min and max rules, a closure resolved', function () {
        $field = TextInput::make('quantity')->integer()->minValue(1)->maxValue(fn (): int => 99);

        expect($field->toNode()['props'])->toMatchArray(['minValue' => 1, 'maxValue' => 99, 'step' => 1])
            ->and($field->getValidationRules())->toContain('min:1')
            ->and($field->getValidationRules())->toContain('max:99')
            ->and(Validator::make(['quantity' => 0], ['quantity' => $field->getValidationRules()])->fails())->toBeTrue()
            ->and(Validator::make(['quantity' => 100], ['quantity' => $field->getValidationRules()])->fails())->toBeTrue()
            ->and(Validator::make(['quantity' => 99], ['quantity' => $field->getValidationRules()])->fails())->toBeFalse();
    });

    it('answers a value that is not a number with the number message first, as v5 orders numeric before min', function () {
        $first = fn (TextInput $field, mixed $value): ?string => Validator::make(['quantity' => $value], ['quantity' => $field->getValidationRules()])->errors()->first('quantity');

        expect($first(TextInput::make('quantity')->numeric()->minValue(5), 'abc'))->toBe('The quantity field must be a number.')
            ->and($first(TextInput::make('quantity')->integer()->maxValue(9), 'abc'))->toBe('The quantity field must be a number.')
            // Positive control: a number under the bound answers the bound.
            ->and($first(TextInput::make('quantity')->numeric()->minValue(5), 2))->toBe('The quantity field must be at least 5.');
    });

    it('derives nothing for a bound that resolves blank (positive control above)', function () {
        $field = TextInput::make('quantity')->numeric()->minValue(fn (): ?int => null);

        expect($field->toNode()['props'])->not->toHaveKey('minValue')
            ->and($field->getValidationRules())->toBe(['nullable', 'numeric']);
    });
});

describe('TextInput mask()', function () {
    it('sends a plain pattern mask, a closure resolved, and leaves the posted masked text as it is, as v5 does', function () {
        $field = TextInput::make('phone')->tel()->mask(fn (): string => '(999) 999-9999');

        expect($field->toNode()['props']['mask'])->toBe('(999) 999-9999')
            ->and(TextInput::make('phone')->toNode()['props'])->not->toHaveKey('mask')
            ->and(Validator::make(['phone' => '(555) 123-4567'], ['phone' => $field->getValidationRules()])->validated())->toBe(['phone' => '(555) 123-4567']);
    });

    it('refuses an empty pattern', function () {
        expect(fn () => TextInput::make('phone')->mask(''))->toThrow(InvalidArgumentException::class, 'mask()');
    });
});

describe('Select placeholder() and selectablePlaceholder()', function () {
    it('sends selectablePlaceholder(false) only, v5\'s default being a selectable placeholder', function () {
        expect(Select::make('status')->options(['a' => 'A'])->selectablePlaceholder(false)->toNode()['props']['selectablePlaceholder'])->toBeFalse()
            ->and(Select::make('status')->options(['a' => 'A'])->selectablePlaceholder()->toNode()['props'])->not->toHaveKey('selectablePlaceholder')
            ->and(Select::make('status')->options(['a' => 'A'])->placeholder('Pick one')->toNode()['props']['placeholder'])->toBe('Pick one');
    });

    it('shares v5\'s default placeholder and clear label once, for every select', function () {
        Route::middleware('web')->get('/fb-select-chrome', fn () => Inertia::render('Probe', []));

        $props = $this->get('/fb-select-chrome', ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])->json('props');

        expect($props['oriel']['forms'])->toBe(['selectPlaceholder' => 'Select an option', 'selectClear' => 'Clear selection']);
    });

    it('validates an empty choice as no value, the null Laravel makes of the posted empty string', function () {
        $field = Select::make('status')->options(['a' => 'A']);

        expect(Validator::make(['status' => null], ['status' => $field->getValidationRules()])->passes())->toBeTrue()
            ->and(Validator::make(['status' => null], ['status' => $field->required()->getValidationRules()])->passes())->toBeFalse();
    });
});

describe('TextColumn placeholder()', function () {
    it('sends the placeholder on the column and leaves each blank cell blank, so a sort or an export reads the state', function () {
        $props = Table::make('posts')
            ->columns([TextColumn::make('notes')->placeholder(fn (): string => 'No notes.')])
            ->records([['_key' => '1', 'notes' => null], ['_key' => '2', 'notes' => '0'], ['_key' => '3', 'notes' => 'Kept']])
            ->toNode()['props'];

        expect($props['columns'][0]['placeholder'])->toBe('No notes.')
            ->and(array_column($props['rows'], 'notes'))->toBe([null, '0', 'Kept'])
            ->and(Table::make('posts')->columns([TextColumn::make('notes')])->records([])->toNode()['props']['columns'][0])->not->toHaveKey('placeholder');
    });
});

describe('TextEntry prose()', function () {
    it('sends prose only when asked, a closure resolved, beside markdown()', function () {
        $entry = fn (TextEntry $entry): array => Infolist::make()->record(['bio' => '**Long** text'])->schema([$entry])->toNode()['children'][0]['props'];

        expect($entry(TextEntry::make('bio')->prose(fn (): bool => true))['prose'])->toBeTrue()
            ->and($entry(TextEntry::make('bio')->markdown()->prose()))->toHaveKeys(['prose', 'value'])
            ->and($entry(TextEntry::make('bio')))->not->toHaveKey('prose');
    });
});

describe('CheckboxList columns() per breakpoint', function () {
    it('takes the array form Grid takes, normalized the same way, beside gridDirection()', function () {
        $props = CheckboxList::make('tags')->options(['a' => 'A', 'b' => 'B'])->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->gridDirection('row')->toNode()['props'];

        expect($props['columns'])->toBe(Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])->toNode()['props']['columns'])
            ->and($props['gridDirection'])->toBe('row')
            ->and(CheckboxList::make('tags')->options(['a' => 'A'])->columns(2)->toNode()['props']['columns'])->toBe(2);
    });

    it('refuses a breakpoint Grid refuses', function () {
        expect(fn () => CheckboxList::make('tags')->columns(['huge' => 2]))->toThrow(InvalidArgumentException::class);
    });

    it('refuses a bad breakpoint from a closure and normalizes a closure\'s columns as the array form', function () {
        $list = fn (Closure $columns): CheckboxList => CheckboxList::make('tags')->options(['a' => 'A'])->columns($columns);

        expect(fn () => $list(fn (): array => ['huge' => 2])->toNode())->toThrow(InvalidArgumentException::class)
            ->and($list(fn (): array => ['default' => 1, 'sm' => 2, 'lg' => 3])->toNode()['props']['columns'])
            ->toBe(CheckboxList::make('tags')->options(['a' => 'A'])->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->toNode()['props']['columns'])
            ->and($list(fn (): array => ['lg' => 5])->toNode()['props']['columns'])->toBe(5)
            ->and($list(fn (): int => 2)->toNode()['props']['columns'])->toBe(2);
    });

    // v5's columns(5) is ['lg' => 5]; the wire's bare count means from lg up, as Grid's does (ADR-0163 amendment 13).
    it('sends an lg count as the bare count, which applies from lg', function () {
        expect(CheckboxList::make('tags')->options(['a' => 'A'])->columns(['lg' => 5])->toNode()['props']['columns'])->toBe(5)
            ->and(CheckboxList::make('tags')->options(['a' => 'A'])->columns(['sm' => 2, 'lg' => 5])->toNode()['props']['columns'])->toBe(['sm' => 2, 'lg' => 5]);
    });
});

describe('Range minimalDateTimeDifference()', function () {
    it('reads a date range as v5 does: the days when they differ, the times on one day, one value when equal', function () {
        $range = Range::make()->minimalDateTimeDifference();

        expect($range->reduce(['2026-03-04 09:15:00', '2026-03-20 08:00:00']))->toBe('Mar 4, 2026 - Mar 20, 2026')
            ->and($range->reduce(['2026-03-04 09:15:00', '2026-03-04 17:40:00']))->toBe('Mar 4, 2026 09:15:00 - Mar 4, 2026 17:40:00')
            ->and($range->reduce(['2026-03-04 09:15:00', '2026-03-04 09:15:00']))->toBe('Mar 4, 2026 09:15:00')
            ->and($range->reduce([null, null]))->toBeNull()
            // Positive control: without it the stored values are joined as they are.
            ->and(Range::make()->reduce(['2026-03-04 09:15:00', '2026-03-20 08:00:00']))->toBe('2026-03-04 09:15:00 - 2026-03-20 08:00:00');
    });

    it('summarizes a records() table\'s date column the same way', function () {
        $props = Table::make('posts')
            ->columns([TextColumn::make('published_at')->dateTime()->summarize(Range::make()->minimalDateTimeDifference())])
            ->records([['_key' => '1', 'published_at' => '2026-03-04 09:15:00'], ['_key' => '2', 'published_at' => '2026-04-01 10:00:00'], ['_key' => '3', 'published_at' => null]])
            ->toNode()['props'];

        expect(json_encode($props['summaries'] ?? $props))->toContain('Mar 4, 2026 - Apr 1, 2026');
    });
});

describe('an entry\'s state() without a record', function () {
    it('draws state() and default() where no record is lent, as v5 lets them stand alone', function () {
        $children = Infolist::make()->schema([
            TextEntry::make('total')->state(fn (): string => '42 orders'),
            TextEntry::make('note')->default('Nothing yet'),
            TextEntry::make('blank')->state(null)->default('Fallback'),
        ])->toNode()['children'];

        expect(array_map(fn (array $entry): mixed => $entry['props']['value'], $children))->toBe(['42 orders', 'Nothing yet', 'Fallback']);
    });

    it('lends a recordless entry\'s declared state to its other closures', function () {
        $entry = Infolist::make()->schema([
            TextEntry::make('total')->state('42')->label(fn (mixed $state): string => "Total {$state}"),
        ])->toNode()['children'][0];

        expect($entry['props']['label'])->toBe('Total 42');
    });

    it('still refuses an entry that reads an attribute with no record to read it from', function () {
        expect(fn () => Infolist::make()->schema([TextEntry::make('total')])->toNode())->toThrow(RuntimeException::class, 'has no record');
    });
});
