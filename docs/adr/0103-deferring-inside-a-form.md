# ADR-0103: Deferring inside a form, and the price of the rest

Date: 2026-09-24
Status: accepted. The late-field M BUILT for layout containers in a page form, the pre-arrival submit decided as a HOLD; the Wizard-step, Repeater-item and Builder-block rider PRICED; the `records()` array pager block RE-SIZED past XS and filed.

The deferral completion session. ADR-0102's opener put the gap map's last DECIDE row, deferral inside a form, and the verdict was **"Build M + price the rest"**. This record executes the M it filed, files the pricing rider's three measured sizes, and re-derives the XS that rode with them. Nothing here was re-decided; where a ground had moved since the pricing, the move is recorded beside the verdict.

## Terms used in this record

- **A withheld section**: a container marked `deferLoading()` whose children the server leaves out of a full response and fills on a follow-up request (ADR-0099).
- **The loaded set**: the keys the renderer names in the `X-Oriel-Loaded` header so the server knows which withheld nodes to fill (ADR-0099 D6).
- **A follow-up**: the request that fills a withheld node; by default a scoped `router.reload()`.
- **The pre-arrival submit**: a submit, or a non-navigating save (ADR-0068), pressed while a section inside the form is still withheld.
- **The hold**: the answer this record elects for it; defined in D1.
- **A parked field**: a field inside a section that has arrived once and is withheld again; defined in D4.
- **The rider**: the read-only pricing slice ADR-0102 filed for Wizard-step, Repeater-item and Builder-block deferral.
- **The refuter**: the adversarial review slice, instructed to refute rather than confirm.

## Method

Filament v5 was re-confirmed at current stable by `git ls-remote` and a fresh clone: `v5.8.4`, `168ecaeb46e4bf1d7afbd295c9b63136f7d0de37`, unmoved, so there is no tag window. Every v5 citation below was read at that clone. Two of the five permitted slices ran, the rider (read-only) and the refuter on member 1; the three left were not needed, member 3 having been re-derived by hand. Every claim a decision rests on was re-run by hand, negatives beside a positive control.

The session opened with 128 unpushed commits (60 core, 25 renderer, 43 playground) and no push authorization. Before any work the maintainer pushed core and renderer (origin moved to `438e341` and `ae2c5ad` at 11:49 UTC, CI green on both), so the exception applied to the playground alone: its start suite ran (Pint, format check, PHPStan clean; 556 feature tests passed; types and lint exit 0). The playground's `tests` workflow is still red at `b50a1d4` (2026-09-18), unverifiable until the 43 are pushed. The browser suite ran whole in both modes before the first UI change: 796 tests, 790 passed and 6 skipped in each mode, the axe verifier at 7 documented exceptions over 367 scans in each.

## Member 1: layouts deferring inside a page form (BUILT)

**The ground, re-derived.** The pricing's line numbers had moved and its substance had not. The form's refusal was `Component::refuseDeferredContainers()` (`src/Schema/Component.php:744`), called from `Form::resolveProps()` (`src/Schema/Components/Form.php:315`) and from the page pass (`src/Page.php:473@438e341b`); the skip was `$insideForm` (`src/Page.php:464-486@438e341b`); the submit was `form.submit()` at `../oriel-vue3/src/components/OrielForm.vue:1313`; the late-field registration was the deep watch at `OrielForm.vue:1017-1060`. ADR-0101 cited `:313-316`, `:1016` and `:927-967`.

**What shipped.** A Section, Fieldset, Grid, Flex or Tabs tab may `deferLoading()` inside a page form. The page pass registers it like any other deferred node, withholds it on a full response and fills it when the loaded set names it; the wire is ADR-0099's `withheld` prop, unchanged. Deferral inside a repeater item, a builder block or a wizard step stays refused (D5).

### D1. The pre-arrival submit: HOLD

**Decided, and built, as a hold.** A request carrying the form's body (the submit, or the ADR-0068 save, which sends the same body) waits while any container inside the form is withheld. The form asks at once for every such container that has not been asked for, including one below the fold or in a tab nobody opened, disables its submit button, and sends the request when they have all arrived. It reads the withheld keys off its own node rather than off mounted placeholders.

Four answers were weighed.

- **Carry the loaded set and let the server skip the missing fields' rules. Refused.** It moves the validation authority to a request header: a client could name any section to skip every rule inside it, and a `required` field would stop being required for anyone who asked. The server's rules are the trust boundary (ADR-0005, ADR-0073), and a header does not get to narrow them.
- **Refuse the early submit (disable it until arrival). Refused.** A section below the fold, or in a tab nobody opens, is fetched only by the viewport, so the form could never be submitted without scrolling or clicking first, with nothing saying why.
- **Send it and let the server answer 422. Kept as the server's half, refused as the answer.** Alone, it paints a required field's error on a field the reader never saw, and on an edit screen the body lacks the record's values. It stays true for any request that does arrive without the fields (D3).
- **Hold (elected).** The request leaves only when it is whole, and the reader waits one follow-up.

**The edges.** A follow-up that fails drops the hold with nothing sent: Inertia shows its own error (ADR-0099 D4) and the next press asks again. A follow-up that is cancelled, usually by a same-scope visit that will fill the section anyway, counts as still coming, and is asked for again at the next response if that visit left it withheld (review F2: asking again on the cancel itself raced the visit that cancelled it). A section that appears only once another has arrived, a nested one, is asked for when it appears (review F6). A key the registry will not ask for (the attempt cap, or no page) sends at once and lets the server answer. Pressing again while held sends once. One limit is recorded rather than fixed: if the same-scope visit that cancelled a follow-up itself fails, the hold waits for the next response, with the submit disabled. The registry's attempt cap, supersede and owed rules are ADR-0099's, unchanged; the hold only reads two things the registry now reports, whether a key is waiting and a counter of finished follow-ups (a failure brings no page response to count).

### D2. A reactive form's follow-up is its own re-evaluation

A plain reload builds the arriving section from the form's defaults, so a condition inside it reads the defaults, and on the same response every field the reader's own state had revealed elsewhere in the form vanishes. So a container inside a reactive page form fetches through the form's re-evaluation, naming no field (`updated: null`), to the same endpoint with the loaded set, `preserveUrl` and `async` (a follow-up never interrupts a visit the reader started, review F2), and what arrives is built against the reader's entries. The registry coalesces one follow-up per scope and transport, so two forms' sections never share one form's state (review F8), and keeps its bookkeeping. A form with nothing reactive uses the plain reload, which builds the same content.

### D3. The server stays strict

Withholding changes what a response serializes, never the server's tree, so the validation rules (`Form::getValidationRules()`), the savable and declared sets (`savableFieldNames()`, `declaredFieldNames()`) and the unique-name check all include a withheld section's fields, with no code. That is the XS the pricing named, pinned rather than built. A submit that arrives without the fields, however it was sent, fails every rule they carry.

### D4. Two interplays the pricing did not name

- **A condition reading a withheld field.** A re-evaluation cannot post a field the reader has not been sent, and `$get` read the posted state only, so a condition beside the section answered null on the reader's first keystroke anywhere in the form after answering the default on the first render. A deferred container's fields now fall back to their seed in the posted state (`FormState::fillAbsent()`, from `Form::pushState()`), so the condition answers as it did on the first render until the reader holds the field, and then their value decides. The seed stands in only where neither the field nor its owner was posted: the first shape added a repeater's flat seed rows beside its posted rows and let the seed answer every row condition, in validation too (review F1, the blocker). Dotted names match whole (review F9).
- **A write into a withheld section.** A `$set` into a field whose section has not arrived sends that section on the same response, carrying the written value (review F4); the page decides to withhold before any hook runs, so the form undoes it for a section it wrote into.
- **A failed submit withholds the section again.** The redirect after a 422 is a full response, and ADR-0099 D3 withholds every deferred node on one. The form read the section's fields as gone: it cleared their errors, and when the section came back it overwrote the reader's entries with the server's defaults, so a required budget left empty returned filled with the old value and no message. Found by this session's own browser test going red, not by review. The form now remembers which fields each keyed container held when it last arrived, recording nodes that share a key together and leaving a withheld key's names alone (review F7); while that container is withheld its fields are parked: their values and verdicts stay, they count as placeable so the ADR-0074 orphan notice does not fire, and they are not re-seeded on return. A refusal naming a parked field asks for its container at once, so the message is drawn beside the field or its tab is marked, even a closed tab whose panel never enters the viewport (review F3). A field whose container is truly gone keeps ADR-0048's rule.

### D5. The refusals, by name

A container deferring inside a repeater item, a builder block or a wizard step is refused, with a message naming the surface (`Form::refuseDeferredItemAndStepContainers()`), on the page's full response too, so a form inside a withheld container is refused before it first serializes (ADR-0099 review finding 7, kept). So is one inside a select's create or edit option form, which the first shape accepted again: the option form rides its select's slots, and its modal is mounted outside the page, where no follow-up reaches (review F5). The page also runs an action's modal refusal early and never registers a container the action refuses, so a keyless one reports the refusal rather than its missing key (review F10). The modal action schema and filter schema refusals keep their place with a reason that no longer mentions forms: no follow-up fills either (an open modal keeps the node it opened with, ADR-0102; a filter's schema is drawn by the filter). A table inside a form may still defer.

### Interplay, by name

- **ADR-0102's scope machinery.** A modal's re-evaluation is answered under `actionScope`, which builds the one action and never runs the page's deferred pass, so it never touches a page form's withheld section; a reactive modal action cannot sit inside a form at all (ADR-0102). Unchanged.
- **ADR-0099's attempt cap and supersede.** Unchanged, and the hold relies on both: a capped key sends at once, a superseded follow-up is asked again.
- **ADR-0074.** A 422 on a withheld section's field is drawn beside the field once the section returns, never as the orphan notice (D4, browser-pinned).
- **ADR-0032.** A deferred tab inside a form is force-asked by the hold like any other container; its errors mark the tab as they always did.
- **ADR-0041 and ADR-0043.** Refused (D5); their price is the rider's.
- **ADR-0068.** The save is held exactly like the submit.

### Wire posture

Additive and empty of new vocabulary: one fixture, `fixtures/nodes/form-withheld-section.json`, written from the builders' own output, pins the ADR-0099 withheld section inside a form, with nothing new on the form. No existing fixture moved.

### Rule 6, live

The follow-up and the submit are CSRF-bearing, and both Pest layers run inside Laravel's testing exemption, so both were clicked on `https://oriel-playground.test/oriel-form-deferral` against the real middleware, with the follow-up held in the page by an injected probe:

- **Pre-arrival.** With the follow-up held, Save was pressed after editing the name: no PUT left for over two seconds and the button stayed disabled. Released, the follow-up (`POST /oriel-form-deferral/_oriel/reactive`, `X-Oriel-Loaded: project-budget`) answered 200 and the PUT answered 200, both carrying `X-XSRF-TOKEN`, the PUT's body carrying the budget that arrived after the press.
- **Refusal.** With the budget cleared, the PUT answered with the validation redirect, the section was withheld again and re-fetched (200), and the budget field came back empty, `aria-invalid`, with its message and no orphan notice.
- **After arrival.** A PUT with a new budget answered 200 and the row held it.
- **Re-run after the review's fixes**, since F2 changed the follow-up's transport: the pre-arrival path again sent no PUT for two seconds with the button disabled, then the follow-up and the PUT each answered 200 with `X-XSRF-TOKEN`, the PUT carrying the arrived budget.
- **Restored.** The row was read before (`id 1`, "Wire protocol v2", `done`, 48000, `updated_at` 2026-09-22 14:48:06) and written back to exactly those values, `updated_at` included, after each run. The demo's notifications flash to the session, so no notification row was written.

## Member 2: the rider's prices (FILED)

The rider read the clone and Oriel's machinery; every load-bearing citation below was re-read by hand.

**v5, for all three.** `Schema::deferLoading()` (`packages/schemas/src/Schema.php:152-162`) on the step's, item's or block's child schema, loaded by `loadDeferredSchema()` from the server's in-memory tree (`packages/schemas/src/Concerns/InteractsWithSchemas.php:137-210`). v5's state is server-held, so an unloaded step or item still validates: `Wizard::nextStep()` is a Livewire round trip over the live tree (`packages/schemas/src/Components/Wizard.php:94-121`). A repeater's and a builder's item schemas are keyed by the item's UUID state key (`packages/forms/src/Components/Repeater.php:856-879`, `Builder.php:935-961`).

- **Wizard-step deferral: S-M.** The mechanical half rides shipped machinery: `Step` would take the `CanDeferLoading` concern `Tabs\Tab` already carries (`src/Schema/Components/Tabs/Tab.php:26-28`), a step already derives a stable key from its label (`src/Schema/Components/Wizard/Step.php:100-110@9bef9f49`), and D1's hold covers a withheld step's submit for free. Two obligations are new: the step's Next (ADR-0041's validate-only visit) validates only the fields the reader holds, so it must wait for the current step's content (S); and the reveal contract that jumps to a hidden step's error assumes its fields are mounted (XS-S). `OrielWizard.vue` has no withheld handling today (0 hits for `withheld`, against 2 in `OrielTabs.vue`). Falsifier: if a skippable wizard must reveal an error on a step never visited while its fetch retries, it is M.
- **Repeater-item deferral: L.** The server re-serializes every row on every response, addressed by POSITION (`$prefix` at `src/Schema/Components/Fields/Repeater.php:757@9bef9f49`), which ADR-0043 N2 chose deliberately and argued against a client-id map for (`0043-repeater.md:66`). A loaded-set key built from a position goes stale when the reader reorders a row beside a withheld one, so the build needs a stable per-item key, a page-pass walk that reaches item instances (`subtreeComponents()` never descends item templates, `src/Schema/Component.php:659`, where `reactiveComponents()` does, `:353-364`), withholding on every reactive re-evaluation, a fetch on expand in place of today's `v-show` (`../oriel-vue3/src/components/OrielRepeater.vue:503`), and reorder, duplicate and delete of a withheld row. Falsifier: if the client's existing stable `CollectionItem.id` can become a live per-response key without reopening ADR-0043 N2, M-L; if a server-side per-row key is required, XL.
- **Builder-block deferral: L**, the same build: a builder is a repeater whose items are typed, over the same composable, the same position addressing (`src/Schema/Components/Fields/Builder.php:369,583`) and the same `v-show` (`OrielBuilder.vue:501`).
- **Combined: L, not S-M + L + L.** Repeater and builder are one collection-item deferral build; the wizard's S-M is near additive because it never touches the addressing problem.
- **No surface prices at XS.**

**Demand: zero, measured a second way.** `the consumer's repository` does not use Filament or Oriel, and its own wizard-, table-row- and content-block-shaped components carry no `defer`, `lazy` or `IntersectionObserver` (0 hits across its `.vue` files, against a positive control of three `IntersectionObserver` hits in its PDF viewer). This agrees with ADR-0095:18.

**A side answer.** v5 documents no deferral in an action modal (0 hits under `packages/actions/docs/`, against 8 files across the schemas, forms and tables docs), and `Action::schema()` takes no `Schema` object (`packages/actions/src/Concerns/HasSchema.php:26`), so the only way in is a closure returning one (`:80-88`). It is undocumented, and it is not counted in the row's residue.

## Member 3: the `records()` array pager block (RE-SIZED, FILED)

**Re-derived past XS.** ADR-0102 filed the block as XS: a `records()` array paints "Showing 1 to 10 of 12" above twelve rows. Two fix shapes exist, and neither is XS once the records it touches are counted.

- **Paginate the rows the table already holds (the brief's shape): M.** ADR-0011 D2 defines the static source as request-blind and single-page ("serializes the given rows as they are, on a single page"), so this amends it; and nine static-source branches assume one page is all rows, beside two computations that do too: selection (`src/Schema/Components/Table/Concerns/ResolvesSelection.php:147,264@9bef9f4982`, `src/Schema/Components/Table/Concerns/HasSelection.php:198@9bef9f4982`), reorder (`src/Schema/Components/Table/Concerns/CanReorderRecords.php:325,371@9bef9f4982`), record navigation (`src/Schema/Components/Table/Concerns/HasRecordNavigation.php:88,124@9bef9f4982`), saved views (`src/Schema/Components/Table/Concerns/HasSavedViews.php:604@9bef9f4982`), `matchingKeys()` (`src/Schema/Components/Table.php:1201@9bef9f4982`); and the group run marker and the summaries, both computed over the whole array (`src/Schema/Components/Table.php:1285-1345@9bef9f4982`). Fixtures would not move, because none holds more rows than its page size.
- **Draw no pager for a static array (v5's shape, since a plain array never paginates, and the closure's plain rows already draw none, ADR-0102 F4): XS of code, but it moves 42 fixture files (43 tables, every one built from a `records()` array).** Fixtures are the spec, and changing them is the maintainer's call, not a session's.

**The brief and the record differ here, and the record wins.** The brief described the XS as "a `records()` array table paginating rows it already holds"; ADR-0011 D2 says a static source is one page. Filed with both sizes for the maintainer to elect.

## Found and filed

- **An envelope rebuild resets a reactive form elsewhere on the page to its defaults, and a re-evaluation hands one form's state to the others (PRE-EXISTING, both confirmed by execution, S-M).** The second half is the root of review F8: `prepareReactiveForms()` hands a re-evaluation's posted state to every reactive form on the page, so form B is rebuilt against form A's entries (the refuter's probe: B's section came out without its revealed field when built through A's post). A table's state visit, a poll, or a deferred follow-up for a container outside the form is a GET that rebuilds the whole envelope with no form state, so every reactive form in it is serialized against its defaults: a field the reader's own state had revealed disappears while the control that revealed it still shows the reader's choice. Clicked on `https://oriel-playground.test/oriel-defer-loading`: choosing "Featured only" revealed "Why featured only?" (the positive control), and sorting the projects table hid it again while the select still read "Featured only". It is as old as ADR-0048 beside ADR-0021's state visit; D2 avoids it only for a form's own sections. Fix shapes: the form re-evaluates after an envelope rebuild it did not send (one round trip per reactive form), or a state visit carries the page's reactive forms' state. Filed to the pool.

## The adversarial review

One refuter attacked member 1, instructed to refute and to confirm every behavioural claim with a probe it then deleted. **Verdict: refuted**, with one blocker, five majors and six minors. Every finding below was re-run by hand, red first, before it was fixed, and the fixes are committed separately from the build (core `0224311`, renderer `f533131`).

- **F1 (blocker): a repeater inside a deferred section let a crafted submit skip a rule.** The seed's flat row paths sat beside the posted rows and were read first, so a row condition answered from the seed: a seed of `fixed` beside a posted `hours` with no rate passed validation that the control, without deferral, refused. Fixed in `fillAbsent()` (D4).
- **F2 (major): the reactive follow-up was a sync visit** and interrupted the reader's own visits, and the hold's re-ask on a cancel aborted a live re-evaluation whose hook then never ran. Fixed: `async`, and the re-ask moved to the next response (D1, D2).
- **F3 (major): a refused field in a closed deferred tab was drawn nowhere.** Fixed (D4).
- **F4 (major): a `$set` into a withheld section's field was lost**, and the section arrived at its default. Fixed (D4).
- **F5 (major): deferral inside an option form was accepted again.** Refused (D5).
- **F6 (minor): a nested deferred section made the first press do nothing.** Fixed (D1).
- **F7 (minor): a node sharing the section's key cancelled the parking.** Fixed (D4).
- **F8 (minor): two reactive forms shared one transport.** Fixed (D2). Its root, the page handing a re-evaluation's posted state to every reactive form, is older than this record and is filed below.
- **F9 (minor): a dotted field name's seed never stood in.** Fixed (D4).
- **F10 (minor): a keyless container in a modal inside a form reported its key before the refusal.** Fixed (D5).
- **F11 (nit): a withheld table was asked for by its node key rather than its id.** Fixed.
- **F12 (docs): four sentences in `docs/21-deferred-regions.md` were false** by the findings above; each is corrected.

The refuter's clean probes held on re-run: the refusals across nested wizards, tabs in steps and builders in repeaters; a deferred section in a form inside a `DeferredRegion`; a closed tab's attempt count, which its mounted placeholder clears; no hook on an `updated: null` follow-up; the loaded set, `preserveUrl` and `preserveErrors` on the follow-up; a submit missing the section failing `required`; a second press deduplicated; the registry absent sending at once.

## Premises corrected

1. **The brief said the row's residue closes if member 1 ships whole.** ADR-0101 and ADR-0102 price layouts in a page form only; the row stays `partial` on the rider's three surfaces, now priced L.
2. **The pricing's line numbers had moved** (the ground, under member 1): the skip, the submit and the late-field watch each sit elsewhere now; the substance held.
3. **This session's own premise that an inactive tab's content is never mounted was false.** `OrielTabs` sets `unmount-on-hide="false"` (ADR-0032 T1), so every panel mounts. The hold reads keys off the node anyway, which needs no placeholder at all.
4. **The rider corrected the brief's "stays refused" for its three surfaces.** No `Step`, `Repeater`, `Builder` or `Block` has `deferLoading()` at all; what Oriel refuses is a layout deferring INSIDE one.
5. **The brief's XS for the pager block** (member 3, above).

## Consequences

- Parity: no row moves. `Deferred schema loading (per-container)` stays `partial`, its layout-in-form half built and its residue priced (2026-09-24).
- The gap map's row keeps BUILD and moves M to L, its cell rewritten whole; the map stays at 22 rows.
- Filed: Wizard-step deferral (S-M) and Repeater-item and Builder-block deferral (L, one build); the pager block with its two sizes.

## Verification

- **Green bars.** Core: Pest 3841 passed (3821 at the session start, +20), PHPStan clean, Pint passed. Renderer: 1831 passed and 1 skipped (1808 at the start, +23), typecheck and build exit 0, lint 0 errors (its 2 warnings predate the session). Playground: Pint, format check, PHPStan, types and lint exit 0; 560 feature tests passed (556, +4).
- **The browser suite whole, both modes.** The first final run reddened one test in each mode, `DemoNavTest`'s `text=Form`, which the demo's first nav label ("Deferred form") also matched; the label reads "Section deferral" now. The rerun: 802 tests in each mode, 796 passed and 6 skipped (790 passed of 796 at the baseline, so +6 tests), the axe verifier after each at "7 documented exceptions, all still matching, over 370 scans".
- **Mutations, named in advance, each against committed work and restored from a file backup with `git diff --quiet`.** Client-side ones were rebuilt into both the renderer and the playground bundle and counted there, 1 before, 0 under the mutant, 1 restored: M1, the hold removed (`size === 0` made always true): 11 renderer tests and the browser pre-arrival test red. M2, the reactive transport removed: 10 renderer tests and 4 browser tests red. M3, the parking record removed: 3 renderer tests and the browser refusal test red. Server-side ones need no rebuild, the server reading the core through its symlink: M4, the seed fallback removed: 3 core tests, the demo's feature test and the browser condition test red. M5, the item and step refusal disabled: 5 core tests red. M6, the old whole-form refusal restored: 14 core tests, 2 feature tests and all 6 browser tests red. M7, review F1's root check removed: the F1 test red. No mutant survived.
- **Fixtures.** One addition, `fixtures/nodes/form-withheld-section.json`, byte-equal to the builders' output when regenerated; no existing fixture and no byte of the protocol schema moved.

## Amendment (ADR-0120): the wizard step is built

Wizard step deferral, priced above at S-M, is built. `Step` takes `CanDeferLoading`; the form's refusal names only a container deferring inside a step, not the step; Next is held while the step being left is still withheld; and the reveal of an error on a step that arrives failing needed no new code. Repeater item and Builder block deferral stay priced L as one build.

## Amendment (2026-12-22): data fetched from inside a repeater item or builder block

Lazy containers inside an item stay refused (L, a per-item identity and a walk into item instances are still needed). What an author needs inside an item is data, and that is built without either.

A select in a repeater item or builder block that searches with a closure answers a `POST` on the options route, carrying `path` (`items.2.product`), `search`, the form state under `_oriel_reactive` and, for labels alone, `labels`. The node carries `optionsPost`. The server rebuilds that one row from the posted state (`Get`, `$state`, a relationship row's `$record`), and answers only for a list and a select that are shown and enabled, with an index the state holds and within `maxItems()`. A position is enough because it is computed when the request leaves, from the same state the request carries, so a reorder cannot make it name another row, and the answer returns to the component that asked. The GET route refuses an item path. The D5 falsifier (a client item id as a live key) was not needed for data and is still the question for containers.

## Amendment (2026-12-22): a picker's table, and relationship fields in rows

The options `POST` also carries a modal table select's table. The body is `path`, `table: true` and `_oriel_reactive.state`, the table's parameters stay in the query, and the answer is `{table}`. The node carries `tablePost`. Every picker in a repeater item or builder block asks this way, as do a picker in a select's option form and a top-level picker whose `tableArguments()` or `ignoreRelatedRecords()` is a closure. A closure-free picker outside them keeps the deferred page table. All item pickers post, not only the ones with closures: it removes the shared table and the search and page state it carried from row to row, and costs one request per opening, as the deferred follow-up did. A relationship field in a row now resolves on the row's model, and in a relationship repeater writes through the row's own record. In a plain list its value stays in the row data, where v5 syncs the form record's relation.

