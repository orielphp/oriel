# ADR-0064: the Repeater's two modes — simple() and table()

Status: accepted, both modes SHIPPED whole (core, renderer, playground demos, visual pass).
Date: 2026-08-14
Amends: ADR-0062 (its rule-10 sizing note for simple(), corrected below), ADR-0043 (the state seam grows a bare-path dialect)

Filament v5 verified at **v5.7.6, commit `e220b31`**, confirmed still current stable by querying packagist's version list (top entry `v5.7.6`) and re-cloned at the tag. Same reference ADR-0056 through ADR-0063 cite.

## The two modes, and why they are one bundle

ADR-0062's reconciliation named these two members as bundle 9's real weight: `simple()` changes the ITEM STATE SHAPE (a flat scalar list instead of keyed rows) and `table()` changes the item PRESENTATION (rows under column headings). Both had builders written and reverted in that session's working tree; nothing recoverable remained in git, so both were rebuilt fresh against current code — which the brief preferred anyway.

## D1 — simple()'s state contract: the bare path

**Elected: the node name IS the rule key, bare.** A simple repeater's one field is named by the row's own path — `attendees.0`, template `attendees.*` — with NO trailing segment, because the row IS the value. That keeps ADR-0043's one-string-three-jobs doctrine exact: the node name, the `attendee_emails.*` rule an author writes against the values themselves, and the Precognition pattern a wizard step sends are one string. The submitted body is the flat list (`["a@x", "b@x"]`), the stored value is the same list, and an error comes back keyed `attendees.1` — a BARE item path, routed index-stable through the same submit-time snapshot every repeater error routes through.

**v5's wrap is refused as its Livewire bookkeeping, not its contract.** v5 wraps each value under the field's name inside its server-held state (`Repeater.php:188`) and plucks it back out on dehydrate (`:205-215`); the wrap never escapes, and the flat list is what v5 itself stores, submits, and documents (`12-repeater.md:619`). Oriel holds no state between requests (rule 10), so reproducing the wrap would have put a shape on the wire that the submitted body never matches.

**Three guards v5 does not ship:**

- `simple()` and `schema()` refuse each other, in either order. v5's `simple()` silently replaces the child schema, and a later `schema()` call silently replaces it back while `isSimple()` keeps answering true (`Repeater.php:1294-1305` against `HasChildComponents.php:44`) — a live desync with no error anywhere.
- `simple()` and `table()` refuse each other. v5 checks `isTable()` first at both dispatch sites (`:1515`, `:1528`), so the pair renders the table over simple()'s reshaped state — incoherent and unguarded.
- The simple field must carry a label. It renders visually hidden, as v5 forces via `hiddenLabel()` (`:1332`), but Oriel keeps it in the DOM as each row's accessible name where v5 drops the per-row name entirely (parity is the floor).

**The seed path is the ADR-0063 seam, on purpose.** A blank row is simply NOT filled: the clone keeps the field's own `default`, and the client resolves an absent one through the per-type registry machinery (`simpleRowValue()` takes the same resolver `rowFromNodes()` takes). v5 is inconsistent here — its Add button applies the inner field's default (`HasState.php:558-581` over an empty item) while its `defaultItems()` seeds literal `null` and SUPPRESSES it (`Repeater.php:734` against the `Arr::has` gate at `HasState.php:566`) — and Oriel resolves both sides the same way. Recorded as a divergence.

**The renderer's bare dialect.** `parsePath` learned the suffix-less form; every join goes through `joinPath()` so a bare name never grows a trailing dot; `addressOf()` now carries the row INDEX so an empty path can replace the row wholesale, which restores the structural clone immunity ADR-0063 named (a simple row's write never descends). One pin was defended rather than moved: `templateNameFor("tags.1")` stays `"tags.1"` — a trailing numeric segment is a compound field's own VALUE key (ADR-0027), so the bare wildcard lives in its own `bareTemplateNameFor()`, consulted LAST in the live-modifier lookup, where the only keys it can ever match are the bare-wildcard names only a simple template registers.

## D2 — table()'s pairing contract

**Carried from ADR-0062 and executed:** positional pairing with a count mismatch REFUSED naming both sides, exactly as the ADR-0049 read-only twin already refuses (`RepeatableEntry::resolveTableColumns()`). Re-verified at the tag before building: `Repeater.php:2059` (`if (count($tableColumns) > $counter)`) gates the entire per-component branch, Hidden included, so v5 silently drops every schema component past the declared columns — a trailing `Hidden` vanishes from the DOM entirely, losing the value it exists to carry. Oriel excludes `Hidden` fields from the pairing count and always emits them. `table([])` and non-TableColumn entries are refused, closure column lists resolve at serialization.

**A forms twin, not the Entries class reused.** v5 deliberately ships two TableColumn classes and their surfaces already diverge (`markAsRequired()` exists on the forms one only), so `Schema\Components\Repeater\TableColumn` mirrors that split while sharing the entries VOCABULARY — label mandatory with no fallback, `alignment()`, verbatim CSS `width()`, `wrapHeader()`, `hiddenHeaderLabel()` — and the same wire key (`tableColumns`), so the renderer reads one column shape.

**Two members deliberately not ported:**

- `markAsRequired()` — in v5 a cosmetic header asterisk UNSYNCED with the paired field's actual `required()` (`Repeater.php:1980`; validation never reads it), two sources of truth an author keeps aligned by hand. Oriel DERIVES the asterisk from the paired field's own `required` prop.
- `verticalAlignment()` — live in v5 (cell-only, `:2070-2073`), filed unbuilt with this record. The elected surface shipped as elected.

**One documented v5 asymmetry corrected:** v5 applies `alignment()` and `width()` to the HEADER cell only (documented, `12-repeater.md:717-734`), so a right-aligned heading sits over left-aligned cells. Oriel applies the alignment to the header and its column's cells together. The read-only repeatable KEEPS v5's header-only behaviour, and the difference is reasoned rather than accidental: an entry carries an `alignment()` of its own, a form field does not, so there the column is the only place a cell's alignment can come from.

**Submit-neutrality is the wire's shape.** The expanded children and the template are byte-identical to the stacked rendering's (pinned at core), the committed payload matches the stacked rendering's exactly (pinned at renderer), and the raw submitted body of the demo is the ordinary keyed-rows list (pinned at the browser). Label suppression is therefore RENDER-side in both modes — `withHiddenLabel()` patches the node at paint, every control keeps its sr-only accessible name — where v5's table suppresses nothing (heading AND field label render, duplicated) and its documented `hiddenLabel()` workaround erases the mobile card view's only visible labels.

**A semantic table at every viewport.** v5 reshapes its rows into stacked cards below `xl` (`repeater.css:155-386`; `<thead>` is `display: none` below the breakpoint), which is what makes the mobile-label erasure above possible. Oriel keeps the `<table>` (`<th scope="col">` throughout, sr-only headings for the reorder and actions columns, carried as chrome keys only a table can reach) and lets a squeezed one scroll in its OWN box.

## D3 — the legality matrix

Elected: refuse the dead levers, admit the compounds.

| Combination | v5.7.6 | Oriel |
| --- | --- | --- |
| `collapsible()` / `collapsed()` × either mode | silently ignored (zero reads in either embed body, `:1764-1898`, `:1900-2130`) | REFUSED at construction |
| `itemLabel()` × either mode | silently ignored | REFUSED |
| `itemHeaders(false)` / `truncateItemLabel(false)` × either mode | silently ignored | REFUSED |
| `simple()` × `schema()` | silent desync | REFUSED both orders |
| `simple()` × `table()` | unguarded, table wins render | REFUSED both orders |
| `reorderable()` / `cloneable()` × either mode | live (inline in simple, leading/trailing cells in table) | legal, same placement |
| `minItems` / `maxItems` / `addActionLabel` / `addActionAlignment` × either mode | live | legal |
| simple() of a multi-value field (TagsInput) | works unguarded; untested, docs scalar-only | LEGAL, pinned (rows are lists; the bare write replaces wholesale, so the clone immunity is unchanged) |
| compound field in a table() cell | works unguarded; cell grows | LEGAL |
| per-row conditional (ADR-0053 B4) × table | header static, cell renders empty `fi-hidden` td | LEGAL; header stays, exactly that cell empties — pairing is by re-indexed NAME, since a hidden field's node is OMITTED from the wire and positional pairing would shift every later cell |
| `live()` × either mode | mode-independent | unchanged |
| `Hidden` field × table | free ride until columns exhaust, then silently DROPPED | no column, always emitted |

## The demos, and what building them found

Both demos ride NEW KEYS of the Project model's existing checklist JSON column through the accessor pattern `checklist_items` established — no migration, no database change. `attendee_emails` is a simple repeater of one email TextInput; `budget_lines` is a three-column table whose `kind` Select is `live()` and hides a note's `amount` per row. Both declare `defaultItems(0)` deliberately: a blank attendee row would fail `attendee_emails.*`'s `required|email` on every create submit that never touched the section.

**Filed, not fixed: the ADR-0048 first-render seed cannot see subtree state.** `Form::seedState()` collects each field's literal `default` prop, and a subtree-owning field never carries one (its values live in item state), so on a FIRST render a per-row `$get('kind')` reads null and the condition cannot resolve; it resolves on any reactive round trip, where the posted state routes through `fill()`. Consequence: an EDIT page whose saved row should hide a field shows it until the first round trip. Pre-existing (the shipped OrielReactivePage demo starts empty, so nothing ever exercised a prefilled first render), surfaced by the table demo, out of this bundle's scope. Filed at S with the mechanism named.

**Two renderer geometry defects, caught by the rule-3(b) pass and pinned as PAINT:**

- The header alignment never painted. The `<th>` carried a static `text-start` beside the bound `text-end`, plain CSS classes of equal specificity resolve by stylesheet order, and the Amount heading painted start-aligned while its class sat in the DOM — the fixture-rendering test asserted the CLASS and passed on the defect. The start default moved into the binding (a th's UA default is `center`, so start must stay explicit), and the browser pin is now the COMPUTED textAlign. The ADR-0063 track-width lesson, one property over.
- The squeeze crushed instead of scrolling, then the fix leaked a phantom scrollbar. At 390 the browser shrank the un-widthed column's inputs to 38px while the declared column widths held; `min-w-max` on the table keeps cells at intrinsic width and hands the overflow to the wrapper — whereupon Chromium propagated the TABLE's layout overflow to the ROOT scroller straight through the wrap's `overflow-x: auto` once the table outgrew the viewport, growing the page a horizontal scrollbar over nothing paintable (root scrollWidth 652 on a 390 viewport, body scrollWidth 390, every painted box in bounds). `[contain:layout]` on the wrap stops the propagation at the box that owns the scroll. Both pinned as measured geometry: page overflow zero, wrap extents, and the painted input width.

**One latent aliasing hand-off closed in passing:** `adopt()` copied rows with a shallow spread, which a simple row (not spreadable) forced into review; it now deep-clones, closing the same ADR-0062 family one hand-off further out.

## Rule-10 mapping

| Member | Verdict | The seam |
| --- | --- | --- |
| `simple()` | PORT, reshaped | The flat list is v5's own stored contract; the wrap is Livewire bookkeeping Oriel does not hold. ADR-0062's sizing note ("wrap on fill, unwrap on commit") is CORRECTED: nothing wraps anywhere — the bare path means there is no wrapped moment at all |
| `table()` | PORT with refusals | Presentation prop over an unchanged wire; the overflow-drop refusal is the ADR-0062 verdict executed |
| `TableColumn` (forms) | PORT, five of seven members | `markAsRequired()` refused for a derived asterisk; `verticalAlignment()` filed unbuilt |
| card-collapse below xl | REFUSED | Semantic table at every viewport; own-box scroll is the mobile answer |

## Inert or broken v5 controls, found and not reproduced

Beyond ADR-0063's standing four, this bundle's research adds: `itemLabel()`, `itemNumbers()`, `itemHeaders()`, `truncateItemLabel()` and `labelBetweenItems()` are dead wholesale under either mode; `collapsible()`, `collapsed()` and `persistCollapsed()` likewise (while `canConcealComponents()` still answers `isCollapsible()` regardless of mode, so the dead lever silently alters descendant concealment); `grid()` is dead under `table()` and `compact()` outside it (the latter correctly doc-scoped); `simple()`×`schema()` desyncs and `simple()`×`table()` renders incoherently, both unguarded; a trailing `Hidden` in table mode is dropped from the DOM outright (data loss); fewer schema fields than columns leaves `<thead>` and `<tbody>` disagreeing on column count with no padding; `markAsRequired()` is an unsynced cosmetic; and v5's own docs example for `itemNumbers()` (`12-repeater.md:587-595`) renders neither label nor number as written, since the number's only reader sits inside `filled($itemLabel)`. None is reproduced; the refusals above are the deliberate divergences, each recorded in the parity row.

## The mutation seam (D5, executed with this record)

Named in advance: simple()'s unwrap. The mutant makes the renderer's simple-mode commit emit wrapped rows (`[{value: "a"}]` instead of `["a"]`) — literally v5's internal wrap escaping across Oriel's FormRequest boundary, the defect class D1's whole design guards against. Red lands at the RAW submitted body (the browser test's recorded request payload) with the feature suite's 422 as the echo; the check runs against committed work, rebuilds the RENDERER AND THE PLAYGROUND bundle (rule 8), and restores.

## Amendment (2026-08-17): `verticalAlignment()`, the member this record filed unbuilt

Executed by the depth-coverage sweep as its opener V0, because it was the Repeater parity row's ONLY remaining reason and closing it converts the row.

**The filing was right, and re-verified rather than inherited.** At v5.7.6 (`e220b31`) `getVerticalAlignment()` has exactly one reader in `Repeater.php`, at :2070, building the cell's `<td>` — where `getAlignment()` and `getWidth()` are read at :1966-67 building the header. So it is cell-only as this record said. Unlike `alignment()`, it therefore needs NO divergence: a header row one line tall has no cross-axis space to distribute, so v5's cell-only behaviour is also the only behaviour that means anything, and the header/cell divergence recorded above for the horizontal axis has no twin here.

**Two things this record did not say, both found by re-reading rather than by building.** First, the two `TableColumn` classes diverge more widely than the `markAsRequired()` note implied: v5's infolists `RepeatableEntry\TableColumn` does not use `HasVerticalAlignment` at all (read whole). So this is a SECOND forms-only member rather than a shared-vocabulary key, and the ADR-0049 entries column is deliberately left alone. Second, v5's string branch is an arbitrary class injection: `getVerticalAlignment()` does `VerticalAlignment::tryFrom($alignment) ?? $alignment`, returning any unrecognised string unchanged, and :2073 interpolates it straight into the cell's `class` list — so `verticalAlignment('sr-only')` hides the column. Bounded here through `FlexVocabulary::normalizeVerticalAlignment()` at its THIRD consumer (after the ADR-0032 Flex node and the ADR-0034 layout Stack), on exactly the reasoning ADR-0034 L1 used to refuse a fourth `space()` tier: the renderer resolves the value through a literal class table, so a value with no row has no class to become.

**One recorded tolerance.** Taking `FlexVocabulary` whole means taking its two writing-direction aliases, so `verticalAlignment('right')` folds onto `end` where v5's `tryFrom('right')` fails and emits `right` as a raw class. Oriel is the wider surface on exactly two values nobody writes, and it is deliberate: `Flex::verticalAlignment()` already carries the same tolerance, and one shared normaliser beats two that disagree.

**The wire default is `start`, not v5's.** The renderer's table cells already paint `align-top` unconditionally, so `start` is what every shipped table repeater has always rendered as, and omitting it keeps a column that never calls this method byte-identical. v5's own default is no class at all, resolving to a `<td>`'s UA `vertical-align: middle` — which its table-COLUMN docs even call the default (`tables/docs/02-columns/01-overview.md:717`). Matching v5's default rather than its vocabulary would have silently restyled every table repeater already shipped, so the vocabulary is v5's exactly (start/center/end) and only the omitted value differs.

The renderer keeps the ADR-0064 specificity lesson: the start default is EXPLICIT inside the binding rather than left as a static `align-top`, because `align-top` and `align-middle` are plain classes of equal specificity and a static default beside a bound override resolves by stylesheet order. One binding, one class, asserted as exactly one — which is also the assertion that pins cell-only, since a value leaking into the header would pass every other test here.

**A capability with no row fell out of this research** and is recorded in the completeness half rather than here: v5 ships the same `verticalAlignment()` on `Tables\Columns\Column` (`Column.php:197`, documented at `tables/docs/02-columns/01-overview.md:706-735`), Oriel does not, and the Tables `alignment()` row read `full` while naming only the horizontal family.

## Note (2026-08-18, the refactoring pass): the shared vocabulary is now shared in code

D-whichever kept TWO `TableColumn` classes, one per surface, on the reasoning that
v5 ships two and that the surfaces already diverge, and said the VOCABULARY "is
shared instead". It was shared in prose only: 95 of the infolists twin's body lines
were byte identical to the forms twin's, so every fix landed twice or once. Both
now compose `Schema\Concerns\HasTableColumnHeading` and remain two classes, which
is the decision this ADR made. The two real differences are handed to the shared
assembly rather than forked out of it: the subject noun in the missing-label
message, so both messages stay byte identical, and the one key the forms twin emits
between `alignment` and `width`, so wire key order is unchanged on both surfaces.
Fixtures byte identical; 2632 tests unchanged.

## References

Filament v5.7.6 at `e220b31`: `packages/forms/src/Components/Repeater.php` (`simple()` :1294-1305, `getSimpleField()` :1330-1332, the wrap :169-199/:205-215, `defaultItems()` :725-740, `table()` :1310-1328, dispatch :1515/:1528, the simple embed :1764-1898, the table embed :1900-2130, the overflow gate :2059, header cells :1955-1994, the outer group labelling :1928-1934), `packages/forms/src/Components/Repeater/TableColumn.php` (whole file), `packages/schemas/src/Components/Concerns/HasChildComponents.php` :42-58, `packages/schemas/src/Components/Concerns/HasState.php` :558-581, `packages/forms/resources/css/components/repeater.css` :155-390, `packages/forms/docs/12-repeater.md` :599-770. Laravel v13's wildcard keying as measured in ADR-0043.

Builds on ADR-0043 (the state seam, N1/N2), ADR-0049 (the read-only TableColumn vocabulary and the byte-identical-children pin), ADR-0053 (per-row conditionals), ADR-0060 (chrome never changes the value's shape), ADR-0062 (the verdicts), ADR-0063 (the per-type seed seam, the item chrome, and the track-width lesson this session re-learned as text alignment).

## Amendment (2026-09-27): the flags in both modes

ADR-0112's flags reach both modes, their controls needing no header: simple puts the reorder controls inline before the value, the table in its reorder column. The table's actions column is no longer unconditional: it goes when no row has a duplicate or remove control, and a row's Hidden values then ride its last cell. Reorder is on by default in both modes.

## Amendment (2026-11-26): the table stacks below `xl`

The semantic table at every viewport is reversed by ADR-0161 member 6. Its horizontal scroll cut the order items' columns off at phone width in the showcase's visual reviews, and the maintainer's parity decision of 2026-11-26 asks for v5's behaviour: below the `xl` container width each row is a card with its fields' labels shown, and the table returns from that width up.
