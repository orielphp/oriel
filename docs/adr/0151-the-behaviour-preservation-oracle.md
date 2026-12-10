# ADR-0151: The behaviour-preservation oracle

Date: 2026-10-29
Status: accepted 2026-10-29. The oracle is the one the session brief set; its tools were built and proven red first the same day. Process only: no capability, no wire change.

## Context

Three passes are planned over all three repositories: a comment trim, a modernisation of core to its PHP 8.5 and Laravel 12 floor, and a readability refactor (ADR-0152 is the checkpoint that orders them). Each must leave behaviour exactly as it was, and each will touch hundreds of files, so "the suites are green" is necessary but not enough. A suite reads behaviour through the assertions someone wrote; a comment-only commit should be provable without trusting that anyone wrote the right ones.

The 2026-09-25 trim had token-level checkers for this. They lived in a scratchpad and no longer exist, and they had two blind spots: script inside a PHP heredoc was a string to them, so a comment there read as a code change, and they did not read `.vue` files at all. Docs also cite source by `path:line`, and nothing kept those citations true when lines moved: on 2026-10-29, 63 of the 309 citations rooted at this repository named a file it does not track or a line past the file's end.

## Decision

### D1. A comment-only commit is proven, not assumed

A commit (or a range) that claims to change comments only passes all of these:

- `php8.5 dev/code-unchanged.php <range>` exits 0.
- Core `pest -p` and `pest --ci` are green with the same test and assertion counts as before, and `tests/ProtocolReservedNamesTest.php` is among them, since it scans raw `src` text, comments included. The counts are read from the `Tests:` line of each run; `pest -p --no-progress` prints none, so the parallel count comes from a run without that flag.
- PHPStan (level 9, zero baseline) and `pint --test` are green in core and the playground.
- Renderer `vitest`, `vue-tsc` and `eslint` are green, as are the playground's feature suite, `vue-tsc`, `eslint` and `prettier --check`.
- The wire fixtures are byte-identical: `git diff <base> HEAD --stat -- fixtures protocol` is empty.
- After a fresh `npm run build` in the renderer, `md5 dist/*.js` equals the base build's. The bundle carries no comments, so a comment edit in `src` cannot move it.
- `dev/remap-citations.php` has been run over the range, and the DocsGuard citation case is green.

### D2. A refactor commit carries the same oracle less two items

A refactor (modernisation or extract-method) changes code by definition, so `code-unchanged` and the dist md5 do not apply. Everything else in D1 does: the suites with unchanged counts, PHPStan, `pint --test`, eslint, `vue-tsc`, byte-identical fixtures, the citation remap and `ProtocolReservedNamesTest`. A refactor that changes rendered output is not a refactor and needs the playground browser suite, as any core change that reaches the renderer does.

### D3. The tools

`dev/code-unchanged.php [--repo=<dir>] <rev> | <from>..<to> | --worktree` reads every file the range changes:

- PHP compares as a token stream with comments and whitespace dropped. Docblock tags PHPStan reads stay in the stream: a typed tag keeps its name, its type with whitespace removed and its variable, and loses its description. The tags kept are `@param`, `@return`, `@var`, `@template*`, `@extends`, `@implements`, `@use`, `@mixin`, `@property*`, `@method`, `@throws`, `@deprecated`, `@internal`, `@final`, `@readonly`, `@immutable`, `@pure`, `@phpstan-*` and `@psalm-*`, in docblocks and in line comments alike (so `// @phpstan-ignore argument.type` is code, and its parenthesised reason is not).
- TypeScript, JavaScript and CSS compare with comments stripped by a scanner that keeps strings, template literals (with nested expressions) and regex literals whole, and keeps a line break where one was, since a line break is syntax in JavaScript. CSS has no line comments, so `url(http://…)` stays whole.
- A Vue file compares by section: script as TypeScript, style as CSS, the template with `<!-- -->` removed. A Blade view compares like a template with `{{-- --}}` removed.
- Markdown is skipped (docs change with a remap). An added or deleted code file is a difference. Any other changed file (YAML, JSON, neon) fails as unprovable.

It prints the first differing token with its old and new line, and says "review by hand" when the difference sits inside a multi-line string. Replayed over history, it passes the 2026-09-25 trims of core src (323 files), config and lang, core tests, the renderer's src (180 files) and tests, and the playground's own code, and stops on the two playground commits that edited script inside PHP strings.

`dev/remap-citations.php [--repo=<dir>] [--prefix=<prefix> [--docs=<dir>]] <rev> | <from>..<to>` reads the old-to-new line map of each changed file from `git diff -U0 -M` and rewrites every rooted citation in `docs/` and `CLAUDE.md` that names one: `path:12`, `path:12-30` and `path:12,15-18`, following renames. A citation whose line was deleted or rewritten, or whose file was deleted, is refused and listed; one refusal writes nothing. With `--repo=../oriel-vue3 --prefix=../oriel-vue3/` it remaps the renderer's citations in these docs. Run it once per range, after the commits and before any citation is edited by hand, or the hand edit moves twice. The range runs from the parent of the first commit since the last remap that moves cited lines, after any hand pins, and the command goes in the remap commit's body. The T1 trim's body records `6c60893a..HEAD` (183 citations); the proven replay is `php8.5 dev/remap-citations.php d399eb7c~1..f8b2eabc` after its nine hand pins to `@696f1e40` (182 citations), and replayed from `f580e85b` with those pins each range writes the docs of `c331b28e` byte for byte. The one-citation gap is in the count, not in a move: the tool counts every citation naming a file the range changed, whether its line moved or not, and `6c60893a..HEAD` also spans `e4d01a55`, which rewrote line 155 of ADR-0060, so ADR-0073's citation of that ADR's line 140 is counted and left where it was. Those two numbers are the tool's count before 2026-11-03, which counted every citation naming a changed file in each doc it rewrote. Since then "remapped N citations" counts only the citations whose text changed, and a second number, "(P processed)", counts every citation in `docs/` and `CLAUDE.md` that names a changed file, rewritten or not, except a pinned citation (left untouched) and a refused one. Replayed over session 4's range (`91025999~1..7aa89b18`, after its four pins to `@9b74bf61`), the tool now prints 18 remapped and 88 processed and writes the docs of `2ae8aa80` byte for byte; the old count printed 75 there.

The DocsGuard citation case fails on any rooted citation (`src/`, `tests/`, `dev/`, `bin/`, `config/`, `resources/`, `database/`, `docs/`, `fixtures/`, `protocol/`, `.github/`) that names an untracked file or a line past its end.

### D4. Three citation forms

- **Rooted**: `src/Page.php:843` names this repository at HEAD and is remapped and guarded.
- **Labelled**: a citation of another repository says which: `../oriel-vue3/`, `../oriel-playground/`, `packages/<package>/` or `filament/` for Filament, `pest-plugin-browser/`, `inertia-laravel/`. It is neither remapped nor guarded here. Of the 63 stale citations, 46 were this: other repositories' paths written as if rooted here.
- **Pinned**: `src/Schema/Components/Fields/Concerns/CanBeCollapsed.php:24@e82456dc` reads the file at that commit. It never moves, and the guard checks it in bounds there. The other 17 stale citations named core files since deleted or shortened, and are pinned to the commit their line was last written at.

The same rule now holds for commit tokens: the DocsGuard commit test keys each foreign token by its repository (`oriel-vue3`, `oriel-playground`, a playground pull request head, `filamentphp/filament`, `filamentphp/panels`, bundle fingerprints, and one unverified token), and a sibling's tokens must be ancestors of its `main` wherever the sibling is checked out beside core.

## Known holes

- **Raw CSS ships.** `styles/oriel.css` and `styles/tokens.css` are published as written (41 comment openings) and never pass through the bundle, so the dist md5 cannot see them. `code-unchanged` does read CSS, and renderer tests read `oriel.css` as text, so both run on any edit there.
- **The vendored `src/components/ui/**` tree** stays byte-identical. The trim does not enter it: its few comment lines and every edit marker registered in `tests/vendored-edits.test.ts` stay as they are.
- **`.d.ts` files and sourcemaps** carry comments by design (`sourcesContent`), which is why the md5 covers `dist/*.js` only.
- **Script inside a PHP string** (the playground's browser tests hand script to the page this way) keeps its comments as code to the tool. Such a diff is reviewed by hand: every changed line in the string must be a comment line.
- **Any sibling citation, labelled or not, bare or continuing, is not content-checked by DocsGuard.** The guard's citation pattern reads only paths rooted here, so a labelled `../oriel-vue3/` or `../oriel-playground/` citation, a bare sibling file name (`OrielTable.vue:333`) and a bare continuation (`:56`) can each name a line past the end of the sibling's file, or a line that no longer holds the thing it names, and stay green. Only a `--prefix` remap moves a labelled one; a bare one carries no prefix, so nothing moves it. On 2026-11-01, 16 of the 21 labelled playground citations, one bare continuation beside them and nine bare renderer citations at seven sites were found stale or loose this way, and were repaired or pinned by hand. On 2026-11-02 nine more stand-alone bare renderer citations were found stale, one per site: the four that read as current claims (the ADR index's lines 990 and 998, gap-to-one's line 246 and ADR-0099's line 99) were labelled and moved to the lines that hold what they name, and the five dated ones (ADR-0083's line 69, ADR-0103's line 93, the ADR index's lines 621 and 1002, ADR-0077's line 24) stay as records of their day.
- **A rooted citation is bounds-checked only.** The DocsGuard citation case (`tests/DocsGuardTest.php:215`) checks that the file is tracked and the line is inside it, not that the line holds what the sentence names, so a citation that already named the wrong line stays green and the remap carries it along. On 2026-11-02 four were found this way and repaired by hand on 2026-11-03: `docs/api-review.md`'s propUnless ground (`src/Schema/Component.php:1111@e72b52af`, a blank line, now `src/Schema/Component.php:1117`), its page title chop (`src/Page.php:1387@e72b52af`, `guardDeferredNode`, now `src/Page.php:1931`) and its D41 rescue (`src/Page.php:1230@e72b52af`, a payload read, now `src/Page.php:1767`), and `docs/gap-to-one.md`'s `subtreeComponents()` (`src/Schema/Component.php:885@e72b52af`, a docblock, now `src/Schema/Component.php:1084`).
- **Unrooted citations are not remapped.** 555 citations name a bare file (`Table.php:123`), 291 of them a basename unique among core's tracked files, and 689 continue a previous one (`:52`). Most cite Filament, and no tool can tell which core file a bare name means. A trim that moves lines in a file cited this way checks those citations by hand.
- **The sibling commit check runs locally only.** Core CI checks core out alone, so on CI the sibling tokens are listed, not resolved.
- **A tag-like word opening a wrapped prose line** (`@var` at the start of a docblock line) reads as a tag. That is a false difference, which errs safe.

## Consequences

Every trim commit names its `code-unchanged` line in its message, and the session report shows the D1 checks measured on both sides. A trim that cannot pass D1 is not a trim: it is split into the comment-only part and a refactor that goes through D2.
