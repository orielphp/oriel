# ADR-0007: Notifications v1

Status: accepted

Date: 2026-07-14

## Context

ADR-0005 limited a form's success feedback to a single flashed message that the destination page reads, and explicitly deferred "a notification or toast vocabulary for success and status feedback beyond a flashed message." This record defines that vocabulary: a server side `Notification` builder, how a sent notification travels to the client, and how the client renders it as a toast.

Notifications are the first Oriel concept that is not a node in the component tree. Every vocabulary so far (containers, fields, forms, choice fields) is a node the renderer dispatches on `type`. A notification is not authored into a page; it is raised as a side effect of handling a request (a form saved, a job queued) and shown as a transient toast. So it rides a side channel next to the component tree rather than inside it, and this record defines that channel. The future actions and effects vocabulary is expected to reuse the same channel shape for the effects it raises, so the shape is defined with that reuse in mind.

The reference renderer is Vue 3 on Inertia v3 with CLI vendored shadcn-vue components (ADR-0003). The toast surface is shadcn-vue's `sonner`, which wraps the `vue-sonner` library; its `Toaster` is a single mounted container and `toast()` is an imperative call. The status vocabulary is Filament's, `success`, `warning`, `danger`, and `info`, and the renderer maps it onto the vue-sonner API.

A note on numbering, matching ADR-0006. ADR-0002 originally penciled ADR-0007 in for TypeScript generation; ADR-0005 superseded that stale map and left the number unclaimed. This record claims ADR-0007 for notifications. TypeScript generation, action effects, and table payloads renumber to later records (0008 and beyond), as tracked in `docs/adr/README.md`.

## Decision

### Server API

A notification is built and raised with a Filament shaped fluent API:

```php
Notification::make()
    ->title('Message sent')
    ->body('We will reply within a day.')
    ->success()
    ->duration(5000)
    ->send();
```

- `title` (required) is the toast's primary line.
- `body` (optional) is a secondary descriptive line.
- Status is set by one of the intent methods `success()`, `warning()`, `danger()`, or `info()`, following Filament's names. Status is optional; a notification with no status set is neutral.
- `duration` (optional) is how long the toast stays, in milliseconds. When it is unset the client's default duration applies.
- `id` (optional) identifies the notification. When it is not set, `send()` assigns a stable id. The id is the key the client uses to avoid showing the same notification twice, and it lets the toast library update a toast in place rather than stack a duplicate.
- `send()` raises the notification. It does not return the component tree; it is a terminal side effect that puts the notification onto the flash channel described below.

The status vocabulary is Filament's on purpose, including `danger` rather than `error`. The renderer owns the mapping to whatever the toast library calls each status (on the reference stack, `danger` maps to vue-sonner's `toast.error`, which has no `danger` variant). Keeping the wire vocabulary Filament shaped means the mapping lives in one place, the renderer, and the server API reads like the rest of Oriel.

### Notification payload

A sent notification serializes to a small object:

```json
{
    "id": "9b1c...",
    "title": "Message sent",
    "body": "We will reply within a day.",
    "status": "success",
    "duration": 5000
}
```

`id` and `title` are always present. `body`, `status`, and `duration` follow the canonical minimisation rule and are omitted when unset (a neutral notification carries no `status`, a notification with no body carries no `body`, and a notification that defers to the client default carries no `duration`). This is the same "an omitted key carries the default meaning" discipline the wire protocol uses everywhere else.

### Flash and stacking

`send()` appends the serialized notification to an array held in Laravel's session flash under the key `oriel::notifications`. Appending, not replacing, so several notifications raised while handling one request ride as an ordered list and the client shows each in order. Flash is deliberate: session flash lives for exactly the next response and then expires, which is the one shot delivery a toast wants, and it survives the redirect that is the idiomatic Inertia success path.

### Delivery to the client

Oriel's service provider shares the flashed notifications as an Inertia prop, so a consuming application gets notifications working by installing the package with nothing to wire up. The share is guarded by a class existence check on Inertia, so in an application that does not use Inertia the provider does nothing and the notification API is simply unused rather than erroring.

The shared prop is `oriel.notifications`, an array that is empty on a request that raised no notification. Because the value comes from flash, it is populated only on the one response after a `send()` and is absent again afterwards.

This was chosen over shipping a middleware the host registers, and over documenting a manual share in the host's `HandleInertiaRequests`. A middleware adds a registration step and an ordering concern against the host's own Inertia middleware; a documented manual share pushes boilerplate into every consuming app where it can be copied wrong. An auto registered, class existence guarded share is the least ceremony for the common case and degrades to a no-op when Inertia is absent.

### Client mounting and consumption

The renderer exports an `OrielToaster` component. The host application mounts it once, in its persistent layout or app root, so the single toast container survives Inertia navigations rather than being torn down per page. `OrielToaster` wraps the vendored shadcn-vue `sonner` `Toaster` and owns all the wire semantics: it reads `oriel.notifications` from the Inertia page props, and for each notification it has not shown yet it raises a toast, mapping the Filament status to the toast library's call and passing the title, body, and duration.

The toaster guards against showing a notification twice. It keeps a set of the ids it has already raised, and skips any notification whose id is in that set. This is what makes delivery safe across the ways the same prop can resurface on the client: an Inertia partial reload that re-includes the shared prop, or a component re-render, does not re-toast, because the id is already in the seen set. Combined with flash being one shot on the server, a notification is shown exactly once.

Notifications are not schema nodes. `OrielToaster` is not registered in the component registry and is never produced by dispatching on a node `type`; it is a host mounted singleton that reads the side channel. This is the deliberate split between the component tree (authored structure) and the effect channel (things that happen while handling a request).

### Precognition and partial reloads

Live validation uses precognitive requests, which short circuit before the controller's success path and carry no flash, so they never deliver a notification. A partial reload that requests only some props may or may not re-include `oriel.notifications`; if it does, the seen id set prevents a re-toast. Neither interaction needs special handling beyond the seen id guard.

## Alternatives considered

- A shipped middleware the host registers, or a documented manual share in `HandleInertiaRequests`, instead of an auto registered share. Rejected for the common case: both add host side steps and failure modes for no benefit over a guarded auto share. The manual share remains available to a host that wants full control, since the shared prop key is documented.
- Last write wins instead of stacking. Rejected: a request that raises a warning and then a success would silently drop the warning. An ordered array shows both.
- No id on the payload, with the client toasting every payload it sees. Rejected: without an identity the client cannot dedupe a resurfaced prop except by hashing content, and it cannot update a toast in place. A server assigned id is cheap and makes both work.
- `error` rather than `danger` for the alarming status. Rejected: the server vocabulary follows Filament, and the renderer maps `danger` to whatever the toast library calls it, so the wire stays consistent with the rest of Oriel and the library specific name stays in the renderer.
- A dedicated JSON endpoint the client polls for notifications. Rejected: it duplicates transport that flash and Inertia already provide, and it forfeits the one shot, redirect friendly delivery that a toast wants.

## Consequences

- A consuming application that already uses Inertia gets notifications by installing the package and mounting `OrielToaster` once; no share wiring is required.
- Notifications are exactly once on the happy path: flash delivers them a single time and the client seen id set covers any resurfacing.
- The renderer owns the status to library mapping, so a different renderer (or a change of toast library) restates that mapping in one place without touching the server API or the wire vocabulary.
- The effect channel established here is reusable. The future actions and effects vocabulary can raise its effects through the same shared prop shape rather than inventing a second side channel.
- The server API has a side effect (`send()` writes to the session), so code that raises notifications needs a session, which every web request has and a pure unit test must arrange.

## Deferred to later records

- Persistent notifications that stay until dismissed, database backed notifications, and broadcast notifications (a notification center rather than a transient toast).
- Actions on a notification (buttons that trigger an effect), which wait for the actions and effects vocabulary that will reuse this channel.
- Per notification presentation beyond status: custom icon, color, or position overrides on a single notification.
- Table payloads, action effects, and TypeScript generation, which ADR-0002 had mapped to earlier numbers and which now follow this record and ADR-0006.

## Amended by ADR-0146 (2026-10-20)

`title` is no longer required and no longer always present. The review's D16 elected v5's shape: `title(?string)` defaults to null, a body only notification is allowed, and an unset title is omitted from the toast and from the stored payload, like `body`, `status` and `duration`. The renderer draws an untitled toast's body in the title line with no description beneath it. `id` is still always present. A reader of stored rows must allow for `title` being absent.
