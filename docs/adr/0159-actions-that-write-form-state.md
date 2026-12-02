# ADR-0159: Actions that write form state

Date: 2026-11-26
Status: accepted and built (2026-11-26). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). Choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The demo's order form has two actions Oriel could not express. The "Order items" section carries a Reset header action that asks for confirmation and runs `->action(fn (Set $set) => $set('items', []))`. Each repeater row carries an Open product item action whose `url()` closure reads the row's product and opens its edit page in a new tab, and whose `hidden()` closure hides it on a blank row. Oriel's section header actions and item actions only posted to a route (ADR-0119): an `action()` closure was asked for a url while the page drew, an item action refused `url()`, and its visibility was asked once for the field with no item. `hiddenOn()` on an item action was never honoured either: the item actions were asked their visibility with no reactive context, so the operation a `hiddenOn()` closure reads was always null.

## Where v5 does the work (re-read 2026-11-26 at `5.x`)

- `Action::action(Closure)` is the click's handler. Inside a schema (a section's `afterHeader()`, a repeater's `extraItemActions()`) it runs in the Livewire component, where `$get` and `$set` reach the schema's state; `requiresConfirmation()` asks first.
- `Section::afterHeader()` takes actions (`schemas/src/Components/Section.php`), `headerActions()` the same region.
- An item action receives `$arguments['item']` (the item's key) and `$component` (the repeater). `Repeater::getItemStateSnapshot(string $key)` (5.x, `getRawItemState()` now its deprecated alias) returns the item's raw state. `url()`, `visible()` and `hidden()` closures are evaluated per item on every render, so they follow the item's state after each Livewire round trip.
- The demo (`app/Filament/Resources/Shop/Orders/Schemas/OrderForm.php`, branch 5.x) uses exactly these: `afterHeader([Action::make('reset')->requiresConfirmation()->action(fn (Set $set) => $set('items', []))])`, and `extraItemActions([Action::make('openProduct')->url(fn (array $arguments, Repeater $component) => ..., shouldOpenInNewTab: true)->hidden(fn (array $arguments, Repeater $component) => blank($component->getItemStateSnapshot($arguments['item'])['product_id']))])`.

## Oriel's seam (rule 10)

Oriel owns the reactive channel (ADR-0048): a form posts its state to the page's re-evaluation endpoint, the server runs closures with `$get` and `$set` against it, and the paths a `$set` wrote travel back as `reactiveWrites`, which the renderer applies while keeping what the reader typed elsewhere. A click that writes state is one more reason to send that pass, so no new endpoint, no route and no client side state logic are needed. Per item answers belong where the items are expanded, on the server, as the item fields' own conditions already are (ADR-0158).

## Decision

- **A state writing action.** `Action::action(Closure)` whose closure asks for `$get` or `$set` (by name or type) is held as the click's handler instead of a url resolver, and `writesState()` says so. Its node carries `writesState: "<key>"` (its key, required as for any action a re-evaluation names) and no `action`. It refuses a modal form, steps and `url()`. It makes its form reactive (`needsReactivity()`).
- **The click.** The renderer's click (after the confirmation, when `requiresConfirmation()`) is the enclosing form's re-evaluation with a new payload member, `call: {action, field?, item?}`, beside `state` and `updated: null`. `Page` passes it into `FormState` (`calledAction()`, `calledField()`, `calledItem()`). `Form::pushState()` runs it after the state is pushed: an action of this form with that key, visible, or an item action of the named field visible for that item, its closure evaluated with `arguments: {item: "<position>"}` and `component` (the field). What it sets is written back as a hook's writes are and answered in `reactiveWrites`. A hidden or disabled action, one under a hidden container, an item the posted state does not hold, an unknown key or another field's name runs nothing (the disabled, container and item refusals added by the verification on 2026-11-26).
- **Per item answers.** An item action whose `url()` is a closure, or whose `visible()` or `hidden()` closure asks for more than the operation, is drawn once in the `item-actions` slot (its visibility left to the items, its url closure off the shared node) and asked per item: each repeater item and builder block node carries `itemActions: {<key>: {hidden: true} | {url: "..."}}`, the template answered for a blank item so a row the reader adds draws that answer until the next round trip. A `url()` closure answering null hides the action on that item. `getItemStateSnapshot(string $key)` on Repeater (the row, every field present, a blank one null) and Builder (the block's `data`, as v5's block child schema holds it; corrected on 2026-11-26 from the whole stored block, `type` and `data`).
- **hiddenOn() on an item action.** Item actions now take the field's reactive context before their visibility is asked, so `hiddenOn()` and `visibleOn()` answer from the form's operation (an operation only closure is answered once for the field, not per item).
- **Item action guard.** `url()` is no longer refused on an item action (v5 allows it). An item action needs a route, a state writing closure or a url; the other refusals stand.
- **Renderer.** `OrielActionProps.writesState`; `useOrielAction` sends a state writing click to the form (`OrielFormContext.callAction()`), or to the item context, whose `useItemActions` names the field and position. `OrielItemActions` drops an action an item hides and gives it the url the item answered. `OrielForm` threads `call` into the page form's and the modal's re-evaluation body. The write itself is applied by the ADR-0048 path, which the same session repaired for a write into an item field (ADR-0048 amendment of 2026-11-26).

## Wire

Additive: the action prop `writesState`, the item prop `itemActions` (repeater-item, builder-item), and the re-evaluation payload member `call` (listed in `docs/advanced/wire-protocol.mdx`, now 48 names). Nothing is removed.

## Defaulted

- A state writing action cannot also open a modal form. v5 allows a form modal whose submit runs the closure with `$data`; nothing in the demo needs it, and it would need the modal's submit to become a reactive pass. Refused loudly at build.
- `$arguments['item']` is the item's position as a string, Oriel's item identity (ADR-0119), where v5's is a uuid key.
- A queued call waits in the page form lane under the null field, so a later re-evaluation naming no field, sent before the call leaves, replaces it (`shortcut:` comment in `OrielForm.vue`).
- v5's `url($closure, shouldOpenInNewTab: true)` is spelled `url($closure)->openUrlInNewTab()`, Oriel's existing pair.
- A section header action inside an action group menu item is not routed (only a button fires a state writing click); nothing in the demo needs it.

## Consequences

- Tests: `tests/FormStateActionsTest.php` (core: the node, the click's pass, hidden and unknown keys, the item call and its field, per item url and visibility, the template, `hiddenOn()` with its positive control, the builder, the refusal), `tests/state-writing-actions.test.ts` (renderer: the confirmed click's request body, the item call's field and item, per item hide and url, the new tab). `ItemActionsTest` lost its `url()` refusal case, the elected change.
- Docs: `docs/schemas/section.mdx` (a header action that writes form state), `docs/forms/repeater.mdx` (changing the form from an item action, answering an action per item, the limits), `docs/advanced/wire-protocol.mdx` (`call`).
- Playground: the Shop's Reset can move to the items section header as `->action(fn (Set $set) => $set('items', []))`, and Open product can become the demo's `url()` closure with `openUrlInNewTab()` and its `hidden()` closure, its product select `live()`.
- Browser proof owed under rule 3 (the reactive round trip channel): on the Orders create form, Reset confirmed empties the items; Open product appears once a product is picked in a row and opens its edit page in a new tab.

## Amendment (2026-12-02): a field's own action is matched on its field

Two state writing actions with one key in one form ran the first one's closure: a call carried only the key, and `Form::callStateWriter()` took the first match in walk order, so v5's idiom of one factory on many fields (`Action::make('clear')->action(fn (Set $set, $component) => ...)` as a suffix or hint action of each field) cleared the first field whichever button was clicked (code review finding C3-01). v5 mounts a schema component action by its component's path, so each runs its own. By the maintainer's decision of 2026-12-02 (D6), duplicate keys stay allowed and the request names the field: the `call` member of `_oriel_reactive`, already carrying `field` and `item` for an item action, now carries `field` for a field's own action too, the owning field's drawn `name` prop with no `item`, for example `{"_oriel_reactive": {"form": "order", "state": {...}, "updated": null, "call": {"action": "clear", "field": "second"}}}`. A call with a `field` and no `item` runs only the action of that key drawn in that field's own slots (affixes and hints); a field carrying no such action runs nothing. A call with no `field` keeps the first match, so a renderer that does not yet post the member behaves as before; item calls are unchanged. Additive on the wire (`tests/FormStateActionsTest.php`).

## Amendment (2026-12-02, round 23): an action in a group in a field's slot is the field's own

An `ActionGroup` in a field's affix or hint slot passed no owner to its members, so a grouped state writing action ran the first match of its key and its closure got no `$component`. v5 hands a group's members the component the group sits on (`packages/schemas/src/Components/Concerns/HasActions.php`, `prepareActionGroup()`). `Form::callStateWriter()` now walks a group's members with the group's owner, at any depth of nested groups, so a call naming the field runs that field's grouped action with the field as `component`. The renderer posts `field` for such an action once its owner passes through an `action-group` node as it does through a field's slot. Wire unchanged (`tests/FormStateActionsTest.php`).
