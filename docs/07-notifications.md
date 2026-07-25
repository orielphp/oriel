# Notifications

A notification is a short toast message you raise from the server to report the outcome of a request, such as "Message sent". It is not part of the component tree; you raise it as a side effect while handling a request, and it rides alongside the response to the browser, where a toaster shows it.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Message sent')
    ->success()
    ->send();
```

`send()` is the terminal call. It hands the notification off to be delivered on the next response, so call it after you have finished the work you are reporting on.

## Setting the title and body

`title()` sets the primary line of the toast and is required. `body()` adds an optional second line with more detail.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Message sent')
    ->body('Thanks! We will reply within a day.')
    ->send();
```

## Choosing a status

Four methods set the status, which colors the toast and picks its icon: `success()`, `warning()`, `danger()`, and `info()`. When you set none, the toast is neutral. Note that the negative status is `danger()`, following the shared palette, not `error()`.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Could not save your changes')
    ->danger()
    ->send();
```

## Setting the duration

`duration()` sets how long the toast stays on screen, in milliseconds. When you omit it, the toaster uses its own default. `seconds()` is the same setting expressed in seconds.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Saved')
    ->duration(3000)
    ->send();
```

## Keeping a toast until it is dismissed

`persistent()` makes the toast stay until the reader closes it. Reach for it when the notification carries something the reader has to act on or read carefully, and especially when it carries actions: a toast holding a decision should not time out while it is being read.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Import still running')
    ->body('This stays until you dismiss it.')
    ->persistent()
    ->send();
```

Persistence rides the duration itself, so there is one answer to how long a toast lives. `persistent()` and `duration()` are the same setting and the last call wins; `persistent(false)` puts the toaster's own default back.

## Adding an icon

`icon()` names an icon for the toast, and `iconColor()` colors it. Icon names are resolved by the renderer from an explicit registry, so the names available are the ones the renderer has registered; an unknown name renders no icon rather than failing.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Saved')
    ->icon('circle-check')
    ->iconColor('success')
    ->send();
```

Both are optional, and you usually need neither: a notification with a status already shows that status's icon. Set `icon()` when you want a different one, and `iconColor()` when you want a color that is not the status's own.

To use an icon the renderer does not ship, register it once where you mount the toaster:

```ts
import { registerIcons } from '@oriel/vue3';
import { Rocket } from '@lucide/vue';

registerIcons({ rocket: Rocket });
```

## Adding actions

`actions()` puts up to two buttons on the toast. Each one is an ordinary [action](06-actions.md), the same class a page or a table row uses, so it can navigate with `url()`, post with `action()`, carry a color, and ask for confirmation.

```php
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

Notification::make()
    ->title('Project archived')
    ->body('It has left the active list.')
    ->warning()
    ->persistent()
    ->actions([
        Action::make('View projects')->url('/projects'),
        Action::make('Undo')
            ->action('/projects/1/restore')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Undo the archive?'),
    ])
    ->send();
```

Firing an action dismisses its toast immediately, so the notification your handler raises in response arrives on its own rather than stacking underneath the one the reader has just finished with. A confirming action still gets to show its dialog: the toast closes when the action actually dispatches, not when its button is clicked.

Two things a toast action cannot do. It cannot open a modal form, which is refused when you build it; raise an [open-modal effect](14-modals-and-effects.md) from the handler instead. And it renders as a link rather than a solid button, which is what a toast wants; call `button()` on the action for the solid treatment.

### An action in a toast is an accelerator, never the only route

Toasts live in a polite live region that the toaster deliberately keeps out of the tab order, reachable by its own keyboard shortcut. That is the toast library's design and Oriel keeps it, because the alternatives are worse: putting a toast in the tab order inserts a moving target into the middle of someone's task, and trapping focus in something that stacks and can auto-dismiss is not what a dialog is for.

The consequence is a rule for you rather than a bug for us. **Whatever a toast action does must also be reachable somewhere else.** An "Undo" in a toast is a convenience for the reader who sees it; the operation itself needs a home on a page.

## Reusing an id to update a toast

`Notification::make()` takes an optional id. Leave it off, which is almost always right, and each notification gets its own generated id and its own toast. Pass one, and a later notification with the same id **replaces** the toast on screen instead of stacking a second one, which is how you report progress on one thing without filling the screen.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make('import-progress')->title('Import: 1 of 2 files')->info()->send();
Notification::make('import-progress')->title('Import: 2 of 2 files done')->success()->send();
```

One toast appears, showing the second message. Sending the *identical* notification twice under one id changes nothing on screen, so a component that re-renders or a reload that resends the same data cannot restart a toast's timer.

Because a shared id means a shared toast, pick ids deliberately and keep them specific to the thing being reported. Two unrelated features that both chose `'saved'` would overwrite each other.

## Raising a notification from an action or a form

Because a notification is a side effect, you raise it from the same route that does the work, then redirect back. This is how both a [form](05-forms/01-getting-started.md) submission and an [action](06-actions.md) report their result.

```php
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

public function notify(): RedirectResponse
{
    Notification::make()
        ->title('Test notification sent')
        ->body('This is a demo notification raised by an action.')
        ->success()
        ->send();

    return redirect()->route('actions');
}
```

A precognitive request (from a live validating field) returns before this path runs, so live validation never raises a stray notification.

## Mounting the toaster

For notifications to appear, mount `OrielToaster` once in a layout that persists across navigations, so it is always present to receive them. Pass the host's resolved appearance as the `theme` so the toasts match light or dark mode. It reads the flashed notifications from Inertia on its own, so it needs no other props, and it shows each notification once even across a redirect.

```vue
<script setup lang="ts">
import { OrielToaster } from '@oriel/vue3';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance } = useAppearance();
</script>

<template>
    <slot />

    <OrielToaster :theme="resolvedAppearance" />
</template>
```

The `useAppearance` composable above is the Laravel starter kit's helper for the app's light or dark preference, not part of Oriel. Any equivalent works, since the toaster only needs `"light"`, `"dark"`, or `"system"` as its `theme`.

## How delivery works, and what it needs from you

Two delivery paths reach the toaster, and both end in the same place.

**The shared prop.** `send()` appends the notification to Laravel's session flash, and Oriel shares that flash as part of one `oriel` prop on every Inertia response. Flash is one-shot, so a notification is delivered on exactly the response after you send it. That shared prop is marked as always included, so it survives a partial reload that asks only for a page's envelope; without that, a notification raised just before a table sort would be thrown away rather than delayed.

**The inline bag.** A non-navigating request, such as an [inline cell edit](10-tables/07-editable-columns.md), produces no Inertia response for the shared prop to ride on, so its notifications come back in the response body instead. The toaster merges them with the shared ones and applies the same identity rules, so a notification cannot appear twice because it took a different road.

**What the session driver has to do.** The channel needs a session driver that persists between requests, which every real driver does: `file`, `cookie`, `database`, `redis`. The `array` driver does not. It appears to work in tests, where one process serves every request, and would silently drop every notification in production. If notifications vanish in a deployed application, check the driver first.

## When a request that is not a visit fails

Three Oriel requests are not Inertia visits: a modal's [prefill fetch](14-modals-and-effects.md), an [async options fetch](05-forms/04-select.md), and an [inline cell edit](10-tables/07-editable-columns.md). They all speak one failure language, and two of its cases raise a notification of their own:

- **An expired session** (401 or 419) means the request was never seen by your application. No validation ran, and repeating it cannot help, so the reader is told to reload.
- **Being throttled** (429) means your application refused to look at the request yet, so the reader is told to wait. Nothing retries automatically.
- A validation failure, a server error, and a dead network are handled by each surface in its own way and raise no notification of this kind.

Rate limiting is your application's job: these are all routes you own, and only you know what the limits should be. What Oriel guarantees is defined behaviour when your limiter says no.

Design rationale: [ADR-0007 Notifications](adr/0007-notifications.md), extended by [ADR-0035 Notifications breadth](adr/0035-notifications-breadth.md).

Related pages: [Actions](06-actions.md), [Modals and effects](14-modals-and-effects.md), [Forms getting started](05-forms/01-getting-started.md), [Theming](08-theming.md).
