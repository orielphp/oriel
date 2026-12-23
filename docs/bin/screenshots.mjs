#!/usr/bin/env node
// Regenerates the documentation screenshots from the playground, in light and dark mode.
//
//   node docs/bin/screenshots.mjs                 every shot
//   node docs/bin/screenshots.mjs forms/text-input   only shots whose file starts with this
//   --seed                build the temporary database with migrate:fresh --seed instead of copying,
//                         with a scratch storage directory the served app and the browser read
//   --shots <module> --out <dir>   take the shots the module exports by default, written under dir
//
// A shot with no target is a whole page shot at its own viewport (default 1280 by 900).
//
// The playground is served by `artisan serve` against a throwaway copy of its sqlite database, so
// sessions, cache and any request a shot makes land in the copy. The real database's hash is read
// before and after, and the run fails if it changed. Uses the playground's own Playwright and its
// built assets (run `npm run build` there first if the renderer changed).

import { execFileSync, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';

const docs = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const playground = resolve(process.env.ORIEL_PLAYGROUND ?? join(docs, '../../oriel-playground'));
// A shim such as Flock's `php` replaces PHP_INI_SCAN_DIR with its own directories, which dropped the
// frozen clock's prepend; so the tool runs the real binary with the shim's php.ini and an ini
// directory of its own: the shim's files minus any prepend or instrumentation, plus the clock.
const [php, phpIni, phpScanned] = JSON.parse(execFileSync(process.env.PHP_BINARY ?? 'php', ['-r', 'echo json_encode([PHP_BINARY, php_ini_loaded_file(), php_ini_scanned_files()]);'], { encoding: 'utf8' }));
const port = Number(process.env.ORIEL_SHOTS_PORT ?? 8799);
const base = `http://127.0.0.1:${port}`;
const padding = 24;
// Calendars open on today and relative dates ("3 months ago") count from now, so both the
// browser's clock and the server's are pinned for stable images.
const frozenTime = new Date('2026-10-15T10:00:00');
const frozenServerTime = '2026-10-15 10:00:00';

const field = (label) => (page) => page.locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: label }) });
const listbox = (page) => page.getByRole('listbox').filter({ visible: true });
const wizardIn = (heading) => (page) => section(heading)(page).locator('[data-slot="wizard"]');
// Confirmations render as alertdialog, everything else as dialog.
const dialog = (page) => page.getByRole('dialog').or(page.getByRole('alertdialog')).filter({ visible: true });
const tab = (name) => async (page) => {
    await page.getByRole('tab', { name }).click();
    await page.getByRole('tab', { name, selected: true }).waitFor();
};
const tableIn = (heading) => (page) => section(heading)(page).locator('[data-slot="table"]');
// A column's header cell, its first rows and (footer: true) its summary cells, located by the
// header's text. header: false leaves the header out.
const column = (table, label, { rows = 3, header = true, footer = false } = {}) => async (page) => {
    const head = table(page).locator('[data-slot="table-head"]').filter({ hasText: label }).first();
    const index = await head.evaluate((cell) => [...cell.parentElement.children].indexOf(cell));
    const cells = Array.from({ length: rows }, (_, row) => table(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row).locator(':scope > *').nth(index));
    // Summary rows span cells, so their cells are matched to the column by position.
    const totals = [];

    if (footer) {
        const marked = await head.evaluate((cell) => {
            const { left, right } = cell.getBoundingClientRect();
            const rows = cell.closest('[data-slot="table"]').querySelectorAll('[data-slot="table-summary"] > [data-slot="table-row"]');

            return [...rows].map((row, number) => {
                const match = [...row.children].find((candidate) => {
                    const box = candidate.getBoundingClientRect();

                    return box.left < right && box.right > left;
                });

                match?.setAttribute('data-docs-summary', String(number));

                return match ? number : null;
            }).filter((number) => number !== null);
        });

        totals.push(...marked.map((number) => table(page).locator(`[data-docs-summary="${number}"]`)));
    }

    return [...(header ? [head] : []), ...cells, ...totals];
};
const firstTable = (page) => page.locator('[data-slot="table"]');
// A relation manager loads its rows once scrolled into view and replaces what it drew first: a shot of
// its rows waits for the row's title text before the targets are marked.
const managerRows = (heading, row) => async (page) => {
    await tableIn(heading)(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row).getByText(/\w/).first().waitFor();
    await page.waitForLoadState('networkidle');
};
const query = (parameters) => '?' + Object.entries(parameters).map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&');
const qbRule = (path, rule) => Object.fromEntries(Object.entries(rule).map(([key, value]) => [`qb[filter][queryBuilder]${path}[${key}]`, value]));
const inSection = (heading, selector) => (page) => section(heading)(page).locator(selector);
// Matched by text rather than role: an open modal hides the rest of the page from the
// accessibility tree, and the heading with it.
const menu = (page) => page.getByRole('menu').filter({ visible: true });
const tickRows = async (page, count) => {
    for (let row = 0; row < count; row++) {
        await page.locator('[data-slot="table-select-row"]').nth(row).click();
    }
};
const tooltipContent = (page) => page.locator('[data-slot="tooltip-content"]').filter({ visible: true });
const toast = (page) => page.locator('[data-sonner-toast]').filter({ visible: true });
// A button's accessible name can carry its badge, so it is matched by prefix.
const button = (label) => (page) => page.getByRole('button', { name: new RegExp(`^${label}`) }).filter({ visible: true });
const notify = (label) => async (page) => {
    await button(label)(page).first().click();
    await toast(page).first().waitFor();
};
const openDialog = (label, after = async () => {}) => async (page) => {
    await button(label)(page).first().click();
    await dialog(page).first().waitFor();
    await page.waitForLoadState('networkidle');
    await after(page);
    await page.evaluate(() => document.activeElement?.blur());
};
// Rewrites props of named nodes in the first page payload, in the browser only, so a chart shows the
// numbers its snippet passes rather than whatever the playground database holds. edits maps a node's
// heading or label to the props to merge.
const payload = (edits) => async (page) => {
    const merge = (node) => {
        if (Array.isArray(node)) return node.map(merge);
        if (!node || typeof node !== 'object') return node;
        const next = Object.fromEntries(Object.entries(node).map(([key, value]) => [key, merge(value)]));
        const name = next.props?.heading ?? next.props?.label;
        return typeof name === 'string' && edits[name] && next.type ? { ...next, props: { ...next.props, ...edits[name] } } : next;
    };
    await page.route('**/*', async (route) => {
        if (route.request().resourceType() !== 'document') return route.continue();
        const response = await route.fetch();
        const body = (await response.text()).replace(/(<script data-page="app" type="application\/json">)(.*?)(<\/script>)/s, (_, open, json, close) => open + JSON.stringify(merge(JSON.parse(json))).replace(/</g, '\\u003c') + close);
        await route.fulfill({ response, body });
    });
};
const projectsPerMonth = { datasets: [{ label: 'Created', data: [3, 5, 4, 8, 6, 9] }] };
const completedPerDay = [2, 5, 4, 9, 6, 8, 3];
const tasksCompleted = { labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], datasets: [{ label: 'Completed', data: completedPerDay }] };
const chart = (heading) => (page) => page.locator('[data-slot="chart"]').filter({ has: page.locator('[data-slot="chart-heading"]', { hasText: heading }) });
const stat = (label) => (page) => page.locator('[data-slot="stat"]').filter({ has: page.locator('[data-slot="stat-label"]', { hasText: label }) });
const fieldset = (legend) => (page) => page.locator('fieldset').filter({ has: page.locator('legend', { hasText: legend }) });
// Exact label match, for a label that is also part of another label ("Page" and "Frozen page").
const fieldExactly = (label) => (page) => page.locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: new RegExp(`^\\s*${label}\\s*\\*?\\s*$`) }) });
// A repeater or builder, by its own label (a direct child, so item labels inside never match).
const compound = (label) => (page) => page.locator('[data-slot="oriel-builder"], [data-slot="oriel-repeater"]').filter({
    has: page.locator(':scope > [data-slot="field-label-row"] [data-slot="field-label"]', { hasText: new RegExp(`^\\s*${label}\\s*\\*?\\s*$`) }),
});
const choose = (scope, option) => async (page) => {
    await scope(page).getByRole('combobox').first().click();
    await listbox(page).getByRole('option', { name: option, exact: true }).click();
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.activeElement?.blur());
};
const fieldIn = (heading, label) => (page) => section(heading)(page).locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: label }) });
const callout = (title) => (page) => page.locator('[data-slot="alert"]').filter({ has: page.locator('[data-slot="alert-title"]', { hasText: title }) });
const entry = (label) => (page) => page.locator('dl[data-slot="entry"]').filter({ has: page.locator('dt', { hasText: new RegExp(`^\\s*${label}\\s*$`) }) });
const repeatable = (label) => (page) => page.locator('[data-slot^="repeatable-entry"][role="group"], [data-slot="repeatable-entry-table"]').filter({
    has: page.locator(':scope > [data-slot="repeatable-entry-label"]', { hasText: new RegExp(`^\\s*${label}\\s*$`) }),
});
// The innermost box holding a table's toolbar and its rows, for layout mode tables that draw no
// table element.
const tableCard = (page) => page.locator('div').filter({ has: page.locator('[data-slot="table-toolbar-actions"]') }).filter({ has: page.locator('[data-slot="table-row-link"]') }).last();
const section = (heading) => (page) => page.locator('[data-slot="card"]').filter({
    has: page.locator('h1, h2, h3, h4', { hasText: new RegExp(`^\\s*${heading.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`) }),
});

// file: written to docs/images/<file>.png. path: the playground page. target: the element (or a
// list of elements, cropped to their union) the shot frames, plus padding; everything else on the
// page is made invisible. width pins the
// target so text keeps near its real size in the docs column. steps: interactions that reach the
// state (pinAfterSteps pins the first N targets, or all, once the steps have run). anchor names the element to scroll to before the steps when the target only exists
// after them. hide removes parts of the page the documented snippet does not declare, such as a
// playground field's helper text or a table's per column search row.
// The repeater demo's dialog with a project picked in its first row; returns that row's task search.
const planWork = async (page) => {
    await page.getByRole('button', { name: 'Plan work' }).click();
    await page.locator('[data-oriel-table-select="work.0.project_id"] [data-oriel-table-select-trigger]').click();
    // The seeded project with the most tasks, so the search below it has something to find.
    await page.locator('[data-oriel-table-select-modal] input[type="search"], [data-oriel-table-select-modal] input[placeholder="Search"]').first().fill('Wire protocol');
    await page.locator('[data-oriel-table-select-modal] [data-slot="table-body"] > [data-slot="table-row"]').filter({ hasText: 'Wire protocol' }).locator('[data-slot="table-select-row"]').click();
    await page.locator('[data-oriel-table-select-submit]').click();
    await page.locator('[data-oriel-table-select-modal]').waitFor({ state: 'detached' });

    return page.locator('[data-slot="oriel-repeater-item"] input[role="combobox"]').first();
};

const shots = [
    {
        file: 'introduction/getting-started/first-page',
        path: '/oriel-check',
        target: section('Oriel link check'),
        width: 720,
    },
    {
        file: 'forms/text-input/plain',
        path: '/oriel-form',
        target: field('Your name'),
        width: 560,
    },
    {
        file: 'forms/text-input/helper-text',
        path: '/oriel-form',
        target: field('Email address'),
        width: 560,
    },
    {
        file: 'forms/text-input/error',
        path: '/oriel-form',
        target: field('Email address'),
        width: 560,
        steps: async (page) => {
            await field('Email address')(page).locator('input').fill('not-an-email');
            await field('Your name')(page).locator('input').focus();
            await field('Email address')(page).locator('[data-slot="field-error"]').waitFor();
            await field('Your name')(page).locator('input').blur();
        },
    },
    {
        file: 'forms/overview/hint',
        path: '/oriel-form',
        target: field('Budget'),
        width: 560,
    },
    {
        file: 'forms/overview/inline-label',
        path: '/oriel-inline-label',
        target: field('Full name'),
        width: 720,
    },
    {
        file: 'forms/textarea/plain',
        path: '/oriel-form',
        target: field('Message'),
        width: 560,
    },
    {
        file: 'forms/checkbox/stacked',
        path: '/oriel-form',
        target: field('I have read the terms'),
        width: 560,
    },
    {
        file: 'forms/toggle/off',
        path: '/oriel-form',
        target: field('Keep me posted'),
        width: 560,
    },
    {
        file: 'forms/toggle/on',
        path: '/oriel-form',
        target: field('Keep me posted'),
        width: 560,
        steps: async (page) => {
            await field('Keep me posted')(page).getByRole('switch').click();
            await field('Keep me posted')(page).locator('[role="switch"][aria-checked="true"], [role="switch"][data-state="checked"]').waitFor();
        },
    },
    {
        file: 'forms/validation/errors',
        path: '/oriel-form',
        target: (page) => [field('Your name')(page), field('Email address')(page)],
        width: 560,
        steps: async (page) => {
            await page.getByRole('button', { name: 'Send message' }).click();
            await field('Email address')(page).locator('[data-slot="field-error"]').waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/select/plain',
        path: '/oriel-form',
        target: field('Topic'),
        width: 560,
    },
    {
        file: 'forms/select/open',
        path: '/oriel-form',
        target: (page) => [field('Topic')(page), listbox(page)],
        width: 560,
        steps: async (page) => {
            await field('Topic')(page).getByRole('combobox').click();
            await listbox(page).waitFor();
        },
    },
    {
        file: 'forms/select/disabled-options',
        path: '/oriel-docs-gallery',
        target: (page) => [field('Plan')(page), listbox(page)],
        width: 560,
        steps: async (page) => {
            await field('Plan')(page).getByRole('combobox').click();
            await listbox(page).waitFor();
        },
    },
    {
        file: 'forms/select/searchable',
        path: '/oriel-form',
        target: (page) => [field('Country')(page), listbox(page)],
        width: 560,
        steps: async (page) => {
            await field('Country')(page).getByRole('combobox').click();
            await page.keyboard.type('new');
            await listbox(page).getByRole('option', { name: 'New Zealand' }).waitFor();
        },
    },
    {
        file: 'forms/select/create-option',
        path: '/oriel-form',
        target: field('Labels'),
        width: 560,
        steps: async (page) => {
            await field('Labels')(page).getByRole('combobox').click();
            await listbox(page).getByRole('option', { name: 'Backend' }).click();
            await listbox(page).getByRole('option', { name: 'Urgent' }).click();
            await page.keyboard.press('Escape');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'schemas/tabs/icons',
        path: '/oriel-profile',
        target: (page) => page.locator('[data-slot="tabs-list"][aria-label="Profile sections"]'),
        width: 560,
    },
    {
        file: 'schemas/tabs/deferred',
        path: '/oriel-defer-loading',
        target: (page) => {
            const tabs = page.locator('[data-slot="tabs"]').filter({ has: page.locator('[aria-label="Portfolio detail"]') });

            return [tabs, tabs.getByRole('tabpanel').filter({ visible: true })];
        },
    },
    {
        file: 'schemas/wizard/progress',
        path: '/oriel-wizard',
        target: wizardIn('A read-only stepper'),
        width: 720,
    },
    {
        file: 'schemas/wizard/hidden-labels',
        path: '/oriel-wizard',
        target: wizardIn('A stepper with icon-only markers'),
        width: 720,
    },
    {
        file: 'schemas/wizard/hidden-header',
        path: '/oriel-wizard',
        target: wizardIn('A wizard with no step strip'),
        width: 720,
    },
    {
        file: 'schemas/wizard/deferred-step',
        path: '/oriel-wizard-deferral',
        target: (page) => page.locator('[data-slot="wizard"]'),
        width: 720,
    },
    {
        file: 'schemas/section/header-and-footer',
        path: '/oriel-container-chrome',
        target: section('Delivery'),
        width: 720,
    },
    {
        file: 'schemas/section/compact-secondary-divided',
        path: '/oriel-container-chrome',
        target: section('Recent activity'),
        width: 720,
    },
    {
        file: 'schemas/fieldset/label',
        path: '/oriel-team-membership',
        target: (page) => page.locator('fieldset').filter({ has: page.locator('legend', { hasText: 'Team' }) }),
        width: 560,
    },
    {
        file: 'schemas/text-heading-badge/heading-level-1',
        path: '/oriel-team-membership',
        target: (page) => page.getByRole('heading', { name: 'Team membership', level: 1 }),
    },
    {
        file: 'schemas/text-heading-badge/text-gray',
        path: '/oriel-check',
        target: (page) => page.getByText('The node below declares a type no renderer registers.'),
    },
    {
        file: 'schemas/text-heading-badge/badge-colors',
        path: '/oriel-check',
        target: (page) => ['Rendered by @orielphp/vue3', 'Gray', 'Danger', 'Success', 'Warning', 'Info']
            .map((name) => section('Oriel link check')(page).locator('[data-slot="badge"]', { hasText: name })),
    },
    {
        file: 'schemas/grid/two-columns',
        path: '/oriel-slider',
        target: (page) => page.locator('div').filter({ has: field('Pool temperature')(page) }).filter({ has: field('Nights')(page) }).last(),
        width: 720,
    },
    {
        file: 'schemas/flex/header',
        path: '/oriel-dashboard',
        target: (page) => page.locator('[data-slot="flex"]').filter({ hasText: 'View projects' }).filter({ has: page.getByRole('heading', { name: 'Dashboard' }) }).last(),
        width: 720,
    },
    {
        file: 'schemas/flex/grow',
        path: '/oriel-profile',
        target: (page) => page.locator('[data-slot="flex"]').filter({ has: field('Preferred contact')(page) }).last(),
        width: 720,
        steps: async (page) => {
            await page.getByRole('tab', { name: 'Preferences' }).click();
            await field('Preferred contact')(page).waitFor();
        },
    },
    {
        file: 'schemas/fused-group/plain',
        path: '/oriel-fused-group',
        target: (page) => page.getByTestId('fg-location'),
        width: 560,
    },
    {
        file: 'schemas/fused-group/columns',
        path: '/oriel-fused-group',
        target: (page) => page.getByTestId('fg-address'),
        width: 720,
    },
    {
        file: 'schemas/fused-group/inline-label',
        path: '/oriel-fused-group',
        target: (page) => page.getByTestId('fg-stay'),
        width: 720,
    },
    {
        file: 'schemas/fused-group/error',
        path: '/oriel-fused-group',
        target: (page) => page.getByTestId('fg-location'),
        width: 560,
        steps: async (page) => {
            await page.getByRole('button', { name: 'Save trip' }).click();
            await page.getByTestId('fg-location').locator('[data-slot="field-error"]').waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/tags-input/suggestions',
        path: '/oriel-profile',
        target: (page) => [field('Skills')(page), page.locator('[data-oriel-tag-listbox]').filter({ visible: true })],
        width: 560,
        steps: async (page) => {
            await tab('Expertise')(page);
            await page.getByTestId('skills-control').click();
            await page.locator('[data-oriel-tag-listbox]').filter({ visible: true }).waitFor();
        },
    },
    {
        file: 'forms/tags-input/affixes',
        path: '/oriel-docs-gallery',
        target: field('Keywords'),
        width: 560,
    },
    {
        file: 'forms/tags-input/styled',
        path: '/oriel-profile',
        target: field('Labels'),
        width: 560,
        steps: tab('Expertise'),
    },
    {
        file: 'forms/key-value/reorderable',
        path: '/oriel-profile',
        target: field('Metadata'),
        width: 560,
        steps: async (page) => {
            await tab('Expertise')(page);
            await field('Metadata')(page).locator('[data-slot="key-value-add"]').click();
            await field('Metadata')(page).locator('[data-slot="key-value-add"]').click();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/key-value/locked',
        path: '/oriel-profile',
        target: field('Limits'),
        width: 560,
        steps: tab('Expertise'),
    },
    {
        file: 'forms/color-picker/plain',
        path: '/oriel-form',
        target: field('Your brand color'),
        width: 560,
    },
    {
        file: 'forms/date-time-pickers/date-picker',
        path: '/oriel-profile',
        target: field('Birthday'),
        width: 560,
        steps: tab('Dates'),
    },
    {
        file: 'forms/date-time-pickers/date-time-picker-calendar',
        path: '/oriel-form',
        target: (page) => [field('Follow-up slot')(page), dialog(page)],
        width: 560,
        steps: async (page) => {
            await page.getByTestId('follow-up-trigger').click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'forms/date-time-pickers/caption-layout',
        path: '/oriel-profile',
        target: (page) => [field('Reminder date')(page), dialog(page)],
        width: 560,
        steps: async (page) => {
            await tab('Dates')(page);
            await field('Reminder date')(page).getByRole('button').first().click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'forms/date-time-pickers/calendar-tuners',
        path: '/oriel-profile',
        target: (page) => [field('Deadline')(page), dialog(page)],
        width: 560,
        steps: async (page) => {
            await tab('Dates')(page);
            await field('Deadline')(page).getByRole('button').first().click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'forms/date-time-pickers/time-picker',
        path: '/oriel-form',
        target: field('Daily reminder'),
        width: 560,
    },
    {
        file: 'forms/date-time-pickers/date-time-picker-native',
        path: '/oriel-form',
        target: field('Best time to call'),
        width: 560,
    },
    {
        file: 'forms/date-time-pickers/fused-group',
        path: '/oriel-fused-group',
        target: (page) => page.getByTestId('fg-stay'),
        width: 720,
    },
    {
        file: 'forms/checkbox-list/bulk-toggleable',
        path: '/oriel-profile?tab=preferences',
        target: field('Interests'),
        width: 560,
    },
    {
        file: 'forms/radio/descriptions',
        path: '/oriel-profile?tab=preferences',
        target: field('Preferred contact'),
        width: 560,
    },
    {
        file: 'forms/toggle-buttons/multiple',
        path: '/oriel-profile?tab=preferences',
        target: field('Send the digest on'),
        width: 560,
        hide: '[data-slot="field-description"]',
    },
    {
        file: 'forms/toggle-buttons/colors-icons-tooltips',
        path: '/oriel-profile?tab=preferences',
        target: field('Profile visibility'),
        width: 560,
        hide: '[data-slot="field-description"]',
    },
    {
        file: 'forms/toggle-buttons/columns',
        path: '/oriel-profile?tab=preferences',
        target: field('Default priority'),
        width: 560,
        hide: '[data-slot="field-description"]',
    },
    {
        file: 'forms/toggle-buttons/density',
        path: '/oriel-profile?tab=preferences',
        target: field('Density'),
        width: 560,
        hide: '[data-slot="field-description"]',
    },
    {
        file: 'tables/overview/basic-table',
        path: '/oriel-pagination',
        target: (page) => [
            tableIn('Project ledger')(page).locator('[data-slot="table-header"]'),
            ...[0, 1, 2].map((row) => tableIn('Project ledger')(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row)),
        ],
    },
    {
        file: 'tables/overview/header',
        path: '/oriel-users',
        target: (page) => page.locator('[data-slot="table-header-region"]'),
        hide: '[data-slot="table-header-actions"] [data-slot="dropdown-menu-trigger"]',
    },
    {
        file: 'tables/sorting-and-pagination/extreme-links',
        path: '/oriel-query-builder',
        target: (page) => page.locator('[data-slot="table-pagination-summary"]').locator('..'),
    },
    {
        file: 'tables/sorting-and-pagination/simple-mode',
        path: '/oriel-pagination',
        target: (page) => section('Recent tasks')(page).locator('[data-slot="card-content"]'),
    },
    {
        file: 'tables/sorting-and-pagination/cursor-mode',
        path: '/oriel-pagination',
        target: (page) => section('Project ledger')(page).locator('[data-slot="card-content"]'),
    },
    {
        file: 'tables/columns/text/overview',
        path: '/oriel-users?sort=name',
        target: async (page) => [...await column(firstTable, 'Name', { header: false })(page), ...await column(firstTable, 'Role', { header: false })(page)],
        hide: '[data-slot="table-column-search-row"], [aria-label^="Reorder "]',
    },
    {
        file: 'tables/columns/text/since',
        path: '/oriel-users?sort=name',
        target: column(firstTable, 'Registered'),
        hide: '[data-slot="table-column-search-row"], [aria-label^="Reorder "]',
    },
    {
        file: 'tables/columns/text/money',
        path: '/oriel-projects',
        target: column(firstTable, 'Budget'),
    },
    {
        file: 'tables/columns/text/money-minor-units',
        path: '/oriel-projects',
        target: column(firstTable, 'Retainer'),
    },
    {
        file: 'tables/columns/text/copyable',
        path: '/oriel-users?sort=name',
        target: column(firstTable, 'Email', { header: false }),
        hide: '[data-slot="table-column-search-row"], [aria-label^="Reorder "]',
    },
    {
        file: 'tables/columns/icon/boolean',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: column(firstTable, 'Subscribed'),
        hide: '[data-slot="table-column-search-row"], [aria-label^="Reorder "]',
        steps: async (page) => {
            await page.locator('[data-slot="table-column-manager-trigger"]').click();
            await page.getByLabel('Toggle Subscribed').click();
            await page.locator('[data-slot="table-column-manager-apply"]').click();
            await firstTable(page).locator('[data-slot="table-head"]').filter({ hasText: 'Subscribed' }).waitFor();
        },
    },
    {
        file: 'tables/columns/icon/size',
        path: '/oriel-query-builder',
        target: column(firstTable, 'Featured'),
        steps: async (page) => {
            await page.addStyleTag({ content: '[data-slot="table-row"], [data-slot="table-row"] > * { background: transparent !important; }' });
        },
    },
    {
        file: 'tables/columns/image/circular',
        path: '/oriel-users?sort=name',
        target: column(firstTable, 'Avatar', { header: false }),
        hide: '[data-slot="table-column-search-row"], [aria-label^="Reorder "]',
    },
    {
        file: 'tables/columns/image/stacked',
        path: '/oriel-projects',
        target: column(firstTable, 'Collaborators'),
    },
    {
        file: 'tables/columns/color/copyable',
        path: '/oriel-projects',
        target: column(firstTable, 'Color', { rows: 10 }),
    },
    {
        file: 'tables/columns/overview/name-column',
        path: '/oriel-projects',
        target: column(firstTable, 'Name'),
    },
    {
        file: 'tables/columns/overview/width-and-wrapped-header',
        path: '/oriel-projects',
        target: column(firstTable, 'Retainer'),
    },
    {
        file: 'tables/columns/overview/cell-action',
        path: '/oriel-projects',
        target: column(firstTable, 'Archive'),
    },
    {
        file: 'tables/columns/relationships/json-path',
        path: '/oriel-projects',
        target: column(firstTable, 'Region'),
    },
    {
        file: 'tables/columns/relationships/tasks-count',
        path: '/oriel-projects',
        anchor: firstTable,
        target: column(firstTable, 'Tasks', { rows: 10, footer: true }),
        steps: async (page) => {
            await page.locator('[data-slot="table-column-manager-trigger"]').click();
            await page.getByLabel('Toggle Tasks').click();
            await page.locator('[data-slot="table-column-manager-apply"]').click();
            await firstTable(page).locator('[data-slot="table-head"]').filter({ hasText: 'Tasks' }).waitFor();
        },
    },
    {
        file: 'tables/filters/query-builder/basic',
        path: '/oriel-query-builder',
        target: (page) => [page.locator('[data-slot="table-filter-queryBuilder"]'), page.locator('[data-slot="table-filters-footer"]')],
        width: 720,
    },
    {
        file: 'tables/filters/query-builder/attribute-picker',
        path: '/oriel-query-builder',
        target: (page) => [page.locator('[data-slot="oriel-rule-add"]'), page.locator('[data-slot="oriel-rule-picker"]').filter({ visible: true })],
        steps: async (page) => {
            await page.locator('[data-slot="oriel-rule-add"]').first().click();
            await page.locator('[data-slot="oriel-rule-picker"]').filter({ visible: true }).waitFor();
        },
    },
    {
        file: 'tables/filters/query-builder/nested-groups',
        path: '/oriel-query-builder' + query({
            ...qbRule('[rules][0]', { type: 'name', operator: 'contains', 'settings][text': 'api' }),
            'qb[filter][queryBuilder][rules][1][type]': 'or',
            ...qbRule('[rules][1][groups][0][rules][0]', { type: 'budget', operator: 'isMin', 'settings][number': '90000' }),
            ...qbRule('[rules][1][groups][1][rules][0]', { type: 'status', operator: 'is', 'settings][value': 'planned' }),
        }),
        target: (page) => [page.locator('[data-slot="table-filter-queryBuilder"]'), page.locator('[data-slot="table-filters-footer"]')],
        width: 720,
    },
    {
        file: 'tables/filters/query-builder/chips',
        path: '/oriel-query-builder' + query({
            ...qbRule('[rules][0]', { type: 'name', operator: 'contains', 'settings][text': 'api' }),
            ...qbRule('[rules][1]', { type: 'status', operator: 'is', 'settings][value': 'planned' }),
        }),
        target: (page) => page.locator('[data-slot="table-active-filters"]'),
        width: 720,
    },
    {
        file: 'tables/columns/editable/overview',
        path: '/oriel-projects',
        target: async (page) => [...await column(firstTable, 'Featured')(page), ...await column(firstTable, 'Code')(page)],
    },
    {
        file: 'tables/columns/editable/create-option',
        path: '/oriel-projects?sort=-name',
        target: column(firstTable, 'Reviewer'),
    },
    {
        file: 'tables/columns/editable/native',
        path: '/oriel-select-cells',
        target: column(firstTable, 'Color'),
    },
    {
        file: 'tables/columns/editable/messages',
        path: '/oriel-select-cells',
        target: (page) => [page.getByTestId('owner-control').first(), listbox(page)],
        steps: async (page) => {
            await page.getByTestId('owner-control').first().click();
            await listbox(page).waitFor();
            await page.keyboard.type('zzzz');
            await page.getByText('Nobody by that name').waitFor();
        },
    },
    {
        file: 'tables/columns/groups/overview',
        path: '/oriel-column-groups',
        target: (page) => [firstTable(page).locator('[data-slot="table-header"]'), ...[0, 1, 2].map((row) => firstTable(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row))],
    },
    {
        file: 'tables/columns/groups/aligned',
        path: '/oriel-column-groups',
        target: async (page) => [page.getByTestId('money-heading'), ...await column(firstTable, 'Budget')(page), ...await column(firstTable, 'Code')(page)],
    },
    {
        file: 'tables/search/search-box',
        path: '/oriel-users?sort=name',
        target: (page) => page.locator('[data-slot="table-search"]'),
    },
    {
        file: 'tables/search/individual',
        path: '/oriel-users?sort=name',
        target: async (page) => [
            ...['name', 'email', 'role'].map((key) => page.locator(`[data-slot="table-column-search-${key}"]`)),
            ...await column(firstTable, 'Name')(page),
            ...await column(firstTable, 'Email')(page),
            ...await column(firstTable, 'Role')(page),
        ],
        hide: '[aria-label^="Reorder "]',
    },
    {
        file: 'tables/search/placeholder',
        path: '/oriel-notifications',
        target: (page) => page.locator('[data-slot="table-search"]'),
    },
    {
        file: 'tables/filters/overview/active-filters',
        path: '/oriel-users' + query({ sort: 'name', 'filter[role][values][]': 'admin', 'filter[verified][value]': '1' }),
        target: (page) => page.locator('[data-slot="table-active-filters"]'),
        width: 720,
    },
    {
        file: 'tables/filters/overview/panel',
        path: '/oriel-users?sort=name',
        target: (page) => [page.locator('[data-slot="table-filters-trigger"]'), dialog(page)],
        steps: async (page) => {
            await page.locator('[data-slot="table-filters-trigger"]').click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'tables/filters/overview/schema-filter',
        path: '/oriel-filter-placement',
        target: (page) => ['From', 'To'].map((label) => section('Above content')(page).locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: label }) })),
    },
    {
        file: 'tables/filters/overview/custom-chips',
        path: '/oriel-filter-placement' + query({ 'above[filter][registered][from]': '2026-02-01', 'above[filter][registered][to]': '2026-03-01' }),
        target: inSection('Above content', '[data-slot="table-active-filters"]'),
        width: 720,
    },
    {
        file: 'tables/filters/layout/above-content',
        path: '/oriel-filter-placement',
        target: inSection('Above content', '[data-slot="card-content"]'),
    },
    {
        file: 'tables/filters/layout/modal',
        path: '/oriel-filter-placement',
        anchor: inSection('Modal', '[data-slot="table-filters-trigger"]'),
        target: dialog,
        steps: async (page) => {
            await inSection('Modal', '[data-slot="table-filters-trigger"]')(page).click();
            await dialog(page).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'tables/filters/layout/before-content',
        path: '/oriel-filter-placement',
        target: inSection('Before content', '[data-slot="card-content"]'),
    },
    {
        file: 'tables/filters/layout/column-span',
        path: '/oriel-filter-placement',
        target: inSection('Above content, one filter widened', '[data-oriel-table-filters]'),
    },
    {
        file: 'tables/filters/layout/arranged',
        path: '/oriel-filter-placement',
        target: inSection('Above content, arranged', '[data-oriel-table-filters]'),
    },
    {
        file: 'tables/filters/layout/renamed-buttons',
        path: '/oriel-filter-placement' + query({ 'dropdown[filter][role][values][]': 'admin' }),
        anchor: inSection('Dropdown', '[data-slot="table-filters-trigger"]'),
        target: (page) => [inSection('Dropdown', '[data-slot="table-filters-trigger"]')(page), dialog(page)],
        steps: async (page) => {
            await inSection('Dropdown', '[data-slot="table-filters-trigger"]')(page).click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'tables/actions/row/grouped-menu',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: (page) => [page.locator('[data-slot="table-row-actions"]').first().getByRole('button', { name: 'Open menu' }), menu(page)],
        steps: async (page) => {
            await page.locator('[data-slot="table-row-actions"]').first().getByRole('button', { name: 'Open menu' }).click();
            await menu(page).waitFor();
        },
    },
    {
        file: 'tables/actions/bulk/selected',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: (page) => [page.locator('[data-slot="table-selection"]'), page.locator('[data-slot="table-bulk-actions"]')],
        width: 720,
        pinAfterSteps: 1,
        steps: async (page) => {
            await tickRows(page, 2);
            await page.locator('[data-slot="table-selection"]').waitFor();
        },
    },
    {
        file: 'tables/actions/bulk/menu',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: (page) => [page.locator('[data-slot="table-bulk-actions"]'), menu(page)],
        steps: async (page) => {
            await tickRows(page, 2);
            await page.locator('[data-slot="table-bulk-actions"]').click();
            await menu(page).waitFor();
        },
    },
    {
        file: 'tables/actions/bulk/select-all',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="table-selection"]'),
        width: 720,
        pinAfterSteps: true,
        steps: async (page) => {
            await page.locator('[data-slot="table-select-page"]').click();
            await page.locator('[data-slot="table-select-all-matching"]').click();
            await page.locator('[data-slot="table-selection"]').filter({ hasText: 'All' }).waitFor();
        },
    },
    {
        file: 'tables/actions/bulk/selectable',
        path: '/oriel-projects',
        target: (page) => page.getByRole('button', { name: 'Archive selected' }),
    },
    {
        file: 'tables/actions/bulk/form-modal',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: dialog,
        steps: async (page) => {
            await page.locator('[data-slot="table-select-row"]').nth(0).click();
            await page.locator('[data-slot="table-select-row"]').nth(2).click();
            await page.locator('[data-slot="table-bulk-actions"]').click();
            await menu(page).getByRole('menuitem', { name: 'Change role' }).click();
            await dialog(page).waitFor();
            await page.waitForLoadState('networkidle');
        },
    },
    {
        file: 'notifications/overview/toast',
        path: '/oriel-actions',
        anchor: button('Send test notification'),
        target: toast,
        steps: notify('Send test notification'),
    },
    {
        file: 'notifications/overview/status',
        path: '/oriel-actions',
        anchor: button('Send info notification'),
        target: toast,
        steps: notify('Send info notification'),
    },
    {
        file: 'notifications/overview/icon',
        path: '/oriel-actions',
        anchor: button('Notify persistently with an icon'),
        target: toast,
        steps: notify('Notify persistently with an icon'),
    },
    {
        file: 'notifications/overview/actions',
        path: '/oriel-actions',
        anchor: button('Notify with actions'),
        target: toast,
        steps: notify('Notify with actions'),
    },
    {
        file: 'notifications/database/show',
        // Seeded ids are random: read this notification's url from the list page's own payload.
        path: async (page) => {
            await page.goto(`${base}/oriel-notifications`, { waitUntil: 'networkidle' });
            const url = await page.evaluate((title) => {
                const find = (node) => {
                    if (!node || typeof node !== 'object') return null;
                    if (node._label === title && typeof node._url === 'string') return node._url;
                    for (const child of Object.values(node)) {
                        const found = find(child);
                        if (found) return found;
                    }
                    return null;
                };
                return find(JSON.parse(document.querySelector('script[data-page]')?.textContent ?? '{}'));
            }, 'New teammate joined');
            if (!url) throw new Error('the notifications page lists no "New teammate joined"');
            return url;
        },
        target: section('New teammate joined'),
        width: 720,
    },
    {
        file: 'actions/overview/button',
        path: '/oriel-actions',
        target: button('Send test notification'),
    },
    {
        file: 'actions/overview/outlined',
        path: '/oriel-actions',
        target: button('Notify with actions'),
    },
    {
        file: 'actions/overview/badge',
        path: '/oriel-actions',
        target: button('Send info notification'),
    },
    {
        file: 'actions/overview/confirmation',
        path: '/oriel-actions',
        anchor: button('Reset demo data'),
        target: dialog,
        steps: async (page) => {
            await button('Reset demo data')(page).first().click();
            await dialog(page).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'actions/overview/flex-row',
        path: '/oriel-actions',
        target: (page) => section('Arguments')(page).locator('[data-slot="flex"]').filter({ has: button('Notify by email')(page) }).last(),
        width: 560,
    },
    {
        file: 'actions/overview/icon',
        path: '/oriel-docs-gallery',
        target: button('Send invoice'),
    },
    {
        file: 'actions/overview/icon-button',
        path: '/oriel-docs-gallery',
        target: button('Mark as done'),
    },
    {
        file: 'actions/overview/tooltip',
        path: '/oriel-docs-gallery',
        // No anchor: a scroll after the hover would close the tooltip.
        target: (page) => [button('Publish')(page), tooltipContent(page)],
        steps: async (page) => {
            await button('Publish')(page).first().hover();
            await tooltipContent(page).waitFor();
        },
    },
    {
        file: 'actions/overview/size',
        path: '/oriel-docs-gallery',
        target: button('Start trial'),
    },
    {
        file: 'actions/groups/menu',
        path: '/oriel-actions',
        anchor: button('More actions'),
        target: (page) => [button('More actions')(page), menu(page).nth(0), menu(page).nth(1)],
        steps: async (page) => {
            await button('More actions')(page).first().click();
            await menu(page).first().waitFor();
            await page.getByRole('menuitem', { name: 'Danger zone' }).hover();
            await menu(page).nth(1).waitFor();
        },
    },
    {
        file: 'actions/groups/trigger-icon',
        path: '/oriel-docs-gallery',
        target: button('Workspace settings'),
    },
    {
        file: 'actions/groups/tooltip',
        path: '/oriel-docs-gallery',
        target: (page) => [page.locator('[data-testid="gallery-group-tooltip"]'), tooltipContent(page)],
        steps: async (page) => {
            await page.locator('[data-testid="gallery-group-tooltip"]').hover();
            await tooltipContent(page).waitFor();
        },
    },
    {
        file: 'actions/groups/size',
        path: '/oriel-docs-gallery',
        target: (page) => page.locator('[data-testid="gallery-group-size"]'),
    },
    {
        file: 'actions/groups/button-group',
        path: '/oriel-docs-gallery',
        target: (page) => page.getByRole('toolbar', { name: 'Post actions' }),
    },
    {
        file: 'actions/groups/placement',
        path: '/oriel-users?sort=name',
        anchor: button('Workspace'),
        target: (page) => [button('Workspace')(page), menu(page)],
        steps: async (page) => {
            await button('Workspace')(page).first().click();
            await menu(page).waitFor();
        },
    },
    {
        file: 'actions/effects/open-modal',
        path: '/oriel-actions',
        anchor: button('Start a chain that picks its own second step'),
        target: dialog,
        steps: async (page) => {
            await button('Start a chain that picks its own second step')(page).first().click();
            await dialog(page).waitFor();
            await page.waitForLoadState('networkidle');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'actions/effects/persistent-notification',
        path: '/oriel-actions',
        anchor: button('Send the sticky notice'),
        target: toast,
        steps: notify('Send the sticky notice'),
    },
    {
        file: 'actions/prebuilt/row-actions',
        path: '/oriel-projects',
        target: (page) => page.locator('[data-slot="table-row-actions"]').first(),
    },
    {
        file: 'actions/prebuilt/delete-confirmation',
        path: '/oriel-projects',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="alert-dialog-content"]').filter({ visible: true }),
        steps: async (page) => {
            await page.locator('[data-slot="table-row-actions"]').first().getByRole('button', { name: 'Delete' }).click();
            await page.locator('[data-slot="alert-dialog-content"]').filter({ visible: true }).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'actions/modals/confirmation-labels',
        path: '/oriel-actions',
        anchor: button('Reset demo data'),
        target: dialog,
        steps: openDialog('Reset demo data'),
    },
    {
        file: 'actions/modals/slide-over',
        path: '/oriel-actions',
        anchor: button('Open a slide-over'),
        target: dialog,
        steps: openDialog('Open a slide-over'),
    },
    {
        file: 'actions/modals/content',
        path: '/oriel-actions',
        anchor: button('Open a modal with its own body'),
        target: dialog,
        steps: openDialog('Open a modal with its own body'),
    },
    {
        file: 'actions/modals/read-only',
        path: '/oriel-actions',
        anchor: button('Open a read-only modal'),
        target: dialog,
        steps: openDialog('Open a read-only modal'),
    },
    {
        file: 'actions/modals/second-submit',
        path: '/oriel-actions',
        anchor: button('New note'),
        target: dialog,
        steps: openDialog('New note'),
    },
    {
        file: 'actions/modals/undismissable',
        path: '/oriel-actions',
        anchor: button('Open an undismissable modal'),
        target: dialog,
        steps: openDialog('Open an undismissable modal'),
    },
    {
        file: 'actions/modals/no-controls',
        path: '/oriel-actions',
        anchor: button('Open a modal with no submit and no close button'),
        target: dialog,
        steps: openDialog('Open a modal with no submit and no close button'),
    },
    {
        file: 'actions/modals/click-through',
        path: '/oriel-actions',
        anchor: button('Open a modal you can click through'),
        target: dialog,
        steps: openDialog('Open a modal you can click through'),
    },
    {
        file: 'actions/modals/prefill-array',
        path: '/oriel-actions',
        anchor: button('Edit the saved draft'),
        target: dialog,
        steps: openDialog('Edit the saved draft'),
    },
    {
        file: 'actions/multi-step-and-nested/steps',
        path: '/oriel-actions',
        anchor: button('Start the setup'),
        target: dialog,
        steps: openDialog('Start the setup'),
    },
    {
        file: 'actions/multi-step-and-nested/chain-step-one',
        path: '/oriel-actions',
        anchor: button('Start a chain that picks its own second step'),
        target: dialog,
        steps: openDialog('Start a chain that picks its own second step'),
    },
    {
        file: 'actions/multi-step-and-nested/chain-step-two',
        path: '/oriel-actions',
        anchor: button('Start a chain that picks its own second step'),
        target: (page) => dialog(page).filter({ hasText: 'Who is joining?' }),
        steps: openDialog('Start a chain that picks its own second step',
            async (page) => {
                await dialog(page).getByLabel('A team').check();
                await dialog(page).getByRole('button', { name: 'Continue' }).click();
                await dialog(page).filter({ hasText: 'Who is joining?' }).waitFor();
                await page.waitForLoadState('networkidle');
            }),
    },
    {
        file: 'actions/multi-step-and-nested/parent-modal',
        path: '/oriel-parent-data',
        anchor: button('Plan a task'),
        target: dialog,
        steps: openDialog('Plan a task'),
    },
    {
        file: 'actions/multi-step-and-nested/default-from-parent',
        path: '/oriel-parent-data',
        anchor: button('Plan a task'),
        target: (page) => dialog(page).filter({ hasText: 'Prefix' }),
        steps: openDialog('Plan a task',
            async (page) => {
                await dialog(page).getByLabel('Title').fill('Write the docs');
                await dialog(page).getByRole('button', { name: 'Suggest a code' }).click();
                await dialog(page).filter({ hasText: 'Prefix' }).waitFor();
                await page.waitForLoadState('networkidle');
            }),
    },
    {
        file: 'actions/multi-step-and-nested/mount-refused',
        path: '/oriel-parent-data',
        anchor: button('Plan a task'),
        target: dialog,
        steps: openDialog('Plan a task',
            async (page) => {
                await dialog(page).getByRole('button', { name: 'Request a review' }).click();
                await dialog(page).locator('[data-slot="field-error"]').first().waitFor();
            }),
    },
    {
        file: 'resources/overview/record-title',
        path: '/oriel-projects/10/edit',
        target: (page) => page.getByRole('heading', { level: 1 }),
    },
    {
        file: 'resources/listing/header',
        path: '/oriel-projects?sort=name',
        target: (page) => page.locator('[data-slot="flex"]').filter({ has: page.getByRole('heading', { level: 1, name: 'Projects' }) }).first(),
        width: 720,
    },
    {
        file: 'resources/listing/header-widgets',
        path: '/oriel-projects?sort=name',
        target: (page) => ['Projects in view', 'Active in view', 'Budget in view'].map((label) => stat(label)(page)),
    },
    {
        file: 'resources/listing/footer-widgets',
        path: '/oriel-projects?sort=name',
        target: stat('In the bin'),
        width: 360,
        // The footer widget loads when it scrolls into view, and a seeded list pushes it below the fold:
        // the page is held by a header stat until the steps have scrolled the footer in.
        anchor: stat('Projects in view'),
        pinAfterSteps: true,
        steps: async (page) => {
            await page.evaluate(() => window.scrollTo(0, document.scrollingElement.scrollHeight));
            await stat('In the bin')(page).first().waitFor();
            await page.waitForLoadState('networkidle');
        },
    },
    {
        file: 'resources/listing/custom-content',
        path: '/oriel-users?sort=name',
        target: (page) => [page.getByRole('heading', { level: 1, name: 'Users' }), section('About this table')(page)],
    },
    {
        file: 'resources/nested/list',
        path: '/oriel-projects/10/work-items',
        target: (page) => page.getByRole('heading', { level: 1 }).locator('..'),
    },
    {
        file: 'resources/creating-and-editing/create-form',
        path: '/oriel-projects/create',
        target: section('Overview'),
        until: (page) => section('Overview')(page).locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: 'Status' }) }),
        width: 720,
    },
    {
        file: 'resources/creating-and-editing/edit-form',
        path: '/oriel-projects/10/edit',
        target: section('Overview'),
        until: (page) => section('Overview')(page).locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: 'Status' }) }),
        width: 720,
    },
    {
        file: 'resources/viewing/infolist',
        path: '/oriel-projects/2',
        target: section('Overview'),
        width: 720,
    },
    {
        file: 'resources/viewing/header-actions',
        path: '/oriel-projects/2',
        target: (page) => page.locator('[data-slot="flex"]').filter({ has: page.getByRole('heading', { level: 1 }) }).first(),
        width: 720,
    },
    {
        file: 'resources/viewing/stats',
        path: '/oriel-projects/2',
        target: (page) => ['Tasks', 'Open tasks', 'Collaborators'].map((label) => page.locator('[data-slot="stat"]').filter({ has: page.locator('[data-slot="stat-label"]', { hasText: new RegExp(`^${label}$`) }) })),
    },
    {
        file: 'resources/relation-managers/tasks-table',
        path: '/oriel-projects/2',
        target: async (page) => [...await column(tableIn('Tasks'), 'Title')(page), ...await column(tableIn('Tasks'), 'Status')(page)],
        steps: managerRows('Tasks', 2),
    },
    {
        file: 'resources/relation-managers/attaching/collaborators-table',
        path: '/oriel-projects/2/edit',
        target: section('Collaborators'),
        // A seeded project has no collaborators: attach two through the manager's own Attach, once.
        beforeGoto: async (page) => {
            await page.goto(`${base}/oriel-projects/2/edit`, { waitUntil: 'networkidle' });
            const collaborators = section('Collaborators')(page);

            await collaborators.scrollIntoViewIfNeeded();
            await collaborators.getByText(/No collaborators|ada@example\.com/).first().waitFor();

            if ((await collaborators.getByText('No collaborators').count()) === 0) {
                return;
            }

            for (const name of ['Ada Lovelace', 'Alan Turing']) {
                await collaborators.getByRole('button', { name: 'Attach', exact: true }).click();
                const modal = dialog(page).first();

                await modal.waitFor();
                await modal.locator('[data-slot="field"]').filter({ hasText: 'Record' }).getByRole('combobox').first().click();
                await page.keyboard.type(name.split(' ')[0]);
                await listbox(page).getByRole('option', { name }).click();
                await modal.locator('[data-slot="field"]').filter({ hasText: 'Role' }).getByRole('combobox').first().click();
                await listbox(page).getByRole('option', { name: 'Viewer' }).click();
                await modal.getByRole('button', { name: 'Attach', exact: true }).click();
                await modal.waitFor({ state: 'hidden' });
                await collaborators.getByText(name).waitFor();
            }
        },
    },
    {
        file: 'resources/relation-managers/attaching/attach-modal',
        path: '/oriel-projects/2/edit',
        anchor: section('Collaborators'),
        target: dialog,
        steps: async (page) => {
            await section('Collaborators')(page).getByRole('button', { name: 'Attach', exact: true }).click();
            await dialog(page).waitFor();
            await page.waitForLoadState('networkidle');
            await dialog(page).getByRole('heading').first().click();
            await listbox(page).waitFor({ state: 'hidden' });
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'resources/relation-managers/attaching/attach-single',
        path: '/oriel-projects/2/edit',
        anchor: section('Labels'),
        target: dialog,
        steps: async (page) => {
            await section('Labels')(page).getByRole('button', { name: 'Attach', exact: true }).click();
            await dialog(page).waitFor();
            await page.waitForLoadState('networkidle');
            await dialog(page).getByRole('heading').first().click();
            await listbox(page).waitFor({ state: 'hidden' });
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/file-upload/contract',
        path: '/oriel-gallery',
        target: field('Contract'),
        width: 560,
    },
    {
        file: 'forms/file-upload/photos',
        path: '/oriel-gallery',
        target: field('Photos'),
        width: 560,
    },
    {
        file: 'forms/file-upload/avatar',
        path: '/oriel-gallery',
        target: field('Avatar'),
        width: 560,
    },
    {
        file: 'forms/file-upload/image-editor',
        path: '/oriel-gallery',
        anchor: field('Avatar'),
        target: dialog,
        // An image drawn in the page is picked for the circle cropping avatar, then opened in the editor.
        steps: async (page) => {
            await page.evaluate(async () => {
                const canvas = document.createElement('canvas');
                canvas.width = 600;
                canvas.height = 400;
                const context = canvas.getContext('2d');
                context.fillStyle = '#2563eb';
                context.fillRect(0, 0, 600, 400);
                context.fillStyle = '#f59e0b';
                context.beginPath();
                context.arc(300, 200, 120, 0, Math.PI * 2);
                context.fill();
                const blob = await new Promise((done) => canvas.toBlob(done, 'image/png'));
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], 'portrait.png', { type: 'image/png' }));
                const input = document.querySelector('input[type=file][name="avatar"]');
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            await page.locator('[data-slot=oriel-file-panel] [data-slot=oriel-file-edit]').first().click();
            await page.waitForFunction(() => Number(document.querySelector('[data-slot=oriel-image-editor] input[data-field=width]')?.value) > 0);
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/file-upload/banner',
        path: '/oriel-gallery',
        target: field('Banner'),
        width: 560,
    },
    {
        file: 'forms/markdown-editor/plain',
        path: '/oriel-projects/create',
        target: field('Description'),
    },
    {
        file: 'forms/markdown-editor/preview',
        path: '/oriel-projects/create',
        target: field('Description'),
        steps: async (page) => {
            await field('Description')(page).locator('.CodeMirror').click();
            await page.keyboard.type('Try **bold** and a [link](https://laravel.com)');
            await field('Description')(page).getByRole('tab', { name: 'Preview' }).or(field('Description')(page).getByRole('button', { name: 'Preview' })).first().click();
            await field('Description')(page).locator('strong', { hasText: 'bold' }).waitFor();
        },
    },
    {
        file: 'forms/slider/plain',
        path: '/oriel-slider',
        target: field('Minimum rating'),
        width: 560,
    },
    {
        file: 'forms/slider/padding',
        path: '/oriel-slider',
        target: field('Distance from the centre'),
        width: 560,
    },
    {
        file: 'forms/slider/range',
        path: '/oriel-slider',
        target: field('Nightly budget'),
        width: 560,
    },
    {
        file: 'forms/slider/vertical',
        path: '/oriel-slider',
        target: field('Pool temperature'),
        width: 560,
    },
    {
        file: 'forms/rich-editor/plain',
        path: '/oriel-projects/create',
        target: field('Body'),
    },
    {
        file: 'forms/rich-editor/toolbar',
        path: '/oriel-rich-tail',
        target: (page) => section('Editor')(page).locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: 'Body' }) }).locator('[data-slot="rich-toolbar-wrap"]'),
        width: 720,
    },
    {
        file: 'forms/rich-editor/displayed',
        path: '/oriel-rich-tail',
        target: inSection('Displayed', '[data-slot="card-content"]'),
        width: 720,
    },
    {
        file: 'forms/country/plain',
        path: '/oriel-form',
        target: field('Country'),
        width: 560,
    },
    {
        file: 'forms/country/searchable',
        path: '/oriel-form',
        target: (page) => [field('Country')(page), listbox(page)],
        width: 560,
        steps: async (page) => {
            await field('Country')(page).getByRole('combobox').click();
            await page.keyboard.type('new');
            await listbox(page).getByRole('option', { name: 'New Zealand' }).waitFor();
        },
    },
    {
        file: 'forms/currency/plain',
        path: '/oriel-form',
        target: field('Monthly retainer'),
        width: 560,
        steps: async (page) => {
            await field('Monthly retainer')(page).locator('input').first().fill('1234.5');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/phone/plain',
        path: '/oriel-form',
        target: field('Phone'),
        width: 560,
        steps: async (page) => {
            await field('Phone')(page).locator('[data-slot="phone-national"]').fill('21 123-4567');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/morph-to-select/plain',
        path: '/oriel-tasks/1/edit',
        target: fieldset('Assigned to'),
        width: 720,
    },
    {
        file: 'forms/morph-to-select/search-open',
        path: '/oriel-tasks/1/edit',
        target: (page) => [fieldset('Assigned to')(page), listbox(page)],
        width: 720,
        steps: async (page) => {
            // A seeded task has no assignee, so the record select waits for a kind: pick Person through the page.
            await fieldset('Assigned to')(page).getByText('Person', { exact: true }).first().click();
            await fieldset('Assigned to')(page).getByRole('combobox').last().click();
            await page.keyboard.type('a');
            await listbox(page).getByRole('option').filter({ hasNotText: 'Loading' }).first().waitFor();
            await page.waitForLoadState('networkidle');
        },
    },
    {
        file: 'forms/morph-to-select/no-kind',
        path: '/oriel-tasks-locked/create',
        target: fieldset('Assigned to'),
        width: 720,
    },
    {
        file: 'forms/morph-to-select/locked-kind',
        path: '/oriel-tasks-locked/1/edit',
        target: fieldset('Assigned to'),
        width: 720,
        // A seeded task has no assignee, and the locked page cannot pick one: give it one through the unlocked edit page first.
        beforeGoto: async (page) => {
            await page.goto(`${base}/oriel-tasks/1/edit`, { waitUntil: 'networkidle' });
            await fieldset('Assigned to')(page).getByText('Person', { exact: true }).first().click();
            await fieldset('Assigned to')(page).getByRole('combobox').last().click();
            await page.keyboard.type('Olive');
            await listbox(page).getByRole('option', { name: 'Olive Owner' }).click();
            await button('Save')(page).first().click();
            await toast(page).first().waitFor();
        },
    },
    {
        file: 'forms/builder/plain',
        path: '/oriel-projects/create',
        target: compound('Blocks'),
        width: 720,
        steps: async (page) => {
            for (const block of ['Heading', 'Paragraph']) {
                await compound('Blocks')(page).locator(':scope > div > [data-slot="oriel-builder-add"], [data-slot="oriel-builder-add"]').last().click();
                await menu(page).getByRole('menuitem', { name: block }).click();
            }
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/builder/picker',
        path: '/oriel-projects/create',
        target: (page) => [compound('Blocks')(page), menu(page)],
        width: 720,
        steps: async (page) => {
            await compound('Blocks')(page).locator(':scope > div > [data-slot="oriel-builder-add"], [data-slot="oriel-builder-add"]').last().click();
            await menu(page).waitFor();
        },
    },
    {
        file: 'forms/builder/block-icons',
        path: '/oriel-item-flags',
        target: compound('Page'),
        width: 720,
    },
    {
        file: 'forms/builder/no-header',
        path: '/oriel-item-flags',
        target: compound('Frozen page'),
        width: 720,
    },
    {
        file: 'forms/builder/item-actions',
        path: '/oriel-item-actions',
        target: (page) => section('Builder')(page).locator('[data-slot="oriel-builder"]').filter({ has: page.locator(':scope > [data-slot="field-label-row"] [data-slot="field-label"]', { hasText: 'Notes' }) }),
        width: 720,
    },
    {
        file: 'forms/repeater/confirmation',
        path: '/oriel-docs-gallery',
        anchor: compound('Members'),
        target: dialog,
        steps: async (page) => {
            await compound('Members')(page).getByRole('button', { name: /^Remove/ }).first().click();
            await dialog(page).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/repeater/checklist',
        path: '/oriel-projects/create',
        target: compound('Steps'),
        width: 720,
    },
    {
        file: 'forms/repeater/simple',
        path: '/oriel-projects/create',
        target: compound('Attendee emails'),
        width: 720,
        steps: async (page) => {
            for (let row = 0; row < 2; row++) {
                await compound('Attendee emails')(page).getByRole('button', { name: /^Add / }).last().click();
            }
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/repeater/table',
        path: '/oriel-projects/create',
        target: compound('Budget lines'),
        width: 720,
        steps: async (page) => {
            for (let row = 0; row < 2; row++) {
                await compound('Budget lines')(page).getByRole('button', { name: /^Add / }).last().click();
            }
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/repeater/reorder-buttons',
        path: '/oriel-item-flags',
        target: compound('Agenda'),
        width: 720,
    },
    {
        file: 'forms/repeater/item-actions',
        path: '/oriel-item-actions',
        target: compound('Members'),
        width: 720,
    },
    {
        file: 'forms/repeater/fixed-size',
        path: '/oriel-locked-tasks',
        target: compound('Tasks'),
        width: 720,
    },
    {
        file: 'advanced/reactivity/company',
        path: '/oriel-reactive',
        target: (page) => ['Account type', 'Company name', 'VAT number'].map((label) => fieldIn('Billing account', label)(page)),
        width: 560,
        steps: choose(fieldIn('Billing account', 'Account type'), 'Company'),
    },
    {
        file: 'advanced/reactivity/disabled',
        path: '/oriel-reactive',
        target: fieldIn('Billing account', 'Billing period'),
        width: 560,
        steps: async (page) => {
            await choose(fieldIn('Billing account', 'Account type'), 'Company')(page);
            await fieldIn('Billing account', 'Billing period')(page).getByText('billed annually').waitFor();
        },
    },
    {
        file: 'advanced/reactivity/computed',
        path: '/oriel-reactive',
        target: (page) => [field('Country')(page), field('Currency')(page)],
        width: 560,
        steps: async (page) => {
            await choose(field('Country'), 'United Kingdom')(page);
            await page.waitForFunction(() => [...document.querySelectorAll('input')].some((input) => input.value === 'GBP'));
        },
    },
    {
        file: 'advanced/reactivity/repeater',
        path: '/oriel-reactive',
        target: compound('Saved lines'),
        width: 720,
    },
    {
        file: 'forms/modal-table-select/plain',
        path: '/oriel-table-select',
        target: (page) => page.locator('[data-oriel-table-select="project_id"]'),
        width: 560,
    },
    {
        file: 'forms/modal-table-select/open',
        path: '/oriel-table-select',
        anchor: (page) => page.locator('[data-oriel-table-select="project_id"]'),
        target: (page) => page.locator('[data-oriel-table-select-modal]'),
        steps: async (page) => {
            await page.locator('[data-oriel-table-select="project_id"] [data-oriel-table-select-trigger]').first().click();
            await page.locator('[data-oriel-table-select-modal] [data-slot="table-body"] > [data-slot="table-row"]').first().waitFor();
            await page.waitForLoadState('networkidle');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/modal-table-select/in-action',
        path: '/oriel-table-select',
        anchor: (page) => page.getByRole('button', { name: 'Assign a project' }),
        target: (page) => [page.locator('[role="dialog"]').filter({ hasText: 'Assign a project' }), page.locator('[data-oriel-table-select-modal]')],
        steps: async (page) => {
            await page.getByRole('button', { name: 'Assign a project' }).click();
            await page.locator('[role="dialog"] [data-oriel-table-select-trigger]').first().click();
            await page.locator('[data-oriel-table-select-modal] [data-slot="table-body"] > [data-slot="table-row"]').first().waitFor();
            await page.waitForLoadState('networkidle');
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/modal-table-select/in-repeater',
        path: '/oriel-table-select',
        anchor: (page) => page.getByRole('button', { name: 'Plan work' }),
        target: (page) => page.locator('[role="dialog"]').filter({ hasText: 'Plan work' }),
        steps: async (page) => {
            await planWork(page);
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'forms/select/in-repeater',
        path: '/oriel-table-select',
        anchor: (page) => page.getByRole('button', { name: 'Plan work' }),
        target: (page) => [page.locator('[role="dialog"]').filter({ hasText: 'Plan work' }), listbox(page)],
        steps: async (page) => {
            const task = await planWork(page);
            await task.click();
            await task.fill('a');
            await page.locator('[data-oriel-select-option]').first().waitFor();
        },
    },
    {
        file: 'forms/modal-table-select/multiple',
        path: '/oriel-table-select',
        target: (page) => page.locator('[data-oriel-table-select="collaborators"]'),
        width: 560,
    },
    {
        file: 'forms/relationships/conditional',
        path: '/oriel-team-membership',
        target: fieldset('Team'),
        width: 560,
    },
    {
        file: 'forms/saving-without-navigating/toggle',
        path: '/oriel-workspace-settings',
        target: field('Email notifications'),
        width: 560,
    },
    {
        file: 'forms/saving-without-navigating/section-button',
        path: '/oriel-workspace-settings',
        target: (page) => section('Access')(page).last(),
        width: 720,
    },
    {
        file: 'schemas/callout/warning',
        path: '/oriel-container-chrome',
        target: callout('Check the delivery window'),
        width: 720,
    },
    {
        file: 'schemas/callout/info',
        path: '/oriel-container-chrome',
        target: callout('Your plan renews tomorrow'),
        width: 720,
    },
    {
        file: 'schemas/callout/actions',
        path: '/oriel-container-chrome',
        target: callout('Two seats are unassigned'),
        width: 720,
    },
    {
        file: 'schemas/empty-state/default',
        path: '/oriel-container-chrome',
        target: (page) => page.locator('[data-oriel-empty-state]').filter({ hasText: 'No invoices yet' }),
        width: 720,
    },
    {
        file: 'schemas/empty-state/compact',
        path: '/oriel-container-chrome',
        target: (page) => page.locator('[data-oriel-empty-state]').filter({ hasText: 'No reminders' }),
        width: 720,
    },
    {
        file: 'schemas/icon-image-list/icon',
        path: '/oriel-container-chrome',
        target: (page) => page.locator('svg[role="img"][aria-label="Paid"]'),
    },
    {
        file: 'schemas/icon-image-list/image',
        path: '/oriel-container-chrome',
        target: (page) => page.locator('[data-oriel-image]'),
        width: 360,
    },
    {
        file: 'schemas/icon-image-list/list',
        path: '/oriel-container-chrome',
        target: (page) => page.locator('[data-oriel-unordered-list]'),
        width: 720,
    },
    {
        file: 'infolists/overview/section',
        path: '/oriel-projects/2',
        target: section('Overview'),
        width: 720,
    },
    {
        file: 'infolists/overview/inline-label',
        path: '/oriel-inline-label',
        target: (page) => [0, 1].map((n) => section('Record')(page).locator('dl[data-slot="entry"]').nth(n)),
        width: 720,
    },
    {
        file: 'infolists/text-entry/plain',
        path: '/oriel-projects/2',
        target: entry('Name'),
        width: 560,
    },
    {
        file: 'infolists/text-entry/money',
        path: '/oriel-projects/2',
        target: entry('Budget'),
        width: 560,
    },
    {
        file: 'infolists/text-entry/list',
        path: '/oriel-projects/2',
        target: entry('Tags'),
        width: 560,
    },
    {
        file: 'infolists/text-entry/badge',
        path: '/oriel-projects/2',
        target: entry('Status'),
        width: 560,
    },
    {
        file: 'infolists/text-entry/html',
        path: '/oriel-rich-tail',
        target: (page) => section('Displayed')(page).locator('dl[data-slot="entry"]').filter({ has: page.locator('dt', { hasText: 'Saved content' }) }),
        width: 720,
    },
    {
        file: 'infolists/repeatable-entry/grid',
        path: '/oriel-projects/2',
        target: repeatable('Steps as contained cards'),
        width: 720,
    },
    {
        file: 'infolists/repeatable-entry/uncontained',
        path: '/oriel-projects/2',
        target: repeatable('Steps, uncontained'),
        width: 720,
    },
    {
        file: 'infolists/repeatable-entry/table',
        path: '/oriel-projects/2',
        target: repeatable('Steps'),
        width: 720,
    },
    {
        file: 'infolists/repeatable-entry/inline-label',
        path: '/oriel-inline-label',
        target: (page) => [page.getByTestId('il-steps'), page.getByTestId('il-steps-stacked')],
        width: 720,
    },
    {
        file: 'infolists/entries/icon',
        path: '/oriel-projects/2',
        target: entry('Featured'),
        width: 560,
    },
    {
        file: 'infolists/entries/color',
        path: '/oriel-projects/2',
        target: entry('Color'),
        width: 560,
    },
    {
        file: 'infolists/entries/key-value',
        path: '/oriel-projects/2',
        target: entry('At a glance'),
        width: 720,
    },
    {
        file: 'infolists/entries/code',
        path: '/oriel-projects/2',
        target: entry('Checklist payload'),
        width: 720,
    },
    {
        file: 'tables/soft-deletes/trashed-filter',
        path: '/oriel-projects',
        target: (page) => [page.locator('[data-slot="table-filters-trigger"]'), dialog(page)],
        steps: async (page) => {
            await page.locator('[data-slot="table-filters-trigger"]').click();
            await dialog(page).waitFor();
        },
    },
    {
        file: 'tables/custom-data/catalogue',
        path: '/oriel-custom-data',
        target: async (page) => (await Promise.all(['Title', 'Author', 'Genre', 'Year'].map((label) => column(tableIn('Library catalog'), label, { rows: 5 })(page)))).flat(),
    },
    {
        file: 'tables/deferred-loading/loaded',
        path: '/oriel-defer-loading',
        target: (page) => [firstTable(page).locator('[data-slot="table-header"]'), ...[0, 1, 2].map((row) => firstTable(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row))],
        steps: async (page) => {
            await firstTable(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').first().waitFor();
        },
    },
    {
        file: 'tables/deferred-loading/loading',
        path: '/oriel-defer-loading',
        hide: '[data-slot="table-saved-views-trigger"]',
        waitUntil: 'load',
        beforeGoto: async (page) => {
            await page.route('**/*', (route) => (route.request().headers()['x-oriel-loaded'] ? undefined : route.continue()));
        },
        target: (page) => page.locator('[aria-busy="true"]').filter({ has: page.locator('[data-slot="table-header"]') }).first(),
        steps: async (page) => {
            await page.locator('[aria-busy="true"]').filter({ has: page.locator('[data-slot="table-header"]') }).first().waitFor();
        },
    },
    {
        file: 'advanced/saved-views/shortcuts',
        path: '/oriel-table-regions?view=admins',
        target: (page) => page.locator('[data-slot="table-saved-view-shortcuts"]'),
    },
    {
        file: 'tables/regions/overview',
        path: '/oriel-table-regions',
        target: (page) => page.locator('[data-testid="crew-table"]'),
    },
    {
        file: 'tables/regions/toolbar',
        path: '/oriel-table-regions',
        target: (page) => page.locator('[data-slot="table-toolbar"]'),
    },
    {
        file: 'tables/regions/placed-filter',
        path: '/oriel-table-regions',
        target: (page) => page.locator('[data-region="toolbar-start"]'),
    },
    {
        file: 'advanced/render-hooks/table-controls',
        path: '/oriel-render-hooks',
        target: (page) => page.locator('[data-slot="card-content"]').first(),
    },
    {
        file: 'advanced/render-hooks/table-selection',
        path: '/oriel-render-hooks',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="table-selection"]'),
        steps: async (page) => {
            await page.locator('[data-slot="table-select-row"]').first().click();
            await page.locator('[data-slot="table-selection"]').waitFor();
        },
    },
    {
        file: 'advanced/render-hooks/sub-navigation-top',
        path: '/blog/posts/1' + query({ hooks: '', as: 'owner@example.com' }),
        target: (page) => page.locator('[data-slot="sub-navigation-aside"]'),
    },
    {
        file: 'advanced/render-hooks/sub-navigation-start',
        path: '/blog/posts/1' + query({ hooks: '', subnav: 'start', as: 'owner@example.com' }),
        target: (page) => page.locator('[data-slot="sub-navigation"]'),
    },
    {
        file: 'advanced/render-hooks/sub-navigation-phone',
        path: '/blog/posts/1' + query({ hooks: '', subnav: 'start', as: 'owner@example.com' }),
        viewport: { width: 412, height: 900 },
        target: (page) => page.locator('[data-region="mobile"]'),
    },
    {
        file: 'pages/clusters/start',
        path: '/workspace/labels' + query({ as: 'owner@example.com' }),
        viewport: { width: 1280, height: 560 },
    },
    {
        file: 'pages/clusters/end',
        path: '/workspace/overview' + query({ position: 'end', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 560 },
    },
    {
        file: 'pages/clusters/top',
        path: '/workspace/about' + query({ position: 'top', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 560 },
    },
    {
        file: 'pages/clusters/phone',
        path: '/workspace/overview' + query({ as: 'owner@example.com' }),
        viewport: { width: 412, height: 520 },
    },
    {
        file: 'advanced/render-hooks/tabs',
        path: '/hr/expenses' + query({ hooks: '', as: 'owner@example.com' }),
        target: (page) => page.locator('[data-slot="table-tabs"]'),
    },
    {
        file: 'advanced/render-hooks/chrome-sidebar',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 1100 },
    },
    {
        file: 'advanced/render-hooks/chrome-top-navigation',
        path: '/oriel-render-hooks' + query({ hooks: '', shell: 'top', as: 'owner@example.com' }),
        viewport: { width: 2100, height: 1100 },
    },
    {
        file: 'advanced/render-hooks/chrome-phone',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 390, height: 844 },
    },
    {
        file: 'advanced/render-hooks/chrome-rtl',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 1100 },
        steps: async (page) => {
            await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
        },
    },
    {
        file: 'advanced/render-hooks/shell-rail',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 900 },
        steps: async (page) => {
            await page.evaluate(() => { document.cookie = 'sidebar_state=false; path=/'; });
            await page.reload();
            await page.locator('[data-slot="sidebar"][data-state="collapsed"]').waitFor();
        },
    },
    {
        file: 'advanced/render-hooks/shell-phone-sheet',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 390, height: 844 },
        steps: async (page) => {
            await page.locator('[data-slot="sidebar-trigger"]').click();
            await page.locator('[data-slot="sidebar"][data-mobile="true"]').waitFor();
        },
    },
    {
        file: 'advanced/render-hooks/shell-user-menu',
        path: '/oriel-render-hooks' + query({ hooks: '', as: 'owner@example.com' }),
        viewport: { width: 1280, height: 500 },
        steps: async (page) => {
            await page.locator('[data-slot="shell-user-menu-trigger"]').click();
            await page.locator('[data-slot="shell-user-menu"]').waitFor();
        },
    },
    {
        file: 'advanced/render-hooks/shell-global-search',
        path: '/oriel-render-hooks' + query({ hooks: '', shell: 'top', as: 'owner@example.com' }),
        viewport: { width: 2100, height: 500 },
        steps: async (page) => {
            await page.locator('[data-slot="global-search-input"]').fill('nder');
            await page.locator('[data-slot="global-search-results"]').getByText('Renderer audit').waitFor();
        },
    },
    {
        file: 'advanced/saved-views/picker',
        path: '/oriel-users?sort=name&as=owner@example.com',
        anchor: firstTable,
        target: (page) => [page.locator('[data-slot="table-saved-views-trigger"]'), page.locator('[data-slot="table-saved-views"]').filter({ visible: true })],
        steps: async (page) => {
            await page.locator('[data-slot="table-saved-views-trigger"]').click();
            await page.locator('[data-slot="table-saved-views"]').filter({ visible: true }).waitFor();
        },
    },
    {
        file: 'advanced/saved-views/save-dialog',
        path: '/oriel-users?sort=name&as=owner@example.com',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="table-saved-view-dialog"]').filter({ visible: true }),
        steps: async (page) => {
            await page.locator('[data-slot="table-saved-views-trigger"]').click();
            await page.locator('[data-slot="table-saved-views-save"]').click();
            await page.locator('[data-slot="table-saved-view-dialog"]').filter({ visible: true }).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'advanced/saved-views/skipped',
        path: '/oriel-users?sort=name&as=owner@example.com',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="table-saved-view-notice"]'),
        width: 720,
        pinAfterSteps: true,
        steps: async (page) => {
            await page.locator('[data-slot="table-saved-views-trigger"]').click();
            await page.locator('[data-slot="table-saved-view"]', { hasText: 'Legacy scoring view' }).click();
            await page.locator('[data-slot="table-saved-view-notice"]').waitFor();
            await page.waitForLoadState('networkidle');
        },
    },
    {
        file: 'tables/grouping/select-group',
        path: '/oriel-group-report',
        anchor: tableIn('Archive whole groups'),
        target: tableIn('Archive whole groups'),
        steps: async (page) => {
            await tableIn('Archive whole groups')(page).locator('[data-slot="table-group-select"]').first().click();
        },
    },
    {
        file: 'tables/grouping/groups-only',
        path: '/oriel-group-report',
        target: tableIn('Budget by group'),
    },
    {
        file: 'tables/reordering/toggle',
        path: '/oriel-projects/2/edit',
        target: (page) => page.locator('[data-slot="table-reorder-toggle"]'),
    },
    {
        file: 'tables/reordering/reordering',
        path: '/oriel-projects/2/edit?tasks[reordering]=1',
        target: (page) => {
            const table = tableIn('Tasks')(page);
            const rows = [table.locator('[data-slot="table-header"] [data-slot="table-row"]').first(), ...[0, 1, 2].map((row) => table.locator('[data-slot="table-body"] > [data-slot="table-row"]').nth(row))];

            return rows.flatMap((row) => [row.locator(':scope > *').nth(0), row.locator(':scope > *').nth(1)]);
        },
        steps: managerRows('Tasks', 2),
    },
    {
        file: 'tables/columns/manager/overview',
        path: '/oriel-users?sort=name',
        anchor: firstTable,
        target: (page) => [page.locator('[data-slot="table-column-manager-trigger"]'), page.locator('[data-slot="table-column-manager"]').filter({ visible: true })],
        steps: async (page) => {
            await page.evaluate(() => Object.keys(localStorage).filter((key) => key !== 'appearance').forEach((key) => localStorage.removeItem(key)));
            await page.reload();
            await page.locator('[data-slot="table-column-manager-trigger"]').click();
            await page.locator('[data-slot="table-column-manager"]').filter({ visible: true }).waitFor();
        },
    },
    {
        file: 'tables/columns/manager/modal',
        path: '/oriel-projects',
        anchor: firstTable,
        target: (page) => page.locator('[data-slot="table-column-manager"]').filter({ visible: true }),
        steps: async (page) => {
            await page.locator('[data-slot="table-column-manager-trigger"]').click();
            await page.locator('[data-slot="table-column-manager"]').filter({ visible: true }).waitFor();
            await page.evaluate(() => document.activeElement?.blur());
        },
    },
    {
        file: 'tables/summaries/overview',
        path: '/oriel-projects',
        target: column(firstTable, 'Budget', { rows: 10, footer: true }),
    },
    {
        file: 'tables/summaries/groups',
        path: '/oriel-group-report',
        target: tableIn('Budget by group'),
    },
    {
        file: 'tables/layout/overview',
        path: '/oriel-notifications',
        target: (page) => [0, 1, 2, 3, 4, 5].map((row) => page.locator('[data-slot="table-layout-row"]').nth(row)),
        hide: '[data-slot="table-select-row"], [data-slot="table-row-details-toggle"]',
    },
    {
        file: 'tables/layout/collapsible',
        path: '/oriel-notifications',
        target: (page) => page.locator('[data-slot="table-layout-row"]').first(),
        steps: async (page) => {
            await page.locator('[data-slot="table-layout-row"]').first().locator('[data-slot="table-row-details-toggle"]').click();
            await page.locator('[data-slot="table-layout-row"]').first().getByText('Reference').waitFor();
        },
    },
    {
        file: 'tables/responsive/overview',
        path: '/oriel-responsive',
        target: tableCard,
    },
    {
        file: 'tables/responsive/cards',
        path: '/oriel-responsive-cards',
        target: tableCard,
    },
    {
        file: 'advanced/global-search/results',
        path: '/oriel-users',
        target: (page) => [page.locator('[data-slot="global-search"]'), page.locator('[data-slot="global-search-results"]')],
        steps: async (page) => {
            await page.locator('[data-slot="global-search-input"]').fill('nder');
            await page.locator('[data-slot="global-search-results"]').getByText('Renderer audit').waitFor();
        },
    },
    {
        file: 'advanced/global-search/shortcut-hint',
        path: '/oriel-users',
        target: (page) => page.locator('[data-slot="global-search"]'),
    },
    {
        file: 'advanced/global-search/result-actions',
        path: '/oriel-users',
        target: (page) => [page.locator('[data-slot="global-search"]'), page.locator('[data-slot="global-search-results"]')],
        steps: async (page) => {
            await page.locator('[data-slot="global-search-input"]').fill('renderer');
            await page.locator('[data-slot="global-search-result-action"]').first().waitFor();
        },
    },
    {
        file: 'pages/overview/page',
        path: '/oriel-check',
        target: section('Oriel link check'),
        steps: async (page) => {
            await page.getByText(/^(Core|Renderer) \(/).evaluateAll((nodes) => nodes.forEach((node) => { let box = node; while (box.parentElement.childElementCount === 1) box = box.parentElement; box.style.display = 'none'; }));
        },
    },
    {
        file: 'pages/overview/header',
        path: '/oriel-dashboard',
        target: (page) => page.locator('[data-slot="flex"]').filter({ has: page.getByRole('heading', { level: 1, name: 'Dashboard' }) }).first(),
    },
    {
        file: 'pages/regions/tasks',
        path: '/oriel-projects/2/edit',
        target: section('Tasks'),
        steps: async (page) => {
            await tableIn('Tasks')(page).locator('[data-slot="table-body"] > [data-slot="table-row"]').first().waitFor();
        },
    },
    {
        file: 'widgets/stats/description',
        path: '/oriel-dashboard',
        target: stat(/^Projects$/),
    },
    {
        file: 'widgets/stats/icon',
        path: '/oriel-dashboard',
        target: stat('Budget committed'),
    },
    {
        file: 'widgets/stats/chart',
        path: '/oriel-dashboard',
        beforeGoto: payload({ 'Tasks done': { chart: completedPerDay } }),
        target: stat('Tasks done'),
    },
    {
        file: 'widgets/charts/described',
        path: '/oriel-dashboard',
        beforeGoto: payload({ 'Projects created': { ...projectsPerMonth, labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'] } }),
        target: chart('Projects created'),
    },
    {
        file: 'widgets/charts/data-table',
        path: '/oriel-dashboard',
        beforeGoto: payload({ 'Tasks completed': tasksCompleted }),
        target: chart('Tasks completed'),
        steps: async (page) => {
            await chart('Tasks completed')(page).getByText('View as data table').click();
            await chart('Tasks completed')(page).locator('[data-slot="chart-table"] td').first().waitFor();
        },
    },
    {
        file: 'widgets/charts/collapsed',
        path: '/oriel-dashboard',
        beforeGoto: payload({ 'Tasks completed': tasksCompleted }),
        target: chart('Tasks completed'),
        steps: async (page) => {
            await chart('Tasks completed')(page).locator('[data-slot="chart-collapse-trigger"]').click();
            await chart('Tasks completed')(page).locator('[data-slot="chart-canvas"]').waitFor({ state: 'hidden' });
        },
    },
    {
        file: 'widgets/charts/empty-state',
        path: '/oriel-dashboard',
        target: chart('Invoices raised'),
    },
    {
        file: 'widgets/dashboards/page',
        path: '/oriel-dashboard',
        beforeGoto: payload({ 'Projects created': projectsPerMonth, 'Tasks done': { chart: completedPerDay } }),
        target: (page) => [page.locator('[data-slot="flex"]').filter({ has: page.getByRole('heading', { level: 1, name: 'Dashboard' }) }).first(), stat(/^Projects$/)(page), stat('Tasks done')(page), stat('Budget committed')(page), chart('Projects created')(page)],
    },
    {
        file: 'widgets/dashboards/live',
        path: '/oriel-dashboard',
        anchor: stat('Open tasks'),
        target: (page) => [stat('Open tasks')(page), stat('Featured projects')(page)],
    },
    {
        file: 'advanced/deferred-regions/skeleton',
        path: '/oriel-deferred',
        waitUntil: 'load',
        beforeGoto: async (page) => {
            await page.route('**/*', (route) => (route.request().headers()['x-inertia-partial-data'] ? undefined : route.continue()));
        },
        target: (page) => section('A table with saved views')(page).locator('[data-slot="region-skeleton"]'),
        steps: async (page) => {
            await section('A table with saved views')(page).locator('[data-slot="region-skeleton"]').waitFor();
        },
    },
    {
        file: 'advanced/deferred-regions/polling',
        path: '/oriel-dashboard',
        anchor: stat('Open tasks'),
        target: (page) => [stat('Open tasks')(page), stat('Featured projects')(page)],
    },
    {
        file: 'advanced/deferred-regions/form',
        path: '/oriel-form-deferral',
        anchor: button('Save project'),
        target: (page) => page.locator('form').filter({ has: page.getByRole('button', { name: 'Save project' }) }),
        steps: async (page) => {
            await fieldExactly('Budget')(page).waitFor();
        },
    },
    {
        file: 'advanced/imports/modal',
        path: '/oriel-projects',
        anchor: button('Import projects'),
        target: dialog,
        steps: openDialog('Import projects'),
    },
    {
        file: 'advanced/exports/modal',
        path: '/oriel-projects',
        anchor: button('Export projects'),
        target: dialog,
        steps: openDialog('Export projects'),
    },
    {
        file: 'advanced/theming/palette',
        path: '/oriel-check',
        target: (page) => ['Gray', 'Danger', 'Success', 'Warning', 'Info'].map((label) => section('Oriel link check')(page).locator('[data-slot="badge"]').filter({ hasText: new RegExp(`^${label}$`) })),
    },
    {
        file: 'advanced/theming/custom-color',
        path: '/oriel-custom-color',
        target: (page) => [page.locator('[data-slot="badge"]').filter({ hasText: /^Brand badge$/ }), page.locator('[data-slot="button"]').filter({ hasText: /^Brand action$/ })],
    },
    {
        file: 'advanced/theming/form',
        path: '/oriel-form',
        width: 560,
        target: (page) => [field('Your name')(page), field('Email address')(page)],
    },
    {
        file: 'advanced/extending/components',
        path: '/oriel-check',
        target: section('Application-owned components'),
    },
];

const sha256 = (path) => createHash('sha256').update(readFileSync(path)).digest('hex');

async function waitForServer(server) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (server.exitCode !== null) {
            throw new Error(`artisan serve exited with ${server.exitCode}`);
        }

        try {
            await fetch(base);

            return;
        } catch {
            await new Promise((done) => setTimeout(done, 100));
        }
    }

    throw new Error(`the playground did not answer on ${base}`);
}

async function main() {
    const { values: options, positionals } = parseArgs({ allowPositionals: true, options: { seed: { type: 'boolean' }, shots: { type: 'string' }, out: { type: 'string' } } });

    if (options.shots && !options.out) {
        throw new Error('--shots needs --out, so its images stay out of docs/images');
    }

    const only = positionals[0] ?? '';
    const list = options.shots ? (await import(pathToFileURL(resolve(options.shots)))).default : shots;
    const images = options.out ? resolve(options.out) : join(docs, 'images');
    const selected = list.filter((shot) => shot.file.startsWith(only));
    const database = join(playground, 'database/database.sqlite');
    // A served bundle older than the renderer's dist draws an older shell, and a shot then times out on a locator instead of saying why.
    const bundle = statSync(join(playground, 'public/build/manifest.json')).mtimeMs;
    const renderer = statSync(join(playground, 'node_modules/@orielphp/vue3/dist/index.js')).mtimeMs;

    if (renderer > bundle) {
        throw new Error('the playground bundle is older than the renderer build: run npm run build in the playground first');
    }

    const before = sha256(database);
    const scratch = mkdtempSync(join(tmpdir(), 'oriel-shots-'));
    const copy = join(scratch, 'database.sqlite');

    // Every PHP process artisan serve starts loads this prepend, which pins Carbon's clock.
    const prepend = join(scratch, 'freeze-clock.php');
    const iniDirectory = join(scratch, 'ini');

    writeFileSync(prepend, `<?php\nrequire ${JSON.stringify(join(playground, 'vendor/autoload.php'))};\nCarbon\\Carbon::setTestNow('${frozenServerTime}');\nCarbon\\CarbonImmutable::setTestNow('${frozenServerTime}');\n`);
    mkdirSync(iniDirectory);

    for (const [index, file] of String(phpScanned || '').split(',').map((line) => line.trim()).filter(Boolean).entries()) {
        const text = readFileSync(file, 'utf8');

        if (!/auto_prepend_file|pcov|xdebug|opentelemetry/i.test(text)) {
            writeFileSync(join(iniDirectory, `00-${index}.ini`), text);
        }
    }

    writeFileSync(join(iniDirectory, '90-freeze-clock.ini'), `auto_prepend_file=${prepend}\n`);
    const phpEnv = { PHP_INI_SCAN_DIR: iniDirectory, ...(phpIni ? { PHPRC: phpIni } : {}) };

    // Self check: the server's PHP is 8.5 and loads the clock's prepend, or every relative date drifts.
    const [loaded, version] = JSON.parse(execFileSync(php, ['-r', 'echo json_encode([ini_get("auto_prepend_file"), PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION]);'], { env: { ...process.env, ...phpEnv }, encoding: 'utf8' }));

    if (loaded !== prepend || version !== '8.5') {
        throw new Error(`The frozen clock is not applied: PHP ${version} loads auto_prepend_file "${loaded}", expected PHP 8.5 loading "${prepend}". Set PHP_BINARY to a PHP 8.5.`);
    }

    // Seeded files (product images) land in a scratch storage directory, not the playground's, and
    // the served app reads that directory too.
    const storage = join(scratch, 'storage');

    if (options.seed) {
        writeFileSync(copy, '');

        for (const directory of ['app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
            mkdirSync(join(storage, directory), { recursive: true });
        }

        execFileSync(php, ['artisan', 'migrate:fresh', '--seed', '--force'], {
            cwd: playground,
            env: { ...process.env, ...phpEnv, DB_DATABASE: copy, LARAVEL_STORAGE_PATH: storage },
            stdio: ['ignore', 'ignore', 'inherit'],
        });
    } else {
        copyFileSync(database, copy);
    }

    // Laravel Boost, a playground dev dependency, would inject its log script into every page.
    // --no-reload keeps DB_DATABASE: the reloading server rebuilds the environment from .env.
    const server = spawn(php, ['artisan', 'serve', '--no-reload', '--host=127.0.0.1', `--port=${port}`], {
        cwd: playground,
        // The browser checks cookie expiry against the real clock, so cookies stamped from the
        // frozen one need a lifetime that outlasts the gap, or the session and CSRF token drop.
        env: { ...process.env, ...phpEnv, DB_DATABASE: copy, APP_URL: base, SESSION_LIFETIME: '5256000', BOOST_BROWSER_LOGS_WATCHER: 'false', ...(options.seed ? { LARAVEL_STORAGE_PATH: storage } : {}) },
        stdio: ['ignore', 'ignore', 'inherit'],
    });

    const { chromium } = createRequire(join(playground, 'package.json'))('playwright');
    let browser;

    try {
        await waitForServer(server);

        browser = await chromium.launch();

        // Every shot is taken twice: <file>.png in light mode and <file>-dark.png in dark mode.
        const themes = [];

        for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({
                viewport: { width: 1280, height: 900 },
                deviceScaleFactor: 2,
                colorScheme: theme,
                reducedMotion: 'reduce',
            });

            // Starts at the frozen instant and keeps moving: a fixed Date.now stalls debounced visits.
            await context.clock.install({ time: frozenTime });
            await context.addCookies([{ name: 'appearance', value: theme, url: base }]);
            await context.addInitScript((appearance) => localStorage.setItem('appearance', appearance), theme);

            // The app links a seeded file under /storage, which the playground's own public link
            // serves from its real storage, so the browser is answered from the scratch copy.
            if (options.seed) {
                const files = join(storage, 'app/public');

                await context.route(`${base}/storage/**`, (route) => {
                    const file = resolve(files, decodeURIComponent(new URL(route.request().url()).pathname.slice('/storage/'.length)));

                    return file.startsWith(files + '/') && existsSync(file) ? route.fulfill({ path: file }) : route.continue();
                });
            }
            themes.push({ theme, context });
        }

        for (const shot of selected) for (const { theme, context } of themes) {
            const page = await context.newPage();
            const output = join(images, `${shot.file}${theme === 'dark' ? '-dark' : ''}.png`);

            mkdirSync(dirname(output), { recursive: true });

            if (shot.viewport) {
                await page.setViewportSize(shot.viewport);
            }

            // beforeGoto: set up request routing before the page loads, such as holding a request
            // to capture the state the page shows while it waits.
            if (shot.beforeGoto) {
                await shot.beforeGoto(page);
            }

            // A function path finds its record through the pages first, for a row whose key the seed does not fix.
            const path = typeof shot.path === 'function' ? await shot.path(page) : shot.path;

            await page.goto(base + path, { waitUntil: shot.waitUntil ?? 'networkidle' });
            await page.addStyleTag({
                content: '*, *::before, *::after { animation-duration: 0s !important; transition-duration: 0s !important; caret-color: transparent !important; }',
            });

            if (!shot.target) {
                await shot.steps?.(page);
                await page.evaluate(() => document.fonts.ready);
                await page.waitForLoadState('networkidle');
                await page.screenshot({ path: output, fullPage: true, animations: 'disabled', caret: 'hide' });
                console.log(`${output.slice(images.length + 1)}  ${sha256(output).slice(0, 12)}`);
                await page.close();
                continue;
            }

            // Targets are pinned and the first scrolled into place before the steps run, so a popover a
            // step opens is positioned against where its anchor finally sits.
            const resolve = async () => [await shot.target(page)].flat().map((target) => target.first());
            let targets = shot.anchor ? [shot.anchor(page).first()] : await resolve();

            for (const target of targets) {
                if (shot.width && (await target.count()) > 0) {
                    await target.evaluate((element, width) => (element.style.width = `${width}px`), shot.width);
                }
            }

            await targets[0].evaluate((element, offset) => {
                element.scrollIntoView({ block: 'start' });
                window.scrollBy(0, -offset);
            }, padding * 2);

            if (shot.steps) {
                await shot.steps(page);
            }

            targets = await resolve();

            if (shot.pinAfterSteps) {
                for (const target of targets.slice(0, shot.pinAfterSteps === true ? undefined : shot.pinAfterSteps)) {
                    await target.evaluate((element, width) => (element.style.width = `${width}px`), shot.width);
                }
            }

            if (shot.anchor) {
                await targets[0].evaluate((element, offset) => {
                    element.scrollIntoView({ block: 'start', inline: 'center' });
                    window.scrollBy(0, -offset);
                }, padding * 2);
            }

            for (const target of targets) {
                await target.evaluate((element) => element.setAttribute('data-docs-shot', ''));
            }

            if (shot.hide) {
                await page.evaluate((hide) => document.querySelectorAll(hide).forEach((part) => (part.style.display = 'none')), shot.hide);
            }

            await page.addStyleTag({
                content: 'body * { visibility: hidden !important; } [data-docs-shot], [data-docs-shot] * { visibility: visible !important; }',
            });
            await page.evaluate(() => document.fonts.ready);
            if (shot.waitUntil !== 'load') {
                await page.waitForLoadState('networkidle');
            }

            // Measured through the marker: hiding the rest of the page can hide what a locator
            // filtered on, such as the heading of the section a target sits in.
            const marked = await page.locator('[data-docs-shot]').all();
            const measure = () => Promise.all(marked.map((element) => element.boundingBox()));
            let boxes = await measure();

            // Content that loads as it scrolls into view can move the target after the first read.
            for (let settled = 0; settled < 3;) {
                await page.waitForTimeout(150);
                const next = await measure();
                settled = JSON.stringify(next) === JSON.stringify(boxes) ? settled + 1 : 0;
                boxes = next;
            }

            if (boxes.includes(null)) {
                throw new Error(`${shot.file}: a target is not visible on ${path}`);
            }

            // until: a later element whose bottom ends the crop, for the top part of a long card.
            if (shot.until) {
                const end = await shot.until(page).first().boundingBox();

                boxes.splice(0, boxes.length, ...boxes.map((b) => ({ ...b, height: end.y + end.height - b.y - padding + 8 })));
            }

            const left = Math.min(...boxes.map((b) => b.x));
            const top = Math.min(...boxes.map((b) => b.y));
            const box = {
                x: left,
                y: top,
                width: Math.max(...boxes.map((b) => b.x + b.width)) - left,
                height: Math.max(...boxes.map((b) => b.y + b.height)) - top,
            };

            const scroll = await page.evaluate(() => ({ x: window.scrollX, y: window.scrollY }));

            await page.screenshot({
                path: output,
                fullPage: true,
                animations: 'disabled',
                caret: 'hide',
                clip: {
                    x: Math.max(0, box.x + scroll.x - padding),
                    y: Math.max(0, box.y + scroll.y - padding),
                    width: box.width + padding * 2,
                    height: box.height + padding * 2,
                },
            });

            console.log(`${output.slice(images.length + 1)}  ${sha256(output).slice(0, 12)}`);

            await page.close();
        }
    } finally {
        await browser?.close();
        server.kill();
        rmSync(scratch, { recursive: true, force: true });
    }

    if (sha256(database) !== before) {
        throw new Error('the playground database changed during the run');
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exit(1);
});
