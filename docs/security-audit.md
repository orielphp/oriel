# Security audit

**Audit date:** 2026-08-17. **Scope:** `oriel` (core) and `oriel-vue3` (renderer), whole codebase. **Auditor posture:** adversarial, first whole-codebase pass.

This document is a standing instrument, not a one-time report. It is dated and correctable. A session that changes an inbound seam, a markup sink, a token format, or a security-relevant dependency updates the matching row here in the same session, the way a parity-moving change updates `filament-parity.md`.

## Methodology

Seven trust statements had accumulated across the ADRs (0011 D3, 0047's write guards, 0054's refuse-whole boundary, 0055's reorder posture, 0056 and 0057's two-belt sanitization, 0061's membership postures and boundary reversal, 0067's identity claims). Each was written by the session that shipped its feature, and each is sound in isolation. This audit consolidates them into one threat model and then probes the seams *between* them, which is the surface no single feature session owned.

Three rules governed what counts as a finding.

1. Every claimed vulnerability is proven with a reproduction or a failing test. A security finding asserted from reasoning alone is a hypothesis, and hypotheses in this codebase have a long record of dying on contact with the source.
2. Every negative claim (the shape "X cannot reach Y") was re-run directly, with the command observed to succeed. A subagent's report was never accepted as evidence for a negative.
3. Where a guard sits behind middleware that Laravel disables under the testing environment (CSRF is the archetype, per standing rule 6), in-process green is not evidence. Such a guard is marked as needing live verification, and the distinction is stated per finding rather than assumed.

One scout claim was retracted under rule 2. The report that the rich-editor edit-reload path is "untested by the sanitizer suite" is false. It examined only core's unit tests and missed the playground browser layer, where `tests/Browser/OrielRichEditorTest.php:311` asserts exactly that surface with a `window.__xss` sentinel and a positive control. The correction is recorded here because the audit's credibility rests on it.

## The threat model

### The attacker is the reader

The attacker is an authenticated user of an Oriel-consuming application who controls everything their client can send: forged request bodies, crafted query strings, replayed tokens, and hostile content they were legitimately allowed to store. They are not assumed to be a stranger. They are assumed to be inside the application, holding a valid session, sending things the user interface would never send.

### The author is trusted by design

The schema tree is author-controlled server-side PHP. An action's `url`, an effect's payload, a code entry's language, a column's declared key, a constraint's operator set, and a picker's scope closure are all written by the developer building the application, and they never cross the wire inbound. This is ADR-0018's trust class, and it is what makes server-driven UI tractable at all. An author who writes a scope-crossing query has opened that door themselves, and this document says so where it matters rather than treating author code as an attack surface.

### The trust boundary is the wire

Everything crossing the wire inbound is a **claim**. Everything travelling outbound is author-shaped. ADR-0054 states the rule the whole framework follows: "The tree on the wire is a claim, not an instruction."

### The one thing Oriel does not own

Oriel does not own the submit. ADR-0061 recorded this as a boundary reversal, the one place where Filament v5 can be stricter than Oriel: v5 re-checks a `Select`'s membership inside the same Livewire lifecycle that rendered the options, while an Oriel form posts to the application's own controller, which Oriel never invokes. So "the application's FormRequest owes this" is a real and complete answer wherever Oriel hands the contract over. The audit's job at those seams is to verify Oriel hands the contract over *correctly and visibly*, not to fault Oriel for declining to perform work it has no seam for. ADR-0055 and ADR-0067 generalise the same split: the package can say whether a claim is legitimate, and only the application can decide what to do about it.

### Inbound seams, enumerated

Eight families, all verified against source.

| Seam | The claim it accepts | What validates it | Posture |
| --- | --- | --- | --- |
| Table state | `sort`, `page`, `per_page`, `search`, `filter[...]` | `sortable()` whitelist; page clamped to the paginator's range; page size accepted only when it is a declared option (`CanPaginateRecords::resolvePageOption`) | Fall back to a safe default (ADR-0011 D3) |
| Query-builder rule tree | nested `type`, `operator`, `settings`, groups | `RuleTree::fromState()`: type must name an authored constraint, operator must be one that constraint offers, settings keys must match exactly, depth and leaf count bounded before recursion | **Refuse whole**, `InvalidRuleTree`, 422 |
| Reorder | `keys[]` | `CanReorderRecords::validateReorder()`: rejects empty, non-scalar, and duplicate keys, then `everyKeyIsInScope()` re-derives the reader's filtered query and requires every claimed key to be a member | **Refuse whole**, 422 |
| Selection envelope | `mode`, `records[]`, `deselected[]` | `ResolvesSelection::selectedKeys()` intersects against `matchingRecordKeys()`, re-derived server-side; `all` mode's exclude list can only shrink the fresh set; any non-`all` mode reads as the narrower `explicit` | Drop out-of-scope keys (narrowing only) |
| Inline cell edit | `column`, `value` | `HasEditableColumns::validateEdit()`: column must be declared editable, a select value must be in that column's row-scoped option set re-derived for this record, then the column's own rules | **Refuse whole**, 422 |
| Attach and associate | `recordId`, pivot fields | Identity resolved through `pickableQuery()`, the same closure that narrows the picker; pivot fields narrowed to declared columns by the author's FormRequest | Drop unresolvable ids (narrowing only) |
| Detach and dissociate | route-bound child or pivot key | Resolved through the parent's own relation before any delete or update, so a key belonging to another parent reaches nothing | Affect zero rows |
| Upload token | opaque token string | `Upload::verify()` decrypts via `Crypt` (authenticated encryption), checks the bound field name, checks expiry; `claim()` re-verifies as a second gate | **Refuse whole**, 422 |
| Reactive state | `_oriel_reactive[state]`, `[updated]` | Route pairing: `PageRoutes` applies every registrar method to both the page GET and the reactive POST, so the endpoint cannot outlive its page's authorization; a reactive form whose endpoint nothing answers refuses to serialize (`Page.php:246`) | Evaluated, never persisted |

### Outbound sinks, enumerated

Three `v-html` sites exist in the renderer, and one further markup path that a `v-html` grep does not find.

| Sink | Site | Content source | Belt |
| --- | --- | --- | --- |
| Code entry | `OrielCodeEntry.vue:80` | Record state, computed fresh server-side each render, never stored as markup | `phiki` escapes every token and emits only `pre`, `span`, `class`, `style` |
| Rich content display | `table/OrielTableCell.vue:310` | Reader-written HTML, stored verbatim | Two belts: `symfony/html-sanitizer` on `allowSafeElements()` with link schemes narrowed to http, https, mailto and media to http, https; plus `AlignmentClassSanitizer` filtering `class` to four exact tokens |
| Markdown preview | `OrielMarkdownEditor.vue:521` | Reader-typed markdown | Two belts: CommonMark with `html_input: escape` and `allow_unsafe_links: false`; plus the same sanitizer allow-list |
| Rich editor reload | `OrielRichEditor.vue:411` and `:474` (not `v-html`) | The same verbatim stored HTML, re-parsed for editing | Tiptap and ProseMirror schema-constrained parse, plus Link's own protocol allow-list |

The fourth row is the seam the audit was chartered to find: one stored value, two client-side parsers, and only the first is a named, mutation-tested, ADR-documented boundary. Its verdict is below, and it is not what the seam's shape suggested.

## Findings

No critical finding. No high finding. Four medium and low findings, each with its evidence.

### M1. Reactive closure input has no stated trust class (medium, defense in depth)

**Surface:** the reactive endpoint, `Page::prepareReactiveForms()`.

**The claim:** `_oriel_reactive[state]`, an arbitrary nested array of field paths and values.

**The guard, and what it covers:** the endpoint itself is well guarded, and deliberately so. ADR-0048 D1 records that `Page::route()` returns a `PageRoutes` registrar rather than a single `Route` specifically as a security decision, because returning one route "would let `Page::route(...)->middleware('auth')` protect the page and leave the re-evaluation endpoint open, and that endpoint rebuilds the page's content, so it would have been a way to read a page you cannot visit." Verified at `src/Routing/PageRoutes.php:37`, where `middleware()` applies to both routes, as does every other registrar method. D2 separately keeps validation off the client's visibility claim. Nothing posted to this endpoint is persisted.

**The gap:** the posted state is fed unvalidated into the author's `Get` and `Set` closures, and no document states that those closures receive reader-controlled input. `docs/05-forms/16-reactivity.md:87` actively invites a database read inside such a hook: "A lookup table, a database query, or a pricing calculation all work here, and the reader's page only ever receives the answer." An author following that sentence literally can write a closure that resolves a posted identifier into a scoped read, and the echo then returns data for a scope the reader does not own. The exposure is real but its precondition is author code, which is why this is medium and not high: Oriel's own machinery leaks nothing.

**Evidence:** `PageRoutes.php:37-43` read directly (the guard holds). `docs/05-forms/16-reactivity.md` and `docs/adr/0048-field-conditionality-and-reactive-state.md` searched for trust language; both carry it for the endpoint and validation axes and neither carries it for closure input.

**Verdict:** filed. The remediation is documentation plus an explicit trust sentence in the reactivity guide, stating that reactive state is a claim and that a hook resolving it into a query must scope that query itself. Not shipped this session because it is a documentation change to a surface no code defect touches, and the ADR amendment belongs with the session that writes it. **CLOSED 2026-08-18** by the parity re-read session, which wrote both halves and re-verified the `PageRoutes` guard by reading it rather than citing this record.

**Second surface, same trust class, noted 2026-09-03 (ADR-0073), no new finding and no change of severity.** Validation composition gives the posted body a second route into author closures: a `FormRequest` using `Oriel\Oriel\Http\Concerns\ComposesSchemaValidation` pushes `$request->all()` into the form as state (`src/Schema/Components/Form/Concerns/CanBeValidated.php:114-125`) and then evaluates the author's `visible()`, `hidden()`, `required()`, `rule()` and `validationMessages()` closures against it, so those closures receive reader-controlled input exactly as a reactive hook does. Three things keep this the same finding rather than a new one. The input is the same claim from the same reader, arriving through the ordinary form POST this time rather than through the reactive endpoint, so it crosses no new authorization boundary and the endpoint guard above is not what was protecting it. Oriel persists nothing from it: the walk builds three maps, hands them to the validator, and the form instance is discarded, with no wire representation at all. And the remediation is the one already shipped for M1: a closure that resolves a posted value into a query must scope that query itself, which is the sentence in `docs/05-forms/16-reactivity.md`, and it applies verbatim to a rule resolver. The composed rules are also what removes a subtler version of the trust question rather than adding one, since the derived `exclude` for a hidden field is computed from the posted values on the server and never from a client claim about what was visible (ADR-0048 D2's invariant, kept by ADR-0073).

### M2. Content-negotiated prefill shares a URL with its mutation (medium, defense in depth)

**Surface:** ADR-0018's prefill pattern, where a row action's prefill is a `GET` to the same URL as the mutation, distinguished only by `Accept: application/json`.

**The gap:** one route serves two flows with different data directions. An author who authorizes "the action" is authorizing a write, and may not notice that the same route's `GET` branch reads the record out and returns its fields. The playground demonstrates the unguarded shape at `app/Http/Controllers/OrielUserController.php:27`, where the prefill branch returns any user's name, email, role, and team to any caller sending the JSON `Accept` header.

**Why this is Oriel's to record and not Oriel's to fix:** the playground is a demonstration rig and its controllers flag the missing authorization in their own docblocks, so the demo is honest. But the pattern Oriel ships encourages the collapse of two authorization surfaces into one URL, and that is worth a stated warning in the actions documentation.

**Evidence:** route and controller read directly; the prefill branch at `OrielUserController.php:33-39` returns record fields with no policy check.

**Verdict:** filed, documentation remediation.

### L1. The two rich-content parsers have divergent scheme allow-lists (low, hardening)

**Surface:** the rich editor's storage-verbatim round trip.

**What was probed:** whether a payload stored under the verbatim contract can execute when re-parsed on the edit surface, where no server sanitizer runs.

**Result, proven:** it cannot. `tests/Browser/OrielRichEditorTest.php` asserts both surfaces against one shared hostile payload (`script`, `img onerror`, `javascript:` href, `iframe`, and a fixed-position `style` overlay), each with a `window.__xss` sentinel and a positive control. Run directly this session: **23 tests, 258 assertions, passing.** On the edit surface what makes the payload inert is Tiptap's schema dropping nodes with no parse rule, plus the Link extension's own protocol allow-list, read in the installed source at `node_modules/@tiptap/extension-link/dist/index.js:338`, which strips unicode whitespace before matching and so also defeats `java\tscript:`.

**The residual asymmetry:** Link's allow-list is `http, https, ftp, ftps, mailto, tel, callto, sms, cid, xmpp`. The display belt's is `http, https, mailto`. So a stored `tel:` or `ftp:` link survives an edit round trip and is stripped on display. None of the divergent schemes executes script, so this is a fidelity inconsistency rather than a vulnerability.

**Verdict:** filed as hardening. Worth aligning so one value renders the same way through both parsers.

### L2. The option-correlation token is client-minted and shape-checked only (low, hardening)

**Surface:** the created and updated option channel (ADR-0046).

**The claim:** `_oriel_option_token`, minted client-side by `crypto.randomUUID()` with a `Math.random()` fallback for environments lacking Web Crypto.

**The guard:** the server format-checks it only, `preg_match('/^[A-Za-z0-9_-]{8,64}$/', $token)` at `src/Results/OptionResult.php:136`. There is no minting, signature, or session-stored expected value server-side.

**Why this is low and not higher:** the token is a user-interface routing correlation identifier that decides which open `Select` instance consumes a flashed value. It grants no server-side privilege. The flash payload is session-scoped, so a forged token echoes the reader their own data. The actual authorization boundary for creating the record is the application's own controller and FormRequest.

**Verdict:** filed as hardening. The `Math.random()` fallback is effectively unreachable in a production browser, and documenting the token as explicitly non-authorizing is the useful remediation.

**DECIDED 2026-09-07 (the ninth election): document the token as non-authorizing, KEEP the `Math.random()` fallback, and correct its stated reason.** The code is unchanged since the audit and was re-read rather than cited: minted at `../oriel-vue3/src/lib/optionResults.ts:55` through `globalThis.crypto?.randomUUID?.()` with the `Math.random()` path at `:63`, and format-checked server-side only at `src/Results/OptionResult.php:136`. Two corrections came out of re-reading it. **This record's prose is accurate and a claim that it was not is wrong**, recorded here so the correction is not inherited: `crypto.randomUUID()` IS the primary path and `Math.random()` IS the fallback, exactly as written above. But **the fallback's own code comment is stale**: it blames happy-dom, and happy-dom supplies `crypto.randomUUID` (probed directly under Vitest, it resolves to a function). The real reason to keep the fallback is that `crypto.randomUUID` is available only in a SECURE CONTEXT, so a consumer serving Oriel over plain HTTP on a non-localhost host would otherwise mint nothing at all. The sentence in this record that the fallback "is effectively unreachable in a production browser" is therefore true of the browser and false of the deployment, and dropping the fallback would convert a hardening item into a functional regression for that deployment shape.

### L3. Renderer dev-tooling transitives carry open advisories (low)

`npm audit` in `oriel-vue3` reports three findings, none in a shipped dependency: `brace-expansion` (high, GHSA-mh99-v99m-4gvg and GHSA-rgw5-rvv9-x895) and `nanoid` (high, GHSA-2v37-7h3g-55p8) and `postcss` (moderate, GHSA-fxqj-rqcc-2cmp), all reached through the eslint and vite development chains. They do not enter the published bundle. Recorded so the next dependency bump clears them rather than discovering them.

**SCOPING CLAIM FALSIFIED 2026-09-07 (the ninth election), and the remediation lane is jammed.** The three above still reproduce exactly as filed. There is now a FOURTH, and it breaks this finding's own sentence: **GHSA-cp6q-959q-f8rh on `@tiptap/core`**, moderate, CWE-79 with CWE-1321, *"mergeAttributes() turns an own `__proto__` key into inherited executable DOM attributes"*, vulnerable in `>=2.0.0-alpha.0 <3.30.4` and fixed in 3.30.4. tiptap is a rule-2 exception (ADR-0057) and it is externalized in the library build (`../oriel-vue3/vite.config.ts:73`), so the BUNDLING half of "they do not enter the published bundle" holds. The SHIPPED-TO-THE-CONSUMER half does not: `@tiptap/core` is a direct dependency and a **peerDependency**, which a consumer installs and executes in the reader's browser. So this finding can no longer be read as "dev tooling only", and the sentence is corrected rather than left standing.

**THE EXPOSURE IS NOT REACHABLE THROUGH THE STORED-CONTENT PATH, AND THAT WAS MEASURED RATHER THAN ASSUMED.** The advisory needs an author-controlled `__proto__` attribute KEY to survive into `mergeAttributes()`. Oriel's shipped belt removes it. Measured directly against `RichContentRenderer`, with working positive controls, which mattered because the first attempt used `class="text-center"` as its control and that is stripped too (the allow-list is exactly the four `oriel-align-*` tokens of `AlignmentClassSanitizer::ALLOWED`), so the first run proved nothing. With controls that actually pass: `class="oriel-align-center"` survives, `<img src alt>` survives, `<a href>` survives and gains `rel="noopener noreferrer"`; `__proto__="x"` is STRIPPED, `constructor="z"` is STRIPPED, `class="__proto__"` is STRIPPED, and the discriminating case, a `__proto__` attribute sitting BESIDE an allowed class, keeps the class and drops the attribute, which is what proves the belt filters per attribute rather than rejecting the element. Stated rather than glossed: the belt covers STORED content, and a reader pasting crafted HTML into the editor reaches Tiptap's parser before any server belt runs. Under this audit's own threat model, where the attacker is the reader, that is self-only and no escalation.

**WHY IT IS STILL OPEN: LADDER ITEM 5 CANNOT LAND.** The fix version 3.30.4 is exactly the Dependabot PR that cannot pass CI. Both renderer Dependabot PR runs fail before any test with `fatal: repository 'https://github.com/orielphp/oriel/' not found`, because `../oriel-vue3/.github/workflows/ci.yml:42` resolves `token: ${{ secrets.ORIEL_CHECKOUT_TOKEN || github.token }}` for the private sibling's fixture checkout (the ADR-0001 seam) and **Dependabot-context runs are not given regular repository secrets**, so the expression falls through to a token that cannot read the sibling. Positive control: the SAME workflow with the SAME expression is green on `push` at the same SHA, so the PAT is valid and present and it is the context that cannot see it. The two candidate fixes are adding the PAT to the Dependabot secrets store, or gating the sibling checkout so a fixture-less run degrades instead of failing. Neither was executed, and the pair is now one item on the ninth election's sequence at position 2.

## Postures by design, with residual risk

Each of these is a deliberate decision with a security surface. None is a defect. Each is stated with what remains true after the decision.

**`composer.lock` is gitignored in core.** Verified at `.gitignore:2` via `git check-ignore`. This is correct for a library: a package must resolve against its consumers' constraint sets, not pin them. **Residual risk:** core's own CI cannot reproduce a byte-identical dependency set, so a compromised upstream release is caught by the matrix run rather than by a lock diff. ADR-0023 D5 covers the other half of the supply chain, pinning every workflow `uses:` to a full commit SHA on the reasoning that "a mutable tag can be repointed at malicious code, as the `tj-actions/changed-files` compromise in 2025 demonstrated." The renderer's `package-lock.json` is committed and not ignored.

**The `all` page size is uncapped.** ADR-0011 D3 says page size is clamped "so a request cannot ask the server to serialize an unbounded number of rows," and ADR-0055 later shipped `'all'`, which reads as a contradiction and is not one. `resolvePageOption()` accepts `'all'` only when the author declared it in `paginationPageOptions()`, so `?per_page=all` against a table that never offered it falls back to the default like any other unknown value. The code states the reasoning: `paginationPageOptions([1000000])` was always expressible and always uncapped, so `'all'` names a capability the declaration already carried. **Residual risk:** an author who declares `'all'` on a large table lets any reader request every matching row, which is a memory and time cost. The cost is author-elected and visible in the declaration.

**Storage is not the boundary; rendering is.** ADR-0057 D5 states it plainly: reader-typed HTML is "stored byte-for-byte as the editor emitted it," and the belts run outbound. **Residual risk:** every consumer of that column must go through a belted path. The audit verified only two producers of an `html` cell key exist codebase-wide, and that the edit-reload path is inert as proven in L1. A future feature that renders the column through a third path would need its own belt, and this is the row of this document to update when one appears.

**The non-visit allowlist is a source-location convention.** `lib/nonVisit.ts` is not a parallel unguarded transport. It runs on Inertia's own HTTP client, so it carries the same credentials and the same `X-XSRF-TOKEN` header a visit carries; what it re-implements is response handling, which a bare `fetch` does not get for free. The guard is `tests/nonVisitSeam.test.ts`, which globs every source file, strips comments, scans for network primitives, and allows exactly one file. A reader cannot promote a request to a non-visit, because nothing on the wire marks one. **Residual risk:** the guard is a textual scan of `src/**`, so it is blind to a dependency fetching on Oriel's behalf, to a dynamically assembled `globalThis["fe"+"tch"]`, and to `tests/**`. The seam's own docblock records these blind spots.

**Attach and associate drop; the rule tree and reorder refuse whole.** These are two reasoned answers to one question, not an inconsistency. ADR-0054's reasoning is directional: "A dropped rule makes the result set larger," so dropping one condition from an AND-list returns rows the request asked to exclude and says nothing about it. A dropped attach identifier makes the *write* smaller, which fails safe. ADR-0067 chose refuse-whole for repeater rows on exactly this test, because there a dropped key would have become a create. **Residual risk:** a caller cannot distinguish "attached" from "silently ignored" from the response alone.

**CSRF has no carve-outs.** No `except[]` array exists in the playground's middleware configuration or anywhere else; every Oriel route sits in the default `web` group behind `PreventRequestForgery`. Note the framework evaluates `hasValidOrigin()` before `tokensMatch()`, so in a same-origin browser request the `Sec-Fetch-Site` header is what admits the call. **Residual risk, and this is rule 6's territory:** `runningUnitTests()` short-circuits the whole middleware for both Pest layers, so ordinary green tests prove nothing about CSRF. The playground already carries the correct instrument for this, `projectEnforceCsrf()` in `tests/Feature/OrielProjectsTest.php` (declared at :749; corrected 2026-08-18, the cited line had drifted), which rebinds the middleware with `runningUnitTests()` forced false. Any future session asserting a CSRF-dependent guard uses that helper or verifies live.

## Dependency surface

`composer audit` and `composer audit --locked` in `oriel` both return zero advisories. Versions are the locked versions on disk.

| Package | Version | Status | Belt or note |
| --- | --- | --- | --- |
| symfony/html-sanitizer | v8.1.1 | Clean | Five CVEs were disclosed against this component in 2026 (CVE-2026-45066, CVE-2026-45753, CVE-2026-45064, CVE-2026-48761, CVE-2026-48760), all in the URL and scheme sanitizer rather than the tree rebuild, and all fixed before the 8.1 branch was cut. Verified present in the installed source. `svg` and `math` are absent from the safe-elements reference entirely, so there is no foreign-content confusion surface; `style` is excluded outright, so no CSS reaches output. |
| league/commonmark | 2.9.0 | Clean | 2.9.0 is the patched release for CVE-2026-71478. Both known advisories require `AttributesExtension`, which `MarkdownRenderer` never registers. Library defaults are the unsafe posture (`html_input: allow`, `allow_unsafe_links: true`); Oriel overrides both. |
| phiki/phiki | v2.2.1 | No known issue | Stated as "no known issue found," not proven clean: a small, recently adopted package with little independent security research. Its role is narrow, escaping tokens and emitting a fixed tag set. |
| laravel/framework | v13.24.0 | Clean | Development dependency only, via testbench. Core requires `illuminate/contracts`, so a framework advisory is the consuming application's supply chain, not Oriel's. Postdates GHSA-crmm-hgp2-wgrp and CVE-2026-48019 regardless. |
| inertiajs/inertia-laravel | v3.3.1 | No published advisory | Development dependency. Reports route privately rather than through public advisories, so silence is weaker evidence here. |
| easymde | 2.21.0 | Affected upstream, belted here | Its live preview renders markdown through `marked` without sanitizing, open and unfixed since 2019, never assigned a CVE. **Oriel's interlock is three-deep and was verified directly this session:** `toolbar: false` disables EasyMDE's own toolbar, the `togglePreview`, `toggleSideBySide`, and `toggleFullScreen` shortcuts are each set to `null`, and `ACTION_NAMES` contains no preview action, so no button can reach one either. The only markdown-to-HTML conversion this component can trigger is the belted server round trip. |
| @tiptap/* | 3.29.2 | Clean | `extension-link` had CVE-2025-14284, XSS via an unsanitized `javascript:` link attribute, for versions below 2.10.4. The installed version is far past it, and the fix is the `isAllowedUri` allow-list this audit relied on in L1. |
| chart.js | 4.5.1 | Clean | The only advisory, CVE-2020-7746, requires below 2.9.4. |
| @inertiajs/vue3 | 3.6.1 | Clean | No advisory exists for the package or `@inertiajs/core`. |

`spatie/laravel-query-builder` is **not a dependency of either repository**, despite appearing throughout the ADRs. ADR-0012 D1 refused it, partly on a security ground worth restating: the package's `exact()` filter "applies whatever value the request carries with no check that the value is one of the declared options," and it throws a 400 on an undeclared filter, both of which contradict ADR-0011 D3's fall-back-safely posture. Oriel parses the compatible dialect itself and applies its own value whitelist. The query-builder compile path is therefore Oriel's own code and was audited as source, not as a dependency.

## Remediation ladder

No behaviour changed in the audit session itself, because nothing found required a code fix; the audit's product was this record. Items 1, 2 and 3 have since been closed by later sessions, each noted in the row (2026-08-18). One comment shipped: `RichContentRenderer` still described `MarkdownRenderer` as omitting `allowRelativeLinks()` and `allowRelativeMedias()` and named it an open ADR-0057 defect, which the ADR-0056 amendment of 2026-08-10 had already closed. Stale prose inside a sanitizer earns a correction, because that comment is what a future session reads to learn where the two belts diverge, and it pointed at a divergence that no longer exists.

| Priority | Item | Action |
| --- | --- | --- |
| 1 | M1, reactive closure input | **DONE 2026-08-18** (the parity re-read session). The trust sentence is in `docs/05-forms/16-reactivity.md`, immediately after the sentence that invited the unscoped read, with the scoped form shown beside it; the dated amendment is in ADR-0048. `PageRoutes.php:37-43` was re-verified rather than inherited and the guard holds. No code changed, as filed. |
| 2 | M2, prefill sharing a mutation URL | **DONE 2026-08-18** (the refactoring pass), and wider than filed. The warning is in `docs/14-modals-and-effects.md` beside the snippet that teaches the shared-url shape, and the playground demo no longer just admits the gap: `OrielUserController::show()` authorizes the READ branch through a new `UserPolicy::prefill()`, with the guard on the branch rather than the route so the detail page is untouched. Pinned from both sides in `tests/Feature/PrefillAuthorizationTest.php`. The demo has no authentication system, so the policy asks a record-level question and reuses the rule the users table already applied; that rule now has one home on the model instead of a literal in two places. Mutation-checked. Rule 6 does not apply: this is a Gate check in the application's own controller, not middleware Laravel disables under testing, so the in-process assertion is real evidence. |
| 3 | L1, divergent scheme allow-lists | **DONE 2026-08-18** (the refactoring pass). `oriel-vue3/src/lib/richLinkBelt.ts` narrows the editor's `isAllowedUri` to http, https and mailto plus relative URLs, as an INTERSECTION with Tiptap's own validator rather than a replacement, so its unicode-whitespace strip still runs first. Pinned twice: `tests/richLinkBelt.test.ts` in the renderer (the three allowed schemes, the seven now refused, relative URLs, case and whitespace normalisation, and the control that the belt can only ever narrow), and a browser assertion in the playground's rich-editor matrix for the round trip, with an `https:` positive control. Labelled a fidelity change, not a fix: a stored `tel:`, `ftp:`, `sms:`, `callto:`, `cid:` or `xmpp:` link now loses its anchor on the edit surface too. Mutation-checked. |
| 4 | L2, option-correlation token | **DECIDED 2026-09-07** (the ninth election), elected in sequence position 1: document the token as explicitly non-authorizing, KEEP the `Math.random()` fallback because `crypto.randomUUID` is secure-context-only, and correct the fallback comment's stale happy-dom reason. The "consider dropping" half is answered NO, with the reason recorded in the finding. |
| 5 | L3, dev transitives | **RE-SCOPED 2026-09-07** (the ninth election): no longer dev-only. A fourth advisory sits on `@tiptap/core`, a direct AND peer dependency, and its fix is the one Dependabot PR that cannot pass CI. Elected in sequence position 2, paired with the Dependabot-context token fix that unjams the lane. The exposure is contained by the measured belt; the bump is not. |

## What this audit verified and could not verify

Verified in process, directly, this session: the page-size clamp; the rule tree's refuse-whole boundary and its bounds; the reorder scope check; the selection envelope's server-side re-derivation; the attach and associate identity resolution through the picker's own closure; the parent-scoping of detach and dissociate; the upload token's authenticated encryption; the reactive route pairing and the serialization guard that refuses an unanswerable endpoint; the absence of `spatie/laravel-query-builder`; the gitignored lock; and the EasyMDE interlock.

Verified at the browser layer, observed passing: both markup sink matrices, 23 tests and 258 assertions, each hostile assertion beside a positive control.

Not verifiable by either Pest layer, and stated as such rather than assumed: anything resting on CSRF enforcement, because `PreventRequestForgery::runningUnitTests()` exempts both layers. No finding in this audit rests on a CSRF-dependent guard, so no live verification was owed. The instrument for a future one exists and is named above.
