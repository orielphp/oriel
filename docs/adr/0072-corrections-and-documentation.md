# ADR-0072: The corrections and the documentation bundle

Accepted 2026-08-27. The sixth election's bundle 5, elected last against its own rows-per-session ratio, and the election's closer.

## Context

The election merged two items from the rejection re-examination, its bundle 1 (five rows whose stated reason a fresh read falsified) and its bundle 2 (the action pipeline's documentation half), and added the two documentation rows from its bundle 4. Twelve rows in total. It was ordered last deliberately: four of the pipeline rows become riders if a core-invoked action mode ships, and ADR-0068 shipped exactly that, scoped to one position. So this record was expected to be a reconciliation, deciding per row which of them the narrowed mode now reaches.

**It was a reconciliation, and almost none of it went where the slate expected.** Nothing was built for eleven of the twelve rows, two of the seven documentation rows turned out to be documented already, one of the four checkpoint decisions rested on a premise a single command falsified, and the one member elected to be BUILT was returned to filed after a measurement, not an opinion. The dashboard moved by zero rows, which is the honest result for a bundle whose work was documentation.

## The reconciliation, and the drift between the two audit documents

Both documents this bundle executes were themselves audit outputs, and they disagree with each other and with the repository.

**The arithmetic.** The re-examination's bundle 1 reads "Five rows... three of which need no code at all". Its own bin table sizes those five as one `S (nothing to build)` and four `S`. One of five needs no code, not three.

**The membership.** "The five corrections" and "the five WRONG-OR-STALE rows" are different sets. The bin holds `Layout\View`, `ViewEntry`, hidden-column search, broadcast and global search result actions. Bundle 1 swaps broadcast, elected separately as item 6, for the split `View::make()` half, a row that did not exist until the sixth election's opening corrections created it on 2026-08-19. They share three members.

**The tense.** All five corrections had already landed. Every row carries dated `CORRECTED 2026-08-18` text and the split was executed on 2026-08-19, so this bundle's D2 was never "execute the corrections". It was "re-verify them, and fix what a fresh read moves", which is a different and more useful job.

**The count.** The brief's "seven rows" for the pipeline half reconciles only by re-adding per-record authorization, which the re-examination had moved out of bundle 2 into its own bundle 9 and which the election then merged into item 1.

## Filament v5, verified at v5.7.6 (`filamentphp/filament`, `e220b31`)

Re-confirmed rather than inherited: `git ls-remote --tags` shows no tag past v5.7.6, resolving to `e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`, and every claim below was read from a fresh clone at that tag rather than from a copy on disk. Third election in a row where the version has not moved.

Ten findings moved a row. Each is recorded in the row it corrects; the load-bearing ones are here.

**`isToggledHidden()` has four occurrences in the tables package, not three.** The fourth is `packages/tables/resources/views/index.blade.php:1606`, a column-group header gate, and it is rendering like the other two. The substance of the correction it appears in is unaffected and its falsifier was re-run across all of `packages/` and found nothing. The number was wrong because the original sweep counted PHP sources and said "package".

**The `View` rows' falsifier does not fire, and it is the SIZE that falsifies instead.** There are zero `View::make()`/`ViewEntry::make()` usages anywhere in `packages/*/src` (positive control: the same pattern against `tests/` returns hits), and every real template is plain Blade with no `wire:` at all (positive control: four `wire:` hits in `index.blade.php`). What those templates carry is the injected `$getState()`/`$getRecord()` closures. See D1a for what that costs.

**v5 chunks with `lazyById()`, not `chunkById()`.** `chunkSelectedRecords(int|Closure|null $chunkSize = 100)` (`CanFetchSelectedRecords.php:25`) feeds `Builder::lazyById()` (`HasBulkActions.php:279,282`); `chunkById` appears nowhere in `packages/actions/src` or `packages/tables/src` (positive control: `lazyById` returns four hits there).

**The automatic notification is both quieter and cleverer than the parity row said.** Quieter, because `sendSuccessNotification()` only sends when `filled($notification?->getTitle())` (`CanNotify.php:141`) and a bare `Action::make()` has no default title, so v5's success branch usually shows nothing. Cleverer, because `getStatus():716` does not treat "your handler returned" as success for an action that touches a selection: it compares `successfulSelectedRecordsCount` against `totalSelectedRecordsCount`, decremented both by per-record authorization rejections and by `reportBulkProcessingFailure()`. So v5 DERIVES partial failure, and the "one line" an Oriel application writes owes itself that arithmetic.

**The lifecycle hooks can veto.** `catch (Halt …)` wraps the mount phase at `InteractsWithActions.php:196` and the call phase at `:325`, so any of the six may `$action->halt()`. Worth reading beside ADR-0071's opposite finding on the editable column, whose `beforeStateUpdated()` cannot veto at all.

**Per-record authorization filters at parameter-resolution time.** `Action::call():675` evaluates the author closure and `resolveDefaultClosureDependencyForEvaluationByName():573` matches the parameter names `records`/`selectedRecords`, which is what reaches `getIndividuallyAuthorizedSelectedRecords()`. An author cannot opt out by not naming the parameter, because not naming it means never receiving the records.

**There are two validation pairs, not one.** `Action`'s `beforeFormValidated`/`afterFormValidated` and Wizard `Step::beforeValidation()`/`afterValidation()` (`Wizard/Step.php:77,60`) are separate surfaces. And v5's only `prepareForValidation()` (`InteractsWithSchemas.php:395`) is a Livewire trait override, not an author hook, so the parity row's mapping onto Laravel's pair is an Oriel-side recipe rather than a correspondence.

## Decisions

**D1a — the `View` trio stays refused, and its SIZE is corrected rather than its reason.** The re-examination sized `Layout\View`, `View::make()` in a schema and `ViewEntry` at S each, as "one node emitting `{html: ...}` through the shipped cell shape and adapter". That path was measured and does not exist. The shipped belt is `allowSafeElements()` plus `AlignmentClassSanitizer`, which permits exactly four `oriel-align-*` class tokens (`src/RichContent/AlignmentClassSanitizer.php:46-51`) and no `style` attribute anywhere, because it is scoped to what a rich-text TOOLBAR emits. An author's Blade passed through it renders stripped of every class it wrote, so the S port would ship a hatch that silently breaks the markup it exists to carry.

Reaching this needs a SECOND belt, a wider allow-list for author-authored server templates. That is a new markup sink against a standing security instrument, so it is a design decision with its own checkpoint rather than a port. **The belt design IS the work, and it is unsized.** The rows keep `rejected` on the `CLAUDE.md` doctrine line, which was already the surviving reason and is now also the accurate one.

The general shape is worth keeping, because it is the mirror of ADR-0071's: there, a falsifier naming a v5 CAPABILITY was answered by reading v5 while its SIZE consequence had to be re-derived against Oriel's own seam. Here the falsifier was about v5 and did not fire, and the size fell over anyway, on the Oriel side, for a reason nobody had looked at.

**D1b — global search result actions were elected to be BUILT, and returned to filed on a measurement.** The maintainer elected the S-code subset against the recommendation, which is the right way round: an estimate should be tested by building. Two measurements moved it.

First, "label and url pairs" is a floor rather than parity. A returned Action renders through `Action::LINK_VIEW` into `link.blade.php`, whose props run to twenty (badge, colour, disabled, icon, iconPosition, keyBindings, target, tooltip, weight and the rest) with `toLinkHtml()` adding `wire:click` on top, so an S port lands `partial` and never `full`.

Second, and decisively, **Oriel's own structure refuses it, measured with axe rather than reasoned about.** Oriel draws results as `role="option"` inside `role="listbox"` (ADR-0052's combobox pattern, `OrielGlobalSearch.vue:407-427`). A probe placing one anchor in a result raised `[serious] Interactive controls must not be nested` on every option, with "Element has focusable descendants" naming the anchor. v5 has no such constraint because v5 uses no roles here at all: `global-search.blade.php` contains zero `role=` attributes and is a plain `<ul>/<li>` with an `<a>` and a sibling actions `<div>`.

This is ADR-0058's shape again, an ARIA structure closing a literal port, and Oriel's own accessibility gate is what forces the costed path. **SIZE: M, and the shape is named so a later session does not re-derive it** — move the popup from `listbox`/`option` to the APG combobox-with-GRID-popup pattern (`role="grid"`, one `row` per result, title and actions in separate `gridcell`s), the one popup role permitting interactive descendants while keeping `aria-activedescendant`. The alternative is v5's plain list with roving tabindex, which drops the combobox model ADR-0052 elected. FALSIFIER: if the grid popup cannot keep `aria-activedescendant` moving without a second keyboard axis, it is L.

The probe was reverted and the renderer's whole-tree diff is empty.

**D2 — the gap this bundle proposed to file was already filed, and the proposal nearly shipped a duplicate.** The hidden-column-search correction ends by naming "a separate and currently unfiled gap": Oriel's table columns have no author-declared `hidden()`/`visible()` condition. The maintainer elected to file it as a row, and it already was one, filed on 2026-08-18 by the same pass, hours after the sentence calling it unfiled was written. `docs/parity-summary.md` says so in its own dateline and was the thing that caught it.

Both stale sentences are corrected, the existing row carries today's re-verification, and the near-duplicate is recorded here rather than quietly dropped, because the parity document has already carried one contradictory duplicate row (the `columnSpan()` entry, found by the 2026-08-07 depth audit). **The sixth election's own lesson, that "filed" is a claim about the repository a command can settle, was paid for a second time in the session that closed that election.**

**D3 — the recipes are distributed into the topic files rather than gathered into one page.** Each recipe sits beside the feature it concerns: the two bulk-pipeline rows in `docs/10-tables/05-bulk-actions.md`, the lifecycle hooks and the outcome notification in `docs/06-actions.md`, and tenancy and authorization in `docs/16-resources.md`, where v5 keeps both. The cost, restating the ownership boundary in more than one place, is accepted.

**And the reconciliation arrived at its consumers in the opposite direction from the one predicted.** The election expected new recipes riding a narrowed mode. What was actually there was a STALE PREMISE in recipes written long ago: `docs/10-tables/05-bulk-actions.md` still read "Oriel never calls your handler, so there is no seam for the framework to filter anything on", the exact sentence ADR-0068 narrowed on the parity rows on 2026-08-19 and never carried into the documentation. The record and the docs had been disagreeing for eight days. That correction, not a new page, is what this bundle's ride-the-mode half actually was.

## What did not move, and why that is correct

**No status changed, on any of the twelve rows.** A documented recipe does not move a `rejected` row: `rejected` means a deliberate decision not to build, and documenting that the application can do the thing itself is the REASON for the decision rather than a change to it. The status vocabulary has no "documented" state, and inventing one to make a bundle look productive would be the rotted-summary failure this project has already paid for four times. Dashboard: 246 rows in, 246 rows out, every status identical.

## Part 0, and two defects fixed before any of the above

**The baseline was not green, and CI is what said so.** `oriel-playground` failed both workflows at `fb0a018`, ADR-0071's own commit, red on its first CI run while that session reported green locally.

The formatting half was mechanical. The other half was not, and it is recorded because the discipline generalises. `OrielActionsTest.php`'s bottom-left toast test scanned axe and failed on contrast 1.02 in CI while passing locally. A probe reading computed style on the frame `assertVisible` returns gives `opacity: 0` and a 73.7px translate: the scan was racing the toast's 400ms entry animation, during which every colour blends toward the page behind it, so foreground and background converge and the ratio collapses. Under `withoutMotion` the same probe reads `opacity: 1` and an identity transform on that same frame. **The settled state was never at fault**, which the same CI run proves independently: two other tests scan the same toast with `withoutMotion` plus `settledToaster` and pass. The fix applies that discipline, and a sweep of the commit found this was the only new axe scan missing it.

**The duplicate-id hazard, red-first, and worse than filed.** `OrielSelect` resolved its open-on-click element through `document.getElementById(useId())`, and `useId()` is unique per APP INSTANCE, so two Oriel apps on one page mint the same id. The pin mounts two selects and counts requests (ADR-0061 D1's rule-9 discipline, since the list looks identical either way). On HEAD the second mount fires zero requests **and the first fires two**, because both mounts' listeners bound to the first element: the filing predicted the inert half and not the doubled half. One sibling carried the same pattern, `OrielTagsInput`, found by a single grep over `src/` returning exactly two sites, and it is fixed in the same change with its own two-mount pin. Both now hold the input in a template ref.

One recorded claim was falsified on the way: `OrielTagsInput`'s comment said "a template ref does not resolve through the `ComboboxInput` as-child wrapping". True of a ref on the wrapper, false of a ref on the inner `TagsInputInput`, whose `$el` is the input.

**The masking comment is corrected honestly rather than deleted.** `select-breadth.test.ts`'s `afterEach` clears the document body, and its comment explained that a leftover duplicate id would swallow the next mount's listener. That was true, and it was describing a defect while reading as hygiene. The clear stays, and the comment now says which it is and names the pin that holds it fixed.

**The residue is filed rather than half-fixed.** The ids are still duplicated across app instances, so `<label for>` still resolves document-wide and the second field's label points at the first field's input. Fixing that means changing how ids are minted, and Oriel can only change its own: the vendored reka tree calls `useId()` too and rule 2 keeps it byte-identical, so a fix inside Oriel's adapters would leave reka's own ids colliding while claiming the class was closed. That is why it is filed with its measurement rather than swept.

## Amendment 2026-09-10 (the tenth election's verdict 4): the `useId` scope sentence, written

This record removed the consequence of the per-app `useId()` collision that had teeth, a listener resolved through `document.getElementById()` binding both mounts to whichever rendered first, and pinned the remaining collision with two-mount tests that assert the ids are identical before asserting the behaviour. The ids are still identical, so `<label for>` still resolves document-wide, and this record filed the honest resolutions: an Oriel-wide id minter plus a documented `app.config.idPrefix` requirement, or a decision that multi-app pages are out of scope, stated once rather than per component.

**The ninth election elected the second resolution and nobody wrote the sentence.** Its verdict 6 read "MULTI-APP-PER-PAGE IS OUT OF SCOPE, stated once. One documented sentence rather than 26 touched files", and the tenth election found that sentence existed nowhere: searched across all three repos' `docs/**`, all three CLAUDE.mds and `../oriel-vue3/src/index.ts`, with the comparable ADR-0052 D2 statement present at `index.ts:10,72` as the positive control proving the search worked.

**A verdict taken is not a verdict executed**, and that is the finding worth more than the task. The tenth election recorded the general form of it: this project's pool is reconciled against the records that file INTO it and never against the elections that resolve OUT of it, which is how one entry sat open for two days after its fix landed while this one sat decided and unbuilt for three.

Written 2026-09-10 in the two places the ADR-0052 D2 precedent puts such a statement, and nowhere else, because "stated once" was the verdict:

- `../oriel-vue3/src/index.ts`, as a header comment beside the export-set statement it is modelled on. That file is the package's public surface, so it is where a host reads what the package's mounted components contract to.
- `docs/03-rendering-schemas.md`, as a short section under "Rendering it in Vue", immediately after the `OrielRenderer` mounting example a reader would follow.

Both say the same thing: mount one Oriel app per page, because Vue's `useId()` is unique per app instance so two Oriel apps mint the same ids; a page needing two independent surfaces composes them into one app; and the alternative was refused because the vendored reka tree calls `useId()` too and rule 2 keeps it byte-identical, so a fix confined to Oriel's own adapters would read as complete while reka's own ids kept colliding.

The collision itself is unchanged and the two-mount tests still assert it. What changed is that the scope decision is now stated where a host will encounter it rather than living only in an election's verdict.

## Consequences

Twelve rows re-verified against current v5 and corrected where a fresh read moved them. Seven capabilities documented where an application owns them, two of those as corrections to recipes that already existed and had gone stale. Two sizings falsified, both by measuring Oriel rather than by re-reading Filament, and both replaced with a named shape a later session can elect. One elected build returned to filed on an accessibility wall its estimate could not have seen. One near-duplicate row caught by the guard that exists for it. Two shipped defects fixed, one of them a live hazard in two adapters.

The sixth election is closed.

Design rationale for what this record executes: the rejection re-examination (`../parity-reexamination.md`) and the sixth election (`README.md`).

## Amendment 2026-11-28: the action lifecycle hooks re-examined

D3 placed the recipe for the refused action lifecycle hooks beside the actions. Re-examined at the maintainer's request, the refusal's ground (the handler is the action) holds only where the application writes the handler; where Oriel runs the action (its resource and relation manager presets, a closure writing form state) it fails, and the six hooks with `halt()` and `cancel()` are built there (ADR-0166). The recipe for an application route stays: its first and last lines are its hooks.
