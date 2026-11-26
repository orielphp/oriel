# ADR-0031: Select breadth and the async options contract

Status: accepted

Date: 2026-07-24

## Context

ADR-0006 shipped the select as a static single-choice listbox and deferred multiple selection, searchable and native selects, and dynamically loaded options in one line. The parity report carried three missing rows against it (searchable/async, `multiple()`, `relationship()`), and ADR-0030 explicitly deferred `SelectFilter::searchable()` and async option loading to this record, "where the endpoint contract lives". This is bundle 2 of the elected parity roadmap: the select's breadth, and the project's async options contract, settled once for every surface that will ever load options from the server.

Every Filament behavior below was verified live against `filamentphp/filament` at v5.1.1 source, not from memory. The load-bearing findings: `Select` is native by default (`CanBeNative::$isNative = true`), but the blade computes `$isNative = (!($isSearchable || $isMultiple) && $isNative())`, so `searchable()` or `multiple()` always forces the JS select regardless of the flag; `isSearchable()` defaults to `isMultiple()`, so a multi-select is searchable by construction; `searchDebounce` defaults to 1000ms and `optionsLimit` to 50; `relationship(name, titleAttribute, modifyQueryUsing)` internally installs an `options` closure (returning null when searchable and not preloaded, a full pluck otherwise), a `getSearchResultsUsing` closure (the title-attribute search), and `getOptionLabelUsing`/`getOptionLabelsUsing` closures that resolve the current value's label server-side — Filament's own edit-value mechanism; and the filter-side `SelectFilter` carries `searchable()`, `preload()`, `native()`, and `optionsLimit()` by delegating to a form `Select` component.

The structural problem this record solves: Oriel's wire is closure-free (ADR-0017 D1), but a searchable select over a large set needs server logic per keystroke. ADR-0030 named the answer in doctrine form — the request-time closure category rides the reconstruction insight, so server logic can run per request without ever touching the wire — and ADR-0018 D3 established the one sanctioned non-visit HTTP shape (a read-only, content-negotiated GET via Inertia v3's `useHttp`, with all mutations remaining Inertia visits). The async options contract composes exactly those two precedents.

The decisions were locked at a protocol v3 checkpoint (Round 1: E1–E2 contract, Round 2: S1–S4 fields, Round 3: X1–X3 delivery). The maintainer elected **both** contract surfaces (E1 option c) — the generic endpoint prop and the Filament-named closures — with the containment strategy below; every other recommendation was elected as presented.

## Decision

### D1: The async options contract — one wire shape, two authoring surfaces (E1)

The wire knows exactly one async contract: a select node (or filter object) may carry an **`optionsUrl`** string prop. When present, the renderer fetches `GET {optionsUrl}?search={query}` through `useHttp` and expects the ADR-0006 pairs encoding, a JSON array of `{value, label}` objects. That is the entire client-visible contract.

Two authoring surfaces produce it:

- **`Select::optionsUrl(string|Closure $url)`** — the generic surface, an Oriel extension named per the `keepOpen()`/`showSuggestionsWhenEmpty()` precedent, pairing with `options()`. The closure is an ADR-0017 serialization-time closure resolving to the URL string. The app owns the route, its middleware, and its authorization; this works on any page, resource-owned or not.
- **`Select::getSearchResultsUsing(Closure $callback)`** — the Filament-named surface, a request-time closure (ADR-0030's category) that never serializes. It desugars into the wire contract at preparation time: on a resource-owned schema, the field serializes an `optionsUrl` pointing at the resource's generic options route (D2), which reconstructs the schema per request, finds the field, evaluates the closure with the Filament injection name `search`, and returns pairs. On a schema with no resource context, `getSearchResultsUsing()` throws at serialization, loudly naming `optionsUrl()` as the alternative — a generic non-resource resolution endpoint would need its own security boundary, the same reason ADR-0018 deferred the generic prefill route, and that follow-up stays recorded rather than half-shipped.

Containment follows ADR-0018 D3 verbatim: the options fetch is a read-only GET that returns option pairs, nothing more. Every mutation remains an Inertia visit. The fetched payload is shape-tolerated (D6).

The security stance, stated here and pinned in the demo: **an async select never creates trust.** The endpoint is the application's to authorize like any route it owns, and a submitted value is validated by the app's FormRequest (`exists:` or `in:` rules) exactly as ADR-0005 has always required. The options a user was shown are a presentation concern; the values a user may submit are the FormRequest's concern. Nothing about loading options over HTTP moves that boundary.

### D2: The resource options route

`Resource::routes()` registers one additional read-only route whenever the index page exists: `GET {prefix}/options/{field}`, named `{slug}.options`, carrying the same `->defaults('resource', ...)` binding as every resource route. Its handler reconstructs the resource's schemas exactly as a render would — `form()` first, then the table's action schemas through `getTable()` — finds the named select field, and:

- evaluates its `getSearchResultsUsing` closure with `search` injected, or
- for a `relationship()->searchable()` field with no explicit closure, runs the built-in relationship search: the related model's `titleAttribute` matched with a `LIKE %search%`, `modifyQueryUsing` applied, capped at `optionsLimit`, plucked into pairs keyed by the related primary key — the closure Filament installs internally, run in a route rather than a Livewire round-trip.

An unknown field name, a field that is not a select, or a select with no async surface all return 404. The route serves data the page already serializes (a subset of what preload would emit), so it introduces no new exposure class beyond ADR-0018 D3's prefill route; the app's route group middleware guards it like every other resource route.

### D3: Search semantics (E2)

- **Debounce**: 1000ms default, v5-verified, `searchDebounce(int|Closure)` to change; emitted on the wire only when non-default.
- **Min-chars: 1, static shows when empty** (elected). An empty query never fires the endpoint: the popover shows whatever static or preloaded options the wire carries (relationship preload provides these), or the search prompt when there are none. Typing one or more characters fires the debounced fetch and the results replace the list; clearing the query restores the static set. This matches Filament's no-`preload()` behavior and costs zero fetches on open.
- **Result limit**: server-side, `optionsLimit(int|Closure)` defaulting to 50 (v5-verified). It caps the relationship preload at serialization and the resource options route's query. An app-owned `optionsUrl` endpoint enforces its own limit; the docs say so.
- **Malformed response tolerance**: a response that is not an array, or entries that are not `{value, label}` objects with scalar values, are dropped entry-wise; a dev build warns, production renders the valid remainder (possibly empty), and nothing throws. The ADR-0002 tolerance rule applied to fetched data.
- **States**: loading, no-results, no-options, and the search prompt are localized chrome (D8).

### D4: `multiple()` and the generalized combobox composition (S1)

`Select::multiple(bool|Closure $condition = true)` switches the field to array state under the ADR-0027 D1 compound contract: the renderer seeds `[]` when the wire carries no default, an empty array default is never emitted (canonical minimisation), `errorsFor` aggregates dotted child errors (`roles.1`) under the field, and reset restores the whole array. `default()` widens to accept a list of scalars; a list default requires `multiple()`, guarded at construction (the ADR-0030 D4 shape). The wire carries `multiple: true` and the `default` list.

A multi-select is searchable by construction, mirroring v5's `isSearchable() ?? isMultiple()`: the presentation is the tags-combobox composition in **suggestion-only mode** — the symmetry the tags amendment recorded, since what T1 rejected for tags (a suggestion-only multi-select) is exactly what a multi-select is. Selected values render as chips in the trigger with a per-chip remove (reusing the `forms.tag_remove` aria interpolated with the option label), Backspace removes the last chip, arrow keys rove the filtered listbox, Enter commits only a highlighted suggestion, and plain Enter with no rove is inert — free text is a tags behavior, not a select behavior.

The composition generalizes rather than forks (elected): the decision logic moves to a **`useOptionsCombobox`** composable generic over `{value, label}` options with a free-text flag, and `useTagsCombobox` becomes its thin free-text wrapper over string options. The tags test suite is the refactor's regression contract and must stay green unchanged.

Amendment (2026-07-25), listbox sizing: the select and the tags input size their listboxes by two different rules, deliberately. A select's listbox is the field's value surface, so it spans the trigger (`w-(--reka-combobox-trigger-width)`), the standard listbox presentation. A tags input's listbox is an auxiliary suggestion affordance floating over a chip row whose width changes as chips are added and removed, and binding it to that trigger measured badly twice: on the playground profile form the full-width list covers the dense controls beneath it, and because the width tracks a trigger that reflows on every commit, the element never settles long enough for a keypress to land (a deterministic timeout in the child-key-error browser flow, which is what the 2026-07-24 revert backed out). Its rule is therefore shrink-to-content with a readable floor: `w-max min-w-48`. Both share the collision cap `max-w-(--reka-combobox-content-available-width)`, so neither can spill past the space the popper has. The reverted state was accidental in one respect and that is fixed here: the tags class was still Tailwind v3's `w-[--var]` bracket syntax, which v4 does not read at all, so "auto width" was a dead class rather than a decision.

### D5: `searchable()` single and the edit-value guarantee (S2)

`Select::searchable(bool|Closure $condition = true)` swaps the single select's presentation from the listbox to a combobox with a filter input. Static options filter client-side; an `optionsUrl` adds the async path per D3. The wire carries `searchable: true`.

**The edit-value guarantee**: a prefilled form renders the current value's label with zero option fetches. The mechanism is a distinct wire prop, **`selectedOptions`**, a pairs list carrying only the current value(s) whose pair is absent from `options` (elected over merging into `options`, which would render phantom entries in the browsable list). It resolves at serialization:

- **Static options**: the pair is already in `options`; `selectedOptions` is never emitted.
- **`relationship()`**: any current value missing from the (possibly `optionsLimit`-truncated) preload resolves through a targeted `whereIn` on the related key — the guarantee holds even when the preload is truncated, by construction.
- **`getOptionLabelUsing(Closure)` / `getOptionLabelsUsing(Closure)`** (singular for single, plural for `multiple()`, the v5 names): author-supplied closures evaluated at serialization with `value`/`values` injected, returning a label or a value-to-label map. Because a stateless request reconstructs the form anyway, serialization-time evaluation is exactly as fresh as Filament's per-request resolution — the names ship now rather than being reserved.
- **Async with no label surface**: `selectedOptions` is honestly omitted and the renderer falls back to displaying the raw value; the docs tell authors to pair `optionsUrl()` with `getOptionLabelUsing()` on edit screens.

### D6: `relationship()` form-side and model context (S3)

`Select::relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null)` — the v5 signature's load-bearing prefix, mirroring the filter-side ADR-0030 D4 semantics: options resolve at serialization by plucking the related `titleAttribute` keyed by the related primary key, `modifyQueryUsing` applied, capped at `optionsLimit`. This is preload by construction, satisfying what Filament spells `preload()` (annotated in the parity row rather than shipped as a no-op API). `relationship()` and `options()` are mutually exclusive at construction; a misdeclared relation fails loudly at resolution.

Resolution needs a model to resolve the relation against, which a field template does not have. The context flows from the two places that know it, mirroring `prepareFilters()`:

- **`Form::model(class-string<Model> $model)`** — the v5-named context setter, called eagerly after the schema is complete (the `fill()` doctrine). It walks the built tree and hands the model to every relationship select. The Resource pages call it automatically with `static::getModel()`, so a resource form needs nothing.
- **Table action schemas**: the table already knows its model; serialization walks `recordActions`/`toolbarActions` schemas and resolves relationship fields against `query()`'s model, exactly as `prepareFilters()` does for filters. A relationship select inside an action schema on a `records()` table throws, as the relationship filter does.

Moving the table's action registration guards (`recordActions()` / `toolbarActions()`) off serialized nodes and onto the builders is what makes this work: registering an action must never force its modal schema to serialize, because a relationship select has no model context yet. That move cost the guards their view of a `Closure` valued `url`, `action`, or `prefill`; the coverage is restored at serialization by the ADR-0017 amendment (2026-07-25), which leaves this decision unchanged.

A relationship select outside both contexts throws at serialization naming `Form::model()`. When `searchable()` is also declared on a resource-owned relationship select, the D2 route serves the built-in relationship search and the field auto-serializes its `optionsUrl` (elected): Filament's zero-config relationship search, reconstructed.

### D7: Filter-side `searchable()` (S4, cashing the ADR-0030 deferral)

`SelectFilter::searchable(bool $condition = true)` renders the popover's select control as the same combobox: the declared or relationship-preloaded options filter client-side. `SelectFilter::optionsUrl(string|Closure $url)` adds the async path with identical D3 semantics. The wire filter object gains `searchable: true` and `optionsUrl` accordingly.

The value doctrine refines for the async case: a filter with `optionsUrl` has no complete declared-options whitelist to check a request value against, so its values apply as bound query parameters without the membership check — SQL-safe by binding, and for a relationship filter semantically safe by construction (an unknown key matches nothing through `whereHas`/`whereIn`). A filter with declared or relationship-resolved options keeps the full ADR-0012/0030 whitelist unchanged. `preload()` is not shipped: relationship filters are preload-by-construction (ADR-0030 D4), which is the annotated equivalent.

### D8: Internationalisation (X1)

Four new chrome keys under `oriel::forms`, riding the select node's `translations` bag **only when the combobox modes render** (searchable, multiple, or async — the emit-what-renders rule of ADR-0014, which is also what keeps every existing select fixture byte-identical): `select_search_prompt` ("Start typing to search…"), `select_loading` ("Loading…"), `select_no_results` ("No results found"), `select_no_options` ("No options"). The author-override methods use the v5 names — `searchPrompt()`, `loadingMessage()`, `noSearchResultsMessage()`, `noOptionsMessage()` — resolving through `trans()` at serialization into the same bag entries, the ADR-0030 D3 pattern. The per-chip remove aria on `multiple()` reuses the existing `forms.tag_remove` template interpolated with the option label. The filter-side combobox reuses the same keys through the filter's serialized chrome.

### D9: Fixtures, demo, and testing doctrine (X2)

Three new node fixtures (elected): `nodes/select-searchable.json` (a single searchable select carrying `optionsUrl`, `selectedOptions`, and the chrome bag), `nodes/select-multiple.json` (a multiple select with static options and a list default), and `nodes/table-filter-searchable.json` (the D7 filter shape). The async fixture carries the prop, never live data. No frozen fixture changes: the new chrome only emits on the new modes, so byte-identity of everything else proves additivity outright — this wave has zero enumerated additive touches.

The playground demo (elected): `ProjectResource` gains `stack` (a `multiple()` select with static options plus an `optionsUrl` to a small authorized app controller, demonstrating the generic surface and the D3 static-shows-when-empty semantic together; the FormRequest carries an `in:` rule over the full server-side set) and `owner_id` (a `relationship('owner', 'name')->searchable()` select with a deliberately small `optionsLimit`, so the resource auto-endpoint, the truncated preload, and the D5 edit-value `whereIn` fallback are all exercised on the real edit page; the FormRequest carries the `exists:users,id` **security pin**). The user edit modal gains a Team `relationship('team', 'name')` select, exercising model-context flow through a table action schema and the prefill flow: the modal template serializes once with the preloaded team options, the prefilled value maps to its label client-side, and the browser suite asserts zero option fetches via the resource-timing precedent. The users team filter gains `searchable()` for D7.

An honest boundary stated once: a modal action schema serializes as a per-row template, so `selectedOptions` cannot carry row values there — the modal flow's label rendering relies on preload coverage, and the demo keeps the team set within `optionsLimit`. `selectedOptions` serves page forms, where the record is known at serialization. Index-stable per-row resolution for modal templates is recorded under deferred.

The mutation honesty check for this record: breaking the async response mapping (dropping the `label` field from the endpoint's pairs) must red the renderer's mocked-fetch unit and/or the async browser flow.

### D10: Parity and the breaking-change scan (X3)

Rows moved: Select searchable/async, Select `multiple()`, Select `relationship()` (form side), and the filter-side searchable annotation. `createOptionForm()` stays deferred with its blocker restated: a nested sub-form modal creating a related record needs its own record-creation endpoint and modal-in-modal machinery. The v5 `native()` reality is annotated honestly: Filament's select is native by default and its JS select is forced by searchable/multiple; Oriel's select has been the JS listbox from ADR-0006 (the wire names intent, not mechanism) and gains the combobox modes here, so a `native()` flag would demote, not add — recorded as a divergence, not an API.

**Breaking scan: none.** Every change is a new prop, a new route, a new fixture, or a new composable; the wire is additive within protocol v1 (the open `props` object, verified pattern per ADR-0017 D6), and older renderers ignore the new props and render the plain listbox.

## Alternatives considered

- **Endpoint-only (E1a) or closure-only (E1b) contracts**: the maintainer elected both, contained by the desugaring — one wire contract, two authoring surfaces — so the renderer never learns a second shape and the closure surface degrades loudly outside resource context.
- **A generic non-resource resolution endpoint for `getSearchResultsUsing`**: deferred with the ADR-0018 D3 rationale; it needs its own action-resolution security boundary.
- **Min-chars 0 (fetch on open)**: rejected; it costs a fetch per open and duplicates what serialization-time preload already provides.
- **Merging the edit-value pair into `options`**: rejected for the distinct `selectedOptions` prop; a phantom option in the browsable list misrepresents the endpoint's answer.
- **Forking a select composable from the tags composable**: rejected; two divergent copies of the rove/filter/commit logic. The generalization keeps the tags suite as its regression contract.
- **Shipping `preload()` as API**: rejected as a no-op; relationship preload is by construction on both the form and filter sides, and the parity rows say so.
- **A `native()` flag on the select**: rejected as a demotion with no Filament-parity gain (searchable/multiple force the JS select in v5 anyway); recorded as a divergence.

## Consequences

The project now has one blessed pattern for options that live on the server: preload at serialization when the set is small, the `optionsUrl` contract when it is not, and the request-time closure category serving both the Filament-named closure surface and the built-in relationship search through one resource route. Bundle 6's infolists and any future async field (a searchable checkbox-list, a lazy repeater option source) ride the same contract without a new design round.

The renderer's select adapter grows from one presentation to three (listbox, combobox single, combobox multiple), all sharing the generalized `useOptionsCombobox`; the tags input becomes that composable's free-text consumer. `FieldValue` already admits `string[]` (ADR-0027), so multiple() needs no type widening.

`Form::model()` introduces schema-level model context, which is also the natural seam for future record-aware capabilities (visibility closures with `$record`, `createOptionForm`'s owning relation).

The filter-side async opt-out of the membership whitelist is the first deliberate relaxation of the ADR-0012 value doctrine, scoped to filters that declared an endpoint, with binding as the safety floor and `whereHas` semantics as the relationship floor.

## Deferred

- `createOptionForm()` / `createOptionUsing()` (nested creation modal; needs record-creation endpoint machinery).
- A generic non-resource `getSearchResultsUsing` resolution endpoint (the ADR-0018 D3 follow-up class).
- Per-row `selectedOptions` for modal action templates (the index-stable template resolution class).
- `searchable(['col1', 'col2'])` multi-column relationship search, `searchLabels()`/`searchValues()`, `allowHtml()`, option groups (optgroup), `disableOptionWhen()`.
- Form-side `preload()` as a real lazy/eager switch (today preload is by construction).
- `CheckboxList::searchable()` riding this contract (recorded in ADR-0027 as its upgrade path).

## Amendment (2026-09-25): a prefilled select searched for its own label

The edit-value guarantee held at mount and broke a second later. reka's `ComboboxInput` resets its search term from an `immediate` watcher on its model (reka-ui 2.10.1), so a prefilled single select's input takes the selected label at mount, and again after every pick or close. The select bound that same text as the async search term, so `useAsyncOptions` debounced it and sent `GET ?search=<label>` 1000ms later: one wasted request per searchable async select on every edit page, and another after every pick. Both existing zero-fetch assertions (the renderer's and the browser's) ran before the debounce could fire, so neither could see it.

The search term is now the input's text only while the list is open (`OrielSelect.vue`), the gate the searchable table cell already had. Typing still searches, because typing opens the list. Red first at both layers: two renderer tests advance past the debounce, one after mount and one after a pick (they fetched `?search=Amara%20Okafor` and `?search=United%20Kingdom`), and a browser test on the project edit page waits 2.5s and counts label searches on the resource timeline, with typing the same name as its positive control. This defect is also the mechanism of the renderer's select-breadth flake; see the ADR-0071 amendment of this date.

## References

- Filament v5.1.1, verified live at source: `packages/forms/src/Components/Select.php` (the relationship-installed closures, `isSearchable() ?? isMultiple()`, `optionsLimit = 50`), `Concerns/CanBeNative.php` (`isNative = true`), `Concerns/CanBeSearchable.php` (`searchDebounce = 1000`, the message setters), `Concerns/HasLoadingMessage.php`, `resources/views/components/select.blade.php` (`$isNative = (!($isSearchable || $isMultiple) && $isNative())`), `packages/tables/src/Filters/SelectFilter.php` (filter-side searchable/preload/optionsLimit delegation); docs `forms/03-select.md`.
- ADR-0005 (FormRequest authority), ADR-0006 (pairs encoding, value typing), ADR-0017 (serialization-time closures), ADR-0018 D3 (the sanctioned non-visit GET and its containment), ADR-0021/0022 (the reconstruction insight), ADR-0027 (compound state contract, the tags composition), ADR-0029 (+amendment: `getTable()`, resource routes, `Form::fill`), ADR-0030 (the request-time closure category, filter value doctrine, the D3 trans-at-serialization pattern).

## Amended by ADR-0146 (2026-10-20)

`Form::model()` is no longer "called eagerly after the schema is complete" (line 76). The review's D18 stores a `fill()` or `model()` made on a form with no children and replays it in `schema()`, so either may come first, and the "needs model context" refusal no longer says "after the schema is complete".

## Amended by ADR-0147 (2026-10-20)

D2's resource options route has a page twin. ADR-0147 D38 registers an options endpoint with every `Page::route()`, so a searchable select on a routed page reaches the server through the same contract, and a preloaded searchable relationship select there searches on the server as it does on a resource.

## Amended by ADR-0156 (2026-11-26)

An enum class is a declared, closed option set. `options(Enum::class)` embeds every case on the node, `searchable()` filters them on the client, and the derived `in` rule is the backing values, so an enum select never reaches the options route and a resource injects no `optionsUrl` for it.
