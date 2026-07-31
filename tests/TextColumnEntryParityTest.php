<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The enforceable half of ADR-0049 Part B's extraction.
 *
 * ADR-0036 E1's contract was "extraction, never duplication", and the TEXT half
 * of the display surface was copied into TextColumn and TextEntry anyway while
 * TextEntry's docblock asserted otherwise. A docblock cannot fail; this can.
 *
 * The test is deliberately reflective rather than a hand-kept list: a tuner
 * added to only one of the two classes fails here without anyone remembering to
 * extend a fixture.
 */
it('exposes the identical text-display API on a column and an entry', function (): void {
    $shared = get_class_methods(new class
    {
        use HasTextDisplay;

        // The trait's abstract collaborators, stubbed so the anonymous class is
        // instantiable; they contribute no public surface of their own.
        protected function selfInjectionName(): string
        {
            return 'stub';
        }

        protected function stateKey(): string
        {
            return 'stub';
        }

        protected function evaluate(mixed $value): mixed
        {
            return $value;
        }

        protected function guardExclusiveCellBehaviour(): void {}
    });

    // A set difference rather than a loop of toContain(): it names EVERY missing
    // method at once, so a fork is diagnosed in one run rather than one per fix.
    $missingFromColumn = array_values(array_diff($shared, get_class_methods(TextColumn::class)));
    $missingFromEntry = array_values(array_diff($shared, get_class_methods(TextEntry::class)));

    expect($shared)->not->toBeEmpty()
        ->and($missingFromColumn)->toBe([])
        ->and($missingFromEntry)->toBe([]);
});

/**
 * The same configuration must produce the same keys on both surfaces. Values
 * legitimately differ (an entry carries its resolved `value`, a column does
 * not), so the assertion is over the KEY SET of the display half, which is what
 * a fork would change.
 */
it('serializes the same display keys from a column and an entry', function (): void {
    $configure = static fn (TextColumn|TextEntry $component): TextColumn|TextEntry => $component
        ->label('Amount')
        ->money('EUR')
        ->weight('bold')
        ->size('sm')
        ->icon('wallet')
        ->iconColor('success')
        ->words(4)
        ->copyable()
        ->copyMessage('Copied')
        ->alignEnd()
        ->wrap();

    $column = $configure(TextColumn::make('amount'))->toArray();

    $entry = $configure(TextEntry::make('amount'));
    $entry->record(['amount' => 1200]);
    $entryProps = $entry->toNode()['props'];

    unset($entryProps['value']);
    unset($column['key']);

    expect(array_keys($entryProps))->toEqualCanonicalizing(array_keys($column));
});

/**
 * Both surfaces must also format the VALUE identically, which is the half a
 * key-set comparison cannot see: a fork that copied the setters but not the
 * formatter would pass the test above.
 */
it('formats a value identically on a column and an entry', function (): void {
    $column = TextColumn::make('amount')->money('EUR', divideBy: 100);

    $entry = TextEntry::make('amount')->money('EUR', divideBy: 100);
    $entry->record(['amount' => 125050]);

    expect($column->serializeCell(125050))->toBe($entry->toNode()['props']['value']);
});
