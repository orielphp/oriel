<?php

declare(strict_types=1);

namespace Oriel\Oriel\Dev;

/**
 * Renders the parsed parity inventory as a self-contained static HTML page:
 * inline CSS and JS, zero runtime dependencies, opens from disk, dark mode via
 * prefers-color-scheme. The committed truth stays docs/filament-parity.md; the
 * output is gitignored and regenerated on demand by `composer parity:html`.
 *
 * @phpstan-import-type Block from ParityParser
 * @phpstan-import-type Blocks from ParityParser
 */
final readonly class ParityDashboardRenderer
{
    /**
     * @param  array{title: string, intro: Blocks, methodology: Blocks, scorecard: list<array{domain: string, parity: string, headline: string}>, domains: list<array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}>, intentional: Blocks, achievable: array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>}, constrained: array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>}, closing: Blocks}  $doc
     */
    public function render(array $doc, string $generatedAt, string $sourceSha): string
    {
        $toc = $this->toc($doc);
        $controls = $this->controls($doc);
        $scorecard = $this->scorecard($doc);
        $domains = implode('', array_map($this->domainSection(...), $doc['domains']));
        $intentional = $this->proseSection('intentional', 'Intentional divergences and why', $doc['intentional']);
        $achievable = $this->roadmapSection('achievable', 'Achievable Filament-like APIs (roadmap candidates)', $doc['achievable']);
        $constrained = $this->roadmapSection('constrained', 'Technically constrained by SDUI', $doc['constrained']);
        $closing = $this->proseSection('closing', 'Closing: the biggest gaps as roadmap', $doc['closing']);
        $title = $this->escape($doc['title']);
        $intro = $this->prose($doc['intro']);
        $methodology = $this->prose($doc['methodology']);
        $css = $this->css();
        $js = $this->js();
        $generatedAt = $this->escape($generatedAt);
        $sourceSha = $this->escape($sourceSha);

        return <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$title}</title>
            <style>{$css}</style>
            </head>
            <body>
            <header>
            <h1>{$title}</h1>
            {$intro}
            <details><summary>Methodology</summary>{$methodology}</details>
            </header>
            {$toc}
            {$controls}
            {$scorecard}
            {$domains}
            {$intentional}
            {$achievable}
            {$constrained}
            {$closing}
            <footer>Generated {$generatedAt} from <code>docs/filament-parity.md</code> @ <code>{$sourceSha}</code>. Regenerate with <code>composer parity:html</code>.</footer>
            <script>{$js}</script>
            </body>
            </html>
            HTML;
    }

    /**
     * @param  array{scorecard: list<array{domain: string, parity: string, headline: string}>, domains: list<array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}>, ...}  $doc
     */
    private function toc(array $doc): string
    {
        $links = ['<a href="#scorecard">Scorecard</a>'];

        foreach ($doc['domains'] as $domain) {
            $links[] = sprintf('<a href="#%s">%s</a>', $this->slug($domain['name']), $this->escape($domain['name']));
        }

        $links[] = '<a href="#intentional">Intentional divergences</a>';
        $links[] = '<a href="#achievable">Achievable</a>';
        $links[] = '<a href="#constrained">Constrained</a>';
        $links[] = '<a href="#closing">Closing</a>';

        return '<nav class="toc">'.implode('', $links).'</nav>';
    }

    /**
     * @param  array{domains: list<array{name: string, ...}>, ...}  $doc
     */
    private function controls(array $doc): string
    {
        $statuses = implode('', array_map(
            static fn (string $status): string => sprintf('<button type="button" class="status-filter badge status-%1$s" data-status="%1$s" aria-pressed="false">%1$s</button>', $status),
            ParityParser::ROW_STATUSES,
        ));

        $options = implode('', array_map(
            fn (array $domain): string => sprintf('<option value="%s">%s</option>', $this->slug($domain['name']), $this->escape($domain['name'])),
            $doc['domains'],
        ));

        return <<<HTML
            <div class="controls">
            <input id="search" type="search" placeholder="Search rows…" aria-label="Search rows">
            <div class="status-filters" role="group" aria-label="Filter by status">
            <button type="button" class="status-filter badge status-all" data-status="all" aria-pressed="true">all</button>
            {$statuses}
            </div>
            <select id="domain-filter" aria-label="Filter by domain">
            <option value="all">All domains</option>
            {$options}
            </select>
            <span id="match-count" role="status"></span>
            </div>
            HTML;
    }

    /**
     * @param  array{scorecard: list<array{domain: string, parity: string, headline: string}>, domains: list<array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}>, ...}  $doc
     */
    private function scorecard(array $doc): string
    {
        $rows = '';

        foreach ($doc['domains'] as $index => $domain) {
            $counts = array_fill_keys(ParityParser::ROW_STATUSES, 0);

            foreach ($domain['rows'] as $row) {
                $counts[$row['status']]++;
            }

            $card = $doc['scorecard'][$index];
            $cells = implode('', array_map(
                static fn (string $status): string => sprintf('<td class="count count-%s">%d</td>', $status, $counts[$status]),
                ParityParser::ROW_STATUSES,
            ));

            $rows .= sprintf(
                '<tr><td><a href="#%s">%s</a></td><td><span class="badge parity-%s">%s</span></td>%s<td class="count">%d</td><td class="headline">%s</td></tr>',
                $this->slug($domain['name']),
                $this->escape($domain['name']),
                strtolower($card['parity']),
                $this->escape($card['parity']),
                $cells,
                count($domain['rows']),
                $this->inline($card['headline']),
            );
        }

        // Derived from the vocabulary rather than spelled out, so extending
        // ParityParser::ROW_STATUSES cannot leave the header disagreeing with
        // the count cells beneath it.
        $headings = implode('', array_map(
            static fn (string $status): string => sprintf('<th class="count">%s</th>', $status),
            ParityParser::ROW_STATUSES,
        ));

        $totals = array_fill_keys(ParityParser::ROW_STATUSES, 0);

        foreach ($doc['domains'] as $domain) {
            foreach ($domain['rows'] as $row) {
                $totals[$row['status']]++;
            }
        }

        $totalCells = implode('', array_map(
            static fn (string $status): string => sprintf('<td class="count count-%s">%d</td>', $status, $totals[$status]),
            ParityParser::ROW_STATUSES,
        ));

        $totalRow = sprintf(
            '<tr class="totals"><td>Whole document</td><td></td>%s<td class="count">%d</td><td class="headline">%d rows across %d domains</td></tr>',
            $totalCells,
            array_sum($totals),
            array_sum($totals),
            count($doc['domains']),
        );

        return <<<HTML
            <section id="scorecard">
            <h2>Scorecard</h2>
            <p class="legend"><strong>missing</strong> is not built yet. <strong>rejected</strong> is a decision not to build, stated in the row. <strong>settled</strong> is built as far as Oriel intends, with every remaining v5 member refused on a stated ground, so it is a decision too and neither of those two counts toward the 1.0 gap. The questions are separate: a rejected row's achievability says whether Oriel COULD build it, so a rejected feature can still read <strong>yes</strong> below, and the roadmap tables carry their own <strong>rejected</strong> for the rows where the answer is "no, and not because we cannot".</p>
            <div class="table-wrap"><table>
            <thead><tr><th>Domain</th><th>Parity</th>{$headings}<th class="count">total</th><th>Headline</th></tr></thead>
            <tbody>{$rows}{$totalRow}</tbody>
            </table></div>
            </section>
            HTML;
    }

    /**
     * @param  array{name: string, rows: list<array{feature: string, filament: string, oriel: string, status: string}>, prose: Blocks}  $domain
     */
    private function domainSection(array $domain): string
    {
        $slug = $this->slug($domain['name']);
        $name = $this->escape($domain['name']);
        $total = count($domain['rows']);

        $rows = implode('', array_map(
            fn (array $row): string => sprintf(
                '<tr data-status="%s"><td>%s</td><td>%s</td><td>%s</td><td><span class="badge status-%s">%s</span></td></tr>',
                $row['status'],
                $this->inline($row['feature']),
                $this->inline($row['filament']),
                $this->inline($row['oriel']),
                $row['status'],
                $row['status'],
            ),
            $domain['rows'],
        ));

        $prose = $this->prose($domain['prose']);

        return <<<HTML
            <section class="domain" id="{$slug}" data-domain="{$slug}">
            <h2>{$name} <span class="row-count" data-total="{$total}"></span></h2>
            <div class="table-wrap"><table>
            <thead><tr><th>Feature</th><th>Filament v5</th><th>Oriel</th><th>Status</th></tr></thead>
            <tbody>{$rows}</tbody>
            </table></div>
            <details><summary>Similarity and divergence notes</summary>{$prose}</details>
            </section>
            HTML;
    }

    /**
     * @param  array{intro: Blocks, rows: list<array{api: string, domain: string, achievability: string, note: string}>}  $roadmap
     */
    private function roadmapSection(string $id, string $heading, array $roadmap): string
    {
        $intro = $this->prose($roadmap['intro']);
        $heading = $this->escape($heading);

        $rows = implode('', array_map(
            fn (array $row): string => sprintf(
                '<tr data-status="%s"><td>%s</td><td><code>%s</code></td><td><span class="badge achievability-%s">%s</span></td><td>%s</td></tr>',
                $row['achievability'],
                $this->inline($row['api']),
                $this->escape($row['domain']),
                $row['achievability'],
                $row['achievability'],
                $this->inline($row['note']),
            ),
            $roadmap['rows'],
        ));

        return <<<HTML
            <section class="roadmap" id="{$id}">
            <h2>{$heading}</h2>
            {$intro}
            <div class="table-wrap"><table>
            <thead><tr><th>API</th><th>Domain</th><th>Achievability</th><th>Note</th></tr></thead>
            <tbody>{$rows}</tbody>
            </table></div>
            </section>
            HTML;
    }

    /**
     * @param  Blocks  $blocks
     */
    private function proseSection(string $id, string $heading, array $blocks): string
    {
        return sprintf('<section id="%s"><h2>%s</h2>%s</section>', $id, $this->escape($heading), $this->prose($blocks));
    }

    /**
     * @param  Blocks  $blocks
     */
    private function prose(array $blocks): string
    {
        return implode('', array_map(fn (array $block): string => match ($block['type']) {
            'p' => '<p>'.$this->inline($block['text']).'</p>',
            'ul' => '<ul>'.implode('', array_map(fn (string $item): string => '<li>'.$this->inline($item).'</li>', $block['items'])).'</ul>',
            'table' => '',
        }, $blocks));
    }

    private function inline(string $text): string
    {
        $escaped = $this->escape($text);
        $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;

        return preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }

    private function slug(string $name): string
    {
        $withoutParenthetical = preg_replace('/\s*\(.*\)\s*/', '', $name) ?? $name;
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($withoutParenthetical)) ?? $withoutParenthetical;

        return trim($slug, '-');
    }

    private function css(): string
    {
        return <<<'CSS'
            :root {
                color-scheme: light dark;
                --bg: #fafaf9; --fg: #1c1917; --muted: #78716c; --border: #e7e5e4; --surface: #ffffff;
                --accent: #4f46e5; --accent-soft: #eef2ff;
                --green-bg: #dcfce7; --green-fg: #166534;
                --amber-bg: #fef3c7; --amber-fg: #92400e;
                --red-bg: #fee2e2; --red-fg: #991b1b;
                --violet-bg: #ede9fe; --violet-fg: #5b21b6;
                --slate-bg: #e7e5e4; --slate-fg: #44403c;
            }
            @media (prefers-color-scheme: dark) {
                :root {
                    --bg: #1c1917; --fg: #e7e5e4; --muted: #a8a29e; --border: #44403c; --surface: #292524;
                    --accent: #a5b4fc; --accent-soft: #312e81;
                    --green-bg: #14532d; --green-fg: #bbf7d0;
                    --amber-bg: #713f12; --amber-fg: #fde68a;
                    --red-bg: #7f1d1d; --red-fg: #fecaca;
                    --violet-bg: #4c1d95; --violet-fg: #ddd6fe;
                    --slate-bg: #3f3f46; --slate-fg: #e4e4e7;
                }
            }
            * { box-sizing: border-box; }
            body {
                margin: 0 auto; padding: 1.5rem; max-width: 75rem;
                background: var(--bg); color: var(--fg);
                font: 15px/1.55 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            }
            h1 { font-size: 1.45rem; line-height: 1.3; }
            h2 { font-size: 1.15rem; margin: 2.2rem 0 0.6rem; }
            p, li { max-width: 70rem; }
            code {
                font: 0.85em ui-monospace, "SF Mono", Menlo, monospace;
                background: var(--surface); border: 1px solid var(--border); border-radius: 4px; padding: 0.05em 0.3em;
            }
            a { color: var(--accent); }
            footer { margin-top: 3rem; padding-top: 1rem; border-top: 1px solid var(--border); color: var(--muted); font-size: 0.85rem; }
            details { margin: 0.75rem 0; }
            summary { cursor: pointer; color: var(--muted); }
            .toc { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 1.25rem 0; }
            .toc a {
                text-decoration: none; font-size: 0.82rem; padding: 0.25rem 0.6rem;
                border: 1px solid var(--border); border-radius: 999px; background: var(--surface); color: var(--fg);
            }
            .toc a:hover { border-color: var(--accent); color: var(--accent); }
            .controls {
                position: sticky; top: 0; z-index: 3;
                display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem;
                padding: 0.75rem 0; background: var(--bg); border-bottom: 1px solid var(--border);
            }
            .controls input[type="search"], .controls select {
                padding: 0.4rem 0.6rem; border: 1px solid var(--border); border-radius: 6px;
                background: var(--surface); color: var(--fg); font: inherit;
            }
            .controls input[type="search"] { min-width: 14rem; }
            #match-count { color: var(--muted); font-size: 0.82rem; }
            .status-filters { display: flex; gap: 0.3rem; }
            .badge {
                display: inline-block; padding: 0.1rem 0.55rem; border-radius: 999px;
                font-size: 0.75rem; font-weight: 600; white-space: nowrap;
            }
            button.badge { border: 1px solid transparent; cursor: pointer; font: inherit; font-size: 0.75rem; font-weight: 600; }
            button.badge[aria-pressed="true"] { outline: 2px solid var(--accent); outline-offset: 1px; }
            .status-all { background: var(--surface); color: var(--fg); border-color: var(--border) !important; }
            .status-full, .achievability-yes, .parity-full, .parity-strong { background: var(--green-bg); color: var(--green-fg); }
            .status-partial, .achievability-partial, .parity-partial { background: var(--amber-bg); color: var(--amber-fg); }
            .status-missing, .achievability-no, .parity-missing { background: var(--red-bg); color: var(--red-fg); }
            /* Neutral on purpose: a rejected row is a decision, not a defect,
               so it must not wear the same alarm colour as a gap. `settled`
               shares the treatment for the same reason and is deliberately NOT
               green: the row is decided, not complete. */
            .status-rejected, .achievability-rejected, .status-settled { background: var(--slate-bg); color: var(--slate-fg); }
            .status-oriel-only { background: var(--violet-bg); color: var(--violet-fg); }
            /* overflow-x: clip, not auto: auto makes the wrap a scroll container,
               which captures the sticky thead so it pins inside the wrap instead
               of below the viewport-sticky controls bar. clip keeps the rounded
               frame without creating a scroll container. */
            .table-wrap { overflow-x: clip; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); }
            table { border-collapse: collapse; width: 100%; font-size: 0.88rem; }
            th, td { text-align: left; vertical-align: top; padding: 0.5rem 0.75rem; border-bottom: 1px solid var(--border); }
            tbody tr:last-child td { border-bottom: none; }
            thead th {
                position: sticky; top: var(--controls-height, 0px); z-index: 2;
                background: var(--surface); border-bottom: 2px solid var(--border);
                font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted);
            }
            .count { text-align: right; font-variant-numeric: tabular-nums; }
            td.count-full { color: var(--green-fg); }
            td.count-missing { color: var(--red-fg); }
            td.count-rejected { color: var(--muted); }
            tr.totals td { border-top: 2px solid var(--border); font-weight: 600; }
            .legend { color: var(--muted); font-size: 0.82rem; }
            .headline { color: var(--muted); font-size: 0.82rem; }
            .row-count { color: var(--muted); font-size: 0.8rem; font-weight: 400; }
            section.domain[hidden], section.domain tr[hidden] { display: none; }
            CSS;
    }

    private function js(): string
    {
        return <<<'JS'
            const search = document.getElementById('search');
            const domainFilter = document.getElementById('domain-filter');
            const matchCount = document.getElementById('match-count');
            const statusButtons = [...document.querySelectorAll('.status-filter')];
            const domainSections = [...document.querySelectorAll('section.domain')];
            let activeStatus = 'all';

            function applyFilters() {
                const query = search.value.trim().toLowerCase();
                const domain = domainFilter.value;
                const filtering = query !== '' || activeStatus !== 'all' || domain !== 'all';
                let visible = 0;
                let total = 0;

                for (const section of domainSections) {
                    const inDomain = domain === 'all' || section.dataset.domain === domain;
                    let sectionVisible = 0;

                    for (const row of section.querySelectorAll('tbody tr')) {
                        total++;
                        const statusOk = activeStatus === 'all' || row.dataset.status === activeStatus;
                        const queryOk = query === '' || row.textContent.toLowerCase().includes(query);
                        const show = inDomain && statusOk && queryOk;
                        row.hidden = !show;
                        if (show) sectionVisible++;
                    }

                    visible += sectionVisible;
                    section.hidden = filtering && sectionVisible === 0;
                    const counter = section.querySelector('.row-count');
                    counter.textContent = filtering
                        ? `${sectionVisible} / ${counter.dataset.total}`
                        : `${counter.dataset.total} rows`;
                }

                matchCount.textContent = filtering ? `${visible} of ${total} rows match` : '';

                for (const row of document.querySelectorAll('section.roadmap tbody tr')) {
                    row.hidden = query !== '' && !row.textContent.toLowerCase().includes(query);
                }
            }

            for (const button of statusButtons) {
                button.addEventListener('click', () => {
                    activeStatus = button.dataset.status;
                    for (const other of statusButtons) {
                        other.setAttribute('aria-pressed', String(other === button));
                    }
                    applyFilters();
                });
            }

            search.addEventListener('input', applyFilters);
            domainFilter.addEventListener('change', applyFilters);
            applyFilters();

            // The sticky table headers pin below the sticky controls bar, whose
            // height depends on viewport wrapping, so it is measured, not assumed.
            const controls = document.querySelector('.controls');

            function setControlsHeight() {
                document.documentElement.style.setProperty('--controls-height', `${controls.offsetHeight}px`);
            }

            new ResizeObserver(setControlsHeight).observe(controls);
            setControlsHeight();
            JS;
    }
}
