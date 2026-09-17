<?php

declare(strict_types=1);

use Oriel\Oriel\Dev\ParityParser;

/**
 * Guards docs/parity-summary.md against the rows it summarises. The summary is
 * a VIEW over docs/filament-parity.md, so every number on it is derived rather
 * than typed, and this test is what keeps the derivation honest: a domain added
 * to the inventory and not to the summary fails, a domain summarised that no
 * longer exists fails, and any count that disagrees with the parsed rows fails
 * with both numbers named.
 *
 * It exists because this inventory has produced four rotted summaries, each
 * true when written and never re-derived. A hand-written overview with
 * machine-checked counts is the shape that keeps the prose editorial and the
 * arithmetic guarded.
 */
/**
 * The canonical count line, one per domain heading plus one for the totals:
 * `_N rows: A full, B partial, C missing, D rejected, E settled, F oriel-only._`
 *
 * All six statuses are always spelled, zeros included, so the guard reads an
 * exact shape rather than an optional one and a status falling to zero is
 * visible rather than silently dropped. That is load-bearing for `settled`,
 * which is zero in nine of the eleven domains on the day it was added.
 *
 * The capture order must match `ParityParser::ROW_STATUSES`, because the tally
 * below reads the groups positionally against it.
 */
const SUMMARY_COUNT_LINE = '/^_(\d+) rows: (\d+) full, (\d+) partial, (\d+) missing, (\d+) rejected, (\d+) settled, (\d+) oriel-only\._$/m';

/**
 * An empty tally keyed by `ParityParser::ROW_STATUSES` in ITS order, with the
 * row total first.
 *
 * Derived rather than written out, because the same list used to be spelled
 * literally in three places here and the status vocabulary is extensible by
 * design: `rejected` was added on 2026-07-26 and `settled` on 2026-09-17. A
 * literal list makes a new status silently uncounted in one of the three,
 * which is the failure mode this whole file exists to prevent one layer up.
 *
 * @return array<string, int>
 */
function parityEmptyTally(): array
{
    return ['rows' => 0, ...array_fill_keys(ParityParser::ROW_STATUSES, 0)];
}

/**
 * @return array{total: array<string, int>, domains: array<string, array<string, int>>}
 */
function paritySummaryCounts(): array
{
    static $counts = null;

    if ($counts !== null) {
        return $counts;
    }

    $lines = explode("\n", file_get_contents(docsPath('parity-summary.md')));

    $total = [];
    $domains = [];
    $heading = null;

    foreach ($lines as $line) {
        if (str_starts_with($line, '## ')) {
            $heading = substr($line, 3);

            continue;
        }

        if (preg_match(SUMMARY_COUNT_LINE, $line, $m) !== 1) {
            continue;
        }

        $tally = parityEmptyTally();
        $tally['rows'] = (int) $m[1];

        foreach (array_keys($tally) as $offset => $status) {
            if ($offset === 0) {
                continue;
            }

            $tally[$status] = (int) $m[$offset + 1];
        }

        match (true) {
            $heading === null => $total = $tally,
            default => $domains[$heading] = $tally,
        };
    }

    return $counts = ['total' => $total, 'domains' => $domains];
}

/**
 * @return array<string, array<string, int>>
 */
function parityInventoryCounts(): array
{
    static $counts = null;

    if ($counts !== null) {
        return $counts;
    }

    $doc = (new ParityParser)->parse(file_get_contents(docsPath('filament-parity.md')));

    $counts = [];

    foreach ($doc['domains'] as $domain) {
        $tally = parityEmptyTally();
        $tally['rows'] = count($domain['rows']);

        foreach ($domain['rows'] as $row) {
            $tally[$row['status']]++;
        }

        $counts[$domain['name']] = $tally;
    }

    return $counts;
}

it('summarises exactly the domains the inventory carries', function (): void {
    $summarised = array_keys(paritySummaryCounts()['domains']);
    $inventory = array_keys(parityInventoryCounts());

    sort($summarised);
    sort($inventory);

    expect($summarised)->toBe($inventory);
});

it('states counts that agree with the parsed rows, per domain', function (): void {
    $summary = paritySummaryCounts()['domains'];

    $disagreements = [];

    foreach (parityInventoryCounts() as $domain => $parsed) {
        $stated = $summary[$domain] ?? null;

        if ($stated === null) {
            continue;
        }

        foreach ($parsed as $status => $count) {
            if ($stated[$status] !== $count) {
                $disagreements[] = sprintf(
                    '%s: says %d %s, the rows have %d',
                    $domain,
                    $stated[$status],
                    $status,
                    $count,
                );
            }
        }
    }

    expect($disagreements)->toBe([]);
});

it('states a total that is the sum of the domains', function (): void {
    $parsed = parityInventoryCounts();

    $summed = parityEmptyTally();

    foreach ($parsed as $tally) {
        foreach ($tally as $status => $count) {
            $summed[$status] += $count;
        }
    }

    expect(paritySummaryCounts()['total'])->toBe($summed);
});

/**
 * The PROSE row count, which the canonical-count guard above cannot see.
 *
 * `SUMMARY_COUNT_LINE` is anchored to `^_N rows: ..._$`, so every number it
 * checks lives on a canonical line. The opening sentence of this page is not
 * one, and on 2026-09-13 it still read "without scanning 246 rows" against a
 * board of 252 — stale since 2026-09-03, across six increments, in the first
 * sentence of the instrument written to stop exactly this. That is the sixth
 * rotted summary line this inventory has produced and the only one inside its
 * own guard's file.
 *
 * The guard is scoped to the INTRO rather than to the whole document on
 * purpose, and the scoping is the design rather than a shortcut: the dated
 * re-derivation log below deliberately names every historical total (242, 243,
 * 245, 246, 247, 248, 251) and those are correct history, so a document-wide
 * rule would have to ban the truth to catch the error. Everything before the
 * log's first entry is present tense, and a present-tense row count has exactly
 * one right answer.
 */
it('states a current row count in its prose that agrees with the rows', function (): void {
    $summary = file_get_contents(docsPath('parity-summary.md'));

    $logStart = strpos($summary, 'Written 2026-08-18 against');

    expect($logStart)->not->toBeFalse(
        'The dated re-derivation log no longer starts with "Written 2026-08-18 against", so this guard is scoping to the wrong region and is checking nothing.',
    );

    $intro = substr($summary, 0, (int) $logStart);

    $total = 0;

    foreach (parityInventoryCounts() as $tally) {
        $total += $tally['rows'];
    }

    preg_match_all('/(\d+) rows/', $intro, $matches);

    // POSITIVE CONTROL: the intro must actually STATE a count, or this test
    // passes on a page that says nothing and the guard is vacuous.
    expect($matches[1])->not->toBeEmpty(
        'The summary intro states no row count at all, so this guard is asserting nothing.',
    );

    foreach ($matches[1] as $stated) {
        expect((int) $stated)->toBe(
            $total,
            sprintf('The summary intro says %s rows; the inventory has %d.', $stated, $total),
        );
    }
});

it('names the re-examination that bins the rejected rows', function (): void {
    $summary = file_get_contents(docsPath('parity-summary.md'));

    expect($summary)->toContain('parity-reexamination.md');
});
