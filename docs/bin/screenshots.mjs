#!/usr/bin/env node
// Regenerates the documentation screenshots from the playground.
//
//   node docs/bin/screenshots.mjs                 every shot
//   node docs/bin/screenshots.mjs forms/text-input   only shots whose file starts with this
//
// The playground is served by `artisan serve` against a throwaway copy of its sqlite database, so
// sessions, cache and any request a shot makes land in the copy. The real database's hash is read
// before and after, and the run fails if it changed. Uses the playground's own Playwright and its
// built assets (run `npm run build` there first if the renderer changed).

import { spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const docs = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const playground = resolve(process.env.ORIEL_PLAYGROUND ?? join(docs, '../../oriel-playground'));
const php = process.env.PHP_BINARY ?? 'php8.5';
const port = Number(process.env.ORIEL_SHOTS_PORT ?? 8799);
const base = `http://127.0.0.1:${port}`;
const padding = 24;
// Calendars open on today and mark it, so the browser clock is pinned for stable images.
const frozenTime = new Date('2026-10-15T10:00:00');

const field = (label) => (page) => page.locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: label }) });
const listbox = (page) => page.getByRole('listbox').filter({ visible: true });
const wizardIn = (heading) => (page) => section(heading)(page).locator('[data-slot="wizard"]');
const dialog = (page) => page.getByRole('dialog').filter({ visible: true });
const tab = (name) => async (page) => {
    await page.getByRole('tab', { name }).click();
    await page.getByRole('tab', { name, selected: true }).waitFor();
};
const section = (heading) => (page) => page.locator('[data-slot="card"]').filter({ has: page.getByRole('heading', { name: heading }) });

// file: written to docs/images/<file>.png. path: the playground page. target: the element (or a
// list of elements, cropped to their union) the shot frames, plus padding; everything else on the
// page is made invisible. width pins the
// target so text keeps near its real size in the docs column. steps: interactions that reach the
// state. hide removes parts inside the target that the documented snippet does not declare,
// such as a playground field's helper text.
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
        target: (page) => ['Rendered by @oriel/vue3', 'Gray', 'Danger', 'Success', 'Warning', 'Info']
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
        target: field('Your brand colour'),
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
    const only = process.argv[2] ?? '';
    const selected = shots.filter((shot) => shot.file.startsWith(only));
    const database = join(playground, 'database/database.sqlite');
    const before = sha256(database);
    const scratch = mkdtempSync(join(tmpdir(), 'oriel-shots-'));
    const copy = join(scratch, 'database.sqlite');

    copyFileSync(database, copy);

    // --no-reload keeps DB_DATABASE: the reloading server rebuilds the environment from .env.
    const server = spawn(php, ['artisan', 'serve', '--no-reload', '--host=127.0.0.1', `--port=${port}`], {
        cwd: playground,
        env: { ...process.env, DB_DATABASE: copy, APP_URL: base },
        stdio: ['ignore', 'ignore', 'inherit'],
    });

    const { chromium } = createRequire(join(playground, 'package.json'))('playwright');
    let browser;

    try {
        await waitForServer(server);

        browser = await chromium.launch();

        const context = await browser.newContext({
            viewport: { width: 1280, height: 900 },
            deviceScaleFactor: 2,
            colorScheme: 'light',
            reducedMotion: 'reduce',
        });

        await context.clock.setFixedTime(frozenTime);
        await context.addCookies([{ name: 'appearance', value: 'light', url: base }]);
        await context.addInitScript(() => localStorage.setItem('appearance', 'light'));

        for (const shot of selected) {
            const page = await context.newPage();

            await page.goto(base + shot.path, { waitUntil: 'networkidle' });
            await page.addStyleTag({
                content: '*, *::before, *::after { animation-duration: 0s !important; transition-duration: 0s !important; caret-color: transparent !important; }',
            });

            // Targets are pinned and the first scrolled into place before the steps run, so a popover a
            // step opens is positioned against where its anchor finally sits.
            const targets = [shot.target(page)].flat().map((target) => target.first());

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

            for (const target of targets) {
                await target.evaluate((element, hide) => {
                    element.setAttribute('data-docs-shot', '');

                    for (const part of hide ? element.querySelectorAll(hide) : []) {
                        part.style.display = 'none';
                    }
                }, shot.hide ?? null);
            }

            await page.addStyleTag({
                content: 'body * { visibility: hidden !important; } [data-docs-shot], [data-docs-shot] * { visibility: visible !important; }',
            });
            await page.evaluate(() => document.fonts.ready);
            await page.waitForLoadState('networkidle');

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
                throw new Error(`${shot.file}: a target is not visible on ${shot.path}`);
            }

            const left = Math.min(...boxes.map((b) => b.x));
            const top = Math.min(...boxes.map((b) => b.y));
            const box = {
                x: left,
                y: top,
                width: Math.max(...boxes.map((b) => b.x + b.width)) - left,
                height: Math.max(...boxes.map((b) => b.y + b.height)) - top,
            };

            const output = join(docs, 'images', `${shot.file}.png`);

            mkdirSync(dirname(output), { recursive: true });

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

            console.log(`${shot.file}.png  ${sha256(output).slice(0, 12)}`);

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
