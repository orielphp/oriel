<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type as MorphToSelectType;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;

// The places that read a bool option's closure answer (v5: `(bool) $this->evaluate(...)`, or a
// truthiness test) take any answer, as the wire does: 'yes' and 1 are on, 0 and '' are off.

dataset('truthyAndFalsyAnswers', [
    'a truthy string' => ['yes', true],
    'an int 1' => [1, true],
    'an int 0' => [0, false],
    'an empty string' => ['', false],
]);

it('disables a field by a closure that answers any truthy value', function (mixed $answer, bool $on): void {
    expect(TextInput::make('a')->disabled(fn () => $answer)->isDisabled())->toBe($on);
})->with('truthyAndFalsyAnswers');

it('disables what a container holds by a closure that answers any truthy value', function (mixed $answer, bool $on): void {
    $field = TextInput::make('a');
    Section::make('s')->schema([$field])->disabled(fn () => $answer);

    expect($field->isDisabled())->toBe($on);
})->with('truthyAndFalsyAnswers');

it('reads the condition of a validation rule by truthiness', function (mixed $answer, bool $on): void {
    $rules = static fn (TextInput $field): array => $field->getValidationRules();

    expect(in_array('alpha', $rules(TextInput::make('a')->rule('alpha', fn () => $answer)), true))->toBe($on)
        ->and(in_array('email', $rules(TextInput::make('a')->email(fn () => $answer)), true))->toBe($on)
        ->and(in_array('integer', $rules(TextInput::make('a')->integer(fn () => $answer)), true))->toBe($on)
        ->and(in_array('numeric', $rules(TextInput::make('a')->numeric(fn () => $answer)), true))->toBe($on)
        ->and(in_array('url', $rules(TextInput::make('a')->url(fn () => $answer)), true))->toBe($on);
})->with('truthyAndFalsyAnswers');

it('casts a number input closure to the state cast', function (mixed $answer, bool $on): void {
    expect(TextInput::make('a')->integer(fn () => $answer)->castsStateToInteger())->toBe($on);
})->with('truthyAndFalsyAnswers');

it('reads required, autofocus and dehydrated by truthiness, and null dehydrated as follow disabled', function (mixed $answer, bool $on): void {
    expect(TextInput::make('a')->required(fn () => $answer)->isRequired())->toBe($on)
        ->and(TextInput::make('a')->autofocus(fn () => $answer)->isAutofocused())->toBe($on)
        ->and(TextInput::make('a')->dehydrated(fn () => $answer)->isDehydrated())->toBe($on)
        ->and(TextInput::make('a')->uniqueValidationIgnoresRecordByDefault(fn () => $answer)->shouldUniqueValidationIgnoreRecordByDefault())->toBe($on);
})->with('truthyAndFalsyAnswers');

it('keeps a null dehydrated answer meaning follow disabled()', function (): void {
    expect(TextInput::make('a')->dehydrated(fn () => null)->isDehydrated())->toBeTrue()
        ->and(TextInput::make('a')->disabled()->dehydrated(fn () => null)->isDehydrated())->toBeFalse();
});

it('reads a currency allowNegative closure by truthiness', function (mixed $answer, bool $on): void {
    expect(in_array('min:0', Currency::make('a')->allowNegative(fn () => $answer)->getValidationRules(), true))->toBe(! $on);
})->with('truthyAndFalsyAnswers');

it('validates each chosen value of a multiple select by truthiness', function (mixed $answer, bool $on): void {
    $select = Select::make('a')->options(['x' => 'X'])->multiple(fn () => $answer);

    expect($select->getNestedRecursiveValidationRules() !== [])->toBe($on);
})->with('truthyAndFalsyAnswers');

it('draws a rich editor without a toolbar for a truthy disableAllToolbarButtons answer', function (mixed $answer, bool $on): void {
    $props = richEditorProps(RichEditor::make('body')->disableAllToolbarButtons(fn () => $answer));

    expect(($props['toolbarButtons'] ?? null) === [])->toBe($on);
})->with('truthyAndFalsyAnswers');

it('turns file attachments on by truthiness and lets null follow the endpoint', function (mixed $answer, bool $on): void {
    expect(RichEditor::make('b')->fileAttachmentsUsing('/a')->fileAttachments(fn () => $answer)->hasFileAttachments())->toBe($on)
        ->and(MarkdownEditor::make('b')->fileAttachments(fn () => $answer)->hasFileAttachments())->toBe($on);
})->with('truthyAndFalsyAnswers');

it('lets a null fileAttachments answer follow the endpoint', function (): void {
    expect(RichEditor::make('b')->fileAttachmentsUsing('/a')->fileAttachments(fn () => null)->hasFileAttachments())->toBeTrue()
        ->and(RichEditor::make('b')->fileAttachments(fn () => null)->hasFileAttachments())->toBeFalse();
});

it('shows a time picker seconds by truthiness and keeps null as shown', function (mixed $answer, bool $on): void {
    $format = static fn (mixed $seconds): string => TimePicker::make('t')->seconds(fn () => $seconds)->storageFormat();

    expect($format($answer))->toBe($on ? 'H:i:s' : 'H:i')
        ->and($format(null))->toBe('H:i:s');
})->with('truthyAndFalsyAnswers');

it('refuses a non image upload by truthiness of image()', function (mixed $answer, bool $on): void {
    $field = FileUpload::make('a')->uploadUrl('/up')->image(fn () => $answer);
    $request = Request::create('/up', 'POST', files: ['file' => UploadedFile::fake()->create('a.txt', 1, 'text/plain')]);
    $refused = false;

    try {
        $field->validateUpload($request);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBe($on);
})->with('truthyAndFalsyAnswers');

it('draws a morph to select by truthiness', function (mixed $answer, bool $on): void {
    $picker = MorphToSelect::make('assignable')
        ->types([MorphToSelectType::make(FixtureProject::class)->label('Project'), MorphToSelectType::make(FixtureTask::class)->label('Task')])
        ->typeSelectToggleButtons(fn () => $answer)
        ->required(fn () => $answer)
        ->searchable(fn () => $answer);
    $nodes = Form::make('/tasks')->reactive('/tasks/_oriel/reactive')->schema([$picker])->toNode();

    $types = array_column($nodes['children'][0]['children'] ?? [], 'type');

    expect(in_array('toggle-buttons', $types, true))->toBe($on);
})->with('truthyAndFalsyAnswers');

it('keeps Table::selectable as v5 reads it, a non bool answer meaning the bulk actions decide', function (): void {
    $table = static fn (mixed $answer): Table => Table::make('t')->selectable(fn () => $answer);

    expect($table(true)->isSelectionEnabled())->toBeTrue()
        ->and($table(false)->isSelectionEnabled())->toBeFalse()
        ->and($table('yes')->isSelectionEnabled())->toBeFalse()
        ->and($table(null)->isSelectionEnabled())->toBeFalse();
});
