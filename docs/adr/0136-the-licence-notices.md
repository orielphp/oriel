# ADR-0136: The licence notices

Status: accepted. Closes the item ADR-0125 filed as OWED S.

## Context

ADR-0125's release checklist recorded that no NOTICE or third party file existed. Bundled shadcn-vue source needs its MIT notice, `styles/oriel.css` restates noUiSlider's CSS and needs its copyright line, and `styles/tokens.css` imports `tw-animate-css` and `shadcn-vue/tailwind.css`, which the renderer did not declare, so a host without them failed to resolve the stylesheet.

## Decisions

**D1. A NOTICES file per repository that ships third party material.** `oriel-vue3/NOTICES.md` (listed in the package `files`, so it ships) has a table of name, version, licence and source for the 11 runtime dependencies and the 20 peers (the Tiptap family, the rule 2 exceptions `easymde`, `chart.js`, `nouislider`, `vue-currency-input` and `cropperjs` beside Tiptap (six in all), and the two packages below), the full shadcn-vue MIT text covering the CLI vendored components and the reka-nova CSS in `styles/oriel.css`, and noUiSlider's text and copyright line. `oriel-playground/NOTICES.md` lists the 32 npm dependencies, the vendored components and a line saying the playground is a demo application and is not published. Versions and licences were read from the installed packages, not from memory.

**D2. The stylesheet's imports are declared.** `shadcn-vue` and `tw-animate-css` are optional peer dependencies of the renderer (only a host that imports `@orielphp/vue3/tokens.css` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) needs them) and dev dependencies, and the header of `styles/tokens.css` names them. They are peers and not dependencies because `shadcn-vue` is a CLI with a large tree (the renderer lock gained 317 packages from the dev install alone) that no host should receive by default. The playground's `tw-animate-css` range moved to `^1.4.0`, which its lock already resolved.

**D3. A guard in each repository.** `tests/notices.test.ts` (renderer, vitest) fails when a key of `dependencies` or `peerDependencies` has no table row in `NOTICES.md`, or the shadcn-vue and noUiSlider copyright lines or the `files` entry are missing. `tests/Unit/NoticesTest.php` (playground, Pest) does the same for `dependencies`. Both were red first (no file) and each was mutated by the session: removing the `reka-ui` row fails one test in the renderer and one data set in the playground, and restoring it passes. The guards check presence by name only. They do not check that a version or licence in the file is current.

## Not done, and why

The playground has no README and no LICENSE file, so there is nothing to point at and no licence text was invented. The shadcn-vue copyright line (2023, unovue) was read from the installed package because the GitHub contents call returned 404, and was not cross checked upstream. The vendored components and the reka-nova CSS were not compared line by line with shadcn-vue. No font ships with the playground (`app.css` names Instrument Sans in a stack only), so no font licence is claimed.
