<?php

declare(strict_types=1);

use function Oriel\Oriel\Dev\RemapCitations\citationPattern;

require_once __DIR__.'/../dev/remap-citations.php';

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

/**
 * A `docs/...` page cited outside adr/ (where a record keeps the paths of its day) must exist, so a
 * move of the tree cannot strand a citation. Filament's own pages are cited under `filament/docs/`
 * or a package's `docs/` (`forms/docs/...`), which the lookbehind leaves alone.
 */
it('cites only documentation pages that exist', function (): void {
    $pattern = '#(?<![A-Za-z0-9_./-])docs/[A-Za-z0-9._/-]+\.mdx?#';
    $dead = [];

    expect(preg_match($pattern, 'see `docs/12-repeater.md:5`'))->toBe(1)
        ->and(preg_match($pattern, 'v5 `filament/docs/12-repeater.md:5`, `forms/docs/12-repeater.md`'))->toBe(0);

    $root = dirname(__DIR__);

    foreach (array_filter(explode("\n", (string) shell_exec('git -C '.escapeshellarg($root).' ls-files docs CLAUDE.md'))) as $file) {
        if (str_starts_with($file, 'docs/adr/') || str_starts_with($file, 'docs/images/') || str_starts_with($file, 'docs/bin/')) {
            continue;
        }

        foreach (file($root.'/'.$file) ?: [] as $number => $line) {
            preg_match_all($pattern, $line, $matches);

            foreach ($matches[0] as $cited) {
                if (! file_exists($root.'/'.$cited)) {
                    $dead[] = $file.':'.($number + 1).' '.$cited;
                }
            }
        }
    }

    expect($dead)->toBe([]);
});

/**
 * A commit cited in backticks in docs/ or CLAUDE.md, alone or as a citation's `@sha` pin, must be
 * one the current history holds, so a history rewrite cannot strand a citation unnoticed. A token
 * of another repository is listed under that repository's label, and a sibling's are checked
 * against its main wherever the sibling is checked out beside this one (CI checks this repository
 * out alone). A commit a CI run or a measurement was made on before the privacy rewrite keeps its
 * own hash under the rewrite label, beside its rewritten twin. An all-digit token of 7 characters
 * is a short hash like any other; one of 8 or more is a CI run id. Needs the full history, so CI
 * checks out with fetch-depth 0.
 */
it('cites only commits the current history holds, or a listed commit of another repository', function (): void {
    $root = dirname(__DIR__);
    $git = fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($root).' '.$args);
    $foreign = [
        'oriel-vue3' => [
            '0362538', '0f04a24', '14b5da2', '17b93f8', '1e4c3c3', '29617ae', '2e366c6', '32e2bd4',
            '45e398c', '4683806', '472b7e4', '47723c4', '49383bb', '4bdcb1d', '4d4decb', '4f7b3f3',
            '560ec4f', '5914fbd', '5b14984', '5c5e647', '60b163e', '63db248', '645f6ed', '674f08f',
            '675f81f', '6781749', '6e2307d', '783c613', '7ba2b6c', '7cdfead', '7fe5333', '80cee58', '825b69d',
            '82b5e0d', '8e1c48a', '94d5f1a', '950a9fa', '9ea6d02', '9f134e0', 'a54e6fd', 'a56aa2c',
            'a9fc900', 'ab7facd', 'ae2c5ad', 'b37ed73', 'b756b8d', 'bc2c6c2', 'c16c67c', 'c34a1d1',
            'ccdd9b3', 'd249de9', 'd33877f', 'd4c1430', 'd6e539b', 'db3a243', 'dcc8952', 'e1741bb',
            'e3219c2', 'edeeaa1', 'f280418', 'f533131', 'f58e88b', 'f63e0ff', 'f9ec9a7',
        ],
        'oriel-playground' => [
            '0befc26', '1611ee1', '257dda5', '2c94702', '2d19572', '61098c5', '61f8857', '621cbeb',
            '63fec41', '6875b0a', '74adbb1', '81ab7e7', '89a1cba', '8bd7eac', '90e071f', '9860831', '9ec4529',
            'a237c16', 'b50a1d4', 'b6f6774', 'b7d0583', 'd063b22', 'd26c99c', 'd6fea87', 'd95e99f',
            'de57bea', 'e785af8', 'f245109', 'fb0a018',
        ],
        'oriel-playground pull request head' => [
            '12175e6', '4240757', 'f972536',
        ],
        'history before the rewrite' => [
            '0156868', '13d93ae', '2b414e5', '6914608', '7239267', '7622982', '785b656', '7a6bb58',
            '9633088', 'be8d7bd',
        ],
        'filamentphp/filament' => [
            '0a93995', '168ecae', '168ecaeb46e4bf1d7afbd295c9b63136f7d0de37', '222ece3',
            '222ece3031c5e3d93f215bf82daff261b358061d', '2a8d99a',
            '2a8d99a775f837e3ba05b47deb1daa053da1a346', '2f2f7a6d7', '6ca69568c', '7de38ea', '7f52d19',
            '7f52d19e35', '7f52d19e35887ffda6cd63754a3cb19898fdaab5', 'b9bd79c', 'c75e0a9', 'e220b31',
            'e220b31a3eb29e6e2ce2f19d86e94be10bdc5703',
        ],
        'filamentphp/panels' => [
            '7e75d8d',
        ],
        'bundle fingerprint' => [
            '04a1ae2b', '3a1c3f12445b', '41d8841d5158', '5ba8f9fd', '5e7fe0faff7632b3',
            '5fd95d06fb5d333e', '8440e595', '93824350048da6a1', '9c9e6224', 'b8756f97',
            'bdfc372ccf0af544', 'c665c6df3248', 'c99536370a25', 'dc2eb02cf909', 'dcf7a37e',
            'efb83a31', 'f0dd3518', 'f4913870',
        ],
        'unverified' => [
            'b223f14',
        ],
    ];

    expect(trim($git('rev-parse --is-shallow-repository')))->toBe('false');

    $history = array_filter(explode("\n", $git('rev-list HEAD')));
    $resolves = function (string $token) use ($history): bool {
        foreach ($history as $commit) {
            if (str_starts_with($commit, $token)) {
                return true;
            }
        }

        return false;
    };

    $isHash = fn (string $token): bool => ! ctype_digit($token) || strlen($token) === 7;

    expect($resolves(substr($git('rev-parse HEAD'), 0, 7)))->toBeTrue()
        ->and($resolves('3ea6dc1'))->toBeFalse()
        ->and($isHash('4240757'))->toBeTrue()
        ->and($isHash('40269518241'))->toBeFalse();

    $unresolved = [];

    foreach (['oriel-vue3', 'oriel-playground'] as $sibling) {
        $checkout = dirname($root)."/{$sibling}";

        if (! is_dir("{$checkout}/.git")) {
            continue;
        }

        foreach ($foreign[$sibling] as $token) {
            exec('git -C '.escapeshellarg($checkout).' merge-base --is-ancestor '.escapeshellarg($token).' main 2>/dev/null', result_code: $exit);

            if ($exit !== 0) {
                $unresolved[] = "{$sibling} {$token}";
            }
        }
    }

    expect($unresolved)->toBe([]);

    $foreign = array_merge(...array_values($foreign));
    $dangling = [];

    foreach (array_filter(explode("\n", $git('ls-files docs CLAUDE.md'))) as $file) {
        foreach (file($root.'/'.$file) ?: [] as $number => $line) {
            preg_match_all('/[`@]([0-9a-f]{7,40})(?![\w…])/u', $line, $tokens);

            foreach ($tokens[1] as $token) {
                if ($isHash($token) && ! in_array($token, $foreign, true) && ! $resolves($token)) {
                    $dangling[] = "{$file}:".($number + 1)." {$token}";
                }
            }
        }
    }

    expect($dangling)->toBe([]);
});

/**
 * A `path:line` citation of this repository names a tracked file and a line it has. A citation of
 * another repository carries that repository's label (`../oriel-vue3/`, `packages/tables/`,
 * `filament/`), and one pinned with `@sha` is read at that commit, which is how a citation of a
 * file since deleted or rewritten stays true.
 */
it('cites only lines that exist, at HEAD or at the pinned commit', function (): void {
    $root = dirname(__DIR__);
    $git = fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($root).' '.$args.' 2>/dev/null');
    $tracked = array_flip(array_filter(explode("\n", $git('ls-files'))));
    $lengths = [];
    $length = function (string $path, string $pin) use ($root, $git, $tracked, &$lengths): ?int {
        return $lengths["{$pin}:{$path}"] ??= match (true) {
            $pin !== '' => trim($git('rev-parse --verify --quiet '.escapeshellarg("{$pin}:{$path}"))) === ''
                ? null : substr_count($git('show '.escapeshellarg("{$pin}:{$path}")), "\n"),
            isset($tracked[$path]) => count(file("{$root}/{$path}") ?: []),
            default => null,
        };
    };

    expect(preg_match(citationPattern(), '`../oriel-vue3/src/a.ts:1` `packages/tables/src/A.php:1`'))->toBe(0)
        ->and(preg_match(citationPattern(), '`src/Page.php:1`'))->toBe(1)
        ->and($length('src/Page.php', ''))->toBeGreaterThan(1)
        ->and($length('src/NoSuchFile.php', ''))->toBeNull();

    $stale = [];

    foreach (array_filter(explode("\n", $git('ls-files docs CLAUDE.md'))) as $doc) {
        if (preg_match('/\.(md|mdx)$/', $doc) !== 1) {
            continue;
        }

        foreach (file("{$root}/{$doc}") ?: [] as $number => $line) {
            preg_match_all(citationPattern(), $line, $citations, PREG_SET_ORDER);

            foreach ($citations as $citation) {
                $lines = $length($citation[1], ltrim($citation[3] ?? '', '@'));
                preg_match_all('/\d+/', $citation[2], $cited);

                if ($lines === null || max(array_map(intval(...), $cited[0])) > $lines) {
                    $stale[] = "{$doc}:".($number + 1).' '.$citation[0].($lines === null ? ' (no such file)' : " (the file has {$lines} lines)");
                }
            }
        }
    }

    expect($stale)->toBe([]);
});
