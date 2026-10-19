# ADR-0056: The markdown editor

Status: accepted

Date: 2026-08-09

## Context

Bundle 4a of the depth election, and the smaller half of a pair the election split against the standing "untested L" that had bundled the two editors together. The split's premise was that MarkdownEditor and RichEditor are siblings by class rather than variants: both `extends Field`, sharing no editor engine, no state format and no client widget, only the upload contract ADR-0042 had already settled. That premise held under execution, which is what made this bundle small enough to land whole.

MarkdownEditor's state is a markdown STRING, which is a text field's trust posture on input and is why it is the smaller sibling. What it carried instead were two genuine design questions: the editor widget (D1, rule-2 territory) and the preview (D2), because markdown becomes HTML somewhere and that somewhere is a sanitization decision.

## Research decay: Filament v5, re-verified

Current stable is **v5.7.6**, released 2026-08-05. Its monorepo tag is **`e220b31`**, identical to the reference the previous session recorded, so nothing in the v5 half of this record has decayed since. Everything below was read from that tree rather than inherited.

- `MarkdownEditor extends Field implements Contracts\CanBeLengthConstrained, HasEmbeddedView` (`packages/forms/src/Components/MarkdownEditor.php:13-27`). There is NO Blade view; it renders from a PHP heredoc in `toEmbeddedHtml()`.
- The toolbar is `toolbarButtons(array|Closure|null)` (`Concerns/InteractsWithToolbarButtons.php:67-73`), with `disableAllToolbarButtons()`, `disableToolbarButtons()`, `enableToolbarButtons()` and `hasToolbarButton()` beside it. The default is five groups (`MarkdownEditor.php:34-46`): `['bold','italic','strike','link']`, `['heading']`, `['blockquote','codeBlock','bulletList','orderedList']`, `['table', …attachFiles]`, `['undo','redo']`. The JS dispatcher recognises exactly thirteen names and `console.error`s anything else.
- The state is a plain string. No `dehydrateState`, `mutateStateForValidation` or `afterStateHydrated` exists on the component or on any of its own concern traits.
- The widget is **EasyMDE over CodeMirror 5**, and v5 does NOT take it from npm: it vendors 110,688 bytes of EasyMDE source into its own repo (`packages/forms/resources/js/components/markdown-editor/EasyMDE.js`) with a header noting the local changes. `codemirror` and `easymde` are both declared devDependencies of the monorepo root.
- Sizing is `minHeight()` (default `'11.25rem'`) and `maxHeight()` (default null), plus `placeholder()`.
- Attachments ride **Livewire's** temporary-upload channel (`$wire.upload('componentFileAttachments.{path}')`) and then an `#[ExposedLivewireMethod] saveUploadedFileAttachmentAndGetUrl`. `fileAttachmentsAcceptedFileTypes()` defaults to the four image types and `fileAttachmentsMaxSize()` to 12288 KB. `fileAttachmentsVisibility()` is implemented as a bare `throw`.
- The only markdown-to-HTML in the component is the **disabled** render: `str($this->getState())->markdown(...)->sanitizeHtml()` (`MarkdownEditor.php:82-90`). `sanitizeHtml()` is a Filament macro over **symfony/html-sanitizer** (`^7.0|^8.0`), NOT a CommonMark option; v5 leaves CommonMark at its permissive defaults and rests entirely on the sanitizer.

### The inert control, and it is a broken one

**v5's markdown editor has no working preview, twice over.** Filament's Alpine wrapper maps thirteen toolbar names and `preview` / `sideBySide` are not among them, so no preview button is reachable. But EasyMDE's default shortcut table still binds `togglePreview: 'Cmd-P'` and `toggleSideBySide: 'F9'`, and Filament never overrides `options.shortcuts`, so both survive into the shipped build. They reach `EasyMDE.js:2270`, `if (marked) {` — and **`marked` is undeclared in the monorepo's root package.json and never bound anywhere.** Verified three ways: no import, require or global assignment exists in `packages/forms/resources/js/**`; the shipped 523,243-byte `packages/forms/dist/components/markdown-editor.js` contains no assignment to a bare `marked`; and reading an undeclared identifier throws rather than being falsy (`node -e 'if (marked){}'` → `ReferenceError: marked is not defined`).

So pressing Cmd-P in a Filament v5 markdown editor throws. **This is the third time the monorepo-undeclared-dependency lens has found something**, and the inert-control streak reaches **twenty-five**.

One near-miss is worth recording because it was nearly reported as a fourth. `publishedViewOverrideCheckPath` points at `filament-forms::components.markdown-editor`, a view that does not exist in the repo — which looks like a dangling reference until you read `ViewComponent::toHtml()` and find it is the path an application would PUBLISH an override to. It is a legitimate mechanism, not a defect, and it was checked before being claimed.

## Decisions

### D1 — the editor widget: EasyMDE from npm, lazily, under a labelled rule-2 exception

The vendored-source option does not exist: the shadcn-vue registry has no markdown, rich-text or code editor of any kind. That left a dependency or a hand-rolled textarea, and the field was measured rather than argued. Every candidate was built in an isolated Vite library build with an empty-entry baseline of 32 bytes:

| candidate | raw | gzip | files | runtime CDN |
| --- | --- | --- | --- | --- |
| hand-rolled textarea + toolbar | ~0 | — | 0 | no |
| **EasyMDE** | **483,537** | **126,633** | 2 | no |
| md-editor-v3 | 548,765 eager / 2,361,445 total | 149,604 | 120 | **yes** |
| CodeMirror 6 + lang-markdown | 642,325 | 189,870 | 1 | no |
| bytemd + @bytemd/vue-next | 909,974 | 212,822 | 2 | no |

`md-editor-v3` was evaluated at the maintainer's suggestion and **refused on a standing rule rather than on size**: `lib/es/chunks/config.mjs:2-14` hardcodes `https://unpkg.com` for highlight.js, prettier, cropperjs, screenfull, mermaid and katex, injected as script tags at runtime, with `noHighlight` / `noKatex` / `noMermaid` all defaulting to false. That is network access from `src/**`, which the non-visit seam confines to one sanctioned module, and it is exactly the posture ADR-0023 D5's supply-chain hardening exists to prevent. Its preview is also unsafe by default (`markdown-it` built with `html: true`, `sanitize` defaulting to identity). It is avoidable through `config()` and the `no*` props, but switching them off removes most of what the weight buys.

**The exception's bounds**, recorded so a future session inherits them rather than re-litigating:

- **Pinned** at `^2.21.0` (EasyMDE 2.21.0, MIT, 255,704 weekly downloads, published 2026-05-03).
- **An OPTIONAL peer dependency**, so a consumer who renders no markdown field never installs it. The playground installing it explicitly is the design working, not an oversight.
- **Externalised and dynamically imported**, so `dist/index.js` carries a bare `import("easymde")` and the host bundler splits it. Measured: the renderer's dist grew **11,457 bytes raw / 3,020 gzipped** for the entire feature, and EasyMDE's own 483,537 bytes stayed out of it.
- **The adapter owns every wire semantic.** EasyMDE is reduced to an editing surface driven through its public static action API; the toolbar, the preview and the attachment flow are all Oriel's.
- **A major bump is an ADR**, not a dependency update.

**The precedent this sets for 4b is deliberately narrow**: a dependency is taken when the field's semantics cannot be expressed without one. Markdown is text and did not need one on those grounds; it was taken on weight-of-implementation instead, and RichEditor's Tiptap election must make its own case rather than citing this as settled.

### D2 — the preview: server-rendered, and the only place markdown becomes HTML

v5 has no working preview, so **any** preview here exceeds v5 rather than matching it. The maintainer elected one anyway, on the server.

`MarkdownRenderer` is the single writer. It wears **two independent belts**, because CommonMark's own README recommends exactly that pairing for untrusted input:

1. The parser is configured `html_input => 'escape'` and `allow_unsafe_links => false`. **Both are non-default** — league/commonmark ships `HtmlFilter::ALLOW` and `true`, which is the CommonMark spec's posture rather than a safe one, so a renderer that merely instantiates the library is unsafe.
2. `symfony/html-sanitizer` runs over the output regardless, on an allow-list narrowed further than its own safe set: link schemes limited to http/https/mailto, media to http/https (which drops the `data:image` URLs CommonMark's own unsafe-link check deliberately permits), and `rel="noopener noreferrer"` forced onto every link.

**The two belts are not symmetric, and the mutation check measured which is which** rather than leaving the claim where this record first put it. Turning belt one off leaves all 44 core tests green: the sanitizer alone holds the entire hostile matrix. Turning belt two off fails exactly two, and they name what only it can do — CommonMark deliberately PERMITS `data:image/*` URLs, and nothing in the parser adds `rel="noopener"`. So belt two is what stops execution, belt one is defence in depth behind it, and neither is removable. The first draft of this section called them interchangeable; that was wrong and the mutant is what said so.

**`commonMarkOptions()` and `commonMarkExtensions()` are REFUSED rather than ported.** v5 exposes the parser's configuration to the author; here that configuration IS the security boundary, so the only interesting thing an author could do with the setter is disable it.

The preview travels as an **endpoint response**, not a wire prop, which is a real difference from ADR-0053's CodeEntry: no fixture carries generated markup, because none exists at serialization time. What the envelope carries is the URL.

**THE TRUST STATEMENT.** Reader-supplied markdown is untrusted input wherever it becomes HTML. In Oriel it becomes HTML in exactly one place, `Oriel\Oriel\Markdown\MarkdownRenderer::render()`, reached through exactly one door, `MarkdownEditor::renderPreview()`. What sanitizes it is the pair above. This is a STRICTER class than ADR-0053's: CodeEntry's markup is generated from the record's own state, which an author put there, while this is generated from whatever a person typed into a form. The hostile matrix is asserted at three layers (D6), and the payload is stored VERBATIM as text — sanitizing on the way in would corrupt a document that legitimately discusses script tags, so safety is owed at render time, not at write time.

### D3 — attachments: built here, on a URL contract rather than the ADR-0042 token

v5 does this work inside Livewire's temporary-upload channel, a seam Oriel has no counterpart for, and ADR-0042 U2 gives the upload endpoint to the application. So the ported surface is `fileAttachments()`, `fileAttachmentsAcceptedFileTypes()` and `fileAttachmentsMaxSize()` under v5's names, plus Oriel's own `fileAttachmentsUsing(url, method)` in the ADR-0033/0055 dialect and a `validateFileAttachment()` boundary.

**ADR-0042's token deliberately does not extend here.** A token is field-bound, TTL'd and resolved when the form submits; a URL embedded in markdown has to outlive the form and resolve in any renderer that later displays that text. v5 concedes the same point from the other direction by making `fileAttachmentsVisibility()` throw: markdown attachments are always public, because there is nothing left to mint a temporary URL at read time.

The consequence is stated rather than hidden: an attachment is public the moment it uploads, before the form is saved, and an abandoned draft leaves the file behind. Sweeping is the application's policy.

`fileAttachmentsDisk()`, `fileAttachmentsDirectory()`, `getFileAttachmentUrlUsing()` and `saveUploadedFileAttachmentUsing()` all configure a WRITE that v5 performs and Oriel does not. The application's own controller is all four. This is the rule-10 line, not a gap.

### D4 — the toolbar: Oriel's own, on the ARIA toolbar pattern

EasyMDE's toolbar emits 26 FontAwesome icon classes this renderer does not ship, so its buttons would paint as empty boxes; rebuilding them would mean overriding every icon and every rule in a third party's stylesheet without owning the markup underneath. Oriel renders its own instead, with `@lucide/vue` icons and reka-nova tokens, driving EasyMDE through its public static actions.

**Two accessibility divergences, both in the direction the doctrine points.** The toolbar is ONE tab stop with roving arrow keys (plus Home and End), where v5 makes each of thirteen buttons its own tab stop, so reaching the editing surface costs one Tab rather than thirteen. And every button carries an accessible name resolved on the SERVER, so an icon-only control never reaches the client unnamed; the names are scoped to the resolved toolbar, so an editor with three buttons ships three of them.

A third repair was found by the browser suite rather than by reading v5. CodeMirror moves editing into a hidden textarea of its own, leaving the one the adapter rendered behind it, so the `FieldLabel`'s `for` points at an element the reader can no longer reach — a CRITICAL axe failure. v5 makes the same repair but only when a label was configured, so a `hiddenLabel` or unlabelled editor stays unnamed there; here the fallback chain always ends in a name.

Targets measure **28×28 CSS px**, above the 24×24 floor of WCAG 2.2 SC 2.5.8, measured in the visual pass because axe does not check target size at all.

### D5 — the demo: `projects.description`

The markdown editor takes the existing `text` column the Textarea owned, so no migration and no database change. Textarea keeps its coverage inside the Builder's blocks. The field is built through one shared factory that both the form and the two endpoints call, so the endpoint's declared constraints cannot drift from the form's — the same reason ADR-0033's cell endpoint resolves its column whitelist from the table rather than from the request.

### D6 — the hostile matrix, at three layers

Eight payloads (raw `<script>`, `<img onerror>`, an inline event handler, `<iframe>`, `<object>`, `<style>`, `<form>`, `<svg onload>`) plus four unsafe protocols and an entity-encoded control. Layers: a core unit test over the render pipeline, a Feature test over the endpoint, and a browser test over the rendered DOM with a `window.__xss` sentinel. Each layer carries its own **positive control**, which is not ceremony here — see below.

## What went wrong, and what it taught

**The suppression-needs-a-positive-control doctrine caught a live bug rather than restating a principle.** The first draft of `MarkdownRenderer` built a bare `Environment` with no `CommonMarkCoreExtension`, so every input — hostile AND benign — came back as an empty string, and every "the payload did not survive" assertion passed. Only the positive control distinguished "the sanitizer held" from "nothing ran". A blanket `catch (CommonMarkException) { return ''; }` was what hid it, and that catch was removed rather than narrowed: a renderer that cannot render is a bug in Oriel, not a property of the reader's input.

**A substring assertion could not express the hostile matrix.** Asserting that the rendered output does not contain `onclick` failed against correct code, because the escaped rendering of `<a onclick="…">` legitimately contains that word as visible text — which is exactly the right outcome. Element and attribute identity is the property that matters, so the matrix is asserted against a parsed DOM.

**An under-specified selector is a latent dependency on the demo's shape.** Adding a second file input and replacing a textarea broke three existing browser tests that had used `input[type=file]` and `textarea >> nth=0`. None of them was wrong about what it asserted; all three were wrong about which element they meant. Each was scoped rather than weakened.

**The interlock test asserted existence where it should have asserted activation.** Its first draft claimed no `.editor-preview-side` element exists, and failed against correct code: EasyMDE builds that element in its constructor. Presence proves nothing; the `-active` class and an empty `innerHTML` are what prove no client render happened.

## Consequences

MarkdownEditor moves from `missing` to `partial` — partial on rule 10, with the residue named above rather than implied. RichEditor is now the one genuinely absent field type, and it inherits three settled things from this session: the split premise held, the rule-2 precedent is narrow, and the attachment shape is decided.

The renderer gains its first optional peer dependency and its first dynamically imported one, which is a pattern worth reusing: a heavy widget that only some consumers need does not have to be in everyone's bundle.

`league/commonmark` and `symfony/html-sanitizer` join the core's requirements. The first was already present transitively through `laravel/framework` in any Laravel application; the second is new, and it is the same library Filament reaches for.

## Amendment, 2026-08-10: relative URLs survive the allow-list

ADR-0057 filed a defect against this record's renderer, and the verdict is that it is a defect. `MarkdownRenderer::allowList()` now calls `allowRelativeLinks()` and `allowRelativeMedias()`, which v5 calls explicitly and this record omitted.

The reasoning is one sentence, and it is why the change widens nothing: a relative URL cannot carry a scheme, so it is inside the boundary by construction, and `allowLinkSchemes()`/`allowMediaSchemes()` were never the thing refusing it. symfony/html-sanitizer keeps relative-ness on its own axis and defaults it off, so the omission was over-strictness rather than a decision.

The harm was the SILENCE. A writer typing `[docs](/docs/getting-started)` got `<a rel="noopener noreferrer">docs</a>` back, element intact and `href` gone, so an in-app link rendered as ordinary text with nothing anywhere saying why. That is the failure mode the doctrine names, and it is the observed property the regression test asserts rather than an adjacent one (rule 11).

Two tests, red-first against the shipped behaviour: the relative case renders its `href` and `src`, and the `javascript:` case still loses its protocol. The second is the positive control the doctrine requires in the other direction, since a change that allows the scheme-less case has to be shown not to have widened the scheme-bearing one. The full hostile matrix passed unchanged, which is the evidence the two axes really are separate.

## Amendment (2026-08-11): the length refusal read ADR-0005 too widely

This record refused `length()`/`minLength()`/`maxLength()` on the grounds that "no Oriel field carries validation rules on the wire (ADR-0005)". The premise is right; the conclusion covered more than the premise supports, and ADR-0060 corrects it.

v5's `maxLength()` does **two** separate things: it writes a `maxlength` attribute onto the control, and it registers a Laravel `max:` rule. Only the second is a validation rule. The first is an input constraint the browser enforces while typing, and Oriel had been shipping exactly that shape since ADR-0027 D4 — `DatePicker::minDate()`/`maxDate()` become HTML `min`/`max` attributes while the FormRequest stays the authority. So the rule being cited already had a live exception in the codebase when this refusal was written.

`maxLength()` and `minLength()` therefore ship on all four of v5's length consumers, including this editor, through the shared `CanBeLengthConstrained`. **`length($n)` stays refused, and now for a reason that survives the distinction**: it registers `size:`/`digits:` and writes no attribute at all, so it is a validation rule wearing a tuner's name and there is nothing of it a wire can carry.

The generalisable part is not about length. It is the fourth time a claim about ORIEL'S OWN code, taken from a record's summary rather than from the code, has turned out false — after three bundle sizings — and the first that was not a sizing. A record's prose outlives the code it describes.

## Amended by ADR-0145 (2026-10-19)

The list at :84 is lifted for the markdown editor, as ADR-0110 lifted it for the rich editor: `fileAttachmentsDisk()`, `fileAttachmentsDirectory()` and `saveUploadedFileAttachment()` ship through the shared file attachment concern.
