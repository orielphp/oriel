# Oriel (core)

Server-driven UI for Laravel. PHP schema builders serialise to a canonical JSON wire tree (the "schema") that a separate Vue 3 renderer consumes. This package owns the protocol, the PHP builders, the ADRs and the fixtures.

@docs/agents.md

## Core conventions
- Canonical minimisation is mandatory. A builder omits empty `props`/`children`/`slots` and every default or false-valued prop (`method` when `post`, booleans when false, unset strings).
- No component registry. Components are plain `final` classes created through `make()`, mutated by fluent setters, and wrapped by `Envelope::make($root)`.
- Group a new capability into a Filament v5-named concern trait (table capabilities under `Schema/Components/Table/Concerns/`, cross-builder ones under `Schema/Concerns/`), keeping the serialization spine and the ADR-0011 D3 security boundary on the class. Assemble canonical form with `prop()`, `propUnless()` and `propUnlessResolved()` on `Component`; `chrome()` (in `ResolvesChrome`) resolves node-owned translatable strings. Validate invariants at construction. Full conventions: ADR-0016.

## Green bar (all pass before any report)
- `composer test`: `pest -p`. CI runs serial `pest --ci`, which also fails on compile warnings that `-p` hides (`failOnWarning`); `tests/NoGlobalUseTest.php` guards the known case. Run `vendor/bin/pest --ci` once before a final report.
- `composer analyse` (Larastan, level 9, zero baseline) and `composer format` (Pint, laravel preset plus `declare_strict_types`).
- `tests/BuilderParityTest.php` fails until a new fixture has a matching builder. That red then green is the intended signal.
- A change the renderer consumes (builder or serialisation output) needs the playground browser suite green before the session ends: `composer test:browser` in `../oriel-playground` (testing layers: ADR-0009).

## Continuous integration
CI mirrors the local green bar; a local green that fails CI is a CI bug to fix. `run-tests.yml` runs Pest on PHP 8.5 with Laravel 12 and 13, plus a prefer-lowest leg on each of 12 and 13 that proves the `composer.json` floors; `phpstan.yml` runs Larastan; `fix-php-code-style-issues.yml` applies Pint. This repository needs no sibling checkout.
