<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

// The non-navigating form save, its triggers, and the write boundary.

/**
 * A form carrying the elected shape: an endpoint, a declared authorization
 * decision, and one trigger, so every test below starts from something that
 * actually serializes.
 */
function savableForm(?Closure $authorize = null): Form
{
    $form = Form::make('/settings')
        ->saveUsing('/settings/save', 'patch')
        ->schema([
            Toggle::make('notifications_enabled')->savesOnChange(),
            TextInput::make('name'),
        ]);

    return $authorize === null
        ? $form->saveWithoutAuthorization()
        : $form->authorizeSaveUsing($authorize);
}

function saveRequest(array $body, ?Authenticatable $viewer = null): Request
{
    $request = Request::create('/settings/save', 'PATCH', $body);

    if ($viewer !== null) {
        $request->setUserResolver(fn (): Authenticatable => $viewer);
    }

    return $request;
}

// ---- The endpoint pair on the wire ----

it('emits no save block until the author declares an endpoint', function (): void {
    $props = Form::make('/settings')->schema([TextInput::make('name')])->toNode()['props'];

    expect($props)->not->toHaveKey('save')
        ->and(Form::make('/settings')->isSavableWithoutNavigating())->toBeFalse();
});

it('emits the save url and omits the post method at its default', function (): void {
    $post = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([Toggle::make('on')->savesOnChange()])
        ->toNode()['props']['save'];

    $patch = savableForm()->toNode()['props']['save'];

    expect($post)->toBe(['url' => '/settings/save'])
        ->and($patch)->toBe(['url' => '/settings/save', 'method' => 'patch']);
});

it('refuses an empty save url and a verb the non-visit seam cannot send', function (): void {
    expect(fn (): Form => Form::make('/settings')->saveUsing(''))
        ->toThrow(InvalidArgumentException::class, 'needs the URL its state posts to')
        ->and(fn (): Form => Form::make('/settings')->saveUsing('/settings/save', 'delete'))
        ->toThrow(InvalidArgumentException::class, 'post, put, patch');
});

it('never serializes the authorization decision', function (): void {
    $node = savableForm(fn (): bool => false)->toNode();

    expect(json_encode($node))->not->toContain('authorize');
});

// ---- The two triggers ----

it('emits the field trigger in both of its forms', function (): void {
    $onChange = Toggle::make('a')->savesOnChange()->toNode()['props'];
    $onBlur = TextInput::make('b')->savesOnChange(onBlur: true)->toNode()['props'];

    expect($onChange)->toHaveKey('savesOnChange')
        ->and($onChange)->not->toHaveKey('savesOnBlur')
        ->and($onBlur['savesOnChange'])->toBeTrue()
        ->and($onBlur['savesOnBlur'])->toBeTrue();
});

it('omits the field trigger when its condition resolves false', function (): void {
    $props = Toggle::make('a')->savesOnChange(condition: false)->toNode()['props'];

    expect($props)->not->toHaveKey('savesOnChange')
        ->and(Toggle::make('a')->savesOnChange(condition: false)->triggersSave())->toBeFalse();
});

it('emits the action trigger with no url of its own', function (): void {
    $props = Action::make('Save')->savesForm()->toNode()['props'];

    expect($props['savesForm'])->toBeTrue()
        ->and($props)->not->toHaveKey('url')
        ->and($props)->not->toHaveKey('action');
});

it('refuses an action that both saves its form and carries a url, in either order', function (): void {
    expect(fn (): Action => Action::make('Save')->savesForm()->url('/x'))
        ->toThrow(InvalidArgumentException::class, 'no url of its own')
        ->and(fn (): Action => Action::make('Save')->savesForm()->action('/x'))
        ->toThrow(InvalidArgumentException::class, 'no url of its own')
        ->and(fn (): Action => Action::make('Save')->url('/x')->savesForm())
        ->toThrow(InvalidArgumentException::class, 'no url of its own')
        ->and(fn (): Action => Action::make('Save')->action('/x')->savesForm())
        ->toThrow(InvalidArgumentException::class, 'no url of its own');
});

it('finds an action trigger nested in a section footer, not only beside the submit', function (): void {
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([
            Section::make()->schema([TextInput::make('name')])->footer([
                Action::make('Save')->savesForm(),
            ]),
        ]);

    expect($form->toNode()['props'])->toHaveKey('save');
});

// ---- The construction guards ----

it('refuses a trigger with no endpoint to commit to', function (): void {
    $field = Form::make('/settings')->schema([Toggle::make('a')->savesOnChange()]);
    $action = Form::make('/settings')->schema([Action::make('Save')->savesForm()]);

    expect(fn (): array => $field->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares no saveUsing() endpoint')
        ->and(fn (): array => $action->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares no saveUsing() endpoint');
});

it('refuses an endpoint nothing triggers', function (): void {
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([TextInput::make('name')]);

    expect(fn (): array => $form->toNode())
        ->toThrow(InvalidArgumentException::class, 'nothing triggers it');
});

it('refuses a save trigger drawn in a modal, which renders outside the form around it', function (Closure $modal): void {
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([Toggle::make('notifications_enabled')->savesOnChange(), $modal()]);

    expect(fn (): array => $form->toNode())
        ->toThrow(LogicException::class, 'draws a save trigger in its modal');
})->with([
    'a content modal' => [fn (): Action => Action::make('Open')->modalContent([Action::make('Save')->savesForm()])],
    'a form modal footer' => [fn (): Action => Action::make('Open')->action('/x')->schema([TextInput::make('m')])->extraModalFooterActions([Action::make('Save')->savesForm()])],
    'a form modal schema' => [fn (): Action => Action::make('Open')->action('/x')->schema([TextInput::make('m'), Action::make('Save')->savesForm()])],
    'a group in a content modal' => [fn (): Action => Action::make('Open')->modalContent([ActionGroup::make([Action::make('Save')->savesForm()])])],
    'a confirmation footer' => [fn (): Action => Action::make('Open')->action('/x')->requiresConfirmation()->extraModalFooterActions([Action::make('Save')->savesForm()])],
    'a field saving on change in a form modal' => [fn (): Action => Action::make('Open')->action('/x')->schema([TextInput::make('m')->savesOnChange()])],
]);

it('refuses a save trigger in a modal with no form around it too', function (): void {
    expect(fn (): array => Action::make('Open')->modalContent([Action::make('Save')->savesForm()])->toNode())
        ->toThrow(LogicException::class, 'draws a save trigger in its modal');
});

it('counts a trigger in the form itself and in a group there, as its own', function (): void {
    $direct = Form::make('/settings')->saveUsing('/settings/save')->saveWithoutAuthorization()->schema([TextInput::make('name'), Action::make('Save')->savesForm()]);
    $grouped = Form::make('/settings')->saveUsing('/settings/save')->saveWithoutAuthorization()->schema([TextInput::make('name'), ActionGroup::make([Action::make('Save')->savesForm()])]);

    expect($direct->toNode()['props'])->toHaveKey('save')
        ->and($grouped->toNode()['props'])->toHaveKey('save');
});

it('leaves a nested form\'s triggers to the nested form', function (): void {
    $inner = Form::make('/inner')->saveUsing('/inner/save')->saveWithoutAuthorization()->schema([TextInput::make('m'), Action::make('Save')->savesForm()]);
    $outer = Form::make('/settings')->saveUsing('/settings/save')->saveWithoutAuthorization()->schema([TextInput::make('name'), $inner]);

    expect(fn (): array => $outer->toNode())
        ->toThrow(InvalidArgumentException::class, 'nothing triggers it')
        ->and($inner->toNode()['props'])->toHaveKey('save');
});

it('refuses a save that states no authorization decision at all', function (): void {
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->schema([Toggle::make('a')->savesOnChange()]);

    expect(fn (): array => $form->toNode())
        ->toThrow(InvalidArgumentException::class, 'must also declare authorizeSaveUsing()');
});

it('refuses declaring both an authorization check and a waiver', function (): void {
    expect(fn (): Form => Form::make('/x')->authorizeSaveUsing(fn (): bool => true)->saveWithoutAuthorization())
        ->toThrow(InvalidArgumentException::class, 'never both')
        ->and(fn (): Form => Form::make('/x')->saveWithoutAuthorization()->authorizeSaveUsing(fn (): bool => true))
        ->toThrow(InvalidArgumentException::class, 'never both');
});

it('leaves a form that declares no save exactly as it was', function (): void {
    $before = Form::make('/settings')->schema([TextInput::make('name')])->toNode();

    expect($before['props'])->toBe(['action' => '/settings', 'submitLabel' => 'Submit', ...formChrome()]);
});

// ---- The authorization boundary ----

it('refuses the write when the check does not return true', function (): void {
    $form = savableForm(fn (): bool => false);

    expect(fn (): array => $form->validateSave(saveRequest(['name' => 'x'])))
        ->toThrow(AuthorizationException::class);
});

it('fails closed on a viewer-less check that answers NULL, not false', function (): void {
    // The assertion has to be about null specifically. A chain like `$viewer?->is($record->owner)`
    // answers null for a signed-out reader rather than false, and null is the value an author is
    // most likely to return by accident; a boundary that only refused `false` would let it
    // through.
    $form = savableForm(fn (?Authenticatable $viewer): ?bool => $viewer === null ? null : true);

    expect(fn (): array => $form->validateSave(saveRequest(['name' => 'x'])))
        ->toThrow(AuthorizationException::class);
});

it('refuses every non-true answer, not only false and null', function (): void {
    // A truthy non-boolean is the third accident: an author returning a count, or a
    // model, would be "allowed" under a loose check.
    foreach ([false, null, 0, 1, '', 'yes', []] as $answer) {
        expect(fn (): array => savableForm(fn (): mixed => $answer)->validateSave(saveRequest(['name' => 'x'])))
            ->toThrow(AuthorizationException::class);
    }

    expect(savableForm(fn (): bool => true)->validateSave(saveRequest(['name' => 'x'])))->toBe(['name' => 'x']);
});

it('passes the viewer, the record and the request into the check', function (): void {
    $seen = [];
    $viewer = new class implements Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): int
        {
            return 7;
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): string
        {
            return '';
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return '';
        }
    };

    $form = savableForm(function (mixed $viewer, mixed $record, Request $request) use (&$seen): bool {
        $seen = [
            'viewer' => $viewer?->getAuthIdentifier(),
            'record' => $record,
            'method' => $request->getMethod(),
        ];

        return true;
    });

    $form->validateSave(saveRequest(['name' => 'x'], $viewer), 'the-record');

    expect($seen)->toBe(['viewer' => 7, 'record' => 'the-record', 'method' => 'PATCH']);
});

it('authorizes BEFORE it looks at the body, so a refusal leaks no field names', function (): void {
    // A forged key would refuse on scope too. The order is what is under test:
    // an unauthorized reader must get the authorization refusal, never the one
    // that names which fields the form would have accepted.
    $form = savableForm(fn (): bool => false);

    expect(fn (): array => $form->validateSave(saveRequest(['forged' => 1])))
        ->toThrow(AuthorizationException::class, 'not allowed to save');
});

// ---- The scope bound ----

it('returns exactly the declared fields the body carried', function (): void {
    $state = savableForm()->validateSave(saveRequest([
        'name' => 'Ada',
        'notifications_enabled' => true,
    ]));

    expect($state)->toBe(['name' => 'Ada', 'notifications_enabled' => true]);
});

it('accepts a body that omits a declared field', function (): void {
    expect(savableForm()->validateSave(saveRequest(['name' => 'Ada'])))->toBe(['name' => 'Ada']);
});

it('accepts a dotted field, which posts as a nested object, and refuses a key beside it that names no field', function (): void {
    $form = Form::make('/settings')
        ->saveUsing('/settings/save', 'patch')
        ->saveWithoutAuthorization()
        ->schema([TextInput::make('name'), TextInput::make('meta.color')->savesOnChange()]);

    expect($form->validateSave(saveRequest(['name' => 'Ada', 'meta' => ['color' => 'teal']])))->toBe(['name' => 'Ada', 'meta' => ['color' => 'teal']])
        ->and(fn (): array => $form->validateSave(saveRequest(['meta' => ['color' => 'teal', 'owner' => 1]])))
        ->toThrow(AuthorizationException::class, 'does not accept a value for meta.owner');
});

it('refuses the whole write for a key naming no declared field', function (): void {
    expect(fn (): array => savableForm()->validateSave(saveRequest(['name' => 'Ada', 'role' => 'admin'])))
        ->toThrow(AuthorizationException::class, 'does not accept a value for role');
});

it('ignores the framework keys a real body carries', function (): void {
    $state = savableForm()->validateSave(saveRequest([
        '_token' => 'abc',
        '_method' => 'PATCH',
        '_oriel_reactive' => ['state' => []],
        'name' => 'Ada',
    ]));

    expect($state)->toBe(['name' => 'Ada']);
});

it('drops a disabled field rather than refusing the body that carried it', function (): void {
    // The two tiers. A disabled field's value IS in the form state and DOES travel
    // with every honest body, so refusing would break the ordinary case; the value
    // simply never reaches the record. A key naming nothing at all still refuses
    // the whole write, and that pairing is what the two assertions here are.
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([
            Toggle::make('on')->savesOnChange(),
            TextInput::make('locked')->disabled(),
        ]);

    expect($form->savableFieldNames())->toBe(['on'])
        ->and($form->declaredFieldNames())->toBe(['on', 'locked'])
        ->and($form->validateSave(saveRequest(['on' => true, 'locked' => 'x'])))->toBe(['on' => true])
        ->and(fn (): array => $form->validateSave(saveRequest(['on' => true, 'forged' => 'x'])))
        ->toThrow(AuthorizationException::class, 'does not accept a value for forged');
});

it('declares a subtree-owning field once, under the name a body actually carries', function (): void {
    // seedComponents() treats a Repeater as a leaf, so `rows` is declared and the
    // authoring names inside its template are not. Descending would declare names
    // no body ever carries and omit the one it does.
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([
            Toggle::make('on')->savesOnChange(),
            Repeater::make('rows')->schema([
                TextInput::make('detail'),
            ]),
        ]);

    expect($form->savableFieldNames())->toBe(['on', 'rows'])
        ->and($form->validateSave(saveRequest(['rows' => [['detail' => 'a']]])))
        ->toBe(['rows' => [['detail' => 'a']]])
        ->and(fn (): array => $form->validateSave(saveRequest(['detail' => 'a'])))
        ->toThrow(AuthorizationException::class);
});

it('refuses to validate a save on a form that declares no endpoint', function (): void {
    expect(fn (): array => Form::make('/settings')->validateSave(saveRequest([])))
        ->toThrow(InvalidArgumentException::class, 'declares no saveUsing() endpoint');
});

it('states an authorization decision even when reached through the boundary', function (): void {
    // The guard runs at serialization AND at the boundary, because an app can
    // build a form for the write path without ever serializing it.
    $form = Form::make('/settings')
        ->saveUsing('/settings/save')
        ->schema([Toggle::make('a')->savesOnChange()]);

    expect(fn (): array => $form->validateSave(saveRequest(['a' => true])))
        ->toThrow(InvalidArgumentException::class, 'must also declare authorizeSaveUsing()');
});

it('keeps the select trigger usable, since a select is the other settings shape', function (): void {
    $props = Select::make('visibility')
        ->options(['a' => 'A'])
        ->savesOnChange()
        ->toNode()['props'];

    expect($props['savesOnChange'])->toBeTrue();
});
