<?php

declare(strict_types=1);

use function Oriel\Oriel\Dev\CodeUnchanged\firstDifference;

require_once __DIR__.'/../dev/code-unchanged.php';

it('passes a PHP file whose comments alone changed', function (): void {
    $old = <<<'PHP'
        <?php
        // a line comment
        /**
         * Prose that goes away.
         *
         * @param  string  $name  the name, described at length
         * @return list<string>
         */
        function names(string $name): array # trailing
        {
            /* block */ return [$name];
        }
        PHP;
    $new = <<<'PHP'
        <?php
        /**
         * @param  string  $name
         * @return list<string>
         */
        function names(string $name): array
        {
            return [$name];
        }
        PHP;

    expect(firstDifference('a.php', $old, $new))->toBeNull()
        ->and(firstDifference('a.php', $old, str_replace('[$name]', '[$name, $name]', $new)))->toContain('a.php');
});

it('treats a docblock type tag as code', function (): void {
    $old = "<?php\n/**\n * @return list<string>\n */\nfunction f(): array { return []; }\n";

    expect(firstDifference('b.php', $old, str_replace('list<string>', 'array<string>', $old)))
        ->toContain('b.php')->toContain('@return')
        ->and(firstDifference('b.php', $old, str_replace('@return', '@phpstan-return', $old)))->toContain('@phpstan-return')
        ->and(firstDifference('b.php', $old, "<?php\nfunction f(): array { return []; }\n"))->toContain('@return')
        ->and(firstDifference('b.php', $old, str_replace(' * @return list<string>', " * @return list<\n *     string\n * >", $old)))->toBeNull();
});

it('keeps phpstan directives in line comments', function (): void {
    $old = "<?php\n\$a = f(); // @phpstan-ignore argument.type\n";

    expect(firstDifference('c.php', $old, "<?php\n\$a = f();\n"))->toContain('@phpstan-ignore')
        ->and(firstDifference('c.php', $old, "<?php\n\$a = f(); // @phpstan-ignore argument.type (the reason)\n"))->toBeNull()
        ->and(firstDifference('c.php', $old, "<?php\n\$a = f(); // @phpstan-ignore return.type\n"))->toContain('@phpstan-ignore')
        ->and(firstDifference('c.php', "<?php\n\$a = f(); // why\n", "<?php\n\$a = f();\n"))->toBeNull();
});

it('passes a TypeScript file with a string containing slashes when only a comment changed', function (): void {
    $old = "const url = 'https://example.com' // the host\nconst tpl = `a // b \${'c' /* x */} d`\nconst re = /\\/\\/'/g\n/* gone */\nexport { url, tpl, re }\n";
    $new = "const url = 'https://example.com'\nconst tpl = `a // b \${'c' /* x */} d`\nconst re = /\\/\\/'/g\nexport { url, tpl, re }\n";

    expect(firstDifference('d.ts', $old, $new))->toBeNull()
        ->and(firstDifference('d.ts', $old, str_replace('example.com', 'example.org', $new)))->toContain('d.ts')
        ->and(firstDifference('d.ts', $old, str_replace('a // b', 'a // c', $new)))->toContain('d.ts')
        ->and(firstDifference('d.ts', $old, str_replace("/\\/\\/'/g", '/\\/\\/"/g', $new)))->toContain('d.ts');
});

it('keeps a multi-line template literal whole and reads no line comment in CSS', function (): void {
    $script = "const t = `one\n// not a comment\ntwo` // a comment\n";
    $css = "/* c */\n.a { background: url(http://example.com/a.png) }\n";

    expect(firstDifference('j.ts', $script, "const t = `one\n// not a comment\ntwo`\n"))->toBeNull()
        ->and(firstDifference('j.ts', $script, "const t = `one\n// changed\ntwo`\n"))->toContain('j.ts')
        ->and(firstDifference('k.css', $css, ".a { background: url(http://example.com/a.png) }\n"))->toBeNull()
        ->and(firstDifference('k.css', $css, ".a { background: url(http://example.com/b.png) }\n"))->toContain('k.css');
});

it('reads a Vue file by section', function (): void {
    $old = "<script setup lang=\"ts\">\n// note\nconst a = 'x // y'\n</script>\n\n<template>\n  <!-- why -->\n  <p>don't // stop</p>\n</template>\n\n<style>\n/* c */\n.a { color: red }\n</style>\n";
    $new = "<script setup lang=\"ts\">\nconst a = 'x // y'\n</script>\n\n<template>\n  <p>don't // stop</p>\n</template>\n\n<style>\n.a { color: red }\n</style>\n";

    expect(firstDifference('e.vue', $old, $new))->toBeNull()
        ->and(firstDifference('e.vue', $old, str_replace('// stop', '// go', $new)))->toContain('e.vue')
        ->and(firstDifference('e.vue', $old, str_replace('red', 'blue', $new)))->toContain('e.vue')
        ->and(firstDifference('e.vue', $old, str_replace("'x // y'", "'x // z'", $new)))->toContain('e.vue');
});

it('reads a tag only at the start of a docblock line, not a tag named in prose', function (): void {
    $old = "<?php\n/**\n * The remedies (an inline `@var`, a cast) are\n * assertions.\n *\n * @return int\n */\nfunction g(): int { return 1; }\n";
    $new = "<?php\n/**\n * Remedies such as `@var`, are assertions.\n *\n * @return int\n */\nfunction g(): int { return 1; }\n";

    expect(firstDifference('g.php', $old, $new))->toBeNull()
        ->and(firstDifference('g.php', $old, str_replace('@return int', '@return int<0, max>', $new)))->toContain('@return');
});

it('reads a Blade view with its Blade and HTML comments removed', function (): void {
    $old = "{{-- why --}}\n<div>\n    <!-- note -->\n    {{ \$name }}\n</div>\n<script>\n// how\nwindow.a = 1\n</script>\n";
    $new = "<div>\n    {{ \$name }}\n</div>\n<script>\nwindow.a = 1\n</script>\n";

    expect(firstDifference('h.blade.php', $old, $new))->toBeNull()
        ->and(firstDifference('h.blade.php', $old, str_replace('$name', '$title', $new)))->toContain('h.blade.php')
        ->and(firstDifference('h.blade.php', $old, str_replace('a = 1', 'a = 2', $new)))->toContain('h.blade.php');
});

it('says a difference inside a multi-line string needs review by hand', function (): void {
    $old = "<?php\n\$js = '\n    // why\n    run()\n';\n";

    expect(firstDifference('i.php', $old, "<?php\n\$js = '\n    run()\n';\n"))->toContain('review by hand');
});

it('refuses a file type it cannot read', function (): void {
    expect(firstDifference('f.json', '{"a": 1}', '{"a": 1}'))->toBeNull()
        ->and(firstDifference('f.json', '{"a": 1}', '{"a": 2}'))->toContain('cannot prove');
});

it('checks every code file a commit touches and exits 1 on the first difference', function (): void {
    $repo = sys_get_temp_dir().'/oriel-code-unchanged-'.bin2hex(random_bytes(4));
    mkdir($repo);
    $git = fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($repo).' '.$args.' 2>&1');
    $commit = function (string $file, string $contents, string $message) use ($repo, $git): void {
        file_put_contents("{$repo}/{$file}", $contents);
        $git('add -A');
        $git('-c user.name=t -c user.email=t@example.com -c commit.gpgsign=false commit -qm '.escapeshellarg($message));
    };
    $run = function (string $range) use ($repo): array {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../dev/code-unchanged.php').' --repo='.escapeshellarg($repo).' '.escapeshellarg($range).' 2>&1', $output, $exit);

        return [$exit, implode("\n", $output)];
    };

    $git('init -q');
    $commit('a.php', "<?php\n// one\nreturn 1;\n", 'base');
    $commit('a.php', "<?php\nreturn 1;\n", 'comment');
    $commit('README.md', "prose\n", 'docs');
    $commit('a.php', "<?php\nreturn 2;\n", 'code');

    try {
        expect($run('HEAD~3..HEAD~1'))->toBe([0, 'code unchanged: 1 file checked, 1 markdown file skipped'])
            ->and($run('HEAD~2'))->toBe([0, 'code unchanged: 1 file checked, 0 markdown files skipped'])
            ->and($run('HEAD'))->toBe([1, 'a.php: first difference at token 3, old line 2 `1` / new line 2 `2`']);
    } finally {
        exec('rm -rf '.escapeshellarg($repo));
    }
});
