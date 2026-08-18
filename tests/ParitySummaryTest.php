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
 * `_N rows: A full, B partial, C missing, D rejected, E oriel-only._`
 *
 * All five statuses are always spelled, zeros included, so the guard reads an
 * exact shape rather than an optional one and a status falling to zero is
 * visible rather than silently dropped.
 */
const SUMMARY_COUNT_LINE = '/^_(\d+) rows: (\d+) full, (\d+) partial, (\d+) missing, (\d+) rejected, (\d+) oriel-only\._$/m';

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

        $tally = [
            'rows' => (int) $m[1],
            'full' => (int) $m[2],
            'partial' => (int) $m[3],
            'missing' => (int) $m[4],
            'rejected' => (int) $m[5],
            'oriel-only' => (int) $m[6],
        ];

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
        $tally = ['rows' => count($domain['rows']), 'full' => 0, 'partial' => 0, 'missing' => 0, 'rejected' => 0, 'oriel-only' => 0];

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

    $summed = ['rows' => 0, 'full' => 0, 'partial' => 0, 'missing' => 0, 'rejected' => 0, 'oriel-only' => 0];

    foreach ($parsed as $tally) {
        foreach ($tally as $status => $count) {
            $summed[$status] += $count;
        }
    }

    expect(paritySummaryCounts()['total'])->toBe($summed);
});

it('names the re-examination that bins the rejected rows', function (): void {
    $summary = file_get_contents(docsPath('parity-summary.md'));

    expect($summary)->toContain('parity-reexamination.md');
});
