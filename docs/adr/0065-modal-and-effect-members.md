# ADR-0065: The modal and effect members, and the first-render seed

Status: accepted

Date: 2026-08-14

## Context

The depth election's bundle 10 was recorded as "modal/effect members", three rows the audit clustered: literal prefill data, a server-dispatched browser event, and closing a notification by id. Reading the rows before executing them corrected the cluster, as the three clusters before it were also corrected.

**The cluster is three rows in two domains**, not one modal block. Two sit in Actions and modals (`Prefill form before opening`, `Server-instructed client commands`) and one in Notifications (`Custom/predictable ID`). Both home sections were swept for completeness and carry exactly four `partial` rows between them; the fourth, `Inline form fields inside the modal`, is the structural stateless-transport divergence rather than a bundle member, and is left alone.

**D2 and D3 are ONE capability in Filament, not two.** This is the finding that shaped the record. Filament has no notification-close API: `Notification` declares no `close()` or `remove()`, and closing is `$this->dispatch('close-notification', id: $id)` landing on a listener that `Notification::toEmbeddedHtml()` writes onto each rendered notification:

```
'x-on:close-notification.window' => "if (\$event.detail.id == '{$this->getId()}') close()",
```

So in Filament, closing a notification IS an application of the browser-event member. It cannot be here, because Oriel's toaster is vue-sonner and owns a store rather than a window listener; a generic event would have nothing to land on. The two ship as separate members for that reason and no other.

**The Notifications row understated Filament.** Its Filament cell read only `Notification::make('greeting')` and never recorded that v5 has the close capability at all, which made the member look like an Oriel extension when it is a port. This is the depth audit's own lens landing again: that audit found the first falsified Filament cell and concluded "from here the v5 column is a hypothesis too". It was right, and this is the next instance.

**The `Server-instructed client commands` Oriel cell was stale.** It listed `openModal/closeModal/closeAllModals/send`, omitting `refresh` (shipped in ADR-0039, `full` on its own row) and listing `send` as though it were an effect type rather than the builder's terminal call.

**One annotation is imprecise rather than wrong.** The Select row calls its label refresh "a dispatched browser event". It is a Livewire component event, `$livewire->dispatch('filament-forms::select.refreshSelectedOptionLabel', ...)` at `Select.php` ~1336-1343. Livewire delivers component events as bubbling CustomEvents, so the phrase is not false, but it is not a window-level app-facing contract, which is what `Effect::event()` is.

Part two of the session is separate work on the same election: the ADR-0048 first-render seed gap filed with ADR-0064.

## Filament v5 verified

Current stable v5.7.6, confirmed against `repo.packagist.org/p2/filament/filament.json` (published 2026-08-05). The source reference there reads `7e75d8d`, where this repository has been citing `e220b31` for the same tag; the discrepancy is recorded rather than resolved, since nothing here rests on it.

- `fillForm(array | Closure | null $data)` in `packages/actions/src/Concerns/CanBeMounted.php`, whose whole body is `mountUsing(fn (Action $action, ?Schema $schema) => $schema?->fill($action->evaluate($data)))`. **`fillForm()` IS a `mountUsing()` call**, so Filament's two prefill mechanisms share one slot and silently overwrite each other, last call winning, with no guard.
- `Schema::fill(?array $state = null, ...)` in `packages/schemas/src/Concerns/HasState.php`. An array goes through `rawState($state)` to `data_set()` with dot notation, **so nested data is supported and keeps its hierarchy**. The docs show only closures; a literal array is signature-legal but undocumented by example.
- Livewire's delivery, `js/events.js`: `new CustomEvent(name, { bubbles, detail: params })`. **Neither the name nor the detail is validated, escaped, or JSON-serialised.**
- `Notifications::removeNotification()` opens with `if (! $this->notifications->has($id)) { return; }`, a silent no-op on an unknown id.
- The close-notification docs pair the feature with `persistent()` in their own example, and use `Notification::make('greeting')` as the custom-id case, which is the exact row this record closes.
- First render: `Get::__invoke` reads `$component->getState()`, falling back to `data_get($livewire, $path)`. **One live container, which `fill()` already wrote.** Filament has no seed gap because it has no separate seed; the gap here is a consequence of having no live component.

One thing was NOT resolved and is recorded rather than asserted. There is evidence that `fill(array)` does not re-apply component defaults for omitted keys, `fillStateWithNull()` nulling them instead, which is in tension with ADR-0050 D2's recorded claim that an omitted key falls through to the field default. The guard inside `hydrateDefaultState` could not be pinned down from remote reads. It is not load-bearing here: D1 makes literal prefill behave identically to Oriel's own GET prefill, so both modes agree whatever Filament does internally. A session touching ADR-0050 D2 should settle it.

## Decision

### D1 The literal prefill mode widens the existing setter

`prefill()` accepts `bool|string|array|Closure`. The wire key stays `modal.prefill` and holds `true`, a string, or an object; the client discriminates on type. `true` fetches the action's own url, a string fetches that url, an object IS the data and fetches nothing.

One key rather than a second `prefillData` key, and one setter rather than two, which is what makes the legality question disappear rather than needing an answer. There is no both-state to refuse: one setter holds one value, so a later call replaces an earlier one the way every fluent setter does. Filament reaches the same place by the same structure, its two mechanisms sharing one `mountUsing` slot.

Nested data rides, matching Filament's `data_set()` behaviour, so a form holding a repeater can be prefilled whole. An empty array emits nothing, matching the empty-string case: prefilling with no values is what declaring no prefill already does.

A literal cannot depend on a table selection, because the server resolves it when the node serialises and the selection is made afterwards in the browser. That is stated in the docs rather than guarded, since it is a property of when things happen rather than a combination to refuse.

The renderer reads the data off the NODE rather than having it threaded through `open()`. A url has to be threaded because a bulk modal rewrites it with the selection envelope before opening; data needs nothing from the caller.

### D2 `Effect::event()` carries a name and a payload, and the name is validated

`Effect::event(string $name, array $payload = [])` becomes `window.dispatchEvent(new CustomEvent(name, { detail: payload }))`. `payload` is omitted from the wire entirely when empty, per canonical form, and the client passes `{}` so a listener always receives an object.

**The trust statement.** The name and the payload are author-supplied and server-built, which is ADR-0018's own trust class, the same one the schema tree and every action url already sit in. Nothing executes. `detail` is data handed to listeners the HOST registered, so a hostile-shaped payload reaches only code the host application wrote, and what that code does with it (writing it into `innerHTML`, assigning it to `location`) is the host's own sink and the host's own responsibility. The documentation says this in those words rather than implying the payload is inert in every direction.

**The name is validated where Livewire validates nothing**, and the asymmetry is deliberate. A payload is inert until a listener touches it; a name is not, because an unconstrained one can be spelled `click` or `submit` and, dispatched on window, is indistinguishable to a `.window` listener from the real thing. The rule is a leading letter then letters, digits, `-`, `_` or `:`, so a namespaced `shop:cart-updated` is legal and whitespace, quotes and dots are refused. This follows `Effect::refresh()`, which already validates a region name at build time for the same reason: a value that becomes a key somewhere else is checked where it is built.

`bubbles` stays at its default of false. The event is dispatched on window, where a `.window` listener already sits, and bubbling from the top of the tree reaches nothing further.

### D3 `Effect::closeNotification()` is id-keyed and silently tolerant

`Effect::closeNotification(string $id)` dismisses the toast carrying that id. It is a RE-SHAPE rather than a port, for the reason in the context: Filament closes by dispatching a browser event, and Oriel's toaster has no window listener for one to reach.

Closing an id that is not on screen is a **silent no-op, not a dev-warn**. Both of the channel's own precedents point here rather than at `refresh`'s unknown-region warning: Filament's `removeNotification()` guards with `has($id)` and says nothing, and `closeModal` on an id not on the stack has been idempotent and silent since ADR-0018. The distinction that decides it is which absence is normal. A misspelled region is an author error; a toast that expired before the handler ran is the ordinary case, and a warning there would fire on correct code.

**Closing is two operations, and the second is the one that is easy to miss.** The ADR-0035 N1b bookkeeping maps an id to its payload signature and skips an identical repeat, so a close that dismissed without FORGETTING would leave the signature behind and that notification could never be shown again for the life of the page. `closeNotification` evicts the id as well as dismissing it, pinned at both the renderer and browser layers.

That is why the notification bookkeeping moved out of `OrielToaster.vue`'s `<script setup>`, which cannot export, into `lib/notifications`. The effect is consumed in the effects host, not in the toaster.

### D3b The effects host is not split, and the seen set moves

The comment in `OrielModalHost` set a threshold: extract a separate effects host when a third non-modal effect arrives. It has now arrived, and the extraction is REFUSED on inspection rather than deferred again. A second host would mount beside this one and read the same effects list, so it would need its own seen set, and two seen sets over one list is how every effect comes to be consumed twice. Consumption must happen exactly once, which means exactly one consumer. The debt is paid by naming: this component is the effects host that also owns the modal stack, and the stack is the extractable part.

The idempotence pin found something while being written. The seen set was a `<script setup>` const, so it was per component INSTANCE and guaranteed "once per host lifetime" rather than "once". That was invisible while every effect was naturally idempotent, since reopening an open modal or re-marking a closing one changes nothing; `Effect::event()` is the first effect where firing twice is simply wrong, because the host's listener runs twice. It now lives in `lib/effects` beside its sibling.

### D4 The first-render seed asks a subtree owner for its own paths

`Form::seedState()` walks `seedComponents()`, which is `reactiveComponents()` with one difference: a field that owns state below itself is a LEAF rather than a branch. The owner is asked for `subtreeSeed()`, a new member on the previously-marker `OwnsSubtreeState` interface, which returns its values at the dotted paths a condition inside them reads.

The two walks want opposite things from an item template and that is the whole design. Reactivity must REACH those fields, because that is where a per-row condition is declared. Seeding must not, because their names are authoring names rather than state paths.

**Two defects, one seam, both measured before either was written.**

The filed one (ADR-0064): the seed read each field's literal `default` prop, and a subtree owner never carries one, so a prefilled row's condition resolved against nothing until the first reactive round trip. A reader on an edit screen saw the wrong shape flash.

The unfiled one, found in this session and wider: a template child's BARE name was seeded as a TOP-LEVEL key, so a repeater whose item field shared a name with a real top-level field overwrote that field's seeded value and broke a condition with nothing to do with the repeater. Isolated with its own positive control before the fix: with a colliding child the top-level `kind` seeded as null and its dependent field vanished from the first paint; without one it seeded correctly.

Each owner knows its own paths, so `subtreeSeed()` is per class over a shared one-level row helper rather than one generic flatten. A repeater's fields are the row (`items.0.kind`), a builder's are one segment deeper under `data` beside the `type` discriminator (`content.0.type`, `content.0.data.tone`), and a `simple()` row IS its value at the bare `tags.0` (ADR-0064 D1). The helper stops at the fields: descending further would hand `$get('tags')` a fragment of a list-valued field instead of the list.

The seed runs in `resolveProps()`, before item expansion, so it reads `itemState` directly rather than the expanded clones, which do not exist yet.

### D5 Demos, fixtures, and the mutation seam

No new fixtures. The effects are not schema nodes and the prefill mode is a value on an existing key, so the shape is covered by payload tests, the ADR-0035 N6 precedent.

The reactive demo page gains a PREFILLED form, which is the shape that found the gap: everything else on that page starts empty, which is exactly why nothing ever exercised a prefilled first render. The actions page gains the sticky notice and its server-side dismissal, the window event, and a literally prefilled modal.

The mutation seam is the seed fix, named in advance. Executed against committed work: reverting `seedState()` to the pre-fix walk turned 5 of the 6 new core tests red and BOTH first-paint browser pins red, while the sixth (a suppression positive control) and the round-trip pin stayed green. That last part is the record's most useful line: the reactive round trip still works on the defect, which is precisely why the defect went unnoticed.

## Consequences

The effects channel is now general in fact rather than in intent. It began speaking only the modal vocabulary; `refresh` (ADR-0039) and these two take it past that, and `Effect::event()` in particular is the first effect whose job is to leave Oriel entirely.

A first render of a filled form is now correct for subtree state, which is the ordinary edit screen. The remaining limit is unchanged and documented: a closure default contributes nothing to the seed, since evaluating it is what needs the seed.

The rule-9 evidence for the seed fix is a first-paint property, so its pins assert the shape AND that no reactive request was made. The shape assertion alone passes on the defect, because the wrong shape corrects itself on the first round trip and a read taken afterwards sees the corrected one.

One test flake was created and fixed in the same session, caught by the mutation check's restore pass rather than by the suite. The new demo renders the same placeholder as the existing one and renders it already visible, so an unscoped `assertVisible('[placeholder="8"]')` matched the wrong repeater and returned before the round trip it was waiting for. Every reactive wait now anchors on its own repeater, which is the anchoring lesson ADR-0064's session recorded, recurring for the reason that lesson predicted.

## Relationships

Builds on ADR-0018 (the effects channel these members join, the prefill seam they widen, and the one-shot consumption discipline), ADR-0035 (the predictable id `closeNotification` targets, and the N1b signature map the eviction protects), ADR-0039 (`refresh`, the first non-modal effect), ADR-0043 and ADR-0064 (the subtree-state machinery and the seed gap's filing), ADR-0046 (the when-to-mint test these members pass as effects, and the structural-idempotence precedent), ADR-0048 (the seed this corrects), ADR-0050 (the prefill transport whose sibling mode this is).

## Amended by ADR-0145 (2026-10-19)

`fillForm()` ships as a data only prefill alias, the name ADR-0018 had held back.

## Amendment (2026-11-26): a row action's fillForm() reads its record

A row action's `fillForm(fn (Product $record) => [...])` was evaluated once, when the table described the action for every row, with no record: a non nullable closure threw, and a nullable one put nulls on the node, so the modal opened empty and a save wrote them back. The Shop's Adjust price and Adjust stock showed it (`$0.00` and an empty quantity). v5 runs the closure on mount against the clicked record. Now a row action whose `fillForm()` closure asks for the record is a row modal that reads its record (`rowModalReadsRecord()`): the table withholds its fields, and the round trip naming the row fills each field's default from the closure's data, which the renderer seeds as the arriving fields' values. A record free `fillForm()` keeps riding the node. `RowActionFillFormRecordTest` was red first (the TypeError above). The Shop's switch to `prefill()` with a GET route stays valid; `fillForm()` against the record is the shorter v5 shaped call.
