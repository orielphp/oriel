<?php

declare(strict_types=1);

use Oriel\Oriel\Dev\ParityParser;

/**
 * Guards docs/gap-to-one.md against the rows it maps. The map is a PLAN over
 * the `missing` and `partial` rows of docs/filament-parity.md: every one of
 * them appears in it exactly once, carrying a bin and a tier, and it names no
 * row that is not one of them.
 *
 * It asserts SET IDENTITY rather than counts, and that is the whole point of
 * the guard rather than a strictness preference. tests/ParitySummaryTest.php
 * checks counts, and on 2026-09-15 that turned out to be insufficient in a way
 * this map cannot afford: ADR-0080 moved `Soft-delete action family` and
 * `Soft-delete resource support` to `full` and correctly updated every count
 * line in parity-summary.md, while that page's PROSE went on naming both rows
 * as absent. The counts were right and the list was wrong, so a count guard saw
 * nothing. A map whose whole content is a list has to be guarded on the list.
 *
 * A row's SIZE may be `—` (unsized) in exactly two places. On a TAIL row,
 * because the tiering says a triage size is honest where a fake-precise one is
 * not. And on a DECIDE row at any tier, because a DECIDE row's size IS what its
 * checkpoint decides — `Data source (query vs static records)` is the clean
 * case, where the two candidate answers differ by a whole tier and writing
 * either number down would be inventing the verdict. A BUILD or
 * REFUSE-CANDIDATE anchor carries a size or the suite goes red.
 */
/**
 * One mapped row: `| <feature> | <BIN> | <SIZE> | <TIER> | <rests on> |`.
 *
 * The feature cell is verbatim from the inventory, which is what makes set
 * identity checkable at all. Escaped pipes inside a feature name would break
 * this, and none of the 62 carries one (if one ever does, this pattern is where
 * it surfaces, as a row that fails to parse and then fails set identity).
 */
const GAP_MAP_ROW_LINE = '/^\| (?<feature>[^|]+?) \| (?<bin>BUILD|REFUSE-CANDIDATE|DECIDE) \| (?<size>XS|S|S-M|M|M-L|L|—) \| (?<tier>ANCHOR|TAIL) \|/m';

/**
 * The map's headline, which states the gap it claims to cover.
 */
const GAP_MAP_TOTAL_LINE = '/^_(\d+) gap rows: (\d+) missing, (\d+) partial\._$/m';

/**
 * @return list<array{feature: string, bin: string, size: string, tier: string}>
 */
function gapMapRows(): array
{
    static $rows = null;

    if ($rows !== null) {
        return $rows;
    }

    preg_match_all(GAP_MAP_ROW_LINE, file_get_contents(docsPath('gap-to-one.md')), $matches, PREG_SET_ORDER);

    $rows = array_map(
        fn (array $m): array => [
            'feature' => trim($m['feature']),
            'bin' => $m['bin'],
            'size' => $m['size'],
            'tier' => $m['tier'],
        ],
        $matches,
    );

    return $rows;
}

/**
 * Every `missing` or `partial` feature in the inventory, which is exactly the
 * 1.0 gap under the recorded release bar.
 *
 * @return list<string>
 */
function parityGapFeatures(): array
{
    static $features = null;

    if ($features !== null) {
        return $features;
    }

    $doc = (new ParityParser)->parse(file_get_contents(docsPath('filament-parity.md')));

    $features = [];

    foreach ($doc['domains'] as $domain) {
        foreach ($domain['rows'] as $row) {
            if (in_array($row['status'], ['missing', 'partial'], true)) {
                $features[] = $row['feature'];
            }
        }
    }

    sort($features);

    return $features;
}

it('parses rows from the map at all', function (): void {
    // POSITIVE CONTROL. Every assertion below compares the map's parsed rows
    // against the inventory, and a map whose table shape has drifted parses to
    // zero rows and would then only fail the identity test with a confusing
    // message. This says so directly.
    expect(gapMapRows())->not->toBeEmpty(
        'docs/gap-to-one.md parses to zero rows, so the row table has changed shape and GAP_MAP_ROW_LINE no longer matches it.',
    );
});

it('maps exactly the missing and partial rows the inventory carries', function (): void {
    $mapped = array_column(gapMapRows(), 'feature');
    sort($mapped);

    $gap = parityGapFeatures();

    $unmapped = array_values(array_diff($gap, $mapped));
    $orphaned = array_values(array_diff($mapped, $gap));

    expect(['unmapped' => $unmapped, 'orphaned' => $orphaned])->toBe(
        ['unmapped' => [], 'orphaned' => []],
        'The map and the inventory disagree. "unmapped" rows are missing/partial and absent from the map; "orphaned" rows are in the map and no longer missing/partial (usually because a bundle shipped them).',
    );
});

it('maps each row exactly once', function (): void {
    $counts = array_count_values(array_column(gapMapRows(), 'feature'));

    expect(array_keys(array_filter($counts, fn (int $n): bool => $n > 1)))->toBe([]);
});

it('sizes every anchor it can honestly size', function (): void {
    $unsized = array_values(array_map(
        fn (array $row): string => $row['feature'],
        array_filter(
            gapMapRows(),
            fn (array $row): bool => $row['tier'] === 'ANCHOR' && $row['size'] === '—' && $row['bin'] !== 'DECIDE',
        ),
    ));

    expect($unsized)->toBe([], 'A BUILD or REFUSE-CANDIDATE anchor carries an unsized "—". Only a TAIL row may, or a DECIDE row whose size is what its checkpoint decides.');
});

it('leaves an unsized row only where being unsized is the point', function (): void {
    // POSITIVE CONTROL for the carve-out above. The DECIDE exemption is only
    // defensible while it is narrow: if every row drifted to "—" the guard
    // above would pass having checked nothing. The map is a sizing instrument,
    // so the overwhelming majority of it has to carry a number.
    $rows = gapMapRows();
    $unsized = array_filter($rows, fn (array $row): bool => $row['size'] === '—');

    expect(count($unsized))->toBeLessThan(
        (int) (count($rows) / 4),
        sprintf('%d of %d mapped rows are unsized. The map exists to carry sizes; that many "—" means it has stopped.', count($unsized), count($rows)),
    );
});

it('states a gap total that agrees with the inventory', function (): void {
    $doc = (new ParityParser)->parse(file_get_contents(docsPath('filament-parity.md')));

    $missing = 0;
    $partial = 0;

    foreach ($doc['domains'] as $domain) {
        foreach ($domain['rows'] as $row) {
            match ($row['status']) {
                'missing' => $missing++,
                'partial' => $partial++,
                default => null,
            };
        }
    }

    $matched = preg_match(GAP_MAP_TOTAL_LINE, file_get_contents(docsPath('gap-to-one.md')), $m);

    expect($matched)->toBe(1, 'docs/gap-to-one.md states no canonical gap total line.');

    expect([(int) $m[1], (int) $m[2], (int) $m[3]])->toBe(
        [$missing + $partial, $missing, $partial],
        sprintf('The map says %s gap rows (%s missing, %s partial); the inventory has %d (%d, %d).', $m[1], $m[2], $m[3], $missing + $partial, $missing, $partial),
    );
});

/**
 * THE MAP MUST BE A VALID DOCUMENT, and until 2026-09-16 it was not.
 *
 * Both assertions below exist because the map's own generator truncated its
 * cells, and neither the guard above nor any reader noticed for a day. The
 * truncation is not a rendering artifact: it is in the committed bytes, applied
 * at a ~290-character budget, and 56 of the row table's cells plus seventeen
 * residue and refuse-candidate bullets end mid-sentence in a literal U+2026.
 *
 * That is this document family's own defect class pointed at itself. The map's
 * fifth column is titled "What the size rests on", and a cell reading "because
 * it wants its own decision about which surfaces…" states no ground at all
 * while looking exactly like one that does. The 2026-09-15 read recorded 25
 * surviving citation corrections "here rather than on the board" and told a
 * later session to "read this page for the list"; that session was 2026-09-16,
 * and the list had been cut off inside the cells that held it.
 *
 * Worse, the truncation split a MULTI-BYTE CHARACTER. Line 269 carried a
 * dangling `e2 80` immediately before a complete `e2 80 a6`, so the file was not
 * valid UTF-8 at all. Every existing guard read it through PHP's byte-oriented
 * string functions and `preg_match` without the `u` modifier, so none of them
 * could see it, and it took decoding the file as text to find.
 *
 * The ceiling RATCHETS DOWN as cells are rewritten, and 2026-09-17 was the first
 * session to lower it: 73 to 56, because the refusal slate had to write all ten
 * refuse-candidate grounds out in full before it could vote on them. ADR-0082
 * lowered it again the next day, 56 to 47, by a different route: it did not
 * rewrite those nine cells, it CLOSED the rows they belonged to, so they left
 * the map with their truncation. ADR-0094 lowered it a third time, 47 to 23, by
 * the third route: it re-derived five cluster-Q cells at source and wrote them
 * out in full, plus the one carried member's cell, which is what the ceiling was
 * always for. ADR-0095 lowered it once more, 23 to 22, by that same third route:
 * the searchable family's own residue bullet was rewritten at source as the
 * member shipped. ADR-0100 lowered it 22 to 16 the same way: the position-8
 * sitting rewrote five truncated DECIDE cells and one truncated residue bullet
 * whole as it recorded their verdicts. That is the ceiling
 * working as intended in all three ways -- the number can only fall. That is the
 * clearest evidence the ceiling was worth keeping as a number rather than a ban:
 * two of those ten grounds turned out to be FALSE, and neither could be seen
 * while the sentence stating it stopped at an ellipsis.
 *
 * AND THE INSTRUMENT IT GUARDS HAS NO GENERATOR, which ADR-0094 D0 establishes
 * with three searches and their controls. The docblock above says "the map's own
 * generator truncated its cells", and the truncation is real while the generator
 * is not: the map is hand-maintained, the text was cut by a session's own output
 * once in 2026-09-15, and the only repair available is the one this ceiling
 * describes. Three sessions have now opened this map on a truncated cell and
 * re-derived its ground from nothing.
 *
 * The first assertion is the one that would have caught that. The second BOUNDS
 * the truncation rather than forbidding it, because forbidding it outright would
 * fail on 56 cells whose lost text cannot be recovered from anywhere: the full
 * strings were never committed. It records the count instead, so the damage is
 * visible and cannot quietly widen, and a session that rewrites a cell in full
 * lowers the number rather than leaving it.
 */
it('is a valid UTF-8 document', function (): void {
    $raw = file_get_contents(docsPath('gap-to-one.md'));

    // A positive control for the check itself: the map really does carry
    // multi-byte characters, so a pass cannot come from an all-ASCII file that
    // this assertion could never fail on.
    expect(preg_match('//u', $raw))->toBe(1, 'docs/gap-to-one.md is not valid UTF-8; the cell truncator has split a multi-byte character.');
    expect(strlen($raw))->toBeGreaterThan(mb_strlen($raw, 'UTF-8'));
});

it('does not truncate more of itself than it already has', function (): void {
    $raw = file_get_contents(docsPath('gap-to-one.md'));

    // Every line the generator cut short ends in the ellipsis it cut with.
    $truncated = preg_match_all('/…\s*\|?\s*$/mu', $raw);

    expect($truncated)->toBeLessThanOrEqual(
        16,
        'docs/gap-to-one.md has MORE truncated cells than the 16 recorded on 2026-09-24 (ADR-0100). A cell that ends mid-sentence states no ground, and the map\'s fifth column is titled "What the size rests on".',
    );
});
