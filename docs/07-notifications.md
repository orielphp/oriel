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

`duration()` sets how long the toast stays on screen, in milliseconds. When you omit it, the toaster uses its own default.

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Saved')
    ->duration(3000)
    ->send();
```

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

## The shared channel

The toaster reads notifications from a shared `oriel` prop that Inertia delivers on every response. That one prop is a channel the framework reuses: alongside notifications it carries the effects that drive modals, so the same flash then show once delivery you rely on here also powers [modals and effects](14-modals-and-effects.md).

Design rationale: [ADR-0007 Notifications](adr/0007-notifications.md).

Related pages: [Actions](06-actions.md), [Forms getting started](05-forms/01-getting-started.md), [Theming](08-theming.md).
