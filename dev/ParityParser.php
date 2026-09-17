<?php

declare(strict_types=1);

namespace Oriel\Oriel\Dev;

/**
 * Parses docs/filament-parity.md into a structured inventory for the parity
 * dashboard. The parser is the guard: an unrecognized table header, an unknown
 * status or achievability value, an empty domain section, an unknown section,
 * or a scorecard that disagrees with the domain sections raises a loud
 * ParityParseException, never a silently dropped row.
 *
 * @phpstan-type Block array{type: 'p', text: string}|array{type: 'ul', items: list<string>}|array{type: 'table', header: list<string>, rows: list<list<string>>}
 * @phpstan-type Blocks list<Block>
 */
final class ParityParser
{
    private const array DOMAIN_TABLE_HEADER = ['Feature', 'Filament v5', 'Oriel', 'Status'];

    private const array SCORECARD_HEADER = ['Domain', 'Parity', 'Headline'];

    private const array ACHIEVABLE_HEADER = ['API', 'Domain', 'Achievability', 'Note'];

    private const array CONSTRAINED_HEADER = ['API', 'Domain', 'Achievability', 'Constraint'];

    /**
     * `rejected` is a DELIBERATE decision not to build, extended into the
     * vocabulary on 2026-07-26 because `missing` was conflating it with "not
     * built yet" and the roadmap is elected from these counts. A rejected row
     * states its reason inline, and its achievability may still be `yes`: the
     * notification bell is something Oriel could build and has chosen not to.
     *
     * `settled` is the same correction for the OTHER end of a row, extended on
     * 2026-09-17 by the twelfth election's refusal slate. It means built as far
     * as Oriel intends to build it, with every remaining v5 member refused on a
     * stated ground. Before it existed, such a row had three spellings and all
     * three lied. `full` is false, because a v5 member really is absent.
     * `rejected` reads as "not built" over a row that is nearly complete, which
     * is wrong for a `MarkdownEditor` that ships its whole editor and refuses
     * three setters. And `partial` keeps the row counting toward the 1.0 gap
     * forever, which is what the gap read meant by "stays partial forever by
     * design" and is exactly the overstatement that read existed to remove.
     *
     * The line between `settled` and `rejected` is what shipped, not how the
     * decision was reached: a row with nothing built is `rejected`, a row built
     * out to its refused edge is `settled`. Both are decisions, so NEITHER
     * counts toward the 1.0 gap, which is `missing` plus `partial` alone.
     */
    public const array ROW_STATUSES = ['full', 'partial', 'missing', 'rejected', 'settled', 'oriel-only'];

    public const array SCORECARD_PARITIES = ['Full', 'Strong', 'Partial', 'Missing'];

    /**
     * `rejected` is the same correction one layer out (2026-07-26). The row
     * statuses had stopped conflating "not built yet" with "decided against",
     * while the two roadmap tables still had to spell a decision as `partial`
     * or `no`, which reads as a gap waiting for bandwidth. The roadmap is
     * elected from these tables, so a decision has to be countable here too. It
     * answers a different question from the row status: the status says what
     * Oriel does today, the achievability says whether the API is worth
     * electing, and `rejected` is the answer "no, and not because we cannot".
     */
    public const array ACHIEVABILITIES = ['yes', 'partial', 'no', 'rejected'];

    /**
     * @return array{
     *     title: string,
     *     intro: Blocks,
     *     methodology: Blocks,
     *     scorecard: list<array{domain: string, parity: string, headline: string}>,
     *     domains: list<array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}>,
     *     intentional: Blocks,
     *     achievable: array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>},
     *     constrained: array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>},
     *     closing: Blocks,
     * }
     */
    public function parse(string $markdown): array
    {
        [$title, $preamble, $sections] = $this->split($markdown);

        $result = [
            'title' => $title,
            'intro' => $this->blocks($preamble),
            'methodology' => [],
            'scorecard' => [],
            'domains' => [],
            'intentional' => [],
            'achievable' => ['intro' => [], 'rows' => []],
            'constrained' => ['intro' => [], 'rows' => []],
            'closing' => [],
        ];

        foreach ($sections as [$heading, $lines]) {
            $blocks = $this->blocks($lines);

            match (true) {
                $heading === 'Methodology' => $result['methodology'] = $blocks,
                $heading === 'Scorecard' => $result['scorecard'] = $this->scorecard($blocks),
                $heading === 'Intentional divergences and why' => $result['intentional'] = $blocks,
                str_starts_with($heading, 'Achievable') => $result['achievable'] = $this->roadmap($heading, $blocks, self::ACHIEVABLE_HEADER),
                $heading === 'Technically constrained by SDUI' => $result['constrained'] = $this->roadmap($heading, $blocks, self::CONSTRAINED_HEADER),
                str_starts_with($heading, 'Closing') => $result['closing'] = $blocks,
                default => $result['domains'][] = $this->domain($heading, $blocks),
            };
        }

        if ($result['domains'] === []) {
            throw new ParityParseException('No domain sections were parsed.');
        }

        if ($result['scorecard'] === []) {
            throw new ParityParseException('No scorecard table was parsed.');
        }

        if (count($result['scorecard']) !== count($result['domains'])) {
            throw new ParityParseException(sprintf(
                'The scorecard lists %d domains but %d domain sections were parsed; the two must agree.',
                count($result['scorecard']),
                count($result['domains']),
            ));
        }

        if ($result['achievable']['rows'] === [] || $result['constrained']['rows'] === []) {
            throw new ParityParseException('The achievability roadmap tables must both be present and non-empty.');
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: list<string>, 2: list<array{0: string, 1: list<string>}>}
     */
    private function split(string $markdown): array
    {
        $lines = preg_split('/\R/', $markdown);

        if ($lines === false) {
            throw new ParityParseException('The document could not be split into lines.');
        }

        $title = null;
        $preamble = [];
        $sections = [];
        $current = null;

        foreach ($lines as $line) {
            if ($title === null) {
                if (trim($line) === '') {
                    continue;
                }

                if (! str_starts_with($line, '# ')) {
                    throw new ParityParseException('The document must open with a level-one title.');
                }

                $title = trim(substr($line, 2));

                continue;
            }

            if (str_starts_with($line, '## ')) {
                if ($current !== null) {
                    $sections[] = $current;
                }

                $current = [trim(substr($line, 3)), []];

                continue;
            }

            if ($current === null) {
                $preamble[] = $line;

                continue;
            }

            $current[1][] = $line;
        }

        if ($current !== null) {
            $sections[] = $current;
        }

        if ($title === null) {
            throw new ParityParseException('The document is empty.');
        }

        return [$title, $preamble, $sections];
    }

    /**
     * @param  list<string>  $lines
     * @return Blocks
     */
    private function blocks(array $lines): array
    {
        $blocks = [];
        $index = 0;
        $count = count($lines);

        while ($index < $count) {
            $line = $lines[$index];

            if (trim($line) === '') {
                $index++;

                continue;
            }

            if (str_starts_with($line, '|')) {
                $tableLines = [];

                while ($index < $count && str_starts_with($lines[$index], '|')) {
                    $tableLines[] = $lines[$index];
                    $index++;
                }

                $blocks[] = $this->table($tableLines);

                continue;
            }

            if (str_starts_with($line, '- ')) {
                $items = [];

                while ($index < $count && str_starts_with($lines[$index], '- ')) {
                    $items[] = trim(substr($lines[$index], 2));
                    $index++;
                }

                $blocks[] = ['type' => 'ul', 'items' => $items];

                continue;
            }

            $paragraph = [];

            while ($index < $count && trim($lines[$index]) !== '' && ! str_starts_with($lines[$index], '|') && ! str_starts_with($lines[$index], '- ')) {
                $paragraph[] = trim($lines[$index]);
                $index++;
            }

            $blocks[] = ['type' => 'p', 'text' => implode(' ', $paragraph)];
        }

        return $blocks;
    }

    /**
     * @param  list<string>  $lines
     * @return array{type: 'table', header: list<string>, rows: list<list<string>>}
     */
    private function table(array $lines): array
    {
        if (count($lines) < 3) {
            throw new ParityParseException(sprintf('A table needs a header, a separator, and at least one row; got %d lines starting "%s".', count($lines), $lines[0]));
        }

        $header = $this->cells($lines[0]);

        if (preg_match('/^[\s|:-]+$/', $lines[1]) !== 1) {
            throw new ParityParseException(sprintf('Expected a table separator row, got "%s".', $lines[1]));
        }

        $rows = [];

        foreach (array_slice($lines, 2) as $line) {
            $cells = $this->cells($line);

            if (count($cells) !== count($header)) {
                throw new ParityParseException(sprintf('Row "%s" has %d cells; its table header has %d.', $line, count($cells), count($header)));
            }

            $rows[] = $cells;
        }

        return ['type' => 'table', 'header' => $header, 'rows' => $rows];
    }

    /**
     * @return list<string>
     */
    private function cells(string $line): array
    {
        $line = trim($line);
        $line = trim($line, '|');
        $line = str_replace('\|', "\x00", $line);

        return array_values(array_map(
            static fn (string $cell): string => str_replace("\x00", '|', trim($cell)),
            explode('|', $line),
        ));
    }

    /**
     * @param  Blocks  $blocks
     * @return array{type: 'table', header: list<string>, rows: list<list<string>>}
     */
    private function onlyTable(string $heading, array $blocks, ?array $expectedHeader = null): array
    {
        $tables = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] === 'table'));

        if (count($tables) !== 1) {
            throw new ParityParseException(sprintf('Section "%s" must contain exactly one table, found %d.', $heading, count($tables)));
        }

        if ($expectedHeader !== null && $tables[0]['header'] !== $expectedHeader) {
            throw new ParityParseException(sprintf(
                'Section "%s" has an unrecognized table header [%s]; expected [%s].',
                $heading,
                implode(', ', $tables[0]['header']),
                implode(', ', $expectedHeader),
            ));
        }

        return $tables[0];
    }

    /**
     * @param  Blocks  $blocks
     * @return list<array{domain: string, parity: string, headline: string}>
     */
    private function scorecard(array $blocks): array
    {
        $table = $this->onlyTable('Scorecard', $blocks, self::SCORECARD_HEADER);

        return array_map(function (array $cells): array {
            if (! in_array($cells[1], self::SCORECARD_PARITIES, strict: true)) {
                throw new ParityParseException(sprintf('Unknown scorecard parity "%s" on domain "%s"; the vocabulary is [%s].', $cells[1], $cells[0], implode(', ', self::SCORECARD_PARITIES)));
            }

            return ['domain' => $cells[0], 'parity' => $cells[1], 'headline' => $cells[2]];
        }, $table['rows']);
    }

    /**
     * @param  Blocks  $blocks
     * @param  list<string>  $expectedHeader
     * @return array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>}
     */
    private function roadmap(string $heading, array $blocks, array $expectedHeader): array
    {
        $table = $this->onlyTable($heading, $blocks, $expectedHeader);

        $rows = array_map(function (array $cells) use ($heading): array {
            if (! in_array($cells[2], self::ACHIEVABILITIES, strict: true)) {
                throw new ParityParseException(sprintf('Unknown achievability "%s" on "%s" in section "%s"; the vocabulary is [%s].', $cells[2], $cells[0], $heading, implode(', ', self::ACHIEVABILITIES)));
            }

            return ['api' => $cells[0], 'domain' => $cells[1], 'achievability' => $cells[2], 'note' => $cells[3]];
        }, $table['rows']);

        $intro = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] !== 'table'));

        return ['intro' => $intro, 'rows' => $rows];
    }

    /**
     * @param  Blocks  $blocks
     * @return array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}
     */
    private function domain(string $heading, array $blocks): array
    {
        $tables = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] === 'table'));

        if ($tables === []) {
            throw new ParityParseException(sprintf('Unknown section "%s": it is not a named section and carries no domain table.', $heading));
        }

        $table = $this->onlyTable($heading, $blocks, self::DOMAIN_TABLE_HEADER);

        if ($table['rows'] === []) {
            throw new ParityParseException(sprintf('Domain section "%s" has an empty table.', $heading));
        }

        $rows = array_map(function (array $cells) use ($heading): array {
            if (! in_array($cells[3], self::ROW_STATUSES, strict: true)) {
                throw new ParityParseException(sprintf('Unknown status "%s" on feature "%s" in domain "%s"; the vocabulary is [%s].', $cells[3], $cells[0], $heading, implode(', ', self::ROW_STATUSES)));
            }

            return ['feature' => $cells[0], 'filament' => $cells[1], 'oriel' => $cells[2], 'status' => $cells[3]];
        }, $table['rows']);

        $prose = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] !== 'table'));

        return ['name' => $heading, 'rows' => $rows, 'prose' => $prose];
    }
}
