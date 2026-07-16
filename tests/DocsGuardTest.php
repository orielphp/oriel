<?php

declare(strict_types=1);

/**
 * Guards the user documentation under docs/ (outside adr/): every page is
 * linked from the index, and every Oriel class named in a ```php block resolves
 * through its import. Keeps the docs honest as the API evolves. The doc page
 * walk (docsPath, docPages) is shared through Pest.php.
 */
it('links every documentation page from the index', function (string $page): void {
    $index = file_get_contents(docsPath('README.md'));

    expect($index)->toContain("({$page})");
})->with(docPages());

it('names only classes that exist in every php code block', function (): void {
    $unknown = [];

    foreach (docPages() as $page) {
        $markdown = file_get_contents(docsPath($page));

        preg_match_all('/```php\n(.*?)```/s', $markdown, $blocks);

        foreach ($blocks[1] as $block) {
            preg_match_all('/use (Oriel\\\\[A-Za-z0-9\\\\]+);/', $block, $imports);

            foreach ($imports[1] as $class) {
                if (! class_exists($class)) {
                    $unknown[] = "{$page}: {$class}";
                }
            }
        }
    }

    expect($unknown)->toBe([]);
});
