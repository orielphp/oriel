<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;
use Oriel\Oriel\Testing\SchemaAssertions;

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

describe('the date_format rule the docs hand the FormRequest', function (): void {
    /*
     * The docs' FormRequest snippets carry `class` and `public function`, so
     * DocsSnippetsTest skips them and DocsGuardTest only checks `Oriel\` imports —
     * neither would catch a rule string that does not match the field in front of
     * it. This closes that gap mechanically: for each configuration, the rule is
     * BUILT from the field's own declared format and run against the field's own
     * output, so the documented pattern cannot drift from the builders.
     */
    $accepts = function (object $field, string $value): bool {
        $format = $field->storageFormat();

        return validator(['at' => $value], ['at' => ['date_format:'.$format]])->passes();
    };

    it('accepts each picker\'s own stored string under a rule built from its own format', function () use ($accepts): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');

        $cases = [
            DateTimePicker::make('at'),
            DateTimePicker::make('at')->seconds(false),
            DateTimePicker::make('at')->format('Y-m-d\TH:i:s'),
            DateTimePicker::make('at')->seconds(false)->format('Y-m-d\TH:i'),
            TimePicker::make('at'),
            TimePicker::make('at')->seconds(false),
            TimePicker::make('at')->seconds(false)->format('H:i:s'),
        ];

        foreach ($cases as $field) {
            $stored = filledDefault($field, $moment);

            expect($stored)->toBeString();
            expect($accepts($field, (string) $stored))
                ->toBeTrue("{$field->storageFormat()} should accept ".var_export($stored, true));
        }
    });

    it('rejects the neighbouring format, so the rule is doing the work', function () use ($accepts): void {
        // The positive control's twin. If date_format were tolerant, every
        // assertion above would pass whatever the field stored.
        expect($accepts(DateTimePicker::make('at'), '2026-08-14T13:45:30'))->toBeFalse()
            ->and($accepts(DateTimePicker::make('at')->format('Y-m-d\TH:i:s'), '2026-08-14 13:45:30'))->toBeFalse()
            ->and($accepts(DateTimePicker::make('at')->seconds(false), '2026-08-14 13:45:30'))->toBeFalse()
            ->and($accepts(TimePicker::make('at')->seconds(false), '13:45:30'))->toBeFalse();
    });

    it('rejects an overflow a tolerant parse would roll forward', function () use ($accepts): void {
        // Why the docs say date_format rather than date: createFromFormat accepts
        // 2026-02-30 with only a warning and rolls it into March, where the rule's
        // own re-format-and-compare refuses it.
        expect($accepts(DateTimePicker::make('at'), '2026-02-30 13:45:30'))->toBeFalse()
            ->and($accepts(DateTimePicker::make('at'), '2026-8-4 13:45:30'))->toBeFalse();
    });

    it('states the DatePicker rule the docs name, which has no format() to read', function (): void {
        expect(validator(['at' => '2026-08-14'], ['at' => ['date_format:Y-m-d']])->passes())->toBeTrue()
            ->and(validator(['at' => '14/08/2026'], ['at' => ['date_format:Y-m-d']])->passes())->toBeFalse();

        // And the field really does store that, so the rule matches the builder.
        expect(filledDefault(DatePicker::make('at'), new DateTimeImmutable('2026-08-14 13:45:30')))->toBe('2026-08-14');
    });

    it('documents the nullable trap the docs warn about', function (): void {
        // An optional date field behaves differently for the two spellings of "no
        // value" until nullable is present, which is why every snippet has it.
        expect(validator(['at' => ''], ['at' => ['date_format:Y-m-d']])->passes())->toBeTrue()
            ->and(validator(['at' => null], ['at' => ['date_format:Y-m-d']])->passes())->toBeFalse()
            ->and(validator(['at' => null], ['at' => ['nullable', 'date_format:Y-m-d']])->passes())->toBeTrue();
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

        // The format is read off THE CONSTRAINT'S OWN CONTROL, reached through the
        // same public path the serializer uses, rather than off a picker this test
        // built for itself. That distinction is the whole test: a fresh
        // DateTimePicker would report the default no matter what the constraint
        // declares, so asserting against one is a tautology that a mutation to
        // DateConstraint sails straight through. It did, when this was written that
        // way, and the mutation check is what caught it.
        $control = $constraint->operator('isAfter')?->setting('date')?->component($constraint);

        expect($control)->toBeInstanceOf(DateTimePicker::class);

        $format = $control->storageFormat();
        $fromThatControl = (new DateTimeImmutable('2026-06-01 10:00:00'))->format($format);

        expect(RuleTree::fromState(
            [['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => $fromThatControl]]],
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

/**
 * THE TEMPORAL CONTRACT AT DEPTH (the depth-coverage sweep, 2026-08-17).
 *
 * The sweep's charter listed eight field types exercised only at top level. Two
 * of the eight have since closed (Hidden and KeyValue, the latter by ADR-0063
 * D5) and six were still open, and rather than write eighteen cells the triage
 * grouped them by the CONTRACT depth can break. Compound state already has a
 * representative at depth (KeyValue), booleans have one via Checkbox in a wizard
 * step, options have two via Radio and Select. The temporal storage format had
 * NONE at any depth, and it is the highest-stakes of the four: ADR-0066 found a
 * live end-to-end defect in exactly this contract, surviving because no test
 * anywhere pinned a picker's storage string.
 *
 * What makes these non-tautological is which paths they traverse. An expanded
 * item and the wildcard template are two separate serialization paths through
 * ADR-0043's item expansion, so a format derived per instance could agree with
 * itself flat and still diverge between them. The test reads both.
 */
describe('the storage format survives depth', function (): void {
    it('derives the same format inside a repeater item as it does flat', function (): void {
        $field = Repeater::make('shifts')->schema([
            TextInput::make('label'),
            DateTimePicker::make('starts_at'),
            TimePicker::make('break_at')->seconds(false),
        ]);

        Form::make('/p')->schema([$field])->fill([
            'shifts' => [
                ['label' => 'Morning', 'starts_at' => new DateTimeImmutable('2026-06-01 09:30:15'), 'break_at' => new DateTimeImmutable('2026-06-01 11:45:30')],
            ],
        ]);

        $node = $field->toNode();

        // The flat derivation, as the top of this file already pins it, is the
        // control this comparison is against rather than a second expectation.
        expect(DateTimePicker::make('x')->storageFormat())->toBe('Y-m-d H:i:s')
            ->and(TimePicker::make('y')->seconds(false)->storageFormat())->toBe('H:i');

        // And the same two strings at depth, addressed by name rather than by a
        // positional index chain.
        SchemaAssertions::assertSchemaStateSet($node, [
            'shifts.0.starts_at' => '2026-06-01 09:30:15',
            'shifts.0.break_at' => '11:45',
        ]);

        // seconds(false) shortened what is STORED, at depth, which is the half of
        // ADR-0066's breaking change that a display-only reading would miss.
        SchemaAssertions::assertSchemaComponentExists(
            $node,
            'shifts.0.break_at',
            static fn (array $c): bool => ! str_contains((string) ($c['props']['default'] ?? ''), ':30'),
        );
    });

    it('gives the wildcard template the same contract and no borrowed value', function (): void {
        $field = Repeater::make('shifts')->schema([
            DateTimePicker::make('starts_at'),
        ]);

        Form::make('/p')->schema([$field])->fill([
            'shifts' => [['starts_at' => new DateTimeImmutable('2026-06-01 09:30:15')]],
        ]);

        $node = $field->toNode();

        // The template is reached through a SLOT, which is the traversal a
        // positional walk over `children` misses entirely.
        SchemaAssertions::assertSchemaComponentExists($node, 'shifts.*.starts_at');

        // A row the reader adds starts empty rather than inheriting item 0's
        // moment — the ADR-0063 shared-default landmine, in the temporal field.
        SchemaAssertions::assertSchemaComponentExists(
            $node,
            'shifts.*.starts_at',
            static fn (array $c): bool => ! array_key_exists('default', $c['props']),
        );

        // The positive control for that suppression: the expanded item DOES
        // carry it, so the template's emptiness is canonical form and not a
        // fill that never ran.
        SchemaAssertions::assertSchemaStateSet($node, ['shifts.0.starts_at' => '2026-06-01 09:30:15']);
    });

    it('derives the same format inside a wizard step', function (): void {
        // The second nesting kind. A step is a concealing container (ADR-0032),
        // so a field inside one travels a different path from a field beside it.
        $picker = DatePicker::make('due_on');

        $wizard = Wizard::make()->steps([
            Step::make('When')->schema([$picker, TimePicker::make('at')]),
        ]);

        Form::make('/p')->schema([$wizard])->fill([
            'due_on' => new DateTimeImmutable('2026-06-01 09:30:15'),
            'at' => new DateTimeImmutable('2026-06-01 09:30:15'),
        ]);

        $node = $wizard->toNode();

        SchemaAssertions::assertSchemaStateSet($node, [
            // A date-only value has exactly one legal shape (ADR-0066 refuses
            // format() on DatePicker outright), and depth does not change it.
            'due_on' => '2026-06-01',
            'at' => '09:30:15',
        ]);
    });

    it('finds nothing under a name no field carries, so the walk can fail', function (): void {
        // The can-fail proof for the three assertions above: the finder returns
        // null rather than the first node it happens to reach.
        $field = Repeater::make('shifts')->schema([DateTimePicker::make('starts_at')]);

        SchemaAssertions::assertSchemaComponentDoesNotExist($field->toNode(), 'shifts.0.ends_at');
        SchemaAssertions::assertSchemaComponentDoesNotExist($field->toNode(), 'starts_at');
    });
});
