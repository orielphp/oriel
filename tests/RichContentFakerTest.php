<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;
use Faker\Factory;
use Illuminate\Support\Traits\Macroable;
use Oriel\Oriel\RichContent\FileAttachmentId;
use Oriel\Oriel\RichContent\RichContentFaker;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

/**
 * `RichContentFaker`: v5's faker ported onto ADR-0057's HTML-string state. `toHtml()` is the
 * unsanitized stored value; `toRenderedHtml()` is the display door, `RichContentRenderer`, both
 * belts included (ADR-0057 D5, ADR-0110). The hostile catalogue (D1, Oriel's own addition) proves
 * faked content actually reaches those belts, which v5's own well-formed-only fakers never do.
 */
function richDocument(string $html): HTMLDocument
{
    return HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);
}

/** @return list<Element> */
function richElements(string $html, string $selector): array
{
    return iterator_to_array(richDocument($html)->querySelectorAll($selector));
}

// ---------------------------------------------------------------------------
// Block content
// ---------------------------------------------------------------------------

it('generates headings at the levels the editor is configured for, and refuses the rest', function () {
    $faker = new RichContentFaker(Factory::create());

    expect(richElements($faker->heading(1)->toHtml(), 'h1'))->toHaveCount(1);
    expect(richElements((new RichContentFaker(Factory::create()))->heading(3)->toHtml(), 'h3'))->toHaveCount(1);

    expect(fn () => (new RichContentFaker(Factory::create()))->heading(4))
        ->toThrow(InvalidArgumentException::class, 'between 1 and 3');
});

it('generates paragraphs with every mark the editor carries', function () {
    $html = (new RichContentFaker(Factory::create()))
        ->paragraphs(2, links: true, bold: true, italic: true, underline: true, strike: true, subscript: true, superscript: true, code: true)
        ->toHtml();

    $document = richDocument($html);

    expect($document->querySelectorAll('p'))->toHaveCount(2)
        ->and($document->querySelectorAll('strong'))->toHaveCount(2)
        ->and($document->querySelectorAll('em'))->toHaveCount(2)
        ->and($document->querySelectorAll('u'))->toHaveCount(2)
        ->and($document->querySelectorAll('s'))->toHaveCount(2)
        ->and($document->querySelectorAll('sub'))->toHaveCount(2)
        ->and($document->querySelectorAll('sup'))->toHaveCount(2)
        ->and($document->querySelectorAll('code'))->toHaveCount(2)
        ->and($document->querySelectorAll('a'))->toHaveCount(2);
});

it('rejects a negative paragraph count', function () {
    expect(fn () => (new RichContentFaker(Factory::create()))->paragraphs(-1))
        ->toThrow(InvalidArgumentException::class);
});

it('generates bullet and ordered lists as <li><p>, the editor\'s own list-item shape', function () {
    $bullet = (new RichContentFaker(Factory::create()))->bulletList(4)->toHtml();
    $ordered = (new RichContentFaker(Factory::create()))->orderedList(2)->toHtml();

    expect(richElements($bullet, 'ul > li > p'))->toHaveCount(4)
        ->and(richElements($ordered, 'ol > li > p'))->toHaveCount(2);
});

it('generates a blockquote of the requested paragraph count', function () {
    $html = (new RichContentFaker(Factory::create()))->blockquote(2)->toHtml();

    expect(richElements($html, 'blockquote > p'))->toHaveCount(2);
});

it('generates a code block, with a language class only when a language is given', function () {
    $withLanguage = (new RichContentFaker(Factory::create()))->codeBlock('php', 'echo 1;')->toHtml();
    $withoutLanguage = (new RichContentFaker(Factory::create()))->codeBlock()->toHtml();

    expect($withLanguage)->toContain('<pre><code class="language-php">echo 1;</code></pre>')
        ->and(richElements($withoutLanguage, 'pre > code'))->toHaveCount(1)
        ->and($withoutLanguage)->not->toContain('class=');
});

it('generates a horizontal rule and a hard break, creating a paragraph to carry the break if none exists', function () {
    expect((new RichContentFaker(Factory::create()))->horizontalRule()->toHtml())->toContain('<hr>');

    $html = (new RichContentFaker(Factory::create()))->hardBreak()->toHtml();

    expect(richElements($html, 'p > br'))->toHaveCount(1);
});

it('generates a table whose whole first row is header cells, as v5\'s own table() builds it', function () {
    $html = (new RichContentFaker(Factory::create()))->table(columns: 3, rows: 2)->toHtml();
    $document = richDocument($html);

    expect($document->querySelectorAll('table tr'))->toHaveCount(2)
        ->and($document->querySelectorAll('table tr:first-child th'))->toHaveCount(3)
        ->and($document->querySelectorAll('table tr:first-child td'))->toHaveCount(0)
        ->and($document->querySelectorAll('table tr:last-child td'))->toHaveCount(3);
});

it('rejects a table or list smaller than its floor', function () {
    expect(fn () => (new RichContentFaker(Factory::create()))->table(0, 2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new RichContentFaker(Factory::create()))->bulletList(0))->toThrow(InvalidArgumentException::class);
});

it('generates an image with no width or height attribute, matching what setImage() actually writes', function () {
    $html = (new RichContentFaker(Factory::create()))->image(url: 'https://example.com/a.png', alt: 'A photo')->toHtml();

    expect($html)->toBe('<p><img src="https://example.com/a.png" alt="A photo"></p>');

    $defaulted = (new RichContentFaker(Factory::create()))->image()->toHtml();
    expect($defaulted)->toContain('https://picsum.photos/seed/');
});

// ---------------------------------------------------------------------------
// Attachments and merge tags
// ---------------------------------------------------------------------------

it('generates a file attachment id that FileAttachmentId itself decodes, honest under ADR-0110', function () {
    $html = (new RichContentFaker(Factory::create()))->fileAttachment('public', 'attachments/a.png', 'private')->toHtml();
    $image = richElements($html, 'img')[0];

    expect(FileAttachmentId::decode($image->getAttribute('data-id')))
        ->toBe(['disk' => 'public', 'path' => 'attachments/a.png', 'visibility' => 'private']);
});

it('draws a merge tag from the field\'s own vocabulary, and refuses when none is configured', function () {
    $field = RichEditor::make('body')->mergeTags(['name' => 'Full name']);
    $html = (new RichContentFaker(Factory::create(), $field))->mergeTags(2)->toHtml();

    expect(substr_count($html, 'data-type="mergeTag" data-id="name"'))->toBe(2);

    expect(fn () => (new RichContentFaker(Factory::create()))->mergeTag())
        ->toThrow(LogicException::class, 'No merge tags are configured');
});

it('changes the merge tag vocabulary through field(), resetting any cached renderer', function () {
    $faker = (new RichContentFaker(Factory::create()))->field(RichEditor::make('body')->mergeTags(['a' => 'A']));

    expect($faker->mergeTag()->toHtml())->toContain('data-id="a"');
});

it('takes an explicit merge tag id without consulting the field', function () {
    $html = (new RichContentFaker(Factory::create()))->mergeTag('explicit')->toHtml();

    expect($html)->toContain('data-id="explicit"');
});

// ---------------------------------------------------------------------------
// Alignment
// ---------------------------------------------------------------------------

it('applies one of the four alignment classes to a random heading or paragraph', function () {
    $html = (new RichContentFaker(Factory::create()))->heading()->paragraphs(2)->textAlignment('center')->toHtml();

    expect(substr_count($html, 'class="oriel-align-center"'))->toBe(1);
});

it('creates a paragraph to align when none exists yet', function () {
    $html = (new RichContentFaker(Factory::create()))->textAlignment('start')->toHtml();

    expect($html)->toContain('<p class="oriel-align-start">');
});

it('rejects an alignment outside the four the editor supports', function () {
    expect(fn () => (new RichContentFaker(Factory::create()))->textAlignment('top'))
        ->toThrow(InvalidArgumentException::class);
});

// ---------------------------------------------------------------------------
// Refusals: concepts Oriel's rich editor does not have (ADR-0057 Filed)
// ---------------------------------------------------------------------------

it('refuses every member built on a concept the rich editor does not have', function (string $method, string $fragment) {
    $faker = new RichContentFaker(Factory::create());

    expect(fn () => $faker->{$method}())->toThrow(LogicException::class, $fragment);
})->with([
    ['lead', 'lead paragraph style'],
    ['textColor', 'text color mark'],
    ['mention', 'mentions'],
    ['mentions', 'mentions'],
    ['customBlock', 'custom blocks'],
    ['grid', 'grid node'],
    ['details', 'details node'],
    ['block', 'node tree'],
    ['inline', 'node tree'],
    ['toArray', 'JSON storage mode'],
    ['toValue', 'JSON storage mode'],
    ['toText', 'plain-text extraction'],
]);

// ---------------------------------------------------------------------------
// Article assembly
// ---------------------------------------------------------------------------

it('builds an article as a plain paragraph introduction plus headed sections, not a lead', function () {
    $html = (new RichContentFaker(Factory::create()))->article()->toHtml();

    expect(richElements($html, 'h2'))->not->toBeEmpty()
        ->and($html)->not->toContain('<lead>')
        ->and(richElements($html, 'p'))->not->toBeEmpty();
});

it('rejects an article depth outside 1 to 5', function () {
    expect(fn () => (new RichContentFaker(Factory::create()))->article(depth: 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new RichContentFaker(Factory::create()))->article(depth: 6))->toThrow(InvalidArgumentException::class);
});

it('throws, rather than silently mis-render, once a deep article would need a heading level the editor lacks', function () {
    // depth 3 nests to heading level 4, one past the editor's h1-h3 ceiling: a recorded
    // divergence from v5, whose document model has levels up to h6.
    expect(fn () => (new RichContentFaker(Factory::create()))->article(depth: 3))
        ->toThrow(InvalidArgumentException::class, 'between 1 and 3');
});

// ---------------------------------------------------------------------------
// Rendering, seeding, and extension
// ---------------------------------------------------------------------------

it('renders through RichContentRenderer by default, and through an overridden renderer via renderUsing()', function () {
    $faker = (new RichContentFaker(Factory::create()))
        ->field(RichEditor::make('body')->mergeTags(['name' => 'Full name']))
        ->mergeTag('name');

    // No map configured: the tag is left unresolved, and belt 1's allow-list (which has no
    // data-* attribute on span) then strips it down to an empty element, same as any other
    // attribute it does not know.
    expect(richElements($faker->toRenderedHtml(), 'span'))->toHaveCount(1);

    $resolved = (clone $faker)->renderUsing((new RichContentRenderer)->mergeTags(['name' => 'Ada']))->toRenderedHtml();
    expect($resolved)->toContain('Ada')->and($resolved)->not->toContain('data-type="mergeTag"');
});

it('is reproducible under a seeded generator', function () {
    $build = function (): string {
        $faker = Factory::create();
        $faker->seed(4242);

        return (new RichContentFaker($faker))->article(depth: 2)->table()->image()->toHtml();
    };

    expect($build())->toBe($build());
});

it('is macroable', function () {
    RichContentFaker::macro('shout', fn (): static => $this->paragraphs(1));

    expect((new RichContentFaker(Factory::create()))->shout()->toHtml())->toContain('<p>');

    expect(class_uses_recursive(RichContentFaker::class))->toContain(Macroable::class);
});

// ---------------------------------------------------------------------------
// Hostile mode (D1): the belts' whole catalogue, one entry per line
// ---------------------------------------------------------------------------

dataset('rich hostile catalogue', [
    'a <script> element' => ['<script>alert(1)</script>', fn (HTMLDocument $rendered) => iterator_to_array($rendered->querySelectorAll('script'))],
    'an on* handler attribute' => ['onerror="alert(1)"', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('img')),
        fn (Element $img): bool => $img->getAttribute('onerror') !== null,
    )],
    'a javascript: link' => ['href="javascript:alert(1)"', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('a')),
        fn (Element $a): bool => $a->getAttribute('href') !== null && str_starts_with($a->getAttribute('href'), 'javascript:'),
    )],
    'a style attribute' => ['style="position:fixed', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('*')),
        fn (Element $node): bool => $node->getAttribute('style') !== null,
    )],
    'a class outside the four alignment tokens' => ['class="not-an-alignment-class"', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('*')),
        fn (Element $node): bool => $node->getAttribute('class') !== null && ! str_starts_with($node->getAttribute('class'), 'oriel-align-'),
    )],
    'srcset' => ['srcset=', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('img')),
        fn (Element $img): bool => $img->getAttribute('srcset') !== null,
    )],
    'a data: media source' => ['src="data:image', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('img')),
        fn (Element $img): bool => str_starts_with((string) $img->getAttribute('src'), 'data:'),
    )],
    'a javascript: media source' => ['src="javascript:alert(1)" alt="hostile"', fn (HTMLDocument $rendered) => array_filter(
        iterator_to_array($rendered->querySelectorAll('img')),
        fn (Element $img): bool => str_starts_with((string) $img->getAttribute('src'), 'javascript:'),
    )],
    'an <iframe>' => ['<iframe', fn (HTMLDocument $rendered) => iterator_to_array($rendered->querySelectorAll('iframe'))],
    'an <svg onload>' => ['<svg onload', fn (HTMLDocument $rendered) => iterator_to_array($rendered->querySelectorAll('svg'))],
]);

it('generates none of the hostile catalogue by default', function () {
    $html = (new RichContentFaker(Factory::create()))->article()->toHtml();

    foreach (['<script', 'onerror=', 'javascript:', 'style=', 'srcset=', 'data:image', '<iframe', '<svg'] as $needle) {
        expect($html)->not->toContain($needle);
    }
});

it('mixes each hostile catalogue entry into toHtml() (the positive control), and strips it from toRenderedHtml()', function (string $needle, Closure $selector) {
    $faker = (new RichContentFaker(Factory::create()))->hostile()->paragraphs(1);

    $stored = $faker->toHtml();
    expect($stored)->toContain($needle);

    $rendered = $faker->toRenderedHtml();
    expect($selector(richDocument($rendered)))->toBeEmpty();
})->with('rich hostile catalogue');

it('leaves hostile mode off by default, and toggles off again when passed false', function () {
    $faker = new RichContentFaker(Factory::create());
    expect($faker->toHtml())->not->toContain('<script');

    $faker->hostile()->hostile(false);
    expect($faker->paragraphs(1)->toHtml())->not->toContain('<script');
});
