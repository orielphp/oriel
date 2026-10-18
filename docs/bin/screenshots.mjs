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

const field = (label) => (page) => page.locator('[data-slot="field"]').filter({ has: page.locator('[data-slot="field-label"]', { hasText: label }) });
const listbox = (page) => page.getByRole('listbox').filter({ visible: true });
const section = (heading) => (page) => page.locator('[data-slot="card"]').filter({ has: page.getByRole('heading', { name: heading }) });

// file: written to docs/images/<file>.png. path: the playground page. target: the element (or a
// list of elements, cropped to their union) the shot frames, plus padding; everything else on the
// page is made invisible. width pins the
// target so text keeps near its real size in the docs column. steps: interactions that reach the
// state.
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

        await context.addCookies([{ name: 'appearance', value: 'light', url: base }]);
        await context.addInitScript(() => localStorage.setItem('appearance', 'light'));

        for (const shot of selected) {
            const page = await context.newPage();

            await page.goto(base + shot.path, { waitUntil: 'networkidle' });
            await page.addStyleTag({
                content: '*, *::before, *::after { animation-duration: 0s !important; transition-duration: 0s !important; caret-color: transparent !important; }',
            });

            // The first target anchors the shot: pinned and scrolled before the steps run, so a popover
            // a step opens is positioned against where the anchor finally sits.
            const targets = [shot.target(page)].flat().map((target) => target.first());

            await targets[0].evaluate((element, [width, offset]) => {
                if (width) {
                    element.style.width = `${width}px`;
                }

                element.scrollIntoView({ block: 'start' });
                window.scrollBy(0, -offset);
            }, [shot.width ?? null, padding * 2]);

            if (shot.steps) {
                await shot.steps(page);
            }

            for (const target of targets) {
                await target.evaluate((element) => element.setAttribute('data-docs-shot', ''));
            }

            await page.addStyleTag({
                content: 'body * { visibility: hidden !important; } [data-docs-shot], [data-docs-shot] * { visibility: visible !important; }',
            });
            await page.evaluate(() => document.fonts.ready);
            await page.waitForLoadState('networkidle');

            const boxes = await Promise.all(targets.map((target) => target.boundingBox()));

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

            await page.screenshot({
                path: output,
                animations: 'disabled',
                caret: 'hide',
                clip: {
                    x: Math.max(0, box.x - padding),
                    y: Math.max(0, box.y - padding),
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
