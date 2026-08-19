# Rich editor

A rich editor is a WYSIWYG field: a reader formats prose directly on the page, and what gets stored is the finished markup itself, a plain HTML string, exactly as the editing surface produced it. It is the larger of Oriel's two prose fields, the counterpart to [MarkdownEditor](21-markdown-editor.md), and it was the last field type Filament v5 had that Oriel did not.

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->label('Body')
```

The first argument to `make()` is the field `name`, the same single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, exactly as it does for every other text-shaped field.

## Installing the editor

The editing surface is [Tiptap](https://tiptap.dev), and the renderer declares it as a set of OPTIONAL peer dependencies loaded through a dynamic import. That means a consumer whose pages contain no rich editor downloads none of it (measured: the packages weigh 662,622 bytes raw and 178,810 gzipped, and the renderer's own bundle grew 12,771 bytes raw for the entire feature because none of that weight is inlined into it). The other side of the trade is that a consumer who DOES render one has to install them.

```bash
npm install @tiptap/core @tiptap/pm @tiptap/starter-kit @tiptap/extension-subscript @tiptap/extension-superscript @tiptap/extension-text-align @tiptap/extension-image @tiptap/extension-table
```

Without them the field mounts and renders its toolbar, and the editing surface stays empty because the dynamic import fails. This mirrors how the [markdown editor](21-markdown-editor.md) treats EasyMDE.

## The state is HTML, stored verbatim

The value this field carries is a plain HTML string, and that is Filament v5's own default rather than an Oriel simplification. v5 can also store a ProseMirror document (its `json()` mode), but the branch a plain `RichEditor::make('body')` actually takes writes sanitized HTML to the column, and that is the only branch Oriel offers (see [what Filament v5 has that this does not](#what-filament-v5-has-that-this-does-not) for why).

Nothing converts the value on the way in. The editing surface emits its own HTML, and the server stores exactly that string, the same contract MarkdownEditor keeps for its markdown. What is different here is that this string already *is* markup, so anything that echoes it verbatim onto a page produces live HTML rather than inert text. That is the whole subject of [Security](#security) below, worth reading before this field reaches a form your readers can submit.

## Choosing the toolbar buttons

`toolbarButtons()` takes a list of groups, exactly as it does on the markdown editor, and each group renders with a separator beside it:

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->toolbarButtons([
        ['bold', 'italic', 'link'],
        ['h2', 'h3', 'blockquote'],
    ])
```

The full vocabulary a toolbar may draw from is `RichEditor::BUTTONS`: `bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `h1`, `h2`, `h3`, `paragraph`, `alignStart`, `alignCenter`, `alignEnd`, `alignJustify`, `blockquote`, `codeBlock`, `bulletList`, `orderedList`, `horizontalRule`, `table`, `attachFiles`, `clearFormatting`, `undo`, and `redo`. Naming anything else throws, and the message quotes both the name and the whole vocabulary, so a typo surfaces while you are writing the schema. Filament v5 handles the same mistake differently: it logs a console error and silently drops the unknown button, leaving the reader with a toolbar that is quietly missing a control. Oriel refuses instead of shipping that.

Leaving `toolbarButtons()` unset gives you Filament v5's own six default groups: formatting (`bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `link`), headings (`h2`, `h3`), alignment (`alignStart`, `alignCenter`, `alignEnd`), blocks (`blockquote`, `codeBlock`, `bulletList`, `orderedList`), a fifth group carrying `table` alone, or `table` and `attachFiles` once attachments are configured, and finally `undo` and `redo`.

To adjust the default set rather than replace it:

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->disableToolbarButtons(['table', 'undo', 'redo'])
```

`disableAllToolbarButtons()` removes the toolbar entirely, and `enableToolbarButtons()` puts named buttons back. Both are refused against a toolbar declared as a closure, because there is nothing yet to apply the change to until that closure resolves; the fix is to leave the buttons out of what the closure returns instead. `hasToolbarButton()` reports whether the resolved toolbar carries a given button, by name, which is exactly how the field itself decides whether to ship the table tools below.

## The table tools

Once the toolbar carries `table`, the editing surface also gets eleven floating operations for working a cell: `tableAddColumnBefore`, `tableAddColumnAfter`, `tableDeleteColumn`, `tableAddRowBefore`, `tableAddRowAfter`, `tableDeleteRow`, `tableMergeCells`, `tableSplitCell`, `tableToggleHeaderRow`, `tableToggleHeaderCell`, and `tableDelete`. This is Filament v5's own `table` floating toolbar, carried over unchanged.

These are not configurable. There is no setter for them the way there is for `toolbarButtons()`: they travel as a fixed set whenever `table` is reachable, and not at all otherwise. v5 exposes a general `floatingToolbars()` for this kind of thing; Oriel does not extend that seam to this one.

## Accepting attachments

Attachments need an endpoint of yours, under the same contract MarkdownEditor uses: it receives a file and answers with a URL.

<!-- oriel:parity nodes/rich-editor-attachments.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->label('Body')
    ->toolbarButtons([
        ['bold', 'italic', 'link'],
        ['h2', 'blockquote', 'codeBlock'],
        ['table', 'attachFiles'],
    ])
    ->fileAttachmentsUsing('/projects/1/rich/attachments')
    ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg'])
    ->fileAttachmentsMaxSize(2048)
```

`fileAttachmentsMaxSize()` is in kilobytes. Both constraints narrow the file picker in the browser and refuse a file before a pointless round trip, and both are re-checked on the server, which is where the enforcement actually lives.

An EMPTY accepted-types list means you declared no restriction, so every type is accepted. That is what the server does too (it adds a `mimetypes:` rule only when the list is non-empty), and it matches HTML's own `accept=""`. To refuse attachments altogether, declare no attachment endpoint rather than an empty list. Both editors answered this the same way from 2026-08-19; before that the rich editor refused every file on an empty list while the markdown editor and the server accepted them all, so the same wire produced opposite behaviour in the two editors.

Your endpoint validates through the field and stores the file wherever you like:

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

public function attach(Request $request)
{
    $file = RichEditor::make('body')
        ->fileAttachmentsUsing('/projects/1/rich/attachments')
        ->validateFileAttachment($request);

    $path = $file->store('attachments', 'public');

    return response()->json(['url' => Storage::disk('public')->url($path)]);
}
```

The editor inserts the attachment at the cursor using the URL you returned, with its alt text set to the uploaded file's own name; the browser already knows what the reader picked, so there is nothing beyond the URL for your endpoint to send back.

Attachments follow the endpoint: declaring `fileAttachmentsUsing()` turns them on, and omitting it leaves them off, which is what makes an editor with no attach button a legal, smaller thing to ship rather than a bug. `fileAttachmentsUsing()` accepts a second argument for the HTTP method, `post` by default. `fileAttachments(false)` turns attachments off explicitly even when an endpoint is declared.

That URL has to outlive the form, exactly as a markdown attachment's does: it lives inside the stored HTML and resolves wherever that HTML is later displayed, so an attachment is stored the moment it uploads rather than when the form is submitted, and abandoning a draft leaves the file behind. Sweeping unreferenced attachments is your application's decision, and worth making deliberately.

## Filling from a record

`Form::fill()` seeds the editor from a record like any other text field:

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Form;

Form::make('/projects/1')
    ->method('put')
    ->schema([RichEditor::make('body')->label('Body')])
    ->fill(['body' => '<h2>Release notes</h2><p>Shipped <strong>rich text</strong>.</p>'])
```

## Validation

The field carries no validation rules on the wire. Validate the HTML in your `FormRequest` as you would any string:

```php
public function rules(): array
{
    return [
        'body' => ['nullable', 'string', 'max:10000'],
    ];
}
```

Worth knowing what that limit actually bounds: it is the length of the stored HTML, tags included. Filament v5's own `maxLength()`, which Oriel does not offer (see below), parses the state and measures its plain text instead, so the same number is a stricter limit there than a `max:` rule is here.

## Security

The editor stores exactly what a reader typed, verbatim. That is deliberate rather than an oversight: sanitizing HTML on the way in is lossy and irreversible, it would corrupt a document that legitimately quotes markup (a blog post about HTML, say), and it would put the one safety decision in the exact place a future migration or import could most easily bypass it. So the column is assumed to hold whatever a reader, possibly a hostile one, could type, and safety is owed entirely at render time.

**Never echo the stored value yourself.** Printing it directly, in a Blade view or anywhere else, outputs whatever HTML is in the column, a `<script>` tag included if that is what got stored. Always render it through `->html()` on a `TextEntry` or a `TextColumn`, which routes the value through `Oriel\Oriel\RichContent\RichContentRenderer`, the one place in Oriel where stored markup becomes markup on a page:

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('body')->html()
```

See [Infolists](../17-infolists.md#displaying-rich-content) and [Columns](../10-tables/02-columns.md#displaying-rich-content) for the full `html()` contract; what matters here is what it protects against.

Two independent belts stand between the stored string and the page:

1. **An allow-list sanitizer.** Every element the toolbar above can actually produce (headings, formatting marks, lists, quotes, tables) is on a vetted safe-element list that carries no `script`, no `iframe`, and no `on*` handler at all. Link `href`s are limited to `http`, `https`, and `mailto`; image and other media `src`s to `http` and `https`; and every link gets `rel="noopener noreferrer"` forced onto it, since the rendered content sits inside your own page. This is the belt that stops execution: a `<script>` block, an `onclick`, a `javascript:` link, all come out either dropped or reduced to inert text.
2. **A class filter.** Alignment is the one tool in the toolbar whose output would otherwise fall outside that allow-list: `text-align` is a `style` property, and `style` carries no elements on it at all. Rather than opening `style` up, which is what Filament v5 does, and which its own documentation marks as an accepted risk since the sanitizer cannot parse CSS and something like `position: fixed` survives, Oriel's editor emits a `class` instead. A second sanitizer filters that attribute down to exactly four literal tokens: `oriel-align-start`, `oriel-align-center`, `oriel-align-end`, and `oriel-align-justify`. This is the belt that stops a reader reaching your host page's own compiled utility classes: something like `fixed inset-0 z-50 bg-red-500` executes nothing, so the allow-list has no objection to it, and yet it paints a full-screen overlay out of classes the sanitizer never wrote. The class filter is what closes that door; the allow-list does not.

Neither belt is load-bearing on its own, and neither is configurable. This configuration *is* the security boundary, so the only thing a setter could do to it is weaken it, which is the same reasoning MarkdownEditor already refuses `commonMarkOptions()` on.

Blank content renders as blank rather than as an empty tag, so an untouched editor produces no stray markup at all.

### An image with no alt text is your page's problem to solve

The belts above decide what markup may appear. They do not, and cannot, decide whether that markup is accessible. An `<img>` is a safe element, so an `<img src="/a.png">` carrying no `alt` passes both belts untouched and renders on your page as written, where it is a real, reachable axe `image-alt` violation on any page displaying that record.

Attachments inserted through this editor are never the cause: the attach flow sets the alt to the uploaded file's own name, so nothing that flow inserts lands unnamed. The gap is content that did not come from the flow, which means a hand-written `<img>` typed by a reader with access to the underlying HTML, a document imported from elsewhere, or a row written before this field existed. Filament v5 has the same gap for the same reason, its own attach action giving alt a length limit and no requirement.

The renderer deliberately does not repair it, and both repairs are worse than the gap. Forcing `alt=""` marks the image decorative, which is a claim about the author's intent that Oriel is in no position to make, and it is a lie precisely when the image carries the meaning. Dropping the element instead destroys content the record legitimately holds, on a display path whose entire contract is that it shows what was stored.

So the remedy belongs to the application, and there are three honest ones. Constrain who may write raw HTML into the column in the first place, which is the real boundary. Audit stored values on the way in, at import or migration time, where a human can supply the missing text. Or, if the content is genuinely untrusted and unfixable, render it somewhere its accessibility is scoped and stated rather than in the middle of an otherwise conforming page. Whichever you pick, pick it deliberately: a page displaying rich content is only as accessible as the content it was given.

## What Filament v5 has that this does not

- **`json()`.** v5's opt-in ProseMirror-document storage mode. Oriel does not offer it: taking it would make the field compound (a nested document tree does not fit a single string of form state), it would put a document model in front of your `FormRequest`, and it would need a PHP-side document model this field exists specifically without.
- **`linkProtocols()`.** v5 lets you widen the schemes a link may carry, and ships `ftp`, `tel`, `sms`, `cid`, and `xmpp` among its own defaults. Here the scheme allow-list is itself the security boundary and it lives in the renderer, so the only interesting thing a setter could do is widen it, which is refused for the same reason MarkdownEditor refuses `commonMarkOptions()`.
- **`length()`, `minLength()`, `maxLength()`.** Oriel fields carry no validation rules on the wire at all; see [Validation](#validation) above for the plain-text-versus-HTML character count difference worth knowing about instead.
- **`customBlocks()`, `mergeTags()`, `mentions()`, `plugins()`, `tools()`, `floatingToolbars()`, `activePanel()`, `textColors()`, `customTextColors()`, `resizableImages()`, `runCommands()`, `uploadingFileMessage()`, and `preventFileAttachmentPathTampering()`.** Filed rather than built, because each needs machinery this field does not carry; the largest of them rests on nine separate framework primitives in v5.
- **The dropdown toolbar group.** Not reproduced, because v5's own version of it is not fully keyboard accessible: it renders as a menu whose items are all removed from the tab order with no arrow key to move between them, promising a keyboard model that is not actually there. Reproducing the group would mean reproducing that gap too.
