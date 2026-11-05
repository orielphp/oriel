# ADR-0153: The reverting sortable

Date: 2026-11-05
Status: accepted 2026-11-05 and built the same day (renderer `d6e539b`, `db3a243`, `d4c1430`, `825b69d`). It closes ADR-0152's election item 10. Renderer only: no capability, no wire change.

## Context

ADR-0152 asked (question 10) whether a shared composable should own the "revert Sortable's move, then drive state" pattern the renderer's pointer reorders repeat, and the answer elected it as its own slice after V7. ADR-0152 closed with the item unbuilt and said it carries forward outside that record, so this is a new record rather than an amendment of a closed one.

Eight `useSortable` calls existed at renderer `0f04a24`, the session's start. Seven reverted Sortable's DOM move by hand and one, the key-value field, was filed as the one that does not (ADR-0068's Part 0b and the ADR README's red-first entry).

| Site at `0f04a24` | Target | handle | draggable | watchElement | disabled | Order read from | Applied by | Reverts |
|---|---|---|---|---|---|---|---|---|
| `../oriel-vue3/src/components/OrielKeyValue.vue:193@0f04a24` | getter | grip | none (Sortable's default, every child) | yes | no | `oldIndex`/`newIndex` in `onEnd` | `move()` | yes, through `useSortable`'s default `onUpdate` (see Findings) |
| `../oriel-vue3/src/components/OrielBuilder.vue:382@0f04a24` | getter | grip | item slot | yes | no | `data-item-id` | `applyOrder` | yes, by anchor |
| `../oriel-vue3/src/components/OrielRepeater.vue:366@0f04a24` | getter | grip | item slot | yes | no | `data-item-id` | `applyOrder` | yes, by anchor |
| `../oriel-vue3/src/components/OrielFileUpload.vue:545@0f04a24` | ref | grip | settled rows | yes | yes, fixed at setup | every row's `data-row-id` | rows, then commit | yes, by anchor |
| `../oriel-vue3/src/composables/orielTableColumnReorder.ts:31@0f04a24` | ref | grip | reorderable header cells | yes | no | `data-oriel-col-key` | `applyReorderableOrder` | yes, by anchor |
| `../oriel-vue3/src/composables/orielTableColumnReorder.ts:77@0f04a24` | ref | group grip | top-level stops | yes | no | `data-oriel-top-id` | `applyBlockOrder` | yes, by anchor |
| `../oriel-vue3/src/composables/orielTableRowReorder.ts:97@0f04a24` | ref | grip | reorderable rows | no | no | `data-oriel-row-key` | `applyOrder` (commits) | yes, by anchor |
| `../oriel-vue3/src/components/OrielTagsInput.vue:146@0f04a24` | getter | none | chips | yes | no | chip text, matched to the model | the field value | yes, by anchor |

Every site passed `animation: 150`. Only the group move had a driver test (`../oriel-vue3/tests/table-column-group-move.test.ts:379@825b69d`).

## Decision

`useRevertingSortable(target, { handle?, draggable, animation?, watchElement?, disabled?, readOrder, onReorder })` in `../oriel-vue3/src/composables/orielRevertingSortable.ts:21@825b69d` owns the sequence: on start it records the dragged node and its next sibling; on update it reads the order with the site's `readOrder(parent)`, puts the node back before that sibling, and hands the order to the site's `onReorder`. `animation` defaults to 150. The other flags pass through to `useSortable` unchanged, so each site keeps exactly its own: the tags input has no handle, the file upload alone passes `disabled` and reads every row while dragging only settled ones, the row drag omits `watchElement` and binds once at mount, and the file upload and the table pass a ref where the rest pass a getter.

All eight sites now go through it. Source lines across the seven site files and the composable went from 3,226 to 3,140 over the four commits (140 added, 226 removed, the composable's 44 included; `wc -l` at `0f04a24` and `825b69d`).

## Findings

**The key-value defect was already gone, and the record that kept it open was wrong at the source.** ADR-0068 filed the missing revert when the field called `Sortable.create()`. On 2026-09-04 the binding moved to `useSortable`, and the ADR README entry for that swap says a passed `onEnd` "fully OVERRIDES" `useSortable`'s default `onUpdate`. It does not: `useSortable` builds its options as `{ ...defaultOptions, ...resetOptions }`, so only a passed `onUpdate` replaces the default, and the field passed only `onEnd`. SortableJS dispatches `update` before `end` on a drop with the same indices, so the default (`moveArrayElement` over an empty list) removed the dragged node and re-inserted it at `oldIndex` before `onEnd` called `move()`. The red-first test written for the defect passed at the parent. As a positive control there, an explicit `onUpdate: () => {}` turned it red ("expected [ 'c', 'a', 'b' ] to deeply equal [ 'a', 'b', 'c' ]"). So `825b69d` is a refactor, not a fix: the field goes through the composable so its revert no longer rests on a library default its own comment denied. Its rows carry `data-oriel-kv-row`, and a drop back onto its own place no longer re-syncs the value, because Sortable fires `update` only when the index changes.

**The tags drag never bound under test.** The tag list's string template ref was cleared after the first re-render whenever the component compiled outside inline mode, which is how Vitest and a dev server compile it, so `useSortable` saw null and never bound there. The production bundle compiles inline and binds (the live profile page's tag list carries Sortable). This is why `tags-breadth` said the drag "cannot be driven here". A function ref keeps the element in both modes (`../oriel-vue3/src/components/OrielTagsInput.vue:249@825b69d`), which `d6e539b` ships with the driver test it unblocked, red at its parent ("expected undefined to be truthy").

## Test cover

One driver test per site, each copied from the group-move test: start the drag, move the node with `insertBefore` as Sortable does, fire `update` and `end`, then assert the DOM is back in place before the tick and the state order changed after it.

| Site | Test | Commit |
|---|---|---|
| tags input | `../oriel-vue3/tests/tags-breadth.test.ts:267@825b69d` | `d6e539b` |
| builder | `../oriel-vue3/tests/builder.test.ts:1125@825b69d` | `db3a243` |
| repeater | `../oriel-vue3/tests/repeater.test.ts:582@825b69d` | `db3a243` |
| file upload | `../oriel-vue3/tests/file-upload-whole.test.ts:272@825b69d` | `db3a243` |
| header columns | `../oriel-vue3/tests/table-column-group-move.test.ts:423@825b69d` | `db3a243` |
| row drag | `../oriel-vue3/tests/table-row-chrome.test.ts:190@825b69d` (also asserts the committed request body) | `db3a243` |
| group move | `../oriel-vue3/tests/table-column-group-move.test.ts:379@825b69d` | existing |
| key-value | `../oriel-vue3/tests/form-field-wave.test.ts:549@825b69d` | `825b69d` |

Mutations, each on committed work and restored: deleting a site's own `insertBefore` line at `db3a243` turned that site's driver red, all seven reverting sites; deleting the composable's one `insertBefore` (`../oriel-vue3/src/composables/orielRevertingSortable.ts:37@825b69d`) turns all eight drivers red at `825b69d`. Vitest went from 2879 to 2886 tests (seven added, none changed). `dist/index.js` went from `9c9e6224` at `0f04a24` to `f4913870` after `d6e539b`, `8440e595` after `d4c1430` and `f0dd3518` after `825b69d`.
