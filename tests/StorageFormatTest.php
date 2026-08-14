<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;

/**
 * ADR-0066, the shared date and time STORAGE format. The subject is a value
 * contract rather than a tuner: the string a picker's state holds is the string
 * the submitted body carries, and so the string the application's `date_format`
 * rule must name.
 *
 * The two breaking halves this record executed are pinned here as behaviour
 * rather than described: DateTimePicker's separator moved to v5's own, and
 * `seconds(false)` now shortens what is STORED rather than only what is shown.
 */

/** @return array<string, mixed> */
function storageProps(object $field): array
{
    $props = Envelope::make($field)->toArray()['schema']['props'] ?? [];

    expect($props)->toBeArray();

    return $props;
}

function filledDefault(object $field, DateTimeInterface $moment): mixed
{
    (new ReflectionMethod($field, 'fillDefault'))->invoke($field, $moment);

    return storageProps($field)['default'] ?? null;
}

describe('the derived storage format is v5\'s own', function (): void {
    it('defaults each picker to the format v5 getFormat() derives', function (): void {
        // Verified against the monorepo filamentphp/filament at v5.7.6 (e220b31),
        // packages/forms/src/Components/DateTimePicker.php:665-686: v5 composes
        // the storage format from hasDate()/hasTime()/hasSeconds() rather than
        // defaulting to a fixed string.
        expect(DateTimePicker::make('a')->storageFormat())->toBe('Y-m-d H:i:s')
            ->and(TimePicker::make('b')->storageFormat())->toBe('H:i:s');
    });

    it('shortens the STORED string when seconds are hidden, as v5 does', function (): void {
        // The second breaking half. Oriel used to write :00 for a unit the reader
        // could not set, so a seconds(false) field's date_format rule was wrong.
        expect(DateTimePicker::make('a')->seconds(false)->storageFormat())->toBe('Y-m-d H:i')
            ->and(TimePicker::make('b')->seconds(false)->storageFormat())->toBe('H:i');
    });

    it('carries no format prop while the format is the derivation', function (): void {
        // ADR-0002 canonical form: the renderer derives the same format off the
        // seconds flag it already receives, so only a genuine choice travels.
        expect(storageProps(DateTimePicker::make('a')))->not->toHaveKey('format')
            ->and(storageProps(DateTimePicker::make('a')->seconds(false)))->not->toHaveKey('format')
            ->and(storageProps(TimePicker::make('b')))->not->toHaveKey('format')
            ->and(storageProps(TimePicker::make('b')->seconds(false)))->not->toHaveKey('format');
    });

    it('emits the format prop only when it diverges from the derivation', function (): void {
        expect(storageProps(DateTimePicker::make('a')->format('Y-m-d\TH:i:s')))
            ->toHaveKey('format', 'Y-m-d\TH:i:s')
            ->and(storageProps(DateTimePicker::make('a')->seconds(false)->format('Y-m-d\TH:i')))
            ->toHaveKey('format', 'Y-m-d\TH:i');
    });
});

describe('the separator is the free axis on a date-time field', function (): void {
    it('accepts both of v5\'s separators and the HTML5 one', function (): void {
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s'] as $format) {
            expect(DateTimePicker::make('a')->format($format)->storageFormat())->toBe($format);
        }
    });

    it('refuses a format outside the bounded vocabulary, naming the set', function (): void {
        // d/m/Y is the presentation format displayFormat() exists for; accepting
        // it here would need a general PHP-token engine on the client in both
        // directions (ADR-0066 D1).
        expect(fn (): mixed => DateTimePicker::make('a')->format('d/m/Y'))
            ->toThrow(InvalidArgumentException::class, 'Storage format must be one of');
    });

    it('refuses arbitrary tokens on the time field too', function (): void {
        expect(fn (): mixed => TimePicker::make('b')->format('g:ia'))
            ->toThrow(InvalidArgumentException::class, 'Storage format must be one of');
    });
});

describe('the precision guard v5 does not ship', function (): void {
    it('refuses the lossy pairing, whichever order it is written in', function (): void {
        // A seconds-less format under a control that still offers a seconds unit
        // discards the reader's pick on every write.
        expect(fn (): mixed => storageProps(TimePicker::make('b')->format('H:i')))
            ->toThrow(InvalidArgumentException::class, 'stores no seconds while the control still offers')
            ->and(fn (): mixed => storageProps(DateTimePicker::make('a')->format('Y-m-d\TH:i')))
            ->toThrow(InvalidArgumentException::class, 'stores no seconds while the control still offers');
    });

    it('permits the other direction, which loses nothing', function (): void {
        // The positive control the suppression assertion above needs. Editing to
        // the minute while storing :00 is what a MySQL TIME column wants.
        expect(TimePicker::make('b')->seconds(false)->format('H:i:s')->storageFormat())->toBe('H:i:s')
            ->and(storageProps(TimePicker::make('b')->seconds(false)->format('H:i:s')))
            ->toHaveKey('format', 'H:i:s');
    });

    it('resolves the pair in either call order', function (): void {
        $secondsFirst = storageProps(DateTimePicker::make('a')->seconds(false)->format('Y-m-d\TH:i'));
        $formatFirst = storageProps(DateTimePicker::make('a')->format('Y-m-d\TH:i')->seconds(false));

        expect($formatFirst)->toBe($secondsFirst);
    });
});

describe('fill formats into the declared contract', function (): void {
    it('formats a date instance to whichever format the field declares', function (): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');

        expect(filledDefault(DateTimePicker::make('a'), $moment))->toBe('2026-08-14 13:45:30')
            ->and(filledDefault(DateTimePicker::make('a')->seconds(false), $moment))->toBe('2026-08-14 13:45')
            ->and(filledDefault(DateTimePicker::make('a')->format('Y-m-d\TH:i:s'), $moment))->toBe('2026-08-14T13:45:30')
            ->and(filledDefault(TimePicker::make('b'), $moment))->toBe('13:45:30')
            ->and(filledDefault(TimePicker::make('b')->seconds(false), $moment))->toBe('13:45');
    });

    it('leaves a string alone, since the column may already hold it', function (): void {
        $field = DateTimePicker::make('a');
        (new ReflectionMethod($field, 'fillDefault'))->invoke($field, '2026-08-14 13:45:30');

        expect(storageProps($field))->toHaveKey('default', '2026-08-14 13:45:30');
    });
});

describe('the date-only field has one legal storage shape', function (): void {
    it('carries no format() at all, unlike v5\'s inherited one', function (): void {
        // ADR-0066's recorded divergence: a one-member vocabulary is not an API.
        expect(method_exists(DatePicker::class, 'format'))->toBeFalse();
    });

    it('still stores the ISO date, which is the positive control for that absence', function (): void {
        expect(filledDefault(DatePicker::make('d'), new DateTimeImmutable('2026-08-14 13:45:30')))
            ->toBe('2026-08-14');
    });
});

describe('the query builder reads the format its own picker writes', function (): void {
    /*
     * The defect ADR-0066 found and closed. DateConstraint::time() renders a
     * DateTimePicker as its absolute setting's control, but RuleTree's DateTime
     * boundary has always demanded `Y-m-d H:i:s`, while that picker used to emit
     * `Y-m-d\TH:i:s`. So the boundary refused the very string the control in
     * front of it produced, and DateConstraint::time() was broken end to end.
     *
     * The one test that covered the path hand-authored the space form, so it
     * asserted the working half of a broken pair. These assert the JOIN instead:
     * whatever the picker declares is what the boundary accepts, which is what
     * stops the two halves drifting apart again.
     */
    it('renders a date-time picker whose declared format the boundary accepts', function (): void {
        $constraint = DateConstraint::make('due_date')->time();

        $isAfter = collect($constraint->toArray()['operators'])->firstWhere('name', 'isAfter');
        expect($isAfter)->not->toBeNull();
        expect($isAfter['settings'][0]['type'])->toBe('date-time-picker');

        // The control's own contract, read off the same builder the constraint uses.
        $format = DateTimePicker::make('date')->storageFormat();
        expect($format)->toBe('Y-m-d H:i:s');

        $fromThePicker = (new DateTimeImmutable('2026-06-01 10:00:00'))->format($format);

        expect(RuleTree::fromState(
            [['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => $fromThePicker]]],
            ['due_date' => DateConstraint::make('due_date')->time()],
        ))->toBeInstanceOf(RuleTree::class);
    });

    it('still refuses a string in no declared format, so the boundary stayed strict', function (): void {
        // The positive control's negative twin: the acceptance above is not the
        // boundary having gone tolerant.
        expect(fn (): mixed => RuleTree::fromState(
            [['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => '01/06/2026 10:00']]],
            ['due_date' => DateConstraint::make('due_date')->time()],
        ))->toThrow(InvalidRuleTree::class);
    });
});
