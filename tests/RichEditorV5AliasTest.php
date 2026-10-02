<?php

declare(strict_types=1);

use Faker\Factory;
use Oriel\Oriel\RichContent\AlignmentClassSanitizer;
use Oriel\Oriel\RichContent\RichContentFaker;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\Schema\Entries\TextEntry;

function v5Rendered(string $stored): string
{
    return (new RichContentRenderer)->render($stored);
}

function v5Fixture(): string
{
    return trim((string) file_get_contents(__DIR__.'/Fixtures/v5-rich-content.html'));
}

it('maps the classes a v5 document carries to Oriel\'s on display', function () {
    $html = v5Rendered(v5Fixture());

    expect($html)->toContain('<div class="oriel-lead">')
        ->and($html)->toContain('<span class="oriel-color" data-color="red" style="--color: oklch(0.577 0.245 27.325); --dark-color: oklch(0.704 0.191 22.216)">')
        ->and($html)->toContain('<span class="oriel-color" data-color="#dc2626" style="--color: #dc2626; --dark-color: #dc2626">')
        ->and($html)->toContain('<div class="oriel-grid" data-cols="3" data-from-breakpoint="lg">')
        ->and($html)->toContain('<div class="oriel-grid-col" data-col-span="1">')
        ->and($html)->toContain('<div class="oriel-grid-col" data-col-span="2">')
        ->and($html)->not->toMatch('/class="(?:lead|color|grid-layout|grid-layout-col)"/');
});

it('reads the alias through the display door and leaves the stored string as it was', function () {
    $stored = v5Fixture();
    $record = ['body' => $stored];

    $cell = TextEntry::make('body')->html()->serializeCell($record['body']);

    expect($cell['html'])->toContain('class="oriel-lead"')
        ->and($record['body'])->toBe($stored)
        ->and($record['body'])->toContain('class="grid-layout"')
        ->and($record['body'])->not->toContain('oriel-');
});

it('scopes an alias to the element its Oriel token is scoped to', function (string $stored, string $gone) {
    expect(v5Rendered($stored))->not->toContain($gone)->not->toContain('class=');
})->with([
    'lead on a paragraph' => ['<p class="lead">x</p>', 'lead'],
    'color on a div' => ['<div class="color">x</div>', 'color'],
    'grid-layout on a span' => ['<p><span class="grid-layout">x</span></p>', 'grid-layout'],
    'grid-layout-col on a span' => ['<p><span class="grid-layout-col">x</span></p>', 'grid-layout-col'],
]);

it('lets no host utility ride beside an alias, and never answers to a near name', function () {
    expect(v5Rendered('<div class="lead fixed inset-0"><p>x</p></div>'))->toBe('<div class="oriel-lead"><p>x</p></div>')
        ->and(v5Rendered('<div class="leader"><p>x</p></div>'))->toBe('<div><p>x</p></div>')
        ->and(v5Rendered('<p><span class="color-red">x</span></p>'))->toBe('<p><span>x</span></p>')
        ->and(v5Rendered('<div class="grid-layouts"><p>x</p></div>'))->toBe('<div><p>x</p></div>');
});

it('resolves an aliased colour span through the palette exactly as the Oriel token does', function (string $style) {
    $token = v5Rendered('<p><span class="oriel-color" data-color="red"'.$style.'>x</span></p>');
    $alias = v5Rendered('<p><span class="color" data-color="red"'.$style.'>x</span></p>');

    expect($alias)->toBe($token)
        ->and($alias)->toContain('class="oriel-color"')
        ->and($alias)->toContain('--color: oklch(0.577 0.245 27.325)')
        ->and($alias)->not->toContain('#ffffff');
})->with([
    'a reader style choosing its own colours' => [' style="--color: #ffffff; --dark-color: #000000"'],
    'a v5 style that is not byte exact' => [' style="--color:#f00;--dark-color:#f00"'],
    'no style at all' => [''],
]);

it('keeps the alias map to the four v5 classes', function () {
    expect(AlignmentClassSanitizer::ALIASES)->toBe([
        'lead' => 'oriel-lead',
        'color' => 'oriel-color',
        'grid-layout' => 'oriel-grid',
        'grid-layout-col' => 'oriel-grid-col',
    ]);
});

it('has the hostile faker carry the alias shapes the belt must refuse', function () {
    $stored = (new RichContentFaker(Factory::create()))->hostile()->paragraphs(1)->toHtml();

    expect($stored)->toContain('<p class="lead">')
        ->and($stored)->toContain('<div class="color">')
        ->and($stored)->toContain('class="lead fixed inset-0"');

    $rendered = v5Rendered($stored);

    expect($rendered)->not->toContain('fixed inset-0')
        ->not->toContain('<p class="oriel-lead">')
        ->not->toContain('<div class="oriel-color">');
});
