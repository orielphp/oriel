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
 * A commit cited in backticks in docs/ or CLAUDE.md must be one the current history holds, so a history
 * rewrite cannot strand a citation unnoticed. Commits of other repositories (Filament, the
 * renderer, the playground) are listed; all-digit tokens are CI
 * run ids. Needs the full history, so CI checks out with fetch-depth 0.
 */
it('cites only commits the current history holds, or a listed commit of another repository', function (): void {
    $root = dirname(__DIR__);
    $git = fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($root).' '.$args);
    $foreign = [
        '04a1ae2b', '09fa051', '0a93995', '0da6845', '15db50a', '168ecae',
        '168ecaeb46e4bf1d7afbd295c9b63136f7d0de37', '1ca9ffe', '222ece3', '222ece3031c5e3d93f215bf82daff261b358061d', '2a8d99a', '2a8d99a775f837e3ba05b47deb1daa053da1a346',
        '2b41177', '2b6c4cf', '2beffac', '2f2f7a6d7', '37c5436', '39b5849',
        '3a1c3f12445b', '40e909e', '41d8841d5158', '44248b2', '4f19062', '5ba8f9fd',
        '5e7fe0faff7632b3', '5fd95d06fb5d333e', '624925b', '63cd735', '69b1b0d', '6ca69568c',
        '745a962', '7de38ea', '7e75d8d', '7f52d19', '7f52d19e35', '7f52d19e35887ffda6cd63754a3cb19898fdaab5',
        '88a8a18', '8c4aca5', '9066dcc', '93824350048da6a1', '961e076', '995264f',
        '9f0c0d3', 'a8f8261', 'aa24b7c', 'b0046e5', 'b223f14', 'b226a21',
        'b3d19b1', 'b44838b', 'b7598a4', 'b8756f97', 'b91f7c9', 'b9bd79c',
        'bdfc372ccf0af544', 'c665c6df3248', 'c75e0a9', 'c8bcafc', 'c99536370a25',
        'd2372d9', 'd45460a', 'd51c082', 'dc2eb02cf909', 'de95573', 'e220b31',
        'e220b31a3eb29e6e2ce2f19d86e94be10bdc5703', 'ec5eafa', 'efb83a31', 'f487a91', 'f817a4f', 'f972536',
        'fec0b04', 'ffd935e',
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

    expect($resolves(substr($git('rev-parse HEAD'), 0, 7)))->toBeTrue()
        ->and($resolves('3ea6dc1'))->toBeFalse();

    $dangling = [];

    foreach (array_filter(explode("\n", $git('ls-files docs CLAUDE.md'))) as $file) {
        foreach (file($root.'/'.$file) ?: [] as $number => $line) {
            preg_match_all('/`([0-9a-f]{7,40})`/', $line, $tokens);

            foreach ($tokens[1] as $token) {
                if (! ctype_digit($token) && ! in_array($token, $foreign, true) && ! $resolves($token)) {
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
