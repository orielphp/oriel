# ADR-0057: The rich editor

Status: accepted

Date: 2026-08-10

## Context

Bundle 4b of the depth election, the larger half of the pair 4a split, and the last field type Filament v5 had that Oriel did not.

ADR-0056 handed this bundle three settled things and one open one. Settled: the split premise (the two editors are siblings by class, sharing a toolbar concern and an attachment contract but no engine, no state format and no widget), the NARROW rule-2 precedent (a dependency is taken when the field's semantics cannot be expressed without one, which markdown could not claim), and the attachment SHAPE (an app-owned endpoint answering with a durable public URL, never an ADR-0042 token). Open, and named as the real work: the state. v5's editor is a document model, and a document model is not a string.

That framing turned out to be half right, and correcting it is the most useful thing in this record. The state question had an answer already sitting in v5's own default, and finding it is what kept this bundle from being much larger than it was.

## Research decay: Filament v5, re-verified

Current stable is **v5.7.6**, released 2026-08-05, monorepo tag **`e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`**. Identical to ADR-0056's reference, so nothing in the v5 half of that record has decayed. Everything below was read from a fresh clone of that tree rather than inherited, including the claim ADR-0056 made about Tiptap's packages, which was re-run rather than trusted.

**Tiptap's dependency declarations, re-verified.** The parity row said ~28 `@tiptap/extension-*` packages, all declared. Re-run at this tag: 28 distinct `@tiptap/*` specifiers are imported across `packages/forms/resources/js`, and `comm -23` against the declared set in the root `package.json` returns empty. The undeclared-dependency failure mode that has bitten three times, and that broke v5's own markdown preview, does **not** recur here.

**The state format** (`RichEditorStateCast.php:57`), which is the finding this ADR rests on:

```php
return $editor->{$this->richEditor->isJson() ? 'getDocument' : 'getHtml'}();
```

`isJson()` defaults to `false` (`RichEditor.php:748-751`). So a plain `RichEditor::make('body')` writes a **sanitized HTML string** to the column, and the ProseMirror document is the opt-in branch. The wire between browser and server is always Tiptap JSON, but only because Livewire entangles a PHP-side state that a cast has already converted; that is an artefact of v5's transport, not of the field. Every conversion is pure PHP via `ueberdosis/tiptap-php`, with no headless browser anywhere.

**The display side** (`RichContentRenderer.php:576-583`): `toHtml()` is `Str::sanitizeHtml($this->toUnsafeHtml())`, backed by `symfony/html-sanitizer` configured once at `SupportServiceProvider.php:109-126`. `TextColumn` and `TextEntry` pick rich content up automatically when the model implements `HasRichContent` (`HasState.php:1092-1099`), and both traits expose a public `html()` at line 356 whose branch is the same sanitize call.

**Accessibility, and the streak ends at twenty-five.** Every toolbar button and every dropdown menu item is hard-coded `tabindex="-1"` (`RichEditorTool.php:219`, `ToolbarButtonGroup.php:129,186`), and grepping the whole component for `tabindex|keydown|ArrowRight|roving` finds only a comment. There is no roving tabindex and no arrow-key handler anywhere. The effect is not "many tab stops instead of one" but **zero**: v5's rich editor toolbar cannot be reached by Tab at all. v5 withholds `role="toolbar"` and explains why in that comment, then ships `role="menu"` with `role="menuitem"` children on its dropdown group, which promises exactly the keyboard model it just declined to promise. Buttons are 32x32 (`h-8 min-w-8`), which clears WCAG 2.2 SC 2.5.8.

## Decisions

### D1 — the editor: Tiptap 3.29.2, under a SECOND labelled rule-2 exception

The exception is taken, and it makes its own case rather than inheriting 4a's, which is what ADR-0056 required of it.

**The case.** This field's semantics are a document model. Nested block structure, marks, cell-level table operations, and the extension seam that custom blocks and merge tags are built on are not formatted text, and v5's editor is ProseMirror precisely because of that. The alternatives were measured rather than argued, in an isolated Vite library build against an empty-entry baseline of **34 bytes** (esbuild minify, `gzip -9`):

| candidate | raw | gzip | licence |
| --- | --- | --- | --- |
| Quill 2 | 273,588 | 68,324 (+24,606 CSS / 3,760 gz) | BSD-3 |
| Lexical + rich-text/list/link/html | 314,840 | 82,326 | MIT |
| Tiptap, core only | 437,332 | 116,373 | MIT |
| *(ADR-0056's EasyMDE, for scale)* | *483,537* | *126,633* | *MIT* |
| Tiptap, no table or image | 579,444 | 157,128 | MIT |
| **Tiptap, v5's default toolbar set** | **662,622** | **178,810** | MIT |
| Tiptap plus `@tiptap/vue-3` (vue external) | 666,790 | 180,037 | MIT |

**Tiptap is the heaviest dependency the project has taken**, 37% heavier raw than EasyMDE, and that is stated plainly rather than buried. Quill is less than half the weight and was refused on capability rather than size: Delta is a flat inline-format model with no nested block structure, no cell-level table operations and no node extension seam, so electing it would have made v5's custom blocks and merge tags permanently unreachable rather than merely unshipped. Lexical could express the model but ships no Vue binding.

**The bounds, mirroring ADR-0056's:**

- **Pinned** at `^3.29.2` (current stable; v5 pins `^3.29.1`, the same line). Eight packages: `@tiptap/core`, `@tiptap/pm`, `@tiptap/starter-kit`, and `extension-subscript`, `-superscript`, `-text-align`, `-image`, `-table`. All MIT.
- **All eight are OPTIONAL peer dependencies**, so a consumer who renders no rich field installs none of them. The playground installing them explicitly is the design working.
- **Externalised and dynamically imported.** Verified rather than assumed: `dist/index.js` contains no Tiptap source, and all seven `import("@tiptap/…")` calls survive as bare specifiers. Measured: **the renderer's own dist grew 12,771 bytes raw and 2,750 gzipped** for the entire feature, and Tiptap's 662,622 stayed out of it. Verified again one level further out, in the playground's real build: Tiptap lands in three lazily-loaded chunks totalling 432,124 bytes and the main app chunk contains none of it.
- **The adapter owns every wire semantic.** The Tiptap surface it uses is enumerated explicitly in a `ChainLike` interface rather than typed as an index signature, which is the same treatment `EditorLike` gives EasyMDE.
- **A major bump is an ADR**, not a dependency update.

**What is explicitly OUT of Tiptap's ecosystem:** `@tiptap/vue-3` (the adapter mounts the editor onto a ref and reads state through its own subscriptions, so the Vue binding buys nothing and costs a package), `@tiptap/extension-bubble-menu` (D3 docks the table toolbar rather than floating it), and every Tiptap Pro / Collab package.

**Refusal was presented and rejected.** The row could have stayed `missing` with a reason. It was rejected because this is the last absent field type and 1.0's bar is feature completeness against Filament.

### D2 — the state: an HTML string, stored verbatim

Elected, and it follows v5's real shape rather than overriding it on a trust argument.

The client emits `editor.getHTML()`; the column stores exactly that string. What this buys is disproportionate to how small the decision looks:

- The field stays a `TextField`, so the ADR-0027 leaf contract applies unchanged: one string state, one FormRequest rule key, one Inertia error-bag key, `default()`, and `useForm`'s native reset. A ProseMirror document is a nested tree, which `FieldValue` does not admit, so the JSON branch would have made this a compound field and put a document in front of the FormRequest.
- **The server needs no document model at all.** That is the load-bearing consequence. v5 converts between HTML and a tree with `ueberdosis/tiptap-php`, whose 2.1.1 release hard-requires `spatie/shiki-php`, which locates and executes the **`node` binary** (`ExecutableFinder->find('node')` into a `Process`). Only one optional node class uses it, but it is a `require` rather than a `suggest`. Electing HTML kept that dependency, and a Node process on the request path, out of Oriel entirely, which ADR-0023 D5's supply-chain posture would otherwise have had to reckon with.

**One divergence to state rather than discover later.** A `max:` rule in a FormRequest counts HTML characters. v5's own `maxLength()` parses the state with tiptap-php and measures `getText()`, so its limit is in plain-text characters. Oriel carries no validation rules on the wire (ADR-0005) and does not port the length constraints, so the difference is the application's to know about.

**Verbatim, and why that is not laziness.** Sanitizing on the way in is lossy and irreversible, it would corrupt a document that legitimately quotes markup, and it would put the security decision in the one place a later import or migration could bypass. This is ADR-0056's posture, and it is applied here knowing it costs more: markdown source is inert until something converts it, whereas this stored format IS markup. The column is therefore assumed to hold whatever an attacker could post, and every path out of it goes through D5. v5 reaches the same posture and says so in its own docs ("attackers are able to intercept the value of the component and send a different raw HTML string to the backend", `packages/forms/docs/10-rich-editor.md:354`).

### D3 — the slice: v5's default toolbar in full, table included

The maintainer elected the fuller of two sized options. Shipped: v5's six default groups verbatim, plus the tools v5 registers that the elected extension set already provides for free (`h1`, `paragraph`, `code`, `horizontalRule`, `alignJustify`, `clearFormatting`), for a vocabulary of 26 names. A name outside it is REFUSED, where v5 logs a console error and silently drops the button.

**The table toolbar is DOCKED, not floating**, and that is a deliberate divergence. v5 puts the eleven cell operations in a bubble menu over the selection. A menu that appears on selection is invisible to the axe pass, needs its own focus management to avoid trapping a keyboard user, and cannot be measured for target size in a static state. Docked, it is one tab stop, in document order, measurable, and it removes `@tiptap/extension-bubble-menu` from the dependency set. It renders only while the caret is inside a table, so it is never a row of controls that do nothing.

**The dropdown toolbar GROUP is not reproduced.** v5's `ToolbarButtonGroup` carries `role="menu"` with `role="menuitem"` children that are all `tabindex="-1"` with no arrow-key handler. Reproducing it would mean reproducing that.

### D4 — attachments: ADR-0056 D3's contract, unchanged

`fileAttachmentsUsing(url, method)`, `fileAttachments()`, `fileAttachmentsAcceptedFileTypes()`, `fileAttachmentsMaxSize()`, and `validateFileAttachment()` as the server-side boundary. The URL contract needed no reshaping under D2's format: an image is an `<img src>` in the stored markup, and a durable public URL is exactly what an embedded `src` needs.

**Alt text: the maintainer elected v5's posture (optional), and the implementation lands better than that.** v5's `AttachFilesAction` gives alt a `maxLength(1000)` and no `required()`, so v5 permits an image with no accessible name at all. Oriel offers no alt-editing UI either, and instead reuses ADR-0056's rule: **the alt is the uploaded file's own name**. So the control surface matches v5 (nothing to configure) while no attachment this flow inserts ever lands unnamed. Editing the alt afterwards is filed below.

The consequence of `optional` that survives: a hostile or hand-written `<img>` with no alt is stored verbatim and rendered, and that is an axe `image-alt` violation on the page displaying it. The sanitizer does not invent alt text, and inventing one would be worse.

### D5 — the display side: `html()`, one door, two belts

**The locus is `html()` on `HasTextDisplay`**, which is v5's method name (`CanFormatState`, line 356 of both the Infolists and Tables copies) landed once on the concern `TextColumn` and `TextEntry` already share, so the two surfaces cannot fork.

**The divergence is forced rather than chosen.** v5 ALSO renders rich content with no author call at all, by detecting a `RichContentAttribute` that a model contract registered. That seam is the MODEL, and Oriel does not own models. So the builder says it, explicitly. This is the rule-10 line, recorded rather than papered over.

**The cell is `{html: ...}` and nothing else**, which is ADR-0053's bounding pattern. `html` was already the protocol's one markup key, written by `CodeEntry` alone; this is the second and last writer this ADR adds, distinguished from the first by the absence of `code`. No per-record decoration is merged onto it: a tooltip over a document announces the whole document, and a per-record `url` would wrap markup that may itself contain an anchor, which is the nested-anchor problem ADR-0033 already ruled out. The static half of the same problem is a construction guard: `html()` refuses `limit()`, `words()` and `badge()`, because truncating markup at a character count cuts a tag in half and a badge is a scalar chip. v5 guards neither and simply produces the broken output.

**`RichContentRenderer` is a SIBLING of `MarkdownRenderer`, not an extension of it.** The markdown class is mostly its CommonMark environment, and its first belt is the PARSER's configuration; here there is no parse step, because the state already is HTML. Generalising one into the other would have left a class whose main collaborator is unused half the time. They share a pattern and an allow-list shape, not an object.

## THE TRUST STATEMENT

It covers both directions, and the second is where rich text differs from markdown.

**Inbound**, what a reader types entering storage: nothing sanitizes it. The state is stored byte-for-byte as the editor emitted it, asserted at the Feature layer for six hostile payloads. Storage is not the boundary.

**Outbound**, what storage renders to other readers: this is the strictest class in the protocol so far. ADR-0053's `CodeEntry` emits markup GENERATED from the record's own state by a highlighter that escapes every token. ADR-0056's `MarkdownRenderer` emits markup generated from a READER's text, which is hostile but inert until converted. This one is a third and stricter class again: the stored state IS markup, written by a reader, rendered back to other readers, with no conversion step standing between the two.

Every path out goes through `Oriel\Oriel\RichContent\RichContentRenderer`, which wears **two belts that the mutation check separated rather than assumed**:

1. **The allow-list.** `symfony/html-sanitizer` on `allowSafeElements()`, narrowed further than its own defaults: link schemes to http/https/mailto, media schemes to http/https. **This is the belt that stops execution.** Removing it lets a `<script>` through.
2. **The class filter** (`AlignmentClassSanitizer`). `class` is allowed so alignment survives without a `style` attribute, and its VALUE is filtered to the four tokens the renderer's stylesheet defines, matched exactly rather than by prefix. **This is the belt that stops a reader reaching the host page's own compiled utilities.** Removing it lets `class="fixed inset-0 z-50 bg-red-500"` through, which executes nothing and paints an overlay out of CSS the application already ships.

Neither subsumes the other. The allow-list has no objection to a class attribute, and the class filter has no opinion about a script tag.

**The mutation check measured that rather than asserting it**, one belt at a time, against committed work:

| | belt 1 weakened (`->allowElement('script')`) | belt 2 removed (no `withAttributeSanitizer`) |
| --- | --- | --- |
| core tests red | 4 | 3 |
| which ones | the execution matrix, plus the formatter-order test | the three class-filter tests only |
| execution matrix | **RED** | **still green** |
| class-filter tests | **still green** | **RED** |
| browser DOM red at | `scripts` (line 248) | `hostClasses` (line 263) |
| assertions reached before failing | 12 | 18 |

The two mutants fail **disjoint** sets of tests and go red on **different DOM properties**, and belt 2's mutant gets six assertions deeper because every execution check passes before it reaches the class one. That is the asymmetric evidence, and it is what a claim of "two belts" has to produce: if either belt subsumed the other, one of these columns would be empty.

Both mutants were restored and the file verified byte-identical by hash afterwards.

**What v5 trusts that Oriel does not**, both of them named by v5's own documentation as accepted risk rather than found here:

- **`style` on every element** (`SupportServiceProvider.php:122`). The sanitizer does not parse CSS, so `position: fixed` and `background: url(...)` survive v5's output; its docs carry a danger callout saying exactly that and telling integrators to narrow the config if their content is reader-supplied. Here it always is, so nothing allows `style` at all, and the adapter emits an alignment CLASS so nothing needs it.
- **`data:` in media schemes**, inherited from Symfony's defaults and never overridden by v5. Dropped here, as `MarkdownRenderer` already dropped it.

**A third carve-out worth naming**, because it bounds what these belts cover: in v5, a state arriving as a plain `Htmlable` rather than a `RichContentAttribute` is rendered with no sanitize call at all, on the assumption that a developer's own `formatStateUsing` produced it. Oriel's `html()` has no such branch: the formatter runs first and the sanitizer second, always.

## A defect found in ADR-0056's renderer, filed rather than fixed in passing

`MarkdownRenderer`'s allow-list calls neither `allowRelativeLinks()` nor `allowRelativeMedias()`, both of which v5 calls explicitly. So a reader writing `[a](/projects/1)` or `![x](/storage/a.png)` in markdown loses the `href` or `src` **silently**. It does not affect the playground demo, whose attachment URLs are absolute, and it is not a security hole: it is strictly over-strict. `RichContentRenderer` calls both, because an internal link and a same-host attachment are ordinary rich-text content and a quietly missing one is the failure mode the doctrine says to fix.

It is filed rather than changed here because altering a shipped renderer's security configuration mid-session, outside the checkpoint that elected it, is exactly what the protocol exists to prevent. **Size: two method calls plus two tests, well under an hour, and it needs its own one-line verdict.**

## Filed, with sizes

Each was researched at v5.7.6 rather than guessed.

- **Custom blocks (L).** One block costs an app author a PHP class, two Blade views and a registration call. It rests on **nine framework primitives** Oriel does not have: two Tiptap PHP node extensions (75 and 22 lines in v5), a modal action with three distinct insertion branches (123 lines), a renderer substitution pass, a client NodeView with editor-command wiring (257 lines), the toolbar entry and its side panel, and the `make:` generator (389 lines). Under D2's HTML state it also needs a different design entirely, because v5's version round-trips through a document.
- **Merge tags (M).** Substitution itself is ~40 lines, but it needs two PHP node types (`MergeTagExtension` and a raw-HTML variant), a client extension (279 lines), a suggestion UI (217 lines), and panel markup.
- **Private / authenticated image delivery (M).** v5 supports it through `fileAttachmentsVisibility('private')` plus a **render-time `src` rewrite**: the URL baked in at upload is a temporary signed URL that expires (30 minutes by default), and `RichContentRenderer::processFileAttachments()` regenerates it from the node's `data-id` on **every** render. Oriel's display door sanitizes and does not rewrite, so this needs a rewrite pass added to it plus a `data-id` the attach flow stores. Note v5's own caveat: any consumer that reads the stored value without going through the renderer gets a dead link.
- **Mentions (M).** A provider contract, a suggestion UI, a PHP node type, and two exposed search endpoints.
- **`textColor()` / `customTextColors()` (S/M), `resizableImages()` (S/M), `details` and `grid` nodes (M), `h4`-`h6`, `highlight`, `small`, `lead` (S).** Each needs a node or mark type and a toolbar entry.
- **Alt-text editing on an existing attachment (S).** v5 does it in a modal; Oriel's attach flow has no edit path.
- **`json()` document storage (L).** Refused rather than filed as pending, per D2.

## Consequences

- One new node type, `rich-editor`, additive. Three new fixtures, no frozen fixture touched.
- `InteractsWithToolbarButtons` and `HasFileAttachments` are extracted from `MarkdownEditor` into v5-named concerns. Behaviour-preserving, proved by ADR-0056's suite passing unchanged.
- `html()` is additive on `TextColumn` and `TextEntry`, and adds the protocol's second markup-carrying cell.
- The renderer's toolbar moves to a shared `editor/` component and takes an icon map as a prop. Both editors gain a field-level class, because a page can now carry two toolbars that are correctly both named "Formatting".
- The playground gains `projects.body`, a migration, because every other text column was load-bearing for a different demo.

## Amendment, 2026-08-10: the alt-less image is documented as the application's

Deviation 1 recorded that an `<img>` arriving without `alt` is stored verbatim and rendered, and that this is a reachable axe `image-alt` violation on the page displaying it. That consequence now has a reader-facing home: `docs/05-forms/22-rich-editor.md` names the failure under the security section, separates it from the attach flow (which sets alt to the file's own name, so nothing it inserts is ever unnamed), and gives the application its three remedies — constrain who may write raw HTML, audit on the way in where a human can supply the text, or scope where genuinely untrusted content renders.

What is recorded here is why the RENDERER does not fix it, since that is the decision, not the documentation. Forcing `alt=""` declares the image decorative, which is a claim about authorial intent Oriel cannot make and which is false in exactly the case that matters. Dropping the element destroys content the record holds, on a display path whose whole contract is showing what was stored. Both repairs trade a visible accessibility gap for an invisible correctness one, so the gap is left where it can be seen and named, and the responsibility is put where the answer actually exists.

No code changed. This is deviation 1 finishing its sentence.

## Amendment (2026-08-18, the refactoring pass): the link belt narrowed to the display belt's schemes

The 2026-08-17 security audit's finding L1. This ADR's D5 stores reader HTML
verbatim and runs the belts outbound, which means one stored value is read by TWO
parsers: `symfony/html-sanitizer` on display, and Tiptap's own schema on the edit
surface. Their link allow-lists disagreed. Tiptap's is http, https, ftp, ftps,
mailto, tel, callto, sms, cid and xmpp; the display belt is http, https and mailto
plus relative URLs. None of the divergent schemes executes script, so this was a
FIDELITY gap rather than a vulnerability: a stored `tel:` link survived an edit
round trip and then vanished on display.

The editor is now narrowed to the display belt's three, in
`oriel-vue3/src/lib/richLinkBelt.ts`. It is an INTERSECTION with Tiptap's own
validator, not a replacement, because the `protocols` option can only ADD, and
because running the default validator first is what preserves its
unicode-whitespace strip — the defence that defeats `java\tscript:`. Reimplementing
that strip here would have been a second copy of a security-relevant
normalisation.

Labelled as a behaviour change on stored data: a `tel:`, `ftp:`, `sms:`, `callto:`,
`cid:` or `xmpp:` link now loses its anchor on the edit surface too, keeping its
text. Pinned in the renderer's unit layer (the belt's own truth table, including
the control that it can only ever narrow) and at the playground's browser layer
(the round trip, with an `https:` positive control), and mutation-checked.

THE GENERAL RULE THIS SESSION PROMOTED OUT OF HERE: markup on the wire is
generated or sanitized, never passed through, and a client-side parser counts as a
second reading of the same stored value. It is now a doctrine line in all three
`CLAUDE.md` files, where the three parity rows that rested on the falsified "no
honest wire representation" reason can cite it instead.

## Amendment, 2026-09-27: merge tags, private attachments and a ninth peer

ADR-0110 built two members this record filed. Three of this record's bounds moved with them, recorded here so the record reads true on its own.

- **D1's package set.** `@tiptap/suggestion` joins as a ninth optional peer, at the family pin, dynamically imported only for a field that declares merge tags. The external rule now covers Tiptap subpaths, because the first subpath import (`@tiptap/pm/state`) had been bundled as a second ProseMirror.
- **D4's attachment contract.** The endpoint may answer `{url, id}` rather than `{url}`. An `id` is an encrypted attachment id from `saveUploadedFileAttachment()`, which the editor stores on the image as `data-id`; a private attachment's URL is then re-signed on every fill and render. `{url}` alone behaves as before.
- **D5's display door.** `html()` resolves merge tags and attachment ids before both belts. The belts themselves are unchanged, and every resolved value passes them.

## Amended by ADR-0145 (2026-10-19)

`TextEntry::markdown()` and `TextColumn::markdown()` join the sanitized html belt D5 recorded: the value is converted first and sanitized after, never skipped.
