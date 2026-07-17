# Modals and effects

An action can open a modal to collect input before it runs, and the server can drive that modal from the route that handles the submit. A modal action carries an inline form, the same field vocabulary a page form uses, and submits it to a route that validates, mutates, and closes the modal. This page covers the modal action, the route it talks to, and the effects channel that closes and chains modals.

## Opening a form in a modal

Give an action a `schema()` and it opens a modal holding that form instead of firing on click. The `action()` is where the form submits, so the two sit together: the schema is the form, the action is its handler. This follows Filament, where a modal form is a schema on the action rather than a separate mode.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit')
    ->action('/users/{key}')
    ->method('put')
    ->schema([
        TextInput::make('name')->label('Name')->required(),
        TextInput::make('email')->label('Email')->required(),
        Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
    ])
```

A form modal submits through its action, so it cannot also navigate with `url()`, and an action opens either a form or a confirmation, not both. Setting a form on a `url()` action, or on a confirming one, fails fast as you build it. Placed in `recordActions()`, the `{key}` in the action carries the row's key the same way it does for any row action.

## Setting the modal heading, description, and width

The modal chrome uses the same setters a confirmation does, since a confirmation is just another modal: `modalHeading()`, `modalDescription()`, and `modalWidth()`. The heading falls back to the action's label when you leave it unset. The width takes a `Width` enum whose members mirror Filament's, from `ExtraSmall` to `SevenExtraLarge` and `Screen`.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;

Action::make('Edit')
    ->action('/users/{key}')
    ->method('put')
    ->modalHeading('Edit user')
    ->modalWidth(Width::Large)
    ->schema([
        TextInput::make('name')->label('Name')->required(),
    ])
```

## Prefilling the form from the record

The form's structure is built here in PHP, but a per row edit form also needs the row's current values, which are not known when the table serializes its one action template. So the renderer fetches them when the modal opens, with a read only GET to the action route, and seeds the form with what it returns. This is Oriel's one non visit request: it fetches values only, and every mutation still travels as an ordinary Inertia visit.

Serve both the prefill and the submit from the one route. Return the field values as JSON when the request asks for JSON, which is what the modal fetch does, and handle the mutating verb for the submit.

```php
use App\Models\User;
use Illuminate\Http\Request;

public function show(Request $request, User $user)
{
    if ($request->wantsJson()) {
        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ]);
    }

    // Fall through to the ordinary detail page for a normal visit.
}
```

## Handling the submit

The submit route validates, mutates, then flashes a success notification and a close effect and redirects back. The redirect back refreshes the page props, so the row behind the modal shows the new value on its own, with no separate refresh step. A validation failure takes Laravel's ordinary redirect back with its error bag and flashes no effect, so the modal stays open and shows the errors against their fields.

```php
use App\Models\User;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;

public function update(Request $request, User $user)
{
    $data = $request->validate([
        'name' => ['required', 'min:2'],
        'email' => ['required', 'email'],
        'role' => ['required', 'in:admin,member'],
    ]);

    $user->update($data);

    Notification::make()->title('User updated')->success()->send();
    Effect::closeModal()->send();

    return back();
}
```

This example leaves out authorization for brevity. A real handler gates the route so only a permitted user reaches it, and never trusts a privileged field such as `role` from an untrusted actor, the same care every mutating route needs; a modal form changes none of that.

Because the redirect back already refreshes the props the modal sat over, there is no dedicated refresh effect: the fresh row is a property of the round trip, not a directive you send.

## Closing and chaining modals with effects

Effects are how the server drives the client beyond the flash and the redirect. `Effect::closeModal()` closes the modal that submitted, and `Effect::closeAllModals()` clears the whole stack. Each ends in `send()`, the same terminal call a notification uses, and rides the next response. An effect is delivered once, so a redirect or a re render never replays it.

To chain a step, open the next modal from the route that finished the previous one. `Effect::openModal()` takes a built action, so the next modal is authored with the same schema and chrome vocabulary as a clicked one, and it carries its data inline as field defaults since the record is already in hand.

```php
use App\Models\User;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Textarea;

public function update(Request $request, User $user)
{
    // Validate and save the first step, then open the next one.

    Effect::openModal(
        Action::make('Add a note')
            ->action('/users/'.$user->id.'/note')
            ->method('post')
            ->schema([Textarea::make('note')->label('Note')]),
    )->send();

    return back();
}
```

## Mounting the modal host

For modals to appear, mount `OrielModalHost` once, beside the toaster, in a layout that persists across navigations. It reads the effects from Inertia on its own and owns the open modal stack, so it takes no props.

```vue
<script setup lang="ts">
import { OrielModalHost, OrielToaster } from '@oriel/vue3';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance } = useAppearance();
</script>

<template>
    <slot />

    <OrielModalHost />
    <OrielToaster :theme="resolvedAppearance" />
</template>
```

Design rationale: [ADR-0018 Effects and modals](adr/0018-effects-and-modals.md).

Related pages: [Actions](06-actions.md), [Notifications](07-notifications.md), [Forms getting started](05-forms/01-getting-started.md).
