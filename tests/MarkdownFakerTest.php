<?php

declare(strict_types=1);

use Dom\HTMLDocument;
use Faker\Factory;
use Illuminate\Support\Traits\Macroable;
use Oriel\Oriel\Markdown\MarkdownFaker;
use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

/**
 * `MarkdownFaker`: a near-verbatim port of v5's, since every concept it generates is plain
 * CommonMark/GFM, which `MarkdownRenderer` already renders. `toRenderedHtml()` is new against v5:
 * it exists so hostile mode (D1, Oriel's own addition) can prove the belt strips what it generates.
 */
it('generates a heading with the right number of leading #s at every level, 1 through 6', function (int $level) {
    $markdown = (new MarkdownFaker(Factory::create()))->heading($level)->toString();

    expect($markdown)->toMatch('/^'.str_repeat('#', $level).' \S/')
        ->and($markdown)->not->toStartWith(str_repeat('#', $level + 1));
})->with([1, 2, 3, 4, 5, 6]);

it('rejects a heading level outside 1 to 6', function () {
    expect(fn () => (new MarkdownFaker(Factory::create()))->heading(7))
        ->toThrow(InvalidArgumentException::class, 'between 1 and 6');
});

it('generates paragraphs with every mark markdown carries, and links', function () {
    $markdown = (new MarkdownFaker(Factory::create()))
        ->paragraphs(1, links: true, bold: true, italic: true, strike: true, code: true)
        ->toString();

    expect($markdown)->toContain('**')
        ->and($markdown)->toContain('~~')
        ->and($markdown)->toContain('`')
        ->and($markdown)->toMatch('/\[[^]]+]\(http/');
});

it('rejects a negative paragraph count', function () {
    expect(fn () => (new MarkdownFaker(Factory::create()))->paragraphs(-1))
        ->toThrow(InvalidArgumentException::class);
});

it('generates bullet and ordered list markers', function () {
    $bullet = (new MarkdownFaker(Factory::create()))->bulletList(3)->toString();
    $ordered = (new MarkdownFaker(Factory::create()))->orderedList(2)->toString();

    expect(substr_count($bullet, "\n- ") + (str_starts_with($bullet, '- ') ? 1 : 0))->toBe(3)
        ->and(substr_count($ordered, "\n1. ") + (str_starts_with($ordered, '1. ') ? 1 : 0))->toBe(2);
});

it('rejects a list smaller than its floor', function () {
    expect(fn () => (new MarkdownFaker(Factory::create()))->bulletList(0))->toThrow(InvalidArgumentException::class);
});

it('generates a blockquote of the requested paragraph count', function () {
    $markdown = (new MarkdownFaker(Factory::create()))->blockquote(2)->toString();

    expect(substr_count($markdown, '> '))->toBe(2);
});

it('fences a code block long enough to survive a language name or content carrying backticks', function () {
    // v5's own info-string shape: a space before the language, which CommonMark trims regardless.
    $plain = (new MarkdownFaker(Factory::create()))->codeBlock('php', 'echo 1;')->toString();
    expect($plain)->toBe("``` php\necho 1;\n```");

    $tricky = (new MarkdownFaker(Factory::create()))->codeBlock(code: "```\nnested\n```")->toString();
    expect($tricky)->toStartWith('````');
});

it('generates a horizontal rule and a hard break, creating a paragraph to carry the break if none exists', function () {
    expect((new MarkdownFaker(Factory::create()))->horizontalRule()->toString())->toBe('---');

    $markdown = (new MarkdownFaker(Factory::create()))->hardBreak()->toString();
    expect($markdown)->toContain("  \n");
});

it('generates a GFM pipe table with a header separator row', function () {
    // rows counts the header, as v5's own table() counts it: 3 total rows is a header, the
    // separator markdown itself requires, and 2 data rows, 4 lines in all.
    $markdown = (new MarkdownFaker(Factory::create()))->table(columns: 3, rows: 3)->toString();
    $lines = explode("\n", $markdown);

    expect($lines)->toHaveCount(4)
        ->and($lines[1])->toBe('| --- | --- | --- |');
});

it('rejects a table smaller than its floor', function () {
    expect(fn () => (new MarkdownFaker(Factory::create()))->table(0, 2))->toThrow(InvalidArgumentException::class);
});

it('generates an image, escaping markdown-significant characters in the alt text', function () {
    $markdown = (new MarkdownFaker(Factory::create()))->image(url: 'https://example.com/a.png', alt: 'A [bracket]')->toString();

    expect($markdown)->toBe('![A \\[bracket\\]](<https://example.com/a.png>)');
});

// ---------------------------------------------------------------------------
// Article assembly
// ---------------------------------------------------------------------------

it('builds an article as a plain paragraph introduction plus headed sections', function () {
    $markdown = (new MarkdownFaker(Factory::create()))->article(depth: 2)->toString();

    expect($markdown)->toContain('## ')->and($markdown)->toContain('### ');
});

it('rejects an article depth outside 1 to 5', function () {
    expect(fn () => (new MarkdownFaker(Factory::create()))->article(depth: 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new MarkdownFaker(Factory::create()))->article(depth: 6))->toThrow(InvalidArgumentException::class);
});

// ---------------------------------------------------------------------------
// Rendering, seeding, extension, and the field accepted for API symmetry
// ---------------------------------------------------------------------------

it('renders through MarkdownRenderer, and accepts an overridden one via renderUsing()', function () {
    $faker = (new MarkdownFaker(Factory::create()))->paragraphs(1);

    expect($faker->toRenderedHtml())->toContain('<p>');

    $custom = new MarkdownRenderer;
    expect($faker->renderUsing($custom)->toRenderedHtml())->toBe($custom->render($faker->toString()));
});

it('accepts a field for symmetry with orielRichContent(), even though nothing reads it today', function () {
    $field = MarkdownEditor::make('body');

    expect((new MarkdownFaker(Factory::create(), $field))->field($field)->paragraphs(1)->toString())->toBeString();
});

it('is reproducible under a seeded generator', function () {
    $build = function (): string {
        $faker = Factory::create();
        $faker->seed(777);

        return (new MarkdownFaker($faker))->article(depth: 2)->table()->image()->toString();
    };

    expect($build())->toBe($build());
});

it('is macroable', function () {
    MarkdownFaker::macro('shout', fn (): static => $this->paragraphs(1));

    expect((new MarkdownFaker(Factory::create()))->shout()->toString())->not->toBeEmpty();

    expect(class_uses_recursive(MarkdownFaker::class))->toContain(Macroable::class);
});

// ---------------------------------------------------------------------------
// Hostile mode (D1): markdown's own hostile shapes
// ---------------------------------------------------------------------------

it('generates none of the hostile catalogue by default', function () {
    $markdown = (new MarkdownFaker(Factory::create()))->article()->toString();

    foreach (['<script', 'onerror=', 'javascript:'] as $needle) {
        expect($markdown)->not->toContain($needle);
    }
});

it('mixes a raw HTML block into toString() (the positive control), and the parser escapes it to literal text', function () {
    $faker = (new MarkdownFaker(Factory::create()))->hostile()->paragraphs(1);

    expect($faker->toString())->toContain('<script>alert(1)</script>');
    expect($faker->toRenderedHtml())->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($faker->toRenderedHtml())->not->toContain('<script>');
});

it('mixes raw inline HTML into toString(), and the parser escapes it too', function () {
    $faker = (new MarkdownFaker(Factory::create()))->hostile()->paragraphs(1);

    expect($faker->toString())->toContain('<img src="x" onerror="alert(1)">');

    // Not "no <img>" outright: the hostile catalogue also carries a real markdown image (below),
    // which legitimately renders one. This raw, inline one is parsed as text, so its onerror
    // never becomes a live attribute on anything in the document.
    $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$faker->toRenderedHtml().'</body>', LIBXML_NOERROR);
    expect(iterator_to_array($document->querySelectorAll('[onerror]')))->toBeEmpty();
});

it('mixes a javascript: link target into toString(), stripped by the parser\'s unsafe-link rule', function () {
    $faker = (new MarkdownFaker(Factory::create()))->hostile()->paragraphs(1);

    expect($faker->toString())->toContain('[hostile link](javascript:alert(1))');

    $rendered = $faker->toRenderedHtml();
    expect($rendered)->toContain('hostile link')->and($rendered)->not->toContain('javascript:');
});

it('mixes a javascript: image target into toString(), stripped the same way', function () {
    $faker = (new MarkdownFaker(Factory::create()))->hostile()->paragraphs(1);

    expect($faker->toString())->toContain('![hostile image](javascript:alert(1))');

    $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$faker->toRenderedHtml().'</body>', LIBXML_NOERROR);

    foreach ($document->querySelectorAll('img') as $image) {
        expect((string) $image->getAttribute('src'))->not->toContain('javascript:');
    }
});

it('leaves hostile mode off by default, and toggles off again when passed false', function () {
    expect((new MarkdownFaker(Factory::create()))->paragraphs(1)->toString())->not->toContain('<script');

    $faker = (new MarkdownFaker(Factory::create()))->hostile()->hostile(false);
    expect($faker->paragraphs(1)->toString())->not->toContain('<script');
});
