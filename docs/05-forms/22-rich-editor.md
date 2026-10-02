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
npm install @tiptap/core @tiptap/pm @tiptap/starter-kit @tiptap/extension-subscript @tiptap/extension-superscript @tiptap/extension-text-align @tiptap/extension-image @tiptap/extension-table @tiptap/extension-highlight @tiptap/extension-details
```

`@tiptap/suggestion` joins that list for a field that declares merge tags. All of them are one family at one version, so install them together and keep them on the same release: `@tiptap/extension-details` names `@tiptap/extension-text-style` as a peer of its own, which npm installs for you although nothing here imports it. Without them the field mounts and renders its toolbar, and the editing surface stays empty because the dynamic import fails. This mirrors how the [markdown editor](21-markdown-editor.md) treats EasyMDE.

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

The full vocabulary a toolbar may draw from is `RichEditor::BUTTONS`: `bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `textColor`, `h1`, `h2`, `h3`, `paragraph`, `h4`, `h5`, `h6`, `alignStart`, `alignCenter`, `alignEnd`, `alignJustify`, `blockquote`, `codeBlock`, `bulletList`, `orderedList`, `horizontalRule`, `highlight`, `small`, `lead`, `table`, `attachFiles`, `mergeTags`, `grid`, `gridDelete`, `details`, `clearFormatting`, `undo`, and `redo`. Naming anything else throws, and the message quotes both the name and the whole vocabulary, so a typo surfaces while you are writing the schema. Filament v5 handles the same mistake differently: it logs a console error and silently drops the unknown button, leaving the reader with a toolbar that is quietly missing a control. Oriel refuses instead of shipping that.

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

## Headings, marks and blocks beyond the default toolbar

None of these are in Filament v5's default toolbar, and none are in this one; name them in `toolbarButtons()` to get them.

- **`h4`, `h5` and `h6`** join `h1`, `h2` and `h3`. The editor reads and writes all six levels, so a document with a level-five heading is never flattened by an edit, whichever tools the toolbar carries.
- **`highlight`** and **`small`** are marks, stored as `<mark>` and `<small>`.
- **`lead`** wraps paragraphs in an introduction block, stored as `<div class="oriel-lead">`. Filament v5 stores `class="lead"`; the `oriel-` prefix keeps a stored token from colliding with a class your own page already styles, the same reason the alignment classes carry it.
- **`details`** wraps the selection in a collapsible block, stored as a native `<details>` with a `<summary>` and a `<div data-type="detailsContent">`. Pressed inside one, it takes the block off again.
- **`grid`** opens a panel that inserts a column layout: two to five equal columns, or two columns of different widths (one to three, three to one and so on), and the breakpoint from which they sit side by side. **`gridDelete`** removes the layout the caret is in, and says it has nothing to act on, while staying focusable, when the caret is outside one. A grid is stored as `<div class="oriel-grid" data-cols="3" data-from-breakpoint="md">` holding `<div class="oriel-grid-col" data-col-span="1">` children, and the stylesheet draws it; the column count and each span are numbers from one to twelve. Below the breakpoint the columns stack, and `default` keeps them side by side at every width.

The stored shapes are plain attributes rather than the styles Filament v5 writes beside them, because the display door allows no layout style at all (see [Security](#security)).

## Text colours

The `textColor` tool opens a panel of swatches. By default the palette is Filament v5's: its twenty-six Tailwind colours, the 600 shade in light mode and the 400 shade in dark mode. Declare your own with `textColors()`, in either of v5's two forms:

```php
use Oriel\Oriel\RichContent\TextColor;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->toolbarButtons([['bold', 'italic', 'textColor']])
    ->textColors([
        'brand' => TextColor::make('Brand', '#0ea5e9'),
        'warning' => TextColor::make('Warning', '#f59e0b', darkColor: '#fbbf24'),
        ...TextColor::getDefaults(),
    ])
```

A `TextColor` is keyed by the name the editor stores in `data-color`. A plain colour can be keyed to its label instead, `['#ef4444' => 'Red']`, and the colour is then its own stored name. `customTextColors()` adds a colour picker beside the swatches, and a picked colour is stored as its own value.

A colour is a hex (`#0ea5e9`, with or without alpha), a keyword, or `rgb`, `hsl`, `hwb`, `lab`, `lch`, `oklab`, `oklch` or `color` with numeric arguments. Anything else is refused when the palette is declared, because the display door would drop it: v5 accepts any string and writes it into a style, where Oriel's belt keeps only what a custom property can safely hold.

What is stored is `<span class="oriel-color" data-color="brand" style="--color: #0ea5e9; --dark-color: #0ea5e9">`. The name is what matters: where the content is displayed, the style is written again from the name, so editing the palette restyles content written before the edit, and a style a reader added by hand is removed rather than filtered. Pass the same palette to `html()` on an entry or a column, or to the renderer, for the colours to match your editor; without one, v5's defaults apply, and a name that is itself a colour paints as itself:

```php
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\RichContent\TextColor;

public function render(Project $project): string
{
    return (new RichContentRenderer)
        ->textColors(['brand' => TextColor::make('Brand', '#0ea5e9')])
        ->render($project->body);
}
```

Dark mode follows your page's `dark` class, as the rest of the renderer does. A mail or a PDF has no dark mode, so it gets the light shade.

## Images: resizing and alt text

`resizableImages()` puts drag handles on the selected image and a width field in a panel above the editing surface, the keyboard alternative to dragging. A resize is stored as `width` and `height` attributes, plain numbers, never a style: a drag that commits a fraction is rounded, and a value that is not a plain positive number up to 10,000 is dropped when the content is displayed, so no stored document can paint an image across the page.

`editableImageAlt()` adds an alt text field to the same panel for the selected image, up to the 1,000 characters v5 allows. v5 offers alt editing through its attach tool with no switch; here it is opt in, because the panel's labels would otherwise travel with every editor that can attach, which would change the wire of every editor already shipped. An attachment's alt text is still its file's name when it is inserted, and an alt a reader clears is stored as `alt=""`, which marks the image decorative: the field is the reader's decision to make.

## Keeping the toolbar in view

`stickyToolbar()` holds the toolbar at the top of the scroll viewport while a long document scrolls beneath it, which needs every ancestor to leave overflow visible. A contained [Section](../04-components/02-section.md)'s card clips it and the toolbar would scroll away with the page, so put the editor in a section with `contained(false)`, or outside one, and `stickyPanels()` does the same for the panels beneath it (merge tags, colours, columns, images). Each is independent, and both sit under the toolbar when both are on. v5's panels sit beside the content in a wide container; here they dock above the surface at every width, so what stays in view is that dock. `stickyOffset()` takes the distance from the top for a page with its own fixed header: a length such as `'4rem'` or `'64px'`, or a bare custom property such as `'var(--topbar-height)'`. Anything else is refused, because the value reaches a style. v5 measures a panel's topbar or modal header on its own; here you name it.

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->stickyToolbar()
    ->stickyPanels()
    ->stickyOffset('4rem')
```

## Reading the content as plain text

For a mail's text part, a notification or a search index, `toText()` on the renderer answers the content as plain text, with merge tags resolved, read from what the belts left, so nothing hostile reaches it:

```php
use Oriel\Oriel\RichContent\RichContentRenderer;

public function textPart(Project $project): string
{
    return (new RichContentRenderer)->mergeTags(['name' => $project->name])->toText($project->body);
}
```

Blocks are separated by a blank line, a list is one block with an item per line, a table is one block with a row per line and a tab between cells, and a hard break is a newline. It reads the same 20,000 bytes the display door reads.

## Wording the upload line

`uploadingFileMessage()` words the line shown while an attachment uploads, v5's name. Left unset, the language file's line is used.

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

`fileAttachmentsMaxSize()` is in kilobytes. Both constraints narrow the file picker in the browser and refuse a file before a pointless round trip, and both are re-checked on the server, which is where the enforcement actually lives. Either may be a closure; one that resolves to the wrong type (a string for the list of types, a numeric string for the size) throws instead of dropping its rule.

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

### Keeping attachments private

By default an attachment's URL is public and permanent, which is right for a public disk and wrong for a private one: a private file has no permanent URL, only temporary signed ones, and a temporary URL baked into stored HTML is dead within the hour.

Declare the storage on the field and let it save the file. `fileAttachmentsVisibility('private')` makes the field store an encrypted id on the image beside its URL, and every time the content is displayed through `html()` or loaded back into the editor, that id is turned into a fresh temporary URL:

```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->fileAttachmentsUsing('/projects/1/rich/attachments')
    ->fileAttachmentsDisk('s3')
    ->fileAttachmentsDirectory('rich-attachments')
    ->fileAttachmentsVisibility('private')
```

Your endpoint hands the file to the field, which validates it against the declared types and size, stores it (named by its content, with the type its content was detected as) and answers the JSON the editor expects, a URL to show now and the id to keep:

```php
use Illuminate\Http\Request;

public function attach(Request $request)
{
    $editor = ProjectResource::bodyEditor();

    return response()->json($editor->saveUploadedFileAttachment($editor->validateFileAttachment($request)));
}
```

The disk must be able to sign temporary URLs: S3 and its relatives can, and so can Laravel's `local` disk with `'serve' => true`, which is its default. As in Filament v5, a public attachment on the `local` disk is moved to the `public` disk, since `local` is private.

The id is ciphertext under your application key, so it cannot be forged: an image whose id your application did not issue is never signed, and keeps whatever URL it was stored with. A reader can copy an id out of content they can already see and paste it into a record others can read, and those readers then see the file: the id names a file, not a record, a field or a reader, and it does not expire. If that matters, store attachments under a directory per record and check the record in `getFileAttachmentUrlUsing()`, as below. Rotating your application key without listing the old one in `APP_PREVIOUS_KEYS` makes stored ids unreadable, and their images stop loading.

To deliver the file some other way (through a CDN, or after a check of your own), pass `getFileAttachmentUrlUsing()` to the field and to the entry that displays it. It receives the verified path and the record, and a null answer removes the image's URL:

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('body')
    ->html()
    ->getFileAttachmentUrlUsing(fn (string $file, $record): ?string => str_starts_with($file, "rich-attachments/{$record->getKey()}/") ? "https://cdn.example.com/{$file}" : null)
```

Anything that reads the stored HTML without going through `html()` or the editor sees the URL the image was saved with, expired for a private one.

## Merge tags

Merge tags are placeholders a reader places in the content, like `{{ name }}`, that are replaced with real values where the content is displayed. Declare the tags on the editor, as a list or with labels:

<!-- oriel:parity nodes/rich-editor-merge-tags.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

RichEditor::make('body')
    ->label('Body')
    ->mergeTags(['name' => 'Full name', 'today' => "Today's date"])
    ->activePanel('mergeTags')
```

A reader inserts one three ways: the toolbar's merge tags button opens a panel listing them, where a click or a drag inserts one at the caret; typing `{{` after a space opens a list that filters as they type and inserts with Enter; and backspacing into a tag turns it back into `{{`. `activePanel('mergeTags')` opens the panel on arrival, and `noMergeTagSearchResultsMessage()` words the empty list. The toolbar gains the button by itself once tags are declared; a toolbar you declare yourself can place `mergeTags` anywhere.

The label is only for the editor. What is stored is an empty `<span data-type="mergeTag" data-id="name"></span>`, exactly as Filament v5 stores it, so relabelling a tag changes nothing already written. An id made only of digits cannot be declared, as in v5, because PHP turns the key `'123'` into an integer.

Supply the values where the content is displayed. On an entry or a column, `mergeTags()` beside `html()` takes the values, or a closure receiving the record:

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('body')
    ->html()
    ->mergeTags(fn ($record): array => [
        'name' => $record->name,
        'today' => fn (): string => now()->toFormattedDateString(),
    ])
```

A value that is a closure runs once, and only if its tag appears, and a map given as a closure runs only when the content carries a tag. A string or number is shown as text, escaped, and a boolean as PHP casts it. A value implementing `Htmlable` is shown as markup. A tag the content carries and the map does not declare shows as nothing; with no map at all, tags are left as they are. A value of any other type is reported to your exception handler and shows as nothing, so a tag a reader placed can never take the page down.

For content you render yourself, in a mail or a PDF, the renderer takes the same map:

```php
use Oriel\Oriel\RichContent\RichContentRenderer;

public function render(Project $project): string
{
    return (new RichContentRenderer)->mergeTags(['name' => $project->name])->render($project->body);
}
```

**Every value passes the sanitizer.** Tags are resolved before the two belts under [Security](#security) run, so an `Htmlable` value is held to the same allow-list as the stored content: a link survives, a script does not, and a class outside the allowed tokens is removed.

**A reader can place any tag, not only the ones the editor offered.** The vocabulary is a convenience, never a boundary: whoever writes the content can reference every key in the map you display it with. So a map must hold only values that the people who can write the content and see its rendering may read.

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

Two independent belts, and a filter on the attributes the tail tools write, stand between the stored string and the page:

1. **An allow-list sanitizer.** Every element the toolbar above can actually produce (headings, formatting marks, lists, quotes, tables) is on a vetted safe-element list that carries no `script`, no `iframe`, and no `on*` handler at all. Link `href`s are limited to `http`, `https`, and `mailto`; image and other media `src`s to `http` and `https`; and every link gets `rel="noopener noreferrer"` forced onto it, since the rendered content sits inside your own page. This is the belt that stops execution: a `<script>` block, an `onclick`, a `javascript:` link, all come out either dropped or reduced to inert text.
2. **A class filter.** Alignment is the one tool in the toolbar whose output would otherwise fall outside that allow-list: `text-align` is a `style` property, and `style` carries no elements on it at all. Rather than opening `style` up, which is what Filament v5 does, and which its own documentation marks as an accepted risk since the sanitizer cannot parse CSS and something like `position: fixed` survives, Oriel's editor emits a `class` instead. A second sanitizer filters that attribute down to exactly four literal tokens: `oriel-align-start`, `oriel-align-center`, `oriel-align-end`, and `oriel-align-justify`. This is the belt that stops a reader reaching your host page's own compiled utility classes: something like `fixed inset-0 z-50 bg-red-500` executes nothing, so the allow-list has no objection to it, and yet it paints a full-screen overlay out of classes the sanitizer never wrote. The class filter is what closes that door; the allow-list does not.

3. **An attribute filter.** The tail's tools write attributes the stylesheet or the browser acts on, so each is allowed on one element and filtered to the shape the editor emits. A colour span's `style` is exactly two custom properties, `--color` and `--dark-color`, each a colour as described under [Text colours](#text-colours), with at most the one trailing semicolon Tiptap writes, and no other element may carry a `style` at all. `data-color` is a name or a colour. A grid's `data-cols` and a column's `data-col-span` are one to twelve, its `data-from-breakpoint` one of `default`, `sm`, `md`, `lg`, `xl` and `2xl`, and `data-type` is exactly `detailsContent` on a `div`. An image's `width` and `height` are plain positive numbers up to 10,000, where Symfony's own list takes any string, and its `alt` is cut to 1,000 characters. The allow-list also drops `plaintext`, `xmp`, `listing`, `template` and `marquee`, which the toolbar cannot produce and which change how the rest of a document parses or moves: `plaintext` never closes, so a mail or a page rendered on the server lost everything after it. The class filter gained four tokens beside the alignment ones, `oriel-lead`, `oriel-color`, `oriel-grid` and `oriel-grid-col`, each kept only on the element the editor writes it to. The attribute filter is also a separate belt in the sense the mutation check measured: removing it fails only its own tests.

None of the belts is load-bearing on its own, and none is configurable. This configuration *is* the security boundary, so the only thing a setter could do to it is weaken it, which is the same reasoning MarkdownEditor already refuses `commonMarkOptions()` on.

A document Filament v5 wrote keeps its look on display. v5 stores `class="lead"` on a `div`, `class="color"` on a colour span, and `class="grid-layout"` and `class="grid-layout-col"` on a grid and its columns, and the class filter reads each of those four names as the Oriel token that does the same job (`oriel-lead`, `oriel-color`, `oriel-grid`, `oriel-grid-col`) on the same element the Oriel token is allowed on. A v5 colour span is resolved through the palette like an Oriel one, so its `data-color` is looked up in `textColors()` (or the defaults) and the style v5 stored beside it is replaced, which means a custom v5 palette name needs the same `textColors()` entry to paint. The mapping happens when the markup is rendered. The stored string is not rewritten, so the old class names stay in your column until a reader edits the document in the rich editor, which reads the same four names when it opens it and writes only Oriel's classes from the first edit on. An editor that is opened and saved without an edit sends the stored string back unchanged, and the display still reads it. Any other class, including a near name such as `color-red` or `leader`, is dropped as before, and a host utility written beside an alias is dropped with it.

Blank content renders as blank rather than as an empty tag, so an untouched editor produces no stray markup at all.

The renderer reads the first 20,000 bytes of the stored HTML, as Filament v5's does, and cuts at a character boundary; a longer document displays its opening part. The limit is what keeps a hostile document from costing the server a slow parse, and it covers merge tag values too, which are resolved within it: once the resolved tags have filled the limit, the tags after them are dropped rather than copied, so a large value costs one copy of memory and not one per tag.

### An image with no alt text is your page's problem to solve

The belts above decide what markup may appear. They do not, and cannot, decide whether that markup is accessible. An `<img>` is a safe element, so an `<img src="/a.png">` carrying no `alt` passes both belts untouched and renders on your page as written, where it is a real, reachable axe `image-alt` violation on any page displaying that record.

Attachments inserted through this editor are never the cause: the attach flow sets the alt to the uploaded file's own name, so nothing that flow inserts lands unnamed. The gap is content that did not come from the flow, which means a hand-written `<img>` typed by a reader with access to the underlying HTML, a document imported from elsewhere, or a row written before this field existed. Filament v5 has the same gap for the same reason, its own attach action giving alt a length limit and no requirement.

The renderer deliberately does not repair it, and both repairs are worse than the gap. Forcing `alt=""` marks the image decorative, which is a claim about the author's intent that Oriel is in no position to make, and it is a lie precisely when the image carries the meaning. Dropping the element instead destroys content the record legitimately holds, on a display path whose entire contract is that it shows what was stored.

So the remedy belongs to the application, and there are three honest ones. Constrain who may write raw HTML into the column in the first place, which is the real boundary. Audit stored values on the way in, at import or migration time, where a human can supply the missing text. Or, if the content is genuinely untrusted and unfixable, render it somewhere its accessibility is scoped and stated rather than in the middle of an otherwise conforming page. Whichever you pick, pick it deliberately: a page displaying rich content is only as accessible as the content it was given.

## Generating fake content

You can generate rich content in database factories using Faker's `orielRichContent()` method. Build the document by chaining methods, then store it as HTML with `toHtml()`:

```php
$content = fake()->orielRichContent()
    ->heading()
    ->paragraphs(3)
    ->bulletList()
    ->toHtml();
```

You can generate a complete article using `article()`. An article starts with a lead introduction followed by sections with level-two headings, and the `depth` argument recursively adds nested sections at the next heading level:

```php
$content = fake()->orielRichContent()->article(depth: 2)->toHtml();
```

`heading()` takes a level from 1 to 6, the levels the editor is configured for, so an article can nest as deep as its `depth` of five.

You can generate the following block content: `heading()`, `paragraphs()`, `lead()`, `bulletList()`, `orderedList()`, `blockquote()`, `codeBlock()`, `horizontalRule()`, `table()`, `grid()` for a column layout, `details()` for a collapsible block, `image()` for an image with a URL (give it `displayWidth` and `displayHeight` for a resized one), and `fileAttachment()` for an existing attachment's disk, path and visibility.

`paragraphs()` can generate links and the `bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `small` and `highlight` marks, every one the toolbar carries:

```php
$content = fake()->orielRichContent()
    ->paragraphs(count: 3, links: true, bold: true, italic: true)
    ->toHtml();
```

`textAlignment()` applies one of the four alignment classes to a random heading or paragraph, `hardBreak()` inserts a line break into one, and `textColor()` colours a few words of the last paragraph with a name drawn from the field's own palette, or v5's defaults. `toText()` answers the generated content as plain text, through the same door as the rendered HTML.

`fileAttachment()` takes the disk, path and visibility of a file your application already stored, and encodes the same `data-id` `saveUploadedFileAttachment()` would have written, so the generated image re-signs and renders exactly as a real upload's does:

```php
$content = fake()->orielRichContent()
    ->fileAttachment(disk: 'public', path: 'attachments/cover.png', visibility: 'private')
    ->toHtml();
```

### Using a field's own merge tags

Passing the field to `orielRichContent()` lets `mergeTag()` and `mergeTags()` draw from the vocabulary it declares, instead of a tag id you supply yourself:

```php
use Illuminate\Database\Eloquent\Factories\Factory;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

class ProjectFactory extends Factory
{
    public function definition(): array
    {
        $field = RichEditor::make('body')->mergeTags(['name' => 'Full name']);

        return [
            'body' => fake()->orielRichContent($field)->article()->mergeTag()->toHtml(),
        ];
    }
}
```

Without a field, or with one that declares no tags, `mergeTag()` throws rather than insert a tag id nothing can resolve.

### Rendering the generated content

`toHtml()` is the unsanitized value the field itself would store; `toRenderedHtml()` renders it the way a `TextEntry` or `TextColumn` displays it, through `RichContentRenderer`, both belts under [Security](#security) included. Pass a configured renderer, mergeTag values included, with `renderUsing()`:

```php
use Oriel\Oriel\RichContent\RichContentRenderer;

$faker = fake()->orielRichContent()->mergeTag('name');
$rendered = $faker->renderUsing((new RichContentRenderer)->mergeTags(['name' => 'Ada']))->toRenderedHtml();
```

All random values, including which alignment, which words, and which merge tag, come from the same Faker generator, so seeded Faker output remains reproducible. `RichContentFaker` is macroable, so an application can register its own fluent methods too.

### Hostile mode

By default the faker generates only well-formed content, exactly what Filament v5's faker generates, so it never reaches a belt under [Security](#security) on its own. `hostile()` mixes the whole belt-stripped catalogue into the generated value instead, a `<script>`, an `on*` handler, a `javascript:` link, a disallowed `style` or `class`, `srcset`, a `data:` or `javascript:` image, an `<iframe>`, an `<svg onload>`, a colour span with an injected declaration, a custom property carrying a `url()`, a page-sized image, a grid outside its twelve tracks, a scoped class on the wrong element, a stray `data-type` and the parser-mode elements among them, so a test asserting the belts actually strip something has real hostile content to assert against:

```php
$faker = fake()->orielRichContent()->hostile()->paragraphs(1);

// Carries the catalogue, unsanitized.
$stored = $faker->toHtml();

// The catalogue is gone.
$rendered = $faker->toRenderedHtml();
```

This is a deliberate divergence from Filament v5, whose faker has no hostile mode at all.

### What the faker refuses

Every `RichContentFaker` member built on a concept this editor does not have throws a `LogicException` naming what is missing, rather than silently generating markup the editor could never produce: `mention()` and `mentions()`, `customBlock()`, the raw `block()` and `inline()` node escape hatches (there is no document tree to splice a node into), and `toArray()` and `toValue()` (no JSON storage mode, see [above](#the-state-is-html-stored-verbatim)).

## What Filament v5 has that this does not

- **`json()`.** v5's opt-in ProseMirror-document storage mode. Oriel does not offer it: taking it would make the field compound (a nested document tree does not fit a single string of form state), it would put a document model in front of your `FormRequest`, and it would need a PHP-side document model this field exists specifically without.
- **`linkProtocols()`.** v5 lets you widen the schemes a link may carry, and ships `ftp`, `tel`, `sms`, `cid`, and `xmpp` among its own defaults. Here the scheme allow-list is itself the security boundary and it lives in the renderer, so the only interesting thing a setter could do is widen it, which is refused for the same reason MarkdownEditor refuses `commonMarkOptions()`.
- **`length()`, `minLength()`, `maxLength()`.** Oriel fields carry no validation rules on the wire at all; see [Validation](#validation) above for the plain-text-versus-HTML character count difference worth knowing about instead.
- **Custom blocks and their controls: `customBlocks()`, `customBlocksGrid()`, `minimalCustomBlockControls()` and `searchableCustomBlocks()`.** Refused. A custom block is a PHP class with its own views, rendered through a document round trip that an HTML-string state has no model for, and it rests on nine framework primitives Oriel does not own. No consumer asked for it. Each method throws naming that ground.
- **`mentions()`.** Refused. It needs a provider contract and two search endpoints Oriel does not expose, and no consumer asked for it.
- **`plugins()`, `tools()`, `floatingToolbars()` and `runCommands()`.** Refused. The plugin seam had custom blocks and mentions as its only consumers, so with both refused it would be dead code. The table toolbar stays docked, because a menu that appears on selection is invisible to axe, and `runCommands()` drives a live editor held by a server component, which Oriel does not keep between requests.
- **`preventFileAttachmentPathTampering()`, `saveUploadedFileAttachmentUsing()` and the two `...FromAnotherRecordUsing()` hooks.** Not carried: an attachment id cannot be forged, so there is no path to tamper with, the endpoint is your own route and `saveUploadedFileAttachment()` is the one call it makes, and an id names a file rather than a record, so content pasted between records needs no copy or lookup. v5's deprecated aliases of two of these are not carried either.
- **The dropdown toolbar group.** Not reproduced, because v5's own version of it is not fully keyboard accessible: it renders as a menu whose items are all removed from the tab order with no arrow key to move between them, promising a keyboard model that is not actually there. Reproducing the group would mean reproducing that gap too.
