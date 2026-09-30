# Actions

An action renders a button that either navigates somewhere or runs an operation on the server. Use it to link to another page, or to trigger work such as sending an email or resetting data, all without writing a form.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View invoice')
    ->url(route('invoices.show', $invoice, absolute: false))
```

The first argument to `make()` is the button label. You can also set it with `label()`.

## Navigating to a URL

`url()` turns the action into a link. Clicking it performs an ordinary GET navigation to the URL.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View the docs')
    ->url('/docs')
```

## Opening a URL in a new tab

`openUrlInNewTab()` opens a `url()` action in a new browser tab instead of navigating the current one.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View the docs')
    ->url('/docs')
    ->openUrlInNewTab()
```

## Running a server operation

`action()` turns the button into an operation. Clicking it posts to the URL, where your route does the work and redirects back. This is the counterpart to `url()`: an action either navigates with `url()` or operates with `action()`, never both. Setting both on the same action throws an `InvalidArgumentException` as you build it, so the mistake surfaces at build time rather than letting the renderer silently choose one.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Send test notification')
    ->action(route('actions.notify', absolute: false))
```

The route handles the request like any other. It carries out the work, flashes a notification to report the result, and redirects back. See [Notifications](07-notifications.md) for the feedback message. Authorization and validation live in your route, since Oriel adds no server side action layer.

## Prefer path URLs for same-app endpoints

When an `action()` points at a route in this same app, pass a path rather than a full URL, which is what `route(..., absolute: false)` emits. A path keeps the serialized wire output environment agnostic, so the same tree works in local, staging, and production without embedding a host that a reverse proxy or a scheme mismatch could break, and it keeps the payload leaner. A form modal's `prefill()` fetch reuses the action path, so the same guidance covers it. Reserve a full, absolute URL for a `url()` link to somewhere external, where naming the host is the whole point.

## Preserving table state

Where the route redirects decides whether the page the action fired from keeps its state. When an action fires from a table, the active search, filters, sort, and page live in the URL query string, so redirecting to a bare route path drops them and returns the user to an unfiltered first page. Redirect with `back()` rather than `to_route()` or `redirect()->route()`, and the query string survives the round trip.

```php
public function deactivate(User $user): RedirectResponse
{
    // Do the work, then flash a notification to report the result.

    return back();
}
```

`back()` is reliable here because it resolves through the request's `Referer` header, which carries the full URL the action fired from, query string and all. It does not rely on the session's previous URL: Laravel skips updating that for the ajax GET navigations an Inertia table makes (see `StartSession::storeCurrentUrl`), so the session copy is stale by design and the `Referer` is the trustworthy source.

## Setting the request method

`method()` sets the HTTP method used by an `action()`, one of `post`, `put`, `patch`, or `delete`. When you omit it, the action posts.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive')
    ->action(route('posts.archive', $post, absolute: false))
    ->method('patch')
```

## Coloring the button

`color()` sets the button color from the shared Oriel palette: `primary`, `gray`, `danger`, `success`, `warning`, or `info`. When you omit it, the button uses `primary`.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Delete account')
    ->action(route('account.destroy', absolute: false))
    ->method('delete')
    ->color('danger')
```

## Disabling the button

`disabled()` prevents the action from being triggered.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Publish')
    ->action(route('posts.publish', $post, absolute: false))
    ->disabled()
```

## Requiring confirmation

`requiresConfirmation()` opens a confirmation dialog before the action runs, which is worth adding to anything destructive. The user must confirm to proceed; cancelling does nothing.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action(route('actions.reset', absolute: false))
    ->color('danger')
    ->requiresConfirmation()
```

A confirmation draws the same body a modal does: `modalContent()` above the buttons, `modalContentFooter()` below the content, and `extraModalFooterActions()` beside the decline, from a button, a group item and a bulk action alike. See [Putting your own content in the modal body](14-modals-and-effects.md#putting-your-own-content-in-the-modal-body).

## Customizing the confirmation dialog

Four methods set the text in the confirmation dialog: `modalHeading()`, `modalDescription()`, `modalSubmitActionLabel()`, and `modalCancelActionLabel()`. Each is optional; the dialog falls back to sensible defaults for any you leave unset.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action(route('actions.reset', absolute: false))
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Reset demo data?')
    ->modalDescription('This permanently clears the demo records and cannot be undone.')
    ->modalSubmitActionLabel('Reset')
    ->modalCancelActionLabel('Keep data')
```

## Collecting input in a modal

An action can carry a `schema()` to collect input in a modal before it runs. The schema is the form and `action()` is where it submits, so the two coexist, and the same `modalHeading()` and `modalDescription()` set the modal's chrome whether it confirms or holds a form.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit')
    ->action('/users/{key}')
    ->method('put')
    ->modalHeading('Edit user')
    ->schema([
        TextInput::make('name')->label('Name')->required(),
    ])
```

A form modal submits through its action, so it forbids `url()`, and an action opens either a confirmation or a form, not both. On a successful submit the modal closes on its own; a validation failure keeps it open with the errors against their fields. Opt into seeding the form from the record with `prefill()`, and keep the modal open after a successful submit with `keepOpen()` for a create another flow; both apply only to a form modal.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Edit')
    ->action('/users/{key}')
    ->method('put')
    ->modalHeading('Edit user')
    ->prefill()
    ->schema([
        TextInput::make('name')->label('Name')->required(),
    ])
```

See [Modals and effects](14-modals-and-effects.md) for the route that prefills and handles the form, the close on success contract, and the effects that close and chain modals.

## Placing actions side by side in a schema

An action is an ordinary schema component, so you drop it wherever you drop a field or a section. What decides how it is drawn is the container it lands in. A `Stack`, and a page's own content, lay their children out in a column, so a bare action stretches across the full content width and reads like a form submit. `Flex` lays its children out in a row, so actions placed in one sit beside each other at their natural width.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;

Flex::make([
    Action::make('Approve')->action('/invoices/1/approve'),
    Action::make('Reject')->action('/invoices/1/reject')->color('danger'),
])
```

`Flex::make()` takes the same alignment vocabulary every layout container takes, so `align('end')` pushes the row to the trailing edge, which is the conventional place for page actions.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;

Flex::make([
    Action::make('Approve')->action('/invoices/1/approve'),
])
    ->align('end')
```

This is the same composition Oriel's own resource view page uses to place its Edit button, so a row of actions needs no component of its own. See [Flex](04-components/09-flex.md) for the rest of what `Flex` can do, including `from()` for the breakpoint it becomes a row at.

## Grouping actions

When a row or a toolbar gathers more actions than read well side by side, an action group collects them behind one trigger and reveals them in a dropdown menu. A group is authored explicitly, so you decide which actions stay in the open and which move into the menu.

`ActionGroup::make()` takes an array of the actions to collect. Each entry is an ordinary `Action`, so it keeps the whole action vocabulary: `url()`, `action()`, `color()`, `disabled()`, and `requiresConfirmation()` all behave inside the menu exactly as they do on a standalone button.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action(route('users.remind', $user, absolute: false)),
    Action::make('Archive')->action(route('users.archive', $user, absolute: false)),
])
```

### Labelling the trigger

By default the trigger is a quiet icon button carrying a vertical ellipsis, the conventional "more" affordance. `label()` replaces it with a visible text trigger, whose text also names the menu for assistive technology.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action(route('users.remind', $user, absolute: false)),
])
    ->label('More actions')
```

### Explaining the trigger

`tooltip()` puts a hint on the trigger, shown on hover and on focus. It earns its place on a group more than on most controls, because the default trigger is an unlabelled ellipsis button and a tooltip says what the menu holds without spending the width a `label()` would.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action('/users/1/remind'),
])
    ->tooltip('More actions')
```

### Placing and sizing the menu

`dropdownPlacement()` says where the menu opens, written as Filament writes it: a side, optionally followed by an alignment. `top`, `bottom-end`, and `left-start` are all valid; a bare side centres the menu on it.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action('/users/1/remind'),
])
    ->dropdownPlacement('top-end')
```

`dropdownAutoPlacement()` lets the menu pick its own side when the one you asked for would run off the screen. `dropdownOffset()` sets the gap in pixels between the trigger and the menu. `dropdownWidth()` sets the menu's width from the shared width vocabulary, and `dropdownMaxHeight()` caps its height with a CSS length, past which it scrolls.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Enums\Width;

ActionGroup::make([
    Action::make('Send reminder')->action('/users/1/remind'),
])
    ->dropdownWidth(Width::Small)
    ->dropdownMaxHeight('20rem')
    ->dropdownOffset(8)
```

Without a width the menu sizes itself to its longest item, which is usually what you want. Geometry on a group you have flattened with `dropdown(false)` is refused when the schema is built, because a flattened group draws no menu for it to reach.

### Joining the trigger to its neighbour

`buttonGroup()` joins the trigger to the control immediately before it, so the pair reads as one segmented button rather than two that happen to touch.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action('/users/1/remind'),
])
    ->label('More')
    ->buttonGroup()
```

### Nesting a group as a submenu

Nesting an `ActionGroup` inside another turns it into a submenu: its `label()` names a menu entry that opens its own flyout beside the parent menu. A submenu is a good home for a destructive action, set apart from the everyday ones, and it needs a `label()`, because that label is the only thing its entry has to draw. An empty group is rejected as you build it, at any depth.

<!-- oriel:parity nodes/action-group.json -->
```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action('/oriel-users/remind'),
    ActionGroup::make([
        Action::make('Deactivate')
            ->action('/oriel-users/deactivate')
            ->color('danger')
            ->requiresConfirmation(),
    ])
        ->label('Danger zone'),
])
```

Depth is not capped, so a submenu may hold a further submenu. Open one with the mouse, or from the keyboard with Right Arrow (or Enter) on its entry; Left Arrow and Escape close it and return focus to the entry that opened it.

### Flattening a group into its parent menu

`dropdown(false)` on a nested group puts its actions directly into the parent menu instead, as a block fenced by dividers. The block carries no heading, so a flattened group takes no `label()` and declaring one is rejected.

<!-- oriel:parity nodes/action-group-flat.json -->
```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Send reminder')->action('/oriel-users/remind'),
    ActionGroup::make([
        Action::make('Export CSV')->action('/oriel-users/export'),
        ActionGroup::make([
            Action::make('Deactivate')
                ->action('/oriel-users/deactivate')
                ->color('danger')
                ->requiresConfirmation(),
        ])
            ->label('Danger zone'),
    ])
        ->label('More'),
    ActionGroup::make([
        Action::make('Archive')->action('/oriel-users/archive'),
    ])
        ->dropdown(false),
])
```

`dropdown(false)` is only meaningful on a nested group, since a group at the top level has no parent menu to flatten into, and calling it there is rejected.

A confirming action inside the menu opens its dialog after the menu closes, so the confirmation is never trapped inside a dropdown that has already dismissed. Cancelling makes no request, and confirming fires the action, the same gate an action has anywhere else. This holds inside a submenu too.

When every action inside a group is hidden through `visible()` or `hidden()`, the group leaves the wire instead of rendering an empty trigger, and an emptied nested group drops its entry while its visible siblings stay.

> **Changed in ADR-0050.** A bare nested group used to render as a labelled section inside the same menu. It is now a submenu, which is what Filament v5 does with a bare nested group. If you want the old flat look, add `dropdown(false)` and drop the `label()`; the flattened block carries no heading, which is also what v5's own flatten does.

## Drawing the button as an outline

`outlined()` draws the button as an outline rather than a solid fill. The colour survives it, so a danger action outlined is still red.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive')
    ->action('/projects/1/archive')
    ->color('danger')
    ->outlined()
```

## Putting a count on the button

`badge()` renders a count or a short word inside the button, and `badgeColor()` colours it from the shared colour vocabulary. Use it where the action's target has a size the reader wants before they click, such as a queue with items waiting in it.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Review queue')
    ->url('/reviews')
    ->badge(12)
    ->badgeColor('warning')
```

A colour with no badge to colour is refused when the schema is built, because it would ship a value nothing reads.

## Giving an action a keyboard shortcut

`keyBindings()` fires the action from the keyboard, anywhere on the page. Write the shortcut the way Filament does: `mod+s`, `ctrl+k`, `shift+alt+n`. `mod` is Command on a Mac and Control everywhere else.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Save')
    ->action('/projects/1')
    ->keyBindings('mod+s')
```

Pass a list to bind more than one. A shortcut without a modifier is ignored while the reader is typing in a field, so a bare `n` does not fire while someone writes a name, and a shortcut with one still works there, which is what a save shortcut is for. The browser's own default for the combination is suppressed, so `mod+s` opens your action rather than the browser's save dialog.

One shortcut, one chord. A sequence such as `g i` is refused when the schema is built rather than accepted and never fired.

While a modal is open, only the actions inside it answer their shortcuts, as Filament's do: a shortcut on the page beneath does nothing, so pressing a modal's own opener again does not stack a second copy. A modal the page stays live under, `modalClickThrough()`, leaves the page's shortcuts working, and a dropdown or popover is not a modal. A shortcut the modal holds back is not suppressed, so the browser's default for it still runs.

An item of an action group takes a shortcut too, and answers it whether its menu is open or not, as Filament binds a grouped action: the shortcut does what selecting the item does, opening its confirmation or its modal where it has one. A disabled item answers nothing, and neither does any item while the group's own request is on its way.

A table's row actions take no shortcut, and the table refuses one when it is built. Every row draws its own copy of the action and all of them would bind the one key, so it would fire the last row drawn and a row leaving the page would take the key from the rest. Filament binds it the same way and shares the defect. Put the shortcut on a header or toolbar action, or on an action inside the row's modal, which exists once while it is open.

## Copying a record

`ReplicateAction` is the named preset for a copy, with its label already localized. The copying itself is a line in the route you point it at, the same way deleting and restoring are.

```php
use Oriel\Oriel\Schema\Components\ReplicateAction;

ReplicateAction::make()
    ->action('/projects/1/replicate')
```

## Deferring the label, URL, or operation with a closure

`label()`, `url()`, and `action()` each accept a closure in place of a plain string, resolved once as the action serializes. This is for a value that genuinely is not known until then, such as one read from configuration; it is not needed just because the action is built inside a controller method that already has a record in scope. `Action::make('View invoice')->url(route('invoices.show', $invoice, absolute: false))` at the top of this page needs no closure at all: `$invoice` is already known when that line runs, so the plain string is exactly as current as a closure would be. Reach for a closure when the value depends on something that is not yet decided at that point, such as a feature flag.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Send test notification')
    ->action(fn () => route('actions.notify', absolute: false))
```

A `recordActions()` entry keeps `url()` and `action()` as plain strings carrying the `{key}` placeholder; see [Row actions](10-tables/04-row-actions.md) for that vocabulary, and [Making the whole row navigate](10-tables/04-row-actions.md#making-the-whole-row-navigate) for a record aware destination.

## Passing arguments to an action

An action can carry arguments, as in Filament: a map of values its closures read as `$arguments` and its handler reads back from the request. The page builds each action node itself, so the usual case is one action built once per record or per choice, all posting to one route, each carrying what tells them apart.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Delete post')
    ->key('delete-post-7')
    ->action('/posts/delete')
    ->requiresConfirmation()
    ->arguments(['post' => 7])
```

`arguments()` replaces what the action holds and `mergeArguments()` adds to it; `getArguments()`, `hasArguments()` and `resetArguments()` complete Filament's set. Every closure on the action, `label()` and `visible()` among them, receives `$arguments` from what it was declared with.

The handler builds the action the way the page does, with the same `action()` and `method()`, and asks it for the arguments its request carries:

```php
public function destroy(Request $request): RedirectResponse
{
    $post = Post::findOrFail(PostActions::delete()->argumentsFromRequest($request)['post'] ?? null);

    $this->authorize('delete', $post);
    $post->delete();

    return back();
}
```

Unlike Filament, the arguments do not travel in the clear. The node carries them sealed by the server to the request the action makes, its method and its url, and the renderer posts the seal back with every POST the action makes: its click, its confirmed visit, its modal's submit and a bulk action's selection. `argumentsFromRequest()` refuses a seal the reader changed or one issued for another route, so a reader cannot point `post` at a record the page never offered, and any instance on the route opens in its one handler whatever key it carries. The seal does not authorize the reader: the handler still decides whether this reader may delete this post, as it would for any request. A GET carries no arguments, since a query string is logged, so put what a GET needs in its url. Values are plain JSON: pass a model's key, not the model. A request carrying no seal reads `[]`, exactly as an action given none does, and a reader can always send none, so never read a missing argument as "all" or as a wider default. And keep the `action()` url independent of the arguments: they are sealed to it, and the handler rebuilds it without them, so a url that changes with them is refused. The page measures it, drawing the url once with the arguments and once without, so a closure is refused whether it asks for `$arguments` by name, reads them off the action or `$component`, or reaches them through `use`, and one that only reads its record is not.

## Hiding an action conditionally

`visible()` and `hidden()` each accept a closure that decides, once as the tree serializes, whether the action appears at all. An action whose `visible()` closure resolves false, or whose `hidden()` closure resolves true, is left out of the wire entirely, not merely disabled.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action('/actions/reset')
    ->color('danger')
    ->requiresConfirmation()
    ->visible(fn () => config('features.allow_demo_reset'))
```

See [Closures](13-closures.md) for the full evaluation model, including the injections a closure can receive and how `visible()` and `hidden()` behave inside `recordActions()`.

## Running code before and after the operation

Filament gives an action six lifecycle hooks, `before()`, `after()`, `beforeFormFilled()`, `afterFormFilled()`, `beforeFormValidated()` and `afterFormValidated()`, each fired once at a fixed point of a single invocation. Oriel has none of them, because it does not need them: an Oriel action is a URL to a route you own, so the handler IS the action and every hook is a line in your own controller.

```php
use App\Events\UserDeactivated;
use App\Http\Requests\DeactivateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

public function deactivate(DeactivateUserRequest $request, User $user): RedirectResponse
{
    Log::info('deactivating', ['user' => $user->id]);

    $user->deactivate();

    UserDeactivated::dispatch($user);

    return back();
}
```

The first line is `before()`, the last is `after()`, and nothing in between needs a framework to schedule it. The mapping for the other four is just as direct. `beforeFormFilled()` and `afterFormFilled()` belong to the round trip that opens a modal, which Oriel spells `prefill()`, so see [Modals and effects](14-modals-and-effects.md). `beforeFormValidated()` and `afterFormValidated()` map onto `prepareForValidation()` and `passedValidation()` on the FormRequest you already write, which is where Laravel puts the same two moments.

One asymmetry is worth knowing before you port a handler across. Filament's hooks can veto: throwing from any of the six through `$action->halt()` aborts the rest of the invocation, including the notification Filament would otherwise send. Laravel's `prepareForValidation()` cannot do that, it can only reshape the input, so a veto that used to live in a hook becomes an explicit guard in your controller or a rule in your FormRequest. If you want the abort to reach the reader, return a `403` and Oriel will surface it, per [Notifications](07-notifications.md).

## Telling the reader the operation succeeded or failed

Filament sends a success or failure notification automatically once your handler returns. Oriel does not, because the outcome is decided inside the route you own, which means you are the one holding the information a notification would report:

```php
use App\Http\Requests\DeactivateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

public function deactivate(DeactivateUserRequest $request, User $user): RedirectResponse
{
    $user->deactivate();

    Notification::make()
        ->title('User deactivated')
        ->body($user->name.' can no longer sign in.')
        ->success()
        ->send();

    return back();
}
```

If you are porting from Filament, two details of its automatic version are easy to assume and wrong. The first is that it is quieter than it looks: the success branch always runs, but it only sends anything when a title has been set, and a plain `Action::make()` has no default title, so most custom Filament actions show nothing at all. The second matters more, and it applies whenever the action works on a selection. Filament does not treat "your handler returned" as success. It compares the number of records it processed successfully against the number selected, and reports failure when they differ, decrementing that count both for records its per record authorization rejected and for ones your handler reported through `reportBulkProcessingFailure()`. So a Filament bulk action that skips half its selection announces a failure, and the one line you write in its place should count both sides if you want the same honesty. [Authorizing individual records](10-tables/05-bulk-actions.md#authorizing-individual-records) shows that arithmetic in a handler.

See [Notifications](07-notifications.md) for the status vocabulary, the body and duration options, and how a notification reaches the reader after a redirect.

Design rationale: [ADR-0008 Actions](adr/0008-actions.md), [ADR-0015 Action groups](adr/0015-action-groups.md), and [ADR-0017 Serialization-time closures](adr/0017-serialization-time-closures.md).

Related pages: [Row actions](10-tables/04-row-actions.md), [Notifications](07-notifications.md), [Forms getting started](05-forms/01-getting-started.md), [Closures](13-closures.md).
