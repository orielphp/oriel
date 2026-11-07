# Working rules for agents (all three repositories)

Shared by `oriel`, `oriel-vue3` and `oriel-playground`. Each repository's `CLAUDE.md` imports this file and adds only what is specific to it. Rule numbers are cited across the ADRs and tests, so they never change meaning; a retired rule keeps its number.

## Read first
Paths are in the core repository (`../oriel/` from a sibling).
- `docs/adr/README.md`, then every ADR including its amendments. The ADRs are normative.
- `protocol/oriel-protocol.schema.json` and `fixtures/**` are the spec. Never edit a fixture or the protocol schema to make code pass. If code cannot match a fixture, stop and ask.
- Library documentation (Filament, shadcn-vue, reka-ui, Inertia, vue-sonner, spatie) comes from the context7 MCP first; use the web only for what it cannot serve, such as GitHub source trees and live demos.

## Standing rules
1. PHP builder APIs follow Filament naming wherever an equivalent exists (`make()`, `label()`, `->danger()`), verified against current stable Filament 5.x. (Core.)
2. UI components are CLI-vendored with `npx shadcn-vue@latest add <name>`, never hand-written lookalikes. Files under `src/components/ui/**` stay byte-identical and import nothing from Oriel; wire semantics live in the `Oriel*` adapters. A vendored edit is allowed on three grounds only: forwarding an attribute channel the wrapper makes unreachable, repairing an accessibility defect the source ships, or restating a literal rem size as spacing steps. Every edit is registered and asserted in the renderer's `tests/vendored-edits.test.ts` (ADR-0085 and ADR-0149 amendments). (Renderer.)
3. A UI-affecting change ships with (a) playground Pest browser tests covering the behaviour and (b) a visual review in light and dark with fixes applied. Neither substitutes for the other. (c) When a wire flag changes layout (`contained`, `scrollable`, `collapsed`, footer or aside, flex direction), the test asserts computed geometry (padding, scroll extents, track counts, painted positions), never presence; presence and axe both pass on a visually broken box. For (b), the instrument is the screenshot diff review, `node ../oriel/docs/bin/screenshots.mjs <prefix>`, which serves the playground against a temporary copy of its database; review every changed image old against new, and add a shot for any surface that has none. Never open the live playground site in a browser to check a change: browsing writes its database. Reports state the projects, users and sessions row counts before and after, never a hash.
4. Work on `main`. Never branch. Commit in logical units. Never push.
5. Features ship with their docs, and doc snippets stay verified (core `tests/DocsSnippetsTest.php`). A change that closes or moves a Filament parity gap updates its row in core `docs/filament-parity.md` in the same session; the parser guard (`tests/ParityDashboardTest.php`) owns the status vocabulary.
6. Behaviour that depends on middleware Laravel disables under test (CSRF is the archetype, and Pest's browser server runs the kernel in-process, so both Pest layers are exempt) cannot be proven by Pest. It needs live verification, recorded with the feature, against the class each supported Laravel runs (`PreventRequestForgery` on 13, `ValidateCsrfToken` on 12). Live write checks are write and restore, setting `updated_at` back explicitly (ADR-0033 amendment).
7. Mutation checks run against committed work: commit the fix, break it, restore. `git checkout <file>` reverts the whole file, including uncommitted work; if you cannot commit first, revert only the mutation hunk by hand.
8. A browser-layer mutation check rebuilds the playground assets, not only the renderer: the playground serves a pre-built bundle (ADR-0037).
9. When the behaviour is something the client does, assert the request it makes (headers, URL, payload), not only the resulting DOM (ADR-0039).
10. When judging whether Oriel can express a Filament capability, ask where v5 does the work and whether Oriel owns that seam, not whether a method could be named (ADR-0040).
11. A regression test asserts the property the reporter observed, never an adjacent property sharing its vocabulary (ADR-0043).
12. A browser assertion waits on the observed property (an attribute count, a recorded request, drawn error text), never on a fixed timeout, a retry, or a paint that merely precedes it. Prove the wait red first by delaying the request inside the browser (a patched `XMLHttpRequest.prototype.send`); `SlowSubmits` blocks the test thread too and cannot widen the race (ADR-0125 amendment 10). (Playground.)
13. No browser test sleeps. Wait with the helpers in the playground's `tests/Pest.php` (`eventually()`, `awaitDialogOpen()`, `awaitDialogClosed()`, `resizeAndSettle()`, the request recorder). A negative assertion waits for a positive settled signal first. The only bounded waits are behaviours that are themselves timers (a debounce, a poll interval, a toast lifetime), each with a comment saying why (ADR-0125 amendment 12). (Playground.)

## Doctrine
- **Parity is the floor, not the ceiling.** Mirror Filament v5's behaviour and naming, but omit its inert controls and fix its accessibility defects; record each departure as a divergence in the ADR and the parity row.
- **A suppression assertion needs a positive control.** Every "X is absent" ships beside an assertion that X appears when it should.
- **Research decays, decisions keep.** Re-verify an ADR's claims about Filament v5 against current source before executing on them, and correct the record in a dated amendment.
- **A tool that cannot parse a file is not checking it.** A per-file parse error is a coverage hole. PHP tooling runs through `@php` behind `composer guard:php`, which refuses to run below 8.5; for JS tooling, verify the count of files checked, not only the exit code.
- **Markup on the wire is generated or sanitized, never passed through.** The `html` key has two writers, both belted: CodeEntry (highlighter-generated, escaped by `phiki`) and `TextColumn::html()`/`TextEntry::html()` (sanitized by `symfony/html-sanitizer`), per ADR-0053 and ADR-0057 D5. A new markup path passes a belt, narrowed to what the surface can produce, and ships with a hostile matrix beside a positive control, or it does not ship.

## Checkpoint protocol
Decisions that need the maintainer are grouped by dependency into rounds, and the round plan is stated up front. Within a round, batch every decision that does not depend on an unanswered one. Each decision has two or three labelled options, a one-line trade-off each, and a recommendation. An open sub-question is restated once in the next round, then defaulted to the recommendation and recorded in the ADR. Additive is the default before 1.0; a superior conflicting design is offered as a labelled BREAKING option (what breaks, migration cost, ADR plan), with Filament v5's shape as the tiebreaker, never executed silently (ADR-0016, protocol v3 amendment).

## Session baseline
The baseline is HEAD equal to origin/main with the latest CI run green, both read through `gh`. Local suites do not run at session start, with two exceptions: a repository with unpushed commits runs its suite once, and a session that will touch UI runs the playground browser suite just before the first UI-affecting change. Attribute a mid-session red by comparing against the session-start commit on demand. The full green bar at the end remains the completion bar.

## Verification habits
- The composer and npm scripts are the source of truth for a tool's flags. Run the script, not a remembered invocation.
- A piped command hides its exit code. Read the tool's own summary and the `php -v` line, never a piped status.
- PHP is 8.5 only.
- CI checks out sibling `main`s at run time, so the push order is `oriel`, then `oriel-vue3`, then `oriel-playground`. Before treating a CI red as a regression, read the sibling SHAs the run checked out (ADR-0023 amendment).
- The renderer and playground read private siblings through the `ORIEL_CHECKOUT_TOKEN` fine-grained PAT. It lives in both the Actions and the Dependabot secrets stores, so a rotation updates both.
