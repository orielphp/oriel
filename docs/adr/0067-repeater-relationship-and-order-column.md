# ADR-0067: the Repeater's relationship() and orderColumn()

Status: accepted. Shipped whole, core through renderer, demo, docs, live verification and the mutation check.

Date: 2026-08-17. Filament verified at **v5.7.6** (`filamentphp/filament`, monorepo commit `e220b31`), confirmed current stable against Packagist rather than inherited from ADR-0066.

## Context

ADR-0063's B3 recorded a design and could not build it. The blocker it named was real: Oriel's repeater items are index-keyed by design (ADR-0043 N2) and the wire carried no per-item record key, so nothing matched a submitted row to an existing row of a relation. This closes that, and it is the last of the Repeater row's two intended-work reasons but one.

## Re-verification of the decided shape

The doctrine says research decays and decisions keep, so every clause of ADR-0063's B3 was re-read against source rather than inherited. Six held. One did not.

| Clause | Verdict |
| --- | --- |
| `relationship()` registers hooks and sets `dehydrated(false)` at `Repeater.php:962-990` | **HELD** — method at `:962`, hooks at `:968`/`:976`/`:982`, `dehydrated(false)` at `:986` |
| Items are index-keyed; `itemFor()` emits a schema and an optional label and nothing else | **HELD** — `RepeaterItem` was 36 lines, `HasLabel` only |
| A submitted key is a CLAIM accepted only against the relation's own scoped query | **HELD** as a decision, and the evidence below shows it makes Oriel *stricter* than v5 |
| Reconcile update / create / delete-absent, order written per position | **HELD** — v5 deletes at `:1015-1024` and stamps at `:1026-1038` |
| delete-and-recreate refused as destructive | **HELD**, and v5 agrees: it updates in place |
| `dehydrated(false)` is not reproduced | **HELD** |
| "`relationship()` calls `reorderable(false)` … so an author must re-enable reordering by hand" | **REOPENED, half false** |

`relationship()` does call `reorderable(false)` (`:988`). But `orderColumn()` calls `reorderable($column)` (`:947`), passing a **string** into a parameter typed to accept only a bool or a Closure, which resolves only because Filament declares no `strict_types`. Both overwrite one property, so v5's reorder affordance depends on which setter the author called **last**. `->relationship()->orderColumn('sort')` leaves reordering on; the reverse order leaves it off. The author re-enables nothing by hand.

**Three further corrections to ADR-0063's reading**, none of which changed the decision but all of which changed the record:

1. `relationship()` is **five** registrations, not "three lifecycle hooks plus `dehydrated(false)`": `afterStateHydrated`, `loadStateFromRelationshipsUsing`, `saveRelationshipsUsing`, `dehydrated(false)`, `reorderable(false)`. It also takes an undocumented third argument, `$modifyRecordsUsing`.
2. The reason v5's `record-{id}` state keys survive a round trip is subtler than "Livewire holds the identity": `afterStateHydrated` is a **single-slot property** (`HasState.php:27`, `:112-114`), so `relationship()`'s registration **overwrites** `setUp()`'s `hydrateItems()`, and the uuid re-keying loop that would have destroyed those keys never runs at all.
3. Hydration is `$record->attributesToArray()` (`:1141-1148`), so a v5 item's state is the whole record including its primary key and its order column, while the MATCHING uses the state array's key rather than anything in the row.

## What v5 actually does with a forged key

This is the load-bearing finding, and it is the opposite of what a refusal-shaped design assumes. `saveToRelationship()` resolves an item with a plain array lookup into a pre-fetched, pre-scoped collection (`:1040`):

```php
if ($record = ($existingRecords[$itemKey] ?? null)) { /* update */ }
```

A key belonging to another parent's child was never returned by the relation's query, so it is not in that collection, so the lookup misses and execution falls into the **create** branch (`:1056-1074`), where `$relationship->save($record)` attaches a new row to the *legitimate* parent. v5 therefore does not write across parents — and does not refuse either. A forged key is a silent extra insert nobody is told about.

## Decisions

**D1 — the wire identity.** The key rides under a reserved name **inside each submitted row**, and on the item NODE as `recordKey` on the way out. Beside the index, never replacing it: field names are still built from position and errors still route through the ADR-0043 N2 index snapshot. Absence is the create marker, so the template carries none, a newly added row carries none, and a repeater that is not relationship-backed submits exactly the body it always did. Additive; no existing wire moved.

A parallel index-aligned array was rejected because it cannot distinguish "no key" from "key not sent" without a second sentinel, and the create marker lives exactly there. A v5-literal identity-keyed map was rejected because ADR-0043 N2 already refused it on its merits: order is semantic in a repeater, JSON object key order is not guaranteed, and Oriel has no dehydrate step to strip the keys before they reach the author's stored value.

**D2a — the orphan posture.** Delete, v5-literal: per-model `->delete()` through the relation, so model events fire and a soft-deleting model soft-deletes. Not a mass `whereNotIn`, which would bypass both.

**D2b — the order stamping.** ADR-0055 posture seven: permute the values the rows already hold, normalising a row with none from the relation's current maximum. An unchanged set writes nothing. v5 stamps `1..N` unconditionally on every save. The deciding argument was not fidelity but that `tasks.position` **already has a writer** — ADR-0055's table reorder, which permutes — so a repeater renumbering it would rewrite a sequence seeded in tens on the first save and silently change data another feature's assertions read. One column, one convention.

**D3 — the cross-parent claim.** Membership against the relation's own scoped builder, one query, refused WHOLE via `ValidationException` — the `validateReorder()` mechanism verbatim, chosen over ADR-0054's `InvalidRuleTree` (which does not route into the form's error bag where a repeater's errors already live) and over ADR-0047's silent drop (where a dropped key would become a CREATE, the exact destructive case the design exists to prevent).

**D4a — the modes matrix.** `simple()` × `relationship()` is refused at construction. A simple row IS its value, a bare scalar on a bare path (ADR-0064 D1), so there is nowhere in it for a key to ride. `table()` × `relationship()` is LEGAL and free, table mode being presentation only. Item chrome is legal and untouched.

**D4b — four guards.** Three exist because v5's entire 2184-line Repeater carries only two throws and neither is about any of this: `simple()`×`relationship()`, `reorderable()` without `orderColumn()`, and a non-`HasOneOrMany` relation. The fourth, a missing relation, is a PORT of v5's one relevant throw (`:1183`).

BelongsToMany is refused rather than half-built. v5 accepts one and then calls `->delete()` on the related model — there is no `detach()` anywhere in its Repeater — so removing a row from a pivot list destroys a record other parents may share. ADR-0055 recorded its own BelongsToMany reorder branch as not built for the adjacent reason.

**D5 — the demo.** Its own page, on the seeder's `Renderer audit` project. **No migration was needed**: `Project hasMany Task` and `tasks.position` both already exist, the latter added for ADR-0055's reorder demo. The session brief predicted a new child table would be required; reading the code rather than the summary showed otherwise, which is the sixth time that particular correction has been recorded here.

**D6 — the mutation seam.** Membership resolved against the model instead of the relation.

## The seam, stated

Oriel owns no submit. v5 does this work inside a component lifecycle Oriel does not have and does not want. So the capability is **re-shaped**, not ported: the wire carries identity, core owns `validateRelationship()` + `saveRelationship()`, and the application's controller calls the pair. That is the ADR-0055 shape, and the reason is the same — the package can say whether a claim is legitimate; only the app can decide what to do about it.

The one thing an author must know is that the reserved key needs its own FormRequest rule. `validated()` returns only what was validated, so a ruleset that omits it strips every claim and turns each existing record into a create.

## The clone

A cloned row DROPS its key on the client. Keeping it would make two submitted rows claim one record, and the second would overwrite the first; the duplicate-claim refusal catches it server-side, and the renderer prevents it ever being sent.

v5 lands right here by accident — its clone mints a fresh uuid, which misses the existing-records map — while copying the source's whole attribute set, **primary key included**, into the new row's data. On a mass-assignable model that key is then `fill()`ed into the new record. Traced from source and recorded as such; not run.

## The mutation check

Applied to committed work: `everyClaimIsAMember()` resolving through `$relation->getRelated()->newQuery()` instead of the relation's own builder — the mistake a developer actually makes.

Both named-in-advance layers went red. The core test reddened at the refusal, and that exposed a weakness in the suite rather than in the code: the DB assertions sat *after* the refusal assertion, so they never ran. A test that asserts nothing about the response was added for exactly that, and the damage it measures is worse than the design note predicted — not merely the phantom insert, but **two rows where three stood**, because an accepted foreign claim also makes the two unnamed rows look absent and deletes them.

## Consequences

The protocol schema did not move. One fixture added (`nodes/repeater-relationship.json`), pre-flagged; no frozen fixture touched.

The Repeater parity row stays `partial`, and that is the honest reading: `verticalAlignment()` on the table column is now its **only** remaining reason. The dashboard did not move.

## Filed, not built

`$modifyRecordsUsing` and `$modifyRelationshipQueryUsing` (v5's two relationship closures), and `mutateRelationshipDataBeforeFill`/`BeforeCreate`/`BeforeSave` — all closure-travel seams ADR-0046 and ADR-0053 have each already refused, and all four are things the app's own controller already sits in the right place to do.

## References

- ADR-0043 (the item model and its index keys), ADR-0055 (the validate/apply shape and posture seven), ADR-0054 and ADR-0047 (the claim postures), ADR-0063 (the decided shape re-verified above), ADR-0064 (the modes), ADR-0066 (every regression test traverses the real join).

## Amendment (2026-09-27): the default reorder and the flags at the boundary

With reorder on by default (ADR-0112 D1), a relationship-backed repeater defaults it off without an order column and on with one, v5's net effect (`relationship()` calls `reorderable(false)`, `orderColumn()` calls `reorderable($column)`, `Repeater.php:997, 956` at v5.9.0). The D4b guard now refuses a DECLARED reorder without an order column, the buttons included. ADR-0112 D2 adds two refusals to `validateRelationship()`: a keyless row under `addable(false)` and an unclaimed existing record under `deletable(false)`, each refusing the whole request before anything is written, where v5's save ignores both flags.

## Amended by ADR-0146 (2026-10-20)

"The seam, stated" no longer describes the whole path. The review's D25 joined the relationship Repeater to the form's `fillRelationships()` and `saveRelationships()` walks, so core fills it, prefills it for a relation manager and saves it on resource pages and relation managers, from the validated rows, with the reserved key's rule derived (`__key`, nullable and scalar) so a composing request's `validated()` keeps the claim. The pair this record names, `validateRelationship()` and `saveRelationship()`, stays as the low level path for a formless save that does not use the form's walks. An app that called the pair and also `Form::saveRelationships()` creates each new row twice and must drop the pair. A hand written request that feeds `saveRelationships()` must rule `{name}.*.__key`, or rows lose their keys and every save replaces the records. Scoping the relation (D29, round three) is not part of this change.

## Amended by ADR-0147 (2026-10-20)

Of the seams line 91 lists, `$modifyRelationshipQueryUsing` is built. ADR-0147 D29 gives `Repeater::relationship()` an optional name (the field's, as v5 defaults it) and a `modifyQueryUsing` closure, and the scoped query feeds the fill, the prefill read, the claim check, the `deletable(false)` check and the save's delete diff, so a record outside the scope is never deleted. A new row's order value is still numbered over the whole relation, so it cannot collide with a hidden row's. `$modifyRecordsUsing` stays unbuilt, and the three `mutateRelationshipData` hooks on a relationship Repeater are not part of this change.
