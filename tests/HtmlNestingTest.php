<?php

declare(strict_types=1);

use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\RichContent\HtmlNesting;
use Oriel\Oriel\RichContent\RichContentRenderer;

// Each shape nests 100,000 elements a parser builds while hiding its closes from a naive count. One
// of them reaching the sanitizer overflows the stack and ends the process, so a pass is the proof.
it('cuts a hostile nesting before any parser sees it, however the closes are disguised', function (string $unit) {
    $html = '<p>first</p>'.str_repeat($unit, 100_000);

    $started = hrtime(true);
    $out = (new RichContentRenderer)->render($html);

    expect($out)->toStartWith('<p>first</p>')
        ->and(substr_count(HtmlNesting::cut($html), '<'))->toBeLessThan(5 * HtmlNesting::MAX_DEPTH)
        ->and((hrtime(true) - $started) / 1e6)->toBeLessThan(1500);
})->with([
    'plain divs' => ['<div>'],
    'a close inside a quoted attribute' => ['<div title="</div>">'],
    'a close inside a single-quoted attribute' => ["<div title='</div>'>"],
    'a quote in an unquoted value' => ['<div a=x"></div>'],
    'a vertical tab in the tag name' => ["<div\x0bx></div>"],
    'a close inside a textarea' => ['<div><textarea></div></textarea>'],
    'a close inside a comment' => ['<div><!-- </div> -->'],
    'a stray close of another name' => ['<div></span>'],
    'an element inside svg the parser keeps open' => ['<svg><source>'],
    'table cells with implied rows' => ['<table><td>'],
]);

it('keeps a long flat document and a deep editor list whole, which is the control', function () {
    $flat = str_repeat('<p>a <strong>b</strong> <a href="https://x.test/?a=1&amp;b=2" target="_blank">c</a><br></p>', 4_000).'<p>THE-END</p>';
    $list = str_repeat('<ul><li><p>x</p>', 100).'<p>DEEP</p>'.str_repeat('</li></ul>', 100);

    expect(HtmlNesting::cut($flat))->toBe($flat)
        ->and(HtmlNesting::cut($list))->toBe($list)
        ->and((new RichContentRenderer)->render($flat))->toContain('THE-END')
        ->and((new RichContentRenderer)->render($list))->toContain('DEEP');
});

it('cuts at the tag that would open one element past the bound, and not before', function () {
    $at = str_repeat('<div>', HtmlNesting::MAX_DEPTH);

    expect(HtmlNesting::cut($at.'x'))->toBe($at.'x')
        ->and(HtmlNesting::cut($at.'<div>x'))->toBe($at);
});

// The converter's own bounds (100 blocks, 1000 delimiters) still let both together pass 512.
it('bounds the nesting markdown converts to before its sanitizer walks it', function () {
    $html = (new MarkdownRenderer)->render("first\n\n".str_repeat('> ', 600).str_repeat('*a ', 500).'x'.str_repeat(' a*', 500));

    expect($html)->toStartWith('<p>first</p>')
        ->and(substr_count($html, '<blockquote>') + substr_count($html, '<p>') - 1 + substr_count($html, '<em>'))->toBe(HtmlNesting::MAX_DEPTH)
        // POSITIVE CONTROL: a shallow quote converts whole.
        ->and(substr_count((new MarkdownRenderer)->render(str_repeat('> ', 5).'x'), '<blockquote>'))->toBe(5);
});

// league/commonmark recurses once per level while it builds and renders, so each shape below ended
// the process before any sanitizer ran. A pass is the proof, as above.
it('bounds hostile markdown nesting at the converter', function (string $markdown) {
    $started = hrtime(true);
    $html = (new MarkdownRenderer)->render("first\n\n".$markdown);

    expect($html)->toStartWith('<p>first</p>')
        ->and((hrtime(true) - $started) / 1e6)->toBeLessThan(3000);
})->with([
    'emphasis' => [str_repeat('*a ', 20_000).'x'.str_repeat(' a*', 20_000)],
    'emphasis across lines' => [str_repeat("*a\n", 20_000).'x'.str_repeat("\na*", 20_000)],
    'strikethrough' => [str_repeat('~~a ', 20_000).'x'.str_repeat(' a~~', 20_000)],
    'one long run' => [str_repeat('*', 50_000).'x'.str_repeat('*', 50_000)],
    'blockquotes' => [str_repeat('> ', 50_000).'x'],
    'bullet lists' => [str_repeat('- ', 50_000).'x'],
    'ordered lists' => [str_repeat('1. ', 50_000).'x'],
    'quotes and lists mixed' => [str_repeat('> - ', 30_000).'x'],
    'images' => [str_repeat('![', 50_000).'x'.str_repeat('](u)', 50_000)],
]);

it('keeps markdown a reader writes by hand whole under the bounds, which is the control', function () {
    $html = (new MarkdownRenderer)->render(str_repeat('> ', 20).'- a *b **c** d* ~~e~~ '.str_repeat('_f_ ', 200).'END');

    expect(substr_count($html, '<blockquote>'))->toBe(20)
        ->and(substr_count($html, '<em>'))->toBe(201)
        ->and($html)->toContain('<strong>c</strong>', '<del>e</del>', 'END');
});
