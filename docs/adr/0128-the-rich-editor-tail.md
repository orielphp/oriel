# ADR-0128: The rich editor tail, with two refusals

Status: accepted

Date: 2026-10-02

## Terms used in this record

- **The tail**: what was left of the rich editor row after merge tags and private image delivery shipped (ADR-0110): text colours, resizable images, alt text editing, the sticky toolbar and panels, the `h4` to `h6` headings, `highlight`, `small`, `lead`, the `details` and `grid` nodes, and the renderer's plain text reading.
- **The display door**: `RichContentRenderer`, the one place where stored markup becomes markup on a page. Every path out of storage goes through it.
- **The belts**: the filters the display door applies to what a reader stored. Belt one is the allow-list sanitizer (`symfony/html-sanitizer`, narrowed). Belt two is the class filter (`AlignmentClassSanitizer`). This record adds belt three, the attribute filter (`ContentAttributeSanitizer`), which checks the VALUE of every attribute the tail's tools write.
- **A scoped token**: a class value the class filter keeps only on one named element. `oriel-grid` on a `div` survives; on a `span` it is dropped like any host utility.
- **A colour span**: the mark a text colour is stored as, `<span class="oriel-color" data-color="brand" style="--color: #0ea5e9; --dark-color: #38bdf8">`. The `data-color` is the palette name (or a colour that is its own name) and the style is two custom properties the stylesheet reads.
- **The second reading**: the editor parsing a stored document with Tiptap's schema. It is a second reader of the value the display door reads, so it applies the same table (`richContentBelt.ts`), which is why a value the display door would drop does not survive an edit.

## Context

ADR-0125 elected the rich editor's whole tail as the third of its twelve builds ("Whole tail (M-L)") and left one question open: custom blocks (L) and mentions (M) were refused on no measured demand, so the maintainer was asked to ship them, refuse them so the row could settle, or keep the row partial. The orchestrator's verdict, carried into this session's brief, was to refuse both. The maintainer's paste carried no override, so both are refused here.

The brief and the records disagreed in four places, reported as found:

1. **The brief says the mentions provider was refused at ADR-0085.** ADR-0085 refused one method of it, `MentionProvider::extraAttributes()`, inside the attribute bag's audit (its table row for that method reads zero demand), and noted that `mentions()` was already named unported. It did not refuse the provider contract. Mentions are therefore refused here on the grounds ADR-0057 filed with a size (a provider contract, a suggestion UI, a PHP node type, two exposed search endpoints) and on the consumer measurement below, not on an ADR-0085 refusal.
2. **The brief says `fontFamily` might reach this row.** It does not. v5.9.0's `RichEditor.php` has no font family member (zero hits, with a positive control: `textColors` has them), and the Text row's `fontFamily()` is a display tuner already built there.
3. **The brief says the tiptap pin is 3.31.4 in both locks.** Both lockfiles resolve every `@tiptap/*` package to 3.31.4 (checked, thirty-one packages in each); the declared range everywhere is `^3.31.2`, and the two new packages are declared the same.
4. **The brief names the block controls as folded into custom blocks.** Confirmed: `minimalCustomBlockControls()`, `customBlocksGrid()`, `searchableCustomBlocks()` and the block icons have no meaning without a custom block, so they are refused with it.

One more correction landed in the housekeeping part: the FileUpload parity row said the code refused "eight more" Livewire hooks after `saveUploadedFileUsing()`. `FileUpload.php` refuses seven in all, so the row now says six more, and the technically constrained table states why FileUpload stays in it (the transport constraint stands).

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3031c5e3d93f215bf82daff261b358061d`) is the latest stable tag by `git ls-remote --tags`, unchanged since ADR-0110 re-confirmed it. Everything below was read from a fresh clone of that tag.

The residue was derived by diffing v5's public `RichEditor` surface (the class, `HasFileAttachments` and `InteractsWithToolbarButtons`) against Oriel's: 73 names v5 has that Oriel did not, most of them internal getters. The setters among them, and what each became, are the member table below. Ground-bearing citations:

- **Text colours** are a `textColor` mark (`rich-editor/extension-text-color.js`) that writes `class="color"`, `data-color` and a style of two custom properties, and a PHP twin (`TextColorExtension.php`) that regenerates that style from the name at conversion and at render, falling to `Str::sanitizeCssColor()` (`SupportServiceProvider.php:383-413`) for a name the palette lacks. `textColors()` takes `TextColor` objects keyed by name or a colour keyed to its label (`RichEditor.php:1559-1600`; the string form is `TextColor::make($color, $name)`, the colour as the stored name). The default palette is `Color::all()`, 26 palettes at the 600 and 400 shades, which v5.9.0 grew by four.
- **Resizable images** are Tiptap's own `resize` option on the Image extension (`rich-editor/extensions.js:101-105`); v5's image extension writes `width` and `height` and a style beside each (`extension-image.js`), and its PHP twin bounds the length before interpolating it (`ImageExtension.php`).
- **Alt text** is edited through the attach action when an image is selected (`RichEditor.php:355`, `AttachFilesAction.php`), capped at 1,000 characters.
- **Sticky**: `stickyToolbar()`, `stickyPanels()` and `stickyOffset()` (`RichEditor.php:1290-1321`) toggle classes and a CSS variable (`rich-editor.js:131-170`, `rich-editor.css:3-17`).
- **The grid** stores `class="grid-layout"`, `data-cols`, `data-from-breakpoint` and a style (`extension-grid.js`, `GridExtension.php`); **details** is `@tiptap/extension-details` with a summary and a `div[data-type="detailsContent"]`; **lead** is `div.lead`; **small** is `<small>`; **highlight** is `@tiptap/extension-highlight`.
- **`toText()`** resolves merge tags, flattens them and asks the document for its text (`RichContentRenderer.php:585-592`).

## The refusals, written first

**Custom blocks (L), with `customBlocks()`, `customBlocksGrid()`, `minimalCustomBlockControls()` and `searchableCustomBlocks()`.** Refused. A custom block is a PHP class with its own views, and v5 renders it through a document round trip: a Tiptap node with a JSON configuration, a renderer pass that substitutes the block's view, a modal action with three insertion branches and a node view wired to editor commands. ADR-0057 counted nine framework primitives under it that Oriel does not own, and its state is an HTML string with no document tree to carry a block's configuration. The consumer measurement below found no use of it.

**Mentions (M), with `mentions()`.** Refused. It needs a provider contract with a search method, a suggestion list, a PHP node type and two exposed search endpoints. Oriel has an options route for selects, but the provider contract and the node are new, and nothing asked for them.

**The plugin seam: `plugins()`, `tools()`, `floatingToolbars()` and `runCommands()`.** Refused rather than merely filed, because the seam's only would-be consumers are the two refusals above, and a seam with none is dead code (ADR-0110 D5 said the same of it). `floatingToolbars()` is also refused on its own ground: the table toolbar is docked because a menu that appears on selection is invisible to axe (ADR-0057 D3). `runCommands()` drives a live editor held by a server component, which Oriel does not keep between requests.

**Standing refusals, now thrown by name.** `json()` (ADR-0057 D2), `linkProtocols()` (the scheme allow-list is the security boundary), `preventFileAttachmentPathTampering()` (an id cannot be forged, ADR-0110), `saveUploadedFileAttachmentUsing()` (the endpoint is the application's, ADR-0056 D3) and the two `...FromAnotherRecordUsing()` hooks (an id names a file, not a record). Before this record these were absent, so a Filament author's call died as an undefined method. Each now throws `InvalidArgumentException` naming the field and the ground, as ADR-0127 did for FileUpload. v5's deprecated aliases of two of them are not carried.

**Measured demand.** The consumer's rich text editor is CKEditor, configured in `resources/assets/js/src/lib/components/Shared/editor/ckeditor/cke-config.ts` and its siblings (read only). Searching that directory: mentions 0 files, custom blocks 0, details 0, highlight 0, sticky 0. The positive controls found the search working: heading in three files, and `ImageResize`, `ImageResizeHandles` and the alt text plugin in `cke-config.ts`. (A font colour hit is an icon file, not a tool.) So the consumer resizes images, edits alt text and offers `h4` to `h6`, all built here, and asks for neither refusal; text colours, highlight, details and the grid are built on the election, not on consumer demand. Falsifier: a consumer asking for custom blocks re-sizes the row to L and mentions to M, and the plugin seam rides whichever is built first.

## Member verdicts

| Member | Size | Verdict | Where |
| --- | --- | --- | --- |
| `textColors()`, `TextColor`, `customTextColors()`, the `textColor` tool and its panel | S-M | BUILT | D1 |
| `RichContentRenderer::textColors()` and `html()->textColors()` | S | BUILT | D1 |
| `resizableImages()` | S-M | BUILT | D3 |
| Alt text editing on an existing image | S | BUILT, opt in as `editableImageAlt()` | D4 |
| `stickyToolbar()`, `stickyPanels()`, `stickyOffset()` | S | BUILT | D5 |
| `h4`, `h5`, `h6`, `highlight`, `small`, `lead` | S each | BUILT | D2 |
| The `details` node and tool | S-M | BUILT | D2 |
| The `grid` node, its panel and `gridDelete` | M | BUILT | D2 |
| `RichContentRenderer::toText()` and the faker's `toText()` | S | BUILT | D6 |
| `uploadingFileMessage()` | XS | BUILT | docs |
| The fakers' `textColor()`, `lead()`, `grid()`, `details()`, headings 4 to 6, `small` and `highlight` marks, resized images, `toText()`, and a hostile catalogue that knows every new attribute | S | BUILT | tests |
| Custom blocks and their controls | L | REFUSED | above |
| Mentions | M | REFUSED | above |
| `plugins()`, `tools()`, `floatingToolbars()`, `runCommands()` | n/a | REFUSED | above |
| `json()`, `linkProtocols()`, the attachment hooks | n/a | REFUSED, now by name | above |
| `fontFamily` | n/a | NOT A MEMBER (v5 has none) | Context |

Every member is built or refused with a ground. Nothing is filed, so the row has no open member.

## Decisions

### D1: text colours are stored as v5 stores them, resolved at display, and held to an exact style

The stored value is v5's colour span with the `oriel-` prefix on its class: `<span class="oriel-color" data-color="NAME" style="--color: LIGHT; --dark-color: DARK">`. `LIGHT` and `DARK` come from the palette entry, or from the name itself when it is a colour (a custom pick).

Where the content is displayed, the display door writes the style again from the name: it removes whatever style the span arrived with and generates the pair from the palette (`textColors()` on the renderer, an entry or a column, defaulting to v5's palette), falling to the name as a colour as v5 does. So editing a palette restyles old content, a reader's own style is replaced rather than filtered, and a name that is neither in the palette nor a colour paints nothing. The belt then keeps only the exact pair on a `span`, so even a span the pass did not reach cannot carry another declaration.

A colour is a hex, a bare keyword of up to twenty letters, or one of `rgb`, `rgba`, `hsl`, `hsla`, `hwb`, `lab`, `lch`, `oklab`, `oklch` and `color` with numeric arguments (`CssColor`). v5's `Str::sanitizeCssColor()` allows anything inside the parentheses but `( ) ; : " '`, which admits a brace, a backslash escape and a comment opener into a style attribute; the arguments here are the characters a colour's numbers and separators are made of, and nothing else. A palette entry the belt would drop is refused when the palette is declared.

The colour span is also the one place a `style` attribute passes any belt in Oriel. That reverses a sentence ADR-0057 D5 wrote ("nothing allows `style` at all"), and it is the reason this record has a third belt: `style` on one element, as one exact string of two custom properties that paint a colour and nothing else, is a narrower surface than v5's `style` everywhere, and it is mutation checked below.

### D2: the new marks and nodes store attributes, never layout styles

`h4` to `h6`, `highlight` (`<mark>`) and `small` (`<small>`) need nothing from the belts: Symfony's safe set already carries them. The editor reads and writes all six heading levels whatever the toolbar carries, so an edit never flattens a stored `h5`.

`lead` is `<div class="oriel-lead">`, v5's `class="lead"` behind the prefix the alignment classes carry. A bare `lead` collides with a class a host page already styles; a v5 document migrated in loses its lead on display, and says so under Divergences.

`details` is a native `<details>` with a `<summary>` and a `div[data-type="detailsContent"]`. Tiptap's package draws a toggle button in the editor, and the editor does not persist `open`, so a stored block renders collapsed.

`grid` is `<div class="oriel-grid" data-cols="N" data-from-breakpoint="B">` holding `<div class="oriel-grid-col" data-col-span="S">`. v5 also writes `style` for the track list and each span; here the numbers alone travel, one to twelve, because the stylesheet holds a rule for each, and a style is what the belt refuses. The stylesheet copies each number into a custom property and applies the track list and the spans only from the breakpoint the grid names, because `span 3` on a one column grid invents columns.

### D3: a resize is two attributes, and the keyboard has a field for it

`resizableImages()` turns on Tiptap's own resize handles with the aspect ratio preserved. v5 writes `width` and `height` and a style for each; here the attributes alone are stored, as plain numbers: a drag commits fractions, which the editor rounds, and `1e3`, a percentage or a unit is refused on read as the belt refuses it on display. Symfony's safe set allows `width` and `height` on every element with no check of the value, so a stored `width="100000"` already painted a page-covering image before this record; the attribute filter now narrows it on `img` (a positive number up to 10,000) and leaves a table cell's width to Symfony.

A drag is not operable from a keyboard (WCAG 2.5.7). The image panel therefore carries a width field, which sets `width` and clears `height` so the browser keeps the ratio. That is an accessibility improvement over v5, which offers handles alone.

### D4: alt editing is opt in, because the wire is frozen

v5 edits an image's alt through its attach tool with no switch. Here the same control needs labels, and labels travel in the field's `translations`, so making it default would change the serialization of every editor that can attach: `nodes/rich-editor-attachments.json` would no longer match, and fixtures are never adjusted to make code pass. So `editableImageAlt()` is opt in and the labels travel only with it (or with `resizableImages()`, for the panel heading and width). A test pins that a field which merely attaches ships exactly what it did. The alt is capped at v5's 1,000 characters on the way in and again at the belt, counted in characters. A cleared alt is stored as `alt=""`, which marks the image decorative: the field is the reader's decision, which ADR-0057's amendment said Oriel cannot make for them.

### D5: sticky is a position, and the panels dock beneath the toolbar

`stickyToolbar()` and `stickyPanels()` set `position: sticky` on the toolbar and on the panel dock, each over an opaque background (the toolbar paints a translucent one that would show the text scrolling under it). `stickyOffset()` is a length (`4rem`, `64px`) or a bare custom property (`var(--topbar-height)`) and is refused otherwise, because it reaches a style attribute. When both stick, the dock sits under the toolbar by its measured height. v5's panels sit beside the content in a wide container; Oriel's dock above the surface at every width (ADR-0110), so what stays in view is the dock.

### D6: `toText()` reads what the belts left

`RichContentRenderer::toText()` renders through the display door and extracts text from the sanitized output, so nothing hostile reaches a mail's text part. Blocks are separated by a blank line, a list is one block with an item per line, a table is a row per line with tabs between cells, and a hard break is a newline. It resolves merge tags as v5's `toText()` does, and reads the same 20,000 bytes.

### D7: two tiptap packages join the family, and there is no seventh exception

`@tiptap/extension-highlight` and `@tiptap/extension-details` are optional peers of the renderer at the family's range (`^3.31.2`, resolving to 3.31.4 in both lockfiles), loaded by the same dynamic import, and `check:externals` proves they stay out of `dist`. `@tiptap/extension-details` names `@tiptap/extension-text-style` as a peer of its own, which npm installs although nothing imports it; the docs say so. This is inside the ADR-0057 D1 exception (the Tiptap family), so the six rule-2 exceptions stay six.

## THE TRUST STATEMENT

It extends ADR-0057's and ADR-0110's. Stored content is still assumed to hold whatever an attacker could post, and every path out still goes through the display door. What this record adds is attributes, each of them a new input, so each is listed with the element it may land on, the value it may carry, and what a reader who controls it gains.

| Attribute | Element | Kept when | What a reader gains by controlling it |
| --- | --- | --- | --- |
| `style` | `span` | exactly `--color: C; --dark-color: C`, each a colour (`CssColor`) | a text colour, in either mode |
| `data-color` | `span` | a name of up to 32 lower case letters, digits, dashes and underscores, or a colour | which palette entry the pass resolves, or a colour of their own |
| `data-cols`, `data-col-span` | `div` | one to twelve, plain digits | a column count the stylesheet defines |
| `data-from-breakpoint` | `div` | `default`, `sm`, `md`, `lg`, `xl`, `2xl` | where a grid stops stacking |
| `data-type` | `div` | exactly `detailsContent` | nothing: it names the details body |
| `width`, `height` | `img` | a positive number up to 10,000 | an image's size, bounded |
| `alt` | `img` | cut to 1,000 characters | reader text, escaped by the serializer |
| `class` tokens | the element in the scope map | `oriel-lead` and `oriel-grid` and `oriel-grid-col` on `div`, `oriel-color` on `span` | the stylesheet's rule for that token and nothing else |

A reader gains no layout, no `position`, no `url()`, no host utility class and no script from any of them. The pass that rewrites a colour span's style runs before the belts, as merge tag resolution does, so what the belts check is what was generated.

What the application must know: a colour name a reader places resolves against whatever palette the display passes, so a palette must hold only colours it is willing to show for any name.

## Divergences from v5

- A colour, lead, grid and details are stored under `oriel-` classes and data attributes, with no layout style. A v5 document migrated in keeps its text and loses its lead, colour class and grid on display until re-saved through this editor.
- A colour is held to a narrower grammar than v5's.
- A resize and a grid store attributes, not styles.
- The image panel has a width field; v5 has handles alone.
- Alt editing is opt in (`editableImageAlt()`), where v5's is always on with the attach tool.
- `stickyOffset()` takes a length or a bare custom property; v5 measures a panel's topbar or modal header itself and takes an arbitrary string.
- The grid's insert form is a docked panel, not a modal.
- The refused members throw by name where v5 has them.

## Adversarial review

One Opus pass over the committed sanitizer path (the three belts, the colour pass, the colour grammar, the plain text extractor and the editor's second reading), told to break it with executed probes and to report only what it confirmed. Its numbers are agent measured; every finding was re-run here before it was fixed, and each fix was pinned red first.

| | Finding | Severity | Fix |
| --- | --- | --- | --- |
| F1 | `toText()` read a table nested n deep 2^n times (the outer table's descendant query collected the inner rows, then the recursion collected them again): about 6.6 s and 8 MB of output at n=22, and the inner text appeared twice | major | read a table's own rows only |
| F2 | The colour pass grew styleless content by about 80 bytes a span before the second 20,000 byte cut, so a document well under the limit lost its tail (168 spans: the end of the document was gone) | minor | the pass spends only the room the cut leaves, so a span stays unstyled before content is lost |
| F3 | The display door trimmed a padded `data-color` (` red`) and painted it as the keyword, where the editor refuses it and drops the colour on the next save | minor | the pass reads a name exactly as the editor does |
| F4 | `<plaintext>` and `<xmp>` survived Symfony's safe set (pre-existing): `plaintext` never closes, so a mail or a page rendered on the server lost everything after it, and the re-render was not idempotent | minor, pre-existing | the allow-list drops `plaintext`, `xmp`, `listing`, `template` and `marquee` |
| F5 | The editor's stored colour style carries a trailing semicolon (Tiptap's merge writes it; Chromium too, which the browser suite shows) so it never matched the belt's exact shape; no display impact, since the pass regenerates it | nit | the belt accepts the one trailing semicolon and no other |
| F6 | A reader's style on a `span` without the colour class is filtered, not removed, which a comment claimed | nit | the comment says what is true: the pass owns colour spans, the belt holds every other span to the same shape |
| F7 | Two client commands (`setTextColor`, `insertGrid`) bypassed the belt table, though no UI reaches them | nit | both refuse what the belt would drop |

Clean probe classes, each executed: about sixty XSS and mutation XSS vectors with and without a leading colour span (noscript, template, svg and math namespaces, foreignObject, form nesting, comments, duplicate and upper case attributes, character references in class, style and `data-color`, NUL, `javascript:` variants, details toggles, table foster parenting); CSS injection through `\`, `/*`, `;`, `!`, `url(`, `var(`, newlines and unicode whitespace in a style, a `data-color` or a palette value; the class filter on the wrong element, upper case, entity-encoded separators and prototype-shaped tokens; width, height, grid and alt bypasses (leading zeros, `+`, exponents, hex, fullwidth and Arabic-Indic digits, `-0`, the 10,000 boundary, alt at 1,000 and 1,001 code points in `é`, emoji and combining marks, invalid UTF-8); depth and size at 20,000 bytes for render and `toText()` (all but F1 under 40 ms); `toText()` leaks (script, style, textarea, title, noscript, template, select, iframe, svg, math and comments never appear; `Htmlable` values are sanitized); and a differential of 50,107 generated strings between the PHP and TypeScript tables for colours, names, dimensions, tracks, breakpoints and the alt clamp, with zero differences, and the other direction (538 colour styles and 20,004 rounded dimensions the TypeScript wrote, all kept by the PHP belt). Not covered by that pass: private attachment ids (decoding needs Laravel's encrypter), and a real browser parse (it used a different HTML parser); the playground's browser matrix covers both.

## Found in passing

- **A sticky toolbar needs an ancestor that does not clip overflow, and a Section's card does.** The vendored card is `overflow: hidden`, which makes it the scroll container `position: sticky` sticks to, so a sticky toolbar inside a contained section never stuck (measured: the toolbar scrolled away with the page). `contained(false)` on the section (v5's name; the renderer already gives it `overflow: visible`) is the existing answer, and the playground demo uses it. The docs say so beside `stickyToolbar()`.
- **Tiptap writes a trailing semicolon after a merged style**, in Chromium as in happy-dom. The first unit tests had stripped it, which hid it; the browser test asserting the stored string is what showed it.
- **`article()` threw at depth 3** while the editor stopped at `h3`: depth 3 nests to level 4. It no longer does.
- **`StarterKit` appends an empty paragraph after a heading or a wrapped block** (its trailing node). The tests expect it.

## Verification

- Core: 5,448 tests (5,257 at session start), PHPStan level 9 and Pint clean. Renderer: 2,386 passing and 1 skipped (2,289 and 1), typecheck, lint and all three build guards, with the new class literals added to `check:classes`. Playground: 648 outside the browser suite (642), Pint, Prettier, PHPStan, vue-tsc and ESLint clean.
- Browser suite, whole, both modes, at the final heads: 1,025 tests, 1,019 passing and 6 skipped, in light and again with `ORIEL_AXE_MODE=dark` (the lazy baseline taken before the first UI change was 1,000, 994 and 6), and the axe verifier found its 7 documented exceptions all still matching over 487 scans in each mode (477 at baseline).
- Red first: the new core tests run against the pre-tail source in a copy of the tree failed 134 of 202 (the 68 that passed are the absent-assertions and the behaviours that already held, each beside a positive control that failed). The renderer's new modules did not exist at the base, so their tests failed at import.
- Fixtures: two added (`nodes/rich-editor-tail.json`, `nodes/text-entry-html-text-colors.json`), generated from the server's own output, and none modified or removed against the session's base commit; `nodes/rich-editor-attachments.json` still matches byte for byte, which is what D4's opt in protects. The wire protocol and its schema are unchanged: no new reserved name, and the state is still one HTML string.
- Rule 6, live on the running site, because the save and the attachment upload are CSRF-bearing writes the test layers exempt: a real click saved coloured content, a width and an alt (the request was the POST the framework makes and the redirect read back 200), an attachment uploaded through the real endpoint inserted an image with its signed id, and the displayed image loaded through the signed route at the saved width. The same write with no token and no origin headers answered 419, and with a cross-site header 419 (a same-origin write passes on Laravel 13's origin check, so the 419 control had to leave the browser). The uploaded file was deleted by exact name afterwards, and no table was written.
- Visual, light and dark at 1280 and at 390: the toolbar wraps at 390 without a horizontal scroll, the colour and columns panels dock above the surface, the swatches use each mode's shade, the columns draw with dashed edges in the editor. The review changed one thing: the details toggle was drawn as a bordered flag and is now a triangle.

## Mutation checks

Run against committed work, one mutant at a time, restored from a backup and verified by hash. Core (16 mutants, 142 to 169 tests each):

| Mutant | Red | Reached by |
| --- | --- | --- |
| the colour style accepts any value | 7 | the style shape tests |
| belt three removed | 43 | the style, `data-color`, grid, details, image and alt tests |
| belt one weakened (`script` allowed) | 7 | the execution matrix and the hostile catalogue |
| belt two removed (no class filter) | 13 | the class and scoped token tests |
| scoped tokens allowed on every element | 4 | the scope tests |
| the colour pass keeps a reader's style | 2 | the unresolvable name tests |
| the colour grammar admits a semicolon | 1 | a semicolon inside a function (a survivor, then killed) |
| an image dimension has no cap | 3 | `10001`, `99999` and `10000.5` (a survivor, then killed) |
| `toText()` reads the raw content | 4 | the hostile text tests |
| the colour pass runs only on a name or style in the string | 1 | the merge tag value test |
| `toText()` reads descendant rows again | 1 | the nested table test |
| `plaintext` allowed | 1 | the parser mode elements |
| colour growth unbudgeted | 1 | the 168 span document |
| a padded `data-color` resolved | 3 | the padded name tests |
| `mentions()` no longer refuses | 1 | the refusal dataset |
| the hostile catalogue loses its grid | 1 | the hostile dataset's positive control |
| palette key validation removed | 2 | a `TextColor` under a bad key (a survivor, then killed) |
| trailing semicolons unbounded | 2 | the style shape tests |

The three belts fail disjoint sets except two aggregate tests that span belts (the hostile catalogue and the `Htmlable` merge value), which is the asymmetric evidence a claim of three belts has to produce.

Renderer (8 mutants over the belt table and the extensions): the colour grammar accepting anything (20 red), converting a dimension before checking it (the `1e3` case), an unvalidated grid count, `setTextColor` and `insertGrid` without their guards, an unclamped alt, the lead read under v5's bare class, and the palette read without an own-key check, which survived until a test polluted `Object.prototype.color` and then died.

Browser layer, four mutants applied together and caught by different tests, each proven in the served bundles after rebuilding the renderer and the playground (rule 8): the sticky toolbar's class removed (the served literal went 1 to 0, and the sticky test went red), the inactive delete button's `aria-disabled` removed (the delete test), the colour mark's style omitted (the two stored string tests), and the stylesheet's `md` breakpoint moved from 48rem to 80rem (the served rule went from `width>=48rem` 1 to 0 and the breakpoint test went red). Restoring all four and rebuilding reproduced the original served chunk byte for byte (sha256 `dc2eb02cf909` before, and again after), and the whole file passed.

## Filed, with sizes

Nothing. Every member is built or refused with a ground. Falsifier: a consumer asking for custom blocks (L) or mentions (M) reopens the row, and the plugin seam rides whichever is built first.

## Consequences

- Two fixtures added; no frozen fixture changed. The `rich-editor` node gains optional `textColors`, `customTextColors`, `resizableImages`, `editableImageAlt`, `stickyToolbar`, `stickyPanels` and `stickyOffset`, each omitted at its default, and its `translations` gain keys only with the tool that uses them.
- `@tiptap/extension-highlight` and `@tiptap/extension-details` join the optional peers at the family range.
- `RichContentRenderer` gains `textColors()` and `toText()`, `TextEntry` and `TextColumn` gain `textColors()` beside `html()`, and `TextColor` is the palette's value object.
- The playground gains `/oriel-rich-tail`, a form with every tool and a section that reads the saved content back through the display door, kept in the session and never in a table.

## Amendment (2026-10-03): D4's ground was fixture bytes, not a frozen wire

D4's heading says alt editing is opt in "because the wire is frozen". The wire was never frozen, and the maintainer vetoed the declaration on 2026-10-03 (ADR-0002 amendment). The opt in stands on its real ground: a default would put the alt labels into the `translations` of every editor that can attach, which moves `nodes/rich-editor-attachments.json` and every fixture like it for a control most attaching editors do not want. That is a cost, and it is not a ban. It reopens on a better way finding: if v5's no switch default turns out to be what consumers expect, making it default is an additive wire change that needs a changelog entry and no version bump.
