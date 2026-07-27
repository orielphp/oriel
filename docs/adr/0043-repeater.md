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

Nesting is supported with no guard and is directly tested (`tests/src/Forms/Components/RepeaterTest.php:628`); the nested path is `data.parent.<uuidA>.nested.<uuidB>.name`.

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

## References

Filament 5.x, verified from source on 2026-07-27: `Repeater.php` (`CanGenerateUuids` at :41, `hydrateItems()` :169-199, `dehydrateItems()` :205-215, `getDefaultChildSchemas()` :857-880, `getReorderAction()` :528-556, `getDeleteAction()` :407-435, `relationship()` :962-991 and its `cachedExistingRecords` keying :1259, `defaultItems()` :725-740, `table()` :1294-1328), `Builder.php` (`blocks()` :161-169, the `['type' => ..., 'data' => ...]` item shape :182, child path `"{$itemIndex}.data"` :953, the hardcoded `.*.type` required rule :1244), `Builder/Block.php`, `RepeatableEntry.php` (`table()` :36-41, positional column pairing :225-248), `HasState.php` :719-741, `CanBeValidated.php` :906-935, `Field.php` :296-324. Livewire v3 `SupportValidation` for the cross-request error bag.

Laravel v13: `Illuminate\Http\Concerns\CanBePrecognitive::shouldValidatePrecognitiveAttribute()` for the pattern-to-regex conversion, and the validator's wildcard keying behaviour measured directly.

Builds on ADR-0002 (canonical minimisation, and the open `slots` map that made this additive), ADR-0005 (the FormRequest as sole validation authority), ADR-0027 D1/D2 (the compound state contract, and the deferral this closes), ADR-0029 (`fill()`), ADR-0031 D1/D5 (app-owned endpoints and the edit-value guarantee), ADR-0032 T2 (concealed errors), ADR-0036 (RepeatableEntry, whose per-item expansion this follows), ADR-0041 (Precognition rule-key scoping, whose rule of thumb this corrects), and ADR-0042 (the upload field an item may contain).
