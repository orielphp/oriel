# ADR-0119: Repeater and Builder item actions

Status: accepted

Date: 2026-09-30

## Terms used in this record

- **An item action**: an action drawn in every item of a Repeater or a Builder, v5's `extraItemActions()`.
- **The handler**: the application route an action posts to. In v5 it is the action's `action()` closure inside the Livewire component that holds the whole form.
- **A non-navigating write**: a request that never visits a page: the browser posts, the route answers JSON, and the page applies it (ADR-0068).
- **The answer's `state`**: the values a non-navigating write hands back, which the form writes over the named fields.
- **The record key**: the reserved `__key` a relationship-backed row carries so the save can tell which record it claims (ADR-0067).

## Context

ADR-0117 found this row deriving v5's arguments, sized it M with one falsifier: the write half (`$component->state()` from the handler) needs a fill into an open form's field, which ADR-0113's `fillModal` effect does not reach, and if nothing already served it the row was L. Nothing needed building for the fill: the non-navigating form save has answered `state` back over named fields since ADR-0068 (`OrielForm.vue` `sendSave`, over `postFormSave`), and a repeater's whole rows array is one such field. The falsifier did not fire and the row stayed M, both halves built.

## Research decay: Filament v5

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-30, read from a fresh clone.

- **Where it is declared.** `extraItemActions()` appends actions and closures (`packages/forms/src/Components/Concerns/HasExtraItemActions.php:25`), and `cacheExtraItemActions()` (`:46`) wraps each with a gray default colour, small size and the icon button view.
- **Where it is drawn, and per item.** In a repeater's stacked header (`packages/forms/src/Components/Repeater.php:1702`), in a simple item (`:1865`) and in a table row's cell (`:2094`), and in a builder's block header (`Builder.php:1746`). Each item asks each action's visibility with `$action(['item' => $itemKey])->isVisible()` (`Repeater.php:1632`).
- **How it reads its item.** `getItemState($key)` is the item's child schema validated (`Repeater.php:2149`, `Builder.php:1281`), `getRawItemState($key)` the snapshot (`:2157`, `:1289`), and the docs write the whole field with `$component->state($state)` (`packages/forms/docs/12-repeater.md:984-1030`, `13-builder.md:695`).

## Decisions

### The click and its answer

An item action posts to its own `action()` route without leaving the page. The body is `_oriel_item`, the field's name, the position of the item and the field's rows as the enclosing form holds them, plus the action's sealed `_oriel_arguments` (ADR-0117). The route answers JSON: `state` written over the form's fields, and the inline `oriel` bag for notifications and effects; a 422 paints on the item. It adds no route and rides the action's own CSRF-bearing POST.

**The item is its position.** A row added in the browser has no identity a server could seal, so the handler reads the position from the request as the reader's own input, as ADR-0113's parent state is. There is no `$arguments['item']`, and so no per-item visibility: the action is declared once, and an action whose `visible()` reads `$record` is refused. Sealed arguments bind the method and the declared url only, so one seal is valid from any item of the route; that is acceptable because nothing an item action proves rests on the seal alone, the item and its rows being unsealed reader input by design, and the handler authorizes as it authorizes any request.

### The handler

`MountedItem::fromRequest($request, $field, $record = null)` names the field as the page builds it, like `MountedAction` names a parent, and returns null when the request carries no item and refuses a malformed one (another field, a position that is not one of the rows, rows that are not a list). `getIndex()`, `getRecordKey()`, `getRawItemState()` (the item cut to the declared fields, unvalidated), `getItemState()` (validated alone with the rules the form composes, hidden, disabled and not dehydrated fields dropped, numbers cast, its messages at their own paths), `getState()` (every row cut to its declared fields, record keys kept) and `fillState($rows)` (the rows to answer under `state`, cut the same way, refusing a disabled field).

Validating the item alone runs the field's rules against only that row, so a broken sibling never stops a good item and the list's own count rules are not judged. It runs in a form holding only this field, so a rule or closure reading another field of the form sees nothing there (documented; the FormRequest is where a cross field check belongs).

### What the renderer does with the answer

The rows an answer names are matched to items by record key, so a row that keeps its key stays that row wherever the answer moved it, collapsed state included. A keyless row keeps the keyless item at its own position when that item is of the row's type, otherwise it is a new item, and the reserved key is read off the answer and never stored in the row. An answer about a list the reader has since changed (typed, added, removed or reordered) is not applied. A click retires the field's earlier errors before it takes the order snapshot, because a snapshot taken over errors already in the bag would read them against the new order.

### Refused at build, each with its ground

`url()` (it leaves the form), `savesForm()`, a modal with a form of its own (a modal's submit is a navigating visit, outside the form the handler writes back to), `keyBindings()` (every item would bind the one shared key, as a table's row actions would, ADR-0118 amendment), `visible()` reading `$record` (an item has none), the `get` and `delete` verbs (the non-navigating write sends post, put and patch), placeholders in the url, no `action()`, and `itemHeaders(false)` beside item actions in a stacked repeater or a builder. A confirmation is kept and asks before the post.

### Interplays, by name

- **ADR-0112 flags.** An item action is independent of `deletable()`, `addable()` and the reorder flags, and its answer can write any list, so a plain repeater's `addable(false)` is not enforced by the answer: the list's `maxItems` rule and a relationship repeater's save (`validateRelationship()` refuses a keyless row under `addable(false)` and an unclaimed record under `deletable(false)`) are what hold. Filed below.
- **ADR-0067 item identity.** The record key is a claim like any posted key. `fillState()` cannot mint one: it keeps only a key the row carried, and a key a handler adds is refused at the save by membership against the relation.
- **ADR-0103, the late-field seam.** A repeater inside a deferred layout has no item until the layout arrives, so no action exists to click before it; the click carries the rows the reader holds and nothing arrives later than it. Repeater-item deferral is still filed.
- **The disabled boundary.** A disabled field draws its actions disabled, fires nothing and takes no `fillState()`; a disabled or hidden inner field is dropped from the validated item and from the cut rows.

## What was built

**Core.** `Oriel\Oriel\Schema\Concerns\HasExtraItemActions` on `Repeater` and `Builder`, the `item-actions` slot, `PlaceholderScope::Item`, `Field::stateName()`, `Repeater::isSimple()`, `Oriel\Oriel\Actions\MountedItem`, one lang key. Two fixtures added, pre-flagged from the builders' own output: `nodes/repeater-item-actions.json` and `nodes/builder-item-actions.json`.

**Renderer.** `OrielItemActions.vue` (internal), `orielItemAction.ts` (the injection key), `orielItemActions.ts` (`useItemActions`, shared), `useOrielAction().fire` diverting a non-GET action inside an item, `ItemCollection.committedRows()` and `applyAnswer()`, and `setErrors()` on the form context. The header wraps when it carries actions.

**Playground.** `/oriel-item-actions`: members with "Send invite" (read half, a sealed subject), "Move to top" and "Remove access" (write half, with a confirmation), a simple list with "Shout", a table list with "Double" and a builder with "Pin to top". Nothing is stored.

## Adversarial review

An Opus reviewer probed the write path by execution, told to refute it. Forged positions (negative, float, huge, unicode digits, arrays), forged rows, 10k rows (0.05s), cross-field name prefixes, smuggled record keys and the save's refusals, undeclared fields and a Builder block's foreign fields, the double click and the release of the in-flight guard held. Six findings, each confirmed by a probe and re-run red first here, all fixed in one round (none a third patch):

- **R1 (high, introduced).** The write-back kept each item's record key by position, so a moved or removed row swapped identities and a save could delete the wrong record. Answer rows now match items by key.
- **R2 (medium, introduced).** A builder drew the old block type's fields over a moved block of another type. A kept item must be of the row's type.
- **R3 (medium, introduced).** A field named by a path (`meta.members`) read as no rows, so an invalid item passed and `fillState()` wiped the list. The rows are nested under the name as a body carries them.
- **R4 (medium, introduced).** The click's snapshot rewrote the order errors already in the bag were read against. The field's earlier errors are retired first.
- **R5 (medium, introduced).** A reorder in flight scrambled rows when the answer landed by position. An answer for a list the reader changed is not applied.
- **R6 (low, documented).** A rule reading another field of the form sees nothing in the item's own form, so it can pass where the save fails.

Filed: a plain repeater's `addable(false)` is not enforced by an answer (only `maxItems` and a relationship save hold it); a `distinct` rule across rows passes the target since no other row is judged; `fillState()` passes values for an inner disabled field and an undeclared block type from handler-authored output, which the save drops or refuses.

## Mutation checks

Named in advance, run against committed work, each file restored from a byte backup and its hash checked. Core, 31 mutations, all killed by their targeted tests: the row-binding guard skipped, ignoring the row and the group recursion; rows and group entries not marked as asked per row; `hasRecordVisibility()` ignoring the reader; the row and the group's own conditions never asked; the reader left in, not left out, when no record is lent; `asksRow()` ignoring the per-row ask; the edge not refused, the pin of the row action, a later pinned opener and the lent check each ignored (the later pin survived until `RowVisibilityTest` gained a pinned opener between the tables); the item guards for url, modal, key binding, record reader and verb; the slot never written on either field; the position not checked; the prefix filter dropped (it survived until a `minItems` control was added); numbers not cast (it survived while the test compared loosely); the record key dropped from the cut, the dotted name kept flat and a disabled fill allowed. Renderer, 14: the divert, the in-flight guard, the snapshot, the index, the retired errors, the bag, the errors, the changed-list guard, the key match, the keyless positional match, the block type check, the key kept in the row and the disabled guards, all killed in the end; the retired errors, the bag and the keyless positional match survived the first pins and were pinned, and the key kept in the row is argued equivalent (`committedRows()` re-stamps the same key, so the row copy is never read back). The disabled guards are three layers (the button's attribute, the context and the composable), each alone equivalent and all three removed killed by the attribute pin. In the browser, with both bundles rebuilt, the position dropped to 0 turned four pins red (`dist/index.js` `efb83a31` fresh, `04a1ae2b` mutant, `efb83a31` restored), and the header's wrap removed turned only the 390 wide geometry pin red beside the 1280 control.

## Rule 6

Clicked live on `https://oriel-playground.test/oriel-item-actions` through agent-browser with the token the page carries. "Send invite" on Ada posted `_oriel_item` with the three rows and index 0 and answered 200 with its notification, and on the invalid third member answered 422 and painted the email; "Move to top" on Grace answered 200 and the list reordered with nothing navigating; "Remove access" asked first and, confirmed, answered 200 and dropped the row. The same request with no token answered 419 off-browser. The task and project counts (17, 12) and their latest `updated_at` read the same before and after; the sqlite file's own hash moved, which is the session store.

## Divergences from v5

- The handler is a route, not a closure; the item is its position, not `$arguments['item']`; there is no per-item visibility.
- Rows are matched to items by record key when the answer arrives, where v5 keeps identity in the component.
- No modal, url, key binding or `get`/`delete` verb on an item action, and none where the header is off.
- Item actions are gray text buttons (an action has no icon API), where v5 draws icon buttons.

## Filed, not built

- **An answer does not enforce a plain repeater's `addable(false)` or `deletable(false)`** (S): a handler can grow or shrink the list; a relationship repeater's save refuses it and `maxItems` refuses an over-long one.
- **A group member hidden for one row** (S, ADR-0118 amendment): unchanged and pre-existing.

## Amendment (ADR-0120): the flags hold on an answer

The first filing under "Filed, not built" is closed. `MountedItem::fillState()` now refuses, as a 422 naming the field, an answer that grows the list under `addable(false)` or shrinks it under `deletable(false)`, on plain repeaters, simple repeaters, table repeaters and builders alike. A record key is the identity where a row has one, counted as often as it appears, and a row without one is counted; the list compared against is the one the request carried, so this holds a handler to what it was handed and is no check on what a reader posts. The interplay bullet above that says an answer is independent of the flags is superseded for those two flags; the reorder flags, `maxItems()`, `minItems()` and `cloneable(false)` are still not checked on an answer.

## Amended by ADR-0145 (2026-10-19)

`MountedItem::fromRequestOrFail()` is the one call for an item route, which is reached only from an item.

## Amended by ADR-0159 (2026-11-26)

An item action may now write form state with an `action()` closure asking for `$set`, run on the form's reactive pass instead of posting, and may visit a `url()` (v5 allows both; the refusal of `url()` is withdrawn). Its `url()`, `visible()` and `hidden()` closures are answered per item, receiving `$arguments['item']` and `$component`, so the divergence "no `$arguments['item']` and no per-item visibility" no longer holds. `hiddenOn()` on an item action is honoured: the actions were asked their visibility with no reactive context, so an operation closure always read null.

## Amendment (2026-12-02, round 24)

An action group drawn inside a repeater or builder item now fires through the same implementation as a lone action (`fireAction()` in the renderer's `orielAction.ts`). A POST member of such a group therefore goes to the item context around it, as a non navigating write carrying the field's rows, where it went through `router.visit` and left the form. BREAKING for a group member of that shape. Test: renderer `tests/state-writing-actions.test.ts` 'hands a posting group item to the item context around it, as a lone action does, and a GET one it leaves to the visit'.
