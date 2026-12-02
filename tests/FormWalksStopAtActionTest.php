<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;

// An action's modal draws and posts outside the form that holds the action, so the form's own
// walks (names, rules, writable paths, the save's field names) end at the action, as the
// reactive walk already does. Without that stop a header action's modal field that shares a
// page field's name makes the page throw, and a modal field's rules and disabled state reach the
// page form.

/** The page form's own `note`, and a header action whose modal asks for a `note` of its own. */
function fwsForm(?Textarea $modalNote = null): Form
{
    return Form::make('/fws')->schema([
        Section::make('S')
            ->headerActions([Action::make('Reject')->key('reject')->action('/fws/reject')->schema([$modalNote ?? Textarea::make('note')])])
            ->schema([TextInput::make('note')->maxLength(5)]),
    ]);
}

it('draws a form whose header action modal reuses a field name of the form', function (): void {
    $node = fwsForm()->toNode();

    expect($node['children'][0]['children'][0]['props']['name'])->toBe('note');
});

it('keeps a modal field\'s rules, attribute and messages out of the form that holds the action', function (): void {
    $form = fwsForm(Textarea::make('reason')->required()->validationAttribute('why')->validationMessages(['required' => 'Say why']));
    $request = Request::create('/fws', 'POST');

    expect($form->getValidationRules($request))->toHaveKey('note')->not->toHaveKey('reason')
        ->and($form->getValidationAttributes($request))->not->toHaveKey('reason')
        ->and($form->getValidationMessages($request))->not->toHaveKey('reason.required');
});

it('keeps a disabled modal field of the same name from unwriting the form\'s own field', function (): void {
    $form = fwsForm(Textarea::make('note')->disabled());

    expect($form->withoutUnwritablePaths(Request::create('/fws', 'POST', ['note' => 'hi']), ['note' => 'hi']))->toBe(['note' => 'hi']);
});

it('keeps a modal field out of the names a save may write', function (): void {
    $form = Form::make('/fws')->saveUsing('/fws/save')->saveWithoutAuthorization()->schema([
        TextInput::make('title')->savesOnChange(),
        Action::make('Reject')->key('reject')->action('/fws/reject')->schema([Textarea::make('reason')]),
    ]);

    expect($form->savableFieldNames())->toBe(['title'])
        ->and($form->declaredFieldNames())->toBe(['title']);
});

it('fills a modal field from nothing the page\'s record holds, even under the page\'s own field name', function (): void {
    $modal = TextInput::make('note');
    $form = Form::make('/fws')->schema([
        TextInput::make('note'),
        Section::make('S')->headerActions([Action::make('Reject')->key('reject')->action('/fws/reject')->schema([$modal])])->schema([TextInput::make('title')]),
    ]);

    $form->fill(['note' => 'from the record']);

    expect($form->toNode()['children'][0]['props']['default'])->toBe('from the record')
        ->and($modal->toNode()['props'])->not->toHaveKey('default');
});

it('leaves a deferring container\'s action modal fields out of the names it withholds', function (): void {
    $state = FormState::make(['title' => 'Kept']);
    Form::make('/fws')->schema([
        TextInput::make('title'),
        TextInput::make('note')->default('page default'),
        Section::make('S')->key('s')->deferLoading()->schema([
            Action::make('Reject')->key('reject')->action('/fws/reject')->schema([TextInput::make('note')]),
        ]),
    ])->operation(Operation::Create)->state($state)->toNode();

    expect($state->all())->not->toHaveKey('note');
});
