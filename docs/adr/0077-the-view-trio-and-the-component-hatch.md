# ADR-0077: The View trio's second belt, and the component hatch

Date: 2026-09-07
Status: accepted

The ninth election's item 3, and the loop's FIRST DESIGN SESSION. No implementation: the deliverable is a decision, and the decision is that the `View` trio closes permanently while the mechanism that makes that closure cheap becomes real work with a size.

ADR-0072 D1a left one question deliberately open: *"Reaching this needs a SECOND belt, a wider allow-list for author-authored server templates. That is a new markup sink against a standing security instrument, so it is a design decision with its own checkpoint rather than a port. **The belt design IS the work, and it is unsized.**"* This record answers it. The answer is that the second belt should not be built, and the reason is not that it is hard — it is that it is aimed at the wrong problem, which four measurements and one consumer inventory establish.

## The end state

**The trio is REFUSED PERMANENTLY**, and its rows' reasons are upgraded from a deferred sizing to a doctrinal closure. **The component hatch is SIZED FOR ELECTION at M** as the sanctioned answer, with one new `oriel-only` row for the capability that was never inventoried.

## Part 0 — the ground

Baseline: all three repos clean at `origin/main`; the maintainer pushed item 2's six commits before this session opened, so no exception was owed. Filament v5 re-confirmed current stable at **v5.7.8** by tag listing rather than inheritance, fresh clone at `c75e0a9`.

**The named Dependabot debt, and the gate's truth table with its live rows marked.** A Dependabot event DID run since item 2 (`npm_and_yarn in / for @tiptap/core`, renderer, 13:22:26Z, success at `c8bcafc`), but it is the Dependabot UPDATER job on the `dynamic` event, which never reaches a checkout gate — so it is not the row the debt asks about. The maintainer **set the secret in both stores on both repos** after item 2 landed (renderer Dependabot 13:32:09Z and Actions 13:32:47Z; playground 13:32:18Z and 13:32:53Z), which is the owed action, done. The consequence, stated because it changes what the belt covers:

| Context | `SIBLING_TOKEN` | Branch taken | Live? |
| --- | --- | --- | --- |
| `push` | present | full lane | **LIVE, green** at each repo's HEAD |
| Dependabot PR, secret in the Dependabot store | present | **full lane** | **LIVE and CONFIRMED on the RENDERER** (2026-09-09); still unobserved on the playground |
| Dependabot PR, store empty | absent | renderer: reduced lane, no error (the `dependabot[bot]` login arm of `ci.yml:110`); playground: **hard fail**, no reduced lane exists | was live, is now unreachable |
| fork PR | absent | renderer reduced lane; playground job **skipped** at `head.repo.fork` | not exercised |
| `push` or ordinary PR with a lapsed PAT | absent | hard error, `exit 1` | armed, not fired |

So the debt is **partly discharged and partly still owed**: the secret is in place, and the first live Dependabot `pull_request` row is still unobserved. Verifying it needs an outbound `@dependabot rebase`, which a session does not post.

**AMENDMENT 2026-09-09 (the tenth election, Part 0b): the row is HALF observed, and the half that is observed is a PASS.** On the renderer, PR #4 (`postcss`) re-ran under run `34076438205` and its log carries `Secret source: Dependabot` followed by a successful sibling checkout and the **full** lane — `tests/fixture-rendering.test.ts` (125 tests) executed, and that file is one of the three the reduced lane excludes, so the full/reduced distinction is what proves which branch was taken rather than a green tick. **The Dependabot secrets store fix works.** The playground's half stays unobserved and its three PRs (#3, #4, #6) are all still red, but the reds are STALE rather than falsifying: both Dependabot secrets were created at `2026-09-07T13:32` (renderer `:09`, playground `:18`), and the playground's most recent Dependabot `pull_request` run is `34115220626` at `11:10:14Z` — two hours and twenty-two minutes BEFORE the secret existed. Its failure is the expected pre-fix one, `fatal: repository 'https://github.com/orielphp/oriel/' not found` three times over, under a log line that also reads `Secret source: Dependabot`, which is the tell that the context was right and the store was empty at the time. Renderer PR #3 (`brace-expansion`) is red on a merge conflict (`mergeable: CONFLICTING`) and is not a lane row at all. Read-only throughout; no `@dependabot rebase` was posted, so completing the playground's half still waits on the maintainer or on the next Dependabot event there. One thing the secret-set changes that the workflows do not say: with the Dependabot store populated, the renderer's reduced lane is no longer reachable from the Dependabot context at all, so its only remaining consumer is a fork PR.

## The consumer, read read-only

the consumer at `consumer-commit` on `feature/feature-agent-bot`. **The read-only invariant held from this session's side and the repo moved anyway**, which is recorded rather than smoothed: `git status --porcelain` went 17 to 10 and HEAD advanced to `consumer-commit` during the session. Four commits landed, all authored and committed by the maintainer (`pktharindu@outlook.com`) on the AI-assistant/feature feature, all plain `commit:` entries in the reflog. A concurrent session of the maintainer's own, not this one; every command this session ran against the consumer was a read. Reporting "17 at start and 17 at end" would have been false, and reporting the difference as a violation would have been worse.

**the consumer never used Filament, so the trio has ZERO direct migration cases.** This was verified with a positive control rather than inferred: `rg -i filament composer.json composer.lock` returns nothing where the same command finds `laravel/framework`. Every hit for the four shapes the brief named is a false positive that reading the file disambiguates — `View::make(` is Laravel's own facade rendering Blade, `ViewEntry` is the consumer's own `TrialConsumer\Modules\Entries\View\Manager\ViewEntry`, and all eight `protected $view` sites are test fixtures.

**What the consumer actually puts in the views the trio would carry, categorised.** Across 1,174 Blade files, and with **zero Livewire and zero Alpine app-wide**:

- **(A) pure display**, roughly 5-8% of the sampled surface. `resources/views/field/listtable/header.blade.php:1-3`, `fields/date.blade.php`, `html/field/form/content.blade.php:7-11`. Survives a sanitizer essentially unchanged.
- **(B) styled display**, the largest non-interactive bucket. `dashboard/widgets/new-users.blade.php:19-21` and `user-activity.blade.php:19-24` carry a server-computed inline `style="color: …"` from `stat_change_colour()`; `components/order/pdf-link.blade.php:3` and `feature-restricted-alert.blade.php:1-3` depend on icon-font classes; `content-block/blocks/standard.blade.php:1-2` is `{!! $block->content(…) !!}`.
- **(C) interactive**, the dominant bucket by file-touch and structural rather than incidental. **253 of 1,174 files (21.6%) contain a kebab-case custom-element tag**, and in the two subsystems that matter most the rate is far higher: **all 52 of `resources/views/partials/list-actions/*.blade.php` wrap a registered Vue component** (`<list-action>`, `<assign-judges>`, `<reviewer>`, `<grant-status-selector>`), with exactly one exception (`simple-link.blade.php`); every non-trivial file in `resources/views/html/field/form/` embeds one (`<field-label>`, `<localised-datepicker>`, `<file-upload-field-wrapper>`). `components/dashboards/embeddable.blade.php:1-16` is inline `<style>` plus a custom element plus `<script type="module">`.
- **(D) data-bound/composite**, pervasive and overlapping (C). `field/listtable/row.blade.php:1-9` dispatches per field type at render time — structurally Oriel's own column system.

**The finding that decides this record.** the consumer's admin surface is architecturally *a Blade file whose body is `@js()`-serialized props for a named Vue tag*. Roughly **10-20%** of it would survive a sanitizing allow-list, generously, and every subsystem the design was supposed to serve keeps its load-bearing content in (C)/(D). The View trio's real migration target was never "arbitrary admin HTML". It is a component-registration mechanism, which is the hatch the `rejected` *Custom Blade/view escape hatch* row already points at.

## Filament v5, re-verified at v5.7.8

ADR-0072's counts **hold**. `View::make(`/`ViewEntry::make(` return **zero** hits in `packages/*/src`, against a positive control confirming the pattern finds real matches. One correction to the prior record's phrasing: `packages/*/tests` **does not exist**; the monorepo's tests live at root `/tests`, where the 8 real hits are (`tests/src/Schemas/Components/ViewTest.php`, `tests/src/Infolists/Components/ViewEntryTest.php`, `tests/src/Tables/Columns/Layout/LayoutComponentTest.php:202`).

The classes are as thin as recorded: `packages/schemas/src/Components/View.php` is a constructor and a `make()`; `packages/infolists/src/Components/ViewEntry.php` is literally `class ViewEntry extends Entry {}`; all three render through `ViewComponent::renderView()` at `packages/support/src/Components/ViewComponent.php:223`.

**Every real template v5 points the trio at is plain, static, non-reactive Blade** — zero `wire:`, `x-data`, `@livewire`, `<script>` or `style=`, with interpolation limited to `viewData()` scalars, `$getState()`, `$getRecord()` and `$get()`. That covers the shipped example app (`docs-assets/.../analytics-stat.blade.php:1`), all three test templates, and the documented collapsible-row example (`packages/tables/docs/05-layout.md:452-465`). **What v5 itself does with the escape hatch is category (A) with static utility classes.**

Two corrections this re-verification produced. The injected scope is **larger than a curated closure list**: `ComponentManager::extractPublicMethods()` (`packages/support/src/Components/ComponentManager.php:135-175`) reflects every public method into the Blade scope, and its fluent-setter guard is **namespace-gated** to `Filament\` (`:144-146`), so a third-party subclass gets its setters exposed too — which appears to contradict `packages/infolists/docs/09-custom-entries.md:30`. And the prior record's "4 `wire:` hits in `index.blade.php`" control **reproduces exactly** (`packages/tables/resources/views/components/column-manager/index.blade.php:38-40,68`), but the honest framing is comparative rather than absolute, since `packages/tables/resources/views/index.blade.php` alone carries 62.

**v5 has no name-to-class registration seam for the View family.** Searched for `register\w*[Cc]omponent`, `Blade::component(`, `Blade::componentNamespace`: the only hits are Panel Livewire discovery (`HasComponents.php:575`) and CLI scaffolding (`CliManager.php:17,33`), neither with a runtime rendering role. The one genuine name-to-callable registry, `FilamentView::registerRenderHook()` (`ViewManager.php:31-44,74-110`, whose result is `(string)`-coerced and wrapped in an unescaped `HtmlString`), is page-chrome injection and does not attach to the trio. **So the shape this record elects has no v5 counterpart to be measured against, and rule 1's naming tiebreaker does not bind.**

## The four shapes, priced

The threat model is quoted rather than paraphrased, because every trust story below turns on it (`../security-audit.md:19-35`): *"The attacker is the reader… an authenticated user of an Oriel-consuming application"*; *"The author is trusted by design… The schema tree is author-controlled server-side PHP… they never cross the wire inbound"*; *"The trust boundary is the wire… Everything crossing the wire inbound is a claim."* The session brief's compression of this is CONFIRMED on all three counts.

### (a) Permanent refusal on doctrine

**Trust story:** nothing new is protected, because nothing new is admitted. The wire keeps its two belted `html` writers and gains no third.

**Consumer fraction served:** zero directly, and that overstates the cost. The trial consumer cases with no *trio* answer each have an *existing* answer: the embeddable dashboard is a registered component; `{!! $block->content() !!}` is admin-stored markup, which is exactly `TextEntry::html()`'s belted path; the dashboard stat colours are `color()`/`badge()`; the icon-font classes are `IconColumn` over the ADR-0024 lucide registry.

**Cost:** the rows close, and a reader looking for "how do I render my own thing" finds a refusal with no signpost unless (c) is named beside it.

### (b) The sanitized-fragment node — a second, wider belt

**Trust story, and it collapses under its own threat model.** The belt would protect the reader from *the author's own template*. But the author is trusted by design and already writes the PHP that produces the page; a belt against a party who holds code execution on the server protects nothing on the axis it is aimed at. Its only real coverage is the case where a trusted author's template splices *reader* data unescaped — and Blade's `{{ }}` already escapes, so the residue is "the author wrote `{!! !!}` around reader data", an app-side bug in app-side code that the application owns.

**Consumer fraction served, MEASURED rather than argued** (probes 1, 2 and 4 below): the shipped belt leaves **0 of 12** author-markup cases intact and strips `class` entirely from **8 of 8** cases that carried it. A belt widened until the consumer's real shapes survive reaches **4 of 7**, and cannot reach `data-*`, `aria-*` beyond individually named attributes, or Alpine's `x-*`/`@click` **at any width**, because `HtmlSanitizerConfig` names attributes literally with no prefix wildcard. Against the consumer's inventory that is the ~10-20% bucket, missing the load-bearing half of every subsystem.

**And what it still lets through**, measured with a per-mechanism predicate after a first predicate proved vacuous: `style="position:fixed;inset:0;z-index:9999"` (a full-page overlay), `style="background:url(//evil/t.png)"` (exfiltration by request), and `class="hidden fixed inset-0"` (the host's own compiled utilities) all **survive** the wide belt. Those are precisely the two risks ADR-0057 D5 names as belt 2's reason to exist and as v5's documented accepted risk.

**Cost:** a new final sibling class (the belt is deliberately unparameterised — `RichContentRenderer.php:67-69`: *"THERE IS NO AUTHOR-FACING CONFIGURATION… the only interesting thing a setter could do is turn it off"*), plus the thing the codebase has never had: an allow-list an application configures, because Oriel cannot know the elements and attributes an app's own markup uses. That is a per-app-configurable security boundary, which is the exact thing that docblock refuses. **M or more, for the smallest fraction of the four.**

### (c) The registered-component seam — ELECTED

**Trust story: there is no new sink, because no markup crosses.** The wire carries `{type, props, children, slots}`, which is data. The app's own build owns the rendering, and the app trusts its own code — the same trust class the author already has. Probe 6 confirms the security property directly: **markup passed in a prop renders as text, not markup**, and wire props the component does not declare are dropped before they can fall through as DOM attributes (ADR-0002, `OrielNodeRenderer.ts:79-90`).

**Consumer fraction served: the load-bearing majority.** This is the consumer's own architecture, not an approximation of it.

**What already ships, verified end-to-end rather than read.** Client half: `createRegistry`/`createDefaultRegistry` with the caller's map spread last so any key overrides a core type (`registry.ts:156-197,333`), the documented `acme:` vendor namespace (`../09-extending.md:7,11,44`), per-entry `fieldDefault` and `ownsSubtreeState` (`registry.ts:70-81`), and a dev-visible/prod-silent unknown-type fallback (`OrielNodeRenderer.ts:62-77`). Server half: `Component::type()` is `abstract` with **no whitelist** and serialization does `['type' => $this->type()]` with zero validation (`Component.php:562,723`).

**The gap, and it is the reason this is work rather than a signpost.** `docs/09-extending.md` is 132 lines covering the Vue side and custom *fields*, and **never shows an application how to write the PHP half**. The only mentions of the mechanism anywhere in `docs/` are three analytical documents citing it while rejecting an unrelated row.

### (d) Generated-markup props, case by case

**Trust story:** identical to (a) — each new prop is server-generated by a trusted tool, as `CodeEntry` is (*"It is never an author-supplied passthrough. Nothing on `CodeEntry` accepts markup"*, ADR-0053:46).

**Cost:** this is the status quo under its honest name. It resolves nothing, and leaves ADR-0072's "the belt design IS the work, and it is unsized" standing for a tenth election to re-read.

## The decisions

**D1 — the trio closes PERMANENTLY, and the component hatch becomes real work.** Elected over permanent-refusal-plus-a-signpost, over building the second belt, and over the case-by-case status quo. The maintainer's election, verbatim: **"Close it, and invest in the component hatch as real work."** The rows move from a deferred sizing to a doctrinal closure, and the hatch stops being something an application reverse-engineers from Oriel's own source.

**D2 — all three measured documentation defects are corrected this session.** Elected as recommended. The defects are named in the next section.

**D3 — BOTH shapes ship: a generic holder and a narrow abstract base.** Elected **against this session's recommendation of the holder alone**, and the override is recorded because it is what moves the size. The holder serves one-offs (`Custom::make('acme:stat-card')->prop(…)`, type as an argument, no subclassing, so `Component`'s 32 methods and 6 traits stay internal); the base serves node types that earn typed fluent setters (`final class StatCard extends CustomComponent`), which is the Filament authoring idiom. Two contracts to document and keep stable rather than one.

**D4 — the silent production hole is IN SCOPE, as a reader-visible notice in the ADR-0074 family.** Elected as recommended. In production an unregistered type renders `null` with only a `console.warn` (`OrielNodeRenderer.ts:71-76`, `isDev()` at `protocol.ts:39-41`), so a node whose registration is missing or misspelled **disappears**. That is ADR-0074's own motivating shape — *"Pressing 'Save order' returned 422 and the page drew nothing"* — and ADR-0074's instrument does **not** reach it: that notice is scoped to validation error keys against rendered field names, a disjoint failure class (zero hits for "cannot render"/"unsupported node"/"unknown node" in `0074`). Putting the hatch on the sanctioned path without this would sanction a silent failure.

**D5 — the seam gets ONE new `oriel-only` row.** Elected as recommended. It has never been inventoried: the *Custom Blade/view escape hatch* row cites it as its own reason for being `rejected`, so an Oriel capability was countable only as somebody else's rejection reason. This is the same blind spot the 2026-08-17 coverage sweep found when it added 46 rows. New row rather than status change for the reason the last four `oriel-only` rows used, verified here rather than inherited: **v5 has no counterpart to move.**

## Interplay, failure modes, and the size

**Interplay is clean by construction.** Every container renders children through the one `OrielNodeRenderer` — regions, repeaters, sections, forms, modals, tables, infolists, flex, grid context, rule-builder rows and table filter schemas — so a custom type works anywhere a core type works, including inside a deferred region (ADR-0070) and inside a repeater item, where `OrielRepeater.vue:130` resolves a host-registered `fieldDefault` at depth.

**Failure modes, enumerated.** (1) An unregistered or misspelled type is silent in production — D4's subject. (2) A prop renamed server-side is dropped silently, because undeclared props are filtered. (3) The `acme:` namespace is a convention, not an enforcement: registering `text` replaces the core component, which `../09-extending.md:44` documents as intended. (4) Nothing renders without the application's own bundle, which is the substrate wall the consumer audit recorded.

**SIZE: M**, and it arrived there from S by the maintainer's own two elections rather than by measurement drift. Members: the PHP authoring guide (XS, prose against a verified snippet), the generic holder (XS-S, one final class), the narrow abstract base (S, a subclassing contract Oriel must then keep stable), and the unrenderable-node notice (S, renderer-side, protocol-free).

**FALSIFIER: M holds while an app-owned node is a DISPLAY node.** It is L if an app-owned node must participate in form state, because a custom *field* needs a second contract end-to-end — the `fieldDefault` and `ownsSubtreeState` registration story documented and tested at depth, plus a PHP-side field base carrying `name`, the ADR-0027 leaf contract and the ADR-0073 rules-composition seam. That is a field-authoring ADR, not a member of this one.

## The probes, all reverted

Five probes ran; every one was reverted and all three trees are clean. Two of them falsified a claim this record was about to make, which is why they were run.

1. **The shipped belt against author markup** (PHP, scratchpad). 12 representative shapes: **0 intact**, 8 of 8 class-carriers stripped of `class`, SVG and custom elements erased to empty string. Confirms and quantifies ADR-0072 D1a.
2. **A wide author belt** — and its first predicate was **vacuous**, testing for `script`/`iframe` rather than for each payload's own mechanism, which scored three attacks as blocked that plainly survived. Re-run per-mechanism: 4 of 7 attacks blocked, with the fixed overlay, the background-URL exfiltration and the host utility classes surviving.
3. **SVG and custom elements under the belt.** This one **falsified a claim this record nearly shipped**. A first run concluded the sanitizer *structurally cannot* carry SVG; the real cause was the call shape, and with element-scoped `allowElement($el, $attrs)` SVG carries `class` and `d` and a custom element carries every attribute named. What genuinely does not survive is camelCase: `viewBox` is lowercased to `viewbox`.
4. **`viewbox` in a real browser** (agent-browser, `innerHTML`, the path `v-html` takes). The near-claim that a lowercased `viewbox` breaks the icon is **false**: the HTML fragment parser's foreign-content fixup restores it, and the probe reads `viewBox` present with `baseVal` `0 0 24 24`. The corrected wide-belt figure of 4 of 7 is the one this record carries.
5. **An application-owned node, end to end.** PHP: a `StatCard extends Component` returning `'acme:stat-card'` serialises through `Envelope::make()` **today, with no Oriel change**. Renderer (four Vitest assertions, all passing): the node renders from the wire; an undeclared `onclick` prop is dropped before reaching the DOM; an unregistered type falls back with the component absent (the positive control); and **markup passed in a prop renders as text, never markup**. A fifth assertion pair proved `docs/09-extending.md`'s field-default limit stale — a host-registered `fieldDefault` is returned by the registry and consulted at `OrielForm.vue:108`.

## Three documentation defects, measured and corrected

1. **`../parity-summary.md:27` still sized the Blade half at S.** ADR-0072 falsified that on 2026-08-27, and the *same document's* Tables/columns section already says so — one document making two incompatible claims about one size. Invisible to `ParitySummaryTest`, which checks counts and not prose.
2. **`../09-extending.md` stated a host cannot register a field default.** Falsified by probe 5; the registry accepts one per entry and the form consults it.
3. **`../09-extending.md` never documented the PHP authoring half at all**, which is D1's work and is why the hatch was reachable only by reading core component source.

## Corrections to this session's own brief

Three, each found by following a citation rather than trusting it. **ADR-0052 has no decision named "registered-vs-exported"** — that phrase appears nowhere in `docs/`; D1's manifest-not-shell reasoning and D2's exported-and-mounted contract together are the source. **ADR-0074's orphan notice does not reach an unrenderable node**, which is what made D4 a new decision rather than a wiring question. And **`packages/*/tests` does not exist** in the v5 monorepo, so a prior record's "src versus tests" split was describing a directory layout that is not there.

## Filed, not built

- **The unrenderable-node reader contract** is elected here (D4) and specified, not implemented. The session that builds it decides one thing this record does not: whether the notice names the missing type to the reader, which is a developer's identifier appearing in an end user's page.
- **A field-authoring ADR**, if an app-owned node ever needs to participate in form state — the falsifier above.
- **v5's `extractPublicMethods()` namespace gate versus `09-custom-entries.md:30`.** An upstream doc/code discrepancy, observed by reading and not confirmed at runtime. Not Oriel's to fix; recorded so a later session does not re-derive it.

## Amendment 2026-09-08 (D4 executed: the unrenderable-node notice, and its one open question decided)

D4 elected the unrenderable-node notice and specified its shape. This is the session that built it. The other three members of the M sizing (the PHP authoring guide, the generic holder, the narrow abstract base) remain filed and not built.

**The open question this record left, quoted verbatim: "whether the notice names the missing type to the reader, which is a developer's identifier appearing in an end user's page." Decided: development names it, production does not.** Development keeps doing exactly what it has always done since ADR-0002, a visible `<div data-oriel-unknown-type>` naming the type. Production, which previously rendered `null`, now draws a notice that says something true and names nothing.

**The decision was cheaper than it looked, because the dev half had already shipped.** `OrielNodeRenderer.ts:105-123` (`~/Code/oriel-vue3/src/components/OrielNodeRenderer.ts`) branches on the existing `isDev()` (`protocol.ts:39-41`) rather than adding a new switch. The hole was only ever the production branch, which returned `null` before this session and now returns `h("div", { role: "alert", class: UNRENDERABLE_CLASS, "data-slot": "oriel-unrenderable-node" }, UNRENDERABLE_MESSAGE)`. Nothing in development changes; a notice is added in production.

**Why production names nothing.** A wire type is a developer's identifier, often an application's own namespace, and it belongs in a reader's page no more than a stack trace does. Nothing is lost for whoever is debugging: `console.warn` at `OrielNodeRenderer.ts:95` carries the type in BOTH modes, unconditionally, and `tests/tolerance.test.ts:68-72` (`~/Code/oriel-vue3`) asserts that directly rather than leaving it implied.

**A bound worth stating, because it limits what the decision is about.** The type is in the Inertia page payload either way, since the whole schema is serialized there. This is a decision about the RENDERED page, not about secrecy. Measured rather than assumed: on the Check page demo the only occurrence of `playground:deliberately-unregistered` is inside a script element, and `document.body.innerText` does not contain it.

**Shape.** `role="alert"` and the destructive box are the ADR-0074 family's own, on the same reasoning D6 there gave: this is the same class of failure said to the same reader, and a node can sit anywhere in the tree, so the notice has to announce wherever it lands (`OrielNodeRenderer.ts:113-121`).

**One forced asymmetry with its family, and it is documented in the source rather than left implicit** (`OrielNodeRenderer.ts:33-47`). The copy is hard-coded English where ADR-0074's orphan notice rides a translations key (`oriel::forms.orphan_errors`). The orphan notice can be translated because a Form node is always on the wire to carry the string. This notice fires precisely when a node's TYPE is unknown, so there is no component to have carried a translated string and no wire key that could hold one without the server predicting its own renderer's gaps. D4 scoped this member protocol-free for exactly that reason, and that scoping is what makes the asymmetry forced rather than an oversight. A consumer needing it localised registers a component for the type, which is the fix anyway.

**The renderer's production tolerance test is REWRITTEN, not added to.** `tests/tolerance.test.ts:38-64` used to assert "renders nothing and warns in production" (the code comment at `:39-41` says so explicitly), and that old assertion WAS the hole this record closes. It now asserts the notice exists, carries `role="alert"`, and that the type appears in neither `wrapper.text()`, `wrapper.html()`, nor `[data-oriel-unknown-type]`, alongside the `console.warn` control.

**The playground demo, and why the browser layer is not a nicety here.** `App\Schema\UnregisteredNode` (`~/Code/oriel-playground/app/Schema/UnregisteredNode.php`) is an application-owned node type (`playground:deliberately-unregistered`) whose Vue component is deliberately never registered, placed on the Check page (a diagnostics page). The playground serves a BUILT bundle, so `process.env.NODE_ENV` is `"production"` there, and `tests/Browser/OrielCheckTest.php:44-64` is the only layer that exercises the production branch end to end; the renderer's own unit tests reach it by stubbing the environment, which proves the branch and not the build. The dev fallback's ABSENCE is asserted alongside (`->assertMissing('[data-oriel-unknown-type]')`, `:56`), because without that control every other assertion in the test would pass just as happily on a development build. Both light and dark renders are axe-scanned (`OrielCheckTest.php:57,66-75`), since the notice uses the destructive palette the host tunes per mode.
