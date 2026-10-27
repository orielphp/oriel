<?php

declare(strict_types=1);

/**
 * Guards the user documentation under docs/ (outside adr/): every page is linked from the index,
 * and every Oriel class named in a ```php block resolves through its import. The doc page walk
 * (docsPath, docPages) is shared through Pest.php.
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

it('references or names as internal every accepted decision record in the release notes', function (): void {
    $notes = file_get_contents(docsPath('releases/1.0.md'));
    $missing = [];

    foreach (glob(docsPath('adr/[0-9][0-9][0-9][0-9]-*.md')) ?: [] as $file) {
        $number = substr(basename($file), 0, 4);

        if (preg_match('/^(- )?Status:\s*accepted|^Accepted/mi', (string) file_get_contents($file)) !== 1) {
            continue;
        }

        if (! str_contains($notes, "ADR-{$number}")) {
            $missing[] = $number;
        }
    }

    expect($missing)->toBe([]);
});

it('cites no lettered cluster of the consumer audit, since its ledger has none', function (): void {
    $pattern = "/(consumer[- ]audit(?:'s)?|audit's|consumer) clusters? [A-F]\\b/i";
    $hits = [];

    expect(preg_match($pattern, "the consumer audit's cluster C"))->toBe(1);

    foreach (array_filter(explode("\n", (string) shell_exec('git -C '.escapeshellarg(dirname(__DIR__)).' ls-files docs CLAUDE.md'))) as $file) {
        foreach (file(dirname(__DIR__).'/'.$file) ?: [] as $number => $line) {
            if (preg_match($pattern, $line) === 1) {
                $hits[] = $file.':'.($number + 1);
            }
        }
    }

    expect($hits)->toBe([]);
});
