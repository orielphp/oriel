# ADR-0183: Agent skills for Laravel Boost

Date: 2026-12-23
Status: accepted and built 2026-12-23.

## Context

Filament v5 ships a skill that Laravel Boost installs into an application, and an AI-assisted development page. A coding agent working in an Oriel application otherwise writes Filament from habit: a `Panel`, a `make:` command, a Blade view, a `$livewire` closure.

## Facts verified

Boost 2.11.2 and laravel/roster 1.1.1 source, read on 2026-12-23.

1. `ThirdPartyPackage` reads `resources/boost/skills` and `resources/boost/guidelines` from every direct Composer and npm dependency that is not a Laravel or Inertia package. Transitive dependencies are excluded.
2. An npm package is read at `node_modules/<name>` under the application root.
3. `SkillComposer` takes each directory holding a `SKILL.md` or `SKILL.blade.php`. Frontmatter without both `name` and `description` skips the skill.
4. `SkillWriter::isValidSkillName()` refuses a name holding `..`, a slash, a backslash or a null byte, or made of dots and whitespace alone. It does not compare the name with the directory. The skill installs under its frontmatter name, so Oriel keeps the two equal.
5. The writer copies every file of the directory with no size or type limit, rewrites heading spacing in `.md` files and renders `.blade.php` files.
6. `boost:install` asks which third party packages to include. `boost:update` offers newly found ones when run interactively. An application's `.ai/skills/<name>` replaces a package's skill of that name.

## Decision

Each package ships one skill: `oriel-development` in `oriel/oriel` and `oriel-vue3-development` in `@orielphp/vue3`. Each is a short `SKILL.md` with reference files beside it, self contained, because `/docs` is not in the Composer archive. They link to the documentation site.

Neither package ships a guideline. A guideline is loaded into every session of every application, and the skill descriptions already name the tasks that load them.

## What the tests prove

The frontmatter, the reference files, the Oriel classes and members named in PHP, the exports, entry points, tokens and `data-slot` hooks named for Vue, the documentation pages linked and the contents of the npm tarball. PHP examples are parsed, not run. Plain prose claims are not checked.

## Not verified at the time of the decision

No real `boost:install` has been run against either package, since installing Boost was not approved. That the installer lists both packages and copies both skills rests on the source above.

## Consequences

An API change that a skill names fails a test. A new area of the library needs a line in a skill by hand, and nothing enforces that.

## Amendment 1 (2026-12-23): the install is proven

Laravel Boost 2.11.2 (with laravel/roster 1.1.1 and laravel/mcp 1.4.0) was installed in the playground as a development dependency, with the maintainer's approval. The playground requires `oriel/oriel` through a symlinked Composer path repository and `@orielphp/vue3` through `file:`. This supersedes "Not verified" above.

Observed:

1. The installer offered exactly `oriel/oriel (skills)` and `@orielphp/vue3 (skills)`, with neither preselected.
2. With only Agent Skills and Claude Code selected, both skills arrived in `.claude/skills/<name>` as real copies, beside Boost's own. All 15 files were byte identical to their sources, so Boost's Markdown formatting changed nothing, and every reference link resolved. Nothing was written to `.ai/skills`, which is for an application's own skills.
3. `boost:update` picked up a changed reference file.
4. `boost:install --skills` on an application with no `boost.json` stores no `agents`, and `boost:update` then fails with "Please set up Boost with [php artisan boost:install] first". The documentation says to run the command without flags.
5. Boost boots when the environment is `local` or debug is on, never under `testing`, and then adds a script to the pages of the `web` middleware group. The screenshot tool sets `BOOST_BROWSER_LOGS_WATCHER=false` for the server it starts.

The playground keeps the proof: a feature test asks Boost's discovery classes for both skills.

Still not verified: agents other than Claude Code, an install from a registry package rather than a local checkout, and whether an agent writes better code with the skills.

## Amendment 2 (2026-12-24): installing without Boost

Not every application uses Laravel Boost. The documentation now gives two more routes: the `skills` CLI from vercel-labs (`npx skills add <owner/repo>`) and a plain copy of `resources/boost/skills` out of the installed Composer and npm packages. The skills stay where they are, and each repository's root `skills.sh.json` names that folder for the CLI.

Observed with `skills` 1.12.2, given each local checkout as the source, with `--agent claude-code --skill '*' --copy -y`:

1. It found one skill per repository and installed it to `.claude/skills/<name>`, byte identical to its source with every reference file.
2. It wrote `skills-lock.json` in the project.

Still not verified: `owner/repo` sources and `skills update`, since the repositories are not public yet, and agents other than Claude Code. The manual copy takes the installed version, while the CLI takes the repository's default branch.

