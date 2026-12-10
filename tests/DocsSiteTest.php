<?php

declare(strict_types=1);

/**
 * Guards the Mintlify documentation site: docs.json at the root of docs/ and the `.mdx` pages it
 * lists. Legacy `.md` pages are reference material and never published (.mintignore).
 * `docs/bin/check` runs this file and `mint broken-links` together.
 */
function siteNavigationPages(): array
{
    $config = json_decode((string) file_get_contents(docsPath('docs.json')), true, flags: JSON_THROW_ON_ERROR);
    $pages = [];

    array_walk_recursive($config['navigation'], static function (mixed $value, int|string $key) use (&$pages): void {
        if (is_int($key) && is_string($value)) {
            $pages[] = $value;
        }
    });

    return $pages;
}

/**
 * @return array{frontmatter: array<string, string>, body: string}
 */
function sitePage(string $page): array
{
    $source = (string) file_get_contents(docsPath($page));

    if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $source, $parts) !== 1) {
        return ['frontmatter' => [], 'body' => $source];
    }

    preg_match_all('/^([a-zA-Z]+):\s*"?(.*?)"?\s*$/m', $parts[1], $fields, PREG_SET_ORDER);

    return [
        'frontmatter' => array_column($fields, 2, 1),
        'body' => $parts[2],
    ];
}

/**
 * A page's body without its fenced code, where an `<img>` is example text rather than a screenshot.
 */
function sitePageProse(string $page): string
{
    return (string) preg_replace('/^```.*?^```/ms', '', sitePage($page)['body']);
}

it('resolves every navigation entry to a page', function (): void {
    $missing = array_values(array_filter(
        siteNavigationPages(),
        static fn (string $page): bool => ! is_file(docsPath("{$page}.mdx")),
    ));

    expect(siteNavigationPages())->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('lists every site page in the navigation', function (): void {
    $listed = array_map(static fn (string $page): string => "{$page}.mdx", siteNavigationPages());

    expect(sitePages())->not->toBeEmpty()
        ->and(array_values(array_diff(sitePages(), $listed)))->toBe([]);
});

it('never publishes the legacy markdown or the decision records', function (): void {
    $ignored = array_map(trim(...), file(docsPath('.mintignore')) ?: []);

    expect($ignored)->toContain('*.md')->toContain('adr/');
});

it('gives every page a title and a summary', function (string $page): void {
    ['frontmatter' => $frontmatter, 'body' => $body] = sitePage($page);
    $opening = strtok(ltrim($body), "\n");

    expect($frontmatter['title'] ?? '')->not->toBe('', "{$page} has no title")
        ->and($frontmatter['description'] ?? '')->not->toBe('', "{$page} has no description")
        ->and(preg_match('/^(#|<|```|import |\|)/', (string) $opening))->toBe(0, "{$page} opens with something other than a summary paragraph");
})->with(sitePages());

it('mentions and links no decision record', function (string $page): void {
    $source = (string) file_get_contents(docsPath($page));

    expect($source)->not->toContain('ADR-')
        ->and(preg_match('#\]\([^)]*adr/|href="[^"]*adr/#i', $source))->toBe(0, "{$page} links the decision records");
})->with(fn (): array => [...sitePages(), 'docs.json']);

it('imports only classes that exist and indents no php block', function (string $page): void {
    $source = (string) file_get_contents(docsPath($page));

    preg_match_all('/^```php.*?\n(.*?)^```/ms', $source, $blocks);
    preg_match_all('/use (Oriel\\\\[A-Za-z0-9\\\\]+);/', implode("\n", $blocks[1]), $imports);

    expect(array_values(array_filter($imports[1], static fn (string $name): bool => ! class_exists($name) && ! interface_exists($name) && ! trait_exists($name) && ! enum_exists($name))))->toBe([])
        ->and(preg_match('/^[ \t]+```php/m', $source))->toBe(0, "{$page} indents a php block, which the snippet runner would skip");
})->with(sitePages());

it('references only images that exist', function (string $page): void {
    preg_match_all('#(?:src="|\]\()(/images/[^")\s]+)#', sitePageProse($page), $images);

    $missing = array_values(array_filter($images[1], static fn (string $image): bool => ! is_file(docsPath(ltrim($image, '/')))));

    expect($missing)->toBe([]);
})->with(sitePages());

it('pairs every screenshot with its dark mode variant', function (string $page): void {
    preg_match_all('/<img\b[^>]*>/', sitePageProse($page), $tags);

    $unpaired = [];

    foreach ($tags[0] as $tag) {
        preg_match('/src="([^"]+)"/', $tag, $src);
        $dark = str_ends_with($src[1] ?? '', '-dark.png');
        $class = $dark ? 'hidden dark:block' : 'block dark:hidden';

        if (! str_contains($tag, "className=\"{$class}\"")
            || (! $dark && ! str_contains(sitePageProse($page), preg_replace('/\.png$/', '-dark.png', $src[1] ?? '')))) {
            $unpaired[] = $src[1] ?? $tag;
        }
    }

    expect($unpaired)->toBe([]);
})->with(sitePages());

it('gives every image alt text', function (string $page): void {
    preg_match_all('/<img\b[^>]*>/', sitePageProse($page), $tags);

    $bare = array_values(array_filter($tags[0], static fn (string $tag): bool => preg_match('/\balt="[^"]+"/', $tag) !== 1));

    expect($bare)->toBe([]);
})->with(sitePages());

it('keeps bare braces out of site prose, which MDX parses as a JavaScript expression', function (): void {
    $found = [];

    foreach (sitePages() as $page) {
        $fenced = false;
        $frontmatter = 0;

        foreach (explode("\n", (string) file_get_contents(docsPath($page))) as $number => $line) {
            $frontmatter += $line === '---' && $frontmatter < 2 ? 1 : 0;

            if (str_starts_with($line, '```')) {
                $fenced = ! $fenced;
            }

            $prose = (string) preg_replace(['/`[^`]*`/', '/\{\/\*.*?\*\/\}/'], '', $line);

            if ($frontmatter === 2 && ! $fenced && ! str_starts_with(ltrim($line), '<') && preg_match('/[{}]/', $prose) === 1) {
                $found[] = $page.':'.($number + 1);
            }
        }
    }

    expect($found)->toBe([]);
});
