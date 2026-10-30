# ADR-0092: The polymorphic picker, and the free half nobody had measured

Date: 2026-09-22
Status: accepted

`MorphToSelect`, gap position 6's third carried member, absent from Oriel entirely. Built at S, down from the M on the row and the S-M in the map's prose. Two records said the same false thing about why it was expensive, and the fact that actually made it cheap appears in neither.

## D1. The "hard half" does not exist

`docs/filament-parity.md` and `docs/gap-to-one.md` both ended their cell with one sentence: *"ADR-0047 already resolves morph relations for the RelationManager attach family and gets the morph-type constraint for free from the relation itself, which is the hard half."*

**It fails on both halves, for different reasons.**

**Wrong side of the morph.** Every morph token in `src/` is `MorphMany`, `MorphToMany` or `MorphOne` — the sides where Eloquent sets the type itself and nothing has to be chosen. `MorphTo`, the side this field exists for, appears only inside an ordering guard that REFUSES it (`src/Schema/Support/RelationPath.php:270`). Positive control in the same scope, so the negative is credible rather than merely unfound: `getMorphType()` is live at `src/Resources/RelationManagers/RelationManager.php:1313` and `getMorphClass()` at `src/Schema/Support/RelationPath.php:204,240@4a9e9201e9`. ADR-0047's own source comment states what its morph-safety is, and it is not a map: a `MorphToMany` already constrains the type to ONE class, which is precisely what a `MorphTo` lacks.

**And there is no constraint to get, in either framework.** v5 takes the relation for two column NAMES and nothing else (`forms/src/Components/MorphToSelect.php:76-77` at v5.8.4). Every candidate is author-supplied through `types()` (`:226`), and each one's alias comes off the model (`MorphToSelect/Type.php:337`). Nothing asks Eloquent what a `MorphTo`'s legal types are, because Eloquent does not know.

So ADR-0047 contributes nothing reusable, and the problem the sentence called hard is not a problem anyone has.

## D2. What actually made it S, and no record carried it

**The builder adds NO NODE TYPE.** v5's `MorphToSelect` is a FIELDSET: its `$view` is the fieldset view (`:32`) and its schema closure returns `[$typeSelect, $keySelect]` (`:164`). Oriel ships `fieldset` and `select` already, so this serializes to a fieldset with two select children, and the renderer is not touched at all. `Country` was the first builder to emit an existing node type; this is the second, one level up.

**And the re-scoping that looks like the hard part is free.** ADR-0048's round trip evaluates every prop CLOSURE against the reactive state bag at serialization (`Component::resolveProps()`), and a form opts ITSELF into reactivity when it sees a closure declaring `$get` (`Component::needsReactivity()`). So `options(fn (Get $get) => ...)` on the key select re-resolves on the server every time the type select moves. No client-side sibling dependency was needed and none was built.

**One thing about that was NOT free, and it cost a red test to find.** `Form::reactive()` pushes the context down by WALKING the tree, so a child that does not exist until serialization never receives one — and the first `$get` inside it throws the reactive-form error while sitting inside a perfectly reactive form. The two selects are therefore materialised as soon as there is enough to build them, with everything the author can still change afterwards reaching them as a Closure over `$this` rather than as a captured value.

## D3. The columns come from Laravel's convention, not from a live relation

v5 reads both column names off the relation (`$relationship->getMorphType()`), which needs a model instance. Oriel has one on a resource page and not on an ordinary page form, and requiring `Form::model()` would have scoped this field to resource pages alone.

`morphTo('assignable')` names its columns `assignable_type` and `assignable_id` by Eloquent's own default. The convention is therefore the framework's rather than this record's, and `columnNames()` covers an application that renamed them. v5 has no such hatch and does not need one.

## D4. The key selector is DISABLED, where v5 hides it

v5 hides the key select until a type is chosen (`:124`) and then immediately adds `dehydratedWhenHidden()` (`:125`) so the column reaches the server anyway.

**Oriel cannot pair those, and the asymmetry is structural.** ADR-0048 made a hidden field ABSENT from the schema, and an absent field is filtered out of the submitted body on any reactive form. So hiding it would mean that on an EDIT screen a reader clearing the type posts `assignable_type` and not `assignable_id`, and the stale foreign key survives in the database pointing at a record of a class nobody chose.

A disabled control posts its key and says plainly that it is waiting on the selector above it. The divergence is visual; the alternative was a data defect.

## D5. The alias defaults to the model's own morph class

`Type::make(User::class)` stores whatever `getMorphClass()` returns, which is the class name unless the application registered a morph map. An app with a map gets its short alias without writing it twice, and `alias()` pins one explicitly. Two types that would store the same alias are refused at construction, because the stored column could not tell them apart afterwards.

The model class is checked where it is first NEEDED rather than at `make()`, which is what lets a documentation fragment name a model this package does not have.

## What is FILED rather than refused

- **Async options for the key selector.** The options route carries no discriminator today: the client builds exactly `?search=`, the controller reads only the field and the search, and `Resource::searchOptions()` rebuilds the form cold with no state. Widening that is a real design decision about whether the options route becomes state-aware, and it deserves its own argument rather than riding in here. An app-owned route works today, because `optionsUrl()` takes a Closure and every prop closure sees `$get`.
- **`typeSelectToggleButtons()`.** Newly buildable: ADR-0091 shipped the field it needs, one record earlier.

## What is REFUSED, with grounds

`preload()` (Oriel's Select throws without `relationship()`, and this slice embeds its options, so forwarding it would throw from inside a guard about relationships), `native()` (Oriel derives native-versus-combobox on the client from `multiple`/`searchable`/`optionsUrl` rather than from a flag), `allowHtml()` (the standing markup line), and `searchingMessage()` (no Oriel equivalent; `loadingMessage()` is a different message v5 also has separately).

Two members of v5's own `Type` are DEAD in v5.8.4 and are not ported: `$optionsLimit` with its getter has no writer and no reader inside that class (positive control: `getTitleAttribute()` is called at four sites in the same file), and `titleColumnName()` is marked deprecated in favour of `titleAttribute()`.

## What the visual pass caught

The fieldset's legend and the type selector's own label both read "Assigned to", one directly under the other. A suite cannot see a stutter: both labels were correct, both were associated with the right control, and axe was happy with two elements that each said the right thing.

v5 had already answered it and this record had missed it: BOTH child labels are hidden (`MorphToSelect.php:88,102,117`), leaving the legend to name the pair. Hidden rather than dropped, so each word stays on the wire as its control's accessible name — which is the half that matters to a reader who cannot see the legend doing the grouping in the first place.

## The demo's database change, recorded because it needed permission

No playground model had a `morphTo` at all — `Project::labels()` is a `morphToMany`, the other side. The maintainer approved a dated migration adding `nullableMorphs('assignable')` to `tasks`, a `Task::assignable()` relation, and two seeded rows, before any of it ran. The migration has a `down()`.

## Verification

- Wire: `fixtures/nodes/morph-to-select.json`, a fixture ADDITION carrying the enclosing reactive form, because the field only means anything inside one. No fixture was modified.
- The suppression assertion ships with its positive control: the key selector is disabled and empty with no type chosen, and enabled and filled with that type's records once one is.
- Rule 9 at the browser layer: the round trip is asserted by what comes back enabled and by which records it carries, not by the DOM alone.
- Axe: both modes, on the disabled default state AND on the filled state a reader actually works in.
