# ADR-0169: The shell's user menu and database notifications panel

Date: 2026-11-28
Status: accepted and built (2026-11-28). Reverses the `rejected` rows "Notification bell in the app shell" and, for the menu, "User menu / plugins" (plugins stay refused); amends ADR-0154, whose shell had a two state theme button and slots for the user menu and the bell.

## v5, read at source (5.9.0)

`filament/resources/views/components/user-menu.blade.php` and `theme-switcher` (three icon buttons, light, dark and system, "Enable light theme" and its siblings), `Panel::userMenuItems()`, the logout item posting to the panel's logout route. `filament/src/Livewire/DatabaseNotifications.php` and its view: the unread count on the trigger, `markAllNotificationsAsRead()`, `clearNotifications()`, `removeNotification()` (closing a database notification deletes it), the empty state "No notifications" with "Please check again later.", `getPollingInterval()` from `Panel::databaseNotificationsPolling()` (`30s` by default).

## Decision

- Core `Oriel\Oriel\Notifications\DatabaseNotifications`: `share(?string $polling = '30s')` adds the shared prop `orielDatabaseNotifications` (null for a guest): the reader's newest 50 Oriel rows (`Notification::storedFor()`), each `{id, title?, body?, status?, icon?, iconColor?, unread?, date}`, the unread count, the polling interval and the three urls. `routes()` registers `POST oriel/notifications/mark-all-as-read`, `DELETE oriel/notifications` and `DELETE oriel/notifications/{notification}` (names `oriel.notifications.*`), each acting on the signed in reader's own rows only, 403 to a guest and 404 for another reader's row. The application registers them in its authenticated web group, so CSRF is the web group's (tested with the middleware really running).
- Renderer `OrielShell`: `appearance` emits `light`, `dark` or `system`. A `user` prop (`OrielShellUser`: name, avatar url, items, sign out url) draws v5's user menu: initials or avatar, the theme choice as menu radio items, the application's items as links, Sign out posting to its url only when given. With no user and an `appearance`, the three choices draw as an icon radiogroup of native radios (the radio group pattern: one tab stop, arrow keys move and select). When the shared prop is present and the host fills no `bell` slot, the shell draws the bell with its unread count and a right slide over with Mark all as read, Clear, a close button per item, the empty state, and a poll of that one prop at the server's interval.
- Persistence and the no-flash early script stay the host's (the shell has no storage): the host's script must apply `system` through `prefers-color-scheme`.

## Divergences

Placement is the shell's top bar, not v5's sidebar foot (the maintainer allows it). The menu's identity is the host's prop, not a Panel's auth. A stored notification's actions are not drawn; they are their own row.

## Tests

Core `tests/DatabaseNotificationsPanelTest.php` (6): the share (own Oriel rows only, unread count, polling, urls), null for a guest, mark all read and clear and close scoped to the reader with another reader's row a 404, a guest's writes 403, and a write refused 419 without the CSRF token and accepted with it. Renderer `tests/shell.test.ts`: the radiogroup's three named radios, checked state and emit; the user menu only for a user, its initials, menu radio items checked and emitting, the application's item, sign out posting, none without a url; the bell absent without the prop and naming the count, the list, the three writes' urls, the empty state, the poll. Owed browser proofs: radio keyboard behaviour and focus, the user menu opening from the keyboard, the slide over's focus trap and return, an axe scan of both in light and dark, and the playground's no-flash script honouring `system`.
