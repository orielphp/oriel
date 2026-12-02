<?php

declare(strict_types=1);

use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\RichContent\RichContentRenderer;

/** Reads a private property, because "how many were built" is the property under test. */
function heldBy(object $owner, string $property): object
{
    return (fn () => $this->{$property})->call($owner);
}

it('builds one sanitizer for every rich content renderer in the process (C5-13)', function () {
    $first = new RichContentRenderer;
    $second = new RichContentRenderer()->mergeTags(['a' => 'b']);

    expect(heldBy($second, 'sanitizer'))->toBe(heldBy($first, 'sanitizer'));
});

it('builds one converter and one sanitizer for every markdown renderer in the process (C5-13)', function () {
    $first = new MarkdownRenderer;
    $second = new MarkdownRenderer;

    expect(heldBy($second, 'converter'))->toBe(heldBy($first, 'converter'))
        ->and(heldBy($second, 'sanitizer'))->toBe(heldBy($first, 'sanitizer'));
});

it('renders a second document with the shared markdown converter as if it were the first', function () {
    $deep = str_repeat('> ', 150).'deep';
    $source = "[1]: https://example.test\n\n[a][1]";

    new MarkdownRenderer()->render($deep);

    // A reference map or a nesting counter left over from one document would show in the next.
    expect(new MarkdownRenderer()->render('[a][1]'))->toBe("<p>[a][1]</p>\n")
        ->and(new MarkdownRenderer()->render($source))->toContain('href="https://example.test"')
        ->and(new MarkdownRenderer()->render('[a][1]'))->toBe("<p>[a][1]</p>\n");
});
