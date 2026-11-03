<?php

declare(strict_types=1);

use function Oriel\Oriel\Dev\RemapCitations\changedFiles;
use function Oriel\Oriel\Dev\RemapCitations\mapLine;
use function Oriel\Oriel\Dev\RemapCitations\remapText;

require_once __DIR__.'/../dev/remap-citations.php';

const REMAP_DIFF = <<<'DIFF'
    diff --git a/src/A.php b/src/A.php
    index 1111111..2222222 100644
    --- a/src/A.php
    +++ b/src/A.php
    @@ -3,2 +2,0 @@ final class A
    -    // one
    -    // two
    @@ -10,0 +9,1 @@ final class A
    +    // added
    @@ -20 +19 @@ final class A
    -    // old
    +    // new
    diff --git a/src/Old.php b/src/New.php
    similarity index 90%
    rename from src/Old.php
    rename to src/New.php
    index 3333333..4444444 100644
    --- a/src/Old.php
    +++ b/src/New.php
    @@ -1,3 +1,0 @@
    -/**
    - * gone
    - */
    diff --git a/src/Gone.php b/src/Gone.php
    deleted file mode 100644
    index 5555555..0000000
    --- a/src/Gone.php
    +++ /dev/null
    @@ -1,2 +0,0 @@
    -<?php
    -return 1;
    DIFF;

it('maps an old line through the hunks of a file', function (): void {
    $hunks = changedFiles(REMAP_DIFF)['src/A.php']['hunks'];

    expect(mapLine($hunks, 2))->toBe(2)
        ->and(mapLine($hunks, 3))->toBeNull()
        ->and(mapLine($hunks, 4))->toBeNull()
        ->and(mapLine($hunks, 5))->toBe(3)
        ->and(mapLine($hunks, 10))->toBe(8)
        ->and(mapLine($hunks, 11))->toBe(10)
        ->and(mapLine($hunks, 20))->toBeNull()
        ->and(mapLine($hunks, 21))->toBe(20);
});

it('reads renames and deletions from the diff', function (): void {
    $files = changedFiles(REMAP_DIFF);

    expect($files['src/Old.php']['path'])->toBe('src/New.php')
        ->and($files['src/Gone.php']['path'])->toBeNull()
        ->and($files)->not->toHaveKey('src/Other.php');
});

it('rewrites the citations that name a changed file and leaves the rest alone', function (): void {
    $text = "See `src/A.php:5`, `src/A.php:11-21`, `src/Old.php:7`, `src/A.php:2`, `src/Other.php:5`,\n"
        ."`packages/tables/src/A.php:5`, `../oriel-vue3/src/A.php:5` and the pinned `src/A.php:5@abcdef12`.\n";

    [$rewritten, $refused, $changed, $processed] = remapText($text, changedFiles(REMAP_DIFF));

    expect($refused)->toBe([])
        ->and($changed)->toBe(3)
        ->and($processed)->toBe(4)
        ->and($rewritten)->toBe("See `src/A.php:3`, `src/A.php:10-20`, `src/New.php:4`, `src/A.php:2`, `src/Other.php:5`,\n"
            ."`packages/tables/src/A.php:5`, `../oriel-vue3/src/A.php:5` and the pinned `src/A.php:5@abcdef12`.\n");
});

it('refuses a citation whose line or file is gone', function (): void {
    [$rewritten, $refused] = remapText("`src/A.php:3`\n`src/A.php:1-20`\n`src/Gone.php:1`\n", changedFiles(REMAP_DIFF));

    expect($refused)->toBe([
        'line 1: src/A.php:3 (line 3 was deleted)',
        'line 2: src/A.php:1-20 (line 20 was deleted)',
        'line 3: src/Gone.php:1 (the file was deleted)',
    ])->and($rewritten)->toBe("`src/A.php:3`\n`src/A.php:1-20`\n`src/Gone.php:1`\n");
});

it('rewrites a sibling repository citation under its prefix', function (): void {
    $text = '`../oriel-vue3/src/A.php:5` and `src/A.php:5`';

    expect(remapText($text, changedFiles(REMAP_DIFF), '../oriel-vue3/')[0])
        ->toBe('`../oriel-vue3/src/A.php:3` and `src/A.php:5`');
});

it('rewrites the docs of a repository after a commit and refuses atomically', function (): void {
    $repo = sys_get_temp_dir().'/oriel-remap-'.bin2hex(random_bytes(4));
    mkdir("{$repo}/src", recursive: true);
    mkdir("{$repo}/docs");
    $git = fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($repo).' '.$args.' 2>&1');
    $commit = function (array $files) use ($repo, $git): void {
        foreach ($files as $file => $contents) {
            file_put_contents("{$repo}/{$file}", $contents);
        }
        $git('add -A');
        $git('-c user.name=t -c user.email=t@example.com -c commit.gpgsign=false commit -qm c');
    };
    $run = function (string $range) use ($repo): array {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../dev/remap-citations.php').' --repo='.escapeshellarg($repo).' '.escapeshellarg($range).' 2>&1', $output, $exit);

        return [$exit, implode("\n", $output)];
    };

    $git('init -q');
    $commit(['src/A.php' => "<?php\n// a\n// b\nreturn 1;\n", 'docs/a.md' => "`src/A.php:4`\n`src/A.php:1`\n", 'CLAUDE.md' => "`src/A.php:4-4`\n"]);
    $commit(['src/A.php' => "<?php\nreturn 1;\n"]);

    try {
        expect($run('HEAD'))->toBe([0, 'remapped 2 citations in 2 files (3 processed)'])
            ->and(file_get_contents("{$repo}/docs/a.md"))->toBe("`src/A.php:2`\n`src/A.php:1`\n")
            ->and(file_get_contents("{$repo}/CLAUDE.md"))->toBe("`src/A.php:2-2`\n");

        $commit(['docs/a.md' => "`src/A.php:2`\n`src/A.php:1`\n"]);
        $commit(['src/A.php' => "<?php\nreturn 2;\n"]);

        expect($run('HEAD'))->toBe([1, "refused, nothing written:\nCLAUDE.md line 1: src/A.php:2-2 (line 2 was deleted)\ndocs/a.md line 1: src/A.php:2 (line 2 was deleted)"])
            ->and(file_get_contents("{$repo}/docs/a.md"))->toBe("`src/A.php:2`\n`src/A.php:1`\n");
    } finally {
        exec('rm -rf '.escapeshellarg($repo));
    }
});
