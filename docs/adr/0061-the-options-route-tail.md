# ADR-0061: the options-route tail

Status: accepted (fully executed across three sessions; bundle 8 shut 2026-08-13, one rung of the ladder taken on evidence)
Date: 2026-08-12
Supersedes: ADR-0031's preload-by-construction (D1, BREAKING)
Amends: ADR-0047 (the picker scope), ADR-0014 (the chart's chrome), ADR-0060 (the autosize migration note)

Filament v5 verified at **v5.7.6, commit `e220b31`**, confirmed current stable by version-sorting the remote tags (`git ls-remote --tags filamentphp/filament | sort -V`, nothing above it) and cloned at the tag. Every claim below was read from that tree. This is the same reference ADR-0056, ADR-0058, ADR-0059 and ADR-0060 cite, so nothing in the v5 half has decayed since 2026-08-05.

## The cluster reconciliation

The depth election sized bundle 8 as "five rows one level down the ADR-0031 seam". There are exactly five rows, across four domains, and the count is the only part of that sentence that survived contact.

| Election's name | The row | Outcome |
| --- | --- | --- |
| `preload()` as a third lazy mode | Forms: fields — Select relationship() | **SHIPPED**, `partial` → `full` |
| the relation-manager picker levers | Pages and panels — RelationManagers | re-annotated with D3's verdicts; a defect beside them fixed |
| `SelectColumn` async options | Tables: columns — SelectColumn | descoped, re-annotated with D2/D5 |
| `searchable(['cols'])` with `searchLabels()`/`searchValues()` | Forms: fields — Select searchable/async | descoped, re-annotated (it is three things, not two) |
| the create-option chrome | Forms: fields — Select createOptionForm() | descoped, re-annotated with D4 |

**Six corrections, and the first three change what the bundle could have achieved.**

1. **The bundle's ceiling was four rows, not five.** The RelationManagers row is `partial` for five reasons: `HasManyThrough`, reordering, nested-in-nested, `preloadRecordSelect()` and `recordSelectSearchColumns()`. Bundle 8 reaches the last two. Closing both leaves the row `partial`, so a slate reading "five rows" was reading five ITEMS and reporting them as five convertible rows.
2. **Row 2 is three deferrals wearing one name.** `searchable(['cols'])` is server-side SQL (`Select.php:1443-1469`). `searchLabels()`/`searchValues()` are client-side, on `CanBeSearchable`, feeding only the local `filterOptions()` filter that v5 does not run when a dynamic search is active — inert on the async path, exactly like the five `CanBeSearchable` members ADR-0060 refused on `CheckboxList`. And `allowHtml()` is a third the election never named. Shipping the two named ones would have left the row `partial` anyway.
3. **Row 4 names levers v5 does not have.** There is no `createOptionModalSubmitActionLabel()` and no `createOptionModalWidth()` on `Select` at v5.7.6 (verified twice, two patterns). Both are generic `Action` chrome (`CanOpenModal.php:266`, `:336`) reachable only through `createOptionAction(fn (Action))` — the seam ADR-0046 refused and ADR-0053 refused again. The row asked to port something whose seam was already a recorded refusal.
4. **Row 1 is under-read in the other direction.** v5's `SelectColumn` shares no concern set with the form `Select`; it carries about fifteen members of its own renamed vocabulary. "Async options" is the head of a surface.
5. **A capability with no row.** `SelectFilter` preloads unconditionally and its row reads `full` while saying "preload() satisfied by construction". Once `preload(false)` exists on `Select`, that becomes a divergence a `full` cell hides. Filed, not silently left.
6. **A defect all five rows are blind to** — see B1.

## B1 — the picker scope was a suggestion, not a boundary (red-first, shipped)

`modifyPickerQuery()` shaped exactly one path: `attachableOptions()`, the options route. The write path did not apply it. `handleAttach()` and `handleAssociate()` resolved submitted keys through a bare `$related->newQuery()->whereKey($keys)`, so **a manager that narrowed its picker still attached whatever key the client posted.**

That is ADR-0054's rule — a scoped options source is also the accepted set — broken on a shipped surface, and v5 is not behind it: `AttachAction`'s own handler re-applies `modifyRecordSelectOptionsQueryUsing` and resolves the record through the scoped query (`AttachAction.php:94-105`). Oriel was behind v5, which is the rarer direction and the reason this went red-first rather than into a backlog.

Both write paths now resolve through `pickableQuery()`, which is `modifyPickerQuery($related->newQuery(), '')`. **Detach and dissociate deliberately do not**: the scope governs what may ENTER the relation, never what may leave it, or a record attached before the scope existed would be stuck in the relation permanently. That asymmetry is pinned by its own test beside the two refusals and their positive controls.

The write path passes an EMPTY search, which is the same call the unsearched picker read makes, so an author's closure sees one shape rather than a special write-time case. v5 passes `null` there; Oriel's signature has no null to pass and the unsearched read already means `''`.

**Nothing in the workspace had ever overridden `modifyPickerQuery()`**, in any test or demo. The seam shipped in ADR-0047 with no consumer, and an unexercised seam is where this class of defect lives.

## D1 — preload semantics (BREAKING, shipped)

**What v5 does.** `preload()` lives on `CanBePreloaded.php:11`, defaults false, and is read only on the relationship options path (`Select.php:1065`, `1592-1599`, `1613-1619`), gating a `return null` that leaves the list empty until a search. Two of its behaviours are not reproduced:

- **Inert on a non-searchable select.** All three read sites short-circuit on `! isSearchable()`. v5 accepts `preload()` there and changes nothing. Oriel refuses an explicit `preload(false)` on such a field instead, naming the state.
- **A footgun on a static-options select.** v5's non-relationship branch (`Select.php:1596-1599`) flips `hasDynamicOptions()` true, costing a Livewire round trip on every dropdown open that re-fetches the identical array already rendered. Oriel refuses `preload()` without `relationship()` rather than reproducing it.

**The default is v5's, on the maintainer's election, and it is BREAKING.** ADR-0031 preloaded by construction. From here a *searchable* relationship select carries no options and needs `preload()` to get them back; a non-searchable one still embeds, because v5 does too and there is nothing to be lazy about when the whole list renders anyway. A lazy select with no resolvable endpoint is refused at serialization naming the three fixes, so the break is loud rather than an empty dropdown.

**Request discipline, and which half is parity.** The floor is v5's: the options request exists and is not made on mount. Everything past that is Oriel exceeding, and is labelled as such —

| state | mount | first open | re-open | search |
| --- | --- | --- | --- | --- |
| preloaded | 0 | **0** | **0** | debounced |
| lazy | 0 | **1** (empty term) | **0**, deduped | debounced; clearing restores the primed page from memory |

v5 re-requests the identical list on **every** open, with no cache keyed by anything (`select.js:1443-1494`), and its search path has no per-term cache either.

The `selectedOptions` edit-value guarantee gets *stronger* under lazy loading rather than weaker: with no options list at all, the server-resolved pair is the only thing that can render the current value, and it is still resolved through a targeted `whereIn` rather than by a fetch on mount.

**The wire flag is positive** (`lazyOptions: true`, absent when preloaded), because Vue coerces an absent boolean prop to `false` — the trap ADR-0027, ADR-0032 and ADR-0040 have each recorded.

## D2 — the boundary, per surface

The rule holds only where Oriel owns BOTH a re-resolvable source and a submit seam. Stated per surface rather than assumed:

- **Form `Select` — Oriel cannot check membership, and v5 can.** v5 adds `Rule::in()` by default from resolved option labels (`Select.php:1742-1812`), and for a relationship select those labels resolve *through* the `modifyQueryUsing` scope (`:831-869`, `:871-962`, with the eager-load shortcut itself gated on there being no scope), so an out-of-scope key is rejected at submit. Oriel has no submit seam at all: the form posts to the application's own controller and Oriel never invokes it. Membership stays the app's FormRequest, as ADR-0031 already required. **This is the reverse of this document's usual direction** — the thing v5 trusts less than Oriel does — and it is recorded as a boundary statement rather than left implicit.
- **RelationManager picker — Oriel owns both, and now enforces on both.** See B1.
- **`SelectColumn` — Oriel owns the seam, so membership must be re-derived rather than dropped.** Descoped, verdict kept: the whitelist re-derives from the column's own declared source (re-resolvable because it is a PHP declaration), and a column pointed at a bare author-supplied `optionsUrl` is refused at construction. That extends ADR-0054's refusal instead of eroding it: the refusal is about a URL the server cannot re-resolve, and the answer is to refuse the URL, not to drop the check.
- **`SelectFilter` — unchanged and correct.** Declared/relationship options keep the ADR-0012 whitelist; `optionsUrl` opts out with SQL binding plus `whereHas` as the floor (`src/Schema/Filters/SelectFilter.php:229-265@618febfa15`).

## D3 — the ADR-0047 residue

`preloadRecordSelect()` is a **port re-shaped onto the manager**: v5 does not delegate to the field's `preload()` either, it runs its own options closure eagerly and forces `dynamicOptions(false)` (`AttachAction.php:349-350`), and Oriel's equivalent is to serialize `attachableOptions($parent, '')` into the picker node while keeping the URL for search — `options` and `optionsUrl` coexisting on the one wire contract, no protocol change. `recordSelectSearchColumns()` is a **port onto the manager**, with v5's own OR group and v5's own refusal to traverse relationship paths (`generate_search_column_expression` reads a dot as SQL qualification; nothing joins for it). `recordSelectOptionsQuery()` was already shipped as `modifyPickerQuery()`. `tableSelect()` (AttachAction only; AssociateAction has no equivalent) is **filed, not refused**: it swaps the picker for a whole `TableSelect` field, which is a field type rather than a lever.

Both ports are descoped from this record's execution with the verdicts kept.

## D4/D5/D6

**D4.** The rule-10 mapping is the table in the reconciliation plus D3. On the maintainer's election the create-option submit-label and width setters ship as **Oriel-only extensions rather than ports**, and are mirrored onto the edit modal in a dated ADR-0053 amendment, because both modals render through one `optionModalNode()` path and a lever on one but not the other is a fork inside a shared seam. Descoped from execution with that verdict recorded.

**D5.** `SelectColumn` **participates** in the `createdOptions`/`updatedOptions` channels, on the maintainer's election. This goes past v5, whose `SelectColumn` has no create-option surface at all, and it needs a per-row identity story the cell-edit seam does not have today. It travels with the descoped row rather than shipping half.

**D6.** The mutation seam is the **preload discipline, observed as requests** — rule 9's own territory, since the rendered list is identical whether the page was fetched once, twice, or per open. Two candidates the mutant can confuse: a preloaded field that must fire zero requests on open, and a lazy field that must fire exactly one.

## Part 0b — the chart's chrome, and a miss that rendered as itself

Six strings, not the five the item named: `Value` (the point-chart column head) was hardcoded beside the others. They now ride the ADR-0014 bag, server-resolved, emitted **unconditionally** — a bag that appeared only in some locales would make the wire's SHAPE depend on the request's language, which is the thing ADR-0014 rejected. That is why `fixtures/nodes/chart.json` and `fixtures/pages/dashboard.json` both change; it is a protocol change to a node type, elected as such rather than taken quietly.

The loud half landed on `Component::chrome()` rather than on the chart, so every call site is covered by one check: Laravel answers a missing key with the key, so an unresolved chrome string used to reach the browser as the literal text `oriel::forms.select_loading`. It now throws where it is caused. **No existing key was missing** — the guard found nothing, which is the honest result to report for a guard.

`Series :number` is worth one line: no Oriel-built chart can reach it, because `Chart::dataset()` requires a label and always serializes one. It exists for a node assembled by something else, and its test says so rather than pretending the builder can exercise it.

## What shipped, and what the ladder took

Shipped: B1 (the picker scope defect), D1 (preload, breaking, core + renderer + playground migration), Part 0b, Part 0c.

Descoped, first rung first, each re-filed with its verdicts attached: `SelectColumn` async (D2/D5), the search-columns family (three deferrals, not two), the create-option chrome (D4), and the two picker-lever ports (D3). Nothing was descoped without its decision recorded, which is the difference between a rung and a gap.

## Dashboard

194 rows unchanged. full 129 → **130**, partial 25 → **24**, missing 1, rejected 25, oriel-only 14. Measured both sides with `dev/ParityParser.php` against the session-start commit.

---

# Completion, 2026-08-12 (the debts, and five corrections to this record)

A second session against this ADR. Filament re-verified at the same reference: **v5.7.6, commit `e220b31`**, confirmed current stable by version-sorting the remote tags again (nothing above it) and cloned at the tag. No version decay since the record above; the corrections below are all read-errors in this document, not upstream movement.

## The debts, cleared

**Part 0b — the visual pass this record owed.** agent-browser, light and dark, 1280 and 390, on both targets: the lazy-open select state and the translated chart data table. Measured rather than eyeballed — popover alignment and width against the trigger, viewport overflow, option row heights, `scrollHeight` against `clientHeight`, and document `scrollWidth` against the viewport. **No defects.** The listbox is trigger-aligned and trigger-width in all four combinations, sits inside the viewport, paints uniform 32px rows, and carries no spurious scroll extent; the chart tables are the sr-only accessible fallback with server-resolved headings and captions, zero `oriel::` keys leaked into the rendered text, and canvases that are either `role="img"` with a name or correctly `aria-hidden` decorative. An empty result is the honest one for a guard, exactly as Part 0b's own chrome guard reported.

One process note worth keeping: `agent-browser set viewport` needs a settle beat before the next `open`, or the page loads at the previous size and the review silently happens at 1280. The first pass here read `vw: 1280` under a nominal 390 and was re-run. This is the same failure mode the playground brief already records for the wrong subcommand, reached by a different route.

**Part 0c — the browser-layer request assertion.** The feature tests that shipped with D1 pin the SERIALIZED shape (options present for eager, absent for lazy). They cannot see the lifecycle, because the rendered list is byte-identical whether the page fetched once, twice, or on every open. Two browser tests now assert the requests off `performance.getEntriesByType('resource')` across **both transports** (`fetch` and `xmlhttprequest`), completing this record's rule-9 evidence:

| state | mount | first open | re-open |
| --- | --- | --- | --- |
| lazy (`owner_id`) | 0 | **1** | **1 total** — deduped |
| eager (`reviewer_id`) | 0 | **0**, with options rendered | — |

The eager control is its own test rather than an assertion in the first, because "fires no request" and "failed to open" are the same reading without a positive control; it asserts an option is actually painted beside the zero.

**Part 0d — the SelectFilter re-annotation, which inverted under verification.** See correction 5.

## Five corrections to this record

1. **`SelectFilter`'s preload is a PORT, not an Oriel-only lever, and the row was not `full`.** Correction 5 above filed the unconditional preload as a divergence, on the assumption that `preload(false)` would be an Oriel-only extension. v5 has the lever: `Filters/Concerns/HasRelationship.php:19,41,46` carries a real `preload()` defaulting to **false**, and `getFormField()` hands it to the underlying field at `SelectFilter.php:326`. A searchable relationship filter is therefore **lazy by default in v5 and opts in**, exactly like the field D1 realigned. Oriel preloads unconditionally with no switch, so a v5 author relying on the lazy default gets different behaviour and one writing `->preload()` gets a no-op. The seam is wholly Oriel's, which makes this an absent port rather than a justified divergence: the row moves **`full` → `partial`**, and the dashboard moves with it.

2. **`SelectColumn`'s vocabulary is 22 author-facing setters, not "about fifteen".** Correction 4 above and the parity row under-counted by omitting `wrapOptionLabels()`, `transformOptionsForJsUsing()`, `getOptionLabelFromRecordUsing()`, `getOptionLabelUsing()`, `optionsSearchDebounce()` and `forceOptionsSearchCaseInsensitive()`. The head of the surface is bigger than the head this record measured.

3. **The membership check has a second arm.** The parity row named one: a blank option label forces `Rule::in([])`. `SelectColumn::getRules()` (`:149-178`) has two — a **disabled** option forces `Rule::in([])` as well (`:175-178`). A re-derived whitelist that ports only the first arm would accept a value the column offered but disabled.

4. **v5's inline-edit path bypasses Model Policies, and says so.** `HasColumns::callTableColumnMethod()` carries an explicit security comment at `:83-86`: it "does not perform per-record policy checks. Inline editable columns called through here bypass Model Policies." This is the per-row threading V1 was to port, and it is a self-documented v5 security defect. Under the standing doctrine it is fixed rather than mirrored, which makes it a boundary statement the descoped V1 now inherits rather than a detail of its plumbing.

5. **`searchLabels()`/`searchValues()` are inert on the dynamic-SEARCH path only.** This record refused them as "inert on the async path". The gate is real (`support/resources/js/utilities/select.js:1806-1813` skips `filterOptions()` when `hasDynamicSearchResults`), but there is a **second call site at `:1485`** on the dynamic-OPTIONS path where `filterOptions()` does run — which is the shape of Oriel's own lazy select, options fetched and filtering local. Oriel filters on label only (`orielOptionsCombobox.ts:78` passes `option.label` and never `option.value`), and v5's defaults (`shouldSearchLabels = true`, `shouldSearchValues = false`) match that exactly, so `searchValues()` is a real absent capability on a path Oriel has, not an inert control. **On the maintainer's election the blanket refusal stands**; the reasoning is corrected here so the refusal rests on a true statement rather than a decayed one.

## D1 of the completion — `allowHtml()`, REFUSED with the seam named

The one design decision the descope ladder left open. Where it renders, at v5.7.6: the form `Select` and `SelectColumn` share one JS class, and `isHtmlAllowed` drives five raw `innerHTML` sites — the option-list item label (`select.js:582`), the single selected display (`:936`), the multi-select badge label (`:794`), the live label update after a state change (`:1097`), and the option-label update in the list (`:1136`). `CheckboxList.php:606-610` is the server-side twin (`<?= $label ?>` against `<?= e($label) ?>`).

**Nothing sanitizes any of it.** `Str::sanitizeHtml` appears nowhere on this path, and `CanAllowHtml.php:9-11` says so itself: the content "will not be escaped… never for raw user input without proper sanitization." So the v5-literal option was off the table before it was offered, under the doctrine that v5's security defects are fixed rather than mirrored.

Refused, for three reasons that compound:

- **Option labels are a data channel.** Oriel's relationship path resolves them straight out of a database column, so `allowHtml()` on a relationship select is a stored-XSS primitive whose trigger is a one-word setter.
- **The sanitizing door does not fit the socket.** Routing labels through the ADR-0057 `RichContentRenderer` costs a sanitize per option per render, and its output is block-level content — a `<p>` or an `<a>` — which is wrong inside a listbox option.
- **The safe port still imports an accessibility defect.** `sanitizeHtml` permits `<a href>`, and interactive content inside `role="option"` breaks the listbox pattern. Fixing that needs a second, narrower allowlist that is no longer the shipped door.

**The seam:** reader-facing HTML belongs on the display surfaces that already have the `html()` door, not in a listbox option. An author wanting decorated choices is asking for option descriptions, icons or badges — a different feature, on a surface that can carry them.

Two things v5 gets right here and worth crediting rather than only faulting: it strips tags into a plain-text `aria-label` on each option (`:559-566`) and on the badge remove button (`:820`).

## Confirmations carried, and what remains

Re-verified against current source, each HELD: **V1** (per-row threading is real — `HasColumns.php:81-121` rebinds `$column->record($record)`, and every async closure in `SelectColumn::toEmbeddedHtml()` carries `$recordKey`, `:951-966`); **V3** (both absent setters re-run personally with a working positive control — `createOptionModalHeading` matches 4 times, `createOptionModalSubmitActionLabel` and `createOptionModalWidth` match nowhere in `packages/`; the `multiple()` gate is real at `Select.php:288-292`, and "Create & create another" is exactly `$action->halt()` plus `$schema->fill()`, which is Oriel's `keepOpen()` plus a form reset); **V4** (`AttachAction.php:349-350` unchanged).

**The four verticals remain descoped**, their verdicts intact and now resting on re-verified premises rather than inherited ones. Bundle 8 stays open. The debts this record owed are paid, which was the precondition for building on it.

---

# V1 execution, 2026-08-12 (the options a row offers, and the boundary that follows)

The first of bundle 8's descoped verticals, built. Filament re-verified at the same reference: **v5.7.6, commit `e220b31`**, confirmed current stable by version-sorting the remote tags again (`v5.7.6` is the highest; nothing above it) and read from a clone at the tag. No upstream movement since the completion section above.

## Two premises re-verified, and one cite corrected

Both load-bearing claims this vertical was built on hold, and one of the two was cited at the wrong lines.

**The disabled arm is real, at `:170-175` rather than `:175-178`.** `SelectColumn::getRules()` is `packages/tables/src/Columns/SelectColumn.php:149-178` and has two arms that force `Rule::in([])`: a blank option label at `:159-164`, and a disabled option at **`:170-175`**. The range correction 3 above gives is the closing brace plus the base-rules return. The substance is unchanged.

Worth stating precisely, because it shapes what a port can even mean: **v5 never materialises an accepted set.** It resolves the submitted value's LABEL for this record (`getOptionLabel(withDefault: false)`, `:392-440`, flattening grouped options at `:404-417`) and uses `Rule::in([])` purely as an always-fail sentinel when that resolution comes back blank. Membership is proven by resolvability, not by comparison against a list.

**The Policy bypass is real three times over, and correction 4's cite names the read side.** `HasColumns::callTableColumnMethod()` carries the comment at `:83-86` exactly as quoted — but that method is the **read-side** dispatcher, the one the async option and label calls travel through. The **write** path is `updateTableColumnState()` (`:43-76`), which carries no comment of its own; its equivalents are `Columns/Concerns/CanUpdateState.php:12-16` ("do not automatically check Laravel Model Policies before saving. Only the `disabled()` state is checked") and `SelectColumn.php:42-44`, which offers `disabled()` as the mitigation. Grepping `authorize|Gate::|->can(|policy` across the whole write path returns nothing. So the claim is stronger than the record had it, and its citation is now the right one.

The write path's order, which the design below mirrors: resolve the record (`:55`), **bind it to the column** (`:61`), check `isDisabled()` (`:63`), validate (`:68`), only then write (`:75`).

## The vocabulary, triaged

Counted rather than estimated: `SelectColumn` declares exactly **22 fluent setters in its own class body** (`rg 'public function \w+\(...\): static'`), which is the number correction 2 names; `options()`, `disableOptionWhen()`, `selectablePlaceholder()`, `rules()`, `updateStateUsing()` and `enum()` come from the seven traits it composes on top of those.

Shipped here: the per-row `options()` source, `getOptionLabelUsing()`, an `optionsUrl()` of Oriel's own shape, and `disableOptionWhen()`'s **obligation** (recorded, below).

Filed with sizes: the searchable-cell family (`searchableOptions()`, `getOptionsSearchResultsUsing()`, `optionsSearchDebounce()`, `searchOptionLabels()`/`searchOptionValues()`, `forceOptionsSearchCaseInsensitive()`, `optionsLimit()`) at **M**, since it is one combobox-in-a-cell surface rather than six levers; the relationship family (`optionsRelationship()`, `preloadOptions()`, `getOptionLabelFromRecordUsing()`) at **M**; `disableOptionWhen()` at **S**; `rememberOptions()` at **S**; the chrome and presentation setters (`native()`, `position()`, `wrapOptionLabels()`, the five message strings) at **S**.

Not reproduced: `allowOptionsHtml()`, already REFUSED with the seam named in the completion section's D1, and `transformOptionsForJsUsing()`, which shapes v5's Alpine payload and has no Oriel analogue. **No inert control was found**: the ~12 widget setters are inert only under v5's `native` default, which is a configuration rather than a dead control, so the streak of refused-because-inert rows does not move.

## D1 — the endpoint shape: REUSE, elected

`SelectColumn::optionsUrl(string|Closure)`, asserted through the same `PlaceholderScope::Row` guard `updateStateUsing()` uses, so a placeholder other than `{key}` is refused the moment it is written. The renderer substitutes the row key through the same helper the cell edit already uses and fetches `GET {url}?search=` on the shipped `useAsyncOptions` composable in its ADR-0061 D1 lazy mode, so the dedupe, the throttle cool-off, and the ADR-0035 Part B failure classification arrive already built. **No new wire contract and no protocol change.**

What the route receives is the row key in the path and a search term in the query. How the server scopes it is the part worth naming: `Table::editOptions($columnName, $record, $search)` re-runs **the column's own declared source** with that record. So the route is one line in the application, and the list a reader is offered is the same declaration the submitted value is checked against. They cannot drift, because there is only one of them.

v5's own per-row transport carries exactly the same three things — column name, record key, search — through `callTableColumnMethod` (`SelectColumn::toEmbeddedHtml()`, `:951-966`, every async closure carrying `$recordKey`). Option (b), a new per-row contract, was therefore not reopened.

## D2 — the boundary as built

**A Closure `options()` source is per row.** It resolves once per cell with that row's record and rides the cell; the column carries `optionsPerRecord` and no list. An array source is untouched. The split is the one ADR-0033 L1 drew for a Closure `url()` and `urlPerRecord`, and it is v5's own predicate: `hasDynamicOptions()` is literally `$this->options instanceof Closure` (`:507-514`).

**The whitelist re-derives.** `validateEdit()` runs that same closure against the record being written to, so a value belonging to a different row is refused even though it is a perfectly real option of the column. The tests pin both halves — the refusal, and the same value accepted for the row that offers it — because a refusal without its positive control is indistinguishable from a narrower list.

**One deliberate divergence in what the closure receives.** `record` and the column, never `state`. v5 evaluates its options against the SUBMITTED value at validation time (`CanBeValidated::validate()`, `:64-80`, swaps the state accessor to the raw input), so a closure keyed off `$state` there approves whatever it was handed. Oriel injects the record only; a closure declaring `$state` fails loudly at evaluation. This is the parity-is-the-floor line: v5's shape would have made the check decorative for anyone who wrote the obvious closure.

**Both v5 arms, dispositions separately.**

- The blank-label arm is **BUILT**, as an unresolvable value: out of the row's set is out.
- The disabled arm is **RECORDED, not built.** Its setter is `disableOptionWhen()`, from `Filament\Forms\Components\Concerns\CanDisableOptions` (composed at `SelectColumn.php:46`), and Oriel has no disabled-option concept on any select. **The obligation travels with that future feature**: whoever ships `disableOptionWhen()` must subtract disabled options from the accepted set in the same change, or the whitelist will accept a value the column offered and disabled. Filed at S with this arm linked.

**Refusal semantics, observed.** Out of the row's set raises `ValidationException` → the ADR-0033 D4 `422 {message, errors, oriel?}` → the cell rolls back and a toast speaks. Unchanged from D2's original shape; what changed is which set it is checked against. The browser layer reaches it the way a reader really can — a page that went stale while the row moved underneath it — because the listbox itself cannot offer an out-of-row value.

**Three construction refusals for the lazy url**, all naming their fix: no `options()` source behind it (ADR-0054's rule extended, and the reason this vertical exists), a table-wide array behind it (already shipped once for the whole table, so a per-row fetch costs a request and saves nothing), and no `{key}` in it (every row would ask the same question). They fire at **serialization** rather than in the setter, because each is about a COMPANION declaration and a fluent chain offers no earlier decidable point — the placement ADR-0061 D1 already used for the lazy select with no resolvable endpoint. The maintainer elected that placement over a paired-argument API and over a two-setter cross-check that could not catch the real case.

**The Policy divergence, stated rather than implied.** v5's inline edit bypasses Model Policies and says so in three places. Oriel INHERITS the application's authorization instead of mirroring the gap: the cell edit and the options fetch are both ordinary routes inside the app's own middleware, so a Gate, a Policy, or a FormRequest is reachable where v5's Livewire RPC has none. That is the app's to apply, exactly as ADR-0033 D2's last clause says. What this package guarantees is the whitelist, not the authorization — and the demo, like v5, relies on scoping rather than a Policy call, which is stated here rather than left to be assumed either way.

## The BREAKING signature, HELD

```php
public function validateEdit(string $columnName, mixed $value, mixed $record): mixed
```

Required, not defaulted. An optional record would have been additive and would have left exactly the hole this closes: a caller who omitted it would silently get a table-wide whitelist back. `mixed` still admits an explicit `null` for a table whose editable columns all declare table-wide options, and a per-row column reached with `null` throws — a wiring bug rather than traffic, which is the posture `OptionResult::make()` already takes toward a missing token.

**Migration.** Every `validateEdit($column, $value)` becomes `validateEdit($column, $value, $record)`: two playground controllers, which already had the bound record in hand, and eight core test call sites. A Closure `options()` list stops serializing once at column level and serializes per cell instead, which moved one core test's expectation and no author-written code. No frozen fixture changed.

## D5 — the channel, and the minting site the maintainer elected

The recommendation was to ladder this with the dependency recorded: the channel is token-routed by construction (`OptionResult::make()` refuses a tokenless request, ADR-0046), a token is minted only by whatever opens a create or edit modal, and a `SelectColumn` cell had no such surface — which is D4's chrome, descoped. **The maintainer elected to ship the minting site**, so it ships.

`createOptionForm()`, `createOptionUrl()` and `createOptionModalHeading()` on the column, the ADR-0046 names unchanged. The fields ride the serialized `createOption` object rather than a named slot, because a Column is not a Component and has none. ADR-0046's two guards are restated at cell scale. This goes past v5, whose `SelectColumn` cannot create at all.

**Where the affordance sits, and the two measurements that decided it.** It shipped inside the listbox, on the reasoning that a 32px cell has no room beside the trigger and that a real `<button>` was the honest control (an option that opens a modal instead of selecting itself would announce as a choice and then not behave like one — the objection that kept interactive content out of `role="option"` in the completion section's D1). **Both halves of that were wrong, and only measuring the open cell said so.**

- Axe on the open cell reports a **critical `aria-required-children`** violation for a `<button>` inside `role="listbox"`: a listbox's children must be options, whatever the button is for.
- The vendored `SelectContent` renders its slot **inside** reka's scroll viewport, so on a fifty-option list the affordance sat at y=2017 in a 900px viewport — present, focusable, and unreachable without scrolling past every option.

It now sits **beside the trigger**, which is the shape `OrielSelect` already uses for the form field, so one vocabulary serves both surfaces. Measured after the move: `aria-required-children` gone, the button 32px and optically centred against a 28px trigger inside its own 226px cell, and the row still one line high at 49px. The listbox still closes before the dialog opens, because reka marks the rest of the page `aria-hidden` while a select is open and a dialog inside that region is unreachable.

What remains on the open cell, measured rather than assumed: `aria-hidden-focus` (serious, 17 nodes) and `scrollable-region-focusable` (serious, 1 node), both properties of the vendored reka select that apply identically to the form field, plus two moderate host-level findings (`page-has-heading-one`, `region`). The suite's open-select scan stays the documented skip it has been since ADR-0033. On the scroll-region finding: the listbox IS keyboard operable — arrowing forty items deep keeps the highlighted option inside the painted box, verified live — because `item-aligned` mode repositions the content rather than scrolling it, which is what axe cannot see.

A created pair joins the list and is then COMMITTED through the cell's own edit endpoint, which is what makes it an edit rather than a local decoration — and the per-row whitelist still governs it, so an option the app created but the row does not offer is refused and the cell rolls back. Both handlers are registered against one token, so the KEY a pair arrives on decides append-or-relabel, which is ADR-0053's rule unchanged. **The two-candidate staging is two cells**: the pair reaches the one that minted the token and its neighbour does not move.

`updatedOptions` reaching a cell is consumed but cannot yet be MINTED from one: an edit-option url needs both the row key and the option's own key, and `{key}` already means the row on every column url. That collision is filed with the edit surface rather than resolved by inventing a second placeholder token in passing.

## Two defects the live pass found, and neither test layer could

Both were invisible to a green suite, which is why rule 3(b) exists.

**The affordance's placement**, above: a critical a11y violation and an unreachable control, found by opening the cell and measuring it.

**The row's new option set was discarded.** A committed edit's response carries the cell the server re-serialized, and for a per-row select that includes the options the row offers NOW — a status that has just become active offers a different transition set than it did a moment ago. `useCellEdit` extracted only the VALUE from that response and dropped the rest, so reopening the cell showed the stale list until a real navigation. The feature test asserting the response's shape passed the whole time, because the server was doing its half correctly: this is exactly the payload-versus-effect gap rule 9 names, met from the other side. The composable now exposes the answering cell, a real re-serialization clears it, and the select cell prefers it. Pinned at both layers, and observed live: planned offers `Planned | Active`, and after committing Active the same cell offers `Active | Done` with no navigation.

## Layers, and one boundary between them

The two per-row option states (a list in flight, and a row that offers nothing) live inside reka's portal, which renders only while the listbox is really open, and emitting `update:open` on the root does not open it. So the renderer layer pins the requests, the sources and the labels they produce, and the two words are asserted in the playground browser suite where the listbox opens for real. Recorded because it is the kind of split that otherwise reads as a gap.

## Dashboard, and the honest reading of it

rows 194 → **195**, full 129, partial 25, missing 1, rejected 25, oriel-only 14 → **15**. Measured both sides with `dev/ParityParser.php` against the session-start commit; `b+d+f+h+j = 195`.

**No status moved, and that is the correct outcome rather than a disappointing one.** The `SelectColumn` row was `partial` before this vertical and is `partial` after it, because the searchable-cell family and the relationship family are still absent — that is most of the 22-setter vocabulary, and this vertical was the async, threading and boundary slice of it rather than the whole surface. A row is the unit of the dashboard, so a vertical that closes part of a row moves its annotation and not its status. The bundle-8 lesson about counting ITEMS as convertible ROWS is the same lesson one level down.

The single row that appears is the D5 capability, filed `oriel-only` because v5's `SelectColumn` cannot create an option at all. Bundle 8 stays open with three verticals to go.

---

# Bundle 8 SHUT, 2026-08-13 (V2, V5, V4, V3)

The four descoped verticals, built in ascending order of how much shipped
machinery each touched. Filament re-verified at the same reference: **v5.7.6,
commit `e220b31`**, confirmed current stable by version-sorting the remote tags a
fourth time (`v5.7.6` is the highest; nothing above it) and read from a clone at
the tag. No upstream movement.

## Confirmations, and two premises that did not survive

Every kept verdict was re-read against source before it was built. Three held
outright, one held with its cite corrected, and one collapsed.

**V2 HELD, plus a scoping fact the record never stated.** The SQL is
`Select.php:1443-1469`, applied from **exactly one site** (`:1011-1014`, the
relationship options path). So `searchable(['cols'])` on a *static-options* select
sets columns no SQL ever reads: inert, and refused here rather than reproduced,
the same posture D1 took toward `preload()` on that surface.

**V5 HELD, chain confirmed end to end.** `SelectFilter::getFormField():326` hands
`preload()` to the field; `:338` hands it an options closure; and the filter's own
`getOptionsFromRelationship()` (`SelectFilter.php:394-411`) *delegates* to the
field's, which returns `null` when searchable and not preloaded
(`Select.php:1063-1067`). A real delegation, not a decoration.

**V3 HELD, third verification.** `createOptionModalSubmitActionLabel` and
`createOptionModalWidth` match nowhere in `packages/`, against
`createOptionModalHeading`'s four matches as a working positive control.

**V4 HELD, and D3's reading of v5 is CORRECTED.** D3 said v5 "runs its own options
closure eagerly and forces `dynamicOptions(false)`" (`AttachAction.php:349-350`).
The lines are right and the branch is inverted: `:350` is
`isRecordSelectPreloaded() ? null : false`, so the `false` is forced on the
**not**-preloaded branch. A preloaded picker passes `null`, falls through
`hasDynamicOptions()` to `Select.php:1601` (`options instanceof Closure`, true
because `:349` passes one), and therefore **re-fetches its list on every open**.
The elected shape still holds — Oriel's no-refetch is already D1's recorded
divergence — but it rested on a backwards premise. v5 also caps its eager list at
`optionsLimit` (`:237-239`), which the record did not mention.

**"Create & create another" COLLAPSED, and it is the one rung the ladder took.**
The row called it composition over `extraModalFooterActions()` plus `keepOpen()`
plus the `createdOptions` channel. Two of the three parts do not fit. `keepOpen`
is a property of the MODAL, snapshotted into the modal context at provide time
(`OrielModal.vue:280` passes `keepOpen.value`, a plain boolean), so it cannot make
one submit close while another stays open; and `extraModalFooterActions()` renders
ordinary `Action` nodes with their own urls, not a second submit for the form
beneath them. A faithful port needs a per-submit close decision threaded from the
button through the modal into the form's success handler: new machinery on a
shipped seam. Descoped on that evidence, with the finding filed so the next
session sizes it from the code rather than from the row.

## V2 — one dialect for a dotted column

`searchable(bool|array|Closure)` takes v5's overload and argument meaning. The
columns are SQL and never reach the wire, because a client that knew them could
not use them. The compiler is new and SHARED — `Schema/Support/OptionSearch` —
because V4b asks the same question of the same kind of query, and one dialect for
both was the maintainer's election over v5's two.

**v5 keeps two dialects and both are broken for a relation path.** Its form select
passes a declared column straight into an expression that reads a dot as SQL
qualification (`Select.php:1457`); its picker qualifies the string FIRST
(`AttachAction.php:260`), so `author.name` becomes `related.author.name`. Nothing
joins for either. Oriel resolves a dot the way its own table search already does
(the `RelationPath` walk of ADR-0055 D1): a relation head traverses, a JSON-cast
head compiles to the arrow form, anything else is refused naming both. That is a
superset of v5, not a departure from it.

**Escaping is a second divergence, and it is a fix.** The term is passed through
`addcslashes($search, '%_\\')`, which v5 does on neither surface, so a v5 reader
searching `%` matches every row.

Three refusals: `searchable([])` (v5 accepts it and its empty OR group matches
everything), columns with no `relationship()` behind them, and columns beside
`getSearchResultsUsing()` whose closure owns the whole search.

## V5 — the port that needed two things the row did not predict

The lever is small. What it rested on was not.

**The filter had no server-side search at all.** `searchable()` was a client-side
filter over preloaded options and `optionsUrl()` was author-supplied. A lazy
filter needs an endpoint that answers `?search=`, so the filter grew one
(`searchResults()`), over the V2 compiler and the same `modifyQueryUsing` scope
its preload uses — so the list a reader is offered and the list the preload would
have embedded cannot drift.

**The resource options route had to reach filters.** `prepareAsyncOptionUrls()`
walked action-schema selects only, and `searchOptions()` consulted the form and
the table's action schemas. Without extending both, the breaking default would
have refused **every** `relationship()->searchable()` filter with no fix an author
could reach — which is not a loud break, it is a broken package. The field has had
this affordance since ADR-0031 D2; the filter has it now, consulted after the
selects so an existing field keeps a name it already owns.

**Two divergences from v5, both deliberate, and the second is a defect I
introduced and caught.** `optionsLimit()` caps a search page and NOT the preload,
where v5 caps a searchable eager list (`Select.php:1145`): Oriel's preloaded list
doubles as the ADR-0012 D3 membership whitelist, which v5 has no equivalent of, so
truncating it would refuse values the filter really offers. And the whitelist gate
is now **completeness** rather than "has no `optionsUrl`" — because injecting a
route into every searchable relationship filter would otherwise have silently
stripped the check from *preloaded* filters too. Both are pinned by tests named
for them.

**A consequence recorded rather than absorbed.** A lazy filter has no complete
list, so it applies an unknown key and matches nothing where the whitelist used to
ignore it. A stale URL value therefore shows an empty table rather than every
record. That is the ADR-0031 D7 posture an `optionsUrl` filter already had,
reaching a surface that previously had a whitelist.

**A defect only the browser layer could find.** With no options on the wire, the
active-filter chip read `Team: 4` — the raw key — where it had read
`Team: Platform`. That is ADR-0031 D5's edit-value guarantee, and it now reaches
the filter as `selectedOptions`: the applied value's own pair, resolved through a
targeted `whereKey` at serialization. Resolved in `Table::resolveProps()` rather
than in `toArray()`, because the applied value is not known until after
`toArray()` has run. The option list consults it too, so reopening the panel shows
which option is selected even when the fetched page omits it.

## V4 — two levers, and two defects beside them

`$preloadRecordSelect` and `$recordSelectSearchColumns`, static properties beside
`$recordTitleAttribute`. v5 puts both on the ACTION and declares each twice
(`AttachAction` and `AssociateAction` carry identical copies); Oriel puts them on
the manager, which is what knows the relationship, the route and the scope, so one
declaration serves both families.

The preloaded picker carries `options` AND `optionsUrl` on one node, which is
exactly the shape D3 predicted and needs no protocol change: the field declares no
`relationship()`, so its own lazy gate never fires and there is no `lazyOptions`
flag to reconcile. The embedded list is literally `attachableOptions($parent, '')`,
so the already-attached exclusion and any `modifyPickerQuery()` scope travel with
it, capped at `getPickerOptionsLimit()`. Unlike the filter's preload that cap is
safe, because the picker's accepted set is re-derived from the scope on submit
(B1's `pickableQuery()`) rather than read off the embedded list.

**Two defects fixed in the same change, both visible only by reading the picker
beside the field it was meant to mirror.** The search term was interpolated raw,
so a reader searching `%` matched every attachable record where
`Select::searchResults()` had escaped since ADR-0031; and the column was passed
unqualified beside a `whereNotIn` subquery over the relation. Both are gone
through the shared compiler.

## V3 — one pair of levers, on both modals

`optionModalSubmitActionLabel()` and `optionModalWidth(Width)`, recorded in a
dated ADR-0053 amendment because what they amend is D2's decision that both
modals render through one path. One setter rather than a create/edit pair: v5
offers neither name, and given a free choice, a select declaring only one of the
two forms is the common case, so doubling them would make such an author name the
modal they do not have.

Width rides the same wire key and the same `Width` enum an Action's
`modalWidth()` uses, so `OrielModal` maps it unchanged. The create modal
serializes both keys **only when declared**, because its submit label already
falls back to its own `label` and a serialized default would be the same string
twice — which is also why no frozen fixture moves.

## The layout defect V5 caused, and rule 3(c)

The filters popover had `max-height: none` and `overflow-y: visible`. Adding V5's
eager twin made five filters, which pushed the panel 69px past a 900px viewport:
the last filter's option rows were painted, focusable, and **unreachable**,
because a fixed popover cannot be scrolled into view by the page. Presence passed.
Axe passed. Only measuring the box said so. It now takes the height reka
publishes (`--reka-popover-content-available-height`) and scrolls inside it,
pinned by a geometry assertion rather than a class check.

## Dashboard, and the honest ceiling

rows 195 unchanged. full 129 → **130**, partial 25 → **24**, missing 1, rejected
25, oriel-only 15. Measured both sides with `dev/ParityParser.php` against the
session-start commit; `b+d+f+h+j = 195`.

**One row converted, and the bundle's real ceiling was one.** Only `SelectFilter
with relationship binding` reaches `full`. The other four rows this bundle touched
stay `partial` for reasons that were always outside it: `Select searchable/async`
keeps two refusals (`searchLabels()`/`searchValues()`, `allowHtml()`), `Select
createOptionForm()` keeps create-another, `SelectColumn` keeps most of a
22-setter surface, and RelationManagers keeps three of its five reasons. The
election sized this bundle at five convertible rows, the first session corrected
that to four, and execution corrects it to one. That is the same lesson one level
further down: a row is the unit of the dashboard, and a vertical that closes part
of a row moves its annotation rather than its status.

**Bundle 8 is SHUT.** Every vertical it named is now built, refused, or filed with
its verdict and its evidence attached.

## Amended by ADR-0145 (2026-10-19)

`preload(false)` on a field where nothing could be lazy is a no op rather than a refusal, and `modifyRecordSelectOptionsQuery()` is v5's name for the attach and pick query hook, with `modifyPickerQuery()` kept as a delegated alias.

## Amended by ADR-0147 (2026-10-20)

ADR-0147 D38 extends the resource options route to pages. `Page::route()` registers `GET {uri}/_oriel/options/{orielField}/{orielRegion?}` beside its GET and POST, under the same middleware, and a routed page binds the async selects and lazy filters of its content and of each region to it, refusing two forms or tables of one scope that serve one field name. What is served, and how (forms and tables only, a form's record and operation applied, a row action's select through `?action=&row=`), is the resource's rule, unchanged.

The disabled arm recorded at line 210 is built. ADR-0147 D40 adds `disableOptionWhen()` to Select, Radio, CheckboxList and ToggleButtons, and the obligation this record attached to it is met for the form fields: a disabled value is subtracted from the derived `in:` whitelist, and under `boolean()` the field derives `in:` of the enabled values beside `boolean`. On an open option set (a relationship, an options endpoint, a search closure) there is no whitelist to subtract from, so the setter is refused there.
