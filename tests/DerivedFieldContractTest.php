<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Uploads\Upload;

/**
 * Every format rule is run against the string the renderer writes, copied from the renderer
 * source each case cites, beside a value the control cannot produce, so the rule is shown doing
 * the work.
 */

/**
 * The errors a composing request would report for one field, keyed as Laravel keys them.
 *
 * @param  Closure(): Field  $field
 * @param  array<string, mixed>  $body
 * @return array<string, list<string>>
 */
function contractErrors(Closure $field, array $body): array
{
    $form = Form::make('/x')->schema([$field()]);
    $request = Request::create('/x', 'POST', $body);

    return Validator::make($body, $form->getValidationRules($request), $form->getValidationMessages($request), $form->getValidationAttributes($request))
        ->errors()->toArray();
}

/** @param  Closure(): Field  $field */
function accepts(Closure $field, mixed $value, string $name = 'at'): bool
{
    return contractErrors($field, [$name => $value]) === [];
}

describe('date and time pickers derive date_format from the storage format the renderer writes', function (): void {
    // vue3/src/lib/temporalFields.ts: composeStorage() and toStorage() write
    // `${date}${separator}${HH:MM[:SS]}`, the separator and precision read off the wire format.
    it('accepts each picker\'s own stored shape and refuses the neighbouring one', function (Closure $field, string $written, string $neighbour): void {
        expect(accepts($field, $written))->toBeTrue()
            ->and(accepts($field, $neighbour))->toBeFalse()
            ->and(accepts($field, ''))->toBeTrue();
    })->with([
        'date' => [fn (): Field => DatePicker::make('at'), '2026-08-14', '14/08/2026'],
        'date time' => [fn (): Field => DateTimePicker::make('at'), '2026-08-14 13:45:30', '2026-08-14T13:45:30'],
        'date time, minutes' => [fn (): Field => DateTimePicker::make('at')->seconds(false), '2026-08-14 13:45', '2026-08-14 13:45:30'],
        'date time, T form' => [fn (): Field => DateTimePicker::make('at')->format('Y-m-d\TH:i:s'), '2026-08-14T13:45:30', '2026-08-14 13:45:30'],
        'time' => [fn (): Field => TimePicker::make('at'), '13:45:30', '13:45'],
        'time, minutes' => [fn (): Field => TimePicker::make('at')->seconds(false), '13:45', '13:45:30'],
    ]);

    it('derives the date bounds, the upper one running to the end of its day as the renderer lets it', function (): void {
        // OrielDateTimePicker.vue: nativeMax is `${maxDate}T23:59:59`, so the last day is pickable
        // whole.
        $date = fn (): Field => DatePicker::make('at')->minDate('2026-01-10')->maxDate('2026-01-20');
        $moment = fn (): Field => DateTimePicker::make('at')->minDate('2026-01-10')->maxDate('2026-01-20');

        expect(accepts($date, '2026-01-10'))->toBeTrue()
            ->and(accepts($date, '2026-01-20'))->toBeTrue()
            ->and(accepts($date, '2026-01-09'))->toBeFalse()
            ->and(accepts($date, '2026-01-21'))->toBeFalse()
            ->and(accepts($moment, '2026-01-10 00:00:00'))->toBeTrue()
            ->and(accepts($moment, '2026-01-20 23:59:59'))->toBeTrue()
            ->and(accepts($moment, '2026-01-09 23:59:59'))->toBeFalse()
            ->and(accepts($moment, '2026-01-21 00:00:00'))->toBeFalse();
    });

    it('resolves a closure bound, and derives nothing without one', function (): void {
        expect(accepts(fn (): Field => DatePicker::make('at')->minDate(fn (): DateTimeInterface => new DateTimeImmutable('2026-01-10 15:00')), '2026-01-09'))->toBeFalse()
            ->and(accepts(fn (): Field => DatePicker::make('at'), '1999-01-09'))->toBeTrue();
    });
});

describe('dates and numbers reach default() and the date bounds as a fill already took them', function (): void {
    it('formats a date instance for the bounds, a closure\'s answer included', function (): void {
        $props = DatePicker::make('at')
            ->minDate(new DateTimeImmutable('2026-01-10 15:00'))
            ->maxDate(fn (): DateTimeInterface => Carbon::parse('2026-02-01 08:00'))
            ->defaultFocusedDate(new DateTimeImmutable('2026-01-15'))
            ->toNode()['props'];

        expect($props)->toMatchArray(['minDate' => '2026-01-10', 'maxDate' => '2026-02-01', 'defaultFocusedDate' => '2026-01-15'])
            ->and(DateTimePicker::make('at')->maxDate('2026-02-01')->toNode()['props']['maxDate'])->toBe('2026-02-01');
    });

    it('formats a date instance default into each picker\'s storage format', function (): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');

        expect(DatePicker::make('at')->default($moment)->toNode()['props']['default'])->toBe('2026-08-14')
            ->and(DateTimePicker::make('at')->seconds(false)->default($moment)->toNode()['props']['default'])->toBe('2026-08-14 13:45')
            ->and(TimePicker::make('at')->default(fn (): DateTimeInterface => $moment)->toNode()['props']['default'])->toBe('13:45:30')
            ->and(DatePicker::make('at')->default('2026-08-14')->toNode()['props']['default'])->toBe('2026-08-14');
    });

    it('formats a date instance default in the shape the field ends up with, whatever the call order', function (): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');
        $fields = [
            DateTimePicker::make('at')->default($moment)->seconds(false),
            DateTimePicker::make('at')->default($moment)->seconds(false)->format('Y-m-d\TH:i'),
            TimePicker::make('at')->default($moment)->seconds(false),
        ];

        foreach ($fields as $field) {
            $drawn = $field->toNode()['props']['default'];

            expect(Validator::make(['at' => $drawn], ['at' => $field->getValidationRules()])->passes())->toBeTrue("default {$drawn} fails its own rule");
        }

        expect($fields[0]->toNode()['props']['default'])->toBe('2026-08-14 13:45');
    });

    it('seeds a form\'s state with the formatted date instance default, as the draw formats it', function (): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');
        $form = Form::make('/save')->schema([DateTimePicker::make('at')->default($moment)->seconds(false)]);

        expect($form->callState([])->get('at'))->toBe('2026-08-14 13:45');
    });

    it('hands a closure the formatted date instance default as its state when no state was posted', function (): void {
        $moment = new DateTimeImmutable('2026-08-14 13:45:30');
        $field = DateTimePicker::make('at')->default($moment)->seconds(false)->label(static fn (mixed $state): string => 'At '.$state);

        expect($field->toNode()['props']['label'])->toBe('At 2026-08-14 13:45');
    });

    it('stringifies a number or a Stringable default on a text field', function (): void {
        expect(TextInput::make('qty')->default(5)->toNode()['props']['default'])->toBe('5')
            ->and(TextInput::make('rate')->default(2.5)->toNode()['props']['default'])->toBe('2.5')
            ->and(Textarea::make('note')->default(str('hello'))->toNode()['props']['default'])->toBe('hello')
            ->and(TextInput::make('qty')->default('')->toNode()['props'])->not->toHaveKey('default');
    });

    it('reshapes a filled string the storage format would refuse, in the app timezone, and keeps one it cannot read', function (): void {
        config(['app.timezone' => 'Pacific/Auckland']);
        $filled = fn (Field $field, string $value): mixed => Form::make('/x')->schema([$field])->fill(['at' => $value])->toNode()['children'][0]['props']['default'] ?? null;

        // A `date` cast through attributesToArray() serializes in UTC: midnight in Auckland is noon
        // the day before.
        expect($filled(DatePicker::make('at'), '2026-08-13T12:00:00.000000Z'))->toBe('2026-08-14')
            ->and($filled(TimePicker::make('at')->seconds(false), '10:00:00'))->toBe('10:00')
            ->and($filled(DateTimePicker::make('at'), '2026-08-14 13:45:30'))->toBe('2026-08-14 13:45:30')
            ->and($filled(DatePicker::make('at'), 'not a date'))->toBe('not a date');
    });
});

describe('a list or a map field derives array', function (): void {
    it('refuses a forged scalar and takes what the control writes', function (): void {
        expect(accepts(fn (): Field => TagsInput::make('at'), ['urgent', 'later']))->toBeTrue()
            ->and(accepts(fn (): Field => TagsInput::make('at'), 'urgent'))->toBeFalse()
            ->and(accepts(fn (): Field => KeyValue::make('at'), ['env' => 'prod']))->toBeTrue()
            ->and(accepts(fn (): Field => KeyValue::make('at'), 'prod'))->toBeFalse();
    });
});

describe('boolean() derives boolean in place of the option whitelist', function (): void {
    // The option values are the integers 1 and 0 (OptionList keeps their type), which the controls
    // submit.
    it('takes 1, 0 and a JSON boolean, and refuses anything else', function (Closure $field): void {
        expect(accepts($field, 1))->toBeTrue()
            ->and(accepts($field, 0))->toBeTrue()
            ->and(accepts($field, false))->toBeTrue()
            ->and(accepts($field, 2))->toBeFalse()
            ->and(accepts($field, 'maybe'))->toBeFalse();
    })->with([
        'radio' => [fn (): Field => Radio::make('at')->boolean()],
        'toggle buttons' => [fn (): Field => ToggleButtons::make('at')->boolean()],
        'select' => [fn (): Field => Select::make('at')->boolean()],
    ]);

    it('keeps the whitelist on ordinary options, the positive control', function (): void {
        expect(accepts(fn (): Field => Radio::make('at')->options([1 => 'One', 0 => 'Zero']), 1))->toBeTrue()
            ->and(accepts(fn (): Field => Radio::make('at')->options([1 => 'One', 0 => 'Zero']), false))->toBeFalse();
    });
});

describe('Select::boolean()', function (): void {
    it('offers 1 and 0 labelled from the chrome, with v5\'s placeholder', function (): void {
        $props = Select::make('active')->boolean()->toNode()['props'];

        expect($props['options'])->toBe([['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']])
            ->and($props['placeholder'])->toBe('-')
            ->and(Select::make('active')->boolean('On', 'Off', 'Pick')->toNode()['props'])
            ->toMatchArray(['options' => [['value' => 1, 'label' => 'On'], ['value' => 0, 'label' => 'Off']], 'placeholder' => 'Pick']);
    });

    it('refuses multiple() beside it, where the two values exclude each other', function (): void {
        expect(fn () => Select::make('active')->boolean()->multiple()->toNode())
            ->toThrow(InvalidArgumentException::class, 'The select "active" declares boolean() with multiple(); the two values are mutually exclusive, so a multi-select over them cannot mean anything.');
    });
});

describe('minItems() and maxItems() on a multiple select and a checkbox list', function (): void {
    it('derive array, min and max, and keep the counts off the wire', function (Closure $field): void {
        expect(accepts($field, ['a']))->toBeTrue()
            ->and(accepts($field, ['a', 'b', 'c']))->toBeFalse()
            ->and(accepts($field, []))->toBeFalse()
            ->and($field()->toNode()['props'])->not->toHaveKeys(['minItems', 'maxItems']);
    })->with([
        'select' => [fn (): Field => Select::make('at')->multiple()->options(['a' => 'A', 'b' => 'B', 'c' => 'C'])->minItems(1)->maxItems(2)],
        'checkbox list' => [fn (): Field => CheckboxList::make('at')->options(['a' => 'A', 'b' => 'B', 'c' => 'C'])->minItems(fn (): int => 1)->maxItems(2)],
    ]);

    it('refuses a count on a single select, which holds one value', function (): void {
        expect(fn () => Select::make('status')->options(['a' => 'A'])->maxItems(2)->toNode())
            ->toThrow(InvalidArgumentException::class, 'The select "status" declares maxItems() without multiple(); a single select holds one value, so there is no count to bound.')
            ->and(contractErrors(fn (): Field => Select::make('at')->options(['a' => 'A']), ['at' => 'a']))->toBe([]);
    });
});

describe('a file upload derives SignedUpload and its file counts', function (): void {
    beforeEach(function (): void {
        Storage::fake('local');
        Storage::fake('public');
    });

    // vue3/src/components/OrielFileUpload.vue: `model.value = props.multiple === true ? tokens :
    // (tokens[0] ?? "")`.
    it('takes the token the endpoint issued for this field and refuses any other string', function (): void {
        $token = Upload::receive(UploadedFile::fake()->create('brief.pdf'), 'at')->value;
        $other = Upload::receive(UploadedFile::fake()->create('brief.pdf'), 'elsewhere')->value;
        $field = fn (): Field => FileUpload::make('at')->uploadUrl('/upload');

        expect(accepts($field, $token))->toBeTrue()
            ->and(accepts($field, ''))->toBeTrue()
            ->and(contractErrors($field, ['at' => $other]))->toBe(['at' => [__('oriel::validation.upload_invalid', ['attribute' => 'at'])]])
            ->and(accepts($field, 'forged'))->toBeFalse();
    });

    it('verifies against the binding an endpoint chose instead of the field name, as an import action\'s', function (): void {
        $bound = Upload::receive(UploadedFile::fake()->create('rows.csv'), 'oriel-import:Members')->value;
        $named = Upload::receive(UploadedFile::fake()->create('rows.csv'), 'at')->value;
        $field = fn (): Field => FileUpload::make('at')->uploadUrl('/upload')->uploadBinding('oriel-import:Members');

        expect(accepts($field, $bound))->toBeTrue()
            ->and(accepts($field, $named))->toBeFalse()
            ->and(accepts(fn (): Field => FileUpload::make('at')->uploadUrl('/upload'), $bound))->toBeFalse();
    });

    it('takes a list of tokens under multiple(), bounded by the file counts, each token checked', function (): void {
        $tokens = array_map(fn (): string => Upload::receive(UploadedFile::fake()->create('a.pdf'), 'at')->value, range(1, 3));
        $field = fn (): Field => FileUpload::make('at')->uploadUrl('/upload')->multiple()->minFiles(1)->maxFiles(2);

        expect(accepts($field, array_slice($tokens, 0, 2)))->toBeTrue()
            ->and(accepts($field, $tokens))->toBeFalse()
            ->and(accepts($field, $tokens[0]))->toBeFalse()
            ->and(contractErrors($field, ['at' => [$tokens[0], 'forged']]))->toHaveKey('at.1')->not->toHaveKey('at.0');
    });
});

describe('FileUpload::validateUpload() checks the file against the declaration', function (): void {
    it('returns a file that meets the declared type, size and ratio', function (): void {
        $field = FileUpload::make('avatar')->uploadUrl('/upload')->acceptedFileTypes(['image/png'])->maxSize(100)->imageAspectRatio('1:1');
        $file = UploadedFile::fake()->image('face.png', 40, 40);

        expect($field->validateUpload(Request::create('/upload', 'POST', files: ['file' => $file])))->toBe($file);
    });

    it('refuses what the declaration does not allow, naming the key', function (FileUpload $field, ?UploadedFile $file): void {
        try {
            $field->validateUpload(Request::create('/upload', 'POST', files: $file === null ? [] : ['file' => $file]));
            $this->fail('The upload was accepted.');
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['file']);
        }
    })->with([
        'no file' => [FileUpload::make('a')->uploadUrl('/u'), null],
        'wrong type' => [FileUpload::make('a')->uploadUrl('/u')->acceptedFileTypes(['image/png']), UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
        'not an image' => [FileUpload::make('a')->uploadUrl('/u')->image(), UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
        'too large' => [FileUpload::make('a')->uploadUrl('/u')->maxSize(1), UploadedFile::fake()->create('a.pdf', 5)],
        'too small' => [FileUpload::make('a')->uploadUrl('/u')->minSize(10), UploadedFile::fake()->create('a.pdf', 1)],
        'wrong ratio' => [FileUpload::make('a')->uploadUrl('/u')->imageAspectRatio(['1:1', '4:3']), UploadedFile::fake()->image('a.png', 100, 40)],
    ]);
});

describe('phone, currency and colour derive the shape their control writes', function (): void {
    // vue3/src/components/OrielPhone.vue: `model.value = digits === "" ? "" :
    // `${selectedDial.value}${digits}``.
    it('takes the canonical E.164 string the phone field writes', function (): void {
        $field = fn (): Field => Phone::make('at');

        expect(accepts($field, '+64211234567'))->toBeTrue()
            ->and(accepts($field, ''))->toBeTrue()
            ->and(accepts($field, '021 123 4567'))->toBeFalse()
            ->and(accepts($field, '+64 21 123'))->toBeFalse();
    });

    // vue3/src/components/OrielCurrency.vue: `model.value = value.toFixed(places.value)`, never
    // below zero unless allowNegative() lifts the control's `valueRange`.
    it('takes the fixed-point amount the currency field writes', function (): void {
        $field = fn (): Field => Currency::make('at');
        $places = fn (): Field => Currency::make('at')->decimalPlaces(2);

        expect(accepts($field, '1234.50'))->toBeTrue()
            ->and(accepts($field, '1234'))->toBeTrue()
            ->and(accepts($field, 'abc'))->toBeFalse()
            ->and(accepts($field, '-12.00'))->toBeFalse()
            ->and(accepts(fn (): Field => Currency::make('at')->allowNegative(), '-12.00'))->toBeTrue()
            ->and(accepts($places, '1234.50'))->toBeTrue()
            ->and(accepts($places, '1.234'))->toBeFalse();
    });

    // vue3/src/lib/colorFormat.ts formatColor(): `#rrggbb[aa]`, `rgb(r, g, b)`, `rgba(r, g, b, a)`
    // with the alpha rounded to three places, and `hsl(h, s%, l%)` with whole numbers.
    it('takes the string the swatch writes in each format and refuses the others', function (Closure $field, array $written, array $refused): void {
        foreach ($written as $value) {
            expect(accepts($field, $value))->toBeTrue("{$value} should pass");
        }

        foreach ($refused as $value) {
            expect(accepts($field, $value))->toBeFalse("{$value} should fail");
        }
    })->with([
        'hex' => [fn (): Field => ColorPicker::make('at'), ['#0f172a', '#0f172ae6', '#fff'], ['0f172a', 'rgb(15, 23, 42)', '#0f172g']],
        'rgb' => [fn (): Field => ColorPicker::make('at')->rgb(), ['rgb(15, 23, 42)', 'rgb(255,0,0)'], ['rgb(256, 0, 0)', '#0f172a', 'rgba(15, 23, 42, 1)']],
        'rgba' => [fn (): Field => ColorPicker::make('at')->rgba(), ['rgba(15, 23, 42, 0.9)', 'rgba(15, 23, 42, 1)', 'rgba(0, 0, 0, 0.125)'], ['rgba(15, 23, 42, 2)', 'rgb(15, 23, 42)']],
        'hsl' => [fn (): Field => ColorPicker::make('at')->hsl(), ['hsl(222, 47%, 11%)', 'hsl(360, 100%, 0%)'], ['hsl(361, 0%, 0%)', 'hsl(222, 47, 11)']],
    ]);
});

describe('a range slider derives its handle spacing', function (): void {
    // vue3/src/lib/slider.ts maps minDifference to noUiSlider's margin and maxDifference to its
    // limit; constrained handles never pass each other.
    it('takes handles the slider can place and refuses the rest, naming the bound', function (): void {
        $field = fn (): Field => Slider::make('at')->default([20, 80])->minDifference(10)->maxDifference(50);

        expect(accepts($field, [20, 30]))->toBeTrue()
            ->and(accepts($field, [20, 70]))->toBeTrue()
            ->and(contractErrors($field, ['at' => [20, 25]]))->toBe(['at' => ['The at handles must be at least 10 apart.']])
            ->and(contractErrors($field, ['at' => [20, 80]]))->toBe(['at' => ['The at handles must be at most 50 apart.']])
            ->and(accepts($field, [40, 30]))->toBeFalse()
            ->and(accepts(fn (): Field => Slider::make('at')->default([20, 80]), [40, 30]))->toBeTrue();
    });
});

describe('a block\'s own maxItems() is enforced under composition', function (): void {
    it('refuses more blocks of a type than it allows, and counts each type apart', function (): void {
        $field = fn (): Field => Builder::make('at')->blocks([
            Block::make('hero')->maxItems(1)->schema([TextInput::make('title')]),
            Block::make('text')->schema([TextInput::make('body')]),
        ]);
        $hero = ['type' => 'hero', 'data' => ['title' => 'Hi']];
        $text = ['type' => 'text', 'data' => ['body' => 'Hello']];

        expect(accepts($field, [$hero, $text, $text]))->toBeTrue()
            ->and(contractErrors($field, ['at' => [$hero, $text, $hero]]))->toBe(['at' => ['The at field must not have more than 1 Hero blocks.']]);
    });
});

describe('a checkbox or toggle takes v5\'s accepted() and declined()', function (): void {
    it('derives the rule, so the posted boolean decides', function (Closure $field): void {
        expect(accepts(fn (): Field => $field()->accepted(), true))->toBeTrue()
            ->and(accepts(fn (): Field => $field()->accepted(), false))->toBeFalse()
            ->and(accepts(fn (): Field => $field()->declined(), false))->toBeTrue()
            ->and(accepts(fn (): Field => $field()->declined(), true))->toBeFalse()
            ->and(accepts(fn (): Field => $field()->accepted(fn (): bool => false), false))->toBeTrue();
    })->with([
        'checkbox' => [fn (): Field => Checkbox::make('at')],
        'toggle' => [fn (): Field => Toggle::make('at')],
    ]);
});

describe('closure setters a field carries scalar only until now', function (): void {
    it('resolves Textarea::rows() at serialization', function (): void {
        expect(Textarea::make('note')->rows(fn (): int => 6)->toNode()['props']['rows'])->toBe(6);
    });

    it('resolves FileUpload::disk() where the fill reads it', function (): void {
        Storage::fake('public');
        Storage::disk('public')->put('contracts/a.pdf', 'pdf');

        $node = Form::make('/x')->schema([FileUpload::make('contract')->uploadUrl('/u')->disk(fn (): string => 'public')])
            ->fill(['contract' => 'contracts/a.pdf'])
            ->toNode()['children'][0]['props'];

        expect($node['files'][0]['name'])->toBe('a.pdf')
            ->and(Upload::verify($node['default'], 'contract'))->not->toBeNull();
    });
});

describe('MarkdownEditor stores its attachments', function (): void {
    it('stores a validated attachment publicly on the declared disk and directory and answers its URL', function (): void {
        Storage::fake('public');
        config(['filesystems.default' => 'local']);
        $path = tempnam(sys_get_temp_dir(), 'oriel');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        // No disk declared: Laravel's private `local` disk becomes `public`, as v5 rules.
        $answer = MarkdownEditor::make('body')->fileAttachmentsUsing('/attach')->fileAttachmentsDirectory('notes')
            ->saveUploadedFileAttachment(new UploadedFile($path, 'shot.html', null, null, true));

        $stored = Storage::disk('public')->allFiles('notes');

        expect($stored)->toHaveCount(1)
            ->and($stored[0])->toEndWith('.png')
            ->and($answer)->toBe(['url' => Storage::disk('public')->url($stored[0])]);
    });

    it('refuses a file outside the accepted types before storing anything', function (): void {
        Storage::fake('public');

        expect(fn () => MarkdownEditor::make('body')->fileAttachmentsUsing('/attach')->fileAttachmentsDisk('public')
            ->saveUploadedFileAttachment(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')))
            ->toThrow(ValidationException::class)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });
});

describe('KeyValue placeholders', function (): void {
    it('emits each placeholder only when set, so the labels stand in by default', function (): void {
        expect(KeyValue::make('meta')->keyPlaceholder('e.g. env')->valuePlaceholder(fn (): string => 'e.g. prod')->toNode()['props'])
            ->toMatchArray(['keyPlaceholder' => 'e.g. env', 'valuePlaceholder' => 'e.g. prod'])
            ->and(KeyValue::make('meta')->toNode()['props'])->not->toHaveKeys(['keyPlaceholder', 'valuePlaceholder'])
            ->and(KeyValue::make('meta')->keyPlaceholder('x')->keyPlaceholder(null)->toNode()['props'])->not->toHaveKey('keyPlaceholder');
    });
});
