# Oriel (core)

Server-driven UI for Laravel. PHP schema builders serialise to a canonical JSON wire tree (the "schema") that a separate Vue 3 renderer consumes. This package owns the protocol, the PHP builders, the ADRs, and the fixtures.

## Read first
- `docs/adr/README.md`, then every ADR (0001 onward) including amendments. The ADRs are normative.
- `protocol/oriel-protocol.schema.json` and `fixtures/**`. Fixtures are the spec. Never adjust a fixture or the protocol schema to make code pass. If code cannot match a fixture, stop and ask.

## Tools
Use the context7 MCP first for library documentation (Filament, shadcn-vue, reka-ui, Inertia, vue-sonner, spatie). Use the web only for what context7 cannot serve, such as GitHub source trees and live demo sites.

## Standing rules (project brief)
1. PHP-facing builder APIs follow Filament naming wherever an equivalent exists (`make()`, `label()`, `->danger()`, and so on), verified live against the current stable Filament (5.x).
4. Work directly on `main`. Never create branches. Commit in logical units. Never push.
5. Features ship with their docs, and doc code snippets stay verified (`tests/DocsSnippetsTest.php`). Any change that closes or moves a Filament parity gap updates the matching row(s) in `docs/filament-parity.md` in the same session. Parity edits are checked by the parser guard (`tests/ParityDashboardTest.php` over `dev/ParityParser.php`): extend the status vocabulary consciously, never accidentally.

6. A feature that depends on middleware Laravel disables under the testing environment (CSRF is the archetype: `PreventRequestForgery::runningUnitTests()`, and Pest's browser server runs the kernel in-process, so BOTH Pest layers are inside the exemption) cannot be proven by either Pest layer. It requires live verification, and the gap is recorded with the feature. Precedent: the ADR-0033 cell edit shipped green while 419ing on every real click, alongside the presence-versus-geometry precedent in rule 3.

7. A mutation check runs against COMMITTED work: commit the fix, then break it, then restore. `git checkout <file>` reverts the WHOLE file, so running it while that file still carries uncommitted session work destroys the fix along with the mutation (precedent: the ADR-0033 cell-edit CSRF session). If the work cannot be committed first, revert only the mutation hunk by hand.
8. A browser-layer mutation check must rebuild the PLAYGROUND assets, not only the renderer: the playground serves a pre-built bundle, so a renderer-only rebuild leaves the mutation unobserved and yields a false verdict (precedent: ADR-0037's table-namespacing check).
9. When the behaviour under test is something the CLIENT does, assert the REQUEST the client makes (headers, URL, payload), not only the resulting DOM, which the server may produce identically either way. Precedent: ADR-0039's mutation A left 18 browser tests green while the feature was broken.
10. When annotating whether Oriel can express a Filament capability, ask where v5 does the work and whether Oriel owns that seam, not whether the method could be named. Precedent: ADR-0040's audit, where 4 of the 13 rows resting on one "convenience sugar" annotation failed, and every failure sat on a seam v5 owns and Oriel does not.
11. A regression test for a reported defect asserts the PROPERTY THAT WAS OBSERVED, meaning the visible state the reader actually described, never only an adjacent property that shares its vocabulary. Precedent: ADR-0043's message-versus-invalid split, where removing the row a failed submit blamed painted every surviving row red while `aria-invalid`, `data-invalid` and every class stayed correct, so a test named for the reported symptom passed on the live defect.

(Rules 2 CLI-vendoring and 3 visual self-verify live in the renderer and playground repos; they do not apply here.)

## Doctrine (2026-07-26)

Five lines that generalise corrections earlier sessions paid for. They bind the same way the standing rules do. (The header said "three" while four bullets sat under it from 2026-07-27 onward; corrected with the fifth, 2026-08-18.)

- **Parity is the floor, not the ceiling.** Mirror Filament v5's behaviour and naming wherever an equivalent exists, but omit its inert controls and fix its accessibility defects, and record each departure as a deliberate divergence in the ADR and in the parity row. Precedents: the DatePicker trigger carries the accessible name v5's trigger lacks, v5's dead column manager trigger was not reproduced, and the select all checkbox carries the label v5 leaves bare.
- **A suppression assertion needs a positive control.** "X is absent" passes just as happily when X is merely broken, so every assertion that something does not appear ships beside one that asserts it does appear under the conditions that should produce it.
- **Research decays, decisions keep.** An ADR's verified claims about Filament v5 were verified on the day they were written. A session executing against one of them re-verifies it against current v5 source and corrects the record in a dated amendment, rather than inheriting it.
- **A tool that cannot parse a file is not checking it.** A per-file parse error is a coverage hole, not a warning: Pint under PHP 8.3 skipped the eight files using an 8.4 construct (property hooks, `protected(set)`, `new Foo()->bar()`) outright, so a real style violation inside one was reported nowhere while the run looked like an ordinary failure. Every toolchain script therefore routes through `@php` behind `composer guard:php`, which refuses to run below the declared floor (2026-07-27).

- **Markup on the wire is generated or sanitized, never passed through.** The protocol HAS a markup key, so "no honest wire representation" was never the reason a raw author-markup channel is refused, and three parity rows rested on that falsified reason until the 2026-08-18 re-examination (`Layout\View`, `ViewEntry`, and the Livewire/`View::make()`-in-a-schema pair). `html` has two shipped writers and BOTH pass a belt: CodeEntry's is highlighter-generated and token-escaped by `phiki`, and `TextColumn::html()`/`TextEntry::html()` is server-sanitized through `symfony/html-sanitizer` (ADR-0057 D5, ADR-0053). That is the real bar. A channel carrying author or reader markup through neither belt would be the first unbelted markup sink in the codebase, so a new markup path passes a belt or it does not ship — and the belts are narrowed to what the surface can actually produce rather than to what the library allows (the 2026-08-17 security audit's L1, which aligned the rich editor's link schemes with the display belt's own three) (2026-08-18).

## Checkpoint protocol and breaking changes (2026-07-17, protocol v3)

Group design decisions that need the maintainer by dependency and resolve them in rounds. Open the checkpoint with the round plan (how many rounds, which decisions in each) so the full decision surface is visible up front. Within a round, batch every decision that does not depend on an unanswered one; across rounds, ask serially and adapt each later round to the earlier verdicts. Each decision is a question with two or three labelled options, a one line trade off each, and a recommendation to elect. A sub question a verdict leaves open is restated once next round, then defaulted to the recommendation and recorded in the ADR. Additive stays the default before 1.0; a superior conflicting design is presented as a labelled BREAKING option (what breaks, migration cost, ADR plan) with Filament v5 shape as the tiebreaker, never executed silently. Full policy in `docs/adr/0016-internal-architecture-conventions.md` (amendment 2026-07-17, protocol v3).

## Core conventions
- Canonical minimisation is mandatory. A builder omits empty `props`/`children`/`slots` and every default or false valued prop (`method` when `post`, booleans when false, unset strings). Mirror the ternary setter pattern in existing components.
- No component registry. Components are plain `final` classes created via `make()`, mutated through fluent setters that call the protected `prop()` helper, and wrapped by `Envelope::make($root)`.
- Internal architecture conventions are recorded in `docs/adr/0016-internal-architecture-conventions.md`. When adding a capability, group it into a Filament v5 named concern trait (Table capabilities under `Schema/Components/Table/Concerns/`, cross-builder ones under `Schema/Concerns/`) and keep the serialization spine and the ADR-0011 D3 security boundary on the class. Assemble canonical form through the shared `prop()`, `propUnless()`, and `propUnlessResolved()` helpers on `Component`; `chrome()` is a different thing and lives in the `ResolvesChrome` trait, resolving a node-owned translatable string with a loud-miss guard (audited 2026-08-18: the list had named `chrome()` as a prop-assembly helper and omitted `propUnlessResolved()`, which is the Closure-aware form the boolean setters actually use). Validate invariants at construction.

## Green bar (all pass before any report)
- `composer test` (Pest 4), `composer analyse` (Larastan/PHPStan, level 9 at a zero baseline), `composer format` (Pint, pinned by `pint.json` to the laravel preset plus `declare_strict_types`).
- THE COMPOSER SCRIPTS ARE THE SOURCE OF TRUTH FOR A TOOL'S FLAGS. Run the script, not a remembered invocation: Pint is not PHP-CS-Fixer and takes none of its output flags (`--show-progress` does not exist on Pint; its real ones are `--test`, `--bail`, `--dirty`, `--parallel`, `--format`), and a wrong flag makes the command exit non-zero for a reason that has nothing to do with the code (2026-08-18).
- A PIPED SCRIPT HIDES ITS EXIT CODE. `composer test | tail` reports 0 while `guard:php` refuses to run, which is how a session can read a green tail off a suite that never executed. Read the version line (`php -v`) and the suite's own summary, never a piped status (2026-08-18).
- PHP 8.5 only. Use Herd's `php85` for any direct PHP invocation.
- The parity and coverage guards in `tests/BuilderParityTest.php` fail until a new fixture has a matching builder. That fail then pass is the intended signal, not a regression.
- A core change that affects rendered output (a builder or serialisation change the renderer consumes) requires the playground browser suite green before the session ends: in `../oriel-playground`, `composer test:browser`. The testing layers are recorded in `docs/adr/0009-testing-strategy.md`.

## Session baseline (lean, 2026-07-21)

A session's baseline is that HEAD equals origin/main and the latest CI run on origin is green, both confirmed read-only through gh. Local suites do not run at session start to prove a baseline. Two exceptions only: a repo with unpushed commits runs its local suite once at session start, and a session that will touch UI runs the playground browser suite lazily, immediately before the first UI-affecting change. Mid-session red attribution compares against the session-start commit on demand (stash the in-progress work), never via pre-runs. The end-of-session full green remains the completion bar.

## Continuous integration

CI mirrors the local green bar. A local green that fails CI is a CI bug to fix, not a gate to skip. `run-tests.yml` runs Pest across the full declared support matrix (PHP 8.5 with Laravel 12 and 13, plus a prefer-lowest floor on Laravel 12, per the ADR-0016 M1 drop of end-of-life Laravel 11), `phpstan.yml` runs Larastan at level 9, and `fix-php-code-style-issues.yml` applies Pint. This is the core package, so its CI is self-contained and needs no cross-repo checkout, unlike the renderer and playground, which recreate the sibling layout to resolve their links.
