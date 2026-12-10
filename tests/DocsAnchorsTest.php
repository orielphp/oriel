<?php

declare(strict_types=1);

/**
 * Mintlify's anchor for a heading: lowercase, punctuation dropped, spaces to hyphens.
 */
function docsHeadingAnchor(string $heading): string
{
    $text = strtolower(str_replace(['`', '*'], '', $heading));

    return str_replace(' ', '-', preg_replace('/[^a-z0-9 _-]/', '', $text) ?? '');
}

it('links only to pages and headings that exist', function (): void {
    $anchors = [];
    $dead = [];

    foreach (sitePages() as $page) {
        $source = (string) file_get_contents(docsPath($page));
        $source = (string) preg_replace('/^```.*?^```/ms', '', $source);

        preg_match_all('/^#{2,4} (.+?)\s*$/m', $source, $headings);
        $anchors['/'.substr($page, 0, -4)] = array_map(docsHeadingAnchor(...), $headings[1]);
    }

    foreach (sitePages() as $page) {
        $source = (string) preg_replace('/^```.*?^```/ms', '', (string) file_get_contents(docsPath($page)));

        preg_match_all('/\]\((\/[a-z0-9\/-]*)?(?:#([^)\s]*))?\)/', $source, $links, PREG_SET_ORDER);

        foreach ($links as $link) {
            [$path, $fragment] = [$link[1] ?? '', $link[2] ?? ''];

            if (str_starts_with($path, '/images/')) {
                continue;
            }

            $target = $path === '' ? '/'.substr($page, 0, -4) : $path;

            if (! isset($anchors[$target]) || $fragment !== '' && ! in_array($fragment, $anchors[$target], true)) {
                $dead[] = "{$page}: {$target}".($fragment !== '' ? "#{$fragment}" : '');
            }
        }
    }

    expect($dead)->toBe([]);
});
