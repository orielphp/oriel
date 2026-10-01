<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Oriel\Oriel\RichContent\AlignmentClassSanitizer;
use Oriel\Oriel\RichContent\ContentAttributeSanitizer;
use Oriel\Oriel\RichContent\CssColor;
use Oriel\Oriel\RichContent\FileAttachmentId;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\RichContent\TextColor;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Envelope;

/**
 * The rich editor's tail (ADR-0128): text colours, resizable images, alt-text, the sticky toolbar,
 * h4 to h6, highlight, small, lead, details, grid, `toText()`, and the belts every one of them
 * crosses. A belt assertion ships beside a positive control: a filter that drops everything would
 * pass a "gone" check on its own.
 */
function tailProps(RichEditor $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

function tailRender(string $stored): string
{
    return (new RichContentRenderer)->render($stored);
}

/** @return list<Element> */
function tailFind(string $html, string $selector): array
{
    return iterator_to_array(HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR)->querySelectorAll($selector));
}

const TAIL_COLOR_SPAN = '<span class="oriel-color" data-color="red" style="--color: #dc2626; --dark-color: #f87171">red</span>';

// ---------------------------------------------------------------------------
// The vocabulary and the field contract
// ---------------------------------------------------------------------------

it('adds the tail tools to the vocabulary and leaves v5\'s default toolbar alone', function () {
    foreach (['h4', 'h5', 'h6', 'textColor', 'highlight', 'small', 'lead', 'details', 'grid', 'gridDelete'] as $tool) {
        expect(RichEditor::BUTTONS)->toContain($tool);
    }

    expect(tailProps(RichEditor::make('body')))->not->toHaveKey('toolbarButtons')
        ->and(tailProps(RichEditor::make('body')->toolbarButtons([['h4', 'h5', 'h6', 'highlight', 'small', 'lead', 'details', 'grid', 'gridDelete', 'textColor']])))
        ->toHaveKey('toolbarButtons');
});

it('names every vocabulary entry in the language file', function () {
    foreach (RichEditor::BUTTONS as $button) {
        expect(Lang::has('oriel::forms.rich_'.$button))->toBeTrue($button);
    }
});

it('ships a label for each tool the toolbar carries, and for the panels that need them', function () {
    $translations = tailProps(RichEditor::make('body')->toolbarButtons([['textColor', 'grid', 'details']]))['translations'];

    expect($translations)->toHaveKeys(['textColor', 'grid', 'details'])
        ->and($translations['textColor'])->toBe('Text colour');
});

// ---------------------------------------------------------------------------
// Text colours
// ---------------------------------------------------------------------------

it('draws v5\'s default palette: twenty-six names carrying the 600 and the 400 shade', function () {
    $defaults = TextColor::getDefaults();

    expect($defaults)->toHaveCount(26)
        ->and($defaults['red']->getLabel())->toBe('Red')
        ->and($defaults['red']->getColor())->toBe('oklch(0.577 0.245 27.325)')
        ->and($defaults['red']->getDarkColor())->toBe('oklch(0.704 0.191 22.216)');

    foreach ($defaults as $color) {
        expect(CssColor::sanitize($color->getColor()))->toBe($color->getColor())
            ->and(CssColor::sanitize($color->getDarkColor()))->toBe($color->getDarkColor());
    }
});

it('ships the palette only when the toolbar carries the tool, as names with labels and both shades', function () {
    $without = tailProps(RichEditor::make('body'));
    $with = tailProps(RichEditor::make('body')->toolbarButtons([['textColor']]));

    expect($without)->not->toHaveKey('textColors')
        ->and($with['textColors'])->toHaveCount(26)
        ->and($with['textColors']['red'])->toBe([
            'label' => 'Red',
            'color' => 'oklch(0.577 0.245 27.325)',
            'darkColor' => 'oklch(0.704 0.191 22.216)',
        ]);
});

it('takes v5\'s two forms: a colour keyed to its label, and a TextColor keyed to its name', function () {
    $colors = tailProps(RichEditor::make('body')
        ->toolbarButtons([['textColor']])
        ->textColors([
            '#ef4444' => 'Red',
            'brand' => TextColor::make('Brand', '#0ea5e9'),
            'warning' => TextColor::make('Warning', '#f59e0b', darkColor: '#fbbf24'),
        ]))['textColors'];

    // A colour's own value is its stored name, which is what v5 stores for the string form.
    expect($colors)->toBe([
        '#ef4444' => ['label' => 'Red', 'color' => '#ef4444'],
        'brand' => ['label' => 'Brand', 'color' => '#0ea5e9'],
        'warning' => ['label' => 'Warning', 'color' => '#f59e0b', 'darkColor' => '#fbbf24'],
    ]);
});

it('lets a custom palette extend the defaults, as v5\'s docs do', function () {
    $colors = tailProps(RichEditor::make('body')
        ->toolbarButtons([['textColor']])
        ->textColors(['brand' => TextColor::make('Brand', '#0ea5e9'), ...TextColor::getDefaults()]))['textColors'];

    expect($colors)->toHaveCount(27)->toHaveKey('brand')->toHaveKey('red');
});

it('refuses a TextColor whose colour the belt would drop, when it is made', function (string $light, ?string $dark) {
    expect(fn () => TextColor::make('X', $light, $dark))->toThrow(InvalidArgumentException::class);
})->with([
    'a declaration smuggled into the colour' => ['red;position:fixed', null],
    'a function with a url' => ['rgb(url(x))', null],
    'a quote in the colour' => ['rgb(1 2 3 "', null],
    'a dark shade that is not a colour' => ['#fff', 'url(x)'],
    'a blank colour' => ['', null],
]);

it('refuses a TextColor with no label, which the picker could not name', function () {
    expect(fn () => TextColor::make('', '#fff'))->toThrow(InvalidArgumentException::class, 'label');
});

it('refuses a palette key or a string-form colour the belt would drop, naming the field', function (array $palette) {
    $field = RichEditor::make('body')->toolbarButtons([['textColor']])->textColors($palette);

    expect(fn () => tailProps($field))->toThrow(InvalidArgumentException::class, 'body');
})->with([
    'a name with a quote' => [['a"b' => 'Label']],
    'a name with a semicolon' => [['a;b' => 'Label']],
    'a colour key that is not one' => [['red;position:fixed' => 'Label']],
    'a value that is neither' => [['brand' => 42]],
    'a name past thirty-two characters' => [[str_repeat('a', 33) => 'Label']],
    'a TextColor under a name with a quote' => [['a"b' => TextColor::make('Label', '#fff')]],
    'a TextColor under a name with a semicolon' => [['a;b' => TextColor::make('Label', '#fff')]],
]);

it('evaluates a closure palette once the field resolves', function () {
    $colors = tailProps(RichEditor::make('body')
        ->toolbarButtons([['textColor']])
        ->textColors(fn (): array => ['brand' => TextColor::make('Brand', '#0ea5e9')]))['textColors'];

    expect($colors)->toHaveKey('brand')->not->toHaveKey('red');
});

it('travels customTextColors only beside the tool, and only when on', function () {
    expect(tailProps(RichEditor::make('body')->toolbarButtons([['textColor']])->customTextColors()))->toHaveKey('customTextColors', true)
        ->and(tailProps(RichEditor::make('body')->toolbarButtons([['textColor']])))->not->toHaveKey('customTextColors')
        ->and(tailProps(RichEditor::make('body')->customTextColors()))->not->toHaveKey('customTextColors')
        ->and(tailProps(RichEditor::make('body')->toolbarButtons([['textColor']])->customTextColors(false)))->not->toHaveKey('customTextColors');
});

it('sanitizes a colour as v5 does, tightened to what a custom property can safely hold', function (string $value, ?string $expected) {
    expect(CssColor::sanitize($value))->toBe($expected);
})->with([
    'a hex' => ['#dc2626', '#dc2626'],
    'a short hex' => ['#fff', '#fff'],
    'a hex with alpha' => ['#dc262680', '#dc262680'],
    'a keyword' => ['transparent', 'transparent'],
    'an oklch' => ['oklch(0.577 0.245 27.325)', 'oklch(0.577 0.245 27.325)'],
    'an rgb with a slash alpha' => ['rgb(220 38 38 / 50%)', 'rgb(220 38 38 / 50%)'],
    'trimmed' => ['  #fff  ', '#fff'],
    'nothing' => ['', null],
    'five hex digits' => ['#12345', null],
    'an injected declaration' => ['red;position:fixed', null],
    'a nested function' => ['rgb(var(--x))', null],
    'a url' => ['url(https://x.test)', null],
    'a brace' => ['rgb(1 2 3 })', null],
    'a backslash escape' => ['rgb(1 2 3 \\)', null],
    'a quote' => ['rgb(1 2 3 ")', null],
    'a comment opener' => ['rgb(1 2 /* 3)', null],
    'a multiline value' => ["rgb(1\n2 3)", null],
    'a semicolon inside a function' => ['rgb(1;2;3)', null],
    'a declaration inside a function' => ['rgb(1 2 3;position:fixed)', null],
    'a colon inside a function' => ['rgb(a:b)', null],
]);

it('keeps a colour span whose style is exactly the two custom properties, which is the positive control', function () {
    $span = tailFind(tailRender('<p>'.TAIL_COLOR_SPAN.'</p>'), 'span')[0] ?? null;

    expect($span)->not->toBeNull()
        ->and($span->getAttribute('class'))->toBe('oriel-color')
        ->and($span->getAttribute('data-color'))->toBe('red')
        ->and($span->getAttribute('style'))->toBe('--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216)');
});

it('resolves a stored name against the default palette, so a palette change restyles old content', function () {
    $html = tailRender('<p><span class="oriel-color" data-color="red" style="--color: #000; --dark-color: #000">x</span></p>');

    expect(tailFind($html, 'span')[0]->getAttribute('style'))->toBe('--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216)');

    $custom = (new RichContentRenderer)->textColors(['red' => TextColor::make('Red', '#111111', '#eeeeee')])
        ->render('<p><span class="oriel-color" data-color="red">x</span></p>');

    expect(tailFind($custom, 'span')[0]->getAttribute('style'))->toBe('--color: #111111; --dark-color: #eeeeee');
});

it('renders a custom colour stored as its own value, for light and dark alike', function () {
    $html = tailRender('<p><span class="oriel-color" data-color="#0ea5e9">x</span></p>');

    expect(tailFind($html, 'span')[0]->getAttribute('style'))->toBe('--color: #0ea5e9; --dark-color: #0ea5e9');
});

it('drops the colour from a span whose data-color names nothing the palette or the grammar knows', function (string $stored) {
    $span = tailFind(tailRender($stored), 'span')[0] ?? null;

    expect($span)->not->toBeNull()
        ->and($span->hasAttribute('style'))->toBeFalse();
})->with([
    'an unknown name' => ['<p><span class="oriel-color" data-color="no-such-name" style="--color: #000; --dark-color: #000">x</span></p>'],
    'no data-color' => ['<p><span class="oriel-color" style="--color: #000; --dark-color: #000">x</span></p>'],
    'an injected value' => ['<p><span class="oriel-color" data-color="red;position:fixed" style="position:fixed">x</span></p>'],
]);

it('lets the renderer take a palette, and so does an html entry and an html column, v5\'s model-attribute setting', function () {
    $stored = '<p><span class="oriel-color" data-color="brand">x</span></p>';
    $palette = ['brand' => TextColor::make('Brand', '#123456', '#abcdef')];

    $entry = TextEntry::make('body')->html()->textColors($palette)->serializeCell($stored);
    $column = TextColumn::make('body')->html()->textColors($palette)->serializeCell($stored);

    expect($entry['html'])->toContain('--color: #123456; --dark-color: #abcdef')
        ->and($column)->toBe($entry);
});

it('refuses textColors() on a cell that is not rich content, as mergeTags() is', function () {
    expect(fn () => Envelope::make(TextEntry::make('body')->textColors(['x' => TextColor::make('X', '#fff')]))->toArray())
        ->toThrow(InvalidArgumentException::class, 'need html()');
});

it('colours a merge tag\'s value, because tags resolve before the colour pass and both before the belts', function () {
    $html = (new RichContentRenderer)->mergeTags(['name' => 'Ada'])
        ->render('<p><span class="oriel-color" data-color="red"><span data-type="mergeTag" data-id="name"></span></span></p>');

    $span = tailFind($html, 'span.oriel-color')[0] ?? null;

    expect($span)->not->toBeNull()
        ->and($span->textContent)->toBe('Ada')
        ->and($span->getAttribute('style'))->toBe('--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216)');

    // A value that carries a colour span of its own is held to the same pass: its style is
    // rewritten from the name and its hostile declaration never survives.
    $value = (new RichContentRenderer)
        ->mergeTags(['x' => new HtmlString('<span class="oriel-color" data-color="red" style="position:fixed">v</span>')])
        ->render('<p><span data-type="mergeTag" data-id="x"></span></p>');

    expect($value)->not->toContain('position')->and($value)->toContain('--color: oklch(');
});

it('keeps a resized image\'s signed id and re-signs it on display, so a resize never detaches the file', function () {
    Storage::fake('local');
    Storage::disk('local')->put('rich/a.png', 'x');

    $id = FileAttachmentId::encode('local', 'rich/a.png', 'public');
    $html = (new RichContentRenderer)->render('<p><img src="https://expired.test/a.png" data-id="'.$id.'" alt="a" width="320" height="180"></p>');
    $image = tailFind($html, 'img')[0];

    expect($image->getAttribute('width'))->toBe('320')
        ->and($image->getAttribute('height'))->toBe('180')
        ->and($image->getAttribute('src'))->not->toBe('https://expired.test/a.png');
});

// ---------------------------------------------------------------------------
// The belts: the style a colour span carries is one exact shape on one element
// ---------------------------------------------------------------------------

it('drops a style on any element but a colour span, and any style but the two custom properties', function (string $stored) {
    $html = tailRender($stored);

    expect($html)->not->toContain('style=')
        ->and($html)->toContain('x');
})->with([
    'a paragraph' => ['<p style="--color: #fff; --dark-color: #fff">x</p>'],
    'a div' => ['<div style="--color: #fff; --dark-color: #fff">x</div>'],
    'an image' => ['<img src="https://h.test/a.png" alt="x" style="--color: #fff; --dark-color: #fff">'],
    'a link' => ['<a href="https://h.test" style="--color: #fff; --dark-color: #fff">x</a>'],
]);

it('drops a span style that is not exactly the two properties in order', function (string $style) {
    $html = tailRender('<p><span class="oriel-color" data-color="#fff" style="'.$style.'">x</span></p>');

    // The span itself stays, and resolution has already rewritten the one it trusts, so the
    // assertion is that nothing of the hostile text reached the output.
    expect($html)->not->toContain('position')
        ->and($html)->not->toContain('url(')
        ->and($html)->not->toContain('expression')
        ->and($html)->not->toContain('behavior');
})->with([
    'extra declaration' => ['--color: #fff; --dark-color: #fff; position: fixed'],
    'a leading declaration' => ['position: fixed; --color: #fff; --dark-color: #fff'],
    'a url value' => ['--color: url(https://evil.test/x); --dark-color: #fff'],
    'a real property' => ['color: red'],
    'important' => ['--color: #fff !important; --dark-color: #fff'],
    'an expression' => ['--color: expression(alert(1)); --dark-color: #fff'],
]);

it('lets the belt alone hold a colour span that resolution did not touch, which is the backstop', function () {
    // A span with no class is not resolved, so only the sanitizer can stand between the reader and
    // this style. The exact shape passes; the same shape with one extra byte does not.
    $keeps = tailFind(tailRender('<p><span style="--color: #fff; --dark-color: #000">x</span></p>'), 'span')[0];
    $drops = tailFind(tailRender('<p><span style="--color: #fff; --dark-color: #000;;">x</span></p>'), 'span')[0];

    expect($keeps->getAttribute('style'))->toBe('--color: #fff; --dark-color: #000')
        ->and($drops->hasAttribute('style'))->toBeFalse();
});

it('keeps a data-color only where its value is a name or a colour', function (string $value, bool $kept) {
    $span = tailFind(tailRender('<p><span data-color="'.$value.'">x</span></p>'), 'span')[0];

    expect($span->hasAttribute('data-color'))->toBe($kept);
})->with([
    'a name' => ['brand', true],
    'a name with a digit and a dash' => ['brand-2', true],
    'a hex' => ['#0ea5e9', true],
    'a functional colour' => ['oklch(0.5 0.2 30)', true],
    'a quote' => ['a&quot;b', false],
    'a semicolon' => ['a;b', false],
    'a leading digit' => ['1brand', false],
    'a name past thirty-two characters' => [str_repeat('a', 33), false],
]);

it('keeps data-color on a span only', function () {
    $html = tailRender('<p data-color="red">x</p><div data-color="red">y</div>');

    expect($html)->not->toContain('data-color');
});

// ---------------------------------------------------------------------------
// The class filter: four more tokens, each scoped to the element that carries it
// ---------------------------------------------------------------------------

it('lists the alignment classes unchanged and the scoped tokens beside them', function () {
    expect(AlignmentClassSanitizer::ALLOWED)->toBe(['oriel-align-start', 'oriel-align-center', 'oriel-align-end', 'oriel-align-justify'])
        ->and(AlignmentClassSanitizer::SCOPED)->toBe([
            'oriel-lead' => ['div'],
            'oriel-color' => ['span'],
            'oriel-grid' => ['div'],
            'oriel-grid-col' => ['div'],
        ]);
});

it('keeps a scoped token on its element and drops it everywhere else', function (string $stored, string $selector, bool $kept) {
    expect(tailFind(tailRender($stored), $selector))->toHaveCount($kept ? 1 : 0);
})->with([
    'lead on a div' => ['<div class="oriel-lead"><p>x</p></div>', 'div.oriel-lead', true],
    'lead on a paragraph' => ['<p class="oriel-lead">x</p>', '.oriel-lead', false],
    'colour on a span' => ['<p><span class="oriel-color">x</span></p>', 'span.oriel-color', true],
    'colour on a div' => ['<div class="oriel-color">x</div>', '.oriel-color', false],
    'grid on a div' => ['<div class="oriel-grid"><div class="oriel-grid-col"><p>x</p></div></div>', 'div.oriel-grid', true],
    'grid column on a div' => ['<div class="oriel-grid"><div class="oriel-grid-col"><p>x</p></div></div>', 'div.oriel-grid-col', true],
    'grid on a span' => ['<p><span class="oriel-grid">x</span></p>', '.oriel-grid', false],
    'a host utility beside a scoped token' => ['<div class="oriel-lead fixed inset-0"><p>x</p></div>', 'div.fixed', false],
]);

it('still matches a scoped token exactly rather than by prefix', function () {
    expect(tailRender('<div class="oriel-lead-anything"><p>x</p></div>'))->not->toContain('oriel-lead');
});

// ---------------------------------------------------------------------------
// Grid and details
// ---------------------------------------------------------------------------

const TAIL_GRID = '<div class="oriel-grid" data-cols="3" data-from-breakpoint="md"><div class="oriel-grid-col" data-col-span="1"><p>a</p></div><div class="oriel-grid-col" data-col-span="2"><p>b</p></div></div>';

it('keeps a grid with its column count, breakpoint and spans, which is the positive control', function () {
    $html = tailRender(TAIL_GRID);
    $grid = tailFind($html, 'div.oriel-grid')[0];
    $columns = tailFind($html, 'div.oriel-grid-col');

    expect($grid->getAttribute('data-cols'))->toBe('3')
        ->and($grid->getAttribute('data-from-breakpoint'))->toBe('md')
        ->and($columns)->toHaveCount(2)
        ->and($columns[1]->getAttribute('data-col-span'))->toBe('2');
});

it('drops a grid attribute whose value is outside what the stylesheet defines', function (string $attribute, string $value) {
    $html = tailRender('<div class="oriel-grid" '.$attribute.'="'.$value.'"><div class="oriel-grid-col" data-col-span="1"><p>x</p></div></div>');

    expect(tailFind($html, 'div.oriel-grid')[0]->hasAttribute($attribute))->toBeFalse();
})->with([
    'a column count past twelve' => ['data-cols', '13'],
    'zero columns' => ['data-cols', '0'],
    'a negative count' => ['data-cols', '-1'],
    'a count with an injected declaration' => ['data-cols', '3; position: fixed'],
    'a decimal count' => ['data-cols', '2.5'],
    'an unknown breakpoint' => ['data-from-breakpoint', 'evil'],
    'a breakpoint with a quote' => ['data-from-breakpoint', 'md&quot;x'],
]);

it('drops a column span outside one to twelve', function (string $value) {
    $html = tailRender('<div class="oriel-grid" data-cols="2"><div class="oriel-grid-col" data-col-span="'.$value.'"><p>x</p></div></div>');

    expect(tailFind($html, 'div.oriel-grid-col')[0]->hasAttribute('data-col-span'))->toBeFalse();
})->with(['0', '13', '-2', '1; x', '99999']);

it('keeps details with its summary and content div, and strips every other data-type', function () {
    $kept = tailRender('<details><summary>More</summary><div data-type="detailsContent"><p>x</p></div></details>');

    expect(tailFind($kept, 'details > summary'))->toHaveCount(1)
        ->and(tailFind($kept, 'details > div[data-type="detailsContent"]'))->toHaveCount(1);

    $other = tailRender('<div data-type="other"><p>x</p></div><p><span data-type="mergeTag" data-id="a"></span></p>');

    expect($other)->not->toContain('data-type');
});

// ---------------------------------------------------------------------------
// Images: dimensions are attributes with a numeric value, and the alt is user input
// ---------------------------------------------------------------------------

it('keeps an image width and height, which is the positive control', function () {
    $image = tailFind(tailRender('<p><img src="https://h.test/a.png" alt="a" width="300" height="200"></p>'), 'img')[0];

    expect($image->getAttribute('width'))->toBe('300')
        ->and($image->getAttribute('height'))->toBe('200')
        ->and($image->hasAttribute('style'))->toBeFalse();
});

it('keeps a decimal dimension, which a resize can produce', function () {
    expect(tailFind(tailRender('<p><img src="https://h.test/a.png" alt="a" width="300.5"></p>'), 'img')[0]->getAttribute('width'))->toBe('300.5');
});

it('drops an image dimension that is not a plain number of a sane size', function (string $value) {
    $image = tailFind(tailRender('<p><img src="https://h.test/a.png" alt="a" width="'.$value.'" height="'.$value.'"></p>'), 'img')[0];

    expect($image->hasAttribute('width'))->toBeFalse()
        ->and($image->hasAttribute('height'))->toBeFalse()
        ->and($image->getAttribute('src'))->toBe('https://h.test/a.png');
})->with([
    'a page-covering size' => ['100000'],
    'a percentage' => ['100%'],
    'a unit' => ['300px'],
    'an exponent' => ['1e3'],
    'zero' => ['0'],
    'a negative' => ['-5'],
    'an injected declaration' => ['300; position: fixed'],
    'blank' => [''],
    'just past the cap' => ['10001'],
    'a five digit size' => ['99999'],
    'a decimal past the cap' => ['10000.5'],
]);

it('keeps an image dimension on the cap, which is the control for the cap', function () {
    $image = tailFind(tailRender('<p><img src="https://h.test/a.png" alt="a" width="10000" height="1"></p>'), 'img')[0];

    expect($image->getAttribute('width'))->toBe('10000')->and($image->getAttribute('height'))->toBe('1');
});

it('leaves a table cell\'s width to Symfony\'s own list, so only an image is narrowed', function () {
    expect(tailRender('<table><tbody><tr><td width="40">x</td></tr></tbody></table>'))->toContain('width="40"');
});

it('truncates an alt to the 1000 characters v5 allows, and keeps markup in it inert', function () {
    $image = tailFind(tailRender('<p><img src="https://h.test/a.png" alt="'.str_repeat('a', 1500).'"></p>'), 'img')[0];

    expect(mb_strlen($image->getAttribute('alt') ?? ''))->toBe(1000);

    $hostile = tailRender('<p><img src="https://h.test/a.png" alt="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"></p>');

    expect(tailFind($hostile, 'script'))->toBeEmpty()
        ->and(tailFind($hostile, 'img'))->toHaveCount(1);
});

it('counts the alt in characters, so a multibyte alt is not cut in half', function () {
    $image = tailFind(tailRender('<p><img src="https://h.test/a.png" alt="'.str_repeat('é', 1200).'"></p>'), 'img')[0];

    expect(mb_strlen($image->getAttribute('alt') ?? ''))->toBe(1000);
});

it('keeps h4 to h6, highlight and small, which Symfony\'s own list already carried', function () {
    $html = tailRender('<h4>a</h4><h5>b</h5><h6>c</h6><p><mark>m</mark><small>s</small></p>');

    foreach (['h4', 'h5', 'h6', 'mark', 'small'] as $tag) {
        expect(tailFind($html, $tag))->toHaveCount(1, $tag);
    }
});

it('names the attribute sanitizer\'s elements, so a new attribute is a visible decision', function () {
    expect((new ContentAttributeSanitizer)->getSupportedElements())->toBe(['span', 'div', 'img'])
        ->and((new ContentAttributeSanitizer)->getSupportedAttributes())->toBe(['style', 'data-color', 'data-cols', 'data-from-breakpoint', 'data-col-span', 'data-type', 'width', 'height', 'alt']);
});

// ---------------------------------------------------------------------------
// The resize and sticky settings
// ---------------------------------------------------------------------------

it('travels resizableImages only when on', function () {
    expect(tailProps(RichEditor::make('body')->resizableImages()))->toHaveKey('resizableImages', true)
        ->and(tailProps(RichEditor::make('body')))->not->toHaveKey('resizableImages')
        ->and(tailProps(RichEditor::make('body')->resizableImages(false)))->not->toHaveKey('resizableImages')
        ->and(tailProps(RichEditor::make('body')->resizableImages(fn (): bool => true)))->toHaveKey('resizableImages', true);
});

it('travels editableImageAlt only when on, with the image panel\'s labels and nothing for a field that merely attaches', function () {
    $attaches = tailProps(RichEditor::make('body')->toolbarButtons([['attachFiles']])->fileAttachmentsUsing('/a'));
    $alt = tailProps(RichEditor::make('body')->editableImageAlt());
    $resize = tailProps(RichEditor::make('body')->resizableImages());

    // The attaching field ships exactly what it shipped before the tail, which is what keeps
    // every fixture that carries an attachment byte for byte.
    expect($attaches['translations'])->not->toHaveKeys(['imageToolbar', 'imageAlt', 'imageWidth'])
        ->and($attaches)->not->toHaveKey('editableImageAlt')
        ->and($alt)->toHaveKey('editableImageAlt', true)
        ->and($alt['translations'])->toHaveKeys(['imageToolbar', 'imageAlt'])->not->toHaveKey('imageWidth')
        ->and($resize['translations'])->toHaveKeys(['imageToolbar', 'imageWidth'])->not->toHaveKey('imageAlt')
        ->and(tailProps(RichEditor::make('body')->editableImageAlt(false)))->not->toHaveKey('editableImageAlt');
});

it('travels the sticky settings only when set', function () {
    $props = tailProps(RichEditor::make('body')->stickyToolbar()->stickyPanels()->stickyOffset('5rem'));

    expect($props)->toHaveKey('stickyToolbar', true)
        ->and($props)->toHaveKey('stickyPanels', true)
        ->and($props)->toHaveKey('stickyOffset', '5rem');

    $none = tailProps(RichEditor::make('body')->stickyToolbar(false)->stickyPanels(false)->stickyOffset(null));

    expect($none)->not->toHaveKey('stickyToolbar')->not->toHaveKey('stickyPanels')->not->toHaveKey('stickyOffset');
});

it('accepts a length or a custom property as the offset and refuses anything else', function (string $offset, bool $accepted) {
    $field = RichEditor::make('body')->stickyOffset($offset);

    if ($accepted) {
        expect(tailProps($field)['stickyOffset'])->toBe($offset);

        return;
    }

    expect(fn () => tailProps($field))->toThrow(InvalidArgumentException::class, 'stickyOffset');
})->with([
    'rem' => ['4rem', true],
    'px' => ['64px', true],
    'a decimal' => ['2.5rem', true],
    'a bare zero' => ['0', true],
    'a custom property' => ['var(--topbar-height)', true],
    'an injected declaration' => ['4rem; position: fixed', false],
    'a calc' => ['calc(1px + 2px)', false],
    'a url' => ['url(x)', false],
    'a custom property with a fallback' => ['var(--x, 1px)', false],
    'words' => ['big', false],
]);

it('evaluates the sticky settings as closures', function () {
    $props = tailProps(RichEditor::make('body')->stickyToolbar(fn (): bool => true)->stickyOffset(fn (): string => '3rem'));

    expect($props)->toHaveKey('stickyToolbar', true)->toHaveKey('stickyOffset', '3rem');
});

// ---------------------------------------------------------------------------
// The upload message, and the members refused by name
// ---------------------------------------------------------------------------

it('lets the field word its uploading line, and ships the language file\'s otherwise', function () {
    $default = tailProps(RichEditor::make('body')->toolbarButtons([['attachFiles']])->fileAttachmentsUsing('/a'))['translations']['attaching'];
    $set = tailProps(RichEditor::make('body')->toolbarButtons([['attachFiles']])->fileAttachmentsUsing('/a')->uploadingFileMessage('One moment'))['translations']['attaching'];
    $closure = tailProps(RichEditor::make('body')->toolbarButtons([['attachFiles']])->fileAttachmentsUsing('/a')->uploadingFileMessage(fn (): string => 'Hang on'))['translations']['attaching'];

    expect($default)->toBe('Attaching :name')
        ->and($set)->toBe('One moment')
        ->and($closure)->toBe('Hang on')
        ->and(RichEditor::make('body')->uploadingFileMessage(null)->getUploadingFileMessage())->toBe('Attaching :name');
});

it('refuses each member the tail leaves out, by name and with its ground', function (string $method, string $fragment) {
    expect(fn () => RichEditor::make('body')->{$method}([]))
        ->toThrow(InvalidArgumentException::class, 'RichEditor::'.$method.'() is not carried on rich editor "body"')
        ->and(fn () => RichEditor::make('body')->{$method}([]))
        ->toThrow(InvalidArgumentException::class, $fragment);
})->with([
    ['customBlocks', 'custom block'],
    ['customBlocksGrid', 'custom block'],
    ['minimalCustomBlockControls', 'custom block'],
    ['searchableCustomBlocks', 'custom block'],
    ['mentions', 'provider contract'],
    ['plugins', 'plugin seam'],
    ['tools', 'plugin seam'],
    ['floatingToolbars', 'docked'],
    ['runCommands', 'live editor'],
    ['json', 'compound'],
    ['linkProtocols', 'security boundary'],
    ['preventFileAttachmentPathTampering', 'cannot be forged'],
    ['saveUploadedFileAttachmentUsing', 'application\'s own route'],
    ['saveFileAttachmentFromAnotherRecordUsing', 'names a file'],
    ['getFileAttachmentUrlFromAnotherRecordUsing', 'names a file'],
]);

it('refuses the custom blocks tool and the mention vocabulary the same way a toolbar names them', function () {
    expect(fn () => RichEditor::make('body')->toolbarButtons([['customBlocks']]))
        ->toThrow(InvalidArgumentException::class, 'customBlocks');
});

// ---------------------------------------------------------------------------
// Found by the adversarial review (ADR-0128): each pinned red first
// ---------------------------------------------------------------------------

it('reads a nested table once, and in time proportional to its depth', function () {
    $nested = fn (int $depth): string => str_repeat('<table><tr><td>x', $depth).str_repeat('</td></tr></table>', $depth);

    // The review's n=2 repro read "x x\nx": the inner row was collected by the outer table's
    // descendant query and again by the recursion, doubling per level.
    expect((new RichContentRenderer)->toText($nested(2)))->toBe('x x');

    $start = hrtime(true);
    $text = (new RichContentRenderer)->toText($nested(30));

    expect(strlen($text))->toBeLessThan(200)
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('keeps the tail of a document the colour pass grows, rather than cutting it off', function () {
    $span = static fn (int $n): string => '<p>Word '.$n.' <span class="oriel-color" data-color="red">hot '.$n.'</span></p>';
    $stored = implode('', array_map($span, range(1, 168))).'<p>THE-END</p>';

    expect(strlen($stored))->toBeLessThan(20_000);

    $html = tailRender($stored);

    // Colours are given up before content is: the end of the document survives the growth.
    expect($html)->toContain('THE-END')
        ->and(strlen($html))->toBeLessThanOrEqual(20_000)
        // POSITIVE CONTROL: with room to spare, a span is coloured.
        ->and(tailRender($span(1)))->toContain('--color: oklch(');
});

it('reads a data-color exactly as the editor does, so a padded name paints nothing', function (string $name) {
    $html = tailRender('<p><span class="oriel-color" data-color="'.$name.'">x</span></p>');
    $span = tailFind($html, 'span')[0];

    expect($span->hasAttribute('style'))->toBeFalse()
        ->and($span->hasAttribute('data-color'))->toBeFalse();
})->with([
    'a leading space' => [' red'],
    'a trailing tab' => ['red&#9;'],
    'a padded functional colour' => ['rgb(1 2 3) '],
]);

it('keeps the one trailing semicolon Tiptap writes after a colour span\'s style, and no other', function (string $style, bool $kept) {
    $span = tailFind(tailRender('<p><span style="'.$style.'">x</span></p>'), 'span')[0];

    expect($span->hasAttribute('style'))->toBe($kept);
})->with([
    'the exact pair' => ['--color: #fff; --dark-color: #000', true],
    'the pair with Tiptap\'s semicolon' => ['--color: #fff; --dark-color: #000;', true],
    'two semicolons' => ['--color: #fff; --dark-color: #000;;', false],
    'a semicolon and a declaration' => ['--color: #fff; --dark-color: #000; position: fixed', false],
    'a trailing space after the semicolon' => ['--color: #fff; --dark-color: #000; ', false],
]);

it('drops each element that changes how a downstream reader parses what follows, and the tail a never-closing one swallows stays absent', function (string $element, bool $closes) {
    $html = tailRender('<p>before</p>'.$element.'<p>after</p>');

    // `plaintext` never closes, so the parser puts everything after it inside it and the drop takes
    // that too; the output is what matters, and it no longer carries an element a downstream reader
    // (a mail, a page rendered on the server) would let swallow its own footer.
    expect($html)->not->toContain(strtolower(strtok(ltrim($element, '<'), '> ')))
        ->and($html)->toContain('before')
        ->and(str_contains($html, 'after'))->toBe($closes);
})->with([
    'plaintext' => ['<plaintext>swallowed', false],
    'xmp' => ['<xmp>raw</xmp>', true],
    'listing' => ['<listing>raw</listing>', true],
    'template' => ['<template><p>t</p></template>', true],
    'marquee' => ['<marquee>moving</marquee>', true],
]);

it('renders a toolbar element beside the dropped ones, which is the control', function () {
    expect(tailRender('<pre><code>kept</code></pre><blockquote><p>q</p></blockquote>'))->toContain('<pre>')->toContain('<blockquote>');
});

// ---------------------------------------------------------------------------
// toText()
// ---------------------------------------------------------------------------

it('extracts plain text with blocks on their own lines and a blank line between paragraphs', function () {
    $text = (new RichContentRenderer)->toText('<h2>Title</h2><p>First <strong>bold</strong> line.</p><p>Second.</p><ul><li><p>one</p></li><li><p>two</p></li></ul>');

    expect($text)->toBe("Title\n\nFirst bold line.\n\nSecond.\n\none\ntwo");
});

it('turns a hard break into a newline and a table into tab-separated rows', function () {
    $text = (new RichContentRenderer)->toText('<p>a<br>b</p><table><tbody><tr><th><p>H1</p></th><th><p>H2</p></th></tr><tr><td><p>c</p></td><td><p>d</p></td></tr></tbody></table>');

    expect($text)->toBe("a\nb\n\nH1\tH2\nc\td");
});

it('carries nothing hostile into the text, because it reads what the belts left', function () {
    $text = (new RichContentRenderer)->toText('<p>safe</p><script>alert(1)</script><style>body{display:none}</style><p onclick="x()">also</p>');

    expect($text)->toBe("safe\n\nalso");
});

it('resolves merge tags into the text as v5 flattens them, and leaves an unmapped tag empty', function () {
    $renderer = (new RichContentRenderer)->mergeTags(['name' => 'Ada']);

    expect($renderer->toText('<p>Hello <span data-type="mergeTag" data-id="name"></span>, <span data-type="mergeTag" data-id="gone"></span>bye</p>'))
        ->toBe('Hello Ada, bye');
});

it('decodes entities once and keeps the summary and the content of a details block', function () {
    $text = (new RichContentRenderer)->toText('<p>a &amp; b &lt;c&gt;</p><details><summary>More</summary><div data-type="detailsContent"><p>inside</p></div></details>');

    expect($text)->toBe("a & b <c>\n\nMore\n\ninside");
});

it('answers blank for blank content', function () {
    expect((new RichContentRenderer)->toText(''))->toBe('')
        ->and((new RichContentRenderer)->toText('   '))->toBe('')
        ->and((new RichContentRenderer)->toText('<p></p>'))->toBe('');
});

it('reads the same 20,000-byte window the display door reads', function () {
    $text = (new RichContentRenderer)->toText('<p>'.str_repeat('a', 30_000).'</p>');

    expect(strlen($text))->toBeLessThanOrEqual(20_000);
});
