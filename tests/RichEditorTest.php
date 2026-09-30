<?php

declare(strict_types=1);

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\RichContent\AlignmentClassSanitizer;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Envelope;

/**
 * The rich editor, the HTML state it stores, and the display-side trust statement that state owes
 * when it renders back to other readers.
 */
function richProps(RichEditor $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

/** Rendered content as a DOM, so the hostile matrix asks about elements rather than about strings. */
function richDom(string $html): DOMDocument
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return $dom;
}

// ---------------------------------------------------------------------------
// The field contract
// ---------------------------------------------------------------------------

it('serializes as a rich-editor carrying only what was asked for', function () {
    $props = richProps(RichEditor::make('body')->label('Body'));

    // Canonical form: the default toolbar does not travel, and neither does any
    // attachment prop while attachments are off.
    expect($props)->not->toHaveKey('toolbarButtons')
        ->and($props)->not->toHaveKey('fileAttachmentsUrl')
        ->and($props)->not->toHaveKey('fileAttachmentsMaxSize')
        ->and($props['name'])->toBe('body');
});

it('keeps the state a plain string, which is what makes it a text field', function () {
    // v5's own default is an HTML string (RichEditorStateCast::get() branches on isJson(), which
    // defaults false), and taking it is what lets the leaf contract apply unchanged: one key, one
    // rule, one error bag.
    $props = richProps(RichEditor::make('body')->default('<p>Hello</p>'));

    expect($props['default'])->toBe('<p>Hello</p>')->toBeString();
});

it('omits an empty default per canonical form', function () {
    expect(richProps(RichEditor::make('body')->default('')))->not->toHaveKey('default');
});

// ---------------------------------------------------------------------------
// The toolbar, through the concern both editors now share
// ---------------------------------------------------------------------------

it('defaults to Filament v5 six groups, with attachFiles only when attachments are on', function () {
    $withoutAttachments = RichEditor::make('body');
    $withAttachments = RichEditor::make('body')->fileAttachmentsUsing('/attach');

    expect($withoutAttachments->hasToolbarButton('attachFiles'))->toBeFalse()
        ->and($withoutAttachments->hasToolbarButton('table'))->toBeTrue()
        ->and($withAttachments->hasToolbarButton('attachFiles'))->toBeTrue();
});

it('travels a toolbar only when it differs from the default', function () {
    $custom = richProps(RichEditor::make('body')->toolbarButtons([['bold', 'italic']]));

    expect($custom['toolbarButtons'])->toBe([['bold', 'italic']]);
});

it('travels an empty toolbar as a real state rather than an absent one', function () {
    $props = richProps(RichEditor::make('body')->disableAllToolbarButtons());

    expect($props['toolbarButtons'])->toBe([]);
});

it('applies disable and enable in Filament order', function () {
    $field = RichEditor::make('body')
        ->toolbarButtons([['bold', 'italic'], ['link']])
        ->disableToolbarButtons(['italic'])
        ->enableToolbarButtons(['underline']);

    expect(richProps($field)['toolbarButtons'])->toBe([['bold'], ['link'], ['underline']]);
});

it('refuses a button name outside the vocabulary it renders', function () {
    // The names v5 registers but this slice does not build are refused rather than
    // accepted-and-dropped: a name that draws no button is the inert control the
    // doctrine says to refuse.
    RichEditor::make('body')->toolbarButtons([['customBlocks']]);
})->throws(InvalidArgumentException::class, 'which is not one of the toolbar buttons');

it('refuses a flat list where groups are expected', function () {
    RichEditor::make('body')->toolbarButtons(['bold', 'italic']);
})->throws(InvalidArgumentException::class, 'takes a list of GROUPS');

it('refuses a modification against a closure-valued toolbar, as v5 does', function () {
    RichEditor::make('body')
        ->toolbarButtons(fn (): array => [['bold']])
        ->disableToolbarButtons(['bold']);
})->throws(InvalidArgumentException::class, 'has nothing to apply to');

it('names the rich editor in its refusals, not the markdown one', function () {
    // The guards live in a shared trait; the noun is the editor's own.
    expect(fn () => RichEditor::make('body')->toolbarButtons([['nope']]))
        ->toThrow(InvalidArgumentException::class, 'rich editor "body"');
});

// ---------------------------------------------------------------------------
// The floating table toolbar
// ---------------------------------------------------------------------------

it('ships the eleven cell-operation labels whenever a table is reachable', function () {
    $translations = richProps(RichEditor::make('body'))['translations'];

    foreach (RichEditor::TABLE_TOOLS as $tool) {
        expect($translations)->toHaveKey($tool);
    }

    expect($translations)->toHaveKey('tableToolbar');
});

it('ships none of them when the toolbar cannot reach a table', function () {
    $translations = richProps(RichEditor::make('body')->toolbarButtons([['bold']]))['translations'];

    expect($translations)->not->toHaveKey('tableToolbar');

    foreach (RichEditor::TABLE_TOOLS as $tool) {
        expect($translations)->not->toHaveKey($tool);
    }
});

it('scopes button labels to the resolved toolbar', function () {
    $translations = richProps(RichEditor::make('body')->toolbarButtons([['bold']]))['translations'];

    expect($translations)->toHaveKey('bold')
        ->and($translations)->not->toHaveKey('italic');
});

// ---------------------------------------------------------------------------
// The attachment boundary, shared with the markdown editor
// ---------------------------------------------------------------------------

it('carries the attachment props under Filament names and drops them together when off', function () {
    $on = richProps(RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->fileAttachmentsAcceptedFileTypes(['image/png'])
        ->fileAttachmentsMaxSize(2048));

    expect($on['fileAttachmentsUrl'])->toBe('/attach')
        ->and($on['fileAttachmentsAcceptedFileTypes'])->toBe(['image/png'])
        ->and($on['fileAttachmentsMaxSize'])->toBe(2048);

    $off = richProps(RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->fileAttachmentsMaxSize(2048)
        ->fileAttachments(false));

    expect($off)->not->toHaveKey('fileAttachmentsUrl')
        ->and($off)->not->toHaveKey('fileAttachmentsMaxSize');
});

it('omits the Filament defaults per canonical form', function () {
    $props = richProps(RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->fileAttachmentsAcceptedFileTypes(RichEditor::DEFAULT_ATTACHMENT_TYPES)
        ->fileAttachmentsMaxSize(RichEditor::DEFAULT_ATTACHMENT_MAX_SIZE));

    expect($props)->not->toHaveKey('fileAttachmentsAcceptedFileTypes')
        ->and($props)->not->toHaveKey('fileAttachmentsMaxSize');
});

it('validates an attachment at the boundary and hands the file back', function () {
    $field = RichEditor::make('body')->fileAttachmentsUsing('/attach');
    $request = Request::create('/attach', 'POST', files: [
        'file' => UploadedFile::fake()->image('shot.png'),
    ]);

    expect($field->validateFileAttachment($request)->getClientOriginalName())->toBe('shot.png');
});

it('refuses an attachment when the field declares none', function () {
    RichEditor::make('body')->validateFileAttachment(Request::create('/attach', 'POST'));
})->throws(ValidationException::class);

it('refuses a request carrying no file', function () {
    RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->validateFileAttachment(Request::create('/attach', 'POST'));
})->throws(ValidationException::class);

it('re-checks the declared ceiling on the server, where the wire prop is only an affordance', function () {
    $field = RichEditor::make('body')->fileAttachmentsUsing('/attach')->fileAttachmentsMaxSize(1);
    $request = Request::create('/attach', 'POST', files: [
        'file' => UploadedFile::fake()->create('big.png', 4096, 'image/png'),
    ]);

    expect(fn () => $field->validateFileAttachment($request))->toThrow(ValidationException::class);
});

dataset('attachment constraints that would drop a rule', [
    'a type string where a list is expected' => ['fileAttachmentsAcceptedFileTypes', fn () => 'image/png'],
    'a list of nothing but non-strings' => ['fileAttachmentsAcceptedFileTypes', fn () => [null, 3]],
    'a numeric string where an int is expected' => ['fileAttachmentsMaxSize', fn () => '1'],
    'a float where an int is expected' => ['fileAttachmentsMaxSize', fn () => 1.5],
]);

it('fails closed when a constraint closure resolves to the wrong type, instead of dropping the rule', function (string $setter, Closure $closure) {
    $field = RichEditor::make('body')->fileAttachmentsUsing('/attach')->{$setter}($closure);
    $request = Request::create('/attach', 'POST', files: [
        'file' => UploadedFile::fake()->create('big.png', 4096, 'application/pdf'),
    ]);

    expect(fn () => $field->validateFileAttachment($request))->toThrow(InvalidArgumentException::class);
})->with('attachment constraints that would drop a rule');

it('still enforces a well typed closure constraint, beside the fail-closed ones', function () {
    $field = RichEditor::make('body')->fileAttachmentsUsing('/attach')
        ->fileAttachmentsAcceptedFileTypes(fn () => ['image/png'])
        ->fileAttachmentsMaxSize(fn () => 1);
    $big = Request::create('/attach', 'POST', files: ['file' => UploadedFile::fake()->create('big.png', 4096, 'image/png')]);
    $pdf = Request::create('/attach', 'POST', files: ['file' => UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')]);

    expect(fn () => $field->validateFileAttachment($big))->toThrow(ValidationException::class)
        ->and(fn () => $field->validateFileAttachment($pdf))->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------------------
// THE DISPLAY SIDE. Belt one: the allow-list.
// ---------------------------------------------------------------------------

dataset('hostile rich content', [
    'a raw script block' => '<p>ok</p><script>window.__xss=1</script>',
    'an image with an error handler' => '<img src="https://h.test/x.png" onerror="window.__xss=1">',
    'an inline event handler' => '<a href="https://h.test" onclick="window.__xss=1">click</a>',
    'a raw iframe' => '<iframe src="https://evil.test"></iframe>',
    'a raw object' => '<object data="evil.swf"></object>',
    'a raw style block' => '<style>body{display:none}</style>',
    'a raw form posting elsewhere' => '<form action="https://evil.test"><input name="p"></form>',
    'an svg with a handler' => '<svg onload="window.__xss=1"></svg>',
    'a body-level handler smuggled onto a paragraph' => '<p onmouseover="window.__xss=1">hover</p>',
]);

it('never lets stored markup become executable markup', function (string $stored) {
    // Asserted against a parsed DOM rather than substrings, for the reason MarkdownEditorTest
    // records: escaped text legitimately contains the word "onclick", and only element and
    // attribute identity distinguishes the escaped rendering from the executable one.
    $dom = richDom((new RichContentRenderer)->render($stored));

    $dangerous = (new DOMXPath($dom))->query('//script | //iframe | //object | //embed | //style | //form | //svg');
    expect($dangerous?->length)->toBe(0);

    foreach (iterator_to_array((new DOMXPath($dom))->query('//@*') ?: []) as $attribute) {
        expect(str_starts_with(strtolower($attribute->nodeName), 'on'))->toBeFalse();
    }
})->with('hostile rich content');

dataset('unsafe rich protocols', [
    'javascript in a link' => '<a href="javascript:window.__xss=1">click</a>',
    'vbscript in a link' => '<a href="vbscript:msgbox(1)">click</a>',
    'a data URI in a link' => '<a href="data:text/html;base64,PHNjcmlwdD4=">click</a>',
    'a data URI in an image' => '<img src="data:image/svg+xml,<svg onload=alert(1)>" alt="x">',
]);

it('strips an unsafe protocol from a link or an image', function (string $stored) {
    $html = (new RichContentRenderer)->render($stored);

    expect($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('vbscript:')
        ->and($html)->not->toContain('data:');
})->with('unsafe rich protocols');

it('renders benign rich content intact, which is the positive control', function () {
    // A suppression assertion needs a positive control: every test above passes
    // just as happily on a renderer that returns the empty string.
    $html = (new RichContentRenderer)->render(
        '<h2>Title</h2><p><strong>bold</strong> <em>em</em> <sub>x</sub> <sup>y</sup> <code>c</code></p>'
        .'<blockquote><p>quoted</p></blockquote><ul><li>one</li></ul>'
        .'<table><tbody><tr><td colspan="2">cell</td></tr></tbody></table>'
    );

    $dom = richDom($html);
    $xpath = new DOMXPath($dom);

    foreach (['h2', 'strong', 'em', 'sub', 'sup', 'code', 'blockquote', 'ul', 'li', 'table', 'td'] as $tag) {
        expect($xpath->query('//'.$tag)?->length)->toBeGreaterThan(0, $tag.' survived');
    }

    expect($xpath->query('//td[@colspan="2"]')?->length)->toBe(1);
});

it('forces rel on every link and keeps relative URLs, which v5 allows and markdown does not', function () {
    $html = (new RichContentRenderer)->render('<a href="/projects/1">internal</a><img src="/storage/a.png" alt="a">');

    expect($html)->toContain('rel="noopener noreferrer"')
        ->and($html)->toContain('href="/projects/1"')
        ->and($html)->toContain('src="/storage/a.png"');
});

it('renders blank content as blank rather than as an empty element', function () {
    expect((new RichContentRenderer)->render(''))->toBe('')
        ->and((new RichContentRenderer)->render('   '))->toBe('');
});

// ---------------------------------------------------------------------------
// THE DISPLAY SIDE. Belt two: the class filter.
// ---------------------------------------------------------------------------

it('keeps the alignment classes the renderer stylesheet defines', function () {
    $html = (new RichContentRenderer)->render('<p class="oriel-align-center">centred</p>');

    expect($html)->toContain('class="oriel-align-center"');
});

it('drops every class the stylesheet does not define, so a reader cannot reach the host page', function () {
    // This is the belt the allow-list cannot supply: `fixed inset-0` executes
    // nothing, so belt one has no objection to it, and yet it paints an overlay
    // out of the host's own compiled utilities.
    $html = (new RichContentRenderer)->render('<p class="fixed inset-0 z-50 bg-red-500">overlay</p>');

    expect($html)->toContain('<p>')
        ->and($html)->not->toContain('fixed')
        ->and($html)->not->toContain('inset-0');
});

it('keeps only the allowed tokens out of a mixed class attribute', function () {
    $html = (new RichContentRenderer)->render('<p class="oriel-align-end fixed inset-0">mixed</p>');

    expect($html)->toContain('class="oriel-align-end"')
        ->and($html)->not->toContain('fixed');
});

it('matches alignment tokens exactly rather than by prefix', function () {
    // A `str_starts_with($token, 'oriel-align-')` filter would admit this, and the
    // point of the list is that it names what the stylesheet actually defines.
    $html = (new RichContentRenderer)->render('<p class="oriel-align-anything">nope</p>');

    expect($html)->not->toContain('oriel-align-anything');
});

it('refuses a style attribute outright, which is where v5 accepts a documented risk', function () {
    // v5 re-allows `style` on every element and its own docs carry a danger
    // callout saying CSS attacks survive. Nothing here allows it.
    $html = (new RichContentRenderer)->render('<p style="position:fixed;inset:0;background:red">boo</p>');

    expect($html)->toBe('<p>boo</p>');
});

it('lists exactly the four classes the stylesheet defines', function () {
    expect(AlignmentClassSanitizer::ALLOWED)->toBe([
        'oriel-align-start',
        'oriel-align-center',
        'oriel-align-end',
        'oriel-align-justify',
    ]);
});

// ---------------------------------------------------------------------------
// THE DISPLAY SIDE. Belt two against a prototype-shaped attribute key.
//
// GHSA-cp6q-959q-f8rh (moderate, CWE-79 with CWE-1321) turned an own `__proto__` key handed to
// Tiptap's `mergeAttributes()` into inherited executable DOM attributes. Oriel's stored-content
// path is not reachable because this belt strips the key the advisory needs, and this block guards
// that: the hostile dataset above checks `on*` attribute names only, and a `__proto__` attribute
// passes that check trivially.
//
// The mixed cases are the load-bearing ones. A test that feeds only a hostile attribute passes
// just as happily on a belt that rejects the whole element, a different and lossier property than
// the one Oriel relies on. The mixed cases pin per-attribute filtering: the allowed class survives
// on the same element the hostile key is dropped from.
//
// `class="text-center"` is stripped by this belt too, so it is asserted as stripped and can never
// be mistaken for a positive control.
// ---------------------------------------------------------------------------

dataset('prototype-shaped attribute keys', [
    'the advisory\'s own key' => '__proto__',
    'the sibling reachable the same way' => 'constructor',
    'the spelling a prefix check might miss' => 'prototype',
]);

it('strips a prototype-shaped attribute key outright', function (string $key) {
    $html = (new RichContentRenderer)->render("<p {$key}=\"x\">p</p>");

    expect($html)->toBe('<p>p</p>');
})->with('prototype-shaped attribute keys');

it('keeps an allowed class on the same element it drops a prototype-shaped key from', function (string $key) {
    // The discriminating case. Both halves are asserted, because dropping the
    // element would satisfy the negative half alone.
    $html = (new RichContentRenderer)->render(
        "<p {$key}=\"x\" class=\"oriel-align-center\">both</p>",
    );

    expect($html)->toBe('<p class="oriel-align-center">both</p>');
})->with('prototype-shaped attribute keys');

it('strips a prototype-shaped token used as a class VALUE, not just as a key', function () {
    $html = (new RichContentRenderer)->render('<p class="__proto__">p</p>');

    expect($html)->toBe('<p>p</p>');
});

it('renders the three attributes the toolbar does emit, which is the positive control', function () {
    // Without these three, every assertion above passes on a renderer that
    // returns `<p>p</p>` for everything.
    $renderer = new RichContentRenderer;

    expect($renderer->render('<p class="oriel-align-center">centred</p>'))
        ->toBe('<p class="oriel-align-center">centred</p>')
        ->and($renderer->render('<img src="https://h.test/x.png" alt="pic">'))
        ->toContain('src="https://h.test/x.png"')
        ->and($renderer->render('<img src="https://h.test/x.png" alt="pic">'))
        ->toContain('alt="pic"')
        ->and($renderer->render('<a href="https://h.test">link</a>'))
        ->toBe('<a href="https://h.test" rel="noopener noreferrer">link</a>');
});

it('strips the class the audit first mistook for a positive control', function () {
    // `text-center` is a host utility, not one of the four Oriel tokens, so the
    // belt removes it. Pinned so the vacuous control stays labelled vacuous.
    $html = (new RichContentRenderer)->render('<p class="text-center">vacuous</p>');

    expect($html)->toBe('<p>vacuous</p>');
});

// ---------------------------------------------------------------------------
// html() on the shared display concern
// ---------------------------------------------------------------------------

it('renders an html entry cell as markup under the one markup key', function () {
    $entry = TextEntry::make('body')->html();

    expect($entry->serializeCell('<p>Hello</p>'))->toBe(['html' => '<p>Hello</p>']);
});

it('renders an html column cell identically, because the concern is shared', function () {
    // TextColumnEntryParityTest exists to stop these two forking; this asserts the same for
    // html().
    $value = '<p>Hello <strong>you</strong></p>';

    expect(TextColumn::make('body')->html()->serializeCell($value))
        ->toBe(TextEntry::make('body')->html()->serializeCell($value));
});

it('sanitizes on the way out, so a hostile column renders inert', function () {
    $cell = TextEntry::make('body')->html()->serializeCell('<p>ok</p><script>window.__xss=1</script>');

    expect($cell['html'])->toBe('<p>ok</p>');
});

it('renders a blank state as null so the placeholder path applies', function () {
    expect(TextEntry::make('body')->html()->serializeCell(null))->toBeNull()
        ->and(TextEntry::make('body')->html()->serializeCell(''))->toBeNull();
});

it('leaves a value scalar when html is off', function () {
    expect(TextEntry::make('body')->serializeCell('<p>Hello</p>'))->toBe('<p>Hello</p>');
});

it('runs the formatter first and the sanitizer second, which is v5 order', function () {
    $entry = TextEntry::make('body')
        ->html()
        ->formatStateUsing(fn (string $state): string => '<p>'.$state.'</p><script>window.__xss=1</script>');

    expect($entry->serializeCell('hi'))->toBe(['html' => '<p>hi</p>']);
});

it('refuses html together with a truncation that would cut a tag in half', function () {
    TextEntry::make('body')->html()->limit(20)->toNode();
})->throws(InvalidArgumentException::class, 'cuts a tag in half');

it('refuses html together with a badge, which is a scalar chip', function () {
    TextColumn::make('body')->html()->badge()->toArray();
})->throws(InvalidArgumentException::class, 'scalar chip');

it('refuses the combination whichever order it was declared in', function () {
    // Checked where the props are assembled rather than in the setter, because the
    // conflicting call may arrive after html() and a setter guard would miss it.
    TextEntry::make('body')->words(5)->html()->toNode();
})->throws(InvalidArgumentException::class, 'cuts a tag in half');
