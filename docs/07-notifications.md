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

### Where the toasts appear

Two more optional props place the toaster. They are Filament's own two axes, `Notifications::alignment()` and `Notifications::verticalAlignment()`, and they take Filament's own value names.

```vue
<OrielToaster :theme="resolvedAppearance" alignment="start" vertical-alignment="end" />
```

`alignment` accepts `"start"`, `"left"`, `"center"`, `"end"`, or `"right"` and defaults to `"right"`. `"start"` and `"left"` mean the same thing, as do `"end"` and `"right"`, exactly as they do in Filament, where both members of each pair resolve to the same rule.

`verticalAlignment` accepts `"start"`, `"center"`, or `"end"` and defaults to `"start"`, which is the top of the screen. `"end"` is the bottom, and `"center"` places the toast in the middle of the viewport.

Filament sets these once in a service provider, because in Filament the toaster is part of a panel. Oriel has no server-side surface for the toaster at all, so placement is a prop on the component you mount, the same way the [global search](19-global-search.md) takes its key bindings. Passing it from a layout gives you the same once-per-application decision Filament's service provider call gives you, and passing it per page is available too if a page wants its toasts somewhere else.

Filament's `Alignment` enum also has `Justify` and `Between` cases. Neither is reproduced here, because neither does anything in Filament either: both are accepted by the setter and neither has a matching rule in Filament's stylesheet, so passing one silently leaves the toasts where they were.

## How delivery works, and what it needs from you

Two delivery paths reach the toaster, and both end in the same place.

**The shared prop.** `send()` appends the notification to Laravel's session flash, and Oriel shares that flash as part of one `oriel` prop on every Inertia response. Flash is one-shot, so a notification is delivered on exactly the response after you send it. That shared prop is marked as always included, so it survives a partial reload that asks only for a page's envelope; without that, a notification raised just before a table sort would be thrown away rather than delayed.

**The inline bag.** A non-navigating request, such as an [inline cell edit](10-tables/02-columns.md), produces no Inertia response for the shared prop to ride on, so its notifications come back in the response body instead. The toaster merges them with the shared ones and applies the same identity rules, so a notification cannot appear twice because it took a different road.

**Two posts without a redirect stack their flashes.** Flash is one-shot per response, not per `send()`. If a client makes two POSTs in a row and follows neither redirect, both handlers flash into the same session bag, and the next Inertia response the client does follow carries both notifications at once. That is Laravel's own flash lifecycle rather than anything Oriel adds, and it is worth naming because it surprises people: the second call does not overwrite the first, and the toaster is not dropping or duplicating anything when two toasts arrive together. A test that fires two mutations back to back and then asserts on the toasts has to expect the pair, which is exactly how one of ours is written.

**What the session driver has to do.** The channel needs a session driver that persists between requests, which every real driver does: `file`, `cookie`, `database`, `redis`. The `array` driver does not. It appears to work in tests, where one process serves every request, and would silently drop every notification in production. If notifications vanish in a deployed application, check the driver first.

## Database notifications

A flashed notification lives for exactly one response. A database notification is stored, so it is still there tomorrow, and the reader decides when to look at it.

### Storing one

`sendToDatabase()` replaces `send()` and takes one or more recipients.

```php
use App\Models\User;
use Oriel\Oriel\Notifications\Notification;

$recipient = User::query()->findOrFail($id);

Notification::make()
    ->title('Nightly backup finished')
    ->body('1,284 records archived to cold storage.')
    ->success()
    ->sendToDatabase($recipient);
```

The recipient is anything Laravel can notify: a model using the `Notifiable` trait, an array of them, or a collection.

**Oriel ships no migration for this.** The table belongs to Laravel, so publish Laravel's own and nothing else:

```bash
php artisan make:notifications-table
```

That writes a migration for a `notifications` table with a `uuid` primary key, a `type`, a `notifiable` morph, a `text` column named `data`, a nullable `read_at`, and timestamps. If Oriel shipped a second copy, two packages would own one schema.

Your recipient model needs Laravel's trait, which is the same trait every other Laravel notification uses:

```php
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;
}
```

### The stored payload

This is a contract you can rely on. The `data` column holds the same payload a toast carries, with three differences:

| Key | Present | Notes |
| --- | --- | --- |
| `title` | always | |
| `body` | when set | |
| `status` | when set | `success`, `warning`, `danger`, or `info` |
| `icon` | when set | |
| `iconColor` | when set | |
| `downloads` | when set | a list of `label` and `url` pairs, set by `downloads()` |
| `duration` | always | always the string `persistent` |
| `format` | always | always the string `oriel` |

The `id` a toast carries is **not** stored, because the row's own uuid is the notification's id. The duration is forced to `persistent`, because a stored notification has no auto-dismissal to speak of. And `format` is stamped so you can tell Oriel's rows apart from everything else in the table, which matters more than it sounds: the `notifications` table holds every notification your application sends, including queued mail receipts and other packages' rows, and none of those have a title to show.

Laravel fills the rest of the row. The `type` column is `Oriel\Oriel\Notifications\DatabaseNotification`, and `read_at` starts null.

**A database notification cannot carry actions.** `sendToDatabase()` refuses one that does. The reader below is a table, and a table declares its actions on itself rather than reading them per row out of a payload, so storing them would write bytes nothing could render. Put the action on the reader instead.

Files are the exception that stores as data. `downloads()` takes a list of `label` and `url` pairs, which a reader draws as links, and a finished [export](23-exports.md) sends its files this way:

```php
use Illuminate\Notifications\DatabaseNotification;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('data.downloads.0.label')
    ->label('Download')
    ->url(fn (DatabaseNotification $record): ?string => $record->data['downloads'][0]['url'] ?? null)
```

### Reading them: the pattern

There is no reader component to install, and that is deliberate. A reader is a table over a query, and Oriel already has tables. Here is the whole thing.

Start with the query. **Scope it to the notifiable, always.**

```php
namespace App\Tables;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Notifications\Notification;

final class NotificationsTable
{
    public static function query(): Builder
    {
        return auth()->user()
            ->notifications()
            ->getQuery()
            ->reorder()
            ->where('data->format', Notification::FORMAT);
    }
}
```

Three things are load-bearing in those five lines.

`auth()->user()->notifications()` is the relation Laravel's `Notifiable` trait gives you. **Never start from `DatabaseNotification::query()`.** Every recipient's rows share one table, so a reader that queries the table instead of the relation shows one person another person's notifications, and the ids are uuids nobody has to guess at. Scoping at the source means no filter, no sort, and no bulk resolution can widen it later.

`where('data->format', ...)` keeps foreign rows out, per the payload contract above.

`reorder()` drops the `latest()` ordering the relation applies. A base query that carries an `ORDER BY` makes the table's own sort a tiebreaker rather than the sort, because the table appends its ordering to yours.

Now the table:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

Table::make('notifications')
    ->defaultSort('read_at', 'asc')
    ->columns([
        TextColumn::make('data.title')->label('Notification')->searchable(),
        TextColumn::make('data.body')->label('Detail')->limit(60),
        TextColumn::make('read_at')
            ->label('Read')
            ->badge()
            ->color(fn (mixed $state): string => $state === null ? 'warning' : 'gray')
            ->formatStateUsing(fn (mixed $state): string => $state === null ? 'Unread' : 'Read')
            ->sortable(),
        TextColumn::make('created_at')
            ->label('Received')
            ->formatStateUsing(fn (mixed $state): string => $state->diffForHumans())
            ->sortable(),
    ])
    ->filters([
        TernaryFilter::make('read')
            ->label('Read state')
            ->attribute('read_at')
            ->nullable()
            ->trueLabel('Already read')
            ->falseLabel('Still unread')
            ->placeholder('All notifications'),
    ])
    ->toolbarActions([
        Action::make('Mark all as read')->action('/notifications/read-all')->color('gray'),
        BulkAction::make('Mark as read')->action('/notifications/read'),
    ]);
```

`data.title` and `data.body` are [dot paths](10-tables/02-columns.md#reading-a-value-from-a-path), which reach into the JSON payload. `title` can be `searchable()` because `data` is a JSON cast, so the search compiles down to a `data->title` comparison the database runs.

`defaultSort('read_at', 'asc')` puts unread first, and it is an ordinary sort rather than a trick: an unread row has a null `read_at`, and null sorts lowest ascending.

The ternary filter needs no custom queries. Laravel defines unread as `read_at IS NULL`, and a nullable ternary over `read_at` is exactly that.

Finally the two routes. Oriel registers none of these; they are yours.

```php
Route::post('notifications/read', [NotificationReadController::class, 'selected']);
Route::post('notifications/read-all', [NotificationReadController::class, 'all']);
```

The bulk route receives the [bulk-action envelope](10-tables/05-bulk-actions.md): a `mode` of `explicit` with `records`, or a `mode` of `all` with a `deselected` exclude list. Resolve `all` through the same table definition the page rendered, so the client cannot widen the set:

```php
public function selected(Request $request): RedirectResponse
{
    $validated = $request->validate([
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ]);

    $query = $validated['mode'] === 'all'
        ? NotificationsTable::make()->filteredQuery($request)->whereKeyNot($validated['deselected'] ?? [])
        : NotificationsTable::query()->whereKey($validated['records']);

    $query->whereNull('read_at')->update(['read_at' => now()]);

    return back();
}
```

Both branches start from the scoped query, so a posted uuid belonging to someone else matches nothing.

The unread count is a plain server-side count on the same scoped query, handed to the page as a prop:

```php
protected function extraProps(): array
{
    return ['unreadCount' => NotificationsTable::query()->whereNull('read_at')->count()];
}
```

Deriving it from the same query the rows come from is what keeps it from disagreeing with them.

### There is no bell, and where yours goes

Oriel ships no notification bell, and this is a decision rather than a gap. A bell lives in your application's shell, above and outside any page Oriel renders, and Oriel has no concept of a shell, a panel, or navigation. A component that had to be placed somewhere Oriel cannot see would be a component Oriel cannot honestly own.

Build it in your own layout, in three ordinary pieces. Share the count on every response:

```php
public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'unreadNotifications' => fn (): int => NotificationsTable::query()->whereNull('read_at')->count(),
    ];
}
```

Read it in your layout and paint a badge beside your notifications link. Because it is a shared prop, every Inertia visit refreshes it, so marking notifications read updates the badge with no polling and no websocket.

The cost, stated plainly: one indexed count per request. If that matters at your traffic, cache it or move it behind an [optional prop](https://inertiajs.com/partial-reloads) that only the layout requests.

### What is not supported

**Broadcast.** There is no `sendToBroadcast()`. Oriel's client is hydrated fresh on every visit, so a server-pushed event needs a connection that outlives the page, with its own authentication and reconnection story. That is a subsystem, not a method. Use Laravel's own broadcast channel directly if you need it; it writes to the same table.

**Actions replayed from a stored payload.** Covered above: `sendToDatabase()` refuses a notification carrying actions.

**Polling.** The reader is an ordinary page. It shows what was there when it was rendered, and refreshes when the reader navigates or reloads.

## When a request that is not a visit fails

Three Oriel requests are not Inertia visits: a modal's [prefill fetch](14-modals-and-effects.md), an [async options fetch](05-forms/04-select.md), and an [inline cell edit](10-tables/02-columns.md). They all speak one failure language, and two of its cases raise a notification of their own:

- **An expired session** (401 or 419) means the request was never seen by your application. No validation ran, and repeating it cannot help, so the reader is told to reload.
- **Being throttled** (429) means your application refused to look at the request yet, so the reader is told to wait. Nothing retries automatically.
- A validation failure, a server error, and a dead network are handled by each surface in its own way and raise no notification of this kind.

Rate limiting is your application's job: these are all routes you own, and only you know what the limits should be. What Oriel guarantees is defined behaviour when your limiter says no.

Design rationale: [ADR-0007 Notifications](adr/0007-notifications.md), extended by [ADR-0035 Notifications breadth](adr/0035-notifications-breadth.md).

Related pages: [Actions](06-actions.md), [Modals and effects](14-modals-and-effects.md), [Forms getting started](05-forms/01-getting-started.md), [Theming](08-theming.md).
