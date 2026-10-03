# ADR-0133: The Inertia 3.8 upgrade, the behaviour audit and the adoptions

Status: accepted

Date: 2026-10-03

## Terms used in this record

- **The client**: `@inertiajs/vue3` and the `@inertiajs/core` it pins, the half of Inertia that runs in the browser.
- **The server**: `inertiajs/inertia-laravel`, the half that builds the page response.
- **The lane**: the page's one queue for page forms' round trips to the reactive endpoint (ADR-0048, ADR-0099), so two forms never have requests in flight at once.
- **An owed follow-up**: a deferred or polled request that Inertia cancelled before it landed, which its region asks for again at the next response (ADR-0099).
- **The cancel contract**: which in-flight async requests a navigation cancels. It is Inertia's rule, and Oriel's lane, regions and forms are built on it.
- **A mutant**: a deliberate one line breakage of committed code, made to prove a test can go red.
- **Rule 6**: the standing rule that anything CSRF protects needs a live write, because both Pest layers run inside Laravel's testing exemption.

## Context

Both packages were behind. At the start of the session the client was locked at 3.6.1 in the renderer and the playground (latest 3.8.0) and the server at v3.1.1 in the playground (latest v3.5.1), and the playground's `@inertiajs/vite` pinned its own copy of the client core at 3.6.1. The core package resolves its Inertia fresh, since its `composer.lock` is ignored by design, and its last CI run resolved v3.5.1 on both prefer-stable lanes and v3.1.0 on the prefer-lowest lane, all green. Its local lock held v3.3.1, so the local suite had been running against a version CI does not use.

The brief asked for the upgrade as its own green commit, a behaviour audit read from the upstream diffs and not the release notes, and adoptions only where they delete Oriel code or close a recorded gap.

The brief and the records disagreed in these places:

1. **The brief said ADR-0068 records a submit cancellation and ADR-0070 records the navigation rule.** Neither does. A search for `cancel` and `abort` over both records finds nothing. The cancel contract is recorded in ADR-0048's amendment and in ADR-0099, and in code comments. ADR-0068's save path sends through the non-visit seam with no signal and deliberately cancels nothing in flight; on unmount it drops only a submit still waiting.
2. **The brief said the server's 3.4.0 change might close a kept divergence or filed gap in ADR-0070.** ADR-0070 has no divergence about deferred callbacks. The 3.4.0 change concerns Laravel's own `defer()` callbacks, which Oriel never calls, and ADR-0070's "defer" is `Inertia::defer()` props, a different feature.
3. **The brief expected `WhenMounted` to replace a mount gate Oriel wrote.** Oriel wrote none around `WhenVisible` or `Deferred`: `OrielRegion.ts` renders them directly.
4. **The brief named the lockfile hygiene as 2-space and no wasm entries.** The renderer's lock is 2-space and the playground's is 4-space, and both were kept as they were. The wasm side-effect entries npm adds were absent from both diffs.

## Decisions

**D1. Both halves go to the latest, and the playground's Vite plugin goes with them.** The renderer's and the playground's client constraint is `^3.8`, the playground's server constraint is `^3.5`, and the playground's `@inertiajs/vite` is `^3.8`. The plugin was not in the brief and had to move: it pinned `@inertiajs/core` at exactly 3.6.1, so raising only the client left two copies of the core in the playground's tree, one nested under the client, which is the second-instance failure the playground's `vite.config.ts` dedupe exists to prevent. `npm ls` now shows one 3.8.0 copy, deduped everywhere. `laravel-precognition` moved from 2.0.0 to 2.1.0 transitively, because the client now requires it. The core package's own constraint (`^3.1`) already admitted 3.5 and is unchanged; only its `suggest` text, which still said `^2.0`, was corrected. The upgrade is its own commit per repo, and all three repos were green before any adoption.

The composer update was run for the one package and not with its dependencies. The first attempt with dependencies pulled unrelated packages forward (the Symfony polyfills, the console and others) and was reverted from the committed lock, so the playground's lock diff is the Inertia package and the path repository's reference only.

**D2. The audit was read from the diffs, one subagent over both tag windows, and every claim that mattered was checked again.** Each item below says what changes and names the test, with its layer, that holds the verdict.

| Item | Verdict | Proof |
| --- | --- | --- |
| 3.7.0, background async visits are not cancelled by a navigation | **Changes, narrowly.** A visit now cancels only the async requests aimed at the page being left. Polls, deferred follow-ups, refreshes and retries are reloads of the page's own path, so a navigation still stops them. The page forms' reactive posts go to another path, so they are no longer cancelled by a visit elsewhere and no longer cancel each other. | `tests/inertiaCancelContract.test.ts`, vitest against the real core router with a recording client: five cases, the case for a post to another path red at 3.6.1 and green at 3.8.0, a reload cancelled by a visit and by a post to another path, and a cancel after the response a no-op. The browser test for a follow-up a reactive post cancelled is unchanged and green at 3.8.0. |
| 3.7.0, `replaceProp` keeps the identity of untouched props | No change. Oriel calls `replaceProp`, `prependToProp`, `appendToProp` and the history setters nowhere. | A search over the three repos returns nothing. |
| 3.7.0, once props survive instant visits | No change. Oriel makes no instant visit (no `component` option on any visit) and chains no `once()`. | The same search. |
| 3.7.1, `<` is escaped in the initial page JSON | **Lands in the served page, from the server.** The client's half only affects a Node server-render body, which the playground does not run. The server's half writes `<` and `>` in place of `<` and `>`. The parsed page is identical and the HTML bytes differ. | `tests/Feature/InertiaInitialPageTest.php` in the playground. A mutant removing `JSON_HEX_TAG` from the vendored `App` component fails the escape test and nothing else. None of the 46 Oriel pages on the live site carries a `<` in its props, so the live site could not show it; the test renders a probe route whose prop is `</script><img onerror>`. |
| 3.8.0, a stale optimistic response cannot revert a newer one | No change. Oriel does not use Inertia's optimistic updates; cell edits and saves go through the non-visit seam with a ticket per cell. | `tests/cellEdit.test.ts` and `tests/nonVisitSeam.test.ts`, unchanged and green. |
| 3.8.0, already-aborted signals and cancelled prefetches | No change. The only abort controller in `src/` is the file upload's, which already tests `signal.aborted` before it sends, and nothing prefetches. | `tests/file-upload.test.ts`, unchanged and green. |
| Server 3.4.0, deferred callbacks run on Inertia redirects | No change, and the brief's premise is not in the records (conflict 2). Laravel's `defer()` is never called. | A search over the three repos for `defer(`, `Support\Defer` and the 409 headers. |
| Server, `back()` returns Illuminate's `RedirectResponse` | No change. A docblock; Oriel uses `redirect()->back()`. | Reading the diff. |
| Server, previous locations stored for Inertia visits | Not relevant. It is off by default, and the record navigation of ADR-0075 builds its own previous and next urls from the table's order, never from the session. | Reading the diff and `config/inertia.php`. |
| Server, `JsonSerializable` props are unwrapped | No change. `Envelope` is `Arrayable` and that branch runs first. | The 685 playground tests and the browser suite, green at 3.5.1. |

Every other commit in both windows was listed with a one line relevance, and none changed behaviour Oriel touches.

**D3. The cancel contract is now a test, and the comments that stated the old rule are corrected.** The renderer's page lane and its docblock said Inertia cancels every async request on a visit to another path, which two forms' round trips used to do to each other and re-ask endlessly. That reason no longer holds, since one reactive post does not cancel another. The lane is kept: it still guarantees one round trip at a time and coalesces a queued one per owner and slot, and removing it was not attempted. The comments in `orielDeferred.ts`, `OrielTable.vue`, two renderer tests and two browser tests now state the 3.7 rule. The `inertiaLikeRouter` double in `form-scope.test.ts` kept its behaviour and its docblock now says it is deliberately harsher than Inertia, so the page's own guarantees stay under test whatever a later release does. The one residual the audit named, an in-flight re-evaluation landing after a cross-path action redirect, is filed: no browser reproduction exists yet and none was built speculatively.

**D4. Adoptions, each as its own decision.**

- **`WhenMounted`: refused.** It gates its content on the client having mounted, for server-render hydration. Oriel has no server rendering and no such gate: `OrielRegion.ts` (126 lines) renders `WhenVisible` and `Deferred` directly. The two mount flags that do exist (the relative time text and the withheld content's observer) are unrelated and have no hydration concern. Lines deleted: 0.
- **`usePoll`'s `polling` state: refused.** In 3.8.0 it is a boolean set by `start()` and `stop()`, and it tracks nothing else. Oriel's `orielPoll.ts` (325 lines) owns an in-flight flag, backoff, ramp, visibility handling and supersede, which ADR-0059 and ADR-0070 require and Inertia's poll does not have. Lines deleted: 0.
- **`<Form>` with `cancel` and `cancelOnUnmount`: refused.** Oriel's form is `useForm` inside a 1,948 line adapter, and adopting `<Form>` is a rewrite that deletes none of it. There is also no submit cancellation to replace (conflict 1), and cancelling an in-flight submit on unmount would add the lost update class ADR-0068 warns about. Lines deleted: 0, added: the form.
- **BigInt: supported (superseded, see the amendment below).** The maintainer elected support on 2026-10-03 rather than leaving the option unsupported and documented. With `inertia.preserve_big_integers` on, the renderer keeps an integer past 2^53 whole at every key boundary, the page's `$bigint` markers and `preserveBigIntegers` key are recorded in the wire protocol's changelog as protocol 1, additive, and the playground pins the option on beside the option off pin this record added. The option stays off by default.
- **DevTools: left at its default.** The server turns it on whenever `APP_ENV` is `local`, so the live playground now serves the DevTools script tag and records requests to `storage/inertia-devtools`. No Oriel production code path is involved, the testing environment keeps it off and a test pins that, and the recorder redacts the cookie and the two CSRF headers. Nothing was set.

**D5. Rule 6, proven against the new versions.** The Pest layer ran the 14 CSRF pairs across the projects, select cells, column groups and workspace settings tests at 3.5.1 and 3.8.0, and they pass. The live layer: a write to a project's cell on the dev site with a real session answered 200 through the browser's own client (a `PATCH` over XHR, observed in the network log), the same write with no token answered 419, and the row was restored by id with `updated_at` set back to its original value, read before and after. The same write through a bare HTTP client with the cookie's token echoed in the header also answered 200, so the cookie and header handshake works under the new server too.

## Adversarial review

The same fresh Opus agent that reviewed the attribute bag (ADR-0134) was told to break the CSRF path after the upgrade, and it found the path sound and one thing the checks around it had been claiming wrongly. Held, with the probe: the 3.8.0 client derives `X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie exactly as 3.6.1 did (the only change to the HTTP client in the window is an early reject for an already aborted signal), the playground bundle holds one client, and a real browser's global search request carried the header, whose decrypted value matched the cookie's. Negative controls against a route that would write only if it passed CSRF: no cookie and no header, the cookies with the header stripped, a forged header, and the header without the session all answered 419, and the cookies with the real header passed CSRF and answered 404 for a project that does not exist, so nothing could be written. The new server middleware (`EnsureGetOnRedirect`, `EnsureDeferredCallbacksRun`) does not touch CSRF and a 419 passes through both. DevTools recorded 59 entries on the dev site and its redaction held for the cookie and both CSRF headers. The four 419 pairs bind a `PreventRequestForgery` subclass with `runningUnitTests()` false, and a mutant removing the middleware from the web group, run on a copy, turned all seven refusal tests red.

The finding: in a real browser the token is not what admits a write. Laravel's `hasValidOrigin()` admits a request whose `Sec-Fetch-Site` is `same-origin` before it looks at the token, so a tokenless same origin `PATCH` answered 404, not 419, and a live "click and it saved" check proves the origin and not the header. The dataset in the column group test that was named "same origin" sent no fetch metadata at all and is renamed for what it sends. The header itself was proved by capturing the request's headers, which the click alone cannot do. Filed, from the same review: the client attaches the header to any url including another origin, which the attribute bag record files under its own filed items.

## Verification

Core 5,674 tests, PHPStan level 9 and Pint green against inertia-laravel 3.5.1. Renderer 2,512 tests, typecheck, lint and the build with its three guards green against 3.8.0, and the playground's 685 tests, Pint, Prettier, PHPStan, ESLint and `vue-tsc` green, before any adoption. The whole browser suite then ran at the upgraded versions in light and in dark mode with the axe verifier, 1,081 tests each, all green, after a baseline at the old versions that was green in light and had one failure in dark: `OrielGalleryTest`, the banner editor test, which passes alone three times in dark and passed in the whole dark run after the upgrade. It is an intermittent test and is recorded as one, not as an upgrade effect.

The playground's CI was red at the start of the session on the tests job, and the cause is read, not assumed: the run checked out the core's pushed `main`, which carries a guard (a `columnManagerResetActionPosition()` call refused beside the modal layout) that the playground's own pushed head still violates, and the local playground commits remove the call. It is push order, and it goes green once the three repos are pushed in order.

## Filed

- The page lane's original reason is gone at 3.7. Whether the lane can be deleted, keeping only the coalescing, is a decision for its own session with a browser reproduction of the owed re-evaluation first.
- A browser reproduction of an in-flight page form re-evaluation landing after a cross-path action redirect, to decide whether `owedReevaluations` needs a trigger other than a cancel.
- The BigInt decision above, decided for support (see the amendment below).

## Consequences

Three repos run on Inertia 3.8 and 3.5, the cancel contract is a test that goes red on the next release that changes it, and the comments that stated a falsified rule are corrected. The parity dashboard is unchanged by this record. The wire is unchanged. Nothing in the upgrade was adopted, and each refusal states its line count.

## Amendment (2026-10-03): the escape is on both sides, the proof's layer is the playground, and the record link bag sits inside the cell

The `<` escape is on BOTH sides: inertia-laravel writes it on the server (`JSON_HEX_TAG` at `src/Directive.php:24` and `src/View/Components/App.php:20`, installed v3.5.1), and the client's `buildSSRBody` escapes `<` and `/` too (`@inertiajs/core` 3.8.0, `dist/index.js:5411`), so the table row that called the client half server render only was incomplete. The proofs for that row live at the playground layer (`tests/Feature/InertiaInitialPageTest.php`, a probe route over the real served page), and no renderer test holds it. ADR-0134 D5 says the record link bag lands on the record anchor; v5 renders that anchor as the per cell wrapper INSIDE the `td` (`packages/tables/resources/views/index.blade.php:2446`, v5.9.0), not on the `td` itself, which is where Oriel's anchor sits too.

## Amendment (2026-10-03): big integers are supported

D4's BigInt bullet said the option was unsupported and documented, pending the maintainer's decision under the protocol freeze. The maintainer vetoed the freeze and elected support, so the bullet now states what is true. What was built: the renderer's non-visit seam writes a request body through one helper that sends a `BigInt` as a JSON number with every digit and reads an integer past 2^53 in an answer as the exact `BigInt`; the form's seed, rollback and rebuild comparisons go through the same helper; the async option pairs, created options and a relationship repeater's record keys accept a `BigInt`; and the hidden, radio, toggle buttons, checkbox list and select props accept one. The option off pin in the playground's `tests/Feature/InertiaInitialPageTest.php` stays, with an option on pin beside it, and the playground's `tests/Feature/BigIntegersTest.php` and `tests/Browser/OrielBigIntegersTest.php` pin the page, the options route, the cell edit and the browser's requests with keys of 2^53 + 1 and PHP_INT_MAX - 1. The wire protocol's changelog (`docs/26-the-wire-protocol.md`) carries the entry and its migration note.

## Amendment (2026-10-03): the three refusals are reversible, and the page lane stays

D4 refused `WhenMounted`, the `usePoll` polling flag and `<Form>` on the ground that adopting them deletes no code. Under the maintainer's verdict (ADR-0002 amendment) none of them is closed. Each now reads: not adopted today, and it reopens on a better way finding. `WhenMounted` reopens if Oriel ever renders on the server. The polling flag reopens if `usePoll` grows an in-flight flag, backoff or supersede, which `orielPoll.ts` owns today. `<Form>` reopens if its cancel contract can replace the form adapter's own submit handling without the lost update class ADR-0068 warns about.

The page lane's fate, decided with a reproduction. The lane (`orielDeferred.ts`, `pump()`) was kept at 3.7 for the ordering and coalescing it still gave, and the open question was whether it could be deleted. Without it, the real Inertia router applies two reactive posts in arrival order and cancels neither: `tests/inertiaCancelContract.test.ts` sends two async posts to the reactive path, settles the second first, and the first applies last, so a stale answer lands over a newer one. A mutant that makes the lane run concurrent fails six form scope tests in `tests/form-scope.test.ts`, which use a double deliberately harsher than Inertia. The browser nets did not see it: with the same mutant built into the playground, 61 of the 62 reactive, deferred form, parent data and form isolation browser tests passed, and the one failure was the Playwright 1.63 regression recorded in ADR-0135, not the mutant. So the lane is not deletable on this evidence, because nothing else supplies the ordering. It stays, with the ordering pinned at the real router. It reopens if a later Inertia orders concurrent async visits itself.
