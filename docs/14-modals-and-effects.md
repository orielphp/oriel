# Modals and effects

An action can open a modal to collect input before it runs, and the server can drive that modal from the route that handles the submit. A modal action carries an inline form, the same field vocabulary a page form uses, and submits it to a route that validates and mutates; the modal closes itself on a successful submit. This page covers the modal action, the route it talks to, the prefill it can opt into, and the effects channel that closes and chains modals.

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

## Fields that react inside the modal

A modal's fields react the way a page form's do. `live()`, a `visible()` or `disabled()` closure that reads `$get`, and `afterStateUpdated()` with `$set` all work inside `schema()`, because the page hands its own re-evaluation endpoint to the modal. Give the action a `key()`: the modal's request names the action it belongs to, and an action whose modal reacts without one is refused as the page is built.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

Action::make('Estimate delivery')
    ->key('estimate')
    ->action('/orders/estimate')
    ->schema([
        Select::make('method')
            ->options(['standard' => 'Standard', 'express' => 'Express'])
            ->live()
            ->afterStateUpdated(fn (?string $state, Set $set) => $set('eta', $state === 'express' ? '1 day' : '5 days')),
        TextInput::make('eta'),
        TextInput::make('fee')->visible(fn (Get $get): bool => $get('method') === 'express'),
    ])
```

The modal's request carries the modal's own values and nothing else, and the page answers with that one action. The page's forms are not rebuilt, and they never see the modal's values, so a modal left open over the page with `modalClickThrough()` and a form on the page behind it can both react without either disturbing the other.

A closure inside a modal sees what a closure in a page form sees: the modal's own fields through `$get` and `$set`, `$operation`, and `$record`, the action's record. `$operation` is `create` or `edit` in a modal posting to a relation manager's store or update route, the operation that route validates with, and `null` in any other, where Filament names the action. A resource's view and edit pages hand their header actions the page's record, and a table row's action gets its row's: a row modal that reads `$record` opens on its loading state and asks the page for its fields, drawn against that row's record (see [The record](13-closures.md#the-record)). A closure does not see the page form's values, another open modal's values, or the table's selection. A row's values can also reach its modal through [prefill](#prefilling-the-form-from-the-record), and a modal that opens holding prefilled values reacts once as it opens, and again after a "create another" reset, so a condition that depends on those values is already met when the reader sees the form. Every resource page, the list included, answers a modal's request.

A key needs to be unique only within the page's content or within one region: the modal's request names the region its action was opened from, and only that part of the page is built to answer it.

Only an action the reader can see answers: a hidden action, or one inside a hidden container, is never rebuilt for a request that names it. An action whose modal reacts cannot sit inside a form; an action placed inside another modal's form reacts only from `extraModalFooterActions()`, where the page can reach it; a modal opened by a server effect cannot react because its action is not on the page; and a field in `modalContent()` or `modalContentFooter()` cannot be live because only the form's fields are posted. Each is refused rather than left to do nothing.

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

The form's structure is built here in PHP, but a per row edit form also needs the row's current values, which are not known when the table serializes its one action template. Opt in with `prefill()` and the renderer fetches them when the modal opens, with a read only GET to the action route, and seeds the form with what it returns. Leave `prefill()` off and the modal opens instantly on the schema's field defaults with no request at all, which is what a create form wants. This fetch is Oriel's one non visit request: it fetches values only, and every mutation still travels as an ordinary Inertia visit.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit')
    ->action('/users/{key}')
    ->method('put')
    ->prefill()
    ->schema([
        TextInput::make('name')->label('Name')->required(),
    ])
```

The bare `prefill()` fetches the action's own url, the one route that also takes the submit. Pass a string, or a closure that returns one, to fetch a different url instead. Serve the values as JSON when the request asks for JSON, which is what the modal fetch does, and handle the mutating verb for the submit on the same route.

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

One route now serves two data directions, and that is a second authorization
surface. Authorizing "the Edit action" is a decision about the WRITE; the branch
above reads the record out and answers with its fields, so it needs its own
check. Put that check on the BRANCH rather than on the route, or the detail page
goes with it:

```php
if ($request->wantsJson()) {
    Gate::authorize('prefill', $user);

    return response()->json([...]);
}
```

Prefer a policy ability named for the read rather than reusing the write's, since
the two answer different questions. If you would rather not share a url at all,
pass `prefill()` a different one, which keeps the two flows on separate routes
that each carry their own middleware.

### When the prefill fetch fails

The fetch can fail, and the modal is honest about which way. It always shows its own "could not be loaded" state, because the form genuinely has no values to show, and on two of those failures it also raises a [notification](07-notifications.md) saying which failure it was:

- **An expired session** (401 or 419) means the request never reached your application, so the reader is told to reload. Retrying the fetch cannot help.
- **Being throttled** (429) means your application refused it for now, so the reader is told to wait.
- A server error and a dead network show the error state and nothing more, since there is nothing useful to add.

This is one contract shared by all three of Oriel's non-visit requests: this fetch, the [async options fetch](05-forms/04-select.md), and the [inline cell edit](10-tables/02-columns.md). Rate limiting the prefill route is your decision, since it is your route.

### Prefilling from data you already have

Fetching is right when the values are not known at serialization time, which is the row-action case above. When you already hold them, pass the data itself and no request is made at all:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

$draft = ['id' => 7, 'title' => 'Quarterly report', 'summary' => 'Numbers are up.'];

Action::make('Edit the draft')
    ->action('/drafts/'.$draft['id'])
    ->method('put')
    ->prefill(['title' => $draft['title'], 'summary' => $draft['summary']])
    ->schema([
        TextInput::make('title')->label('Title'),
        TextInput::make('summary')->label('Summary'),
    ])
```

The modal opens on those values instantly, with no loading state and no failure state to reach, because there is nothing to fail. A closure works too, and is resolved when the node serializes.

Nested data rides, so a form holding a repeater can be prefilled whole:

```
->prefill(['lines' => [['kind' => 'hours'], ['kind' => 'fixed']]])
```

A field the data does not name keeps its own default, and a key naming no field is ignored, which is the same tolerance the fetched values get.

One setter holds both readings, so there is no way to ask for a literal and a url at once: a later `prefill()` replaces an earlier one, as any fluent setter does. Choose by where the values live. Data the server holds when the page renders belongs inline; data that depends on which row was clicked has to be fetched, because the table serializes one action template for every row. For the same reason a literal cannot depend on a table selection, which is made in the browser after the node was built. A bulk action that needs the selection uses the url mode, which [carries the selection](06-actions.md) on the fetch.

The verb is `prefill()` for both, not Filament's `fillForm()`. The literal mode is exactly what `fillForm()` does; the fetching mode has no Filament equivalent, because Filament's live component already holds the row. One verb covers both rather than splitting them, which is also how Filament holds its own two prefill mechanisms: `fillForm()` is implemented as a `mountUsing()` call, so they share one slot there too.

## Handling the submit

The submit route validates, mutates, flashes a success notification, and redirects back. It sends no close effect: the client closes the modal on a successful submit by default. The redirect back refreshes the page props, so the row behind the modal shows the new value on its own, with no separate refresh step. A validation failure takes Laravel's ordinary redirect back with its error bag, which Inertia surfaces as an error rather than a success, so the modal stays open and shows the errors against their fields.

```php
use App\Models\User;
use Illuminate\Http\Request;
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

    return back();
}
```

Because the client closes the modal from its own context, this handler carries no modal specific code. The same route and the same form serve a page form and a dialog with no branching, which is the presentation agnostic handler: the server does not learn whether its form was a page or a modal.

This example leaves out authorization for brevity. A real handler gates the route so only a permitted user reaches it, and never trusts a privileged field such as `role` from an untrusted actor, the same care every mutating route needs; a modal form changes none of that.

Because the redirect back already refreshes the props the modal sat over, there is no dedicated refresh effect: the fresh row is a property of the round trip, not a directive you send.

## Keeping the modal open after a submit

The default is to close on success. To hold the modal open instead, for a create another flow that keeps the dialog up for the next entry, set `keepOpen()` on the action. Pair it with a form that resets on success so the fields clear between entries.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('New user')
    ->action('/users')
    ->keepOpen()
    ->schema([
        TextInput::make('name')->label('Name')->required(),
    ])
```

Filament has no keep open after a successful submit; its create another is an extra footer button whose handler aborts the close. `keepOpen()` is Oriel's extension for it, named for the behaviour, and it applies only to a form modal.

## Closing and chaining modals with effects

The client closes the submitting modal on success, so most handlers need no close effect. For the cases the default cannot express, the effects channel still drives the client directly. `Effect::closeModal($id)` closes a named modal and `Effect::closeModal()` the top one, for a handler that did not itself come from a modal, or one that closes a modal other than the one that submitted; `Effect::closeAllModals()` clears the whole stack. Each ends in `send()`, the same terminal call a notification uses, and rides the next response once, so a redirect or a re render never replays it.

To chain a step, open the next modal from the route that finished the previous one. The client closes the step that submitted, so the handler only flashes the next modal; the flashed open and the default close net one open modal, whichever settles first. `Effect::openModal()` takes a built action, so the next modal is authored with the same schema and chrome vocabulary as a clicked one, and it carries its data inline as field defaults since the record is already in hand.

```php
use App\Models\User;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Textarea;

public function update(Request $request, User $user)
{
    // Validate and save the step, then open the next one; the client closes this
    // one on success, so no closeModal effect is sent.

    Effect::openModal(
        Action::make('Add a note')
            ->action('/users/'.$user->id.'/note')
            ->method('post')
            ->schema([Textarea::make('note')->label('Note')]),
    )->send();

    return back();
}
```

## Refreshing one region

`Effect::refresh($region)` reloads a single [region](15-pages.md#regions-reloading-one-part-of-a-page) and nothing else. It never navigates: the URL, the history entry, and the scroll position are untouched, and a form with unsaved edits elsewhere on the page is not disturbed.

Reach for it when something changed and no visit is going to deliver the new state. The clear case is an [editable column](10-tables/02-columns.md), which posts on its own without navigating: the edited cell comes back fresh, but a summary row derived from the whole filtered query does not, because nothing recomputed it.

```php
use Oriel\Oriel\Effects\Effect;

Effect::refresh('tasks')->send();
```

Pass an identity rather than a literal string wherever one exists, so a relation manager's region reads `Effect::refresh(TasksRelationManager::getQueryStringIdentifier())`. The name has to match the region the page declared, and deriving it from the same method the region was named with means a typo is impossible. A malformed name is refused when the effect is built; a name the current page does not declare is ignored with a development warning, since an effect can outlive the page shape that raised it.

You do not need this after an ordinary action. A mutating action posts, redirects, and the follow-up visit already carries fresh props, so a refresh on top of it would repeat work the redirect just did.

## Telling the page's own JavaScript that something happened

`Effect::event($name, $payload)` dispatches a DOM `CustomEvent` on `window`. Nothing in Oriel renders from it. It exists so a handler can hand a fact to code Oriel knows nothing about: a chart library you mounted yourself, an analytics call, a third-party widget that needs telling.

```php
use Oriel\Oriel\Effects\Effect;

Effect::event('shop:cart-updated', ['count' => 3])->send();
```

Your own listener receives it the ordinary way, with the payload on `detail`:

```js
window.addEventListener('shop:cart-updated', (event) => {
    document.querySelector('#cart-count').textContent = event.detail.count;
});
```

The payload is arbitrary JSON and reaches your listener exactly as the server built it. **Nothing about it executes.** It is data handed to a listener you registered, so what it can reach is whatever your own listener does with it. That is worth stating plainly, because it is where the responsibility sits: if your listener writes `event.detail.label` into `innerHTML`, or assigns `event.detail.url` to `location`, then the payload reaches an HTML sink or a navigation, and Oriel cannot know that. Treat `detail` as data, and let your listener decide what is safe to do with it.

The name is checked when the effect is built. It must start with a letter and use only letters, digits, `-`, `_` or `:`, so `shop:cart-updated` is fine and a name with a space, a quote, or a dot is refused. The check exists because a window event name is not inert the way a payload is: an unconstrained one could be spelled `click` or `submit`, and a listener watching `window` cannot tell that apart from the real thing. Namespace your names, as the example does.

Passing no payload is normal and the event then carries an empty `detail`:

```php
use Oriel\Oriel\Effects\Effect;

Effect::event('report:printed')->send();
```

## Closing a notification the server sent

`Effect::closeNotification($id)` dismisses a toast that is already on screen, by the id it was sent under.

That id has to be one you chose, because an id you did not choose is random and nothing can name it afterwards. Give the notification an id when you send it, and pair it with `persistent()`: a toast that dismisses itself after a few seconds gives the server nothing to close.

```php
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;

// While the export runs.
Notification::make('export-progress')
    ->title('Export in progress')
    ->persistent()
    ->send();

// In the request that finishes it.
Effect::closeNotification('export-progress')->send();
```

Closing an id that is not on screen does nothing and reports nothing. That is deliberate rather than lenient: the reader may have dismissed it by hand a moment earlier, which is not a problem anyone needs telling about. Sending the same notification again after closing it works normally, so a progress notice can come and go as often as the work requires.

## When a payload is for one field, not the whole page

An effect is page-global: the modal host consumes every one of them, whichever component they concern. Some payloads are not like that. They are meant for exactly one consumer, and every other consumer on the page must not act on them.

Oriel calls those scoped result props. A scoped result prop is namespaced, one-shot, consumed on arrival, and never an entry in the page-global effects list. Three of them exist.

Notifications and effects are page-scoped. They ride the shared `oriel` bag and every host that reads them acts on them.

The reconciled selection is table-scoped ([Bulk actions](06-actions.md)). It rides its own table's props, keyed by that table's id, so two tables on a page cannot read each other's.

The created option is field-scoped ([Select](05-forms/04-select.md)). It rides its own key on the shared bag and is routed by a correlation token the field minted, because a field has no stable server-known identity: two forms on one page can both own a field called `team_id`.

If you are adding a channel of your own, the question that decides its shape is who the payload is for. If every consumer on the page should act on it, it is an effect. If exactly one should, it is a scoped result prop, and what identifies that consumer decides how it travels: a stable server-known id (like a table's) lets it ride that node's props, and no stable identity means it needs a correlation token. State that persists across responses is neither, and belongs in the page props.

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

Notifications and effects share one channel, so the [notifications guide](07-notifications.md) covers what that channel guarantees, what it needs from your session driver, and what every non-visit request does when it fails.

Design rationale: [ADR-0018 Effects and modals](adr/0018-effects-and-modals.md).

Related pages: [Actions](06-actions.md), [Notifications](07-notifications.md), [Forms getting started](05-forms/01-getting-started.md).

## Rendering the modal as a slide-over

`slideOver()` anchors the modal to the edge of the viewport at full height instead of centring it. Everything else is unchanged: the same schema, the same submit, the same close behaviour.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit settings')
    ->action(route('settings.update'))
    ->slideOver()
    ->modalHeading('Settings')
    ->schema([
        TextInput::make('name')->label('Display name'),
    ])
```

`modalWidth()` still applies and widens the panel.

## Putting your own content in the modal body

`modalContent()` takes an array of ordinary components and renders them above the form. `modalContentFooter()` does the same below it. Filament takes a Blade view here; Oriel takes schema, so anything the renderer can already draw is a legal modal body and there is no raw-HTML escape hatch to secure.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;

Action::make('Rotate the API key')
    ->action(route('keys.rotate'))
    ->modalHeading('Rotate the API key')
    ->modalContent([
        Text::make('Rotating the key invalidates every existing token immediately.'),
    ])
    ->schema([
        TextInput::make('reason')->label('Reason'),
    ])
    ->modalContentFooter([
        Text::make('The previous key stays in the audit log for thirty days.')->color('gray'),
    ])
```

A confirmation draws its content and content footer too, as Filament's modal does for any action, and its footer actions sit beside its decline.

Content and a form coexist, in that order, matching Filament. Content on its own is legal too, and that is how a read-only modal is written: an action with `modalContent()` and no `schema()` opens a modal that shows its body and a close control, and submits nothing. An `Infolist` in that body is how you view a record in a modal.

## Adding buttons to the modal footer

`extraModalFooterActions()` puts further actions in the footer, after the submit button:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Publish')
    ->action(route('posts.publish'))
    ->modalHeading('Publish post')
    ->extraModalFooterActions([
        Action::make('Save as draft')->action(route('posts.draft'))->color('gray'),
    ])
    ->schema([
        TextInput::make('title')->label('Title'),
    ])
```

Only plain actions are accepted. An action group would open a second floating menu inside the dialog, and a bulk action belongs in the toolbar, so both are refused as you build.

### A second submit

`makeModalSubmitAction()` makes a footer button that submits the same form to the same handler with arguments of its own, merged over the action's, so the handler can tell which button was pressed. Its `keepOpen()` keeps the modal open and resets it after its own submit, which is Filament's create-another:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

$create = Action::make('New task')
    ->key('new-task')
    ->action('/tasks')
    ->schema([TextInput::make('title')->required()]);

$create->extraModalFooterActions([
    $create->makeModalSubmitAction('createAnother', arguments: ['another' => true])->keepOpen(),
]);
```

The handler reads `$create->argumentsFromRequest($request)['another'] ?? false` (see [Passing arguments to an action](06-actions.md#passing-arguments-to-an-action)). The button is drawn gray and labelled from its name ("Create another"), and `label()` changes it. It belongs in the footer of the action that made it and submits that action's form, so it is refused anywhere else, on an action with no `schema()`, and beside a url, an `action()` or a modal of its own. Filament's handler keeps the modal open by halting, which a handler here cannot do to a modal in the reader's browser, hence `keepOpen()` on the button.

## Keeping a modal from being dismissed

Both dismissal gestures can be turned off:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Finish setup')
    ->action(route('setup.finish'))
    ->closeModalByClickingAway(false)
    ->closeModalByEscaping(false)
    ->schema([
        TextInput::make('name')->label('Name'),
    ])
```

Use these sparingly, and prefer leaving Escape alone: a dialog a keyboard user cannot leave is an accessibility problem, and the case they are usually reached for, losing a half-typed form to a stray click, is already covered. A modal always blocks dismissal while its submit is on the wire, with no configuration at all.

## Closing the modals a chain opened

A successful submit closes the modal it came from. `cancelParentActions()` closes that modal and every modal it was opened from, so the last step of a chain can clear the stack:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Finish')
    ->action(route('setup.finish'))
    ->cancelParentActions()
    ->schema([
        TextInput::make('name')->label('Name'),
    ])
```

`Effect::closeAllModals()` remains the tool for the same outcome from a handler that did not originate in a modal.

`cancelParentActions()` closes the chain when the modal SUCCEEDS. `cancelParentActionsOnClose()` closes it when the reader dismisses it instead, which is usually what a reader who escapes out of a nested confirmation wants: the chain that produced it gone, rather than the form beneath it left behind them.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Discard the draft')
    ->action('/drafts/1')
    ->method('delete')
    ->requiresConfirmation()
    ->cancelParentActionsOnClose()
```

A nested modal already draws over the one beneath it, which stays visible behind it, so there is nothing to opt into for that.

## Reading the modal a nested action sits in

An action drawn inside another action's open modal (in its footer, its content or its form) can read what the reader has typed there, as Filament's `$parentAction` does. Give the parent a `key()`: that is how the nested action's request names it.

```php
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Create invoice')
    ->key('create-invoice')
    ->action(route('invoices.store'))
    ->schema([
        TextInput::make('title')->label('Title')->required(),
        TextInput::make('reference')->label('Reference'),
    ])
    ->extraModalFooterActions([
        Action::make('Generate reference')
            ->key('generate-reference')
            ->action(route('invoices.reference'))
            ->schema([
                TextInput::make('prefix')
                    ->label('Prefix')
                    ->default(fn (?MountedAction $parentAction): string => strtoupper(substr((string) ($parentAction?->getRawData()['title'] ?? 'INV'), 0, 3))),
            ]),
        Action::make('Save as draft')->key('save-draft')->action(route('invoices.draft')),
    ])
```

The nested action's request carries the parent's current values, and its handler reads them through the parent it builds itself, as the page builds it. The request supplies state, never a schema:

```php
use App\Pages\InvoicesPage;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\MountedAction;

public function draft(Request $request)
{
    $parent = MountedAction::fromRequest($request, InvoicesPage::createInvoiceAction());

    abort_if($parent === null, 409);

    $data = $parent->getValidatedData();

    // ...

    return back();
}
```

- `getRawData()` is what the reader posted, unvalidated, cut to the top level fields the parent declares. Nothing else about a field is checked: a hidden, disabled or `dehydrated(false)` field passes with whatever the request carried, and a repeater or builder field passes its whole posted subtree, keys nothing declares included. Treat it as the reader's own input, and act only on what `getValidatedData()` returns.
- `getValidatedData()` validates it with the rules the parent's fields declare, as the parent's own submit would. When it fails, the errors are painted on the parent modal's own fields, and a nested modal whose submit failed stays open and says the form behind it needs attention. A form request's `ownRules()` are not applied, because they belong to the parent's request, not its fields.
- `fillData()` writes values back into the parent's open modal, only into fields it draws. Nothing is saved: the parent validates them at its own submit.
- `getArguments()` is the parent's arguments (see [Passing arguments to an action](06-actions.md#passing-arguments-to-an-action)). In the handler they are the ones its entry in the chain carries, sealed to the parent's own request, so a changed seal is refused; inside the nested modal they are the ones the page declared the parent with.
- `fromRequest()` returns null when the request carries nothing for that parent (it was not open), and refuses a parent with no key.

Any action in the chain can be named, not only the direct parent: pass the grandparent to `fromRequest()` and you get its values.

Inside the nested modal, a closure can ask for `$parentAction` (the nearest parent, or null) or `$mountedActions` (the chain, root first, the nested action itself last), as in Filament. Such a modal re-evaluates as it opens, so a default drawn from the parent is right when the reader first sees it, and a field the reader has changed keeps its value. The page answers that re-evaluation from its own schema: it finds the parents itself, and takes nothing from the request but their values. Type the parameter as nullable (`?MountedAction`), because the page draws the nested modal once before any parent is open. Only raw data is offered there: a closure on a field is not where a parent is judged. Validating a parent belongs to the nested action's own request, or to its `mountUsing()`, below.

### Checking the parent before the nested modal opens

When the nested modal only makes sense for a valid parent, declare `mountUsing()` and call `getValidatedData()` in it, as in Filament. The nested action then opens its modal only once its page has checked the parent: its click sends that check first, the button shows it is busy, and then either the modal opens or it does not and the parent's own fields show what is wrong.

```php
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Create invoice')
    ->key('create-invoice')
    ->action(route('invoices.store'))
    ->schema([
        TextInput::make('title')->label('Title')->required(),
    ])
    ->extraModalFooterActions([
        Action::make('Request a review')
            ->key('request-review')
            ->action(route('invoices.review'))
            ->mountUsing(fn (MountedAction $parentAction): array => $parentAction->getValidatedData())
            ->schema([
                TextInput::make('reviewer')->label('Reviewer')->required(),
                TextInput::make('subject')
                    ->label('Subject')
                    ->default(fn (?MountedAction $parentAction): string => 'Review: '.($parentAction?->getRawData()['title'] ?? '')),
            ]),
        Action::make('Share the invoice')
            ->key('share-invoice')
            ->action(route('invoices.share'))
            ->requiresConfirmation()
            ->mountUsing(fn (MountedAction $parentAction): array => $parentAction->getValidatedData()),
    ])
```

`mountUsing()` is handed `$parentAction` and `$mountedActions` as the nested modal's closures are, and `$record`. It is the one place inside a nested modal where a parent's `getValidatedData()` is offered, and any validation failure it throws keeps the modal closed. What it returns is ignored, and it writes nothing: `fillData()` stays with the handler. Because the check runs before the modal opens, a default drawn from the parent, like the subject above, is already right the first time the reader sees the modal. The handler should still validate the parent when the nested form is submitted: a request can reach it with no mount before it.

It runs for an action drawn inside another action's modal whose own modal is a form, a confirmation or content only, like "Share the invoice" above, and the page refuses it anywhere else by name. A confirmation or a content modal has no form to seed, so its check sends the parents alone, and the confirmation or the content opens on the answer. An action with no modal at all has nothing to open, so it is refused `mountUsing()` and validates its parent in its handler instead. In a table row's modal, an action in the footer or the content, inside a layout or a group, is handed the row's `$record` as the modal's own fields are. A root action's mount is its fill, which is `prefill()`, and the two replace each other, as Filament's `fillForm()` is itself a `mountUsing()`. It takes no `$schema`, because field defaults and `prefill()` own the fill here.

What a nested action cannot see: a modal it is not drawn inside (one opened beside it through a click-through modal, for instance), a page form, a table's selection, a record through `$parentAction` (a `MountedAction` carries none; in a table row's modal the row is the nested action's own `$record`), or a field the parent does not declare. A nested action dispatched as a GET carries nothing, since a URL is logged and shared.

## Pinning the heading or the footer while the body scrolls

`stickyModalHeader()` keeps the heading block in place as the body scrolls, and `stickyModalFooter()` does the same for the row the submit sits in. Both earn their place on a long form, where the heading is the only thing saying what the fields belong to and the submit is otherwise a scroll away.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit project')
    ->action('/projects/1')
    ->stickyModalHeader()
    ->stickyModalFooter()
    ->schema([
        TextInput::make('name')->label('Name'),
    ])
```

## Taking away the modal's own controls

`modalCloseButton(false)` removes the corner close button, and `modalAutofocus(false)` stops the modal moving focus to its first field when it opens. Both are worth thinking about before you reach for them, because each takes away something a reader relies on: the close button is the visible way out, and the autofocus is what puts a keyboard reader inside the dialog. Escape and the backdrop still dismiss unless you opt out of those too, and the dialog still traps focus, so a tab still reaches it.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Accept the terms')
    ->action('/terms/accept')
    ->requiresConfirmation()
    ->modalCloseButton(false)
```

`modalSubmitAction(false)` removes the form's submit button, for a modal whose body is a report rather than something to fill in, and `modalCancelAction(false)` removes a confirmation's decline button. Both accept only `false`: to change what a control says use `modalSubmitActionLabel()` or `modalCancelActionLabel()`, and to add a control beside it use `extraModalFooterActions()`.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Text;

Action::make('View the audit trail')
    ->action('/projects/1/audit')
    ->modalSubmitAction(false)
    ->modalContent([
        Text::make('Every change to this project, most recent first.'),
    ])
```

## Keeping the machinery and skipping the modal

`modalHidden()` keeps the modal declared and does not draw it, so the click fires straight through to the endpoint. Use it where a confirmation should be skipped under a condition without writing the action twice.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Publish')
    ->action('/projects/1/publish')
    ->requiresConfirmation()
    ->modalHidden()
```

## Leaving the page behind it usable

`modalClickThrough()` opens the modal without taking the page over: no backdrop, no scroll lock, no focus trap, and nothing hidden from assistive technology. The reader can scroll and click the page while it is open, which is what makes it a reference panel rather than a decision they have to make first.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Text;

Action::make('Reference')
    ->modalHeading('Reference')
    ->modalClickThrough()
    ->modalContent([
        Text::make('Leave this open while you work.'),
    ])
```

Dismissing by clicking away goes with it, and Filament does the same: the backdrop is the page you are handing the reader, so it cannot also be the thing that closes the dialog. Escape still closes it unless you opt out of that too, and focus stays wherever the reader left it rather than jumping back to the trigger.

## A multi-step modal

`steps()` puts a [Wizard](04-components/10-wizard.md) in the modal body, so a long form arrives as a sequence of gated steps instead of one wall of fields:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Action::make('Start the setup')
    ->action(route('setup.store'))
    ->modalHeading('Set up a project')
    ->steps([
        Step::make('Project')
            ->schema([
                TextInput::make('project')->label('Project name')->required(),
            ]),
        Step::make('Review')
            ->schema([
                Checkbox::make('confirm')->label('These details are right'),
            ]),
    ])
```

The steps ARE the body, so `steps()` and `schema()` refuse each other in either order, and everything else a form modal needs works unchanged: `steps()` requires the `action()` it submits to, refuses `url()`, and refuses `requiresConfirmation()`, because a confirmation has no body to put steps in.

The wizard owns the footer, since Back and Next live there, and the modal's own submit is not drawn beside them. The wizard draws it on the last step instead, under the label `modalSubmitActionLabel()` sets. That is also why `extraModalFooterActions()` is refused next to `steps()`: there is no footer left to add to. Filament v5 accepts the pairing and then discards the extra actions, and Oriel says so rather than reproducing a call that compiles and does nothing.

`modalContent()`, `modalContentFooter()`, `slideOver()`, `prefill()`, and `keepOpen()` all work with `steps()`. Content sits around the body rather than in it, and a single prefill fetch fills every step's fields at once.

## Choosing the next step on the server

A wizard's steps are declared before the reader answers anything, which is true of Filament v5's `Wizard` as well. When the step that comes next depends on what the last one submitted, use the effect chain instead: a handler validates what arrived and flashes an open-modal effect carrying a modal it **built** from that answer.

```php
public function stepOne(Request $request): RedirectResponse
{
    $validated = $request->validate(['kind' => ['required', 'in:solo,team']]);

    // The next modal's heading, schema, and submit label are all decided here.
    Effect::openModal($validated['kind'] === 'team'
        ? $this->inviteMembersStep()
        : $this->nameWorkspaceStep())->send();

    return back();
}
```

Reach for `steps()` when the shape of the form is known up front, which is nearly always, and for a chain when it is not. A chain has no fixed depth and no fixed order, and the price is a route per step plus no shared form state between them.
