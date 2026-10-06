# The 1.0 tag gate

A checklist the maintainer walks, in order. Sessions never push and never tag. Each line names the command or the UI step, and the evidence that proves it. Lines marked MEASURED were filled by a session on 2026-10-06 from the repositories as they stood; lines marked BLANK are for the maintainer. Repository slugs: `orielphp/oriel` (core), `orielphp/vue3` (the renderer, the directory `oriel-vue3`) and `orielphp/playground` (the directory `oriel-playground`). All three are private today.

## State measured before the gate

| Repository | Local head before this file | Ahead of origin/main | origin/main | Last CI on origin |
| --- | --- | --- | --- | --- |
| core | `d1c23d1` | 105 | `800e987` | `run-tests`, `phpstan` and `Fix PHP code style issues` green at `800e987` (run 36961915029 for tests) |
| renderer | `0232909` | 75 | `b91f7c9` | `ci` green at `b91f7c9` (push run 36961933131) |
| playground | `2991907` | 208 | `2beffac` | `tests` RED at `2beffac` (browser step, renderer skew) and at `f972536` and `4240757` (feature tests, core skew); `linter` green at `4240757` |

Nothing above the origin heads has run in CI. The counts and heads move if any commit lands after this file; re-measure with `git rev-list --count origin/main..HEAD` and `git rev-parse --short HEAD` in each repository.

Open Dependabot pull requests, measured with `gh pr list` in each repository: core has one (`#3`, `openspout/openspout` `^4.23` to `^5.12`), and its `run-tests` is failing on both the push and the pull request run (run 37285694042), so it is not on the merge list below and needs its own look. Renderer: `#8` (`brace-expansion` 2.1.4 to 2.1.7), `#6` (`@vitest/mocker` and `vitest`), `#4` (`postcss` 8.5.19 to 8.5.28). Playground: `#8` (`league/flysystem` 3.35.2 to 3.36.0), `#7` (`laravel/framework` 13.19.0 to 13.30.0), `#4` (`guzzlehttp/guzzle` 7.15.1 to 7.15.3), `#3` (`actions/checkout` 7.0.0 to 7.0.1).

## The checklist

1. **Push the three repositories in order, within one CI cycle.** Run `git push origin main` in `oriel`, then in `oriel-vue3`, then in `oriel-playground`, one straight after the other, because each repository's CI checks out the siblings' `main` and a late push reads the old one (the playground's red runs are exactly this skew). Evidence: the three push SHAs, each equal to the local head recorded above after the last commit.
   - core pushed, SHA: BLANK
   - renderer pushed, SHA: BLANK
   - playground pushed, SHA: BLANK

2. **All three CI runs green at the new heads, and the playground TESTS run read, not the Dependabot rows.** Run `gh run list --limit 6` in each repository and open the `run-tests`, `phpstan`, `ci` and `tests` runs for the pushed SHAs. Dependabot Updates rows are green regardless and prove nothing. Evidence: one run URL per repository.
   - core run URL (`run-tests`, `phpstan`, code style): BLANK
   - renderer run URL (`ci`): BLANK
   - playground `tests` run URL, including the browser step: BLANK

3. **Merge the Dependabot pull requests, then re-run CI.** Renderer `#8`, `#6`, `#4` and playground `#8`, `#7`, `#4`, `#3`. In the GitHub UI use Rebase and merge (or `gh pr merge <n> --rebase`) one at a time and let CI finish between them; a Dependabot run cannot read the cross repository checkout token unless the token also sits in the Dependabot secrets store, so if a run dies with `fatal: repository 'https://github.com/orielphp/oriel/' not found`, add the same `ORIEL_CHECKOUT_TOKEN` under Settings, Secrets and variables, Dependabot, and comment `@dependabot rebase`. `#7` moves Laravel from 13.19 to 13.30 and `#6` moves vitest, so read their runs rather than assuming. After the last merge, re-run CI on each `main`. Evidence: the seven merge commit SHAs and a green run URL per repository after them.
   - renderer merges and the green run URL: BLANK
   - playground merges and the green run URL: BLANK

4. **The branch ruleset.** Settings, Rules, Rulesets, New branch ruleset on each repository, targeting `main`, requiring a pull request and the CI checks named above. Measured: `gh api repos/orielphp/oriel/rulesets` answers 403 ("Upgrade to GitHub Pro or make this repository public to enable this feature"), so a ruleset cannot be created while the repositories are private on this plan. Either make them public first or upgrade the plan. Evidence: the ruleset's page URL for each repository.
   - core: BLANK
   - renderer: BLANK
   - playground: BLANK

5. **Renderer version and the npm scope.** `@oriel/vue3` reads version `0.0.0` in `package.json` today (measured), and `npm view @oriel/vue3` answers E404, so the package does not exist yet. Set `"version": "1.0.0"`, commit it, and confirm the `@oriel` scope belongs to the account that will publish (`npm org ls oriel` or create the org on npmjs.com, then `npm whoami` must answer). The package metadata (repository, homepage, keywords) is already in `package.json`. Evidence: the commit SHA of the version bump and the `npm whoami` answer.
   - version bump commit: BLANK
   - scope owner: BLANK

6. **Packagist for `oriel/oriel`.** Submit `https://github.com/orielphp/oriel` at packagist.org/packages/submit (a private repository needs Packagist's private package route, so decide visibility first, see line 4). `composer.json` carries no `version` key by design, so Packagist reads the tag. Evidence: the package page URL.
   - package page: BLANK

7. **Tag `v1.0.0` on all three, in the same order as the push, and create a GitHub release for each.** From each repository on the pushed head: `git tag -s v1.0.0 -m "Oriel 1.0.0"` then `git push origin v1.0.0`, core, then renderer, then playground. The changelog workflow in the core repository runs on a published GitHub release (`on: release: types: [released]`), not on a bare tag, so also run `gh release create v1.0.0 --repo orielphp/oriel --title v1.0.0 --notes-file docs/releases/1.0.md`. Evidence: the three tag SHAs (`git rev-parse v1.0.0`) and the release URL.
   - core tag SHA and release URL: BLANK
   - renderer tag SHA: BLANK
   - playground tag SHA: BLANK

8. **The release date and the changelog.** `docs/releases/1.0.md` reads "Release date: to be set at tagging" today (measured). Replace it with the date, commit, and push before or with the release in line 7. Then confirm the `Update Changelog` workflow ran green on the release and that `CHANGELOG.md` on `main` gained the 1.0.0 section (`gh run list --workflow "Update Changelog"`). Evidence: the workflow run URL and the `CHANGELOG.md` commit SHA.
   - date commit SHA: BLANK
   - changelog workflow run URL: BLANK
