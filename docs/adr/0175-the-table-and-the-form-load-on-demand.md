# ADR-0175: The table and the form load on demand

Date: 2026-12-10
Status: accepted and built (2026-12-10), on the maintainer's decision of the same day: the renderer loads component families on demand, so a page downloads only what its tree carries. Not breaking: nothing on the wire or in the public exports changes.

## Context

An application built on the renderer was measured against the same application on another stack. Its first visit downloaded about 30 percent more JavaScript, and the renderer's own initial chunk was about 160 kB gzip, the same on every page whatever the page drew. The registry imported every adapter statically, so a page with a heading and a paragraph paid for the table, every field, the wizard and the builder.

An earlier change (renderer commits 084b724 and 7828d25, no record of its own) already loaded six adapters on demand through `lazyComponent()`: the rich editor, the date, time and colour pickers and the rule builder. Their final box is predictable from their props, so each draws a placeholder of that box while its chunk is in flight. That mechanism has no hold: a page draws the placeholder and then swaps it. It was acceptable for one line controls. It is not for a table or a form, whose box is not predictable.

The static import graph of the renderer's `dist` showed 625 modules from `index.js`. 126 of them (23 percent of the bytes) were reached only through the registry's table entry, and 95 (23 percent) only through the form family. No module outside `registry.ts` imported them, with one exception found while building: `OrielModal` imported `OrielForm` directly.

## Decision

1. **Two families, one chunk each.** The table, and the form with its fields, are loaded through `lazyFamily()` (`src/lib/lazyComponent.ts`) over `src/families/table.ts` and `src/families/form.ts`. A family module exports its members and is loaded by one dynamic import that every member shares, so a page with eight field types makes one request for the form family. When the chunk lands every member becomes drawable at once, so a field nested in a form draws with no second wait. The six adapters with chunks of their own keep them.
2. **Which entries are on demand.** The rule is: a page with no form and no editable input does not download it.
   - Table family: `table`.
   - Form family: `form`, `text-input`, `textarea`, `markdown-editor`, `select`, `checkbox`, `toggle`, `currency`, `phone`, `hidden`, `radio`, `toggle-buttons`, `checkbox-list`, `file-upload`, `tags-input`, `slider`, `key-value`, `repeater`, `repeater-item`, `builder`, `builder-item`, `wizard`, `fused-group` (it joins fields and has nothing else to join).
   - Own chunk, unchanged: `rich-editor`, `date-picker`, `date-time-picker`, `time-picker`, `color-picker`, `rule-builder`.
   - Stays in the first chunk: `stack`, `region`, `grid`, `section`, `callout`, `sub-navigation`, `empty-state`, `icon`, `image`, `unordered-list`, `fieldset`, `tabs`, `flex`, `heading`, `stat`, `chart` (the chart library has its own chunk), `account-widget`, `text`, `badge`, `infolist` and its entries (`text-entry`, `icon-entry`, `image-entry`, `color-entry`, `code-entry`, `key-value-entry`, `repeatable-entry`), `action` and `action-group`. The modal, the shell, the node renderer and the region stay too.
3. **A tree that carries a family holds its draw.** `preloadTree()` now returns the family chunks a tree carries, and `chunksReady()` says whether each has landed, failed or waited its bound. Each path holds on it:
   - The node renderer (`OrielNodeRenderer.ts`): a position keeps drawing the node it drew, and draws nothing the first time, until its new node's chunks are ready. This covers the first draw of an envelope, an in app visit (the page component is mounted again, so there is nothing to keep, and the content area stays empty while the shell shows), a partial reload that changes a tree, and a modal's content.
   - The page (`OrielPage.ts`): its first draw waits for the chunks of the envelope and of the `regions` prop together, so a table in a region does not land after the rest of the page and move it.
   - A deferred region (`OrielRegion.ts`): content that has arrived counts as not arrived until its chunks have, so the region keeps drawing its skeleton, or the content it kept (ADR-0070 amendment, 2026-12-10), and swaps once.
   - The modal host (`OrielModalHost.vue`): a modal is drawn once the chunks its content needs have arrived, and a modal with any content counts the form family, because `OrielModal` draws the form around the fields itself.
4. **The bound.** A hold lasts `LAZY_HOLD_BOUND_MS` (3000 ms) from the moment the chunk is requested. Past it the tree draws with placeholders, and no other position holds for that chunk again until a new attempt, so the page does not blank twice. A failed load draws the existing unloadable notice in place of the member, keeps the rest, and the next tree that carries the type asks again.
5. **Placeholders past the bound or after a failure.** The table draws bars in a bordered box, one bar per column and at most five rows, as the table draws its own loading rows. A field draws its own frame (label, hint, helper text) around the existing line box, taller for a textarea, a file upload and a key value field. A form and a wizard draw their children, each with its own placeholder, in the form's column, and the form adds a submit button's box. A repeater and a builder draw their field frame around their items, and each item draws its fields' placeholders, so a compound field reserves its label and a line per inner field, not its final height. A hidden field draws nothing.
6. **Public surface.** Nothing the package exports changes. No component is exported by name (ADR-0052 D2), so there is no import by name to keep, and `scripts/check-exports.mjs` still passes. Seed resolvers (`fieldDefault`) stay in the registry, so form state seeds before a field's chunk lands as it did.
7. **A guard.** `scripts/check-families.mjs`, chained into `npm run build` as `check:families`, fails when a member of either family is in the static import graph of `dist/index.js`. `OrielModal` imported `OrielForm` statically and was found by the first run of the measurement; it now draws the registry's lazy entry.

## Measured

The playground's production build, entry closure meaning the entry and everything its HTML preloads, gzip level 9 of the built files (a throwaway script over `public/build/manifest.json`).

| | Before | After |
| --- | --- | --- |
| Entry closure (3 chunks) | 364,343 B | 237,299 B (minus 127,044 B, 34.9 percent) |
| The renderer's initial chunk | 162,606 B | 71,090 B (minus 56 percent) |
| The vendor chunk | 182,769 B | 147,882 B |
| Form family chunk | in the entry | 51,577 B |
| Table family chunk | in the entry | 43,669 B |
| Shared by both families | in the entry | 39,097 B in three chunks |
| A page with a table (entry, table chunk and the chunks it imports) | 364,343 B | 321,372 B |
| A page with a form (entry, form chunk and the chunks it imports) | 364,343 B | 331,145 B |
| All JavaScript the build emits | 810,104 B | 821,949 B |

The renderer's own bytes fell by the measured shares (the table and the form were 51 percent of its modules), and the vendor chunk fell by the reka-ui and icon code only they reached. The build emits 11.8 kB more in total because the shared modules split into small chunks and each chunk compresses on its own.

## Left alone

- Overlays a user action opens (global search, the column manager, the notifications panel) are about 1 percent each of the entry. Moving them would cost a request on a click for nothing worth saving.
- The display cells (`OrielTableCell` and its colour and text bodies) stay in the first chunk, because the infolist entries draw through them. They are about 3 percent of the closure.
- A table whose filters declare fields carries those field nodes, and draws them through the node renderer, so it fetches the form family too. That is the rule working: the filter panel is a form.
- The three shared chunks are the bundler's own split of modules both families reach (reka-ui's select, popover and checkbox, and the sortable list). They are requested in parallel with the family chunk through its preload list, and a page with a table and a form downloads them once. Grouping them is the application's choice through its chunk groups.
- The six adapters that were already on demand are neither held nor changed. They keep their placeholder and swap.

## Tests

Renderer: `tests/lazy-families.test.ts` (a tree with no table and no form requests neither family; eight fields request the form family once; the first draw holds and inserts no placeholder; a new tree keeps the old one until its chunk lands; the bound draws the placeholders and the landing swaps them; a failed load recovers on the next tree; a deferred region keeps its skeleton; a page holds for its regions; a modal waits), with the families made available to every other test by the setup file's `loadLazyComponents()`. Build: `check:families`. Playground: the browser suite whole, in light and dark.

## Doubts

- An in app visit to a page that needs a family not yet downloaded shows the shell with an empty content area until the chunk lands, because Inertia mounts the page component again and nothing remains to keep. The first such visit per family per session pays it; the renderer cannot request the chunk earlier, since the destination's tree is not known before the response.
- The failed chunk retry relies on the host bundler's dynamic import: some browsers cache a failed module request for the page's life, in which case only a reload recovers.

## Amendment (2026-12-10): the families are fetched when the browser is idle

The decision of the same day, the orchestrator's, recorded as such. Measured in an application after this record: a table that arrives inside a deferred region requested the table family only after the region's response had landed, 238 ms into the load against 117 ms for a family the first tree named, so that region waited one more round trip behind its skeleton. The build also recorded that an in app visit to a page whose family is not downloaded yet shows an empty content area until the chunk lands (the first doubt below).

**Decision.** After a page's first draw, when the browser is idle (`requestIdleCallback`, with a one second timer where it does not exist), the renderer requests both families if they are not loaded or in flight. It skips this when the browser reports the save data preference (`navigator.connection.saveData`). It is not an option and adds no API. The first draw does not wait for it and does not schedule it until the page can draw, and the entry's static graph does not grow (`check:families` stays green). The six adapters with chunks of their own are not fetched ahead: their libraries are heavy and an application may never draw them.

**Cost.** An application that never draws a form still downloads the form chunk (51,577 B gzip in the playground's build, plus the shared chunks it needs), after its first draw and off the critical path, and a reader on a metered connection who has not set save data pays for it too. The family request starts the hold bound for a chunk that is slow to arrive (`LAZY_HOLD_BOUND_MS`), so a visit made while it is still in flight draws placeholders past the bound rather than an empty area.

**Where it lives.** Renderer only: `OrielPage` calls `fetchFamiliesWhenIdle()` (`src/lib/idleFamilies.ts`) when its chunks are ready, and cancels it on unmount. A host that mounts `OrielRenderer` without `OrielPage` keeps the on demand behaviour alone. Red first: `tests/idle-families.test.ts` (each family requested once at idle, nothing before the first draw, nothing when both are loaded or in flight, nothing under save data, the timer fallback).

**The modal.** A modal drew the registry's lazy form entry directly, which renders nothing until its chunk lands, so a modal opened after the chunk failed, or past the hold bound, had an empty body and no notice. Until the form is loaded the modal draws what the node renderer draws for a lazy member (`drawUnloaded()`): the unloadable notice after a failure, else the form's placeholder, and the next open's chunk request is the retry. Red first: `tests/modal-family-state.test.ts`.


## Amendment (2026-12-11): the first response names the family chunk, and the renderer is client rendered

The maintainer's decision, recorded as such. Measured in an application afterwards, warm cache, 12 pages: a page's content appeared about 15 to 20 ms later than before this record (190 ms against 169 ms), because the family chunk was requested only after the application's entry script had downloaded, parsed and started, and the page holds its first draw until the chunk lands. The server builds the first response's tree, so it knows which families that tree carries before the browser does.

**Decision.** When the first HTML response of a page carries a tree with a table, its head holds `modulepreload` links for the table family chunk and the chunks it statically imports; the same for the form family. A tree with neither adds nothing. Content that arrives later (a deferred region, a modal a request mounts) is unknown at that point and stays with the idle fetch above. It is not an option.

**Where it lives.** Core only: `Oriel\Oriel\Http\PreloadFamilies`, a route middleware that `Page::middleware()` returns, so every page and resource page gets it with no change to the application's root view. After the response is built it reads the root view's `page` data, walks the `envelope` and `regions` props for a node type of a family, and inserts the links before `</head>`. It adds nothing when the request is an Inertia visit, when Vite runs hot, when there is no manifest, or when the manifest has no module for the family (an application that bundles differently), and it never throws for those. It keeps the response's original view, which the test helpers read. An application that renders its own `Inertia::render` outside `Page` is not covered and keeps the idle fetch.

**Which chunks, and the same URL.** The family modules are found in the Vite manifest by the tail of their key, `/dist/families/table.js` and `/dist/families/form.js`, which holds whether the renderer is linked from a sibling folder (`../oriel-vue3/dist/...`) or installed (`node_modules/@orielphp/vue3/dist/...`). The tags are built by Laravel's own `Vite::makePreloadTagForChunk` over the manifest's `imports`, so the URL is `asset()` of the build path, the same the bundler's preload helper resolves for the dynamic import (no query, same base), and the nonce, integrity and `crossorigin` attributes are the application's, as for the entry's own preloads. A module script and a `modulepreload` without a `crossorigin` attribute both fetch with same origin credentials, so the later `import()` finds the module in the page's module map and fetches nothing. Chunks the entry's own `@vite` call already announced are skipped through `Vite::preloadedAssets()`, which also means an application that sends Laravel's `Link` header middleware gets these chunks in the header too.

**Membership.** The two lists are `PreloadFamilies::TABLE` and `PreloadFamilies::FORM`, the node types of Decision 2 above. They are a list, because the renderer's families are not derivable from the PHP classes alone, and `tests/PreloadFamiliesTest.php` fails on drift: it derives the types from the component classes (`Table`, `Form`, `Wizard`, `FusedGroup`, every `Field` subclass except the six whose chunks are their own, the repeater item and the builder block) and compares.

**Cost.** One manifest read (Laravel caches it per process) and one walk of the first response's tree. Not breaking: nothing on the wire changes.

**Client rendered.** The renderer is client rendered. Server side rendering is not supported: a server render of a tree with a table or a form draws nothing for it, since the family chunks load through a dynamic import. The documentation's server rendering guidance (the shell page's two paragraphs on the sidebar cookie and the phone layout) is removed, and the renderer's comments no longer promise hydration. No working code path is removed.

Red first: `tests/PreloadFamiliesTest.php` (table only, form only, both, neither, hot mode, no manifest, a missing family entry, an Inertia visit, the original view kept, and the drift guard), written before the middleware existed. Playground: one browser test, `OrielFamilyPreloadTest`.

### Further note (2026-12-11): the content still painted after the shell, and the idle fetch ran before the content's paint

**Measured by the maintainer** in an application on the final build, warm cache, 4 loads per page, medians: before on demand loading first contentful paint 168 ms and largest contentful paint 168 ms (the content was in the first paint); after it, without the hint, 168 and 188; with the hint, 164 and 184. In three single loads of a table page with the hint every script, the table chunk included, had finished by 101 to 106 ms and DOMContentLoaded was at 107 to 116, yet first contentful paint came at 164, 168 and 176, largest at 188, 192 and 200, and the idle fetch started at 161 to 168, before the first paint.

**Found with marks** (temporary `performance.mark` calls in the renderer and a Pest browser test reading them, removed afterwards), playground table page, three loads, milliseconds from navigation start:

| | Load 1 | Load 2 | Load 3 |
| --- | --- | --- | --- |
| Table and form chunks downloaded | 151 / 157 | 105 / 110 | 108 / 113 |
| Renderer evaluated (entry has run) | 179 | 126 | 129 |
| Page component set up, family import requested | 212 | 155 | 157 |
| Family import resolved, chunks ready | 253 | 184 | 186 |
| Content committed to the DOM | 272 | 201 | 203 |
| First contentful paint (the shell only) | 256 | 192 | 192 |
| Largest contentful paint, the page heading | 300 | 228 | 232 |
| Idle fetch started | 300 | 224 | 227 |

**Cause.** The family import was requested when the page component set up, after the application had booted. A dynamic import of a chunk that is already downloaded settles within a few milliseconds when nothing else is running, and it was requested on an idle main thread in the experiment below (resolved 6 to 8 ms later). Here it settled 27 to 40 ms after it was requested, because its evaluation task queued behind the shell's own mounting, and the content rendered in a later task still. The browser painted the shell in the gap, so the content came one or two frames later. The hint had removed the network wait and left this one. The idle fetch had the same shape: a callback asked for in the frame that draws the content runs before that frame's paint, which the marks show (idle 224 and 227 against the heading's paint at 228 and 232).

**Decision.** (1) The first response names the families its tree carries in a tag, `<meta name="oriel-families" content="table form">`, written by `PreloadFamilies` beside the preloads. The renderer reads it when its registry first evaluates (`startAnnouncedFamilies()`, `src/lib/announcedFamilies.ts`, called in `src/registry.ts`), before the application boots, and starts the import then. The chunk is already downloaded by that point, so it is evaluated during boot and the page's first render finds it ready: the content commits in the same task as the shell. Without the tag nothing starts early and loading stays on demand. The hold and its bound are unchanged (the bound runs from the request). (2) The idle request waits for the second animation frame after the page can draw, so it runs after the frame that paints the page (`src/lib/idleFamilies.ts`).

**Result.** In the final build, four loads of the same page: first contentful paint equal to largest contentful paint, both on the page heading, at 224, 228, 228 and 224 ms (a probe that reads only paint entries; the page's later stat widget paints at 260 to 268). In the instrumented experiment the family import resolved 6 to 8 ms after it was requested and the content committed in the same task as the shell. The first paint is later than the shell alone was, since it now carries the content, and about equal to where the content landed before.

**No application change.** An application that sends the response through `Page` gets the tag with the preloads, and the renderer reads it. The entry file is untouched.

**Hold on a failure.** A chunk that fails to load when started early is retried by the page's own request when it sets up, as any failed load is, and the hold bound counts from the early request.

Red first: renderer `tests/announced-families.test.ts` (each announced family started once, none without the tag, an unknown name ignored, the page's first render draws the content when the chunk has arrived) and `tests/idle-families.test.ts` (the idle request is not queued in the frame that draws the page); core `tests/PreloadFamiliesTest.php` (the tag on each page shape, absent when nothing is emitted). Playground `OrielFamilyPreloadTest`, "paints the page content in the first contentful paint, not after the shell": the first largest-contentful-paint candidate is an element of the page content. It is an ordering, not a duration, so a loaded machine cannot move it from false to true after the fix. It failed 10 of 10 runs before the fix and passed 10 of 10 after.
