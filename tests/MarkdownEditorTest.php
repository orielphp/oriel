<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Envelope;

/** The markdown editor, its server-rendered preview, and the trust statement that preview owes. */
function markdownProps(MarkdownEditor $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

/** The rendered preview as a DOM, so the hostile matrix can ask about elements rather than about strings. */
function renderedDom(string $html): DOMDocument
{
    $dom = new DOMDocument;
    // Wrapped so a fragment parses, and loaded quietly because hostile input is
    // expected to be malformed; the assertions are about what survived, not about
    // whether libxml liked it.
    @$dom->loadHTML('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return $dom;
}

// ---------------------------------------------------------------------------
// The field contract
// ---------------------------------------------------------------------------

it('serializes as a markdown-editor carrying only what was asked for', function () {
    $props = markdownProps(MarkdownEditor::make('description')->label('Description'));

    // Canonical form: the v5 default minHeight, the default toolbar and the
    // default post method are all absent, because the adapter holds them. The
    // chrome is the one thing that always travels, because it is localized on
    // the server and the toolbar's buttons are icon-only, so those strings ARE
    // their accessible names.
    expect(array_keys($props))->toBe(['name', 'label', 'translations'])
        ->and($props['name'])->toBe('description')
        ->and($props['label'])->toBe('Description');
});

it('ships an accessible name for every button its toolbar actually carries, and no others', function () {
    $translations = markdownProps(MarkdownEditor::make('body')->toolbarButtons([['bold', 'link']]))['translations'];

    expect($translations)->toHaveKey('bold')
        ->and($translations)->toHaveKey('link')
        // The other eleven names would be dead weight on every envelope.
        ->and($translations)->not->toHaveKey('table')
        ->and($translations)->not->toHaveKey('attachFiles');
});

it('is a text field, so its state is a plain markdown string', function () {
    $props = markdownProps(MarkdownEditor::make('body')->default("# Title\n\nSome *text*."));

    expect($props['default'])->toBe("# Title\n\nSome *text*.");
});

it('carries the tuner surface under v5 names', function () {
    $props = markdownProps(
        MarkdownEditor::make('body')
            ->placeholder('Write something')
            ->minHeight('20rem')
            ->maxHeight('40rem')
    );

    expect($props)->toMatchArray([
        'placeholder' => 'Write something',
        'minHeight' => '20rem',
        'maxHeight' => '40rem',
    ]);
});

it('omits minHeight when it is v5s own default', function () {
    expect(markdownProps(MarkdownEditor::make('body')->minHeight('11.25rem')))
        ->not->toHaveKey('minHeight');
});

it('requires a non-empty name like every other field', function () {
    expect(fn () => MarkdownEditor::make(''))->toThrow(InvalidArgumentException::class);
});

// ---------------------------------------------------------------------------
// The toolbar
// ---------------------------------------------------------------------------

it('defaults to v5s five toolbar groups', function () {
    // Verified against v5.7.6 MarkdownEditor::getDefaultToolbarButtons(). The
    // default is not serialized, so it is read through hasToolbarButton().
    $field = MarkdownEditor::make('body');

    expect($field->hasToolbarButton('bold'))->toBeTrue()
        ->and($field->hasToolbarButton('table'))->toBeTrue()
        ->and($field->hasToolbarButton('redo'))->toBeTrue()
        // attachFiles only appears when attachments do, which is v5's conditional.
        ->and($field->hasToolbarButton('attachFiles'))->toBeFalse();
});

it('adds attachFiles to the default toolbar once attachments are declared', function () {
    $field = MarkdownEditor::make('body')->fileAttachmentsUsing('/attachments');

    expect($field->hasToolbarButton('attachFiles'))->toBeTrue();
});

it('serializes a custom toolbar as v5s grouped list of lists', function () {
    $props = markdownProps(MarkdownEditor::make('body')->toolbarButtons([['bold', 'italic'], ['link']]));

    expect($props['toolbarButtons'])->toBe([['bold', 'italic'], ['link']]);
});

it('serializes an EMPTY toolbar, because no toolbar is a state rather than an absence', function () {
    $props = markdownProps(MarkdownEditor::make('body')->disableAllToolbarButtons());

    expect($props['toolbarButtons'])->toBe([]);
});

it('removes buttons through disableToolbarButtons and collapses the emptied group', function () {
    $field = MarkdownEditor::make('body')->disableToolbarButtons(['undo', 'redo']);

    expect($field->hasToolbarButton('undo'))->toBeFalse()
        ->and($field->hasToolbarButton('redo'))->toBeFalse()
        ->and($field->hasToolbarButton('bold'))->toBeTrue();

    // The group that held only undo/redo is gone rather than left empty, so the
    // adapter never draws a separator around nothing.
    expect(markdownProps($field)['toolbarButtons'])->not->toContain([]);
});

it('puts buttons back through enableToolbarButtons', function () {
    $field = MarkdownEditor::make('body')
        ->disableAllToolbarButtons()
        ->enableToolbarButtons(['bold', 'link']);

    expect($field->hasToolbarButton('bold'))->toBeTrue()
        ->and($field->hasToolbarButton('link'))->toBeTrue()
        ->and($field->hasToolbarButton('table'))->toBeFalse();
});

it('REFUSES a button name outside v5s vocabulary, where v5 drops it silently', function () {
    // v5 logs a console error and renders nothing for the name. A typo that costs
    // the reader a control belongs in the author's face at build time.
    expect(fn () => MarkdownEditor::make('body')->toolbarButtons([['bold', 'blink']]))
        ->toThrow(InvalidArgumentException::class, 'blink');
});

it('refuses a flat button list, because the grouping draws the separators', function () {
    expect(fn () => MarkdownEditor::make('body')->toolbarButtons(['bold', 'italic']))
        ->toThrow(InvalidArgumentException::class, 'GROUPS');
});

it('refuses a toolbar modification against a closure-valued toolbar, as v5 does', function () {
    expect(fn () => MarkdownEditor::make('body')
        ->toolbarButtons(fn (): array => [['bold']])
        ->disableToolbarButtons(['bold']))
        ->toThrow(InvalidArgumentException::class);
});

// ---------------------------------------------------------------------------
// The preview endpoint
// ---------------------------------------------------------------------------

it('carries a preview endpoint on the wire, and omits the default method', function () {
    $props = markdownProps(MarkdownEditor::make('body')->previewUsing('/preview'));

    expect($props['previewUrl'])->toBe('/preview')
        ->and($props)->not->toHaveKey('previewMethod');
});

it('has no preview until an endpoint is declared, which is v5s own state', function () {
    expect(MarkdownEditor::make('body')->hasPreview())->toBeFalse()
        ->and(MarkdownEditor::make('body')->previewUsing('/preview')->hasPreview())->toBeTrue();
});

it('renders a preview through the boundary', function () {
    $html = MarkdownEditor::make('body')
        ->previewUsing('/preview')
        ->renderPreview(Request::create('/preview', 'POST', ['markdown' => '# Hello']));

    expect($html)->toContain('<h1>Hello</h1>');
});

it('refuses to render a preview for a field that declares no endpoint', function () {
    expect(fn () => MarkdownEditor::make('body')->renderPreview(Request::create('/preview', 'POST', ['markdown' => 'x'])))
        ->toThrow(ValidationException::class);
});

it('treats a missing or non-string body as an empty editor rather than an error', function () {
    $field = MarkdownEditor::make('body')->previewUsing('/preview');

    expect($field->renderPreview(Request::create('/preview', 'POST', [])))->toBe('')
        ->and($field->renderPreview(Request::create('/preview', 'POST', ['markdown' => ['a']])))->toBe('');
});

// ---------------------------------------------------------------------------
// Attachments
// ---------------------------------------------------------------------------

it('carries the attachment surface under v5 names once an endpoint is declared', function () {
    $props = markdownProps(
        MarkdownEditor::make('body')
            ->fileAttachmentsUsing('/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png'])
            ->fileAttachmentsMaxSize(2048)
    );

    expect($props)->toMatchArray([
        'fileAttachmentsUrl' => '/attachments',
        'fileAttachmentsAcceptedFileTypes' => ['image/png'],
        'fileAttachmentsMaxSize' => 2048,
    ]);
});

it('drops every attachment prop when attachments are off', function () {
    $props = markdownProps(
        MarkdownEditor::make('body')
            ->fileAttachmentsUsing('/attachments')
            ->fileAttachmentsMaxSize(2048)
            ->fileAttachments(false)
    );

    expect($props)->not->toHaveKey('fileAttachmentsUrl')
        ->and($props)->not->toHaveKey('fileAttachmentsMaxSize');
});

it('omits the attachment constraints that match v5s defaults', function () {
    $props = markdownProps(
        MarkdownEditor::make('body')
            ->fileAttachmentsUsing('/attachments')
            ->fileAttachmentsMaxSize(MarkdownEditor::DEFAULT_ATTACHMENT_MAX_SIZE)
            ->fileAttachmentsAcceptedFileTypes(MarkdownEditor::DEFAULT_ATTACHMENT_TYPES)
    );

    expect($props)->not->toHaveKey('fileAttachmentsMaxSize')
        ->and($props)->not->toHaveKey('fileAttachmentsAcceptedFileTypes');
});

it('validates an attachment at the boundary and hands the file back', function () {
    $field = MarkdownEditor::make('body')->fileAttachmentsUsing('/attachments');
    $file = UploadedFile::fake()->image('shot.png');

    $request = Request::create('/attachments', 'POST', files: ['file' => $file]);

    expect($field->validateFileAttachment($request))->toBeInstanceOf(UploadedFile::class);
});

it('refuses an attachment on a field that accepts none', function () {
    expect(fn () => MarkdownEditor::make('body')->validateFileAttachment(
        Request::create('/attachments', 'POST', files: ['file' => UploadedFile::fake()->image('x.png')])
    ))->toThrow(ValidationException::class);
});

it('refuses a request carrying no file at all', function () {
    expect(fn () => MarkdownEditor::make('body')
        ->fileAttachmentsUsing('/attachments')
        ->validateFileAttachment(Request::create('/attachments', 'POST')))
        ->toThrow(ValidationException::class);
});

it('re-checks the declared size ceiling on the SERVER, where the wire copy is only an affordance', function () {
    $field = MarkdownEditor::make('body')
        ->fileAttachmentsUsing('/attachments')
        ->fileAttachmentsMaxSize(10);

    // 40KB against a 10KB ceiling.
    $file = UploadedFile::fake()->create('big.png', 40, 'image/png');

    expect(fn () => $field->validateFileAttachment(Request::create('/attachments', 'POST', files: ['file' => $file])))
        ->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------------------
// The hostile matrix, layer one: the render pipeline itself
// ---------------------------------------------------------------------------

it('renders benign markdown as formatted HTML', function () {
    // The positive control. Every assertion below says something did not survive, and "did not
    // survive" passes just as happily when nothing ran at all, for example a renderer that
    // registered no core extension and returned an empty string for every input. This test tells
    // the two apart.
    $html = (new MarkdownRenderer)->render("# Title\n\n**bold** and [link](https://example.test)\n\n- one\n- two");

    expect($html)->toContain('<h1>Title</h1>')
        ->and($html)->toContain('<strong>bold</strong>')
        ->and($html)->toContain('href="https://example.test"')
        ->and($html)->toContain('<li>one</li>');
});

it('renders an empty document as empty', function () {
    expect((new MarkdownRenderer)->render('   '))->toBe('');
});

dataset('hostile markdown', [
    'a raw script block' => "<script>alert('xss')</script>",
    'an image with an error handler' => '<img src=x onerror="alert(1)">',
    'an inline event handler' => '<a href="#" onclick="alert(1)">click</a>',
    'a raw iframe' => '<iframe src="https://evil.test"></iframe>',
    'a raw object' => '<object data="evil.swf"></object>',
    'a raw style block' => '<style>body{display:none}</style>',
    'a raw form posting elsewhere' => '<form action="https://evil.test"><input name="p"></form>',
    'a raw svg with a handler' => '<svg onload="alert(1)"></svg>',
]);

it('never lets reader-supplied markup become markup', function (string $source) {
    // Asserted against a parsed DOM rather than substrings: the escaped rendering of `<a href="#"
    // onclick="alert(1)">` legitimately contains the text "onclick", because escaping it to text
    // is the correct outcome. A substring assertion cannot tell an executable attribute from the
    // visible word, so element and attribute identity is what is measured.
    $dom = renderedDom((new MarkdownRenderer)->render($source));

    $dangerous = (new DOMXPath($dom))->query('//script | //iframe | //object | //embed | //style | //form | //svg | //*[starts-with(name(), "on")]');
    expect($dangerous?->length)->toBe(0);

    foreach (iterator_to_array((new DOMXPath($dom))->query('//@*') ?: []) as $attribute) {
        expect(str_starts_with(strtolower($attribute->nodeName), 'on'))->toBeFalse();
    }
})->with('hostile markdown');

dataset('unsafe link protocols', [
    'javascript in a link' => "[click](javascript:alert('xss'))",
    'vbscript in a link' => '[click](vbscript:msgbox(1))',
    'a data URI in a link' => '[click](data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==)',
    'javascript in an image' => '![x](javascript:alert(1))',
]);

it('strips an unsafe protocol from a link or image', function (string $source) {
    $html = (new MarkdownRenderer)->render($source);

    expect($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('vbscript:')
        ->and($html)->not->toContain('data:text/html');
})->with('unsafe link protocols');

// Found by ADR-0115's mutation pass: every hostile case above is also stripped by the sanitizer or by
// GFM's tag filter, so the parser's own escaping could be switched off with the suite green. Markup
// the sanitizer allows tells the two apart: escaped, it is text; parsed, it would be an element.
it('escapes raw markup into text rather than parsing it, the parser\'s own belt', function () {
    $html = (new MarkdownRenderer)->render('<b>bold</b> and <kbd>K</kbd>');

    expect($html)->toContain('&lt;b&gt;bold&lt;/b&gt;')
        ->and(renderedDom($html)->getElementsByTagName('b')->length)->toBe(0);
});

it('leaves an already-escaped payload as inert text', function () {
    $html = (new MarkdownRenderer)->render('&lt;script&gt;alert(1)&lt;/script&gt;');

    expect($html)->not->toContain('<script')
        ->and($html)->toContain('&lt;script&gt;');
});

it('severs the opener on every rendered link', function () {
    expect((new MarkdownRenderer)->render('[x](https://example.test)'))
        ->toContain('rel="noopener noreferrer"');
});

it('drops a data: image, which is stricter than CommonMark alone would be', function () {
    // CommonMark's own isLinkPotentiallyUnsafe() explicitly PERMITS data:image/png.
    // The sanitizer's media allow-list is narrower on purpose, and this pins the
    // difference so a future relaxation of it is a deliberate edit.
    expect((new MarkdownRenderer)->render('![x](data:image/png;base64,iVBORw0KGgo=)'))
        ->not->toContain('data:image');
});

it('keeps a relative link and a relative image, which carry no scheme to refuse', function () {
    // A scheme allow-list answers "which protocols may appear", and a relative URL has no
    // protocol, so the two never meet: symfony/html-sanitizer treats relative as its own axis and
    // defaults it off, which silently drops every in-app href a writer types.
    $html = (new MarkdownRenderer)->render("[docs](/docs/getting-started)\n\n![logo](/img/logo.png)");

    expect($html)->toContain('href="/docs/getting-started"')
        ->and($html)->toContain('src="/img/logo.png"');
});

it('still refuses an unsafe protocol once relative URLs are allowed', function () {
    // The other half: allowing the scheme-less case must not widen the scheme-bearing one. A
    // relative URL cannot carry a scheme by construction, so this pair proves the boundary moved
    // exactly that far.
    $html = (new MarkdownRenderer)->render("[click](javascript:alert('xss'))\n\n![x](javascript:alert(1))");

    expect($html)->not->toContain('javascript:');
});
