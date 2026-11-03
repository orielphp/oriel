<?php

declare(strict_types=1);

/*
 * Rewrites the `path:line` citations in docs/ and CLAUDE.md after commits that moved lines, using
 * the old-to-new line map of each changed file. A citation whose line or file is gone is refused,
 * and one refusal writes nothing. A citation pinned to a commit (`path:line@sha`) never moves.
 *
 *   php8.5 dev/remap-citations.php [--repo=<dir>] [--prefix=<prefix> [--docs=<dir>]] <rev> | <from>..<to>
 *
 * The docs are the changed repository's own. With --prefix, citations of a sibling are remapped in
 * the docs of the current directory instead: --repo=../oriel-vue3 --prefix=../oriel-vue3/.
 */

namespace Oriel\Oriel\Dev\RemapCitations;

const ROOTS = 'src|tests|dev|bin|config|resources|database|docs|fixtures|protocol|\.github';

function citationPattern(string $prefix = ''): string
{
    $path = $prefix === '' ? '(?:'.ROOTS.')/[\w./-]*\w\.[A-Za-z]+' : '[\w./-]*\w\.[A-Za-z]+';

    return '#(?<![\w./@-])'.preg_quote($prefix, '#').'('.$path.'):(\d+(?:-\d+)?(?:,\d+(?:-\d+)?)*)(@[0-9a-f]{7,40})?(?![\w-])#';
}

/**
 * Each file a unified diff changes, keyed by its old path: its new path (null once deleted) and
 * its hunks as [old start, old count, new start, new count].
 *
 * @return array<string, array{path: ?string, hunks: list<array{int, int, int, int}>}>
 */
function changedFiles(string $diff): array
{
    $files = [];
    $current = null;

    foreach (explode("\n", $diff) as $line) {
        $line = rtrim($line, "\r");

        if (preg_match('#^diff --git a/(.+) b/(.+)$#', $line, $match) === 1) {
            $current = $match[1];
            $files[$current] = ['path' => $match[2], 'hunks' => []];
        } elseif ($current !== null && str_starts_with($line, '+++ /dev/null')) {
            $files[$current]['path'] = null;
        } elseif ($current !== null && preg_match('/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/', $line, $match) === 1) {
            $files[$current]['hunks'][] = [(int) $match[1], ($match[2] ?? '') === '' ? 1 : (int) $match[2], (int) $match[3], ($match[4] ?? '') === '' ? 1 : (int) $match[4]];
        }
    }

    return $files;
}

/**
 * The new number of an old line, or null when the line was deleted or rewritten.
 *
 * @param  list<array{int, int, int, int}>  $hunks
 */
function mapLine(array $hunks, int $line): ?int
{
    $shift = 0;

    foreach ($hunks as [$oldStart, $oldCount, , $newCount]) {
        $after = $oldCount === 0 ? $oldStart : $oldStart + $oldCount - 1;

        if ($line <= $after && $oldCount === 0) {
            break;
        }

        if ($line < $oldStart) {
            break;
        }

        if ($line <= $after) {
            return null;
        }

        $shift += $newCount - $oldCount;
    }

    return $line + $shift;
}

/**
 * The rewritten text, the refusals, the citations whose line changed and every citation naming a
 * changed file.
 *
 * @param  array<string, array{path: ?string, hunks: list<array{int, int, int, int}>}>  $files
 * @return array{string, list<string>, int, int}
 */
function remapText(string $text, array $files, string $prefix = ''): array
{
    $refused = [];
    $changed = $processed = 0;
    $lines = explode("\n", $text);

    foreach ($lines as $number => $line) {
        $lines[$number] = (string) preg_replace_callback(citationPattern($prefix), function (array $match) use ($files, $prefix, $number, &$refused, &$changed, &$processed): string {
            [$citation, $path, $spec] = $match;
            $file = $files[$path] ?? null;

            if ($file === null || ($match[3] ?? '') !== '') {
                return $citation;
            }

            if ($file['path'] === null) {
                $refused[] = 'line '.($number + 1).": {$prefix}{$path}:{$spec} (the file was deleted)";

                return $citation;
            }

            $gone = null;
            $mapped = preg_replace_callback('/\d+/', function (array $digits) use ($file, &$gone): string {
                $line = mapLine($file['hunks'], (int) $digits[0]);
                $gone ??= $line === null ? $digits[0] : null;

                return (string) ($line ?? $digits[0]);
            }, $spec);

            if ($gone !== null) {
                $refused[] = 'line '.($number + 1).": {$prefix}{$path}:{$spec} (line {$gone} was deleted)";

                return $citation;
            }

            $processed++;
            $remapped = $prefix.$file['path'].':'.$mapped;
            $changed += $remapped === $citation ? 0 : 1;

            return $remapped;
        }, $line);
    }

    return [implode("\n", $lines), $refused, $changed, $processed];
}

/** @param  list<string>  $arguments */
function main(array $arguments): int
{
    $repo = getcwd() ?: '.';
    $prefix = '';
    $docs = $target = null;

    foreach ($arguments as $argument) {
        match (true) {
            str_starts_with($argument, '--repo=') => $repo = substr($argument, 7),
            str_starts_with($argument, '--prefix=') => $prefix = substr($argument, 9),
            str_starts_with($argument, '--docs=') => $docs = substr($argument, 7),
            default => $target = $argument,
        };
    }

    $docs ??= $prefix === '' ? $repo : (getcwd() ?: '.');

    if ($target === null) {
        fwrite(STDERR, "usage: remap-citations.php [--repo=<dir>] [--prefix=<prefix> [--docs=<dir>]] <rev> | <from>..<to>\n");

        return 2;
    }

    $range = str_contains($target, '..') ? $target : "{$target}^..{$target}";
    $files = changedFiles((string) shell_exec('git -C '.escapeshellarg($repo).' diff -U0 -M --no-color '.escapeshellarg($range)));
    $refused = $written = [];
    $changed = $processed = 0;

    foreach (array_filter(explode("\n", (string) shell_exec('git -C '.escapeshellarg($docs).' ls-files docs CLAUDE.md'))) as $doc) {
        if (preg_match('/\.(md|mdx)$/', $doc) !== 1) {
            continue;
        }

        $text = (string) file_get_contents("{$docs}/{$doc}");
        [$rewritten, $docRefused, $docChanged, $docProcessed] = remapText($text, $files, $prefix);

        foreach ($docRefused as $refusal) {
            $refused[] = "{$doc} {$refusal}";
        }

        $processed += $docProcessed;

        if ($rewritten !== $text) {
            $written[$doc] = $rewritten;
            $changed += $docChanged;
        }
    }

    if ($refused !== []) {
        fwrite(STDOUT, "refused, nothing written:\n".implode("\n", $refused)."\n");

        return 1;
    }

    foreach ($written as $doc => $rewritten) {
        file_put_contents("{$docs}/{$doc}", $rewritten);
    }

    fwrite(STDOUT, "remapped {$changed} ".($changed === 1 ? 'citation' : 'citations').' in '.count($written).' '.(count($written) === 1 ? 'file' : 'files')." ({$processed} processed)\n");

    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(main(array_slice($argv, 1)));
}
