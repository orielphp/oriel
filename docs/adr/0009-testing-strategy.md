# ADR-0009: Testing strategy

Status: accepted

Date: 2026-07-14

## Context

Oriel spans three repositories joined by one wire protocol: the core package owns the PHP builders and the fixtures, the renderer turns the wire tree into Vue, and the playground composes both into a running Laravel application. A decision that reads correctly in one repository can still be wrong once the three are assembled, so the question this record answers is not "how do we test a unit" but "which layer owns which kind of confidence, and where is the boundary between an automated assertion and a person looking at the screen".

The record is prompted by a concrete failure. Oriel notifications reached the client as an Inertia prop and the vendored toaster mounted, yet no toast ever rendered. The renderer's unit test for the toaster passed throughout, because it mocked both sides of the seam it was meant to exercise: it replaced `vue-sonner` with a spy and stubbed the vendored `Toaster` to render nothing, so it proved `toast.success()` was called with the right arguments and never that a toast appeared. The defect lived in exactly the gap the test mocked away. That is the lesson this strategy is built around: a test that mocks both sides of an integration proves the call shape and nothing about the integration.

The repositories already carry testing machinery, but no record states how the pieces compose. Core runs Pest with a parity and coverage guard that fails until a new fixture has a matching builder. The renderer runs Vitest under happy-dom plus a type check and a build output grep. The playground runs Pest feature tests plus a build and a type check, and both the renderer and the playground carry a standing rule that any UI affecting change is visually self verified with agent-browser in light and dark. This record names those layers, adds the one that was missing, and fixes their boundaries.

## Decision

Testing is organised as five layers. Each owns a distinct kind of confidence, and no layer is a substitute for the one below or above it.

### Layer 1: fixture parity, the protocol contract

The fixtures in core are the specification of the wire protocol, not a convenience. A builder is correct when it serialises to the canonical fixture, structurally equal as ADR-0002 defines parity, and the coverage guard fails until every fixture has a matching builder and every builder a fixture. This layer catches drift between the PHP builders and the agreed wire shape. It is the only layer that is normative for the protocol: a renderer or a playground test that disagrees with a fixture is wrong, and the fixture is never edited to make code pass.

### Layer 2: per repository unit suites

Each repository unit tests its own logic against mocks at its own edges. Core tests builder construction and canonical minimisation in Pest. The renderer tests adapter and registry behaviour in Vitest under happy-dom: that a node `type` dispatches to the right adapter, that props and slots map through, that a status vocabulary maps to the right library call. These suites are fast, run on every change, and gate their repository's green bar. They deliberately mock across package boundaries so a renderer test does not need a PHP server and a core test does not need a browser.

### Layer 3: playground feature tests

The playground exercises the server pipeline in Pest feature tests: a controller builds an envelope, a request is validated, a notification is flashed onto the `oriel.notifications` channel, a redirect carries it. These tests assert the Inertia props and the flashed side channel, the reality the client depends on, without rendering anything. They catch wiring errors between the application and the package that no in repository unit test sees, because only the playground assembles a real controller, a real service provider share, and a real Inertia response.

### Layer 4: playground browser suite, integration reality

The browser suite is the layer this record adds. It drives a real browser with the Pest browser plugin against the running application: real Vue components, the real vendored shadcn-vue sources, the real `vue-sonner`, real navigation and real redirects. It asserts what the user sees, that a valid submission renders a visible success toast, that a confirm dialog opens and cancelling it raises nothing, that a page renders its dark tokens in dark mode, and that no JavaScript error is thrown while any of this happens. This is the only automated layer that would have caught the toaster defect, because it is the only one that mounts the real toaster and the real toast library together and looks for a toast in the DOM. It lives in `tests/Browser` as a separate PHPUnit test suite, kept out of the default `composer test` so the fast suites stay fast, and run through `composer test:browser`, which builds the assets first so the suite hits real built output.

### Layer 5: agent-browser visual review, design judgment

Layers one through four assert facts a machine can check. They cannot judge whether a layout is balanced, whether spacing reads as intentional, or whether a colour looks right in dark mode. That judgment is the standing rule 3 already carried by the renderer and the playground: any UI affecting change is reviewed with agent-browser screenshots in light and dark, a critical composition review, and fixes applied before the report. The browser suite and the visual review are complements, not alternatives. A page can pass every browser assertion and still look wrong, and it can look right in a screenshot while throwing a console error the suite catches.

### The mock boundary lesson

A unit test may mock one side of an integration to isolate the other. It must never mock both sides of the seam it exists to verify. The toaster unit test did exactly that and was green while the feature was broken. The rule this record sets is that every integration seam has at least one test that exercises it for real: for the toaster that is a renderer unit test which mounts the real vendored `Toaster` and the real `vue-sonner` and asserts a real toast element appears, backed by the playground browser suite that asserts the same thing end to end. A seam guarded only by a test that mocks both sides is considered untested.

### Where the browser layer lives

The browser suite lives in the playground and only in the playground, because the playground is the only repository that assembles the whole stack. The renderer cannot run it without reconstructing a host application, and the core has no rendered output at all, which is why its green bar stays purely non visual. This placement is a current fact, not a permanent one. If the renderer is extracted and published, or shared continuous integration is introduced across the repositories, the question of where integration tests run and how the built renderer is verified in isolation is reopened by a later record.

### Running the browser suite

The suite is deterministic against built assets. The invocation builds first and then runs the browser test suite:

    composer test:browser

which runs `npm run build` and then Pest with `--testsuite=Browser`. The default `composer test` excludes the Browser suite with `--exclude-testsuite=Browser` so pull request feedback stays fast. The plugin drives Playwright, whose browser binaries are installed once with `npx playwright install`, and its screenshot output under `tests/Browser/Screenshots` is git ignored. Running the browser suite in parallel is supported and is adopted once a sequential run is green and a parallel run is stable.

## Alternatives considered

A browser suite in every repository rather than only the playground. Rejected: the renderer would have to stand up a host application to render anything, and the core has nothing to render, so the tests would either duplicate the playground or test a synthetic host that proves less than the real one. The playground already is the real host.

A single end to end layer replacing the unit suites. Rejected: browser tests are slow and their failures are diffuse, so using them for logic that a happy-dom unit or a Pest builder test can pin precisely would trade fast, sharp feedback for slow, vague feedback. The layers are cheapest at the bottom and most realistic at the top, and both properties are wanted.

Keeping the toaster unit test as it was and trusting the visual review to catch rendering. Rejected: the visual review is a human judgment step that runs when a person remembers to run it, and the defect had already shipped past it once. A rendering seam needs an automated test that fails on its own.

Introducing shared cross repository continuous integration in this record. Deferred rather than rejected: the strategy is stated first so that when CI is wired the layers it should run are already named. Wiring it now would couple this decision to a runner choice that is not yet made.

## Consequences

Each repository's green bar keeps its existing automated checks, and the playground gains the browser suite as a gate for any change that affects a rendered page, run with `composer test:browser`. The renderer and the core green bars gain a cross repository clause: a renderer or core change that affects rendered output requires the playground browser suite green before the session ends, because that is where the change is proven against a real client.

A test that mocks both sides of a seam is now a recognised anti pattern rather than an oversight. The toaster's renderer unit test is replaced by one that mounts the real components, and any future seam is expected to carry at least one test that exercises it for real.

The browser suite stays out of the default test run, so contributors keep a fast inner loop and pay the browser cost only when they ask for it or before a session's final report. The cost of the browser layer is real: it needs Playwright binaries installed once, it needs built assets, and it is slower than the other suites, which is the reason it is opt in rather than part of `composer test`.

## Amendment

Date: 2026-07-15

The "Accessibility as a gate" item deferred below is now decided, prompted by ADR-0010. That record introduces an extended colour palette whose entire justification is legibility, and it found an existing token already failing contrast (the playground's pre-oklch `--destructive`, white-on-red at 3.6:1). A palette defended on accessibility grounds cannot be guarded by a mode a contrast regression ships green through, so report-only mode is promoted to a green-bar assertion here.

Layer 4 gains one required assertion on every page test: the page raises no serious accessibility issue, in the light default and in the dark variant where the page has one. The agreed level is "serious", which the browser plugin's accessibility assertion already uses as its default, so the assertion runs axe against the rendered page and fails the suite on any critical or serious violation. Colour contrast on rendered surfaces is the immediate reason, but the gate is not scoped to contrast; it is the plugin's full serious-and-above set. The moderate and minor levels stay unasserted, a deliberate ceiling so the gate catches real barriers without turning every advisory into a build break.

This changes only the browser layer's required assertions. The five-layer model, the mock-boundary rule, and the placement of the browser suite in the playground are unchanged. Accessibility beyond the serious level, and visual-regression screenshot comparison, remain deferred.

## Amendment

Date: 2026-09-09

The 2026-07-15 amendment above set the gate at "no serious accessibility issue", and for fourteen months that sentence was read as stronger than it was. `assertNoAccessibilityIssues()` evaluates `((await window.axe.run()).violations)`. axe returns three result groups, and `incomplete`, the findings it reached but could not decide, was discarded at every severity including critical. So "axe is green" meant "axe found no VIOLATION", which is a materially weaker claim, and nothing in the suite said so.

That gap was not theoretical. A mutation check written to test the gate planted a dangling `aria-labelledby` on the header navigation and stayed green, because a dangling idref is reported as needs-review rather than as a violation: the mutant landed inside the blindness it was written to sit beside. The inventory that prompted this amendment then found a live instance of the same class, a critical `aria-valid-attr-value` on the saved views picker, which had shipped with ADR-0069 and been scanned by a test whose name is "passes accessibility with the picker OPEN" ever since.

Layer 4's gate now reads `incomplete` as well as `violations`, at the same severity floor: critical and serious fail, moderate and minor do not. That floor is deliberately the one this record already set for violations rather than a new one, and the symmetry is exact, because moderate violations also pass today (`page-has-heading-one` and `region` were measured passing on `/oriel-projects` the day this was written). Moderate and minor needs-review findings are recorded in the playground's `docs/axe-incomplete-ledger.md` rather than dropped.

Three properties of the mechanism are part of the decision, not implementation detail.

The page reports and the suite judges. A recorder delivered with the page wraps `window.axe.run` and posts every result to a collector; the verdict lives in `Tests\Support\AxeIncompleteGate`. This is what makes the change cost nothing per call site: all 228 existing assertions, the hand rolled scan inside `assertOpenOverlayAccessible()` which carried the identical blindness, and every assertion written afterwards are gated without being edited. The recorder is inert wherever no harness injected axe, which is every environment except the browser suite.

An exception is keyed on a rule AND its messageKey AND a node matcher, never on a rule id alone. `aria-valid-attr-value` covers both `controlsWithinPopup`, which axe cannot decide by construction because its `aria-controls` handler ignores the id existence result whenever `aria-haspopup` is present, and `noId`, which is a live dangling idref. A rule keyed exception would suppress both, and `noId` is precisely the mutant class whose invisibility exposed this. The re-planted mutant is red under the new gate while the popup exception stands, which is the proof that the key is fine grained enough.

An exception that matches nothing across a whole run fails the suite. `bin/verify-axe-exceptions.php` runs after the browser suite and refuses a partial run rather than passing it. A stale exception is not inert: it stays available to excuse a finding nobody has examined, so "self expiring" has to be enforced rather than intended. Every entry additionally names its mechanism, a falsifier that would make the finding a true positive, and where the DOM offers one, the marker that retires it.

This changes only the browser layer's required assertions. The five layer model, the mock boundary rule, and the placement of the browser suite in the playground are unchanged.

## Amendment 2026-09-10 (the tenth election's bundle 3): the gate's last two holes

The amendment of 2026-09-09 widened this gate to read axe's `incomplete` findings as well as its `violations`, and the inventory that measured its blast radius counted the call sites: 228 `assertNoAccessibilityIssues()` sites across 39 files. Counting the reach is what found the holes in it. Two browser test files visited real pages and scanned nothing at all, so two rendered surfaces sat outside the gate entirely, and that is a coverage gap rather than a defect and unrelated to the needs-review question that surfaced it.

Both now scan, and the scan targets are chosen rather than incidental:

- `OrielCompoundDepthTest.php` scans each of the two states it alone builds: an expanded KeyValue arriving with no default prop beside one carrying a stored map, and a Builder block whose TagsInput arrived with no default prop. The scan sits BEFORE the file's XHR probe is installed, so the submitted-body recording the test exists to make stays the submit's own.
- `OrielRetireOnEditTest.php` scans the 422 error state, which is the more valuable of the two additions: a plain field, a repeater item's field and a builder block's field all marked at once, in a state no other test in the suite reaches. It is settled (the response has landed) and the file already runs `withoutMotion`, so there is no transient to race, per the settled-state rule above.

Both files pass with ZERO new exceptions, which is the bar the widened gate sets for a new surface. The count is now 234 sites across 41 files, measured rather than arithmetic: the 228 had already become 230 through the 2026-09-09 red-first fixes, these four scans took it to 234, and the FILE count moves 39 to 41 because these two files had none before, which is the whole point of the hole.

## Amendment 2026-09-27 (ADR-0113 Part 0b): a ledger that lost evidence fails loudly

The verifier's 200-scan floor could not tell a short suite from a ledger that lost its head: a dark ledger once held 240 scans with every record before the 31st test file gone, and the verifier passed it, so lost evidence read as fewer findings. Each test marker now names its test class, and `bin/verify-axe-exceptions.php` refuses a whole run in which any browser test file that calls a scan left no scan behind, naming the files; the floor stays, as the refusal of a single-file run. The loss had a mechanism, reproduced: every Pest process booted `tests/Pest.php`, which deleted the ledger, so a Feature run started beside the browser suite erased it mid-run. The ledger now starts afresh on the first browser test of a process instead. The verifier itself is run against a crafted ledger in `tests/Feature/AxeLedgerEvidenceTest.php`, beside a positive control that clears the check and reaches the next one.

## Amendment 2026-09-28 (ADR-0114's session, member 3): the docs check serializes what it builds

`tests/DocsSnippetsTest.php` required every executable snippet and never serialized it, so a builder whose refusal fires at `toNode()` time, which is where most of them fire, passed as a docs example. ADR-0113 measured the hole (404 would serialize, 73 refused) and carried it. The check now captures the value of each top-level statement, arrays of builders included, and serializes each builder as the renderer would receive it. Capturing only `Component` and `Envelope` would have been a second hole of the same shape, since columns, table layouts, filters, query constraints, notifications and saved views are five sibling hierarchies that do not extend `Component`; they are captured and serialized through their own `toArray()`. A notification chain ending in `send()` is captured before it is sent. 514 snippets serialize.

The refusals are handled rather than silenced. A snippet refusing for context a standalone example lacks is listed in `docSnippetSkips()` by a hash of its own text (so an edit to that snippet makes the entry an orphan instead of carrying the reason onto different code), under one of eight reason classes, and each class names the exact exception class and a message fragment its refusal throws: a listed snippet that fails for any other reason still fails, and so does an entry whose snippet serializes again or no longer exists. 57 are listed. A standalone infolist entry, which refuses for want of a record, is rescued inside an `Infolist` over an empty record rather than skipped, which recovered 19. A snippet that calls a builder yet captures nothing must be listed with its reason (8 are: objects a parent reads through getters, which have no serialization of their own, and one deferred registration). The one documented refusal is asserted to throw what the docs say. Synthetic snippets pin each path, beside the dataset. No docs defect surfaced beyond the one ADR-0113 already fixed; the check did catch this session's own `mountUsing()` example refusing outside a page, which is now listed under the page class.

The mutation pass ran eight mutants against the committed check and found one survivor: the class assertion used `instanceof`, so a listed refusal swapped to a parent class passed. It compares the exact class now, and the mutant fails.

## Amendment 2026-10-23 (ADR-0125 gate 3): the browser suite runs in parallel

`composer test:browser` now runs the whole browser suite under Pest's `--parallel`, light and then dark, with `bin/verify-axe-exceptions.php` after each mode; `composer test:browser:serial` keeps the serial pair for bisecting. The CI step runs `php artisan test --testsuite=Browser --parallel`, which on the two vCPU runner is two workers.

**What the plugin gives a worker, verified at source (pest-plugin-browser v5.1.2, Pest v5.3.0, Paratest v7.25.0, Laravel v13.34.0).** One premise of the brief was false: the Playwright server is not one per worker. The parent starts it once and persists its host and port, and a worker connects to that one (`src/ServerManager.php:58-59`, `AlreadyStartedPlaywrightServer::fromPersisted()`). What IS per worker is the in-process HTTP server, a new `LaravelHttpServer` on `Port::find()` (`src/ServerManager.php:93-97`), which handles each request inside the worker's own process (`src/Drivers/LaravelHttpServer.php`, `handleRequest`), so the page's POST to `/__oriel-axe` is recorded by the worker that opened the page. The options parallel refuses are headed mode, the screenshot diff and assertion debugging (`src/Plugin.php:176-200`); the suite uses none. `phpunit.xml` sets SQLite `:memory:`, so each worker has its own database and `RefreshDatabase` isolates for free, and `Storage::fake()` already roots a faked disk per `TEST_TOKEN` (`Illuminate/Support/Facades/Storage.php:110-111`). Paratest sets `PARATEST`, `TEST_TOKEN` (the slot) and `UNIQUE_TEST_TOKEN` (the slot plus a `uniqid`, new each time a slot's worker starts) in each worker's environment (`src/Options.php:943-951`). Pest boots `tests/Pest.php` in the parent before it starts the workers, and a worker inherits the parent's `$_ENV` through Symfony Process's default environment.

**The ledger.** Under `--parallel` every worker is its own process with its own first browser test, so the single `axe-gate.jsonl` that `AxeGateRecorder::startRun()` deleted once per process would have been deleted once per worker, each worker erasing the records the others had written. A worker now writes `axe-gate-{run}-{worker}.jsonl`, the run named by the parent in `ORIEL_AXE_RUN` (set in `tests/Pest.php` when `Parallel::isEnabled() && ! Parallel::isWorker()`) and the worker by `UNIQUE_TEST_TOKEN`, not `TEST_TOKEN`, because a restarted slot keeps its `TEST_TOKEN` and would otherwise delete its predecessor's records. A serial run keeps the plain name. Stale ledgers are cleared by each worker's first browser test, which deletes every ledger not of its own run, rather than by the parent at boot as the brief proposed: the parent boots `tests/Pest.php` before it knows whether any browser test will run, so a parent side clear would fire for a parallel Feature run and reintroduce the loss the 2026-09-27 fix closed. The parent only names the run. A worker with no token or no run name refuses rather than share a file. The recorder stays container free, and `ORIEL_AXE_DIR` moves its directory for the tests that run it in a process. Both whole run scripts read the union of every ledger, refuse a directory holding ledgers of more than one run (serial beside parallel, or two parallel runs), and judge the scan floor, the per file evidence (each ledger read as its own stream, so scans a crashed worker left without a marker are not credited to another ledger's first test), the dead exceptions and the builder's refuse to narrow check over the merged records. Red first: `tests/Feature/AxeLedgerParallelTest.php` ran twelve tests against the single file recorder and all twelve failed, among them two workers of one run that keep each other's records and a verifier over two worker ledgers in which one exception matches only in the second. Mutated against the committed work: the verifier reading only the first ledger, a worker clearing its own run, a worker clearing nothing, evidence read as one stream and the more than one run refusal removed each turned their tests red, and each restore was clean.

**The review.** One read only adversarial agent probed a worker crashing mid run, two workers scanning the same page, the dark flag and the run name reaching every worker, mixed serial and parallel leftovers and the merged narrowing check. Three findings were fixed red first: every worker of a run clears the same stale ledgers at once, so the loser's `unlink()` warning became an `ErrorException` in its first browser test (now silenced, since a file another worker removed is the outcome wanted); `startRun()` was once per process, so a test that started a ledger in a temporary directory made every later browser test in that process skip the real one (now once per ledger); and the builder's refusal told the reader to run both modes, which the per run clear makes impossible (it now says the ledgers hold one run). Two lows are carried as open questions: neither script knows which mode a ledger came from, and scans of a test that never finished still count toward the floor and the dead exception check.

**Order and shared state.** The first whole run at fourteen processes failed seven tests, all one class: a browser file calling a helper another browser file declares (`tunersProject()`, `seedThreeBrowserUsers()`), which passed serially only because the declaring file loaded first. Both moved to `tests/Pest.php`, and `tests/Feature/BrowserSuiteIsolationTest.php` tokenizes the browser files and fails on any cross file function or constant; run against the tree before the move it names exactly those two. A later dark run failed `OrielRetireOnEditTest` once: `SlowSubmits` sleeps inside the worker's own process, which also runs the test, so the live `assertVisible()` of the disabled submit could arrive after the 1.2 s window had closed. Both waits now read the sampler's recording, which runs in the browser; a probe that held the test thread in a browser side promise while the slow POST was served failed the old wait with the CI message and passed the new one with at least ten in flight samples. No wait was added and no order pinned.

**Measured, at the final heads, on a 14 core Apple Silicon machine.** Three consecutive runs per mode at fourteen processes: light 154, 151 and 153 s, dark 148, 180 and 150 s. At two processes, the CI runner's count: light 362, 346 and 347 s, dark 360, 355 and 353 s. Serially: light 659 s, dark 658 s. Every run: 1162 tests, 1156 passed, 6 skipped, and the verifier reported 7 documented exceptions, all still matching, over 561 scans. CI's serial browser step took 28 min 14 s at playground `63cd735` (run 39909584960); two processes measured locally at about 0.53 of serial, so the CI step was changed.

**Flake posture.** Parallel adds CPU contention to a suite whose flakes have been timing races (ADR-0125 amendments 10 and 12), and the two vCPU runner now hosts two workers, their two Chromium contexts and the shared Playwright server. Nothing is retried, so a race parallel exposes stays visible. A failure that is red under `--parallel` and green under `composer test:browser:serial` is an order or shared state dependency, fixed at its root; the two classes found here (a cross file helper, a live read of a window an in-process delay closes) are the precedents. The first CI runs of the parallel step are the measurement still owed.

## Deferred to later records

Shared continuous integration across the three repositories, including which layers run on which trigger and how the built renderer is verified outside the playground.

Relocation or duplication of the browser layer if the renderer is extracted and published, at which point the renderer may need its own integration harness against a minimal host.

Accessibility as a gate is no longer deferred; the 2026-07-15 amendment above promotes it to a green-bar assertion at the serious level, and the 2026-09-09 amendment extends that floor from axe's violations to its needs-review findings as well. Accessibility above that level (moderate and minor advisories) remains out of the gate, in both groups, and moderate and minor needs-review findings are recorded in the playground's axe ledger instead.

Visual regression by screenshot comparison, which would turn part of the layer 5 judgment into a layer 4 assertion, and which needs a baseline story before it can be a gate.
