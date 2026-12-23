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

## Not verified

No real `boost:install` has been run against either package, since installing Boost was not approved. That the installer lists both packages and copies both skills rests on the source above.

## Consequences

An API change that a skill names fails a test. A new area of the library needs a line in a skill by hand, and nothing enforces that.
