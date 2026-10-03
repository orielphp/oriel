# ADR-0132: The column group completion, moving a group whole and the manager's group toggle

Status: accepted

Date: 2026-10-03

## Terms used in this record

- **A stop**: one place in the top level of the reorder run. An ungrouped column is a stop, and so is a group's drawn members taken together.
- **The flat order**: the reader's column order as one list of column keys, each group's members side by side. It is what the browser stores and what a saved view carries.
- **A grab**: the keyboard lift of a column or a group, held until it is dropped or cancelled.
- **The one derivation of on screen**: ADR-0126's rule that a column is drawn only if it survives the author's `hidden()`, the reader's toggle and the viewport, decided once in the column manager.
- **A mutant**: a deliberate one line breakage of committed code, made to prove a test can go red. A **survivor** is a mutant no test caught.

## Context

ADR-0131 shipped the column group and carried two members that keep its row `partial`: moving a whole group as one block (M) and v5's nested manager list with a toggle for the group (S-M). Both were confirmed as v5 behaviour at the clone (v5.9.0, `222ece3`, re-confirmed on a fresh clone): the manager's top level holds `group::` and `column::` items with a group drag handle (`content.blade.php`, `column-manager.js` `reorderTopLevel`), members reorder only inside their group, and `calculateGroupedColumns()` and `toggleGroup()` give the group checkbox its checked, disabled and mixed states.

The brief and the records disagreed in these places:

1. **The brief expected the order to carry group items, and so a "group name not declared" case.** The order is a flat list of leaf keys with each group's members side by side, so a moved group is the same list and no group name exists in it. A group's label posted as a key is an unknown key and is dropped.
2. **The brief wanted duplicate and unknown keys refused.** ADR-0069 and its tests record the opposite for them: an unknown key is dropped and a repeat is dropped with it, because a reader's stored state may predate a rename. The records win. Only an order that would split a group is refused, since the reader's own layout never splits one and a stale one cannot reach a save.
3. **The brief said v5 reorders in the manager.** It does, and Oriel deliberately reorders on the header (ADR-0025). The group's grip therefore sits on its heading cell, beside the label.
4. **The brief said the extra attributes page still named five surfaces.** It already said six; ADR-0085 was the document that still said five, and is amended.

## Decisions

**D1. A moved group is the same flat order, so the wire and the saved view change nothing.** The composable derives its stops from the run: an ungrouped column, or a group's drawn members, which are always side by side. A stop is `column:<key>` or `group:<index>`. No wire prop, reserved name, fixture or protocol schema changed, and the fixtures byte-check is empty. The one derivation of on screen still has three inputs.

**D2. The grip is on the heading.** A group heading carries a grip named for the group (the existing "Reorder :label" string), present only while the group has a drawn, non-fixed member. The drag binds a second SortableJS to the group row, where every stop is a drop target and only a group's grip starts a drag. The handler reads the stop ids from the row, puts Sortable's move back before Vue renders and applies the order, which ignores anything that is not a permutation of the stops.

**D3. The keyboard path is the same grab, move, drop and cancel, and announces by stop.** The existing announcement strings are reused, so no lang string or fixture moved. A group's position and total count the top level stops, each ungrouped column and each group once; a column keeps counting leaves as before. One grab is held at a time. A press on another grip while a grab is held says where the held one is.

**D4. A change under a grab ends the grab.** The review found that a reset, a pointer drag, an applied view, or the grabbed control leaving the run (hidden, or taken off the screen) left the grab held with nothing able to release it, or let Escape undo what came after it. Each of them now releases the grab without restoring.

**D5. A stored or viewed order is reconciled the same way on both sides.** Keys that no longer exist or repeat are dropped, and a column the order leaves out is seated after the last present member of its own group, any other going to the tail in declaration order. The review found two defects in the earlier append-everything-last rule: a repeated key survived `indexOf` and drew a column twice, and a view that predated a new member of a group that was not last was thrown away whole. The server's judgement mirrors it, so it never accepts an order the client then discards nor refuses one the client would apply.

**D6. The server refuses a column order that would split a group.** `validateSavedView()` judges the order as the renderer will read it, with the reconciliation above and the fixed block first on a reorderable table, over the members this request serializes. A split throws a `ValidationException` on `columns.order`, the shape the label's own validation answers with, and the message names no column. A column the author hid is dropped like any unknown key, counted in no group and named nowhere.

**D7. The manager nests a group's toggleable members under it.** The group checkbox is v5's: all on reads checked, all off reads unchecked, partly on reads mixed, and it also reads mixed when no toggleable member is on but a member that cannot be toggled keeps the heading drawn. A click turns a mixed group fully on, a fully on group off and an off group on, and toggles only the members that differ. In staged mode the whole group stages behind Apply. A group with nothing toggleable has no entry, and a member that cannot be toggled is not listed, where v5 lists it as a disabled box: Oriel omits inert controls.

**D8. The group's accessible name and its mixed state are checked as axe computes them.** The checkbox is named for the group ("Toggle Schedule"), reads `aria-checked="mixed"` and resolves to the `menuitemcheckbox` role with a valid value. The region around a group's entries is a plain `role="group"` with an `aria-label`. A first version used reka's menu group, and the axe gate caught a real defect: reka points `aria-labelledby` at an id that no element carries when the group has no menu label, so three critical `aria-valid-attr-value` findings failed the browser suite until the region was replaced.

**D9. The row is `settled`.** Both carried members shipped, and one v5 member stays refused on a stated ground: an `Htmlable` group label would be a markup channel with no belt.

## Adversarial review

A fresh Opus agent was told to break the saved-view write path and the reorder invariants, with probe files it deleted afterwards. The server boundary held under every input: strings, nested arrays, numbers, a group label, keys differing by case or whitespace, unicode in two normalisation forms, 200,000 keys, and over HTTP a 422 by JSON and a 302 with errors by form with nothing stored. A fuzz of 300 runs of 40 random operations over 8 columns, three groups and a fixed column found no split, loss or repeat through the keyboard and drag paths.

It found six issues, all fixed red first except where noted:

1. A stored or viewed order that repeated a key split a group and drew a column twice, and made every later drag refuse (D5).
2. A group that lost its grip while grabbed left a grab nothing could release, and the same gap existed for a column (D4).
3. A view missing one member of a group that was not last was thrown away whole, and the server accepted what the client then discarded (D5).
4. Escape after a reset or a pointer drag made during a grab undid that change (D4).
5. A press refused because another grab was held said nothing (D3).
6. An author's header bag naming `data-oriel-top-id` overwrote the group's drag id and silently killed the drag; the bag now comes first.

One pre-existing item it read but did not probe is filed: the server's `hidden` list accepts a column that cannot be toggled, and a shared view can then hide a column the viewer can only bring back through Reset, XS.

## Verification

Core, renderer and playground suites, the renderer build with its three guards, and the whole browser suite with the axe verifier in both modes at the final heads are in the session report.

Rule 6 was proven in two layers. The Pest layer pairs a tokenless write and a `Sec-Fetch-Site: cross-site` write for both write routes this session touched, each with a token control, and a mutant that exempts the select cell route from the CSRF middleware turned two of them red. The live layer was driven on `https://oriel-playground.test/oriel-column-groups` through agent-browser: a group was moved by keyboard, the view was saved with the layout, the POST carried `X-XSRF-TOKEN` and answered 200 with `{"order":["name","budget","code","status","due_date","description"],"hidden":[]}`, the row was applied by `?view=`, and a hostile split sent with the real token answered 422 with the generic message and stored nothing. The row was removed by id afterwards. A same origin in page fetch is not a 419 control, because `Sec-Fetch-Site: same-origin` satisfies the origin check, so the withheld token case rests on the Pest pair.

Mutants run by the session against committed work, each with the diff stat clean on both sides. On the server: the split condition never firing, no reconciliation, no fixed block first, counting a hidden member, and append-only seating, all killed, the first also at the transport layer. On the renderer: the stop merge, the grab cancel restore, the dedupe, the member seating, the reset release, the lost-grab release, the edge off by one, the grip condition, the grip's name, the drag revert, the drag's selector and handle, the group state's mixed branches, the toggle's differing rule, the pinned count, the group's accessible name and the bag order. Seven survived at first and each was closed: the two inner grab guards were dead beside the keydown handler's own check and were removed, the stop order's length and repeat checks were redundant beside the run's permutation check and were removed, the drag's selectors, the pinned count and the revert were pinned by new assertions. The run's two layered permutation checks each survive alone, because the weave's own equality check refuses the same input, and removing both at once turns four tests red, which is the argument for them being one belt in two parts rather than two equivalent mutants. The key backstop that ADR-0131 left standing as an argued equivalent was a coverage gap: SQLite compares text to an integer column by type affinity, so `'02'`, `'+2'`, `' 2'`, `'2 '` and `'2.0'` all find the row with id 2, and the grouped scope plays no part. A test against an enabled key now fails without the backstop. A served proof of the group grip went 3, 1, 3 occurrences of its marker in the renderer build and the served chunk across a mutated and a restored build, the browser tests failing four and then passing twenty, with the restored chunk's hash identical to the fresh base.

## Filed

- The server's saved-view `hidden` list accepting a column that cannot be toggled, XS.
- `disableOptionWhen()` on Select, Radio, CheckboxList and ToggleButtons, S each; the resource options route injecting the url for a relationship select column, S; the no-op PATCH when the held integer option is re-selected, XS. All carried from ADR-0131.
- An intermittent failure of `tests/deferred-form.test.ts` ("still clears the verdict of a field whose container is gone") in a full renderer run, which passes alone and failed in three of five full runs this session, including one before any change.

## Divergences from v5

- The group's grip sits on its heading, where v5 reorders inside the manager list.
- The manager lists only a group's toggleable members, where v5 also lists the others as disabled boxes.
- A group's position in an announcement counts top level stops, where v5 has no announcement.
- A saved view's order that would split a group is refused with a validation error, where v5 persists column state in the session and never receives an order from outside.

## Consequences

The gap is 8 rows (3 missing, 5 partial). The parity board is 264 rows: 176 full, 5 partial, 3 missing, 25 rejected, 30 settled, 25 oriel-only. `ColumnGroup` is `settled` and has left the gap map. Moving a whole group and the nested manager toggle are no longer carried.

## Amendment: the three items the Filed section carried, closed

Three items listed under Filed or Divergences are settled here.

**The saved view's `hidden` list.** It no longer accepts a key the column manager cannot toggle. Both seams drop it, per ADR-0069's rule that a stored key which no longer fits is dropped rather than refused: the server's capture (`boundColumnState()`) keeps a hidden key only when the column is toggleable, and the renderer's `applyViewColumns()` does the same when a stored view is applied, because a view row written by an older release or by the application itself never passed through the capture. Each seam has its own test, and a mutant that restores the old pool fails each one.

**v5 repairs where Oriel refuses.** Read again at the v5.9.0 clone (`packages/tables/src/Concerns/HasColumnManager.php`, `syncItemFromDefaultTableColumnState()` and `syncGroupFromDefaultTableColumnState()`): a stored entry that matches no default is silently dropped, and a default member the stored state lacks is merged at the END of its group, so a stray entry or a split order is repaired without a word. Oriel keeps refusing a saved view whose order would split a group, because a reader's explicit order is intent and a silent reseat would store something the reader never wrote. This is a deliberate divergence and the ColumnGroup cell carries it.

**The deferred-form flake.** The hypothesis held. `tests/deferred-form.test.ts` waited with `flushPromises()`, which schedules through `setImmediate`, while the page lane releases its next round trip from a `setTimeout(0)` (`orielDeferred.ts`, in `pump()`), so under load the check phase can run before the timer and the follow-up request has not been sent yet. Measured, not inferred: 3 failures in 20 runs of the file beside a full suite (two different tests, at the second `post` count), and the failure is deterministic once the lane's timer is made slower than the immediate while the test's own wait is slower still, which fails exactly the two flaking sites. The fix awaits the lane's macrotask with the file's existing `settle()` at those three waits; no retry was added. Afterwards the same load run passed 20 of 20 and three full suites passed.
