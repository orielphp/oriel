<?php

declare(strict_types=1);

/*
 * Proves a commit range changed comments only. PHP files compare as token streams
 * without comments and whitespace, keeping the docblock tags PHPStan reads. TypeScript, JavaScript,
 * Vue and CSS files compare with comments stripped by a scanner that respects strings, template
 * literals and regex literals. Markdown is skipped; any other changed file fails as unprovable.
 *
 *   php8.5 dev/code-unchanged.php [--repo=<dir>] <rev> | <from>..<to> | --worktree
 */

namespace Oriel\Oriel\Dev\CodeUnchanged;

const TYPED_TAG = '/@(?:param|return|var|template(?:-covariant|-contravariant)?|extends|implements|use|mixin|property(?:-read|-write)?|method|throws|deprecated|internal|final|readonly|immutable|pure|phpstan-[a-z-]+|psalm-[a-z-]+)\b/';

/** @return list<array{string, int}> */
function phpTokens(string $source): array
{
    $tokens = [];

    foreach (\PhpToken::tokenize($source) as $token) {
        if ($token->is(T_WHITESPACE)) {
            continue;
        }

        if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
            foreach (docblockTags($token->text) as [$tag, $offset]) {
                $tokens[] = [$tag, $token->line + $offset];
            }

            continue;
        }

        $tokens[] = [$token->text, $token->line];
    }

    return $tokens;
}

/**
 * Each typed tag reduced to its name, its type with whitespace removed, and its variable: the
 * description after them is prose. A tag runs on over continuation lines until the next tag.
 *
 * @return list<array{string, int}>
 */
function docblockTags(string $comment): array
{
    $lines = preg_split('/\R/', $comment) ?: [];
    $tags = [];

    foreach ($lines as $offset => $line) {
        $line = (string) preg_replace('#^\s*(?:/\*\*?|\*/|\*|//|\#)?\s?#', '', $line);
        $line = (string) preg_replace('#\s*\*/\s*$#', '', $line);

        if (preg_match('/^\s*(@[a-z-]+)(.*)$/i', $line, $match) === 1) {
            $tags[] = [$match[1], $match[2], $offset];
        } elseif ($tags !== [] && trim($line) !== '') {
            $tags[array_key_last($tags)][1] .= ' '.$line;
        }
    }

    $kept = [];

    foreach ($tags as [$name, $body, $offset]) {
        if (preg_match(TYPED_TAG, $name) === 1) {
            $kept[] = [$name.' '.tagSignature($name, trim($body)), $offset];
        }
    }

    return $kept;
}

function tagSignature(string $name, string $body): string
{
    if (preg_match('/^@(?:phpstan|psalm)-(?:ignore|type|import-type)/', $name) === 1) {
        return (string) preg_replace('/\s+/', '', (string) preg_replace('/\s*\(.*$/s', '', $body));
    }

    [$type, $rest] = splitType($body);

    if (preg_match('/^@(?:phpstan-|psalm-)?template/', $name) === 1) {
        preg_match('/^(\S+)(?:\s+(of|as|super)\s+(.*))?/s', $body, $match);
        [$bound] = splitType($match[3] ?? '');

        return ($match[1] ?? '').(isset($match[2]) ? ' '.$match[2].' '.$bound : '');
    }

    if (preg_match('/^(&?\.\.\.)?\$\w+/', ltrim($rest), $variable) === 1) {
        return $type.' '.$variable[0];
    }

    return $type;
}

/**
 * Splits a phpdoc type off the front of a tag body: brackets nest, and a space only ends the type
 * outside them and away from a union, intersection or callable return colon.
 *
 * @return array{string, string}
 */
function splitType(string $body): array
{
    $depth = 0;
    $length = strlen($body);

    for ($i = 0; $i < $length; $i++) {
        $char = $body[$i];

        if ($char === '"' || $char === "'") {
            $end = strpos($body, $char, $i + 1);
            $i = $end === false ? $length : $end;
        } elseif (str_contains('<{([', $char)) {
            $depth++;
        } elseif (str_contains('>})]', $char)) {
            $depth--;
        } elseif (ctype_space($char) && $depth === 0) {
            $next = ltrim(substr($body, $i));
            $previous = rtrim(substr($body, 0, $i));

            if (! str_starts_with($next, '|') && ! str_starts_with($next, '&') && ! str_starts_with($next, ':')
                && ! str_ends_with($previous, '|') && ! str_ends_with($previous, '&') && ! str_ends_with($previous, ':')) {
                break;
            }
        }
    }

    return [(string) preg_replace('/\s+/', '', substr($body, 0, $i)), substr($body, $i)];
}

/**
 * Splits script or stylesheet source into whitespace-separated runs with comments removed. A
 * string, template literal or regex literal stays whole inside its run, and a run of whitespace
 * holding a line break becomes one break token, since a line break is syntax in JavaScript.
 *
 * @return list<array{string, int}>
 */
function scriptTokens(string $source, int $firstLine = 1, bool $javascript = true): array
{
    $tokens = [];
    $run = '';
    $runLine = $line = $firstLine;
    $length = strlen($source);
    $flush = function () use (&$tokens, &$run, &$runLine): void {
        if ($run !== '') {
            $tokens[] = [$run, $runLine];
        }
        $run = '';
    };
    $break = function () use (&$tokens, &$line, $flush): void {
        $flush();

        if ($tokens !== [] && $tokens[array_key_last($tokens)][0] !== "\n") {
            $tokens[] = ["\n", $line];
        }
    };
    $append = function (string $text) use (&$run, &$runLine, &$line): void {
        if ($run === '') {
            $runLine = $line;
        }
        $run .= $text;
        $line += substr_count($text, "\n");
    };

    for ($i = 0; $i < $length;) {
        $char = $source[$i];
        $pair = substr($source, $i, 2);

        if ($char === "\n") {
            $break();
            $line++;
            $i++;
        } elseif (ctype_space($char)) {
            $flush();
            $i++;
        } elseif ($javascript && $pair === '//') {
            $flush();
            $end = strpos($source, "\n", $i);
            $i = $end === false ? $length : $end;
        } elseif ($pair === '/*') {
            $end = strpos($source, '*/', $i + 2);
            $end = $end === false ? $length : $end + 2;
            $newlines = substr_count($source, "\n", $i, $end - $i);
            $newlines > 0 ? $break() : $flush();
            $line += $newlines;
            $i = $end;
        } elseif ($char === '"' || $char === "'" || ($javascript && $char === '`')) {
            $end = literalEnd($source, $i);
            $append(substr($source, $i, $end - $i));
            $i = $end;
        } elseif ($javascript && $char === '/' && regexAllowed($run, $tokens)) {
            $end = regexEnd($source, $i);
            $append(substr($source, $i, $end - $i));
            $i = $end;
        } else {
            $append($char);
            $i++;
        }
    }

    $flush();

    return $tokens;
}

/** The offset just past the string or template literal opening at $start. */
function literalEnd(string $source, int $start): int
{
    $quote = $source[$start];
    $length = strlen($source);

    for ($i = $start + 1; $i < $length; $i++) {
        $char = $source[$i];

        if ($char === '\\') {
            $i++;
        } elseif ($char === $quote) {
            return $i + 1;
        } elseif ($quote !== '`' && $char === "\n") {
            return $i;
        } elseif ($quote === '`' && substr($source, $i, 2) === '${') {
            $i = expressionEnd($source, $i + 2) - 1;
        }
    }

    return $length;
}

/** The offset just past the `}` closing a template expression that opens before $start. */
function expressionEnd(string $source, int $start): int
{
    $depth = 1;
    $length = strlen($source);

    for ($i = $start; $i < $length; $i++) {
        $char = $source[$i];

        if ($char === '"' || $char === "'" || $char === '`') {
            $i = literalEnd($source, $i) - 1;
        } elseif ($char === '{') {
            $depth++;
        } elseif ($char === '}' && --$depth === 0) {
            return $i + 1;
        }
    }

    return $length;
}

function regexEnd(string $source, int $start): int
{
    $length = strlen($source);
    $class = false;

    for ($i = $start + 1; $i < $length; $i++) {
        $char = $source[$i];

        if ($char === '\\') {
            $i++;
        } elseif ($char === "\n") {
            return $i;
        } elseif ($char === '[') {
            $class = true;
        } elseif ($char === ']') {
            $class = false;
        } elseif ($char === '/' && ! $class) {
            $i++;

            while ($i < $length && ctype_alpha($source[$i])) {
                $i++;
            }

            return $i;
        }
    }

    return $length;
}

/**
 * A slash opens a regex where an expression may start: after an operator or an opening bracket,
 * at the start of input, or after a keyword such as return.
 *
 * @param  list<array{string, int}>  $tokens
 */
function regexAllowed(string $run, array $tokens): bool
{
    $previous = $run;

    for ($i = count($tokens) - 1; $previous === '' && $i >= 0; $i--) {
        $previous = $tokens[$i][0] === "\n" ? '' : $tokens[$i][0];
    }

    if ($previous === '') {
        return true;
    }

    if (preg_match('/(?:^|[^\w$])(return|typeof|case|do|else|in|of|new|delete|void|throw|yield|await)$/', $previous) === 1) {
        return true;
    }

    return str_contains('(,=:[!&|?{};+-*%<>~^', substr($previous, -1));
}

/** @return list<array{string, int}> */
function vueTokens(string $source): array
{
    $tokens = [];
    $template = $source;

    foreach (['script' => true, 'style' => false] as $tag => $javascript) {
        preg_match_all("#(<{$tag}\\b[^>]*>)(.*?)</{$tag}>#s", $source, $blocks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($blocks as $block) {
            $tokens[] = [$block[1][0], substr_count($source, "\n", 0, $block[1][1]) + 1];
            array_push($tokens, ...scriptTokens($block[2][0], substr_count($source, "\n", 0, $block[2][1]) + 1, $javascript));
            $template = str_replace($block[0][0], str_repeat("\n", substr_count($block[0][0], "\n")), $template);
        }
    }

    $template = (string) preg_replace_callback('/<!--.*?-->|\{\{--.*?--\}\}/s', fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")), $template);
    $line = 1;

    foreach (explode("\n", $template) as $text) {
        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $tokens[] = [$word, $line];
        }
        $line++;
    }

    return $tokens;
}

/** @return list<array{string, int}>|null */
function tokens(string $path, string $source): ?array
{
    return match (pathinfo($path, PATHINFO_EXTENSION)) {
        'php' => str_ends_with($path, '.blade.php') ? vueTokens($source) : phpTokens($source),
        'ts', 'js', 'mjs', 'cjs' => scriptTokens($source),
        'css' => scriptTokens($source, javascript: false),
        'vue' => vueTokens($source),
        default => null,
    };
}

function firstDifference(string $path, string $old, string $new): ?string
{
    $before = tokens($path, $old);
    $after = tokens($path, $new);

    if ($before === null || $after === null) {
        return $old === $new ? null : "{$path}: cannot prove a .".pathinfo($path, PATHINFO_EXTENSION).' file comment-only';
    }

    $count = max(count($before), count($after));

    for ($i = 0; $i < $count; $i++) {
        if (($before[$i][0] ?? null) !== ($after[$i][0] ?? null)) {
            $show = fn (?array $token): string => $token === null ? 'end of file' : "line {$token[1]} `".str_replace("\n", '\n', mb_strimwidth($token[0], 0, 80, '...')).'`';
            $hint = str_contains(($before[$i][0] ?? '').($after[$i][0] ?? ''), "\n") && ($before[$i][0] ?? '') !== "\n" && ($after[$i][0] ?? '') !== "\n"
                ? ' (inside a multi-line string, whose embedded comments this tool reads as code: review by hand)' : '';

            return "{$path}: first difference at token ".($i + 1).', old '.$show($before[$i] ?? null).' / new '.$show($after[$i] ?? null).$hint;
        }
    }

    return null;
}

/** @param  list<string>  $arguments */
function main(array $arguments): int
{
    $repo = getcwd() ?: '.';
    $target = null;

    foreach ($arguments as $argument) {
        if (str_starts_with($argument, '--repo=')) {
            $repo = substr($argument, 7);
        } else {
            $target = $argument;
        }
    }

    if ($target === null) {
        fwrite(STDERR, "usage: code-unchanged.php [--repo=<dir>] <rev> | <from>..<to> | --worktree\n");

        return 2;
    }

    $git = function (string $command) use ($repo): string {
        $process = proc_open('git -C '.escapeshellarg($repo).' '.$command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = (string) stream_get_contents($pipes[1]);

        return proc_close($process) === 0 ? $output : throw new \RuntimeException("git {$command} failed");
    };

    [$from, $to] = match (true) {
        $target === '--worktree' => ['HEAD', null],
        str_contains($target, '..') => explode('..', $target, 2),
        default => ["{$target}^", $target],
    };

    $read = fn (?string $revision, string $file): string => $revision === null
        ? (string) file_get_contents("{$repo}/{$file}")
        : $git('show '.escapeshellarg("{$revision}:{$file}"));

    $checked = $skipped = 0;
    $range = escapeshellarg($from).($to === null ? '' : ' '.escapeshellarg($to));

    foreach (array_filter(explode("\n", $git("diff -M --name-status {$range}"))) as $entry) {
        $fields = explode("\t", $entry);
        $oldPath = $fields[1];
        $newPath = $fields[2] ?? $fields[1];

        if (preg_match('/\.(md|mdx)$/', $newPath) === 1) {
            $skipped++;

            continue;
        }

        $difference = match ($fields[0][0]) {
            'A' => "{$newPath}: added",
            'D' => "{$oldPath}: deleted",
            default => firstDifference($newPath, $read($from, $oldPath), $read($to, $newPath)),
        };

        if ($difference !== null) {
            fwrite(STDOUT, $difference."\n");

            return 1;
        }

        $checked++;
    }

    $plural = fn (int $count, string $noun): string => "{$count} {$noun}".($count === 1 ? '' : 's');
    fwrite(STDOUT, 'code unchanged: '.$plural($checked, 'file').' checked, '.$plural($skipped, 'markdown file')." skipped\n");

    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(main(array_slice($argv, 1)));
}
