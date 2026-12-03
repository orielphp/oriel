# ADR-0017: Serialization-time closures

Status: accepted

Date: 2026-07-16

## Context

Oriel's builders have been closure free since ADR-0002 excluded higher level vocabularies, including reactivity, from the wire protocol. ADR-0011 and ADR-0012 each name the surface they were leaving out explicitly: declarative column formatting instead of `formatStateUsing`, a strict equality filter instead of a closure driven query, row actions with only a `{key}` placeholder instead of a record aware url. ADR-0013 makes the boundary a principle rather than an omission: "the wire carries plain values only and no closures, deferred to a future reactivity record." That deferral has sat in the index, cited by name, since ADR-0002.

This record fulfills the closure formatting and closure driven configuration portion of that backlog, and does so deliberately without touching what those earlier records meant by "reactivity." Nothing here puts a closure on the wire, and nothing here gives the client a way to re-evaluate anything without a full request. A closure is an authoring convenience that runs once, server side, while a schema tree is being turned into JSON, in exactly the same spirit ADR-0013's `configureUsing` closures already run server side before serialization. What ADR-0013 did for construction-time global defaults, this record does for per-instance props resolved at serialization time. Genuine wire side reactivity (a filter query that re-runs without a full page load, a condition that flips without a server round trip, partial re-renders) is not this record and remains deferred to whatever future record eventually claims that name.

Filament's own closure evaluation machinery was verified live against `filamentphp/filament` at `ref=5.x` (the same verification discipline ADR-0016 established for the concern trait topology): `Filament\Support\Concerns\EvaluatesClosures::evaluate()`, its named and typed injection resolution order, `Filament\Tables\Columns\Concerns\CanFormatState::formatStateUsing()`, `Filament\Tables\Table\Concerns\HasRecordUrl`, and `Filament\Schemas\Components\Concerns\CanBeHidden`. Oriel adopts the same evaluation semantics as its ubiquitous language, the same discipline ADR-0016 recorded for the concern trait topology, without adopting Filament's Livewire runtime, its per request container scope, or its opt in visibility cache.

## Decision

### D1: Evaluation machinery

A new trait, `Oriel\Oriel\Schema\Concerns\EvaluatesClosures`, carries one method:

```php
protected function evaluate(mixed $value, array $named = []): mixed
```

A non `Closure` value passes through unchanged. A `Closure` is resolved parameter by parameter, in this order: an exact parameter name match in `$named`; failing that, a scan of `$named`'s values for one that is an instance of the parameter's declared class type (this is what lets `recordUrl(fn (User $user) => route(...))` work even though the injected value is keyed `record`, not `user`); failing that, the real Laravel container, `app()->make($type)`, for a class hinted parameter that is bound or instantiable; failing that, the parameter's own declared default value; failing that, `null` if the parameter accepts it; failing all of those, an `InvalidArgumentException` naming the unresolved parameter.

The trait is standalone rather than folded into `Component`, because the closure driven surface is not confined to the `Component` hierarchy. `Column` (D4) is a sibling value object, not a `Component` subclass, and needs the identical resolution algorithm for `formatStateUsing`. `Component` and `Column` both `use EvaluatesClosures`; neither owns it exclusively.

This is a deliberate simplification of Filament's own two array (`$namedInjections` / `$typedInjections`) signature into one, because Oriel's curated v1 surface (D2) never needs to distinguish a name collision between the two, and because scanning the single `$named` bag for a type match already covers the practical case Filament's separate typed array exists for.

### D2: Curated closure-accepting props v1

| Prop | Class(es) | Injections |
| --- | --- | --- |
| `label` | `Concerns\HasLabel` on `Action`, `ActionGroup`, `Field` (and every field subtype: `Checkbox`, `Toggle`, `TextInput`, `Textarea`, `Select`) | none |
| `placeholder` | `Concerns\HasPlaceholder` on `TextField` (`TextInput`, `Textarea`), `Select` | none |
| `helperText` | `Field`, all field subtypes | none |
| `default` | `TextField` (string), `BooleanField` (bool), `Select` (string\|int\|float) | none |
| `disabled` | `Field`, all field subtypes | none |
| `options` | `Select` | none |
| `submitLabel` | `Form` | none |
| `url` / `action` / `label` | `Action`, page level only | none |
| `emptyStateHeading` / `emptyStateDescription` | `Table` | none |
| `content` | `Heading`, `Text` | none |

`SelectFilter::options()` is explicitly out of scope: ADR-0012 D3 already states it is closure free by design ("the only query it can express is `where(attribute, value)`"), and this record does not revisit that.

Every prop above evaluates with an empty named bag; none of them is record aware. A closure here exists to defer *when* a value is computed (the common case is `fn () => config(...)` or `fn (Request $request) => ...`, read at serialization instead of at construction), not to vary the value per row. Record aware formatting is D4's separate, narrower surface.

`Component::resolveProps()`, the existing per-component computed props hook (already overridden by `Action`, `Form`, and `Table`), gains one responsibility in its base implementation: every `Closure` valued entry in `$this->props` is resolved through `evaluate()` before the array is returned. Subclass overrides call `parent::resolveProps()` first, so their own post-processing (`Action`'s confirm object completion, `Form`'s chrome default merge, `Table`'s columns computation) sees already resolved values. This is what makes the i18n interplay fall out for free: `Form::resolveProps()`'s `$props['submitLabel'] ??= $this->chrome('forms.submit')` runs after evaluation, so an author's closure result wins when it resolved to a non null value, and the localized default applies only when the closure resolved to `null` or `submitLabel` was never set. The closure result wins over the `trans()` default; that is the entire evaluation order.

Canonical minimisation (ADR-0002) still applies to closure valued props that carry an omit-when-default rule (`disabled(false)`, `default('')`, `default(false)`). A setter cannot compare an unresolved closure to its wire default, so when given a `Closure` it always stores it; the omission check re-runs after evaluation, in `resolveProps()`, against the same wire default a literal call would have used. A literal (non closure) call is unaffected: the existing eager set-time omission stays exactly as it is today, so every frozen fixture is untouched.

`Action`'s `url()` / `action()` exclusivity guard stays a set-time check on prop key presence (`hasProp($conflicting)`), unchanged. The guard is about whether the *other* setter was ever called, not about what either closure resolves to, so it needs no awareness of evaluation at all.

Amendment (2026-07-25), the table placeholder guards. The ADR-0012 D4 rule (a row action's `url`, `action`, or string `prefill` may carry `{key}` and no other placeholder) and the ADR-0019 D1 rule (a toolbar action may carry none) are the opposite case to the exclusivity guard above: they are about what the value *is*, so a `Closure` valued setter must be scanned after it resolves. ADR-0031 D6 moved these guards off serialized nodes and onto the builders, which fixed a real problem (registration must not force a context-dependent modal schema to serialize) and silently dropped closure coverage with it, since a builder has no string to read. The rules now live in one place, `Schema\Support\PlaceholderScope`, an enum whose `Row` and `Toolbar` cases each own their message, and they run twice against the same value: `recordActions()` / `toolbarActions()` scan the literal candidates at registration, where failing fast is the better authoring signal, and stamp their scope onto each action (an `ActionGroup` forwards to its entries at any section depth). `Action::resolveProps()` then applies the stamped scope to the resolved `url`, `action`, and string `prefill`, so a closure returning `/x/{id}` on a row action, or any placeholder at all on a toolbar action, throws where the value first exists. Rescanning an already-passed literal is idempotent and keeps one rule with one call site. An action registered in two contexts keeps the last stamp; one instance belongs to one context, and the pair of rules is contradictory enough that such reuse already fails at registration.

This amendment lives here rather than in ADR-0031 because the rules themselves are unchanged (ADR-0012 D4 and ADR-0019 D1 still own them) and what the fix restores is *when* a guard sees a value, which is this record's subject.

### D3: `visible()` / `hidden()`

Every schema component gains:

```php
public function visible(bool|Closure $condition = true): static
public function hidden(bool|Closure $condition = true): static
```

`Component` carries two independent slots, `$visibleCondition` (default `true`) and `$hiddenCondition` (default `false`), matching Filament's actual `CanBeHidden` shape rather than merging them into one negated closure (a merge would replace a `hidden()` closure's own reflectable signature with a generic wrapper, breaking D1's name and type based injection for it). Visibility is `evaluate($visibleCondition) && ! evaluate($hiddenCondition)`.

Omission is a property of the *parent*, not the node itself. The list building step inside `toNodeGuarded()` (the one that turns `$this->children` and each `$this->slots` entry into wire nodes) filters out any component whose `isVisible()` is false before calling `toNodeGuarded()` on it, so an invisible component's entire subtree, including any of its own closures, is never evaluated and never touched. The root component passed to `Envelope::make()` is never itself gated; `visible()` / `hidden()` take effect only on a component placed inside another's `schema()`, `slot()`, or `recordActions()` list.

Inside `recordActions()`, `visible()` / `hidden()` are allowed, and evaluate exactly once, table level, with no `$record` injection. Record aware action visibility (a specific action hidden for a specific row) is explicitly deferred: making it record aware would require the wire to carry, per row, which of the table's once declared actions apply to that row, a new per-row field beyond `_key` and `_url` (D5), which is exactly the wire delta discipline D6 exists to hold the line on. A future record can revisit this if a real caller needs it; v1 does not ship it.

Construction guards (`Action::guardExclusive`, `ActionGroup::assertValidActions`, `HasRecordActions::assertOnlyKeyPlaceholder`) are unaffected: they validate the authored, static list of components at construction, not anything about runtime visibility.

An `ActionGroup` whose every child resolves invisible at serialization still emits its own node (an empty `children` key is simply omitted, per existing canonical form); it does not re-check emptiness and omit itself. The construction-time non-empty guard covers authoring intent only. This is a known, accepted v1 rough edge (a kebab trigger with an empty menu), not a defect to solve this record.

### D4: Record-aware column closures

`Column` (the ADR-0016 dated amendment base introduced ahead of this record, see below) gains:

```php
public function formatStateUsing(Closure $callback): static
```

evaluated with `state` (the raw cell value), `record` (the row source: an Eloquent `Model` on the `query()` path, a plain array on the `records()` path, stated honestly rather than papered over with a shared interface neither path actually offers), and `column` (`$this`).

`format()` moves from an abstract per-column method to one concrete implementation on `Column`: a passthrough when `formatStateUsing` is unset, otherwise `evaluate()` against the closure above. `TextColumn::date()`, `dateTime()`, and `numeric()` are rebuilt as convenience methods that each call `$this->formatStateUsing(...)` internally with a closure preserving today's exact null and not-applicable passthrough behaviour, collapsing to the single slot Filament itself uses. This is literal parity with v5, where `date()` / `numeric()` / `formatStateUsing()` all write the same property and whichever was called last wins; Oriel adopts that rather than inventing its own precedence order between formatters that happen to live on different properties. The only observable behaviour change is for the previously untested, and previously order independent, case of calling more than one formatter on the same column; every existing test, which exercises exactly one formatter per column, is byte for byte unaffected.

Only cell values change under this decision. `Column::toArray()`, the wire `columns` array, carries no closures and no new keys; there is no wire shape delta here at all, only a difference in which display string a given raw value formats to.

### D5: `recordUrl` and row navigation

`Table` gains a new table specific concern, `Table/Concerns/HasRecordUrl`:

```php
public function recordUrl(string|Closure|null $url, bool|Closure|null $shouldOpenInNewTab = null): static
public function openRecordUrlInNewTab(bool|Closure $condition = true): static
```

matching the confirmed v5 signatures. `recordUrl`'s closure evaluates once per row with `record` injected (the same `Model|array` duality as D4); when it resolves to a non null string, the row gains a reserved `_url` key beside `_key`, omitted otherwise. `openRecordUrlInNewTab` evaluates once, table level, no `$record` (the same carve-out D3 uses for `recordActions` visibility), and becomes an ordinary additive boolean prop on the table node itself, `recordUrlOpensInNewTab`, omitted when false. It is not a per-row field; the reserved row-level pair stays exactly `{_key, _url}`.

The renderer interaction, proposed and approved this session:

A navigable row's first cell content becomes a real `<a :href="row._url">`, not a `<tr tabindex="0">` with a custom keydown handler. A screen reader announces it as a link, it is reachable in normal tab order and appears in a link rotor, and `Enter` navigates through native browser behaviour with no bespoke keyboard code. This was the explicit choice over the row-level tabindex pattern, which reads as a generic row to assistive tech with no discoverable way to know it activates, a gap axe's automated checks do not catch and a manual screen reader pass does. `openRecordUrlInNewTab` becomes a real `target="_blank" rel="noopener noreferrer"` on that anchor, not a `window.open` call, for the same reason: a real anchor attribute is honestly what it is, to every consumer including assistive tech, a JS workaround is not.

The rest of the row remains click-navigable for mouse convenience through a guarded row click handler: `event.target.closest('a, button, input, select, label, [role="menuitem"]')` short-circuits navigation. This covers the row action kebab trigger (a real `<button>`) and any flat row action generically; the dropdown menu's own content is already Reka-portalled to `document.body`, structurally outside the row's DOM subtree, so a menu item click cannot reach the row handler regardless of the guard.

Amendment (2026-07-19), the anchor column. The renderer originally wrapped the row's positional first cell in the `<a>`. Once ADR-0025 let a column be `fixed()`, pinning an avatar `ImageColumn` to visible index 0, that positional rule turned the row link into an image link, which assistive technology announces far less usefully than a text one (an image's alt text in a link rotor rather than the record's name). The anchor now rides the first visible text column, falling back to the first visible column only when a table declares none. It reads `visibleColumns`, so hiding or reordering a column through the column manager (ADR-0025) moves the anchor for free. There is no wire change: the reserved `{_key, _url}` pair and the anchor's `target`/`rel` are untouched, and this is purely which cell the renderer wraps. Verified renderer-side (`recordLinkColumnKey`, unit-tested for the text-first pick, the image and icon fallback, and the hidden-column interplay) and on `/oriel-users`, where the avatar is pinned first yet the link rides the Name column.

### D6: Protocol statement

Closures never serialize. `evaluate()` always runs server side, during `resolveProps()` / row serialization; only its resolved, plain value ever enters `$props` or a row array. Verified directly against `protocol/oriel-protocol.schema.json`: the node envelope (`type`, `props`, `children`, `slots`, `key`) is closed with `additionalProperties: false`, but `props` itself is `{"type": "object", "minProperties": 1}` with no such restriction inside it, so any new prop key, on any node, is schema-valid without a protocol schema edit. The reserved *row* level delta introduced by this record is exactly the pair `{_key, _url}`; `recordUrlOpensInNewTab` is an ordinary additive table prop, no different in kind from any other optional boolean, and is not part of that reserved pair. The row security whitelist test (ADR-0011 D3) widens from allowing exactly `_key` to allowing exactly `{_key, _url}` and nothing else underscore prefixed.

A new fixture, an interactive table variant carrying a row with `_url` and a `formatStateUsing`-shaped formatted value, is added alongside the existing table fixtures. Every fixture that predates this record is byte for byte unchanged, because nothing about an existing, non-interactive table's serialized output is touched by any decision in this record.

### D7: Testing doctrine

An injection matrix suite covers `evaluate()` directly: a named hit, a type-scan-of-the-named-bag hit (the `User $user` keyed `record` case), a container fallback hit, a declared default, and the missing-parameter exception naming the parameter. Visibility omission is covered including a nested subtree, asserting a hidden ancestor's descendants are never present on the wire and never themselves evaluated (a spy closure inside the hidden subtree that would fail the test if called). Per-row evaluation is asserted by count: a `formatStateUsing` closure on an N row table is called exactly N times, not once per prop access and not zero times through any accidental caching, consistent with the no caching, single serialization pass this record commits to.

## Alternatives considered

- **D1**: baking `evaluate()` directly onto `Component` rather than a standalone trait. Rejected because `Column` is not a `Component` subclass and needs the identical algorithm for D4; a `Component`-only method would either be duplicated on `Column` or force `Column` into the `Component` hierarchy it was deliberately kept out of.
- **D2**: deferring the `Action` `url()` / `action()` exclusivity guard to serialize time, checking resolved values instead of prop presence. Rejected: it would let both setters be called without error until a request actually serializes the tree, a materially weaker fail-fast than today's construction-time guard, in exchange for no actual capability.
- **D3**: `ActionGroup` re-checking emptiness after visibility filtering and omitting itself when empty. Rejected for v1 as an added serialize-time emptiness path solving a rare edge case (every row action on a group gated off simultaneously) that construction-time validation already covers for the authoring case that matters.
- **D4**: rebuilding `date()` / `numeric()` on top of `formatStateUsing()`'s single slot was itself weighed against keeping Oriel's existing separate `$dateFormat` / `$numeric` properties with `formatStateUsing()` as a third, always-wins slot. The single slot design was chosen for literal v5 parity; see Decision D4.
- **D5**: exposing a navigable row as `<tr tabindex="0">` with `@click` and `@keydown.enter`. Rejected in favor of the first-cell link overlay; see Decision D5 for the accessibility reasoning.

## Consequences

Every curated prop in D2 widens from its literal type to `literal|Closure`; every widening is additive, and no existing call site (which never passes a `Closure` today) changes behaviour. `phpstan analyse` stays at level 9 with a zero baseline; `pint --test` stays clean; every fixture that predates this record stays byte identical; the parity and coverage guards in `BuilderParityTest.php` fail then pass for the one new interactive-table fixture, the expected signal per ADR-0009. Because this record changes rendered output (a table row becomes clickable, a cell's formatted value can now depend on `formatStateUsing`), the playground browser suite, both color modes, serious level axe, is required green before the session closes, per the ADR-0016 rigor levels and the core `CLAUDE.md` standing rule.

## Deferred

- Record-aware `recordActions()` visibility (a specific action hidden for a specific row), deferred per D3 for the wire-shape reasoning stated there.
- Genuine wire side reactivity: a closure driven filter or search query, a condition that updates without a server round trip, partial re-renders. This remains the still-unwritten record ADR-0002, ADR-0011, ADR-0012, and ADR-0013 have been calling "the reactivity record"; this record does not claim that name or that scope.
- Per-evaluation caching or memoization of a resolved closure value. v1 is a single serialization pass with no cache, matching Filament's own default (unmemoized) behaviour rather than its narrow, opt-in visibility cache scoped to `Schema::getState()`.

## References

Builds on ADR-0002 (the closure free wire boundary and its reactivity deferral), ADR-0005, ADR-0011, and ADR-0012 (each of which names a closure driven surface it left out, citing "the reactivity record"), ADR-0013 (the construction-time closure precedent this record's serialization-time model mirrors), ADR-0016 (concern trait placement, the rigor levels, and the Column base amendment this record builds directly on). Filament v5 closure evaluation semantics verified live against `filamentphp/filament` at `ref=5.x`: `packages/support/src/Concerns/EvaluatesClosures.php`, `packages/tables/src/Columns/Concerns/CanFormatState.php`, `packages/tables/src/Table/Concerns/HasRecordUrl.php`, `packages/schemas/src/Components/Concerns/CanBeHidden.php`, `packages/schemas/src/Concerns/HasState.php`.

## Amendment, 2026-07-26 — `recordUrl()` substitutes `{key}`, and obeys the row placeholder scope

D5 left one inconsistency, filed the same day it was found and resolved here. `Column::url('/x/{key}')` substitutes `{key}` client side, through the same `encodeURIComponent` path a row action and an editable cell endpoint use. `Table::recordUrl('/x/{key}')` did not: a row url resolves server side into `_url` and was emitted verbatim, so the literal `{key}` reached the `href` and the link 404d. Every working call site had quietly settled on the closure form instead.

Two sibling APIs spelled the same way behaving differently is the defect, not the missing feature. The fix makes the string form of `recordUrl()` behave exactly as `Column::url()`'s does:

- **The `PlaceholderScope::Row` contract applies.** `{key}` and nothing else, asserted twice as the 2026-07-25 amendment prescribes: once at registration for a literal, where failing fast is the better authoring signal, and once at serialization for the string a `Closure` resolves to, which registration cannot see. `recordUrl(fn () => '/x/{slug}')` now throws where the string first exists.
- **Substitution happens server side**, in `withRecordUrl()`, rather than being deferred to the renderer as a column url's is. A row url is already resolved per row at that point and the row key is in hand, so shipping a placeholder to the client only to substitute it back would add a wire concept for nothing. The observable behaviour is what has to match, not the layer.
- **The encoding matches too.** `rawurlencode()` and `encodeURIComponent()` agree except on the five sub-delimiters `!*'()`, which the JavaScript function leaves unreserved. `Table::encodeRowKey()` folds those five back, so a key containing one produces the same href through either API. A narrow divergence, deliberately closed: the whole point of this amendment is that the two spellings agree, and "agrees except in rare cases" is the same trap one size down.

Additive for every existing call site, since a url with no `{key}` in it is untouched and no working call site could have contained one.


## Amendment 2026-09-28: typed parameters resolve in v5's order

D1 simplified Filament's two arrays of injections into one bag, and said a scan of the bag's values for "an instance of the parameter's declared class type" covered the case Filament's typed array exists for. It covered more than that case. A parameter typed with an interface or a parent class that the record also satisfies received the record: in a table row's modal, `Authenticatable $user` was the row whenever its model was a user, where Filament hands it the signed-in user. ADR-0114's review filed this, pre-existing, and it applied to every closure the evaluator runs.

**v5, re-derived at v5.9.0 (`222ece3`, a fresh clone).** `EvaluatesClosures::resolveClosureDependencyForEvaluation()` (`packages/support/src/Concerns/EvaluatesClosures.php:43-103`) tries, in order: the name among the named injections; the type as an exact key among the typed injections; the class's own defaults by name, then by type; the evaluating object itself when the name is its evaluation identifier or it `is_a()` the type; the container, except for a model subclass the container has no binding for (`:85-90`); the declared default; `null` for an optional or nullable parameter; otherwise an exception. No step asks `instanceof` of a held value. Every by-type default matches exact class strings: the record answers `Model::class` and its own class and nothing else (`packages/schemas/src/Components/Component.php:96-113`, `packages/tables/src/Columns/Column.php:113-131`), and an action adds its selected query for `Builder::class` and its records for the two collection classes (`packages/actions/src/Action.php:592-601`); call sites pass the record the same way (`packages/forms/src/Components/Select.php:1484-1494`). Laravel binds `Authenticatable` to the signed-in user (`vendor/laravel/framework/src/Illuminate/Auth/AuthServiceProvider.php:46-49`).

**The order now.** The bag stays one array, since its keys already say what each value is; only the type step narrows. A class-typed parameter not matched by name takes a held value whose own class it names, or the record, a query or a collection by its base type (`Model`, `Builder`, both collection classes), as v5's typed injections do; then the evaluating component for a type it satisfies (v5's self step, which Oriel did not have, so `Table $t` inside a table's own closure used to be a fresh table from the container); then the container, which no longer builds a fresh model it has no binding for, so `?Project $project` with no record is `null` rather than an empty model. `MountedAction` stays Oriel's typed injection for the nearest parent (ADR-0113).

**Blast radius, counted before the fix.** The old type step was instrumented to log every pick where it disagreed with v5's rule, and the container step every resolution the self step or the model guard would change, and all three suites ran under it: the core suite (4,556 tests, the 514 serialized docs snippets among them), the playground's unit suite (609) and its whole browser suite (901). No shipped closure changed. A positive control proved the instrument fired through both runners. A static scan of 960 class-typed closure parameters across the three repos and the docs found every interface- or abstract-typed one resolved by name, or not an evaluated closure at all. The one other difference the instrument found is kept as a divergence: an untyped parameter nothing supplies throws, naming it (`tests/ColumnClosuresTest.php`), where v5 passes `null`, because a misspelled parameter name would otherwise evaluate to `null` silently.

**What was built.** `EvaluatesClosures::evaluate()` alone (`BASE_TYPED_INJECTIONS`, the self step, the model guard), pinned by `tests/EvaluatorOrderTest.php`: the signed-in user for `Authenticatable`, a bound interface from the container, the record for `Model` and its own class, nothing for a parent class, no fresh model, the self step on a parent type only it can answer, and the base types on values only they can match. Four mutants were named in advance and all were killed; two survived a first draft of the pins and each gained a value only its arm can match. `CanBeMounted::mountResolves()` needed no change: it already refused a model under any name but `$record`, and it agreed with the new order on the mount's bag.

## Amended by ADR-0145 (2026-10-19)

The curated set of closure accepting setters is no longer the boundary: about 40 scalar only setters across actions, action groups, columns, entries, filters, tables and fields now take `T|Closure`, resolved once at serialization. The setters left literal, each with its ground, are listed in ADR-0145 D1.

## Amendment 2026-12-03: a PHPStan rule checks closures beside the evaluator

The evaluator is unchanged, and so is every setter's signature, every closure an app writes, and the wire. Static checking is added beside it, as the maintainer's decision D24 of the type safety pass asked, so that a misspelled parameter name, a parameter typed with something the evaluator cannot inject, and a return type no value of the setter's type matches are reported by `composer analyse` and no longer by a request. A misspelled nullable parameter is the worst of them: the evaluator's last step hands it `null`, so nothing fails anywhere.

**What was built.** `Oriel\Oriel\PHPStan\ClosureInjectionRule` (about 300 lines, shipped in core, registered by `extension.neon` and by `extra.phpstan.includes` for apps with `phpstan/extension-installer`) and `ClosureBags`, one registry holding, per receiver family, each injected name and the type it carries. The rule reads a closure or arrow function literal passed to a setter whose native type is a value or a closure, on a receiver whose type is one of the builders. It mirrors the evaluator's order: a name in the bag, then a class type (resolved by type or from the container, so silent), then a default, then null for a nullable, else a refusal. Identifiers: `oriel.closureParameter`, `oriel.closureParameterType`, `oriel.closureReturn`. Nothing in `src/PHPStan` is referenced by a class an application loads, which `tests/PHPStan/ClosureBagsTest.php` pins.

**Decided here.** A family's set is the union of the names any of its setters can receive, so the rule does not know which setter gets which extra (the skeptic's R1-P2, deferred). A setter taking only a closure is skipped: of those, the builder calls some with positional arguments (`recordLabelUsing()`, `walk()`, `configureUsing()`), and the rule cannot tell them from the ones it evaluates by name. Two setters that take a value or a closure are listed as exceptions in `ClosureBags`, found by the gate: `Action::action()`, whose string alternative is a route key and whose closure does the work and returns anything, and the three `Table::filters*Action()` label setters, which call their closure positionally with the default. The return check judges only scalar and null expected types, and a closure that returns `null` or nothing is always allowed, because that leaves the option unset.

**The gate.** Run before the rule was committed, over two corpora with a scratch configuration (the playground's own at level 9 plus the extension, and core's `tests/` at level 0 with only this rule on). The playground: 381 closures checked, 0 findings; 106 more passed to setters that take only a closure were skipped. Core's tests: 1,200 checked, 12 findings, every one a test that passes a bad closure on purpose to pin the runtime refusal (`imageWidth()` returning an array, `url()` returning `true`, a summarizer closure asking for `$record`, and nine more). No false positive remains. The first draft reported 78 on the playground and 24 on the tests, all false: the `action()` string alternative (the majority), a closure that may return `null`, the three positional filter setters, and the name `index`, which an image column's `alt()` injects and the registry lacked. Each became a pinned case in `tests/PHPStan/data/silent.php`. Core analyses itself with the rule on (`phpstan.neon.dist` includes `extension.neon`, because the extension installer does not load the root package's `extra`, which was tested), at level 9 with no baseline.

**The registry is tied to the runtime.** `ClosureBagsTest` reads the source of every class that evaluates closures, with its parents and traits, and fails when one injects a name the registry does not hold for it; it fails when the registry offers a name no source mentions; it checks the base bag against `ReactiveContext::namedBag()`; and it checks the bag each family builds for a real closure. The test found two names the first registry lacked (`index` on an image entry and column, and `data` on layout containers that save through a relationship). What the scan cannot see is a name added to an array built far from the evaluating class; the gate and the playground are the second line there.

**Not BREAKING.** Nothing an app calls changes. An app that turns the rule on may see findings in code that was already wrong, or already worked by luck.

## Amendment 2026-12-03 (second): bool options accept any closure return, and callbacks called by name are checked

The maintainer's decision D29 on the type safety pass: the return check no longer reports a closure whose return type is disjoint from a bool option (`visible(fn (): string => 'x')`, or an arrow function returning a typed property), because the runtime casts the answer to a bool and Filament apps often write truthy returns. The check stays for the other scalar options (`string`, `int`, `float` and their nullable forms).

**The premise was checked and holds only in part.** `Component::isVisible()` casts with `(bool)` for `visible()` and `hidden()` (`Component.php`, the conditions at lines 488 and 489 and `conditionAt()` at 436), and so does every property backed setter the audit read (`(bool) $this->evaluate($this->x)`, about 110 of them: `addable()`, `deletable()`, `collapsible()` on a column group, a column's `hidden()`, `toggleable()` and the rest). Two groups do not cast, and the rule keeps reporting them. First, about 100 setters hand the closure to `propUnlessResolved()`, so `resolveProps()` puts the answer on the wire as given: `Tabs::contained(fn () => 'x')` sends `"contained":"x"`, and so do `Field::disabled()`, `required()`, `autofocus()`, `Section::secondary()`, the file upload flags and the rest. The rule finds these from the setter's own source (the parameter reaches `prop()`, `propUnless()` or `propUnlessResolved()`), so a new one needs no entry. Second, the setters that read the answer strictly, listed in `ClosureBags::UNCAST_BOOL`: `disabled()` on layout containers (`disablesWhatItHolds()` compares `=== true`), the validation shortcuts (`rule()`, `accepted()`, `email()`, `integer()`, `numeric()` and the rest, compared `!== true` in `resolveDeclaredRules()`), `dehydrated()`, `uniqueValidationIgnoresRecordByDefault()`, `MorphToSelect::required()`, `searchable()` and `typeSelectToggleButtons()`, `ModalTableSelect::multiple()`, `Table::selectable()` and the rich and markdown editors' `fileAttachments()` and `disableAllToolbarButtons()` (an `is_bool()` or `=== true` on the answer), and the repeater and builder item header and label setters that delegate to a wire prop. The maintainer's rule is therefore narrower than its wording: a closure on those still reports a non bool return.

**The list is tied.** `ClosureBagsTest` checks that every listed setter exists and takes a bool or a closure, and counts the places the source compares a closure answer strictly with `true` or `false` (28 today), failing when a new one appears so its setter is reviewed. The scan cannot see a strict read through a variable or an accessor it does not name, so the count is a ratchet, not a proof. The older round 33 test that pinned the opposite (a `string` return on `visible()` is reported) is corrected, and two of its cases became silent cases.

**Not BREAKING.** The rule reports less. Nothing an app calls changes.

**Pure callbacks (D28).** The maintainer's decision D28 on the same pass: the rule also checks the callback setters (a parameter typed `Closure` or `?Closure` and nothing else) that the builder calls by name, for parameter names and declared types and never for the return. Those are the ones whose stored closure ends in `EvaluatesClosures::evaluate()`: the hooks `afterStateUpdated()`, `before()` and `after()` and the other action lifecycle hooks, `mountUsing()`, `modifyQueryUsing()`, `searchUsing()`, `formatStateUsing()`, `query()`, the relationship and select callbacks (`getOptionLabelUsing()` and the rest), the item control actions and the like. The ones the builder calls with positional arguments stay out (`configureUsing()`, `walk()`, `recordLabelUsing()`, the trigger and url setters, `pageDefaults()`), and so do two it could not classify (`Action::using()` and `process()`, which take the caller's own parameters) and one it never calls (`ModalTableSelect::tableSelect()`, which refuses).

**How the rule knows.** A list, tied by a test, because the class cannot be derived from the code without following a stored closure across files. `ClosureBags::CALLED_BY_NAME` holds the checked setters and `ClosureBags::POSITIONAL` the silent ones, which now also holds the three value or closure setters round 33 listed there, so there is one mechanism. `ClosureBagsTest` reads every builder class under `src` and fails when a callback setter is in neither list or in both, and when a listed setter no longer exists. It also ties the names the callbacks are handed: the registry holds every key the action lifecycle's `$named` bag carries from `Page` and the controllers, and every name the table hands a column's `searchable()` query closure, which the column never evaluates itself (the gate found that one: a column's search closure takes `$query` and `$search`, and the first draft of the registry lacked them).

**The gate.** Run before the commit, as for the first rule. The playground: 379 value or closure closures and 101 pure callbacks checked by name, 7 skipped as called by position, 0 findings, no false positive. Core's tests (level 0, only this rule): 1,188 and 459 checked, 47 skipped, 18 findings, every one a test that passes a bad closure on purpose (the 12 of the first gate, a column closure that must throw naming an unknown parameter, and five `mountUsing()` cases that pin the refusal of a name a mount cannot supply or that a nullable unknown name is handed `null`). One false positive was found and fixed (the column search names above). Core analyses itself with the rule on and no ignore.

**Not BREAKING.** An app may see findings in callbacks that were already wrong.
