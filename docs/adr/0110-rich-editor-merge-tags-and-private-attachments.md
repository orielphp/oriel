# ADR-0110: Rich editor merge tags and private attachments

Status: accepted

Date: 2026-09-27

## Context

Position 9 dissolved the rich editor's extension seam into its first consumer, merge tags (M), and split the rest of the row's residue into lettered members in the map cell. This session built that member whole, put the image-delivery checkpoint the maintainer had been asked about five times, and carried a read-only inventory of the v5.9.0 tag window (recorded in `filament-parity.md` and `gap-to-one.md`, not here).

Two conflicts between the session's brief and the records, reported as found. The brief described the residue as split A to F; the map cell carries five letters, A to E, and `json()` storage unlettered. And the map cell said merge tags "hang off" the `plugins()`/`tools()` seam; they do not (below).

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3`) is the latest stable tag by `git ls-remote` on 2026-09-27, re-confirmed at session start. A fresh clone was diffed against v5.8.4: none of the merge tag files changed in the window (`MergeTagExtension.php`, `RawHtmlMergeTagExtension.php`, `extension-merge-tag.js`, `merge-tag-suggestion.js`, `RichContentRenderer.php`). The rich editor's block controls did land in the window (`minimalCustomBlockControls()`, `customBlocksGrid()`, `searchableCustomBlocks()`, block icons) together with `stickyToolbar()`, `stickyPanels()` and `stickyOffset()` (`packages/forms/src/Components/RichEditor.php`).

At v5.9.0:

- **The vocabulary.** `mergeTags(array | Closure | null)` (`RichEditor.php:1090`) takes a list of ids or ids keyed to labels, normalized by `getMergeTags()` (`:1100-1108`) so a list entry is its own label; a model's `RichContentAttribute` can supply it instead. The default toolbar appends `mergeTags` to its fifth group when tags exist (`:1031`). `activePanel('mergeTags')` opens the panel on arrival and `noMergeTagSearchResultsMessage()` words the empty list.
- **Insertion.** Three ways: the toolbar tool toggles a side panel listing the labels, each a button that inserts on click and on drag (`:1907-1937`); typing `{{` opens a filtered list through `@tiptap/suggestion` (`merge-tag-suggestion.js`, positioned by `@floating-ui/dom`, keyboard driven, carrying no ARIA at all); and Backspace into a tag turns it back into `{{` (`extension-merge-tag.js:185-218`).
- **Storage.** The client draws the label inside the span, but the stored HTML comes from the server's tiptap-php conversion, which renders `<span data-type="mergeTag" data-id="name"></span>` with nothing inside (`MergeTagExtension.php:57-68`). v5's docs: "The labels aren't saved in the content of the editor."
- **Resolution.** `RichContentRenderer::mergeTags()` (`:613`) takes values keyed by tag; `processMergeTags()` (`:250-289`) replaces each tag's content with a text node, or with raw markup when the value is `Htmlable`, and a Closure value is called once and cached. `toHtml()` then sanitizes the whole output (`:576-583`), so an `Htmlable` value passes v5's sanitizer too. A tag the map lacks resolves to empty text; with no map, tags are left alone.
- **Not a plugin.** `MergeTagExtension` is in the renderer's default extension list (`RichContentRenderer.php:483`) and the client registers the merge tag extension whenever tags exist (`extensions.js:133`). Neither goes through `plugins()`, and v5 ships no first-party plugin at all (`RichEditor/Plugins` holds only a `Contracts` directory). The seam has no first consumer in v5 itself.
- **Private images.** `fileAttachmentsVisibility('private')` makes `getFileAttachmentUrl()` answer `temporaryUrl($file, now()->addMinutes(30)->endOfHour())` (`Concerns/HasFileAttachments.php:249-254`), the stored image keeps a `data-id` naming the file, and the renderer rewrites `src` from it on every render (`RichContentRenderer.php:233-247`). v5 scopes nothing by default: any `data-id` naming a file on the disk is signed, and `preventFileAttachmentPathTampering()` is the opt-in check against the record's original content (`docs/10-rich-editor.md`, "Securing file attachment IDs").

## The consumer, read at the source

Read-only, cited as shapes. The consumer's merge fields insert from a side panel that lists every field as a link to click or drag, at eight or more editor sites; there is no typing trigger. Tokens are literal text, `{first_name}`, resolved on the server at send or render time against recipient data or a record, some values rendered as markup, an unknown token left as written.

Its editor images are PRIVATE: every upload goes to S3 under an ACL the upload policy itself pins to `private` (measured in its upload service), and the editor bakes a signed URL into the stored HTML (measured in its file controller): imgix signatures that never expire, or a CloudFront fallback that expires in 60 minutes with nothing found re-signing it.

## Decisions

The checkpoint ran one round of two questions.

### D1: image delivery (verdict: "B: private delivery (Recommended)")

Built. A private attachment's stored image carries a `data-id` that is an encrypted, purpose-bound payload of its disk, path and visibility (`Oriel\Oriel\RichContent\FileAttachmentId`, on Laravel's encrypter, as ADR-0042's upload tokens are). Every render through the display door and every fill of the editor decodes it and writes a fresh URL: a temporary URL for private (v5's expiry), the disk URL for public. An id the application did not issue is never signed; that image keeps the `src` it was stored with, which the media belt then checks like any other.

This is the ownership check the checkpoint promised, placed where it is cheapest to get right. v5's default signs any `data-id` naming a file on the disk and offers a record comparison as an opt-in; here no forged id can name a file at all, so a writer can reference only a file they could already see. `getFileAttachmentUrlUsing()` on the editor, on `html()` and on the renderer hands the verified path (and, through injection, the record) to the application for a record-level check or a delivery of its own, such as the consumer's imgix URLs; a null answer removes the `src`.

`saveUploadedFileAttachment()` stores a validated file on `fileAttachmentsDisk()`, `fileAttachmentsDirectory()` and `fileAttachmentsVisibility()` (v5's names and v5's disk rule, where Laravel's private `local` disk becomes `public` for a public attachment), named by content and written with the sniffed type, and answers the endpoint's JSON: `{url, id}`. The endpoint stays the application's, as ADR-0056 D3 put it.

### D2: insertion (verdict: "Panel plus {{ typing", against the recommendation)

All three of v5's ways ship. The recommendation was the panel alone, on the consumer's evidence; the maintainer elected v5's typing trigger too.

- The toolbar's `mergeTags` button toggles the panel and reports it with `aria-expanded`. The panel docks between the toolbar and the editing surface at every width, a region named "Merge tags" holding one button per label, each inserting on click or on drag.
- `@tiptap/suggestion` becomes the ninth optional peer, at the family pin (`^3.31.2`), dynamically imported only for a field that declares tags. The list is drawn by the adapter. It carries what v5's lacks: the surface stays a `textbox` and gains `aria-autocomplete="list"`, `aria-controls` and `aria-activedescendant` while the list is open (ARIA permits all three on a textbox), a polite live region names the highlighted tag and its position, and an empty result is a message rather than an empty listbox, since a listbox without options fails axe. As in v5, the trigger needs a space or a line start before it.
- Backspace into a tag turns it back into `{{`, as in v5.
- A drop is accepted only with Oriel's merge tag drag type and only for a tag the receiving field declares, checked as an own key. v5 cancels every drop before looking at it.

### D3: storage

v5's form exactly: an empty `<span data-type="mergeTag" data-id="…"></span>`. The editor draws the label through a node view, so a label never reaches storage, and a tag the vocabulary no longer declares shows its id where v5 prints `undefined`. The field stays a `TextField` on ADR-0057 D2's contract.

### D4: resolution, and where it lives

`html()->mergeTags()` on `TextEntry` and `TextColumn`, and `RichContentRenderer::mergeTags()` for content the application renders itself (a mail, a PDF). The first is the forced divergence ADR-0057 D5 already recorded: v5 reads merge tag values off the model's `RichContentAttribute`, a seam the application owns, so the builder says it. The map, and any Closure in it, takes `$record` and `$state`, and a Closure value stays lazy: evaluated once, and only if its tag appears.

Resolution parses the stored HTML with PHP 8.5's HTML5 parser (`Dom\HTMLDocument`) and finds tags with the editor's own selector, `span[data-type="mergeTag"]`. The two readings agree on case (the attribute name in any case, the value exactly) and on character references, which both parsers decode before matching; the case rule is pinned by test. The pass runs only when the content carries a `data-type` or `data-id` attribute name, checked case-insensitively, since no character reference can spell an attribute name.

v5's semantics are kept: a text value is escaped, an `Htmlable` is markup, a tag the map lacks renders as nothing, and with no map at all tags are left alone. A boolean renders as PHP casts it. A value of any other type is reported to the application's exception handler and renders as nothing, because a reader places tags and a throw would let any writer break the page for every viewer. An id made only of digits cannot be declared, as in v5: PHP turns the key into an integer and renumbers after it.

Resolution reads no more of the document than the sanitizer does. Symfony's sanitizer, like v5's, reads the first 20,000 bytes of its input; the resolver now cuts there first, at a character boundary, and cuts its own output again before the sanitizer, whose byte cut would otherwise split a character and blank the document. That display limit predates this record and is v5's too; it is now set explicitly and documented. The edit surface re-signs attachments only in documents up to 100 KB, because the parse is quadratic in nesting depth.

### D5: the extension seam

Not built. Merge tags need no seam in v5 or here, so `plugins()` and `tools()` still have no consumer, and a seam with none is dead code. It stays with its would-be consumers, custom blocks and mentions, both refused today on no measured demand.

## THE TRUST STATEMENT

It extends ADR-0057's rather than replacing it. Stored content is still assumed to hold whatever an attacker could post, and every path out still goes through `RichContentRenderer`. What this record adds is a second input to that door: values the application supplies.

**Resolution happens before both belts.** Merge tags and attachment URLs are resolved first, and the result is what the allow-list and the class filter sanitize. So an `Htmlable` value is exactly as constrained as the stored document: no `script`, no `on*` handler, no `javascript:` link, no `style`, no class beyond the four alignment tokens. A text value is inserted as a text node, so markup in it arrives escaped. There is no path by which a resolved value reaches the page without passing the belts, which is the doctrine's bar ("markup on the wire is generated or sanitized, never passed through"), met by construction rather than by care. ADR-0085's RAW attribute bag is the neighbour this is not: that channel trusts the author because the author writes it, while this one trusts no one, author included, because the belts are downstream of every value.

**A value never resolves another tag.** The list of tags is taken before any replacement, so a value carrying a tag span, whether an author's `Htmlable` or text a reader typed into a record, renders that span inert and never pulls a second value in.

**What the application must know.** A reader can place any tag id in content they write, whatever the editor's vocabulary offered, so the vocabulary is a convenience and never a boundary. Every value in a resolution map is therefore readable by anyone who can write the content and view its rendering. A map built for one audience must hold only what that audience may see; the docs say this where `mergeTags()` is documented.

**Attachment ids.** An id is issued only by `saveUploadedFileAttachment()` and is useless to forge: it is ciphertext under the application key with a message authentication code, bound to one purpose, so an upload token or an encrypted cookie pasted in its place decodes to nothing. Rotating the key without keeping the old one in Laravel's previous keys makes every stored id undecodable, and those images keep their stored, expired URLs.

The edit surface is the one place a resolved document is not sanitized, and deliberately: what the editor loads must be what is stored, and Tiptap's schema remains that surface's belt (ADR-0057). Re-signing an image there changes only its `src`.

## Adversarial review

One Opus pass over the committed resolution path, every finding confirmed by an executed probe and reproduced red here before its fix. It found no XSS: every resolved value that reached the page came through the sanitizer, which rebuilds the markup itself. Probes held for text values inside `noscript`, `title`, `textarea`, links and tables; for tags inside raw-text contexts, comments, `template` and foreign content; for duplicate attributes, where the first wins as in browsers; for noscript and namespace mutation chains in `Htmlable` values; for every malformed, truncated, bit-flipped or foreign `data-id`; and for Laravel's local serve route, which answers a signed URL with a sandboxing CSP and refuses a tampered or escaping path.

| | Finding | Severity | Fix |
| --- | --- | --- | --- |
| F1 | The resolver parsed the whole stored document before the sanitizer's 20,000-byte cap; nesting 100,000 divs cost 5.7 s per render and per editor fill | major | cut at the cap before resolving; the edit surface keeps stored URLs above 100 KB |
| F2 | A resolved value could push a split character into the sanitizer's byte cut, which blanks the document | major | cut again, at a character boundary, before sanitizing |
| F3 | An `Htmlable` value was rendered and parsed once per occurrence | minor | rendered once, cloned per tag |
| F4 | The id's purpose lived in the plaintext, so an `encrypted:json` cast's ciphertext could be pasted as an id | minor | a key derived for this purpose from the application key and each previous key |
| F5 | An issued id whose disk was gone or could not sign stopped the view and the edit form rendering | minor | the image keeps its stored URL and the failure is reported |
| F6 | `saveUploadedFileAttachment()` stored whatever it was given | minor | it validates the file itself |
| F7 | Inherited keys (`constructor`, `__proto__`) passed the renderer's declared-tag checks | minor | `Object.hasOwn` |
| N3 | A NUL ended a text value | nit | replaced with U+FFFD |
| N4 | A nested tag's value, and a display map with no tag to resolve, were still evaluated | nit | skipped; the display door passes a lazy map |
| N5 | A value of an unrenderable type threw, so a writer could break the page | nit | reported, renders as nothing |
| N6 | `srcset` and `source` survived the belt; a browser prefers `srcset` to the `src` the media schemes check | nit, pre-existing | both dropped |

N1, the drag type being Oriel's rather than the field's, was a wording error, corrected above. N2, digit-only ids, stays as v5 has it: a fix broke v5's mixed list-and-map form, and PHP loses the information any rule would need.

Each fix was mutation-checked against committed work, one mutant at a time, restored from a backup and verified by hash: removing the input cap turned the nesting test red, as did replacing the purpose key, re-throwing the URL failure, dropping the save-side validation, keeping `srcset`, disabling the per-id cache and reverting to `in`.

## Divergences from v5

- The typing trigger's list carries ARIA and a live region; v5's has none.
- A drop is accepted only with Oriel's merge tag drag type, for a tag the receiving field declares.
- A tag missing from the vocabulary shows its id in the editor, not `undefined`.
- The panel docks above the editing surface at every width, where v5 moves it beside the content in a wide container; the layout does not change with width.
- An attachment id cannot be forged, where v5 signs any `data-id` on the disk unless `preventFileAttachmentPathTampering()` is on. That method is therefore not ported.
- Resolution on display is `html()->mergeTags()`, not a model attribute (ADR-0057 D5's divergence, extended).

## Found in passing

- **The renderer's Tiptap external rule matched a package but not its subpaths.** The first subpath import, `@tiptap/pm/state`, was bundled into the renderer's dist as a second ProseMirror, with the build green. The rule now takes subpaths, and a third build guard, `check:externals`, fails on any bundled ProseMirror or Tiptap source (proven red on the bad dist, green on the fixed one).
- **The tag window's MIME fix had an Oriel analogue, and it was worse.** v5.9.0 pinned uploads to the type their content was sniffed as (`2f2f7a6d7`, `6ca69568c`). Oriel's `Upload::claim()` validated by content and then named the stored file with the extension the browser sent, so a PNG with a script appended, sent as `avatar.html`, passed `mimetypes:image/png` and was claimed onto the public disk as `.html`, a page served from the application's own origin. Proven by probe, then fixed red-first on the maintainer's in-session verdict ("Fix now, red-first"): the temporary copy was already named by `store()` from the content, and claiming now keeps that extension. The mutation restoring the reader's extension turned both hostile cases red.
- **A causal claim of mine was wrong, and a surviving mutant showed it.** A renderer commit said the merge tag needed v5's `priority: 101` for Backspace to reach it before the core keymap. With the priority removed, the Backspace test passed on every run, served build included: the core keymap only acts at the start of a textblock. What had failed was the test's caret placement. The priority was removed and the commit that followed says so.
- **A flaky test, chased.** The Backspace test failed two file runs in four: a click followed by End races ProseMirror's read of the selection, and Chrome cannot put a caret after a trailing non-editable tag. The tests now place the caret with Tiptap's own `focus("end")`; eight consecutive runs passed.

## Verification

- Core: 4,270 tests (4,214 at session start), PHPStan level 9 clean, Pint clean. Renderer: 1,970 passing and 1 skipped (1,958), typecheck, lint and all three build guards. Playground: 591 (587), Pint, Prettier, PHPStan, vue-tsc and ESLint clean.
- Browser suite, whole, both modes: 864 passing and 6 skipped of 870 (854 of 860 before the first UI change), and the axe verifier found its 7 documented exceptions all still matching over 405 scans in each mode.
- Mutation, against committed work, restored from backups and verified by hash: the core mutants (a text value inserted as markup, the purpose check removed, an undeclared tag left in place, the no-`html()` guard removed, a file stored under the reader's name, the claim's extension restored) and the renderer mutants (a label written into the span, a drop of an undeclared id, `aria-autocomplete` never set) all went red. The last was a browser-layer mutant, proven in the served build by its literal counting 1, then 0, then 1 in the renderer's dist and in the playground's bundle alike. The priority mutant survived, as recorded above.
- Rule 6, live on the running site: the attachment upload is a CSRF-bearing write, so it was clicked through a real browser. The request carried `X-XSRF-TOKEN` and answered 200, the image loaded through Laravel's signed local route, and the same request without the session's token answered 419. Nothing was saved; the uploaded file was deleted and the directory and the project's `updated_at` re-read unchanged.
- Visual, light and dark at 1280 and at 390: the panel docked above the surface, the list below the trigger, and the chip.

## Filed, with sizes

- Text colours and resizable images (S/M each), alt-text editing (S), and v5.9.0's sticky toolbar and panels (S).
- Custom blocks (L), with v5.9.0's block controls, and mentions (M): refused today, on no measured demand, as position 9 recorded.
- The `plugins()`/`tools()` seam: rides whichever of those is built first.

## Consequences

- Two fixtures added, both taken from the server's actual output: `nodes/rich-editor-merge-tags.json` and `nodes/text-entry-html-merge-tags.json`, the second pinning the trust statement at the wire (an escaped text value, a sanitized `Htmlable`, an undeclared tag gone). No frozen fixture changed.
- The `rich-editor` node gains `mergeTags` (tag id to label) and `activePanel`, and three translations when tags exist. The attachment endpoint's answer gains an optional `id`, additive on ADR-0056 D3's contract.
- `@tiptap/suggestion` is a ninth optional peer of the renderer, widening ADR-0057 D1's package set within its pin; it peer-depends on `@floating-ui/dom`, which consumers already hold through reka-ui.
- The playground's project body declares three tags and stores its attachments privately; the view page resolves the tags against the record.

## Amendment (2026-12-02): v5 reads 500,000 bytes

The sentence in the decision that Symfony's sanitizer, "like v5's, reads the first 20,000 bytes" was false. v5.9.0 configures its sanitizer with `->withMaxInputLength(500000)` (`packages/support/src/SupportServiceProvider.php:126`); 20,000 is only Symfony's default. Oriel therefore cut every displayed rich text and markdown document at 20,000 bytes with no marker while the editor loaded it whole (code review finding C5-04). By the maintainer's decision of 2026-12-02 (D3), `RichContentRenderer::MAX_INPUT_LENGTH` is 500,000 and `MarkdownRenderer` sets the same limit, for display, `toText()` and the merge tag budget alike. The edit surface still re-signs attachments only up to 100 KB.

The old window also bounded nesting, and with it the F1 cost: at 500,000 bytes a reader can nest 100,000 elements, which costs seconds to parse and overflows the stack in the sanitizer's recursive walk near 10,000 levels, ending the process (v5 shares this). `HtmlNesting::cut()` now cuts the document, before any parser sees it, where its elements would nest deeper than 512. Its count only overcounts: every `<` and a letter opens an element, and an end tag closes one only when it names the innermost counted element and every tag before it was read exactly. `tests/HtmlNestingTest.php` holds ten disguised shapes (closes in quoted attributes, a textarea or a comment, a vertical tab in a name, an svg child, implied table rows) beside a long flat document and a deep editor list kept whole. BREAKING in the lenient direction: longer documents now draw whole. The markdown converter itself recurses on deep input before any sanitizer, which predates this amendment and is not closed by it.
