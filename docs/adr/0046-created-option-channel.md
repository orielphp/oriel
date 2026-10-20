# ADR-0046: The created-option channel

Status: accepted

Date: 2026-07-30

## Context

Bundle 3 of the third parity roadmap, and the first NEW client-server channel since the survivor prop. `Select::createOptionForm()` has sat in the parity report as missing since the field was first written, and the report has been re-annotated twice about why.

The second re-annotation is the one this record executes against, and confirming it was the session's first job. `docs/filament-parity.md` line 257 says modal-in-modal already works, because the modal stack is Oriel-owned (ADR-0018 D4) and `cancelParentActions()` operates on it, and that what is actually missing is narrower: "Oriel's effects channel carries effects to the host, not values back into an opener's field state, and nothing else in the protocol does either." The row was split in two on that reading, and line 448 files the missing half on its own.

**The correction is confirmed.** Everything the flow needs except the channel was already shipped and needed no change: the stack, the id-scoped close on success (ADR-0018 A1), the animated close, `keepOpen()`, `prefill()`, the ordinary `OrielForm` submit lifecycle whose failure path keeps a modal open, and the `selectedOptions` display guarantee that turns a `{value, label}` pair into a rendered label with no fetch (ADR-0031 D5). What did not exist was a way for a value to travel from a closing modal into the field state of the form that opened it. That is the whole of what this record adds.

## Research decay: Filament v5, re-verified

Re-verified against **v5.7.4** on 2026-07-30, per the doctrine. Earlier records in this repository cite v5.6.7 and v5.6.8; that is the version bump, and nothing those records rely on moved.

**The methods exist with the names the roadmap assumed.** On `packages/forms/src/Components/Select.php`: `createOptionForm(array | Closure | null $schema)`, `createOptionAction(?Closure $callback)`, `createOptionUsing(?Closure $callback)`, `createOptionModalHeading(string | Closure | null $heading)`. Also present and out of scope here: `manageOptionForm()`, `manageOptionActions()`, and the whole `editOption*` / `updateOptionUsing()` family.

**Two methods the roadmap assumed do NOT exist.** There is no `createOptionModalSubmitActionLabel()` and no `createOptionActionLink()`. v5's only lever on the submit label or the modal width is `createOptionAction(fn ($action) => $action->modalSubmitActionLabel(...))`, which reaches the built `Action` object.

**Chrome defaults**, from `packages/forms/resources/lang/en/components.php`: the button label, the modal heading, and the submit label are all `'Create'`; a `multiple()` select additionally gets a "Create & create another" footer button. The width is not `null` in effect: `CanOpenModal::getModalWidth()` falls through to `Width::FourExtraLarge`, so the create-option modal is 4xl.

**Where v5 does the work, which is what rule 10 asks.** The whole runtime is Livewire-owned. The submit handler calls `$component->state($state)` to mutate a live component in place, then `callAfterStateUpdated()`, then `refreshSelectedOptionLabel()`, which dispatches a `window` CustomEvent keyed by `livewireId` plus `statePath`; a matching JS listener clears its cached label and fires a second `callSchemaComponentMethod` RPC to re-read the label from the still-alive server component. Persistence defaults exist only for a `relationship()` select; a static-options select with no `createOptionUsing` throws a `LogicException` at submit time.

**`SelectFilter` has no create-option surface at all.** At v5.7.4 it uses only `HasOptions`, `HasPlaceholder` and `HasRelationship`; `createOptionForm` is not a method on it, so calling it is a PHP `Error`. Deferring it here is parity-faithful rather than a shortcut.

**One place Oriel is structurally better, recorded as a divergence in its favour.** v5 needs the label round trip because a Livewire action has no response body to carry a label in. Oriel's create submit is an ordinary visit whose flashed payload IS the pair, and `selectedOptions` already renders a pair with no fetch, so the created row displays from the payload alone. There is no second request.

## Decision

### C1: The routing is a client correlation token, and the family has a name

The client mints a token when it opens a create modal, carries it in the create request, and the route echoes it in the flashed payload. The select that opened the modal holds that token and is the only thing that can consume the result.

The alternative the earlier filing sketched was FIELD-PATH IDENTITY, addressing the payload at the opener form's field name. It loses on a fact rather than on taste: field names are not unique on a page. A parent form and a stacked modal form can both own a `team_id`, and two forms on one page routinely do, so addressing by name needs a page-wide notion of FORM identity that nothing in the protocol has. A token needs none, and it makes the two-select case exact rather than best-effort.

The other alternative was a new page-global effect type. It loses to the survivor prop's own record: ADR-0026 D4's amendment already refused the shared bag for a table-scoped payload, on the grounds that a payload concerning one consumer should not become state every host sees. A field-scoped payload is the same argument one scope further down.

**THE FAMILY: scoped result props.** A scoped result prop is a namespaced, one-shot payload the server flashes for exactly one consumer, consumed on arrival, and never an entry in the page-global effects list. Three instances now exist, ordered by scope:

| Instance | Scope | Where it rides | Record |
| --- | --- | --- | --- |
| Notifications and effects | Page | The `oriel` bag, under `Inertia::always()` | ADR-0007, ADR-0018 D1 |
| The reconciled selection (the survivor prop) | Table | The table node's own props, keyed by the table id | ADR-0026 D4 amendment |
| The created option | Field | The `oriel` bag under its own `createdOptions` key, routed by token | This record |

**The test for when a future feature mints one.** Ask who the payload is FOR. If every consumer on the page should act on it, it is an effect and belongs in the effects list. If exactly one consumer should act on it and the others must not, it is a scoped result prop, and the next question is what identifies that consumer: a stable server-known identity (the table id) lets it ride that node's props; no stable identity (a field, which may be one of several with the same name) requires a correlation token. Do not mint one for state that persists, which is neither.

**Why it rides the `oriel` bag rather than the node's props, unlike the survivor.** The survivor prop can ride its table's props because the table re-serializes on the response that carries it. A select inside a MODAL does not: the modal is client-side stack state, so nothing re-serializes the node the pair belongs to. The bag is also `Inertia::always()`, which is what makes the pair immune to a region partial (ADR-0035 N2a). It is a separate key beside `notifications` and `effects`, not an entry in either.

### C2: Doctrine holds, and the route stays one line

The create submit is an ordinary Inertia visit to an app-owned route: validate, create, flash, `back()`. No new non-visit call site, nothing added to the `nonVisit` allowlist, and the shipped failure contract is inherited whole. A validation failure is the usual 303 back with errors, so `onError` fires and the create modal stays open with its messages; 419 and 429 ride the visit path already shipped.

The payload is `{token, value, label}` and deliberately nothing else. A descriptor for an icon-bearing or thumbnailed select was weighed and rejected for this wave: it has no consumer, the renderer has no descriptor display path, and the standing rule is that a seam waits for its second consumer. The object admits a fourth key additively when something can render it.

**The flash helper.** `Oriel\Oriel\Results\CreatedOption` sits beside `Notification` and `Effect` with the same private-constructor, `->send()`, `static flashed()` shape, and reads the token off the current request so the author never handles it:

```php
public function store(CreateTeamRequest $request): RedirectResponse
{
    $team = Team::create($request->validated());

    CreatedOption::make($team->getKey(), $team->name)->send();

    return back();
}
```

`make()` REFUSES a request that carries no token, rather than flashing a pair nothing can consume: an undeliverable created option is a wiring bug, and a silent no-op is how a broken feature ships looking green. The consequence is worth stating plainly, because it is the one thing an author has to design around: a route shared between a create-option flow and a plain page form must branch, so the demo gives the flow its own route.

The token rides the body as `_oriel_option_token`, underscore-prefixed like Laravel's own `_token` and `_method`. That is not decoration: `validated()` returns only the author's fields, so the token cannot reach `Model::create()` by accident. Its shape is guarded (8 to 64 characters of `A-Za-z0-9_-`) because it reaches the shared prop of every subsequent response, the same posture ADR-0045 takes with an identifier.

### S1: The author surface, and what rule 10 re-shaped

```php
Select::make('team_id')
    ->relationship('team', 'name')
    ->createOptionForm([
        TextInput::make('name')->label('Team name')->required(),
    ])
    ->createOptionUrl(route('teams.store', absolute: false))
    ->createOptionModalHeading('New team');
```

| v5 | Oriel | Why |
| --- | --- | --- |
| `createOptionForm(array\|Closure\|null)` | `createOptionForm(array)` | Ports by name. The fields serialize as the node's own CHILDREN, exactly as ADR-0018 D2 put a modal action's form on the action node. |
| `createOptionModalHeading()` | `createOptionModalHeading()` | Ports by name and by behaviour. |
| `createOptionUsing(Closure)` | `createOptionUrl(string\|Closure)` | RE-SHAPED. v5 runs persistence in a closure inside the live component; Oriel has no live component and no server-side action resolution (the ADR-0018 D3 deferral), so the work moves to a route the app owns and the field names it. The name follows the shipped `optionsUrl()`, the same re-shape already made once on this field, rather than v5's `createOptionAction()`, which takes a closure that mutates an `Action` and would be a false friend. |
| `createOptionAction(Closure)` | NOT PORTED | Its entire purpose is to hand the author the built `Action` object to mutate. Oriel builds no such object for a field. |
| `createOptionModalSubmitActionLabel()` | Does not exist in either | v5 has no such method; Oriel does not invent one. The consequence is recorded honestly below. |

**The affordance** is a button beside the control, not inside it: an icon button with a real accessible name (the localized `Create`), keyboard-reachable, `type="button"`, disabled with the field. v5 registers its create button through `suffixActions`, so it renders inside the field's own border. Oriel's is a sibling of the combobox anchor rather than a child of it, and the reason is specific: the anchor's open-on-focus contract is driven by native listeners bound to the input itself, so a focusable element inside the anchor would force that contract to be re-derived for EVERY select, not only the ones that can create. The row is a flex container present whether or not a create form is declared, and the claim that this leaves an ordinary select's geometry unchanged is asserted as computed geometry (rule 3(c)), not assumed.

**The chrome** is the heading alone, defaulting to the localized `Create` like v5's. Two new `oriel::forms` keys ship: `create_option_label` and `create_option_heading`. The submit label DEFAULTS to the same localized word, which is v5's default for this modal; the visual review caught it showing the generic form default instead, and it is a default rather than a setter. Neither the submit label nor the width is SETTABLE, because v5 reaches both only through the closure that does not port; an author who needs them will need a record of their own, and saying so is better than inventing two field-level setters for controls that belong to an action.

**The guards**, all at serialization, because an author may chain in any order and what has to hold is that the serialized node is coherent: a create form with no url is refused (it has nowhere to submit), a url or a heading with no form is refused (it describes a modal that can never open, which is the silently-inert setter ADR-0018 D8 existed to delete), and an empty create form is refused at the setter.

**The legality matrix**, elected and asserted:

| Combination | Verdict |
| --- | --- |
| Static `options()` | Legal. A DIVERGENCE in Oriel's favour: v5 admits it at the API level but has no default persistence, so it throws a `LogicException` at submit time and the docs never mention it. Here the url is required at serialization, so the case is either correct or refused before it renders. |
| `relationship()` | Legal. The documented v5 path. |
| `searchable()` / async `optionsUrl` | Legal, and the case where the payload-is-the-label property pays: no options reload. |
| `multiple()` | Legal. The pair APPENDS to the array, matching v5's `[...getState(), $key]`. v5's extra "Create & create another" footer button is not ported: it needs `extraModalFooterActions`, deferred by ADR-0018. |
| `SelectFilter` | DEFERRED, matching v5, which has no such surface at all. |

### S2: Consumption is an ordinary edit, and tolerance is explicit

On arrival the select learns the pair, ADDS it to the option list, and SETS its state through `commitModel()`, the same path every hand-made pick writes through. That is not incidental: it means the arrival is a user-intent edit, so a stale validation verdict retires (ADR-0043) and a `live()` field re-checks, which is correct, because the value it judged has changed. Every other field on the parent form is untouched.

Adding the pair to the OPTION LIST, and not only to the label map, is a correction the browser layer forced. The plain listbox renders its selection from the items it was given rather than from a label lookup, so learning the label alone left the trigger blank on a value reka had no item for. The combobox hid this, because it labels from the map. Both presentations now list the wire's options plus anything created through the field, deduplicated by value so a redirect that brings the option back for real does not double it.

**Two tolerances, pinned.** An arrival whose token no select is waiting on is dropped with a development warning rather than thrown: the select may have unmounted between the submit and the response, which a route change mid-create really does. And a doubled arrival is idempotent by construction rather than by guard, because the token is consumed on arrival, so the second one routes nowhere. A fresh token is minted per open, which is what makes that structural.

### D1: The interplay pins

- **The stack pops exactly one level.** A successful create closes the create modal by its own id (ADR-0018 A1), so the parent edit modal survives with its form intact. Pinned by counting open dialogs before and after, and by asserting an unrelated field dirtied BEFORE the nested create still holds its value after it.
- **Regions.** The pair rides the share, outside any region envelope, and a region-bearing page consumes it cleanly. That is inherited rather than built: the bag is `Inertia::always()`, so a region partial cannot eat it (ADR-0039 R4).
- **A wizard step.** A created id inside a step participates in that step's Precognition scope with no step-aware machinery, because the step gates the one form every step shares. Pinned at the browser layer by observing the REQUEST (rule 9). Recorded for the next session that writes such a pin: the Precognition validate-only call goes out through `fetch`, not `XMLHttpRequest`, so the XHR-only probe the earlier records established sees the create POST and misses the gate.

### D2: Fixtures, demos, and the additive scan

One new fixture, `nodes/select-create-option.json`. The three existing select fixtures are byte-identical, so additivity is proven by the byte check rather than argued, which is exactly what ADR-0031 D9 did for this same field. The scoped result prop is not a schema node, so a payload-shape test stands in for it per the ADR-0035 N6 precedent, and the fixtures README gains a paragraph naming the family and the when-to-mint test.

**BREAKING SCAN: none.** Every new prop is emitted only when the field declares a create form, `children` on a select were previously always absent, and the new share key is additive. The renderer's changes are additive props with defaults.

Three demos: the user edit modal's Team select (the modal-in-modal flagship), the project form's searchable Owner select (page-level, async), and a wizard step's Team select.

## Consequences

An author can create a related record without leaving the form that needs it, and the handler that does it never learns whether the select that asked was on a page, in a modal, or inside a wizard step. The one line it carries is `CreatedOption::make()`.

The framework gains a named family rather than a one-off. Two channels existed and were shaped differently for reasons neither record generalized; this one states the shape, lists the three instances, and gives the next feature a test to apply instead of a precedent to guess at.

The cost is a plumbing field on one request and a helper that throws when it is missing. That refusal is deliberate and it is the sharp edge: a route shared with a plain form must branch on the token's presence rather than call the helper unconditionally.

## Deferred

`createOptionForm()` on `SelectFilter`, which v5 does not have either. `editOptionForm()` and the rest of the `manageOption*` family. A submit-label or width setter for the create modal, which needs the `Action`-reaching seam Oriel does not have for a field. A descriptor on the payload, until something can render one.

## References

Filament v5 verified live at **v5.7.4** (`packages/forms/src/Components/Select.php`, `packages/forms/resources/lang/en/components.php`, `packages/actions/src/Concerns/CanOpenModal.php`, `packages/tables/src/Filters/SelectFilter.php`, `packages/support/resources/js/utilities/select.js`). Builds on ADR-0018 (the modal stack, the effects channel, and the close-on-success amendment this rides), ADR-0026 D4 (the survivor prop, the family's second instance), ADR-0031 D5 (the display contract the pair satisfies), ADR-0035 N2a and N6 (`Inertia::always()` and the payload-shape-instead-of-fixture precedent), ADR-0039 R4 (regions), ADR-0041 (the wizard's scoped gate), and ADR-0043 (retire-on-edit).

## Amended by ADR-0147 (2026-10-20)

The re-shape at line 92 is narrowed on resources. Its ground, that nothing resolves the field on the server, no longer holds there: the resource rebuilds its form per request. ADR-0147 D39 adds `createOptionUsing()` (`$data` injected, returning the key) and v5's default create of the related model, both run by a resource create-option route that rebuilds the form, validates the modal's fields and asks the related model's `create` policy. `createOptionUrl()` stays the shape everywhere else, and `createOptionUsing()` outside a resource form is refused.
