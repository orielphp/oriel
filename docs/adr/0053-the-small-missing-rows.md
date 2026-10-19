# ADR-0053: The small missing rows

Status: accepted (2026-08-06)

## Context

Bundle 2 of the fourth parity election: four rows, elected as one bundle because no design decision sat between them. `defaultKeySort`, the `Select` `editOption`/`manageOption*` family, `CodeEntry`, and the per-row conditional field inside a repeater that ADR-0048 deferred. All four were surfaced from the regenerated inventory during the election rather than from the slate presented, which is the second time regenerating first changed what got elected.

Each item is its own vertical and each landed independently. The bundle carried one real design decision (where a code entry's highlighting happens) and one confirmation (whether ADR-0048's elected reading still described the renderer).

## Research decay: Filament v5, re-verified

Re-verified at **v5.7.5** (releases API, published 2026-07-31), the version ADR-0052 also cites. Every claim below was fetched from source at that tag rather than inherited.

| Fact | Source |
| --- | --- |
| `defaultKeySort(bool \| Closure $condition = true)`, property `$hasDefaultKeySort = true`, reader `hasDefaultKeySort()`. `isDefaultKeySortDisabled()` and `defaultKeySortColumn()` do NOT exist | `packages/tables/src/Table/Concerns/CanSortRecords.php` |
| The key order is appended by `applySortingToTableQuery()` whether or not any sort is active, at the ACTIVE SORT DIRECTION, and skipped when an existing order already targets the key by qualified name or by the bare name behind the last dot | `packages/tables/src/Concerns/CanSortRecords.php` |
| **`editOptionUsing()` does not exist.** The setter is `updateOptionUsing()`. Present: `editOptionForm()`, `editOptionAction()`, `editOptionModalHeading()`, `fillEditOptionActionFormUsing()`, `manageOptionForm()`, `manageOptionActions()` | `packages/forms/src/Components/Select.php` |
| The edit modal fills from a FRESH read: `->fillForm(fn (Select $c) => $c->getEditOptionActionFormData())` over `fillEditOptionActionFormUsing`, whose relationship default is `getSelectedRecord()?->attributesToArray()`, itself a real relationship query | same file |
| After a successful edit only `refreshSelectedOptionLabel()` runs: it dispatches a `window` event keyed by livewireId plus statePath, whose listener clears a cached label and fires a SECOND RPC to re-read it. The state is never touched, so the key does not change | same file; `packages/support/resources/js/utilities/select.js` |
| **The edit family is entirely absent under `multiple()`**: `getEditOptionAction()` returns `null` when `isMultiple()`, and the JS label-refresh listener is gated off too. No per-chip edit exists | same file and JS |
| There is no `editOptionModalSubmitActionLabel()`; the submit word is the hardcoded `Save` | same file |
| `CodeEntry` highlights SERVER-side in PHP: `implements HasEmbeddedView`, `new Phiki; $phiki->codeToHtml($state, $grammar, ['light' => …, 'dark' => …])`. No blade view, no client highlighter. Surface is `grammar()`, `lightTheme()`, `darkTheme()`, `jsonFlags()`, plus `CanBeCopied` | `packages/infolists/src/Components/CodeEntry.php` |
| Both themes render in ONE pass: the first theme as inline styles, the others as `--phiki-dark-*` custom properties, swapped by `@variant dark` in Filament's own stylesheet | same file; `packages/infolists/resources/css/components/code.css` |
| A repeater row is a CLONE of the one declared child schema bound to its own state path: `getChildSchema()->statePath($itemKey)->…->getClone()` per row, so two rows legitimately render different fields | `packages/forms/src/Components/Repeater.php` |

### Two inert or broken v5 controls, taking the streak from fourteen to sixteen

- **`phiki/phiki` is an undeclared dependency.** `CodeEntry` hard-depends on `Phiki\Phiki`, `Phiki\Grammar\Grammar` and `Phiki\Theme\Theme` at render time, and the package appears in the `require` of NONE of `filament/infolists`, `filament/support`, `filament/schemas` or the published `filament/filament` (all four checked directly). It is a `require-dev` of the monorepo. A vanilla install rendering a `CodeEntry` gets `Class "Phiki\Phiki" not found`. Oriel declares it.
- **No line-number affordance despite library support.** phiki renders a gutter through `withGutter()` / `startingLine()`, and `CodeEntry::toEmbeddedHtml()` calls neither and exposes no method for it. Not reproduced here either: the omission is v5's exposed surface, and inventing a name Filament does not have is the line the doctrine draws.

## Decision

Locked at a maintainer checkpoint under the ADR-0016 protocol v3, two rounds as announced. Round 1: D1, D2, D2b, D3. Round 2: D4, D5, D6. The maintainer elected the recommendation at D1, D2, D3, D5 and D6, and **overrode it at D2b**, taking the BREAKING symmetric wire shape over the additive asymmetric one.

### D1: The code entry highlights on the SERVER, through v5's own library

Elected over a client-side vendored highlighter and over shipping a plain `<pre>` with highlighting filed.

`phiki/phiki` becomes a dependency of this package and `CodeEntry` highlights at serialization. Three things decided it. It is what v5 does, so `grammar()`, `lightTheme()` and `darkTheme()` port by name over v5's own enums rather than acquiring a second vocabulary. The renderer bundle grows by nothing. And the dual-theme output means light and dark come from ONE payload with a CSS swap, which is the arrangement ADR-0010 already uses for every other token.

**The wire rule this bends, named and bounded.** The cell is `{code, html}`, and `html` is markup. That is the first generated markup in the protocol, so the boundary is stated rather than assumed:

- It is highlighter-GENERATED from the record's own state. phiki escapes every token's text and emits only `<pre>`, `<span>`, `class` and `style`. Asserted, not argued: a `<script>` in the state arrives escaped, in core and in the renderer alike.
- It is never an author-supplied passthrough. Nothing on `CodeEntry` accepts markup, and no other node type has such a prop. `code-entry` is the only type whose adapter uses `v-html`, and the one call site carries the statement.
- What it bends is the protocol's data-not-markup habit, not a privilege boundary. An SDUI server already decides every element on the page (ADR-0011 D3 draws the boundary that matters, and it is elsewhere).

The cell carries the RAW code beside the markup because `copyable()` copies the code: a reader copying a snippet wants the snippet, not spans.

**One thing the browser layer decided rather than the design.** The scroll container is a focusable wrapper of ours, not the generated `<pre>`, because axe fails a keyboard-unreachable scrollable region at serious and generated markup cannot be given a `tabindex` from here.

### D2: An edited option REPLACES a pair, on its own key

Elected over a mode on the shipped `createdOptions` payload.

`UpdatedOption::make($value, $label)->send()` flashes to an additive `updatedOptions` key beside `createdOptions`. The token routing, the shape guard and the refusal move to a shared `OptionResult` base rather than being written twice, which is what makes this ONE channel with two message types rather than a channel and a lookalike. The shipped `createdOptions` payload is byte-identical to ADR-0046's.

Two keys rather than one with a mode, because appending a pair and replacing one are different instructions to the field, and a payload under a key that says `created` while meaning `updated` reads wrong permanently.

**The key is load bearing, and a test is what made it so.** The first implementation routed by TOKEN alone, so the arriving key did no work and the distinction was cosmetic — a test written on the assumption that the key decides is what caught it. Both handlers are now registered per token and the arriving key picks one, so a route that CREATES a record where an edit was expected appends the record it really created.

**Consumption re-commits.** The value does not change (v5's semantics: its edit action never calls `state()`), so the replace re-runs `commitModel()` with the value already held. That is deliberate rather than a no-op: the pair the reader is looking at has changed, so a stale verdict retires and a `live()` field re-checks, exactly as ADR-0046's consumption does.

**Both presentations cache the rendered label, and neither re-derives it from a label change.** reka's `SelectItem` captures its `textValue` once at mount; its `ComboboxInput` re-runs `displayValue` only from `resetSearchTerm`, which fires on a selection or a close. An edit changes no value, so nothing either listens to moves. The control is therefore keyed on an edit revision and remounts. This is the narrowest fix available, and it is what v5 does one layer over: delete the cached label and re-read it, except that v5's re-read is a second RPC and this has the label in hand.

**The fill is the prefill seam.** `editOptionUrl()` carries `{key}`, the client substitutes the selected value, the modal GETs that url on open (ADR-0018 A2) and submits to the same one. So one route states both halves of an edit, and v5's actual property survives without a live component: the values are read FRESH rather than replayed from client state. The payload is the field values flat, which is the shape the seam already speaks — a first attempt wrapped them in `data` and the feature test asserted the wrap, so both were wrong together and only the browser layer disagreed.

### D2b: Both option forms ride named slots (BREAKING, elected against the recommendation)

`createOptionForm()`'s fields used to serialize as the select node's own `children`. Both forms now ride `slots`: `create-option` and `edit-option`.

The recommendation was the additive asymmetric shape (create in `children`, edit in a slot) and the maintainer took the breaking one on symmetry. What breaks is the WIRE: `fixtures/nodes/select-create-option.json` is rewritten and a renderer reading `children` finds nothing. The authoring surface is unchanged, which is why the migration is a renderer concern rather than an application one. Filament has no wire, so v5 is no tiebreaker here.

### D3: `defaultKeySort` is v5-literal, and ADR-0038 O1 survives it

Elected over narrowing it to tables that state an order.

`defaultKeySort(bool|Closure $condition = true)`, default TRUE, appending the model's qualified key behind whatever order the table resolved, in the direction of the active primary, skipped when an order already reaches the key (both of v5's checks ported).

It appends even when the table states NO order, and that does not weaken O1. O1 promises that a table with nothing to state does not REORDER the base query, and nothing here reorders: `reorder()` is still reached only by a table with an order of its own, a relation's `->latest()` keeps the first slot, and the key settles only the rows it leaves tying.

The hazard of turning it off is documented where an author reads it, because it is the whole reason the default exists: an order that is not total can list a tying row on two pages or on neither.

**Two demos were resting on exactly that instability**, which is the evidence the feature was worth shipping rather than an inconvenience. A filter pin's row order came from whatever sqlite returned for three rows sharing a `created_at`, and the notification demo's four rows tied the same way — with a UUID primary key, the tiebreaker makes that order stable and arbitrary, so the demo data now states its own order.

### D4: The per-row conditional was THREE defects, and the record's own description was the first

ADR-0048 filed this as an M with an elected reading. The reading held; its premise did not.

**The filing said the renderer describes every row from the one blank template.** That is true only of rows with no expanded node: `seedFromWire()` has always described each seeded row from its OWN node, so two rows of differing shape rendered correctly on a first load. Confirmed by probe before executing, per the checkpoint's instruction, and the correction made the item cheaper than an M.

What was actually missing:

1. **Nothing re-read the wire after the first render.** A per-row conditional flips on a reactive round trip, which arrives as an `only: ['envelope']` patch of exactly that subtree (ADR-0048 D1). The collection now re-describes each item's SHAPE by position when the wire changes, keeping ids, collapsed state and rows. Shapes from the response, values from the client, because the reader may have typed since the request left and a `$set` write has its own channel.
2. **No `live()` field inside an item ever announced itself.** A repeater's child writes into its row and the collection commits the ARRAY, so the only name the form saw was the array's, and no repeater is itself live. The nested context now forwards the child's own name through a `liveChanged()` hook — AFTER the commit, because emitting it first posted the state as it was BEFORE the change, so the server evaluated the condition against the old value and revealed nothing.
3. **An added row's field was not found at all.** Live modifiers are keyed by the names on the wire, and a row the reader added carries an index the server has never emitted. `lines.1.kind` matched nothing while `lines.0.kind` matched, so the conditional worked in the first row and nowhere else. The lookup falls back to the template's wildcard name, the same substitution item expansion performs in the other direction.

The elected reading's third clause is confirmed rather than corrected: a fresh row's conditionals resolve on its first reactive round trip, and the template stays the zero-round-trip add path.

### D5: The family, member by member

| v5 | Oriel | Why |
| --- | --- | --- |
| `editOptionForm(array\|Closure\|null)` | `editOptionForm(array)` | Ports by name. Fields ride the `edit-option` slot (D2b). |
| `editOptionModalHeading()` | `editOptionModalHeading()` | Ports by name and behaviour. |
| `manageOptionForm(array)` | `manageOptionForm(array)` | Ports as the same sugar v5's own body is: both schemas at once. The two urls stay separate, because a create posts to a collection and an edit addresses one record. |
| `updateOptionUsing(Closure)` | `editOptionUrl(string\|Closure)` | RE-SHAPED, exactly as `createOptionUsing()` became `createOptionUrl()`: v5 runs the update inside the live component that owns the field, and Oriel owns neither half. |
| `fillEditOptionActionFormUsing(Closure)` | The url's own GET | RE-SHAPED. v5 reads the selected record server side inside the live component; here the route answers the modal's prefill. |
| `editOptionAction(Closure)` | NOT PORTED | A closure over a built `Action` object, the seam already refused for `createOptionAction()`. |
| `manageOptionActions(Closure)` | NOT PORTED | The same seam, for both actions at once. |
| `editOptionModalSubmitActionLabel()` | Does not exist in either | v5 hardcodes `Save`; Oriel defaults to the same word rather than inventing a setter. |
| Edit under `multiple()` | REFUSED at serialization | v5's capability is identical (its action returns null), but v5 accepts the setter and renders nothing. A silently inert setter is what ADR-0018 D8 existed to delete, so this says so instead. |

### D6: Demos and fixtures

Two new fixtures, `nodes/select-edit-option.json` and `nodes/code-entry.json`, plus the D2b rewrite of `nodes/select-create-option.json`. No other fixture changed, proven by byte check.

**`nodes/code-entry.json` is the first fixture whose CONTENT depends on a third-party library version**, because the highlighting is server-side and the markup is what reaches the wire. A phiki upgrade that changes its output legitimately updates that file: the code changed under it, which is a conscious edit rather than the forbidden kind. Recorded where the fixture is registered.

The demos: the edit path lands on the users edit modal's Team select (the modal-in-modal flagship) and on BOTH project selects, so the ADR-0046 two-select routing staging gains the edit path rather than a degenerate one being written for it. `CodeEntry` lands in the project view page's existing infolist, over a JSON column and over a Markdown string. The per-row conditional returns to the reactive page, the control ADR-0048 removed rather than ship inert.

## Consequences

- Electable `missing` rows go from eight to four, which is what the election elected this bundle for.
- The protocol gains one node type (`code-entry`), one prop pair on the select, one share key, and its first generated-markup prop, bounded as D1 states.
- The select's wire shape CHANGED. A renderer reading a create form out of `children` renders nothing.
- Every table's SQL gains an `ORDER BY` on the primary key. Two demos were resting on the instability that removes.
- `live()` inside a collection item works, which is a capability the reactive record shipped without and nothing had reported.
- The framework's copy of Filament's `CodeEntry` is more correct than Filament's, in one narrow sense: the dependency is declared.

## Deferred

- Line numbers on `CodeEntry`, matching v5's exposed surface rather than phiki's capability.
- A per-chip edit affordance for `multiple()` selects. v5 has none and there is no shape to mirror.
- A submit-label or width setter for either option modal, still needing the `Action`-reaching seam a field does not have.
- `createOptionForm()`/`editOptionForm()` on `SelectFilter`, which v5 does not have either.

## Amendment (2026-08-07): the phiki dependency posture, and the constraint the version-bound fixture actually needs

Three lines settling questions this record left implicit about its one new dependency.

**`phiki/phiki` stays a HARD dependency, not a `suggest` with a runtime refusal.** The alternative was weighed and refused because it reproduces the exact v5 defect this record went out of its way to name and not inherit. D1's research found that phiki appears in the `require` of none of the four Filament packages that use it, so a vanilla install renders a `CodeEntry` straight into `Class "Phiki\Phiki" not found`, and that finding is entry sixteen in the inert-or-broken-v5-control streak. A `suggest` plus a construction-time or serialization-time refusal is the same failure wearing a politer message: the author still discovers the missing package at first use, in production, from a node that looked legal when they wrote it. Disk is cheap and first-use fatals are not, so the package is required and `CodeEntry` is always constructible.

**The `Grammar` and `Theme` enum coupling is deliberate.** `grammar()`, `lightTheme()` and `darkTheme()` take phiki's own enums rather than strings, which is what makes them port from v5 by name over v5's own vocabulary instead of acquiring a second one. The consequence is accepted rather than overlooked: a phiki MAJOR that reshapes those enums is author-breaking, because the enum cases appear in application code. That is bounded by the constraint below, and it is revisited at the 1.0 packaging review rather than now.

**The constraint was WRONG and CI proved it, on the one matrix job written to catch exactly this.** This record declared `^2.0` while D6 was simultaneously recording that `nodes/code-entry.json` is the first fixture whose content depends on a third-party library version. Those two statements cannot both stand: phiki's `Support/Styles.php`, the normaliser that collapses duplicate separators and appends the trailing one, first ships at **v2.2.1**, so every version `^2.0` admits below it emits `color: #005cc5;;--phiki-dark-color: #91cbff` where the frozen fixture holds `color: #005cc5;--phiki-dark-color: #91cbff;`. The `prefer-lowest` floor job failed on `BuilderParityTest` at every commit after this record landed, while `prefer-stable` stayed green, which is the signature of a constraint that is looser than the code it describes. Corrected to `^2.2.1`. The general rule, which is what makes this worth recording rather than merely fixing: **a fixture pinned to a library's OUTPUT binds the constraint, not just the lock file.** A version-bound fixture and a permissive range are a contradiction that only the lowest-floor job can see, and `composer.lock` is gitignored here because this is a library, so that job is the only place it was ever going to surface.

## Alternatives considered

- **A client-side highlighter** for `CodeEntry`: rejected on bundle weight for a read-only display and on losing v5's grammar and theme vocabulary.
- **A plain `<pre>` with highlighting filed**: rejected because the capability IS the highlighting, so the row would have stayed missing.
- **A mode on the `createdOptions` payload**: rejected on key honesty, and the two-key shape then turned out to carry real routing weight.
- **The additive asymmetric wire shape for the two option forms** (the D2b recommendation): overridden by the maintainer in favour of symmetry.
- **Narrowing `defaultKeySort` to tables that state an order**: rejected because the case pagination instability is worst in is a pre-ordered relation with ties and no table sort, which is exactly the case that narrowing would leave unstable.

## Note (2026-08-18): the sanitization posture is now stated once, outside this record

CodeEntry is the first generated-markup prop, and its safety argument (phiki
escapes every token and emits a fixed tag set) was one half of an unstated rule
that three parity rows were quietly resting on. The rule is now a doctrine line in
all three `CLAUDE.md` files: markup on the wire is generated or sanitized, never
passed through. Nothing here changes; the reasoning simply has one home instead of
being re-derived per row. See the ADR-0057 amendment of the same date.

## References

Filament v5 verified live at **v5.7.5**; every path in the table above. `phiki/phiki` v2.2.1 (MIT, `php ^8.2`, 228 grammars, 60 themes) verified as installed. Builds on ADR-0046 (the channel this extends, its token routing and its when-to-mint test), ADR-0048 (the reactive mechanism, the deferral this closes, and the reading it recorded), ADR-0045 and ADR-0038 (the ordering vocabulary and the O1 composition rule the key tiebreaker composes with), ADR-0043 (item paths, the template/expansion split, index-stable identity), ADR-0036 and ADR-0049 (the entry family and the shared display concerns `CodeEntry` uses), ADR-0018 (the modal stack, the prefill seam, and the no-inert-setter rule), ADR-0031 D5 (the display contract a pair satisfies), and ADR-0016 (conventions and checkpoint protocol v3).

---

# Amendment, 2026-08-13: the option modal's chrome is tunable, on both modals

ADR-0061 V3 adds two chrome setters to the option modals D2 shipped. This
amendment records them here, rather than only in ADR-0061, because the thing
being amended is D2's own decision that the two modals render through one path:
a lever on one and not its twin would be a fork inside that shared seam, and the
symmetry D2 chose over the additive asymmetric shape is the reason there is only
one path to tune.

**The setters.** `optionModalSubmitActionLabel(string|Closure)` and
`optionModalWidth(Width)`, both on `Select`, both applying to the create modal
and the edit modal alike. Width rides the same wire key and the same `Width` enum
an Action's `modalWidth()` uses, so `OrielModal` maps it with no renderer change
at all.

**One setter rather than a create/edit pair.** v5 offers neither name, so there
was no vocabulary to follow (`createOptionModalSubmitActionLabel` and
`createOptionModalWidth` match nowhere in `packages/` at v5.7.6, verified against
`createOptionModalHeading` as a working positive control, which matches four
times). Given a free choice: a select that declares only one of the two forms is
the common case, and doubling the setters would make such an author name the
modal they do not have, or write the same string twice when they have both. v5's
own symmetry agrees on the part it does have — `createOptionModalHeading()` and
`editOptionModalHeading()` both exist.

**What the wire does.** The edit modal has always serialized a `submitLabel`
default of "Save", and still does. The create modal serializes `submitLabel` and
`width` **only when declared**, because its three words are all "Create" and the
renderer already falls back to its `label`: a serialized default would be the
same string twice, which canonical minimisation forbids. That is also why no
frozen fixture moves.

**What did not ship, and why it is not a descope of nothing.** "Create & create
another" was elected as composition over `extraModalFooterActions()` plus
`keepOpen()` plus the `createdOptions` channel. Neither part fits.
`keepOpen` is a property of the MODAL and is snapshotted into the modal context at
provide time (`OrielModal.vue:280` passes `keepOpen.value`, a plain boolean), so
it cannot make one submit button close while another stays open; and an extra
footer action is an ordinary `Action` with its own url, not a second submit for
the form it sits beneath. A faithful port needs a per-submit close decision
threaded from the button through the modal into the form's success handler, which
is new machinery on a shipped seam rather than composition. Filed with that
finding attached, so the next session sizes it from the code rather than from the
row.

## Amended by ADR-0145 (2026-10-19)

`TextEntry` and `TextColumn` gain `markdown()`, which converts through `MarkdownRenderer` and then crosses the same sanitizing belt as `html()`.
