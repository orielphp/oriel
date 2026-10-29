# ADR-0043: Repeater

Status: accepted

Date: 2026-07-27

## Context

Bundle 6 of the second election, and the last bundle where the wire protocol was allowed to move. A repeater is the first field whose children are variable in number: the reader adds a row with no round trip, so something has to describe a row that does not exist yet. The parity report predicted this row would need "a recursive, variable-length node representation with index-stable validation-error mapping", and half of that prediction was right.

Two questions had to be answered before anything could be built. N1: what the wire carries. N2: how a validation error keyed by a submitted index reaches the right item after the reader reorders or deletes. N2 had been deferred since ADR-0027 D2, three field waves ago, and it is the row's whole point.

## What Filament v5 actually does

Verified from `filamentphp/filament` at `5.x` on 2026-07-27, and it reframed the question rather than answering it.

- Items are keyed by **`Str::uuid()`**, not by index. `hydrateItems()` builds `$items[$uuid] = $itemData` (`packages/forms/src/Components/Repeater.php:190`), via the `CanGenerateUuids` concern.
- That key becomes the child schema's state path: `->statePath($itemKey)` (`:872`). A child field's absolute path is therefore `data.items.<uuid>.name`, and Laravel's error bag keys carry the uuid.
- `dehydrateItems()` is `array_values($state ?? [])` (`:213`). **The uuid keys never reach storage.** The saved value is a plain ordered list.
- A relationship repeater uses a second dialect for persisted rows, `record-<primary key>` (`:1259`), with new rows still getting a uuid.
- Reorder preserves keys: `[...array_flip($arguments['items']), ...$component->getRawState()]` (`:536`). Delete is `unset($items[$arguments['item']])` (`:415`).
- `Repeater.php` contains **zero** occurrences of `error` or `validat`. v5 has no error-routing code because with uuid keys it needs none.

Two inherited defects, named so they are not reproduced. A `requiresConfirmation()` delete wipes the **entire form error bag** through the action-modal `resetErrorBag()` (`packages/actions/src/Concerns/InteractsWithActions.php:183`), where a plain delete keeps it. And an error inside a collapsed item is silently invisible: nothing auto-expands, because the component has no error awareness at all.

Nesting is supported with no guard and is directly tested (`filament/tests/src/Forms/Components/RepeaterTest.php:628`); the nested path is `data.parent.<uuidA>.nested.<uuidB>.name`.

## What Laravel does

Run against Laravel 13 rather than reasoned about.

| rules | submitted shape | error keys |
| --- | --- | --- |
| `items.*.name` | list | `items.1.name` |
| `items.*.name` | string-keyed map | `items.a1b2.name` |
| `items.*.email` plus `sometimes` | list | `items.1.email`, preserved |
| `items.*.rows.*.q` | nested list | `items.0.rows.0.q` |
| `items` with `min:2` | any | `items` |

The second row is what made v5's design legible: a wildcard rule works over a keyed map, and the errors come back keyed by whatever the client submitted.

The error bag is ordered **rule-major, not item-major**. Laravel walks the rule list and expands each wildcard, so every `label` failure is reported before any `state` failure regardless of which items they belong to. A renderer that assumed item order would attach the second message to the wrong row.

## Decision

### N1: expanded items plus one template (option a)

The server EXPANDS the items it knows about, as ordinary field nodes named `items.0.title`. Closures, defaults, `fill()`, async Selects and every display concern therefore keep working with no new mechanism. The one new idea is a blank TEMPLATE subtree in a named `template` slot.

**The protocol learned nothing.** Checked rather than assumed: `slots` in `protocol/oriel-protocol.schema.json` is `propertyNames: {$ref: slotName}` with `additionalProperties` an array of nodes, and no enumeration anywhere. `template` matches the `slotName` pattern and is not `default`. The schema diff for this ADR is **zero lines**.

Template-only (option b) was refused with its cost named: the client would inherit per-item closure evaluation, `fill()`-time defaults, and every record-resolved prop, each becoming either a round trip or a reimplementation in TypeScript. Template plus a values array (option c) was refused as a third state shape beside `default` and the ADR-0027 D1 compound contract, buying no capability.

A template field's name carries Laravel's own wildcard: `items.*.title`. That single string does three jobs, which is why it beat a bespoke placeholder token. It is the rule key an author writes, the Precognition pattern a container must send, and the blueprint the client instantiates by substituting an index.

Items are cloned **components**, not copied nodes, so each field's own `fillDefault()` still runs: only a FileUpload knows a stored path has to become a retained token, and only a Checkbox knows a bool becomes an int. That required `Component::__clone` to become deep through children and slots. Without it, renaming a field nested inside an item's Grid would rename the template's field and every item would agree on the last name written.

An item is wrapped in its own `repeater-item` node. Without a boundary per item the renderer cannot tell where one item ends, and therefore cannot attach a drag handle, a delete control, or a collapse state to anything. It is a distinct type rather than a reused Stack because an authored Stack and a generated boundary mean different things.

### N2: stable client ids with a submit-time index map (option a)

The client mints a stable id per item and snapshots the id-to-index mapping **at submit time**. A returned `items.2.email` resolves through that snapshot to the item that occupied index 2 when the request left, wherever it has since moved.

Routing by raw index (option b) was refused as silently wrong the moment the reader touches the list. Deferring again (option c) was refused as ADR-0027 D2's deferral for a third time.

A fourth option surfaced from the research and was refused on its merits: submitting items as a **map keyed by the client id**, which is what v5 does in-session and which makes routing free. Order is semantic in a repeater, and encoding an ordered collection as a JSON object relies on key-order preservation that JSON does not guarantee. It would also put meaningless ids into the author's stored value. v5 survives this only because it HAS a dehydrate step to strip them; Oriel's boundary is the FormRequest, which has none.

Rule 10 reading: v5 can hold the identity server-side because Livewire keeps state between requests. Oriel's submit is the only request, so the identity lives client-side, and the id-to-index **mapping** is what crosses the boundary instead. The stored shape is identical in both frameworks.

**The deleted-item fallback.** When the erroring item is gone the message cannot be placed, so it surfaces at field level naming what happened. v5 orphans the entry in Livewire's error bag and renders nothing at all, which means a form that failed tells the reader nothing.

**Generalisation.** The mechanism is repeater-scoped for now, and deliberately. KeyValue is already immune: its keys ARE the author's data, so `pairs.email` routes by a stable meaningful key with no snapshot. TagsInput has the same index exposure but its items are scalars with no per-item error surface to route to; it can adopt the helpers when it grows one. This closes ADR-0027 D2 for the compound-field case that needed it and records why the other two do not.

### The state seam this forced

Form state is FLAT: `OrielForm` holds `form[name]` per field name. A child binding `items.0.title` as a literal key would submit a key Laravel reads as neither an array element nor anything else. So a repeater owns ONE key holding the whole ordered array (the ADR-0027 D1 compound contract) and PROVIDES a nested form context to everything inside it. A child field calls the same `useOrielField()` it always did and never learns it is inside a repeater.

That nested context is also where the routing lives, which is why the two decisions collapsed into one seam rather than two. The registry gained `ownsSubtreeState` so the form stops collecting a repeater's descendants as flat data, and the form context gained `onBeforeSubmit` so the snapshot happens as the request leaves rather than when the array last changed.

Item names are derived from position rather than stored, so a reorder is an array reorder and nothing else: no name migration, no state to move.

### I1: containers

A wizard step containing a repeater must send `items` **plus one pattern per child field** (`items.*.title`), and the ADR-0041 rule of thumb ("send `name` and `name.*`") is not enough. Laravel builds `'/^'.str_replace('\*','[^.]+', preg_quote($pattern,'/')).'$/'` and matches it against each rule key (`CanBePrecognitive.php:34`), so `*` spans exactly one segment: `items.*` is a two-segment pattern and every item rule key has three. Sending only the parent name validates nothing inside the repeater and reports success. Pinned by asserting the request, with a positive control proving `items` alone still reaches the array rule.

Concealed errors needed no extension. `OrielForm`'s `errorsFor()` already folds every `items.` prefixed key under `items`, so an error on a client-added item at index 7 reveals its step through the repeater's own collected name. Two consequences were verified and fixed rather than filed: the repeater must register a `FIELD_DEFAULTS` entry for `collectFieldNames` to see it, and the `template` slot must stay out of that walk, since a placeholder name is not a field name.

### I2: contents

A FileUpload is legal, and its token being a plain string is only half of why: an item is a cloned component, so `fillDefault()` runs and a stored path becomes a retained token under the item's own name. A Select with async options is legal, `optionsUrl` being per-node rather than per-index.

A nested Repeater is REFUSED at construction. The routing generalises in principle, `items.0.rows.2.x` being a longer path and the snapshot being per-level, but a reorder inside a reorder and the two-level Precognition pattern are untested. Deferred with evidence rather than on assumption, and the guard walks the whole subtree so a repeater buried inside an item's Grid is caught too.

## Consequences

- The first field that owns state below itself. `ownsSubtreeState` is a registry concept a Builder will reuse.
- `Component::__clone` is deep. Strictly more correct for `RepeatableEntry` too, which previously shared nested components between items.
- `defaultItems()` never reaches the wire: the server already expanded that many items, so a client reading the number would be reading a fact it is looking straight at.
- `defaultItems()` is a DEFAULT, so a record whose collection is empty expands to no items and the reader adds the first. This matches v5, where it is implemented on top of `default()`.
- Per-item live validation is the array's own check, unchanged from the ADR-0027 D2 contract: Precognition scopes a request to the key it was asked about, and asking about one item's field would leave the array rules unrun.

## Rejected

- Template-only instantiation (N1 b) and template plus values (N1 c): argued above.
- Routing by raw index (N2 b) and deferring again (N2 c): argued above.
- A client-id-keyed submitted map (N2 d): JSON does not guarantee object key order, and order is semantic here.
- A bespoke placeholder token such as `{__index__}`: `*` is already the rule key and the Precognition pattern, so a second spelling would have to be translated at three call sites.
- Reproducing v5's confirmation-delete behaviour, which wipes the whole form error bag.
- Nesting in v1 (I2): refused with the untested interactions named.

## What a fixture cannot describe

A third case joins the region payload and the upload endpoint's descriptor: the INSTANTIATION of an item. A fixture pins the template's shape exactly, but the rewrite from wildcard to a real index happens client-side, so the wire never carries an added item and no fixture can hold one. It is pinned by the renderer's own unit tests instead.

## Amendment (2026-07-28): the three defects, and the two the fixes uncovered

ADR-0043 shipped with no browser layer. The maintainer found three defects by using it, and verifying the fixes at the layer the record had skipped found two more. Every one of them lived in an interaction the ADR itself had named as unverified, which is the finding worth keeping.

### D1: the deleted-item fallback answered a different question

Measured in the running app rather than reasoned about. Two faults, independent of each other, in the six lines that implement "the deleted-item fallback" above.

It gated on **whether any submitted item had been removed**, not on whether any error had become unplaceable. So removing a row that never failed announced that a failure had disappeared when none had. And the message it showed was the **first entry of the prefix fold**, which has no relationship to the removed row: with the bag ordered rule-major, deleting a row that failed on `state` printed a surviving row's `label` message, while the message actually lost was shown nowhere at all.

`routeErrorKey()` was written for exactly this decision and **had no caller**. Two of the helper tests pinned a function nothing in production used. The composed tests were real, and they were the reason the faults were invisible: each asserted only its positive. One removed a clean row and checked the survivor kept its message, never that the field stayed silent; one removed the erroring row and checked the fallback appeared, never that it named the right one. The suppression-control doctrine, run in reverse.

Fixed by routing through the helper that existed: an item matches its own index exactly, and the field speaks only for keys that resolve to no live item, quoting those keys' own messages and naming the position each came from. The context grew `errorKeysFor()`, required rather than optional, because a message cannot say which index produced it and a context answering nothing would silently disable the fallback again.

Elected alongside it: an error clears when the reader edits the row carrying it, and the removed-row block clears on any edit inside the field. This is a **deliberate divergence from every other field in Oriel**, which holds its error until the next request. It is recorded here rather than buried because reversing it is a two-line change.

### D2: three faults in the reorder, only one of them visible

`Sortable.create()` ran in `onMounted` against an element behind a `v-if`. A repeater that rendered with no rows never bound at all, which is every create form without `defaultItems()`, and emptying a populated one destroyed the binding permanently. Moving to `useSortable` alone did **not** fix this: its `watchElement` option defaults to `false`, so the naive migration reproduced the same mounted-only lifecycle. Only the browser probe caught that, and it is why the option is now set explicitly with a comment saying so.

The drop mutated the DOM behind Vue with no revert. It happened to converge, because the list holds nothing but items and SortableJS's indices therefore matched the array's. That is a property of today's markup, not of the design, and it is the assumption ADR-0025 hardened away from after it broke on the table's header row. Now scoped with `draggable` and reverted to the dragged node's captured origin before the reorder is applied through state.

Keyboard reorder dropped focus on every press, because relocating a keyed node blurs what is inside it. ADR-0025 named the focus-follows-grip contract and the table implements it; this shipped without it, on the only reorder path that works when the pointer one does not.

Geometry, measured: the grip sat **4.0px** below the heading it was meant to align with, from a hand-tuned `mt-1`, in an **11.5 by 20px** box with no padding and no focus ring. The chrome is now one header row holding grip, heading and actions, which is v5's shape and what actually aligns them, and the placeholder glyphs `⋮⋮ ⧉ × +/–` are lucide icons imported directly, as the table and nine other components already do. They are **not** in the ADR-0024 registry: that registry resolves wire-carried author strings, and renderer-owned chrome is not one.

### D3: a heading frozen at the moment the server drew it

Not a missing label, and not the field's. Every item rendered a heading; they were all the same one. A closure resolves against the state the server knew, so typing into a row left its heading reading whatever the closure returned for an empty row, and a client-added row inherited the template's resolution of the same.

Re-verified against v5 `5.x` on 2026-07-28, correcting this record: `getItemLabel()` injects **`index`** beside `state` (`:1264`), `itemLabel()` accepts **null** (`:1102`), there is a first-class **`itemNumbers()`** (`:1109`), and `filled($itemLabel)` guards the heading (`:1682`) so an unresolved label draws no heading at all. Oriel injected `state` only, so a positional label was not expressible server side.

Now: `index` is injected, null is accepted both ways, and a row with no resolved heading is headed by its position. The fallback is a deliberate divergence from v5's `filled()` guard, taken because several identically headed rows and several unheaded rows are both unusable, and because a collapsed row's header is all there is of it.

### I1 and I2, verified at last, and what that cost

Both interactions this record left unverified were broken.

**A repeater in a prefilled modal showed an empty form over saved data.** The prefill channel carries record VALUES, not a schema (ADR-0018 A2), so the modal's rows were expanded server side with no record and the field then overwrote the prefilled array with its own blank default on mount. It adopts what the form already holds now. The watch that absorbs later changes compared by LENGTH, so a record with exactly as many rows as the schema had expanded was ignored outright; it compares by content.

**A wizard step gated correctly and drew the message nowhere.** The submit-time snapshot ran only on full submit, and a Precognition check returns the same index-keyed errors. Every request that can return this form's error keys now takes the snapshot, which is what `onBeforeSubmit` should always have meant.

### The coverage gap, named

The unit and composed tests were not weak because they were the wrong layer. They were weak because they asserted only what should appear and never what should not, and because two of them pinned a helper with no caller. What now holds the contract is a browser layer over the real app: sixteen tests over add, remove, reorder, error routing across a reorder, the fallback in both directions, the submitted payload shape, the binding lifecycle, focus, computed geometry, and axe over empty, populated, erroring and collapsed rows in both modes. The pointer drag itself stays unasserted and skipped, matching what ADR-0025 recorded for the column manager; it was verified live through CDP input instead.

### Wire

Two chrome keys, `repeater_item_position` and `repeater_removed_item`, ride `translations` unconditionally, because both are reachable on every repeater whatever chrome the author turned on. Both repeater fixtures gain them. Nothing else about the protocol moved.

## Amendment 2 (2026-07-28): the invalid STATE, and the neighbour that hid it

D1 above fixed which rows draw a MESSAGE. The maintainer, using the fixed build, found that the other half of the same reader-visible property was still wrong: after a submit failed on one row and the reader removed that row, **every surviving row rendered in the invalid state**, red labels, red headings, red values, while none of them had an error.

Measured in the running app before anything was changed. On each surviving row, `aria-invalid` was absent, `data-invalid` was absent, and every border was the ordinary input border. The only thing that had changed was `color`, resolving to the destructive token in both modes, on the row's field labels, its heading, its typed input text and its select's displayed value.

### The cause: not a resolver, a cascade

None of the three obvious candidates was it. The invalid path does **not** resolve by prefix fold, and it does not re-resolve by current index: an item field's `aria-invalid` comes from the same `errorFor()` the message does, through the same exact `submittedKeyFor()` snapshot, which is why it was correct on every surviving row and stayed correct. The stale key does remain in the bag, but nothing downstream mis-claims it.

What happens instead is that the removed row's key legitimately produces the D1 field-level notice, the notice legitimately makes the repeater's own container Field `data-invalid`, and `fieldVariants` puts `data-[invalid=true]:text-destructive` on that container. A repeater is **the only Field in Oriel that encloses other independent Fields**. Every other compound field (KeyValue, TagsInput, CheckboxList, Radio, a multiple FileUpload) wraps its own primitives, so its container's invalid treatment describes the one field it belongs to and is correct. The repeater's wraps whole other fields, and `color` inherits, so a failure belonging to the FIELD painted rows that had not failed. Confirmed by toggling the attribute in the live DOM and watching a surviving row's label move between the two colours.

So the two paths that disagreed were never message-resolver versus state-resolver. They were **an exactly-resolved per-field state and an unresolved container-scoped CSS inheritance**, and no amount of key routing would have reached the second one.

### Fixed: containment, plus the key's owner

Two changes, elected together at the checkpoint.

The items list restores the ambient colour (`text-foreground`), so a failure that belongs to the field, or to a row that is gone, cannot be inherited by rows inside it. A row that DID fail still reddens, because its own Field sits deeper and sets the colour itself. This also matches v5, which colours the repeater's message and not its rows.

And a removed row's error keys are now **dropped from the bag outright**, through a new required `clearErrors(keys)` on the form context. A dead row's errors have no owner, so no matcher downstream can be wrong about them. That closes a second defect of the same class, found by the audit rather than reported: the ADR-0032 T2 fold marks a wizard step, a tab and a collapsed section from the repeater's own prefix, so a key whose row no reader could see kept a step marked, and once the reader edited any row (which dismisses the notice) the step stayed marked with nothing inside it to fix. The field-level notice now holds the message it captured as the row left, rather than reading a key back out of the bag, which is what makes the drop safe. `orphanedErrorKeys()` keeps its job and gains a second caller: it is asked what a shrink is ABOUT to orphan, so `adopt()` covers the same ground as an explicit remove.

Not elected: unifying the message and invalid resolvers. At field level they are already one resolver, which is exactly what the evidence showed, so there was nothing to unify.

### Why the previous fix's test did not catch this

D1's browser test removed a clean row and asserted the field stayed silent, and removed the erroring row and asserted the field named it. Both are assertions about the MESSAGE. In the reported sequence the notice is correct and expected; the thing that is wrong sits beside it and no assertion looked at it. The suppression-control doctrine held (the negative had its positive), and the defect walked between them.

The general lesson is narrower than "test more". Every one of `aria-invalid`, `data-invalid` and the class list was correct while the rows were painted red, so a presence assertion at any layer would have passed. This is the rule 3(c) geometry precedent in a second dimension: the regression net is now a computed `color` compared against the page's own neutral reference, in both modes, with the repeater's own label asserted destructive in the same breath as the positive control.

### Adjacent surfaces, audited

- **Wizard step, tab, collapsed section** (ADR-0032 T2): same stale key, same class, fixed by the same drop. Pinned at the browser layer on the wizard's own `tasks` repeater and at the renderer's unit layer on the fold itself.
  One accepted consequence, recorded rather than hidden: the removed-row notice lives on the field and no longer in the bag, so a step or tab the reader has navigated AWAY from will not be marked while that notice sits inside it. The marker exists to reveal a failure a container is concealing, and the reader who removed the row was standing on that container when the notice appeared, so nothing is concealed at the moment it matters. Reversing this would mean the notice contributing to the fold, which is the stale-key coupling in a new costume.
- **KeyValue, TagsInput, CheckboxList, Radio, multiple FileUpload**: clean, and for a structural reason worth recording. None of them encloses a nested Field, so a container's `data-invalid` there describes precisely the field it is on. The repeater is the only container where the treatment can reach something it does not speak for, so this defect class has exactly one site.

## Amendment 3 (2026-07-28): B1 as built, the Builder

B1 is executed. The record's decisions held; three of its research claims had decayed, and re-reading v5 today answered a question the record had not asked.

### What re-verification changed

Verified against `filamentphp/filament` at `5.x` on 2026-07-28. `Builder.php:182`'s `['type' => ..., 'data' => ...]` stored shape and `:953`'s `"{$itemIndex}.data"` child path are both still exact. Three corrections: `blocks()` is at `:164-169` rather than `:161-169`, the hardcoded `.*.type` required rule is at `:1248` rather than `:1244`, and **Builder has no `dehydrateItems()` method at all**, which this record attributed to it by analogy with Repeater's. The uuid-stripping is an inline `mutateDehydratedStateUsing(static fn (?array $state): array => array_values($state ?? []))` registered at construction (`:140-142`). Same effect, different seam, and the seam is the part a reader would have gone looking for.

The addition that decided BD5: `getDefaultChildSchemas()` (`:936-958`) filters unknown types out **before** building any schema, with `->filter(fn (array $itemData): bool => filled($itemData['type'] ?? null) && array_key_exists($itemData['type'], $blocks))`. No exception and no row. The item is not stripped on save either, because the top-level dehydrate reads the raw array, so a stored block whose type was renamed becomes **invisible but still saved**: no heading, no delete control, no sign it exists. That is the defect the parity-is-the-floor doctrine exists for, and Oriel does not reproduce it.

And v5's docs recommend **nothing** for validating heterogeneous blocks. Both the Builder page and the validation page were fetched and enumerated: `minItems`/`maxItems` item-count validation is all either covers, and the words "block" and "blocks" do not appear on the validation page at all. So the docs deliverable here had no upstream to mirror, which is why it is the largest section of the new page.

### BD1: the extraction, and what it cost

Elected (a), shared machinery, and it landed as its own commit in each repo with the repeater suite green before any Builder code existed to lean on it. In the core that is `Schema/Concerns/ExpandsItemSchemas` (the clone, the rename, the fill routing, the nesting refusal, the chrome bag, the min-versus-max bound) with 42 core tests unchanged. In the renderer it is `lib/itemFields.ts` plus `composables/orielItemCollection.ts`, with the repeater's 43 unit tests unchanged except their import path, and its browser suite unchanged outright at 21 passed and 1 skipped.

Two findings the extraction produced rather than consumed.

**The routing needed no change for the deeper path.** `content.0.data.text` has four segments where `items.0.title` has three, and every routing helper absorbed it untouched, because the path parser was written as index-plus-REMAINDER rather than index-plus-one-segment. The suffix is simply longer. What DID change is that `rowFromNodes` now writes along that suffix as a path, which is a no-op for a repeater (a field inside an item is already guarded against a dotted name) and is exactly what makes a builder's row the `{type, data}` shape it stores. So neither field needs a serialisation step: the row the field holds and the row the author stores are one object.

**The browser layer caught the extraction's only real regression, immediately.** A first cut of `adopt()` grew new items from the existing ones rather than from a template, and the two prefilled relation-manager modal tests failed at once: a modal's subtree is expanded with no record behind it, so the field mounts holding zero items and EVERY prefilled row is a growth. Deriving from the existing items therefore derived from nothing. It is now an explicit hook, and it is the hook a typed field needed anyway, since each adopted row has to pick the template its own `type` names. The amendment above added those modal tests for a different reason; this is the second defect they have caught.

### BD2 to BD6 as built

**BD2.** Field naming is the record's: `content.0.data.text`, template `content.*.data.text`. The FormRequest pattern is `Rule::forEach`, chosen on measurement rather than taste, and the measurement is worth keeping: `$validator->sometimes()` **cannot** express this. Its condition callback takes two arguments, and the second has the last path segment stripped, so for `content.*.data.text` it resolves `content.N.data`, which does not contain `type` because `type` sits beside `data`. The condition never fires, the rule never runs, and the form reports success having validated nothing. That is a silent failure an author would otherwise ship, so it is pinned by a test that asserts what the closure actually OBSERVED, and stated on the docs page as a trap rather than left implicit. One divergence recorded: Oriel does not inject the `.*.type` rule v5 hardcodes, because ADR-0005 makes the FormRequest the only place rules come from and a second source would mean an author reading their own `rules()` could not see every rule being applied.

**BD3.** The picker is a menu of block types on the vendored dropdown machinery, pointer and keyboard. Two things it did not need: a `blocks` prop, because a Block IS the `builder-item` node, so every template already carries its type's label, icon and cap and the picker is read off the templates the client must have anyway; and a modal dropdown, because reka's modal path aria-hides the focusable page behind the menu and fails axe's `aria-hidden-focus`. On a form page that means the whole form. This is the ADR-0015 finding arriving a second time, and the picker-open axe scan is what found it. Empty state is Oriel's own line of text, where v5 renders nothing at all. Add-between is deferred: v5 has it (`addBetween`, `:256-320`, rendered inline at `:1671-1682`, and undocumented on its own docs page), and it multiplies picker instances by N+1 per render for an ordering job reorder already does.

**BD4.** Per-block `schema()`, `label()`, `icon()`, and, elected past the recommendation, per-block `maxItems()` and `columns()`. `blockNumbers()` is not reproduced, the same call the amendment above made for `itemNumbers()`: Oriel numbers unconditionally, so numbering is not a thing to opt into. `blockPickerColumns()`, `blockPickerWidth()`, `preview()` deferred.

**BD5.** Tolerated, and the tolerance is SERVER-side, which is what made it describable as a fixture. The server holds both the stored value and the schema, so it emits a `builder-item` carrying `unknown: true`, the original type and the stored data verbatim; the client draws a read-only placeholder naming the type, warns once in development, and carries the data back out unchanged on the next submit. A client-side placeholder could not have been pinned by any fixture or any PHP test, because the client cannot invent a type it never saw. Nesting is refused in all four combinations of Repeater and Builder by one guard, which asks the CAPABILITY (`OwnsSubtreeState`) rather than naming classes, so the line that refused a Repeater inside a Repeater now covers the other three for free.

**BD6.** Three fixtures. The protocol schema diff is **zero lines** again, and the reason is worth recording because it constrained the design: `slotName` is strictly kebab-case (`^[a-z][a-z0-9]*(-[a-z0-9]+)*$`), so `template:heading` is not a legal region and N templates had to be N nodes in the one `template` slot. Node key `type` is reserved by ADR-0002, so the discriminator rides `props` as `blockType`.

### One gap this closed on the way past

`registerIcons()` was never exported from the renderer's package index, so ADR-0024 D3's own sentence about a host extending the curated registry described a path nothing outside the package could take. A Block's `icon()` is the first author-supplied icon name a host has had to supply itself, which is how this surfaced. Both it and `resolveIcon` are exported now.

### No defaultItems()

A Repeater has one and a Builder deliberately does not: there is no answer to which type a default block would be. A Builder starts empty and the reader picks, which is also why the two `defaultItems()` bounds checks stayed on the Repeater when the min-versus-max one moved into the shared concern.

## Amendment 4 (2026-07-29): the corrected field that flashed red while it was being saved

The third reader-visible defect of the same family, and the first whose subject is a WINDOW rather than a state. Reported against both the repeater and the builder: after a failed submit, correct the offending values (the invalid styling clears as you type), then save. The corrected fields **re-painted their invalid outline for the duration of the request** and cleared when the response landed.

Nothing about the final state was wrong. The transient was the defect, so rule 11 applies to the transient itself.

### Measured before anything was changed

Instrumented in the running app on one form carrying all three kinds of field, sampled at four moments. Two things move and only two:

| moment | error bag | suppression | the corrected fields |
| --- | --- | --- | --- |
| after correcting, before submitting | all five keys | holds four keys | clean |
| the submit leaves | all five keys | **emptied** | `aria-invalid`, `data-invalid`, red border, stale message |
| in flight (1.6s) | all five keys, unchanged | empty | invalid |
| the response lands | empty | empty | clean |

### The cause: a suppression whose reset outran the bag it was suppressing

Amendment 1's D1 elected that an error clears when the reader edits the row carrying it. It was built as a **suppression**: `dismissed`, a set of bag keys held by the item collection, consulted by the key resolver so a dismissed key reads as no error. The bag itself was never touched.

`snapshot()`, the submit-time callback that records the order items went to the server in, cleared that set on the reasoning that "a fresh request is a fresh bag". A request is not a fresh bag. It is fresh when the RESPONSE lands, and `snapshot()` runs when the request LEAVES, so for the whole round trip the resolver was reading a bag full of stale keys with nothing suppressing them, and truthfully reporting verdicts on values that no longer existed.

Two candidates were killed with the same evidence. Inertia does not re-apply the errors prop around a visit: the bag was byte-identical before and during. And no Precognition validate fires on submit: exactly one request left in the window, and no field on the page is `live()`. Either would have produced a FRESH verdict; what the reader saw was a stale one.

### Fixed: retire the verdict, do not hide it

Elected at the checkpoint, F1 of three. **Editing a field deletes its error keys from the bag**, through the same `clearErrors(keys)` seam amendment 2 added for a removed row. That is the symmetric rule: a verdict whose evidence changed has no standing, whether the evidence left with the row or was typed over. The `dismissed` layer is removed rather than patched, and with nothing stale in the bag there is no window in which anything can flash. A key the server or a `live()` round trip adds back is a fresh verdict and correct.

Three sub-decisions, each elected deliberately:

- **Per-field-subtree, not per-key.** Retirement covers the edited field's own key plus its dotted descendants, which is the fold `errorKeysFor()` already performs, and stops there. Per-key alone reopens the same defect through a compound child: a `sources.1` failure inside a block's tags input survives the deletion of `sources`, `errorsFor()` folds it back up, and the field paints invalid again. Editing one row never answers another row's verdict, nor the array's own.
- **Every field, not only the collections.** The mechanism moved to `useOrielField`, the one place every field adapter's writes pass through, so the rule now reads the same everywhere. This is a **behaviour change, elected knowingly**: a plain field previously held its message until the next response, which is v5's own behaviour for a deferred field, and the evidence turned that asymmetry up as a second finding (a corrected `name` sat red with "The name field is required." at all four moments). One rule for every field beat parity here. The repeater's D1 divergence stops being a divergence and becomes the general case.
- **A subtree-owning field retires nothing.** A repeater and a builder write their whole array on every structural change and on every edit inside any item, and those writes are bookkeeping for verdicts their ITEMS own. So the collection's own binding opts out, and the array-level verdict (`max:6`) survives until the next response, because the whole array is its evidence.

### Two interplays, stated rather than discovered later

**The wizard and tab marking (ADR-0032 T2) improves, and needed a guard.** The fold reads the same bag, so during the window it marked a step or tab with nothing left inside it to fix; retirement fixes that for free. But it also makes the erroring set SHRINK as the reader types, and the reveal fired on any change: fixing the last failure in one tab while another still failed would have yanked the reader into that other tab mid-keystroke. It could not happen before, because an edit left the bag exactly as it was. The reveal now fires only when a region has NEWLY started erroring.

**The orphan notice is unaffected.** It renders from a message captured as the row left, not from the bag (amendment 2), so deleting keys cannot touch it. Its own reset stays at submit time: a notice disappearing early is a disappearance, never a marking, so it cannot flash.

### The coverage gap this closed

There was no test of clear-on-edit at any layer, which is how a two-line mechanism shipped with a defect inside it. There are now six unit cases over the retirement itself (plain, compound child, repeater row, builder block, the uncorrected control that must stay marked, and the array write that must retire nothing) and a browser layer that observes the window from the inside: the submit is deliberately slowed by a session-armed middleware, a sampler records `aria-invalid` every 40ms, and the assertions run over the recording. A vacuous pass is impossible because the first assertion is that samples were taken while the request was in flight.

### Wire

Unchanged. No protocol change, no fixture change, no builder change. The whole of it is renderer state.

### Filed, not built: `retireErrorKeys` as public API (2026-07-29)

Retirement is internal to `useOrielField`, which every shipped field adapter writes through, so every shipped field gets it without asking. Exposing it on the form context as a callable an adapter may invoke for itself waits for a SECOND CONSUMER, and the demand signal is a specific one: an application-level compound field, written outside this repo, that owns more error keys than its own name folds and therefore cannot be served by the name-bounded retirement. Until one exists, a public method would be a guess at a shape with exactly one caller, and the one caller is the seam itself.

Filed items live in two places and this is the second: a row in `docs/filament-parity.md` when the item is a Filament capability, and a "filed, not built" heading in the ADR that owns the mechanism when it is Oriel's own internal surface, as here.

## References

Filament 5.x, verified from source on 2026-07-27: `Repeater.php` (`CanGenerateUuids` at :41, `hydrateItems()` :169-199, `dehydrateItems()` :205-215, `getDefaultChildSchemas()` :857-880, `getReorderAction()` :528-556, `getDeleteAction()` :407-435, `relationship()` :962-991 and its `cachedExistingRecords` keying :1259, `defaultItems()` :725-740, `table()` :1294-1328), `Builder.php` (`blocks()` :161-169, the `['type' => ..., 'data' => ...]` item shape :182, child path `"{$itemIndex}.data"` :953, the hardcoded `.*.type` required rule :1244), `Builder/Block.php`, `RepeatableEntry.php` (`table()` :36-41, positional column pairing :225-248), `HasState.php` :719-741, `CanBeValidated.php` :906-935, `Field.php` :296-324. Livewire v3 `SupportValidation` for the cross-request error bag.

Laravel v13: `Illuminate\Http\Concerns\CanBePrecognitive::shouldValidatePrecognitiveAttribute()` for the pattern-to-regex conversion, and the validator's wildcard keying behaviour measured directly.

Builds on ADR-0002 (canonical minimisation, and the open `slots` map that made this additive), ADR-0005 (the FormRequest as sole validation authority), ADR-0027 D1/D2 (the compound state contract, and the deferral this closes), ADR-0029 (`fill()`), ADR-0031 D1/D5 (app-owned endpoints and the edit-value guarantee), ADR-0032 T2 (concealed errors), ADR-0036 (RepeatableEntry, whose per-item expansion this follows), ADR-0041 (Precognition rule-key scoping, whose rule of thumb this corrects), and ADR-0042 (the upload field an item may contain).

## Amendment (2026-09-27): reorder is on by default

This record shipped `reorderable()` as an opt-in without saying that v5's is on by default (`Repeater.php:54` at v5.9.0). ADR-0112 D1 elected v5's default as a breaking change: the wire now carries `reorderable: false` when it is off. The grip and its arrow keys are unchanged, and a disabled field no longer reorders through them.

## Amended by ADR-0147 (2026-10-20)

ADR-0147 D35 keeps a Repeater inside a Builder block refused. The review offered one nesting level (L); the maintainer elected to keep the refusal until a consumer asks, on the cost this record states at line 92.
