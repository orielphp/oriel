# ADR-0035: Notifications breadth, and non-visit failure semantics

Status: accepted

Date: 2026-07-25

## Context

ADR-0007 shipped notifications as a title, a body, a status, and a duration, delivered through Laravel's session flash, auto-shared as an Inertia prop, and rendered as a toast. It deferred, explicitly: persistent notifications, database-backed notifications, broadcast notifications, actions on a notification, and per-notification presentation beyond status (icon, colour). This record closes the first, the fourth, and the fifth, decides the second in full without building it, and records the third as out of reach for a reason rather than for lack of time.

It also closes two gaps an audit found in the channel itself, which have nothing to do with breadth and everything to do with honesty. The first is that ADR-0021 D5 reasoned about how the shared prop behaves on a partial reload and got it wrong; the second is that two of the project's three non-visit calls swallowed every failure into one silent branch, so an expired session was indistinguishable from an empty result. Part B of this record is that fix, and it is the part with the most user-visible consequence.

The decisions were locked at a maintainer checkpoint under the ADR-0016 protocol v3, three rounds as announced: Round 1 the scalar field breadth and the channel (N1, N2), Round 2 the notification actions (N3, N4), Round 3 database notifications and the fixture/demo/scan questions (N5, N6). Every decision elected the recommendation. One sub-question (session-driver coverage) was carried from Round 1 and resolved in Round 3.

## The verified Filament v5 behaviour

Every shape below was read from the v5 source, not from memory.

- `Notification::make(?string $id = null)` takes the id as its make() argument and defaults it to `Str::orderedUuid()`. The docs recommend random ids and warn about "potential side effects when multiple notifications share the same ID"; a chosen id exists so a `close-notification` browser event can target one.
- `HasDuration` defaults `$duration` to the integer `6000`. `persistent()` is literally `duration('persistent')`, and the Alpine component checks `notification.duration && notification.duration !== 'persistent'` before setting its dismissal timer. Persistence is a **sentinel in the duration field**, not a second flag. `seconds(float)` multiplies by 1000.
- `HasIcon::getIcon()` returns a status-derived Heroicon when no icon is set: `danger` to `OutlinedXCircle`, `info` to `OutlinedInformationCircle`, `success` to `OutlinedCheckCircle`, `warning` to `OutlinedExclamationCircle`, and null for no status. `HasIconColor::getIconColor()` is `getBaseIconColor() ?? getStatus()`.
- `HasActions::getActions()` maps each entry through `defaultView(Action::LINK_VIEW)->defaultSize(Size::Small)`, so a notification action renders as a small **link** unless promoted with `->button()`. `Notification::toArray()` embeds `$action->toArray()`: a real Action, serialized whole.
- `Action` carries `shouldClose`, `shouldMarkAsRead`, and `shouldMarkAsUnread` on the wire, and its click handler resolves to `close()`, `markAsRead()`, or `markAsUnread()` in that precedence.
- Database notifications ride Laravel's own `notifications` table (`php artisan make:notifications-table`: `uuid id` primary, `string type`, `morphs notifiable`, `text data`, nullable `timestamp read_at`, timestamps) through `$user->notify($this->toDatabase())`. `getDatabaseMessage()` forces `duration => 'persistent'`, stamps `format => 'filament'`, and unsets the id, since the row's key becomes the id. The reader is a Livewire modal that **polls every 30 seconds** by default (`databaseNotificationsPolling('30s')`, `null` to disable).
- Broadcast is `$user->notify($this->toBroadcast())` over Echo, with the same array plus `format => 'filament'`.

Laravel's own shapes, also read from source: `ThrottleRequests` throws `ThrottleRequestsException('Too Many Attempts.')` with `Retry-After` in **seconds** plus the `X-RateLimit-*` trio. `Notifiable` provides `notifications()`, `readNotifications()`, and `unreadNotifications()`; `DatabaseNotification` provides `markAsRead()`, `markAsUnread()`, `read()`, and `unread()`.

## Decisions

### N1a: persistence is a sentinel in the duration field

`persistent()` sets the duration field to the string `'persistent'`, exactly as v5 encodes it, and the wire carries `duration: 'persistent'`. `persistent(false)` clears it back to unset, so the client default applies and the key is omitted.

One field answers "how long does this toast live", so `duration(3000)->persistent()` cannot produce a contradiction the renderer has to arbitrate. The alternative, a boolean `persistent` prop beside an integer duration, keeps the types narrower at the cost of exactly that arbitration; the sentinel was elected on the v5 tiebreaker and on the single-source-of-truth argument. The cost is a `int|string|null` field in PHP and a `number | string` on the client, both of which the renderer narrows in one place: the sentinel maps to `Infinity`, which is what vue-sonner treats as "no timer".

`seconds(float)` ships alongside, for Filament naming parity.

### N1b: a repeated id updates its toast, and this is BREAKING

ADR-0007's seen-id set skipped any id it had already shown. That made a predictable id useful for deduping and useless for anything else: `Notification::make('greeting')` twice in a session said nothing the second time, silently.

The client now keeps a map of id to payload signature rather than a set of ids. A repeat whose payload differs re-publishes under the same id, which vue-sonner treats as an update in place, so the toast on screen changes rather than a second one stacking. An **identical** repeat is still skipped, because a resurfaced shared prop or a re-render must not restart a toast's dismissal timer.

This is labelled BREAKING under the ADR-0016 policy: an application that sent the same id twice with different content got one toast and now gets one *updated* toast. The migration cost is nil for anyone using generated ids (the overwhelming default, and what both Filament and this record recommend) and is a behaviour improvement for anyone who chose an id deliberately. There is no wire change.

### N1c: icons come from the curated registry, and a status keeps its own

`icon(string)` and `iconColor(string)` are additive props, omitted when unset. Icon names resolve through the ADR-0024 D3 curated lucide registry, so `registerIcons()` governs which names exist and an unknown name renders nothing with a development warning, per the ADR-0002 tolerant runtime. The divergence from Filament's Heroicons is the one ADR-0024 already recorded and is not relitigated here.

A status with no explicit icon keeps the icon it already had: the vendored toaster's own per-status glyph. That matches v5, where the status implies a Heroicon, and it avoids a silent visual regression on every status toast in existence.

`iconColor` defaults to the status colour, mirroring v5's `getBaseIconColor() ?? getStatus()`. One implementation detail is worth recording because it is a real limitation: the vendored toaster's status glyph is supplied by a slot and cannot be recoloured from a toast payload, so `iconColor()` with no `icon()` resolves the status's own name out of the registry instead (`success` to `circle-check`, `warning` to `triangle-alert`, `danger` to `octagon-x`, `info` to `info`, chosen to match the glyphs the toaster already paints). The three new names were added to the registry for it.

### N2a: the shared bag is always sent, correcting ADR-0021 D5

ADR-0021 D5 stated that a scoped `only: ['envelope']` visit drops the shared `oriel` prop, and then argued the loss away: state changes flash nothing, mutations 303-redirect to a full visit, "and Laravel flash data bypasses the `only` and `except` filter entirely in any case."

That last clause is true of the flash bag and irrelevant to the outcome. Tested here rather than reasoned about: a notification flashed by request N, followed by a scoped visit as request N+1, is **destroyed**. The prop that carries it is filtered out of the response, and the flash ages out on that same request, so it is not merely absent from the scoped visit, it is gone from the next one too.

The shared bag is therefore wrapped in `Inertia::always()`, verified against the installed inertia-laravel to bypass partial filtering. A notification now arrives on the scoped visit itself and cannot be eaten by one. The cost, stated plainly, is that the share closure runs on every table sort, filter, search, and page change: it reads two session keys and resolves a handful of translations, with no queries. D5 rejected `always()` for defeating the point of a lean partial; it did so without the knowledge that the alternative destroys notifications, which is the new information that reverses it.

The channel is pinned by tests in both repos, including the scoped-reload case, so the claim is now held by something other than prose.

### N2b: driver coverage is a test, not a sentence

The flash channel requires a session driver that persists across requests. The suite's `array` driver only appears to satisfy that because a single process serves every request in a test; in production it would drop every notification silently. That asymmetry is precisely the rule 6 blind-spot class, so the channel's feature tests run under both `array` and `file`, and the requirement is documented. `cookie`, `database`, and `redis` all satisfy the same property and are not separately tested, which would add runtime without adding information.

### N2c: both delivery paths share one dedupe

ADR-0033 D4 added a second delivery path: a non-navigating cell edit returns its bag inline, because a flash would surface later on an unrelated page. Confirmed and pinned on both sides. On the client, the shared prop and the inline bag are concatenated into one computed and pass through one signature map, so the N1b semantics are identical whichever transport carried the payload. On the server, an inline bag never *also* flashes, which is the half no client-side dedupe could rescue: the same notification arriving twice under two different ids would be indistinguishable from two notifications.

### N3a: an action on a notification is a real Action node

`actions(array<Action>)` embeds each action as a full node, the same shape `Action::toNode()` produces anywhere else and the same choice v5 makes with `$action->toArray()`. Navigation, posting, colour, disabled state, and confirmation all arrive with no second vocabulary and no second dispatch path; the renderer reuses `OrielAction`, so a confirming in-toast action opens the identical hoisted ADR-0015 dialog a row action opens.

The alternative, a flat `{label, url, method}` record, is smaller and forks immediately: the first thing anyone asks for is an undo that confirms, which the record cannot express.

A modal **form** is refused at construction, because a toast is not a place to host one and the effects channel already opens a modal from a handler when that is what is wanted.

### N3b: a toast closes when its action dispatches

Firing an in-toast action dismisses that toast at once. The handler's own flashed notification then lands as the only toast on screen, which is the whole point: leaving the original up produces "Undone" stacked under a live "Undo".

Dismissal is keyed on **dispatch**, not on the trigger click. That distinction is load-bearing rather than pedantic: a confirming action's dialog is a child of its toast, so dismissing on the trigger click would tear the dialog down before it could be answered. `OrielAction` therefore emits a `dispatched` signal at the one place both its plain and confirmed paths converge.

v5 makes this opt-in through `->close()`. Oriel makes it the default and does not ship the flag, because no consumer for the off state has appeared and the ADR-0016 anti-ceremony rule forbids speculative surface.

### N3c: two actions, and the link treatment is the toast's default

A toast carries at most two actions, refused at construction past that. Two is what the reference toast library structurally supports and what v5's own examples show; a third has nowhere to render.

`Action` gains `button()` and `link()`, Filament's names. The `variant` prop is emitted **only** when an author is explicit, so every action node that has ever shipped is byte-identical and the solid button remains the default everywhere. A notification stamps `variant` on its embedded actions on the way out, defaulting them to `link`, which is exactly where v5 applies its own `defaultView(LINK_VIEW)`.

`markAsRead()` and `markAsUnread()` are **not** ported. They are meaningless without database notifications, and a method that silently does nothing is worse than an absent one. `close()` is subsumed by N3b.

### N4b: the ARIA reality decides the focus question

The reference toaster renders `<section aria-label="… altKey+T" tabindex="-1" aria-live="polite" aria-relevant="additions text" aria-atomic="false">`, and its own source comments the intent: *"Remove item from normal navigation flow, only available via hotkey"*. Toast content is deliberately outside the tab order and reachable through the container hotkey.

That design is kept. The container's accessible name becomes a translated Oriel string, since the library appends the hotkey hint to it and an untranslatable label would announce half in English. Two alternatives were weighed and rejected: making an action-bearing toast tab-reachable inserts a moving target into the tab order mid-task and needs a vendored edit under rule 2; treating a persistent action-bearing toast as `role="alertdialog"` with a focus trap is simply wrong for something non-modal that stacks and may auto-dismiss.

The consequence is documented rather than papered over: **an action in a toast must never be the only route to an operation.** It is an accelerator for what is reachable elsewhere.

One thing axe found rather than reasoning: the link treatment paints `text-primary`, which on a solid status surface (a warning toast) fails contrast outright. An in-toast action therefore inherits the toast's own foreground and keeps a permanent underline. The colour is redundant on an already status-coloured surface, and a hover-only underline is not an affordance a keyboard or touch reader has.

### N5: database notifications are decided in full and built next

The shape is settled here so the next session executes rather than re-designs, and this session ships whole rather than half.

**The writer.** A `sendToDatabase($recipients)` equivalent over Laravel's own `notifications` table through `Notifiable`, with a `toDatabase()` that returns the same payload `toArray()` produces, forced to `duration: 'persistent'` (a stored notification has no auto-dismissal to speak of) and with the id dropped, since the row's uuid becomes the id. Oriel ships no migration of its own: `php artisan make:notifications-table` is Laravel's, and duplicating it would be a second source of truth for a table Oriel does not own.

**The reader is composed from what already exists, and is documented as THE pattern.** A `Table` over the notifications query, with `read_at` as a filterable column; mark-as-read as a **bulk action**; mark-all as a toolbar action; the unread count as a page prop. This invents no protocol surface, no node type, and no panel chrome, and it is consistent with how Resources already work. The application owns every route, because Oriel does not register routes and this is not the feature to start with.

The rejected alternative is a dedicated bell node with unread polling. It is closer to v5's UX and it drags in a genuinely new placement concept: the bell lives in the application **shell**, outside any envelope, so its data cannot come from the envelope at all. It would need the shared prop or an ADR-0033-style non-navigating fetch plus a poll interval, and Oriel has deliberately never had a shell, panels, or navigation. If that changes, the bell is revisited then, with the placement question answered first.

Mark-as-read semantics follow Laravel exactly: `markAsRead()` stamps `read_at`, `markAsUnread()` nulls it, and "unread" is `read_at IS NULL`. Nothing is invented.

**Broadcast stays out**, and the reason is architectural rather than scheduling: Oriel's client is hydrated per visit, so a server-pushed event needs a connection that outlives the page lifecycle, with its own auth and reconnection story. That is a project, not a field.

### N6: no fixture applies, and the payload gets tests instead

A notification is not a node. It has no `type`, `props`, or `children`, it never appears inside an `Envelope`, and `protocol/oriel-protocol.schema.json` cannot validate it. Adding one to `fixtures/` would make the fixture tree mean two different things and would sit outside `BuilderParityTest` and the schema guard, which are what make a fixture meaningful in the first place.

So: **no fixture, and the wire contract is pinned by explicit payload tests** — every field's presence and omission, the embedded action node, the persistent sentinel, the construction guards. Every existing frozen fixture is byte-identical, verified by the parity suite; the one fixture that came close to changing was the editable-table fixture, and the change was reverted rather than made (see below).

**The residue on the expired message.** Part B introduces one shared `expired`/`throttled` pair in the shared bag, read by the prefill fetch and the options fetch. The cell edit's own expired message predates it as `tables.edit_expired`, emitted into a table's translations block, which appears in a frozen fixture. Moving it would mutate that fixture and break a shipped translation key for a purely cosmetic gain, so the surface keeps its own string with identical wording. One contract, three surfaces, two string homes: recorded here rather than tidied away, and the shared pair is the contract from here on.

## Part B: non-visit failure semantics

Oriel has exactly three requests that are not Inertia visits: a modal's prefill fetch (ADR-0018 D3), an async options fetch (ADR-0031 D1), and an inline cell edit (ADR-0033 D1). A visit gets failure handling free, because Inertia's router owns the response. A bare fetch owns none of it, and the first two caught **everything** into one branch, so an expired session rendered as "This form could not be loaded" or as "no matches" and the reader retried forever.

One shared classification now serves all three:

| Status | Kind | Why it is its own case |
| --- | --- | --- |
| 422 | `validation` | The server looked at the payload and rejected it. Only this one has a message worth showing beside a field. |
| 401, 419 | `expired` | The request was never seen. No validation ran, nothing came back, and only a reload helps. 401 is the realistic status for the two GETs, because Inertia's client sends `X-Requested-With`, so Laravel answers an unauthenticated read with JSON rather than a login redirect; 419 is what a mutating call gets from the CSRF middleware. |
| 429 | `throttled` | Refused for asking too often. Only waiting helps. `Retry-After` is parsed in both RFC 9110 forms (Laravel sends seconds; a proxy may send a date). |
| any other | `fatal` | A 500, a 403, a 404. The surface shows its own error state and says nothing more. |
| no response | `offline` | The network died or the request aborted. Deliberately unchanged and quiet. |

Per surface:

- **Prefill fetch.** Keeps its fetch-error state, because the form genuinely has no values, and *additionally* raises the expired or throttled notification. Both, deliberately: the error state is what is true about the form, the toast is what is true about why.
- **Options fetch.** Stays usable: the remote list clears, the static options come back when the query does, and the combobox is never wedged. On a 429 it backs off until `Retry-After` elapses, because this endpoint fires per keystroke and hammering it would hold the limiter's own window shut. The retry happens on the reader's next keystroke past the cool-off, not on a timer of ours.
- **Cell edit.** Already treated 419 specially (the ADR-0033 amendment); now widened to the shared classification, so a 401 says the same thing and a 429 tells the reader to wait instead of blaming the value they picked. The cell rolls back in every case, as before.

**Nothing auto-retries**, anywhere. A caller that could not get an answer has no reason to believe an immediate identical request is more welcome.

**Throttling itself is the application's job, and that is not a hedge.** Oriel ships no rate limiter and should not: the options endpoint, the prefill route, and the cell endpoint are all application-owned routes (ADR-0018 D3, ADR-0031 D1, ADR-0033 D2), and only the application knows what its limits are. What Oriel owes is defined behaviour when a limiter says no, which is what this part is. The documentation says so where each call is documented.

## Consequences

- A notification can now hold a decision: persistent, icon'd, and carrying up to two real actions with confirmation. The machinery is entirely reused; the only toast-specific code is a description-region component, because the reference library's own action slot stringifies its label and cannot host a component.
- The flash channel is no longer able to eat a notification, and the claim is held by a test rather than by an ADR paragraph that turned out to be wrong.
- The three non-visit calls speak one failure language, so the next non-visit call inherits it instead of inventing a fourth silence.
- Database notifications are a decided design with a known writer, a known reader pattern, and no protocol surface. The next session builds; it does not re-argue.
- The parity rows for persistent, icon, iconColor, predictable id, and notification actions move to full or partial. Database and broadcast stay missing, annotated with their status: one decided-and-unbuilt, one architecturally out of scope.

## Deferred

- ~~The database-notification writer and the documented reader pattern, decided above (N5), to be built next.~~ Built; see the 2026-07-26 amendment.
- Broadcast notifications, blocked on a persistent client that outlives the Inertia page lifecycle.
- A bell node and any shell-level placement, blocked on Oriel having a shell at all.
- `close()` as an explicit per-action flag, until an author wants a toast to survive its own action.
- Anything that would make a toast action tab-reachable, unless the reference library's own design changes.

## Rejected

- A boolean `persistent` prop beside an integer duration (N1a): two props that can contradict each other, where v5 has one that cannot.
- Suppressing a repeated id (N1b): it makes a chosen id useful only for deduping, and silently drops the second thing an application tried to say.
- Dropping the status glyph when no `icon()` is set (N1c): one mechanism for icons, at the cost of silently stripping the icon from every status toast that ships today.
- A flat `url`+`method` action record (N3a): smaller, and it forks the action vocabulary at the first request for a confirmation.
- Holding a toast open until its action's visit lands (N3b): honest about in-flight state, and it produces the double-toast the decision exists to avoid.
- Porting `markAsRead()` as a no-op placeholder (N3c): speculative surface that lies about what it does.
- Making a toast tab-reachable, or treating one as a dialog (N4b): both fight the library's explicit design, and the second is wrong about what a toast is.
- A dedicated bell node with polling (N5): the closest to v5, and it needs a shell concept Oriel does not have.
- A notifications fixture directory (N6): it would sit outside every guard that makes a fixture mean anything.

## Amendment (2026-07-26): database notifications as built

N5 decided the shape and this records what executing it produced. The shape held: nothing here reopens a decision. Six sub-decisions it left open were resolved at a maintainer checkpoint (one round plus one follow-up), and one of them went against the recommendation, which is the interesting part.

### The verified references, re-read for this work

Laravel 13.19.0, from the installed framework. `make:notifications-table` is the command name, with `notifications:table` a registered alias. The stub is `uuid id` primary, `string type`, `morphs notifiable`, `text data`, nullable `timestamp read_at`, timestamps. `DatabaseNotification` casts `data` to **array** and `read_at` to datetime, guards nothing, and its `markAsRead()` is itself guarded (`forceFill(['read_at' => now()])->save()` only when currently null). `Notifiable::notifications()` is `morphMany(...)->latest()`. `DatabaseChannel::getData()` prefers `toDatabase()` over `toArray()`, and `buildPayload()` takes the row's `id` from `$notification->id` and its `type` from `get_class($notification)`.

Filament v5.7.3 (the tag is `5.x` HEAD), from source. `sendToDatabase(Model|Authenticatable|Collection|array $users, bool $isEventDispatched = false)` loops `$user->notify($this->toDatabase())`. `getDatabaseMessage()` is `toArray()` plus `duration = 'persistent'` plus `format = 'filament'`, with `id` unset. Its reader query is `$user->notifications()->where('data->format', 'filament')` — the marker exists precisely so a shared table can be scoped. Actions are stored whole and rehydrated by `fromDatabase()`, whose click handler resolves `markAsRead()` to an Alpine window event carrying the row uuid. The bell is a topbar Livewire component on a 30-second `wire:poll`.

### DB1: the writer ships, the reader is documented

`sendToDatabase($recipients)`, `toDatabase()`, and `getDatabaseMessage()` on `Notification`, plus one small `Oriel\Oriel\Notifications\DatabaseNotification` (a Laravel notification bound to the database channel, carrying the built payload and nothing else). No reader API, no notifications Resource. This mirrors what ADR-0029 found about Resources: the composition is the product, and a convenience wrapper over a one-line query would be a second surface to maintain and to keep honest.

**The stored payload contract**, stated so a reader can rely on it: `title` always; `body`, `status`, `icon`, `iconColor` when set; `duration` always the string `persistent`; `format` always the string `oriel`. No `id`, because the row's uuid is it. The `type` column is the FQCN of the shipped notification class.

Two deliberate divergences from v5. Its `toArray()` emits every key including nulls where Oriel minimises canonically, which is the ADR-0002 rule and not worth breaking for this. And its second `sendToDatabase()` argument exists to dispatch a broadcast event per recipient; with no broadcast story the parameter is absent rather than present and inert, which also lets the whole recipient set go to Laravel's sender in one call rather than in a loop.

**Actions are refused.** `sendToDatabase()` throws on a notification carrying them. Filament stores and rehydrates them because its reader is bespoke chrome that can; Oriel's documented reader is a Table, and a Table declares its actions on itself rather than reading them per row out of a payload. Storing them would write bytes nothing renders, which is exactly what N3c refused when it declined to port `markAsRead()` as a no-op. This is the one place the amendment adds a guard rather than a capability, and it is the same reasoning as the decision it descends from.

### DB2: dot-path column keys, elected against the recommendation

The precondition was reported first, as asked: **Oriel columns had no path resolution of any kind.** `Table::serializeModelRow()` read `$model->getAttribute($key)`, the sort applied `orderBy($key)`, and the search applied `orWhere($key, 'like', ...)`. So `TextColumn::make('data.title')` rendered null, and — the trap worth naming — `TextColumn::make('data->title')` rendered null while sorting correctly, because Laravel's grammar treats any column containing `->` as a JSON selector.

The recommendation was app-side accessors and `formatStateUsing` closures, on the grounds that a table feature deserves its own session rather than being buried in a notifications ADR. The maintainer elected to build dot-path support instead. That is the better call on the merits: a reader that has to write an accessor per payload key is not the pattern this record set out to document, and the roadmap item would have been filed against the same work anyway.

The scope, elected in the follow-up round: **display always, query when JSON-backed.** One authored key, two resolutions.

- Display walks the path with `data_get`, so it reaches a cast array and a loaded relation alike. A flat key keeps the exact `getAttribute()` call it always had, so every column that has ever shipped serializes byte-identically.
- Query compiles `a.b` to `a->b`, verified in the grammars rather than assumed: `Grammar::isJsonSelector()` fires on any column containing `->`, and `orderBy` compiles through the same `wrap()` as `where`, so sorting and searching cannot diverge. Both SQLite and MySQL route it to `json_extract`.
- A path is queryable only when its head is a JSON cast on the query model. A relation path displays fine and has no SQL translation without a join, so `sortable()`/`searchable()` on one throws on the render path, naming the column. That is a deliberate choice of a loud failure on the page's first request over a driver error about a column that does not exist.
- Summaries over a path stay refused, and that guard already existed: `AggregateExpression::identifier()` had anticipated "a dotted relation path" by name.

Recognised cast types are the four built-ins (`array`, `json`, `object`, `collection`). A custom cast class that happens to serialise as JSON is not recognised and stays display-only, because the alternative is maintaining a list of everything that might.

One thing checked rather than assumed: the derived label. Oriel's chain is `beforeLast('.')->afterLast('.')->kebab()->replace(['-','_'],' ')->ucfirst()`, and re-reading v5.7.3's `HasLabel` confirms it is Filament's, character for character. So `data.title` headers as "Data" in both, and a path column is labelled explicitly in both. Not a divergence, and now documented so it does not read as one.

### DB3, DB4, DB5: the demo

The playground has no login, deliberately, so it pins one fixed demo notifiable resolved in a single greppable place and says so loudly on the page itself. The docs carry the security note either way, and it is the most important paragraph in them: the `notifications` table holds every recipient's rows, so a reader must start from `$notifiable->notifications()` and never from the model's query. Two feature tests pin it from both sides — another notifiable's rows never render, and posting a foreign uuid to the bulk route marks nothing.

The reader is a Page rather than a Resource, since there is nothing to create or edit. A row click does nothing: an Oriel payload carries no `url` (the actions that could carry one are refused), so there is nowhere to go, and marking read by looking would make reading destructive by accident.

The unread badge is demoed in the playground's own layout, from the playground's own shared prop. That is the honest answer to "where does the bell go" and it required no package surface, which is the claim N5 made when it rejected the bell.

It also had a consequence worth recording. Sharing an app-wide count on every response means every page reads a table, and the playground's browser suite had been skipping `RefreshDatabase` on the grounds that the Oriel pages were DB free. That stopped being true. The suite now runs under `RefreshDatabase` throughout; the alternative was swallowing a `QueryException` in the share and reporting zero, which would hide a real outage behind a silent badge. The cost measured at roughly two seconds across 194 tests.

### DB6: records

No breaking change; every addition is additive. **No fixture was touched**, as N6 predicted: a notification is not a node, and dot-path resolution changes no serialization for any key without a dot. The parity rows moved as listed in `docs/filament-parity.md`, with the bell and stored actions split out as their own rows so that "missing" carries its reason.

### The residual judgment call

`defaultSort('read_at', 'asc')` puts unread first because null sorts lowest, which is the whole trick and needs no special-casing. It also means read rows are ordered by when they were read, oldest first, which is not what an inbox usually does. Leaving it costs a reader one click on "Received"; fixing it needs a secondary sort the table cannot currently express, since a base query's own `ORDER BY` would demote the reader's sort to a tiebreaker. Recorded rather than papered over.

## References

- ADR-0007 Notifications v1 (the channel this extends: flash, the auto-shared prop, the seen-id dedupe, the status vocabulary).
- ADR-0010 Theming (the toast palette through the Oriel tokens rather than the library's rich colours).
- ADR-0013 Global configuration (`configureUsing()` on `Notification`, unchanged).
- ADR-0014 Localization (the new chrome keys, and why the toast container's label is one).
- ADR-0018 Effects and modals (the sibling channel in the same shared bag; the prefill fetch Part B fixes).
- ADR-0021 Pages and partial reloads (D5, corrected by N2a).
- ADR-0024 Column display breadth (D3, the curated icon registry this reuses, and the recorded Heroicon divergence).
- ADR-0031 Select breadth (D1, the options fetch Part B fixes).
- ADR-0033 Editable columns (D1/D4, the inline bag as the second delivery path; L2, the optional Action slot; the amendment's 419 treatment Part B generalizes).
- Filament v5, read from source: `packages/notifications/src/Notification.php`, `Concerns/HasDuration.php`, `Concerns/HasIcon.php`, `Concerns/HasIconColor.php`, `Concerns/HasActions.php`, `resources/js/components/notification.js`, `docs/02-database-notifications.md`; `packages/actions/src/Action.php`.
- Laravel, read from source: `Illuminate/Notifications/Console/stubs/notifications.stub`, `Illuminate/Notifications/DatabaseNotification.php`, `Illuminate/Notifications/HasDatabaseNotifications.php`, `Illuminate/Routing/Middleware/ThrottleRequests.php`.

## Amendment (2026-07-27): the fourth non-visit call was a precognitive one, and it was floating

Part B named three requests that are not Inertia visits and gave them one classification. It missed a fourth, because that one does not look like a request from the call site: a Precognition validate-only call. ADR-0041 recorded the consequence as an inherited property rather than a defect ("an unhandled status on a validate-only request rejects a floating promise, because `validate()` returns the form rather than the promise"). It is a defect, it predates the wizard, and it fires on every `live()` blur. It is closed here.

The mechanism, read from the installed packages rather than inferred. `@inertiajs/vue3` 3.6.1 returns the FORM from `validate()`, so no caller can hold the promise. `laravel-precognition` 2.0.0 catches its own request in the debounced validator, swallows a cancellation and a 422, and re-rejects everything else; nothing downstream holds that derived promise either. The rejection therefore reaches the console and nothing else.

**A status handler cannot fix it.** The precognition client routes exactly six statuses to a config callback (401, 403, 404, 409, 422, 423) and rejects on every other one with no hook to intercept, so a 419, a 429, and a dead connection are unreachable from the call site by construction. The fix is an `unhandledrejection` listener, armed by the client's own `onStart` and disarmed one macrotask after its `onFinish`. Both hooks fire exactly once per REAL request (a debounced-away call produces neither), so the window is the request rather than the session, and a rejection is absorbed only when it also looks like something the precognition transport produces. It classifies through the same `classifyFailure()` the seam uses and reports through the same `messageFor()`, so an expired session and a throttled endpoint say beside a form exactly what they say beside a combobox.

**What the classification can and cannot see, stated rather than glossed.** The precognition client asserts the `Precognition` response header before it looks at the status, and Laravel sets that header in `HandlePrecognitiveRequests` by tapping the response on the way back out. A failure rendered INSIDE that middleware keeps its status, because `Illuminate\Routing\Pipeline::handleException` renders an exception into a response that propagates back through the outer middleware: a 422 from the FormRequest, a 429 from route-level `throttle`, a 500. A failure rendered OUTSIDE it loses its status entirely: the header is absent, the client throws a plain `Error` naming the missing middleware, and the real status is gone before any caller can read it. The archetype is a 419, because CSRF is group middleware and is therefore always outer to a route's precognition middleware. Those land as `fatal`, which this record already defines as the quiet case, and the wizard's own `unavailable` message covers the one surface where silence would strand a reader. This is a limitation of the transport, not a decision, and it is recorded so the next reader does not go looking for a bug.

Nothing auto-retries here either. The guard classifies and reports; it owns no transport, so the rule holds by construction rather than by discipline.

Part B's table is unchanged. What changes is its reach: four call sites, one classification.

## Amendment, 2026-08-19 (ADR-0068): a fourth failure kind, because a refusal is not a crash

Part B's table gains one row. `403` was classified inside `fatal`, and the kind's own comment named it: "Any other non-2xx: a 500, a 403, a 404."

That was right while it lasted, and what changed is not the classification's reasoning but the traffic. `fatal` is deliberately SILENT, and the reason is good: a 500 and a dead network are things the surface's own error state already shows, and a toast per dropped request during a flaky connection is noise rather than information. No surface produced a 403 on purpose, so nothing was lost by lumping it in.

ADR-0068's non-navigating save produces one on purpose. Its per-record authorization check runs server side and answers `403` when it refuses, which makes a refusal an **expected outcome of a working feature** rather than an accident. And a refusal is the one failure where the surface shows the reader nothing at all: the value simply goes back to what it was, so a reader who flipped a toggle and watched it flip back has been told nothing. Silence is exactly wrong there.

So `forbidden` is its own `NonVisitFailureKind`, with `403` mapped to it in `classifyStatus()` and its own message in the shared `oriel.errors` prop (`oriel::notifications.forbidden`).

**This improves the three earlier consumers rather than only serving the new one**, which is the argument for widening the shared classification instead of handling 403 inside the new call site. A 403 from the cell edit, from the record reorder, or from an options fetch now speaks to the reader too, where before each was silent. That is the whole point of the seam: a status cannot mean one thing in one place and another somewhere else. Every existing consumer already routed anything that was not `validation` to its own fatal handling, so none of them changed behaviour except to gain a message.

A host that has published the package translations should publish the new key. An unpublished one falls back to the English default, as the other three do.

## Amended by ADR-0145 (2026-10-19)

`Notification::status()` is public and validated against the four names the toaster draws, and `send()` returns the notification.


## Amendment (2026-11-28): stored actions built

The refusal of actions on a database notification is reversed by ADR-0169 amendment 1. Its ground, that the composed table reader cannot render them, no longer holds once the shell's panel draws each stored row; actions that navigate, close, or mark as read or unread are stored and drawn there.

## Amendment (2026-12-02, round 24)

A refusal (403) of a modal's prefill fetch, the record an edit option or a row modal loads, no longer keeps the error state that Part B's prefill bullet describes: the modal now closes and leaves only the refusal toast, because a retry would be refused again. A 404, a 401 or 419, a 429, a 500 and a network failure keep the retry panel. The parent action's cancel-on-close handling is not applied to a refused load. BREAKING for a reader who saw the panel on a refusal. Tests: renderer `tests/modal.test.ts` 'closes on a 403, leaving only the refusal toast, where a 500 or a dead network keeps its retry'; playground `OrielUsersTest` 'refuses a guest's edit of an account that can sign in on screen and changes nothing, while a demo person is still edited'.

## Amendment (2026-12-04, round 38, decisions D36 and D37): a table write that failed speaks one way, and a server toast speaks alone

Part B's classification was applied by three table writes with two ladders. A cell edit answered a 429 with the throttle message even when the answer carried the server's own notification, a record reorder stayed silent there and left the server's toast alone, and the column layout save showed one generic toast for everything except an expired session and never delivered a toast the server sent.

**D36.** `speakWriteFailure()` now stays silent whenever the answer carried a notification of the server's own, a throttle included. The expired session is the one exception: it still always speaks, with or without a server toast, because it never reached the application. The reorder's special case is gone.

**D37.** The column layout save decodes its answer with `decodeWrite()` and delivers the server's bag as the cell edit and the reorder do, and speaks a failure through `speakWriteFailure()` with its own failed label ("Could not save your column layout. It applies until you leave the page."). So the three table writes now tell the reader the same thing for the same answer: a 422 the failed label with the first validation message as its description, a 419 or 401 the expired string, a 429 the throttle string, a 403 the refusal string, a 500 or a dead network the failed label with no description, and any of 403, 429 and 500 with a server toast, nothing but that toast. A saved layout's own toast is delivered too.

**BREAKING for what a reader sees.** A throttled cell edit whose answer carries a toast no longer adds the throttle message. The column save's 422, 429, 403, 500 and network failure no longer show the one generic toast, and a toast on a failed or saved column layout is now shown. No wire change. Tests: renderer `tests/write-failure-toasts.test.ts` (the row "throttled with a server toast", for the cell edit and the reorder) and `tests/column-persistence.test.ts` ("says what the others say on a failed save").

**D40 (decided 2026-12-07, "Same rule everywhere (Recommended)").** The rule D36 set for the three table writes now holds for every write that navigates nowhere: the form autosave, a repeater's and a builder's item actions and the global search's result actions. `writeFailureMessage()` adds nothing when the answer carried a notification of the server's own, a throttle included, so a 429 whose body carries a toast shows that toast alone. An expired session (419 or 401) still always speaks, with or without a server toast, as in D36, because it never reached the application. Without a server toast nothing changes: a 429 still says to wait, a 403 the refusal, any other 4xx but a 422 the generic failure, and a 500 or a dead network stay quiet (autosave puts the change back silently, as before). BREAKING for what a reader sees: a throttled autosave, item action or search result action whose answer carries a toast no longer adds the throttle message. No wire change.


## Amendment (2026-12-21): broadcast is built over the application's own Echo

**Decision (maintainer, 2026-12-10, opt in):** when the application has Laravel Echo set up, the bell updates live and a `broadcast()` toast appears. Oriel opens no socket, adds no dependency and registers no channel. This reverses the refusal of "Broadcast stays out" above and the line in the follow ups list.

**The ground that fell.** The refusal said a server pushed event needs a connection that outlives the Inertia page lifecycle. The default shell is a persistent layout, mounted once across visits, so it can hold a listener on a connection the application created. What stays the application's is the part the refusal was right about: Echo's creation, its driver and credentials, and the channel authorization.

**v5's contract, confirmed 2026-12-21 through Context7 (`/filamentphp/filament`, 5.x) and read in the installed source (`filament/notifications`).** `Notification::broadcast($users)` calls `$user->notify($this->toBroadcast())`, whose data is `toArray()` plus `format => 'filament'`. `sendToDatabase($users, bool $isEventDispatched = false)` notifies, then dispatches `DatabaseNotificationsSent::dispatch($user)` when the flag is true. That event implements `ShouldBroadcast`, broadcasts on a `PrivateChannel` named by `receivesBroadcastNotificationsOn()` when the model has it and `Class.With.Dots.{key}` otherwise, `broadcastAs()` returns `database-notifications.sent` and it carries no payload. The panel listens with `Echo.private(channel).notification(callback)` and `.listen('.database-notifications.sent', ...)`, and creates Echo from `config('filament.broadcasting.echo')`.

**Built (core).** `Notification::broadcast($recipients)` sends the toast array, with `format => 'oriel'`, through Laravel's broadcast channel, using an internal `BroadcastNotification` that defines `broadcastWith()`. Laravel's default `broadcastWith()` merges its own notification uuid over the payload's `id`, which would drop the id of `Notification::make('greeting')` and defeat a toast's update in place, so Laravel's `method_exists($notification, 'broadcastWith')` check is used to keep the author's id. `sendToDatabase($recipients, bool $isEventDispatched = false)` dispatches Oriel's own `DatabaseNotificationsSent` per recipient, with v5's `broadcastAs()` and no payload. It also implements `ShouldDispatchAfterCommit`, which v5's does not, so a queued broadcast cannot reach the reader before a surrounding transaction commits the row. `Broadcasting::channelFor()` applies Laravel's rule once for the event, the toast and the shared prop. `Broadcasting::share()` adds the shared prop `orielBroadcast` (`{channel}` for a signed in reader, null for a guest) and adds nothing at all while `broadcasting.default` is unset, `null` or `log`. `DatabaseNotifications::share()` includes it.

**Built (renderer).** `OrielShell` takes an `echo` prop, falling back to `window.Echo`, and calls the exported `useOrielBroadcast()`. It subscribes to the shared channel and listens for Laravel's `BroadcastNotificationCreated` event, whose payload it keeps only when `format` is `oriel` and the shape is valid, and pushes into the inline store the toaster already draws. It listens for `.database-notifications.sent` and reloads `orielDatabaseNotifications` through `reloadOrielProp()`, which sends the poll's own request options and coalesces events that arrive during a reload into one more reload. It removes only its own callbacks with `stopListening(event, callback)` on unmount, sign out and channel change, and never leaves the channel. With no Echo or no channel it does nothing. The renderer imports no `laravel-echo`: a structural `OrielEcho` type of two methods, which the build guards accept. Polling stays on as the fallback for a dropped socket.

**Divergences from v5.** Oriel never creates Echo, so v5's panel `broadcasting.echo` config and its `EchoLoaded` window event are not built, and the shell reads `window.Echo` once when the channel first arrives (the `echo` prop covers a later Echo). The shell listens with `listen()` on the notification event, the event Echo's `notification()` listens for (Context7 `/laravel/echo`: `stopListeningForNotification(callback)` is `stopListening(notificationCreatedEvent, callback)`), so the structural type needs two methods and the callback is removed with `stopListening(event, callback)`. Echo 2.x is required, stated in the docs, because `stopListening(event, callback?)` is read in Echo's current documentation, not in an installed copy. The shell does not reload on a toast, and a toast is never stored.

**Laravel 12.** The local core runs Laravel 13 only. The pieces used were read at Laravel v12.58.0 (the newest 12.x on this machine, `~/Code/eloquence/vendor/laravel/framework`, since 12.74.0 is not installed): `Illuminate\Contracts\Events\ShouldDispatchAfterCommit` exists and `Events\Dispatcher` honors it at line 290, and `Notifications\Events\BroadcastNotificationCreated` and `Channels\BroadcastChannel` are byte identical to the local Laravel 13 files, including the `broadcastWith()`, `receivesBroadcastNotificationsOn($notification)` and default channel rules. The CI lane for Laravel 12 is the proof for 12.74.0 itself.

**Proof, and what is not proven.** The server is proven by Pest with `Event::fake()` on `BroadcastNotificationCreated` and `DatabaseNotificationsSent` (`tests/BroadcastNotificationsTest.php`): what is broadcast, on which channel, that the payload is exactly the toast array, that the author's id survives, that nothing is sent with the flag off, and that a guest or an application without a broadcaster shares no extra bytes. The renderer is proven against a fake Echo object (`tests/orielBroadcast.test.ts` and the shell tests), and one browser test installs a fake `window.Echo` after first paint in the playground, then asserts the subscription, a drawn toast and the bell reload (`tests/Browser/OrielBroadcastTest.php`). This has NOT been run against a real websocket server, a real `laravel-echo` or a real broadcaster. Unproven: the connection and reconnect behavior, `/broadcasting/auth` and the channel rule, Echo's event name formatting through a real connector, the `stopListening()` callback form in the Echo version you install, and queued broadcast timing with a real worker. The live check steps are on the database notifications docs page.

**Decisions (maintainer, 2026-12-10 and 2026-12-21).** The `echo` prop with a `window.Echo` fallback. A separate payload free `DatabaseNotificationsSent`. The channel name in a new shared prop. Polling unchanged. Echo 2.x required and stated. The parity rows move to partial. Silent when no channel is shared.
