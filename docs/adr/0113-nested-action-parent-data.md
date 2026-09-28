# ADR-0113: Nested action parent data

Status: accepted

Date: 2026-09-27

## Terms used in this record

- **A nested action**: an action drawn inside another action's open modal, in its footer (`extraModalFooterActions()`), its content slots (`modalContent()`, `modalContentFooter()`) or its form.
- **Its parent**: the action whose modal it is drawn inside. **The chain**: every action whose modal encloses it, nearest first. A modal the reader opened beside it through a click-through modal is not in its chain.
- **Parent state**: what the reader has typed in a parent's modal form. It is unsaved and unvalidated.
- **The request path**: the nested action's own request, its modal's submit or its click, to the route the application owns.
- **The scope path**: the nested modal's re-evaluation, the ADR-0102 request a modal sends its page as the reader types, answered under the `actionScope` prop.
- **A mounted action**: `MountedAction`, the object a nested action reads a parent through: the parent as the page declares it, and the state its modal holds.

## Context

The parity row "Nested action parent data" was `missing`, carried twice and re-derived at ADR-0112: v5 reads a parent's data off the live Livewire action stack, and an Oriel nested action is its own request, so parent state would need a transport of its own. This session is that member. The brief sized it M. The checkpoint elected both transports and the write-back, so it grew to L; the editor content fakers carried behind it.

## Research decay: Filament v5, derived whole

v5.9.0 (`222ece3`) is the latest stable tag by `git ls-remote` on 2026-09-27, read from a fresh clone. Every capability below is new in the v5.8.4 to v5.9.0 window except `$parentAction`, `$mountedActions` and `getRawData()`, which predate it: `git diff v5.8.4 v5.9.0` adds `getValidatedData()`, `fillData()`, `mountedParentAction()`, `isActionMounted()` and the 612-line `tests/src/Actions/ParentActionDataTest.php`.

- **What the parent hands the nested action.** An action closure asking for `$parentAction` receives `$this->mountedParentAction ?? $this->getParentAction()`, the parent it was mounted from, else the one it was declared on; `$mountedActions` receives every open action, root first, the current one last (`packages/actions/src/Action.php:566-586`). `$data` and `$arguments` are the action's own.
- **Raw.** `getRawData()` reads `mountedActions[n].data` off the Livewire component, unvalidated, and returns `[]` for an action that is not mounted (`packages/actions/src/Concerns/HasData.php:102-109`, `getMountedDataNestingIndex()` at `:214-226`). The docs say it plainly: raw data "is not validated since the action has not been submitted yet" (`packages/actions/docs/02-modals.md:619`).
- **Validated.** `getValidatedData()` runs the parent's schema through `getState(shouldCallHooksBefore: false)`, so the parent's rules apply, `beforeStateDehydrated()` hooks, `mutateDataUsing()` and the form validated hooks do not, and an invalid parent throws a `ValidationException` (`HasData.php:130-157`; docs `02-modals.md:694-741`). With no modal of its own, the nested action's failure is reported by the parent's modal; with one, the docs say to call it from `mountUsing()` so the errors show before it opens.
- **Write back.** `fillData()` hydrates the parent's schema with the keys that name its fields and ignores the rest; the parent validates them at its own submit (`HasData.php:165-212`; docs `02-modals.md:743-773`).
- **When.** The injection resolves at every evaluation of a closure on the nested action, so `action()`, `mountUsing()` and a schema closure all see it.
- **Where the state lives.** One Livewire component holds every open modal's state (`packages/actions/src/Concerns/InteractsWithActions.php:804`, `statePath("mountedActions.{$n}.data")`), so a parent's state is in the same request as the nested action, by construction.

## Decisions

The checkpoint ran two rounds.

- **D1, the transport: "Both".** Elected against the recommendation (the request path alone). Parent state rides the nested action's own request AND the nested modal's re-evaluation.
- **D4, the reach: "Whole open chain".** Any action in the chain, not only the direct parent, as v5's `$mountedActions`.
- **D2, a parent's failed validation: "On the parent".** The errors are painted on the parent modal's own fields, and a nested modal whose submit failed stays open and says the form behind it needs attention.
- **D3, `fillData()`: "Build it now".** Elected against the recommendation (file it). A response effect fills the still-open parent modal.
- **D5, when the scope path carries the chain: "On open and on change".** A nested modal whose closures read a parent re-evaluates once as it opens, so a default drawn from the parent is right at first paint.

## The contract

### The request path

The renderer adds the chain to the nested action's request body under `_oriel_parents`: a list, nearest first, of `{key, state}` for every enclosing action that has a `key()`, `state` being that modal form's current values. A nested action dispatched by a GET (`url()`) carries nothing, because a query string is logged and a URL is shared.

The handler names the parent itself: `MountedAction::fromRequest($request, $parentAction)`, where `$parentAction` is the action built as the page builds it, as `ComposesSchemaValidation` names the form it validates. The posted chain supplies state and never a schema. It returns null when the request carries no state for that action, which is what a v5 root action is injected (`null`), and it refuses an action with no key, which no request can name.

- `getRawData()` is the posted state cut to the fields the declared parent's schema names: a top-level key the parent does not declare never reaches the handler. Within a declared field the value is as posted (a repeater's rows included), because raw data is unvalidated by definition; a handler reading it checks its type.
- `getValidatedData()` validates that state with the rules, messages and attributes the parent's schema composes (ADR-0073), as the parent's own submit would, with its not dehydrated fields replaced by their defaults, and casts numbers as `validated()` does. It throws a `ValidationException` keyed `_oriel_parents.{i}.{field}`, `i` being the parent's place in the chain, which the renderer paints on that parent's own fields, plus one message under `_oriel_parents` for the nested form to show. Its request level `ownRules()` are not applied, because v5's schema validation does not know of them either.
- `fillData(array $data)` sends an effect that fills the parent's open modal with the keys that name its fields. Nothing is written on the server; the parent validates what was filled at its own submit.

### The scope path

The nested modal's re-evaluation payload carries the same chain beside its own state. The page resolves the nested action by its key and region as ADR-0102 does, and resolves its parents from its OWN walk: the actions whose modal slots the nested action sits in on the page. The posted chain is matched to those actions by key, so a client can supply state and nothing else. The nested modal's closures are injected `$parentAction` (the nearest parent, or null at a root action) and `$mountedActions` (the chain, root first, the current action last, as v5), each a `MountedAction` over the posted state, raw only.

A nested modal whose closures ask for either, anywhere in its form including a repeater item or a builder block, is wired for re-evaluation even with no `live()` field, and its node says so (`readsParent`), so the renderer re-evaluates it once as it opens. A closure reading a parent that has no key is refused at build, because nothing could name it, and so is a reader the page never hands its parents: one in a modal's content slot, or in an action inside a form field's slot.

### What a nested action CAN see

- Through `MountedAction::fromRequest()` in its handler: the state of any action in its chain that has a key, raw (cut to that action's declared top-level fields) or validated with that action's schema rules.
- Through `$parentAction` and `$mountedActions` in its modal's closures: the same chain's raw state, the parents resolved from the page's own schema.
- Write back, from its handler only, into a parent's open modal, through `fillData()`, into that parent's declared fields.

### What it CANNOT see

- A modal it is not drawn inside, including one opened beside it through a click-through modal; a page form; a table's selection.
- A parent with no `key()`, on either path.
- A top-level key the parent does not declare, and the parent's request level `ownRules()`.
- The parent's record: a `MountedAction` carries no record, as no Oriel form closure's `$record` is the parent's.
- Arguments: Oriel actions carry none, so there is no `getArguments()`.
- Validated parent data inside the nested modal's closures: a reactive pass is not where a parent is judged, so `getValidatedData()` there is refused by name, and v5's "validate in `mountUsing()` so the errors show before the modal opens" is FILED below. The request path validates before any write.
- A write from a closure: the scope path's `$set` still reaches only the nested modal's own fields, and `fillData()` exists only on the request path.
- Anything on a GET dispatch.

### Trust

Parent state is the reader's own typed input, the same trust as any form body, so the two paths grant nothing by carrying it. What keeps it from becoming more than that: the server never takes a schema from the client (the handler names the parent, the page resolves the scope path's parents from its own walk); raw state is cut to declared fields; validated state passes the parent's own rules; the write back is a client fill the parent validates again at its own submit. Both paths are existing CSRF-bearing POSTs (the nested action's submit or click, the page's re-evaluation twin); neither adds a route. The request path does not judge the parent's visibility, because the handler's route is the application's own and authorizes as it authorizes any request; the scope path inherits ADR-0102's gate, which asks the nested action and every component around it, its parents included.

## What was built

**Core.** `Oriel\Oriel\Actions\MountedAction` (`fromRequest()`, `getKey()`, `getAction()`, `getRawData()`, `getValidatedData()`, `fillData()`), over a transient `Form` the action lends its fields to (`modalSchemaForm()`), so the parent's rules are the ones its own submit composes. `Effect::fillModal()`, sent by `fillData()`. The page's re-evaluation resolves a nested modal's chain from its own walk (`Page::mountedChain()`, `Page::REACTIVE_PARENTS_KEY`), and `ReactiveContext` carries it into the bag as `$parentAction` and `$mountedActions`; a closure asking for either, by name or typed `MountedAction`, wires its modal and flags it `readsParent`. A parent with no key is refused at build when a nested modal reads it.

**The open pass (D5).** A re-evaluation answers each field with its posted value, and the fill that seeds a pass replaces a closure default with that value before the pass looks, so a default drawn from the parents would never reach a field the form already holds. Only the renderer knows which fields still hold what it seeded at first paint (a toggle's null default is seeded `false`), so until a nested modal's first answer lands, every pass it sends names them under `opening` (`Page::REACTIVE_OPENING_KEY`), never a prefilled one, since a prefill is data; the server takes the parent-reading closure defaults of exactly those fields before the fill and writes each one's parent-drawn value back as a `$set` is. The first build missed the whole problem: the unit layer posted a null the fill skipped, and the live browser run showed the prefix stuck at its parentless first paint. Its value-guessing successor fell to the review (below).

**Renderer.** Each open modal provides a link pointing at the modal its opener was drawn inside, so the chain follows the opener and never the stack. `_oriel_parents` rides a nested action's POST click and a nested modal's POST submit, never a GET; the re-evaluation carries it as `parents`. Failures keyed `_oriel_parents.{i}.{field}` are handed to the i-th keyed link's form; the summary stays with the nested form's notice. The fill effect fills the open modal with its key in the chain the last request carried.

**Playground.** `/oriel-parent-data`: "Suggest a code" opens with a prefix drawn from the parent's title and fills the parent's code back; "Save as draft" validates the parent before writing a task and paints a failure on the parent's title.

## Found in passing

- **A modal's footer action could submit its parent form, pre-existing.** An action's button had no `type`, and a modal's footer renders inside its form, so the button was a submit button of the parent. Measured in Chromium under a mutant restoring the old markup: an action whose click opens a nested modal (or navigates by `url()`) also submitted the parent form; one whose click starts a POST visit did not, because the microtask checkpoint after the click listener lets its `processing` state disable the button before the activation behaviour runs. happy-dom, with no such checkpoint, submitted in both cases, which is how the unit layer first showed it. No test had ever clicked one inside a form modal. Actions are `type="button"`, and the browser test pins that opening the nested modal posts nothing to the parent's route.
- **A reactive modal dropped every answer after a failed visit, pre-existing since ADR-0102.** The answer was read in `onSuccess`, and under `preserveErrors` Inertia keeps errors an earlier visit left and then calls `onError` (`@inertiajs/core` `dist/index.js:2482-2486`, `:2759`), so after any validation failure on the page, the modal's own included, every re-evaluation answer was discarded. Found in the rule 6 live pass. It is read in `onBeforeUpdate`, as a page form's already was.
- **A closure default resolving to null ships `"default": null`**, against canonical minimisation, on every field (`TextInput::make('x')->default(fn () => null)`). Pre-existing, filed.
- **A default repeater row reaches `itemLabel()` as an empty map**, where v5 fills the row's field keys with their defaults, so `$state['label']` raises "Undefined array key" on every default row. The repeater docs example did exactly that; the example is fixed and the core difference is filed.

## Rider outcomes (Part 0b)

- **The axe verifier's floor.** The brief asked for a 200-scan floor; one already existed (`bin/verify-axe-exceptions.php`) and was exactly what let the 240-scan partial ledger through, so the rider built what ADR-0112 filed instead: every browser test file that scans must have left a scan, attributed through the class each test marker now names, or the verifier refuses the run as lost evidence. The loss had a mechanism, found and fixed: every Pest process booted `tests/Pest.php`, which deleted the ledger, so a Feature run started beside the browser suite erased it mid-run; the ledger now starts on the first browser test of a process. Recorded as the ADR-0009 amendment below.
- **Closure counts.** ADR-0112 D5 carried to `minItems()`, `maxItems()` and `defaultItems()`: a contradiction a closure decides is no longer refused at build. The verdict's premise that validation already enforced such a count was false at source: `derivedShapeRules()` compiled `min:`/`max:` only for literal ints, so a closure count was never enforced, and a closure `maxItems()` did not cap the rows compiled. Both now evaluate through `getMinItems()` and `getMaxItems()`, v5's names. Recorded as an ADR-0112 amendment.
- **Foreign-key-named fields.** A declared item field named after the relation's foreign key is refused where the relation is first resolved and at build once the form names its record or model. The same silent drop applied to the related record's key and a morph type, so the refusal covers all three (an extension of the verdict, reported). The row strip it replaced became unreachable and is removed. Recorded as an ADR-0112 amendment.
- **The docs snippet check serializing what it builds: carried NAMED**, with a measurement. Serializing every executable snippet: 404 serialize, 73 refuse, nearly all for missing context (no data source, no record, no model, no reactive page), one a documented "throws" example, and one a real defect (the `itemLabel()` example above). The rider's real cost is classifying context refusals, so it is re-sized S-M.

## Adversarial review

Three Opus rounds probed the transport by execution, each told to refute and to confirm every finding with a probe it then deleted. Every finding below was re-run by hand, red first, before it was fixed.

**Round one: eight findings, one high.** None let a client reach a schema, a parent or a field it could not already reach, and validated data matched the parent's own FormRequest on the same body.

- **F1 (high, introduced this session).** A nested live modal that reads no parent 500'd on every re-evaluation under an unkeyed parent: the chain asked every ancestor for a key. A modal reading no parent now gets no chain.
- **F2.** A nested modal submitted as a GET sent its parents' state, which a GET puts in the URL. It sends none; its re-evaluation, always a POST, still carries the chain.
- **F3 (pre-existing, sharpened here).** A nested modal lost the region its parent was opened from, since the host sits outside every region, so its re-evaluation named the wrong scope. It keeps its parent's.
- **F4.** The fill effect filled every open modal with its key, including one opened beside the chain with the same key (a row action opened for two rows). It fills the one in the chain the last request carried, through links kept raw so the deep-reactive stack's proxied copy still matches (the first version of this fix missed that, and the browser run caught it).
- **F5.** Whether the open pass adopted a parent-drawn default depended on the application's `ConvertEmptyStringsToNull` and on an empty list, and it overwrote a prefilled value.
- **F6.** A parameter typed `MountedAction` under another name crashed in the container at first paint. It is handed the nearest parent.
- **F7.** The ADR claimed no undeclared key reaches the handler, while a declared field's value passes as posted, rows included; the demo 500'd on a title posted as an array. The claim is narrowed to top-level names and the demo checks its type.
- **F8.** Every read rebuilt the parent's form; its field names are computed once per `MountedAction`.

**Round two: three defects the round-one fixes introduced.**

- **N1 (from F1).** `modalReadsParent()` walked the subtree, which stops short of item templates, while the parent is handed through the reactive walk, so a nested modal whose only reader sat in a repeater item got no chain. It walks the reactive tree.
- **N2 (from F4).** The chain was noted in `bodyFrom()`, which a Precognition validate also runs, so a nested modal's own validation re-noted a shorter chain and a fill aimed at that modal was dropped. It is noted where a submit or an action visit leaves.
- **N3 (from F5).** An open pass that never answered left its prefill keep set, so a later pass's write to a prefilled field was skipped.
- Also: `blank()` read whitespace as untouched.

**Round three: five findings, one introduced by round two.**

- **The open pass guessed "untouched" from values, and only the renderer knows its own seeds.** A toggle's null default is seeded `false`, so its parent-drawn value never landed, and an open pass interrupted by a keystroke (a later sync visit cancels it) lost the parent-drawn default for good. The renderer now names the untouched fields under `opening` until an answer lands, and the server writes into exactly those, on the open pass or a named one. The value comparisons, N3's client-side keep and the whitespace question all go with it.
- **Readers the page never hands their parents read null in silence**: a field in a modal's content slot, which is never re-evaluated, and an action in a form field's slot inside a modal, which no page walk reaches. Both are refused by name at build.
- **From N2's fix: a page form's save cleared a pending chain.** It carries none, so it notes none.

**The mutation pass, run after round three, found six more gaps, all pinned** (see Verification). One of them was dead code rather than a missing test: the fill's drawn-fields check, since a key written onto the form proxy never reaches its data. It is removed.

## Divergences from v5

- Parent state rides requests: a handler names the parent it reads, and the page resolves a nested modal's parents from its own schema.
- Raw data is cut to the parent's declared top-level fields; v5 returns the whole mounted state.
- `getValidatedData()` is offered on the request path only; v5's "validate in `mountUsing()`" is filed.
- A failure is reported under the parent's place in the chain and painted on the parent's fields; the nested form shows one summary.
- No `getArguments()`: Oriel actions carry no arguments.

## Filed, with sizes

- **Validating a parent as its nested modal opens (S-M).** The row's residue: a declaration that the nested action needs a valid parent, the open pass validating it, and the renderer declining to open on an answer carrying parent errors.
- **Editor content fakers (S-M), carried NAMED a third time**, with the contract derived at the clone this session. v5.9.0 adds `FakerProvider` (`filamentRichContent()`, `filamentMarkdown()`), an abstract `ContentFaker` (96 lines), `RichContentFaker` (968, macroable, a TipTap document with `toArray()`, `toValue()`, `toHtml()` unsanitized and `toRenderedHtml()` through the renderer) and `MarkdownFaker` (242, `toString()`), with no request, Livewire or HTTP import in any of the four. None generates hostile content: links default to `$faker->url()` or the attribute's protocols, images to picsum. Oriel's port would read the RichEditor field (its merge tags; there is no attribute object), emit the HTML string the editor stores plus a rendered companion through `RichContentRenderer`, and refuse the members built on concepts Oriel lacks (custom blocks, mentions, text colours, grid, details, raw node escape hatches). Its D1 is the sanitizer posture: v5 parity generates only well-formed content and exercises no belt, and an Oriel extension could add an opt-in hostile generator so faked content reaches the belts. `fakerphp/faker` would enter `require-dev`.
- **The docs snippet check serializing what it builds (S-M)**, above.
- **Canonical null defaults (XS)** and **default repeater rows without their keys (S)**, above.

## Verification

- Core: 4,416 tests (4,374 at session start), PHPStan level 9 clean, Pint clean. Renderer: 2,025 passing and 1 skipped (2,003), typecheck clean, lint at its two pre-existing warnings, all three build guards. Playground: 605 (596), Pint, Prettier, PHPStan, vue-tsc and ESLint clean.
- Browser suite, whole, both modes, at the final heads: 889 passing and 6 skipped of 895 in each (882 of 888 at the baseline); the axe verifier, with the new evidence check active, found its 7 documented exceptions all still matching over 419 scans in each mode.
- Mutation, each file restored from a byte backup and checked clean against git: the riders' 15 (the verifier's evidence check and the script itself, the ledger's once-per-process start and the bootstrap reset, the three count deferrals, closure evaluation in the rules, both row-walk caps, the key-named refusal and each reserved name, the build-time resolve and the record path), all killed once the one survivor (the row walk's cap in `untrustedValues()`, unpinned for a plain cap as well) was pinned; member 1's 49 unit-layer mutants across core and renderer, 43 killed on the first pass, the six survivors pinned (five) or removed as dead code (one) and re-run killed; 4 browser mutants rebuilt through both bundles (the modal answer read on success, the button type, the click's chain body, the server's open-pass defaults), all killed, each renderer mutant's served chunk hash differing from the base and equal to it once restored. The button-type mutant first survived against a POST footer action, which is how its real reach was measured (Found in passing).
- Rule 6, twice, the second on the final heads: on `https://oriel-playground.test/oriel-parent-data`, a draft with an empty title returned 200 with `X-XSRF-TOKEN` sent and painted "The title field is required." on the parent's title; a valid draft wrote one task; opening "Suggest a code" sent the re-evaluation with `parents` and `opening: ["prefix"]` and drew the prefix from the parent's title; its submit carried `_oriel_parents` and the fill wrote the code into the still-open parent; no request went to the parent's own route. Tokenless off-browser POSTs to the draft, code and re-evaluation routes each got 419. The task was deleted and the table read back identical to the baseline (17 rows, no draft, the same highest id).
- Visual, light and dark at 1280 and 390: the parent's painted error, the nested modal stacked over it, the filled code; no page overflow at 390.
- Fixtures: one addition, byte-identical to the builder's output; none moved; the protocol schema untouched.

## Consequences

- **Wire, additive.** One node prop, `readsParent` (true only) on an action whose modal reads its parents, with one fixture generated from the builder's own output: `fixtures/nodes/action-modal-reads-parent.json`. No existing fixture moved. Three request-side members: `_oriel_parents` on a nested action's POST body, and `parents` and `opening` inside `_oriel_reactive`. One effect type, `fill-modal` (`target`, `values`). Effects and request bodies carry no fixtures.
- **Public surface.** `MountedAction` and its six methods; `Page::REACTIVE_PARENTS_KEY` and `Page::REACTIVE_OPENING_KEY`, public constants on a class applications extend, named so no playground subclass collides (the ADR-0102 lesson); the internal `Effect::fillModal()`, `Action::modalSchemaForm()`, `Action::requireParentScopeKey()` and `Action::modalReadsParent()`.
- **Translations.** `actions.parent_needs_attention` and `actions.parent_chain_malformed`.
- **Behaviour changed for every application.** An action's button is `type="button"`, so a footer action that opens a modal or navigates no longer also submits the form modal it sits in, and a reactive modal applies its answers after a failed visit.

## Amendment 2026-09-28: the filed items, closed

The three items filed above with sizes were built the next session. Validating a parent as its nested modal opens is ADR-0114; it grew from S-M to M on the maintainer's election of v5's exact feel, and a nested modal without a form remains, sized S. The editor content fakers are ADR-0115, with D1 elected Both. The docs snippet check now serializes what it builds (ADR-0009 amendment of 2026-09-28); it found no docs defect beyond the `itemLabel()` example fixed here. ADR-0114's review also found that `fillData()`, which this record's contract said existed only on the request path, was never refused on the scope path; it is now.
