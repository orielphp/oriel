# Markdown editor

A markdown editor collects prose as markdown and stores it as a plain string. It renders a text editing surface with a formatting toolbar, and can show a preview that your application renders and sanitizes on the server.

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->label('Description')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

The value is a markdown string. Nothing converts it on the way in or on the way out, so the column stores exactly what the writer typed, and any renderer that later displays that text is free to render it however it likes.

## Installing the editor

The editing surface is [EasyMDE](https://github.com/Ionaru/easy-markdown-editor), which the renderer declares as an optional peer dependency. Install it in the application that renders a markdown field:

```bash
npm install easymde
```

Import its stylesheet beside Oriel's, so the editor picks up the theme tokens:

```css
@import 'easymde/dist/easymde.min.css';
@import '@oriel/vue3/oriel.css';
```

An application with no markdown field installs neither. The renderer loads the library through a dynamic import, so it lands in its own bundle chunk and is fetched only when a markdown field is actually rendered.

## Setting a placeholder and a height

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->label('Description')
    ->placeholder('Markdown is supported.')
    ->minHeight('20rem')
    ->maxHeight('40rem')
```

`minHeight()` defaults to `11.25rem`. `maxHeight()` is unset by default, which lets the editor grow with its content; setting it makes the editor scroll instead.

## Choosing the toolbar buttons

`toolbarButtons()` takes a list of groups, and each group renders with a separator beside it:

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->toolbarButtons([
        ['bold', 'italic', 'link'],
        ['heading', 'blockquote', 'codeBlock'],
    ])
```

The available buttons are `bold`, `italic`, `strike`, `link`, `heading`, `blockquote`, `codeBlock`, `bulletList`, `orderedList`, `table`, `attachFiles`, `undo` and `redo`. Naming anything else throws, so a typo surfaces while you are writing the schema rather than as a control that quietly never appears.

Leaving `toolbarButtons()` alone gives you every button except `attachFiles`, which appears once attachments are configured.

To adjust the default set rather than replace it:

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->disableToolbarButtons(['table', 'undo', 'redo'])
```

`disableAllToolbarButtons()` removes the toolbar entirely, and `enableToolbarButtons()` puts named buttons back.

The toolbar is a single stop in the tab order. Once focus is inside it, the arrow keys move between buttons and Home and End jump to either end, so reaching the editing surface from the label is one Tab rather than one per button.

## Adding a preview

A preview needs an endpoint of yours to render markdown into HTML. Point the field at it:

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->previewUsing(route('projects.markdown.preview', absolute: false))
```

Without `previewUsing()` the field has no preview control at all, which is a reasonable way to ship a smaller editor.

Your endpoint hands the request to the field and returns what comes back:

```php
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

public function preview(Request $request)
{
    return response()->json([
        'html' => MarkdownEditor::make('description')
            ->previewUsing(route('projects.markdown.preview', absolute: false))
            ->renderPreview($request),
    ]);
}
```

`renderPreview()` reads the markdown from the request, converts it, and sanitizes the result. It is the only supported way to turn a reader's markdown into HTML, and it is deliberately the only one: the safety lives inside it rather than in your controller, so there is nothing for an application to forget.

### What the preview is safe against

Markdown a reader typed is untrusted input the moment it becomes HTML, so the conversion wears two independent layers.

The parser escapes raw HTML rather than passing it through, so a `<script>` block in the source renders as visible text. It also refuses unsafe link protocols, so a `javascript:` or `data:` URL loses its `href` while the link text survives. Both of those are non-default settings in CommonMark, which ships permissively to follow the spec.

The rendered HTML then goes through an allow-list sanitizer, which drops any element or attribute nobody listed. Links are limited to `http`, `https` and `mailto`, images to `http` and `https`, and every rendered link carries `rel="noopener noreferrer"`.

Neither layer is load-bearing on its own. That is the point: weakening one does not open the door.

The editor's own client-side preview is switched off, so markdown never becomes HTML in the browser. Every preview is a round trip to your endpoint.

## Accepting attachments

Attachments need an endpoint of yours too. It receives a file and answers with a URL:

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

MarkdownEditor::make('description')
    ->fileAttachmentsUsing(route('projects.markdown.attach', absolute: false))
    ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg'])
    ->fileAttachmentsMaxSize(2048)
```

`fileAttachmentsMaxSize()` is in kilobytes. Both constraints narrow the file picker and refuse a file in the browser before a pointless round trip, and both are re-checked on the server, which is where the enforcement actually is. Either may be a closure; one that resolves to the wrong type (a string for the list of types, a numeric string for the size) throws instead of dropping its rule.

An EMPTY accepted-types list means you declared no restriction, so every type is accepted. That is what the server does too (it adds a `mimetypes:` rule only when the list is non-empty), and it matches HTML's own `accept=""`. To refuse attachments altogether, declare no attachment endpoint rather than an empty list. Both editors answered this the same way from 2026-08-19; before that the rich editor refused every file on an empty list while the markdown editor and the server accepted them all, so the same wire produced opposite behaviour in the two editors.

Your endpoint validates through the field and stores the file wherever you like:

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

public function attach(Request $request)
{
    $file = MarkdownEditor::make('description')
        ->fileAttachmentsUsing(route('projects.markdown.attach', absolute: false))
        ->validateFileAttachment($request);

    $path = $file->store('attachments', 'public');

    return response()->json(['url' => Storage::disk('public')->url($path)]);
}
```

The editor inserts `![name](url)` at the cursor using the URL you returned.

That URL has to outlive the form, because it lives inside the stored text and resolves wherever that text is later displayed. So an attachment is stored the moment it is uploaded rather than when the form is submitted, and abandoning a draft leaves the file behind. Sweeping unreferenced attachments is your application's decision, and worth making deliberately.

Attachments follow the endpoint: declaring one turns them on, and omitting it leaves them off. `fileAttachments(false)` turns them off explicitly even when an endpoint is declared.

## Filling from a record

`Form::fill()` seeds the editor from a record like any other text field:

```php
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Form;

Form::make('/projects/1')
    ->method('put')
    ->schema([MarkdownEditor::make('description')->label('Description')])
    ->fill(['description' => "# Release notes\n\nShipped **markdown**."])
```

In an application you would pass the record's own attributes, such as `$project->only(['description'])`.

## Validation

The field carries no validation rules on the wire. Validate the markdown in your `FormRequest` as you would any string:

```php
public function rules(): array
{
    return [
        'description' => ['nullable', 'string', 'max:10000'],
    ];
}
```

## Generating fake content

You can generate Markdown in database factories using Faker's `orielMarkdown()` method. Build the content by chaining methods, then store it with `toString()`:

```php
$content = fake()->orielMarkdown()
    ->heading()
    ->paragraphs(3)
    ->bulletList()
    ->toString();
```

You can generate a complete article using `article()`. An article starts with an introductory paragraph followed by sections with level-two headings, and the `depth` argument recursively adds nested sections at the next heading level, up to level six:

```php
$content = fake()->orielMarkdown()->article(depth: 2)->toString();
```

You can generate the following block content: `heading()`, `paragraphs()`, `bulletList()`, `orderedList()`, `blockquote()`, `codeBlock()`, `horizontalRule()`, `hardBreak()`, `table()`, and `image()`.

`paragraphs()` can generate links and the `bold`, `italic`, `strike`, and inline `code` marks:

```php
$content = fake()->orielMarkdown()
    ->paragraphs(count: 3, links: true, bold: true, italic: true)
    ->toString();
```

Every concept `MarkdownFaker` generates is plain CommonMark or GitHub-flavoured Markdown, so nothing here is refused: everything Filament v5's own `filamentMarkdown()` offers is portable as-is.

### Rendering the generated content

`toString()` is the raw Markdown the field itself would store; `toRenderedHtml()` renders it through `MarkdownRenderer`, the same door a preview endpoint uses, parser escaping and the sanitizer belt both included:

```php
$rendered = fake()->orielMarkdown()->paragraphs(2)->toRenderedHtml();
```

All random values come from the same Faker generator, so seeded Faker output remains reproducible. `MarkdownFaker` is macroable, so an application can register its own fluent methods too.

### Hostile mode

By default the faker generates only well-formed content, so it never reaches the belt on its own. `hostile()` mixes markdown's own hostile shapes into the generated value instead: a raw HTML block, raw inline HTML, and a `javascript:` link and image target, so a test asserting the belt actually strips something has real hostile content to assert against:

```php
$faker = fake()->orielMarkdown()->hostile()->paragraphs(1);

// Carries the raw HTML and javascript: targets, unrendered.
$stored = $faker->toString();

// The parser escaped the HTML and dropped the unsafe links.
$rendered = $faker->toRenderedHtml();
```

This is a deliberate divergence from Filament v5, whose faker has no hostile mode and never renders its own output at all.
