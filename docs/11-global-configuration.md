# Global configuration

Every builder is configured per instance: a table sets its own page sizes, a field sets its own flags. When a decision should hold for every instance of a type across your application, you can state it once as a global default instead of repeating the call at every construction site. A per instance setter still overrides the default, so a global is a starting point, not a lock.

## Setting a default for a component type

`configureUsing()` registers a closure that runs against every new instance of a type. The closure receives the instance and configures it through the ordinary setters. You register it once, in a service provider's `boot()` method, so every table your application builds afterwards carries the default.

```php
use Oriel\Oriel\Schema\Components\Table;

Table::configureUsing(fn (Table $table) => $table->paginationPageOptions([15, 30, 50]));
```

With that registered, `Table::make('users')` offers those page sizes without another call. The closure runs inside `make()`, after the type has taken its constructor argument, so it sees a fully built instance.

## Overriding a global default on one instance

A setter you chain after `make()` runs after the global closure, so it wins. The global is the default and the explicit call is the exception.

```php
use Oriel\Oriel\Schema\Components\Table;

Table::configureUsing(fn (Table $table) => $table->paginationPageOptions([15, 30, 50]));
```

A table that then calls `->paginationPageOptions([25, 50, 100])` keeps its own set, while every table that does not falls back to the global one.

## Configuring a whole family of components

Configuration is hierarchy aware. A closure registered on a base type reaches every subclass, applied from the base down to the concrete class, so a decision you state once on the field base holds for every field type.

```php
use Oriel\Oriel\Schema\Components\Fields\Field;

Field::configureUsing(fn (Field $field) => $field->live(onBlur: true));
```

Because `TextInput` and `Select` extend `Field`, both pick this up, and a closure registered directly on `TextInput` refines rather than replaces the one on `Field`.

## Resetting configuration in your tests

The configuration lives in a process wide registry, so a closure registered in one test would otherwise carry into the next. `flushConfiguration()` clears every registration, and calling it from your suite's setup keeps each test isolated.

```php
use Oriel\Oriel\Schema\Component;

Component::flushConfiguration();
```

Call it from a `beforeEach`, or the equivalent global hook, so a test that registers a global default starts from a clean slate and does not leak into the tests that follow it.

## What a configuration closure is, and is not

A configuration closure runs in PHP while a component is being built, and it is never serialized. It leaves behind only the plain values it set, so the wire node is identical to the one the same setters would have produced by hand. The closure is an authoring convenience on the server, not a new kind of value on the wire, so the wire stays closure free.

Design rationale: [ADR-0013 Global configuration](adr/0013-global-configuration.md).

Related pages: [Tables getting started](10-tables/01-getting-started.md), [Localization](12-localization.md).
