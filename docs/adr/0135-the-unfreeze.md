# ADR-0135: The unfreeze

Status: accepted. The maintainer's verdict of 2026-10-03 is the ground, and it is binding.

> "I don't actually want anything to be frozen yet. If we discover better things or better way to do things, we should absolutely adapt at any stage. Anything else you have basically frozen for same reasoning, please re-evaluate them and make sure we're going with the most up-to-date and best versions."

## Context

Three things had been written on the orchestrator's recommendation and no maintainer yes: the declaration that protocol version 1 is frozen at the 1.0 tag (ADR-0002 amendment, ADR-0125 D5), exact dependency pins whose ground was "any bump is a deliberate edit" (cropperjs, noUiSlider), and a set of adoption refusals closed on "deletes no code" (ADR-0133 D4). The verdict reverses the posture behind all three. This record executes it: it rewrites the posture, builds the one protocol change the freeze had blocked (BigInt), sweeps every dependency to current, and reopens the refusals.

## Decisions

**D1. The protocol is versioned and evolving.** The ADR-0002 amendment is rewritten, `docs/26-the-wire-protocol.md` states the rule (a breaking change bumps the integer and adds a changelog entry with a migration note, at any stage; an additive change adds an entry and no bump), and the 40 reserved names stay listed as a registry of names in use. ADR-0125's 1.0 definition drops "protocol frozen" and reads "a versioned protocol with a changelog". `tests/ProtocolReservedNamesTest.php` now asserts the introduction says versioned and does not say frozen, red first.

Every hit for "frozen", "freeze", "declared stable" and "exact pin" across the three repos (97 lines) has a disposition:

| Hits | Disposition |
| --- | --- |
| `docs/01-introduction.md`, `docs/26-the-wire-protocol.md` heading and body, `docs/adr/0002` amendment, `tests/ProtocolReservedNamesTest.php` | Rewritten. |
| `docs/adr/0125` (D4, D5, the 2026-10-01 amendment, the table row) | Kept as history, with an amendment that replaces the definition. D4's account of what a freeze costs is read as the cost of a bump. |
| `docs/adr/0128` D4 ("opt in, because the wire is frozen") | Rewritten by amendment: the real ground is fixture bytes, and it reopens on a better way finding. |
| `docs/adr/0133` BigInt bullet ("the frozen v1 declaration") | Rewritten: superseded by D2 below. |
| `docs/adr/README.md` rows for 0105, 0127, 0128 and the Part C record | Kept as history; the amendments and this record point at the change. |
| cropperjs pin: `docs/adr/0127` D1 and context, `docs/security-audit.md`, `docs/gap-to-one.md` | Rewritten to a caret range, see D3. |
| noUiSlider pin: `docs/adr/0105` | Rewritten by amendment to a caret range, see D3. |
| playwright 1.61.1 (playground `package.json`) | Kept with a stated breakage ground, see D3. |
| about 60 lines in ADRs and tests saying "frozen fixture" or "byte frozen" (ADR-0015, 0017, 0019, 0020, 0022, 0024, 0027, 0030 to 0037, 0040, 0049, 0051, 0053, 0055, 0057, 0058, 0060, 0061, 0063, 0067, 0073, 0082, 0090, 0110, 0111, 0112, 0128, `tests/BuilderParityTest.php`, `tests/PageRegionTest.php`, `tests/SelectCreateOptionTest.php`) | Not a freeze. A fixture is a regression oracle: "fixtures are the spec" means code is not edited to fit a fixture by accident. A fixture moves when a change is deliberate and listed (ADR-0090 moved four, ADR-0112 twelve), and under D1 a protocol change may move one with a changelog entry. |
| ADR-0016 ("behavior frozen refactor", "byte frozen vendored `ui/**`") | Not a freeze. It describes one refactor's method, and the vendored edits are governed by the registry test. |
| ADR-0023 ("pinning does not freeze versions", about action SHAs) | Not a freeze, and it says so. |
| ADR-0010, ADR-0043 D3, ADR-0075, `oriel-vue3` CSS and cell comment, playground fixtures named "frozen" | Not a freeze: CSS custom property timing, a heading drawn once, a search token, and a builder demo named Frozen. |
| `rollup` platform binaries pinned at 4.9.5 (playground optional dependencies) | Deleted: nothing in the tree uses rollup (Vite 8 runs on Rolldown), see D3. |

**D2. BigInt is supported.** With `inertia.preserve_big_integers` on, inertia-laravel writes an integer past 2^53 as `{"$bigint": "<digits>"}` and the client revives it to a native BigInt. What broke, found by reading and each fixed red first: the non-visit seam threw on a BigInt body (reported as offline, nothing sent), `JSON.parse` of an answer rounded a key past 2^53 (so an async options pick sent another record's key), the form's first paint seed threw (the form did not mount), its untouched and rollback comparisons parsed lossily, relationship repeater and item collection record keys were dropped (a save would have created a duplicate), async and created option pairs dropped a BigInt value, five field prop types warned, and a toast notification carrying a BigInt threw and lost every toast behind it (found by the review). One helper, `oriel-vue3/src/lib/json.ts`, owns it: `stringifyJson` writes a BigInt as a JSON number through `JSON.rawJSON` (digit string where the browser lacks it), `parseJson` revives an unsafe integer from its source text, and the seam serializes the body itself. A request body carries the number so PHP decodes the same int the server sent; an Inertia visit sends a digit string, which Inertia's own serializer chooses and the server accepts. The table row key is cast to a string before it reaches the wire, and the sealed `arguments` seal is an opaque string, so neither needed a change; the seal is pinned with a key past 2^53 and a forged neighbour. Pins: the option off pin in `tests/Feature/InertiaInitialPageTest.php` is kept, the option on pin sits beside it, `tests/Feature/BigIntegersTest.php` (playground, six tests) and `tests/Browser/OrielBigIntegersTest.php` (three, asserting the request the client made and the database row) cover the server and the browser, and `tests/bigIntegers.test.ts` and `tests/jsonLegacy.test.ts` cover the renderer including the no `rawJSON` and no reviver context branches. Live, rule 6: the options route answers 200 for a real id, 404 for a forged id past 2^53 and for its rounded neighbour; a sealed argument forged to the rounded neighbour with the original MAC answers 422, a real seal 302, and the two CSRF controls 419. The fixtures are unchanged (`BuilderParityTest` 435 tests, `git diff --stat fixtures protocol` empty), because the marker is applied by Inertia at the page level and not by a builder. This is the first protocol changelog entry in `docs/26-the-wire-protocol.md`: protocol 1, additive, no bump, with the migration note (turn the option on only with this renderer or later). `$bigint` and `preserveBigIntegers` are Inertia's names and no Oriel source reads them, so they are documented beside the flash keys and not added to the registry, which stays at 40. Known and filed: a non-visit answer's integer past 2^53 is now read exactly even with the option off, while the same key in a page prop still rounds (S, gate the revive on the page flag); `OrielStat` and the `OrielChartTable` point value are typed number and print a BigInt as undefined.

**D3. The dependency sweep, and the standing rule.** An exact pin needs a named breakage as its ground, and otherwise it is a caret. The sweep is repeated at each election. Measured on 2026-10-03 with `npm view`, `composer outdated` and `git ls-remote`; "after" is what is installed and green.

| Dependency | Before | After | Disposition | Ground |
| --- | --- | --- | --- | --- |
| cropperjs (renderer, playground) | 1.6.2 exact | `^1.6.2` (1.6.2) | loosened, v2 FILED (M) | v2 is a web component rewrite: the editor's `getData`, `setData`, `zoom`, `rotate`, `scaleX`, `setDragMode`, `getCroppedCanvas` and `crop` event have no v2 twin (ADR-0127 amendment) |
| nouislider | 15.8.1 exact | `^15.8.1` | loosened | ADR-0105 named a preference, not a breakage |
| playwright (playground) | 1.61.1 | 1.61.1 exact | KEPT PINNED, 1.63.0 reverted | at 1.63.0 the Budget field's `fill` times out in `OrielDeferredFormTest` (6 of 6 pass at 1.61.1); reopens when a later release passes |
| vitest | 4.1.10 | 5.0.3 | upgraded | guide asks Vite 6.4 and Node 22.12, met; 2635 tests unchanged |
| typescript (renderer) | 6.0.3 | 6.0.3 | REVERTED from 7.0.2, FILED | vue-tsc 3.3.12 (latest) fails `ERR_PACKAGE_PATH_NOT_EXPORTED` resolving the tsc path, and typescript-eslint 8.71 peers `<6.1.0`; reopens when both support 7 |
| @vueuse/core, @vueuse/integrations | 14.3.0 | 15.0.0 | upgraded together | five functions imported, all 2635 tests pass |
| vue | 3.5.39 | 3.5.43 | upgraded | |
| vite | 8.1.4 | 8.3.2 | upgraded | |
| reka-ui | 2.10.1 | 2.10.5 | upgraded | vendored re-diff below |
| happy-dom | 20.10.6 | 20.14.5 | upgraded | |
| vue-tsc | 3.3.7 | 3.3.12 | upgraded | |
| eslint | 10.7.0 | 10.12.0 | upgraded | |
| tailwind-merge | 3.6.0 | 3.7.0 | upgraded | |
| @internationalized/date, @lucide/vue, @types/node, @vitejs/plugin-vue, @vue/test-utils, eslint-plugin-vue, globals, typescript-eslint, vite-plugin-dts | 3.12.2, 1.25.0, 26.1.1, 6.0.7, 2.4.11, 10.9.2, 17.7.0, 8.64.0, 5.0.3 | 3.12.4, 1.51.0, 26.6.4, 6.0.9, 2.5.1, 10.11.1, 17.13.0, 8.71.0, 5.1.2 | upgraded | found by the sweep, not in the brief's list |
| @tanstack/vue-table | 8.21.3 | 8.21.3 | FILED | 9.2.4 is a major the brief did not list; not evaluated, the migration guide is unread |
| playground: vue, vite, reka-ui, tailwind-merge, @vitejs/plugin-vue, tailwindcss, @tailwindcss/vite, @lucide/vue, laravel-vite-plugin, wayfinder plugin, prettier, typescript-eslint | 3.5.39, 8.1.4, 2.10.1, 3.6.0, 6.0.7, 4.3.2, 4.3.2, 1.24.0, 3.1.0, 0.1.7, 3.9.5, 8.63.0 | 3.5.43, 8.3.2, 2.10.5, 3.7.0, 6.0.9, 4.3.3, 4.3.3, 1.51.0, 3.2.0, 0.1.10, 3.9.9, 8.71.0 | upgraded | |
| playground: @vueuse/core, typescript, vue-tsc | 12.8.2, 5.9.3, 2.x | 15.0.0, 6.0.3, 3.3.12 | upgraded | the renderer's versions |
| playground: eslint, @eslint/js, eslint-plugin-vue | 9.39.5, 9.x, 9.33.0 | 10.12.0, 10.0.1, 10.11.1 | upgraded | |
| playground: eslint-plugin-import | 2.32.0 | eslint-plugin-import-x 4.17.1 | REPLACED | the old plugin caps its ESLint peer at 9 and its latest is 2.32.0; the commit that moved ESLint alone left lint failing and the next commit fixes it |
| playground: concurrently, prettier-plugin-tailwindcss, @laravel/passkeys | 9.2.4, 0.6.14, 0.2.0 | 10.0.5, 0.8.1, 0.4.0 | upgraded | |
| playground: @types/node | 22.20.1 | 22.20.1 | KEPT at the 22 line, FILED | the types follow the Node 22 runtime this machine runs; 26 is available |
| playground: `@rollup/rollup-*` optional binaries | 4.9.5 exact | removed | DELETED | `npm ls rollup` is empty, Vite 8 uses Rolldown |
| pestphp/pest (core, L13 lane) | 4.7.5 | 5.3.0 (PHPUnit 13.3.6) | upgraded; constraint `^4.0||^5.0` | testbench 10 caps PHPUnit, so the Laravel 12 lane stays on Pest 4 (verified by resolving each CI lane: L12 stable Pest 4.7, L12 lowest Pest 4.3, L13 Pest 5.3) |
| pestphp/pest, plugin-laravel, plugin-browser, plugin-drift (playground) | 4.7.5, 4.1.0, 4.3.1, 4.1.0 | 5.3.0, 5.0.1, 5.1.2, 5.0.0 | upgraded | guide: Pest 5 needs PHP 8.4 and PHPUnit 13 |
| openspout/openspout (core) | 4.32.0 | 5.12.0 | upgraded, constraint `^5.0` | `Row::fromValues` takes a height, not a style: a styled row now uses `fromValuesWithStyle`, pinned by a new test whose mutant failed |
| laravel/framework | 13.19.0 playground (13.24.0 core vendor) | 13.34.0 both | upgraded | CI resolves `13.*` fresh because the core lockfile is untracked, so it resolves what the sweep installed |
| phpstan/phpstan, larastan/larastan, laravel/pint | 2.2.5 (2.2.8 core), 3.10.0, 1.29.3 | 2.2.16, 3.12.2, 1.32.1 | upgraded | |
| symfony/html-sanitizer | 8.1.1 | 8.1.8 | upgraded | a belt: the hostile fakers and rich content tests pass, the package changelog lists no safe set change in 8.x, and no expectation moved |
| other composer (testbench 11.3, fortify 1.40, pao 1.1.5, sail 1.68, wayfinder 0.1.21, mockery 1.6.15, collision 8.9.5, laravel-package-tools) | older | current | upgraded | |
| Tiptap 3.31.4, EasyMDE, chart.js, vue-currency-input, sortablejs, commonmark, Inertia | current | current | no change | |

The vendored shadcn components were re-diffed at the new reka-ui against the registry as served on 2026-10-03 (shadcn-vue CLI 2.8.2, style `reka-nova`, both sides quote normalised): 52 files identical, dialog and sheet differ only by their registered edits, and the drift is cosmetic (import order in checkbox, pagination, select and sonner) except two members. NativeSelect moved `props.class` from the `select` to its wrapper (behavioural: `OrielPhone` and the calendar caption pass a class), and the calendar moved its nav after the heading with `pointer-events-none`. Neither is re-vendored here: FILED (S) with the delta named, since each needs a visual pass. Two findings were fixed: the calendar root's `role="group"` was an unmarked local edit and is now registered with a marker and a proof whose mutant fails, and `ui/table/utils.ts` was a leftover the registry no longer ships and nothing imported, deleted.

**D4. The refusals are reversible and the page lane stays.** Recorded in the ADR-0133 amendment: `WhenMounted`, `usePoll`'s polling flag and `<Form>` read "not adopted today, reopens on a better way finding". The page lane was tested for deletion with a reproduction. Inertia 3.8's real router applies two reactive posts in arrival order and cancels neither (`tests/inertiaCancelContract.test.ts`), so deleting the lane lets a stale answer land last, and a mutant of the lane fails six form scope tests. The browser nets (62 reactive, deferred form, parent data and form isolation tests) pass without the lane, so they cannot see the loss; the ordering is pinned at the real router instead. The lane stays and reopens if Inertia orders concurrent async visits.

**D5. The audit items.** The ADR-0085 amendment now narrows "no filter" to names no attribute can be, and ADR-0134 points at it. ADR-0133 carries the correction that the SSR escape is on both sides, that its proof layer is the playground, and where v5 puts the record link bag. `Component::make()` throws an `InvalidArgumentException` naming `->schema([...])` when called with arguments, because `Stack::make([...])` silently dropped its children (red first, and a mutant fails it). The XSRF header is stripped for a non-visit url off the page origin, which Inertia's client attached to every url (red first with a same-origin positive control, captured live at a second origin, recorded in `docs/security-audit.md`); the adversarial review found no same-origin regression and listed what the strip does not cover. Last session's core delta, reconciled by junit per class between 41471a4 and 103e746 in two worktrees, is **+130** (5684 to 5814), not +141: six new classes account for +91 (`FieldExtraInputAttributesTest` 45, `ColumnExtraAttributesTest` 19, `DateTriggerExtraAttributesTest` 8, `RecordLinkExtraAttributesTest` 7, `ActionGroupExtraAttributesTest` 6, `ImageExtraAttributesTest` 6), `ExtraAttributesTest` +20, `BuilderParityTest` +18 and `SavedViewTest` +1.

## Filed

- `OrielGalleryTest`, the banner editor test: one failure in the dark baseline of the previous session (ADR-0133 verification), not seen in this session's dark baseline (1084 passed), and 12 of 12 passed alone three times in dark here. An intermittent with no reproduction; read it again if it recurs.
- cropperjs 2, sized M (D3). TypeScript 7, when vue-tsc and typescript-eslint support it. `@tanstack/vue-table` 9, unread. Playground `@types/node` 26. NativeSelect and calendar nav re-vendor, S.
- The option off answer reading described in D2, S. A toast and a slider config now use the helper, `OrielStat` and the chart point do not.
- The strip covers the non-visit calls only: an Inertia visit or a Precognition validation to a form `action` on another origin still attaches the token.

## Verification

Core 5819 tests (5814 at the start, +5: two seal cases, two `make()` cases, one styled row), PHPStan and Pint green on the resolved set. Renderer 2636 tests and 1 skipped (2603 at the start, +33), typecheck, lint and the build with its three guards green. Playground 695 non-browser tests (688), Pint, PHPStan, Prettier and `vue-tsc` green. The whole browser suite ran at the final heads, 1093 tests in each mode with 1087 passed and 6 skipped (1090 at the start), with the axe verifier reporting 7 documented exceptions over 529 scans in light and dark. The parity file did not move: 264 rows (176 full, 5 partial, 3 missing, 25 rejected, 30 settled, 25 oriel-only) before and after.
