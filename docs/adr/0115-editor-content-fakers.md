# ADR-0115: Editor content fakers

Status: accepted

Date: 2026-09-28

## Terms used in this record

- **A faker**: a helper that generates fake editor content for database factories and tests, v5's `RichContentFaker` and `MarkdownFaker`.
- **The belts**: the layers every displayed editor value passes before it reaches a page (ADR-0057 D5, ADR-0110). For rich content, `symfony/html-sanitizer`'s allow-list, which stops execution (no `script`, no `on*` handler, no `javascript:` link, no `style`, no `srcset`, http and https media only), and the class filter, which keeps only the four alignment classes. For Markdown, the parser's own configuration (`html_input` escaped, unsafe links dropped) before the same allow-list.
- **Hostile content**: markup a belt must strip.

## Context

The parity row "Editor content fakers" was `missing` and was carried named three times, the last time (ADR-0113) with its contract derived at a fresh clone and its first decision named: the sanitizer posture. This session built it, API only.

## Research decay: Filament v5, re-derived

v5.9.0 (`222ece3`) is still the latest stable tag on 2026-09-28. `packages/forms/src/FakerProvider.php` (21 lines: `filamentMarkdown()`, `filamentRichContent(?RichContentAttribute)`), the abstract `packages/forms/src/Components/ContentFaker.php` (96), `RichEditor/RichContentFaker.php` (968, macroable, a TipTap document emitted through `toArray()`, `toValue()`, `toHtml()` unsanitized and `toRenderedHtml()`/`toText()` through the renderer) and `MarkdownEditor/MarkdownFaker.php` (242, macroable, `toString()`), with no request, Livewire or HTTP import in any of the four. `FormsServiceProvider::packageRegistered()` adds the provider to every already-resolved generator and on every later resolution, idempotently. `fakerphp/faker` sits in `suggest`. None of the four generates hostile content: links default to `$faker->url()` or the attribute's protocols, images to picsum.

## Decision

**D1, the sanitizer posture: "Both".** Elected as recommended. The default output is v5's: well-formed content only. An opt-in `hostile()` mode mixes the belts' whole strip catalogue into the generated value, so a test built on faked content proves the belts strip something. A faker that cannot reach the belts is a weaker tool; v5 has no such mode, so it is a recorded divergence.

## What was built

`Oriel\Oriel\FakerProvider` (`orielRichContent(?RichEditor)`, `orielMarkdown(?MarkdownEditor)`), the shared `Oriel\Oriel\ContentFaker`, `Oriel\Oriel\RichContent\RichContentFaker` and `Oriel\Oriel\Markdown\MarkdownFaker`. Both fakers are macroable, keep v5's member names wherever the concept exists, and take every random choice from the one Faker generator, so seeded output is reproducible. The rich faker writes the HTML string the Oriel editor itself stores (ADR-0057's state), read off the editor's configured extensions, rather than building a node tree: StarterKit headings 1 to 3, the marks the toolbar carries, class-based alignment, tables, the merge-tag span, and images, `fileAttachment()` issuing a real `FileAttachmentId` (ADR-0110). Merge tags come from the passed field's own vocabulary. `toHtml()`/`toString()` is the stored value; `toRenderedHtml()` runs it through `RichContentRenderer`/`MarkdownRenderer`, both belts included. The provider is registered on the generator as v5 registers its own, guarded so the package still boots without `fakerphp/faker`, which is now suggested and in `require-dev`.

**The hostile catalogue**, each entry pinned present in the stored value (the positive control) and absent once rendered, by DOM parsing: for rich content a `script` element, an `onerror` handler, a `javascript:` link, a `style` attribute, a class outside the four alignment tokens (the one entry only the class filter strips), `srcset`, `data:` and `javascript:` image sources, an `iframe` and an `svg onload`; for Markdown a raw HTML block, raw inline HTML, and `javascript:` link and image targets.

**Refused by name**, each following the editor it fakes. With the RichEditor's refusals: `customBlock()`, `mention()`/`mentions()`, JSON storage (`toArray()`/`toValue()`), and the raw `block()`/`inline()` node escape hatches, since there is no document tree to splice into. With the RichEditor's own missing members: `textColor()`, `lead()`, `grid()`, `details()`, headings 4 to 6, the `small` and `highlight` marks, and `toText()`, which needs a plain-text extraction the renderer does not have. Each of those arrives with the editor member it fakes, which is why the row is `settled` rather than `partial`: it opens no residue of its own, and counting these members again would count the RichEditor row's residue twice.

## Found in passing

- **The RichEditor row left out members ADR-0057 filed.** Its cell listed text colours, resizable images, alt text and the sticky toolbar as missing, while ADR-0057's Filed section also carries the `details` and `grid` nodes (M) and the `h4` to `h6` headings and the `highlight`, `small` and `lead` tools (S), and v5's renderer has a `toText()` Oriel's lacks. The port found it, because each is a faker member with nothing to fake. The inventory cell and its gap map cell now list them, and the map re-sizes the row M to M-L.

- **The Markdown parser's escaping was pinned by no test, pre-existing since ADR-0056.** Found by this record's mutation pass, above, and pinned.

## Divergences from v5

- `orielRichContent()`/`orielMarkdown()` rather than `filament*()`, and each reads the field, since Oriel has no rich content attribute.
- `hostile()`.
- The rich faker's headings stop at 3, the editor's own ceiling, so `article()` deeper than 2 is refused rather than written with headings the editor cannot hold.
- `MarkdownFaker::toRenderedHtml()`, which v5's Markdown faker does not have.

## Verification

- No wire: the commit touches nothing under `fixtures/`, `protocol/` or `src/Schema/`, and no new class imports `Illuminate\Http`, a request, Livewire or a route helper; both greps were run beside a positive control that matches (ADR-0114's core commit touches five wire paths; `MountedAction` matches the import grep seven times).
- Tests: 78 (76 on the two fakers, 2 on the provider reaching `fake()` once).
- Mutation, each against the committed classes, restored from a byte backup: belt 1 weakened (`script` allowed), belt 2 removed, both hostile modes made no-ops, a refusal turned into a paragraph, the provider's registration removed and its idempotency check defeated, and randomness taken off the generator (`random_int`), all killed. Two survived. The Markdown parser belt set to allow raw HTML survived the faker tests, and then the WHOLE core suite: every hostile case anywhere was also stripped by the allow-list or by GFM's tag filter, so the parser's own escaping was pinned by nothing. It is now (`tests/MarkdownEditorTest.php`), with markup the allow-list permits, which the parser must turn into text; the mutant fails. The parser's unsafe-link rule set to allow survives the whole suite as well and stays recorded as an equivalent mutant: every scheme it drops is one the allow-list's narrower three drop too. A fresh `Faker\Factory` generator in place of the injected one survives because Faker's `seed()` seeds PHP's global generator, so it is equivalent; randomness taken off the generator entirely (`random_int`) is killed.
