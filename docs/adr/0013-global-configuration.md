# ADR-0013: Global configuration

Status: accepted

Date: 2026-07-16

## Context

Every builder in Oriel is configured per instance. A field sets its own label and its own validation flags, a table sets its own per page options, and an action sets its own color, each through the fluent setters the component exposes. This is the right default, but it leaves no place to state a decision that should hold for every instance of a type across an application. A team that wants every table to offer the same page size options, or every notification to carry the same default duration, has to repeat that call at every construction site, and a call that is repeated everywhere is a call that will eventually be forgotten somewhere.

Filament solves this with a global configuration hook, and since the Oriel builder surface follows Filament naming wherever an equivalent exists, the hook was checked live rather than reconstructed from memory. Filament v4 exposes `configureUsing` on a `Configurable` trait that every component uses. Its full signature is `configureUsing(Closure $modifyUsing, ?Closure $during = null, bool $isImportant = false)`, it is registered inside a service provider `boot()` method, and the closure receives the component instance to mutate. The mechanism is hierarchy aware: Filament builds the target class list as the reversed parent chain followed by the component's own class and applies every registered closure for each class in that list, so a closure registered on a base class reaches every subclass, applied parents first and most derived class last. The closure is applied inside `make()`, immediately after construction, so a per instance setter chained after `make()` returns still overrides the global default. Filament documents no global reset for the registered closures; it relies on the container refreshing its component manager between test cases, and on an undo closure that a single registration returns.

The Oriel core is a different runtime. Its components are plain final classes created through a static `make()`, not container resolved services, so there is no component manager singleton that a refreshed application would clear. A configuration registry therefore has to live as static state on the component base, which means test isolation has to be provided explicitly rather than inherited from the container lifecycle. That single difference, a static registry rather than a container bound manager, is the one place this record departs from the Filament shape it otherwise adopts.

## Decision

### D1: The configuration hook

A component type is configured globally with `Component::configureUsing(Closure $callback): void`, a static method on the shared `Component` base. The closure receives the component instance and mutates it through the ordinary fluent setters. Registrations are stored in a static registry on the base, keyed by the class the method was called on, so `Table::configureUsing(...)` registers against `Table` and `Field::configureUsing(...)` registers against `Field`.

The adopted signature is the single closure subset of the Filament method. The `$during` scoped closure and the `$isImportant` priority flag are deferred, because the common case is a plain default registered once at boot, and the scoped and prioritized forms add ordering semantics that no current caller needs. The name and the single closure shape stay compatible with Filament, so a later record can widen the signature toward the full form without renaming anything.

The intended registration site is a service provider `boot()` method, matching Filament, so an application states its table and notification defaults once where the rest of its wiring lives. Nothing enforces that site; the method is an ordinary static call and works wherever it runs, but the documentation leads with the provider so the common case is the documented case.

### D2: Application timing and override order

The closures for a type are applied inside `make()`, after the construction sugar that a type's own `make()` performs and before the instance is returned to the caller. The order matters and is fixed here. A `Table::make($id)` first records its required id, then the registered `Table` closures run, then the instance returns, and only then does a chained `->perPageOptions(...)` run. Because the chained call runs last, a per instance setter always wins over a global default, which is the property that makes a global a default rather than an override. Applying the closures after the construction sugar, rather than before, means a closure can read and build on the values a type sets during construction rather than racing them.

The application is hierarchy aware, matching the Filament semantics verified for this record. When an instance is configured the registry is consulted for the instance's own class and for every ancestor up to `Component`, and the closures are applied ancestors first and the instance's own class last. A closure registered on `Field` therefore reaches a `TextInput` and a `Select`, applied before any closure registered on `TextInput` itself, so the more specific registration refines the broader one rather than being overwritten by it. This reach is verified against the real class hierarchy rather than assumed, so a type that is later reparented inherits the configuration of its new ancestors without any change here.

### D3: Configuration closures are not wire closures

The closures registered through `configureUsing` run in PHP at build time, while a component is being constructed, and they are never serialized. This record states that plainly because Oriel has a standing principle that the wire carries plain values only and no closures, deferred to a future reactivity record, and a casual reading might see a closure entering the builder and think that principle had been relaxed. It has not. A configuration closure is an authoring convenience that runs before serialization and leaves nothing behind but the plain values it set. The serialized node is identical to the node that the same setters would have produced if they had been written by hand at the construction site. The closure free wire boundary is unchanged.

### D4: Test isolation

The static registry persists for the lifetime of the process, so a closure registered in one test would leak into the next unless it is cleared. `Component::flushConfiguration(): void` clears the entire registry, every class at once, and is the documented reset for a test suite to call between cases, typically from a `beforeEach` or the equivalent global hook. A single global clear is chosen over a per class clear because a test suite wants a clean slate rather than surgical removal, and the per registration undo closure that Filament returns is not adopted, because the flush covers the test need without asking each test to hold onto a handle. If a later need for per class or per registration teardown appears it can be added without changing the global flush.

### D5: Scope and the instance surface

The v1 scope is the schema component hierarchy and the notification builder. Every schema component, the form, the action, the table, and each field, inherits `configureUsing` and `flushConfiguration` from the shared `Component` base, so all of them are configurable through the one mechanism. The notification builder is not a schema component; it is a separate base for a side channel payload rather than a node. It gains the same two static methods through the same small configurable behavior, so a notification default duration or default status can be registered the same way, which is why the scope is stated as the component hierarchy plus notifications rather than the component hierarchy alone.

The instance surface the global demo exercises already exists. `Table::perPageOptions(array $options)` is an instance setter from ADR-0011, so the canonical global configuration example, registering every table's page size options once at boot, needs no new instance method: it is `Table::configureUsing(fn (Table $table) => $table->perPageOptions([15, 30, 50]))`. This record adds no instance setters. It adds only the static configuration and flush surface and the timing that makes a per instance setter override a global default.

## Alternatives considered

A container bound configuration manager, mirroring Filament's `ComponentManager`, was weighed against the static registry. The manager would gain automatic test isolation from the container refreshing between cases, which is exactly why Filament needs no explicit flush. It was set aside because Oriel components are plain classes created through a static `make()` rather than container resolved services, so binding a manager into the container would introduce a container dependency into a base that has none and would still have to reach the static `make()` path to apply itself. The static registry keeps the mechanism where the components already live, at the cost of one explicit flush method, and that trade is recorded in D4 as the single deliberate departure from the Filament shape.

The full Filament signature, with the `$during` scoped closure and the `$isImportant` flag, was weighed against the single closure subset. The full form supports a configuration that applies only during a bounded callback and a configuration that must win over the ordinary ones, both of which are real Filament features. They were deferred because no current caller needs either, and because carrying the ordering semantics they imply into v1 would be surface without a use. The subset stays name compatible, so widening later is additive.

Requiring every configurable call site to opt in, by having a type declare that it participates, was weighed against inheriting the behavior from the base. Inheriting from `Component` was chosen because the whole point of a global default is that it reaches every instance of a type without per type wiring, and an opt in that a type could forget to declare would reintroduce the omission the mechanism exists to prevent.

## Consequences

An application states a type wide default once, at boot, and every instance of that type carries it unless a construction site overrides it. The override order is fixed and predictable, a per instance setter always wins, so a global default never surprises a call site that meant to be specific. The hierarchy reach means a decision stated on a base type, every field is live for example, holds for every field subclass without enumerating them.

The static registry is process wide state, so a test suite must flush it between cases or a registration will leak across tests. This is the one operational cost of the static design, and `flushConfiguration` is documented alongside the mechanism rather than left to be discovered, so the cost is paid once in a suite's setup rather than debugged later as a spurious cross test dependency.

The closure free wire boundary is untouched. Configuration closures run before serialization and leave only plain values, so the serialized tree is exactly what the equivalent hand written setters would produce, and the reactivity record that will introduce genuine wire side reactivity inherits an unchanged boundary to reason about.

The mechanism composes with the localization record. A `configureUsing` closure is a natural place to register an application wide translated default for a component, since it runs on the server where the locale lives, so ADR-0014 and this record meet at the point where a global default is also a localized default.

## Deferred to later records

The scoped `$during` closure and the `$isImportant` priority flag from the full Filament signature.

Per class and per registration teardown, beyond the single global `flushConfiguration`.

Any configuration surface for types outside the schema component hierarchy and the notification builder.

## Amended by ADR-0146 (2026-10-20)

The registry is no longer process wide static state. The review's D21 elected the alternative this record set aside (the container bound manager, option "a container bound configuration manager" above), shaped as v5's is: the registry is a singleton until the application has booted, and after boot each lifecycle resolves its own scoped clone, so a default registered while a request runs lasts for that request, under Octane and in queue workers too, and a registration in a service provider's `boot()` or `register()` still lasts for the application. The static `configureUsing()` and `flushConfiguration()` API is unchanged, so no component needed an edit. The operational cost recorded above, a mandatory flush between tests, no longer holds: each test's fresh application starts empty, and `flushConfiguration()` now clears the registry in effect, which is how a test strips its providers' defaults. The ceiling is v5's: a registration made in a `booted()` callback that runs after Oriel's lands on the first clone and is lost after the first lifecycle of a long running worker. Octane's own `RequestReceived` listener is not copied, because Octane forgets the scoped instances after every operation and the next lookup clones afresh (reasoned from its documentation, not run live).
