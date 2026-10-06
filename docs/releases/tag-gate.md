# The 1.0 tag gate

A checklist the maintainer walks, in order. Sessions never push without the one time phrase "Authorize this session to push" in the brief, and never tag. Each line names the command or the UI step, and the evidence that proves it. Lines marked MEASURED were filled by a session on 2026-10-06 from the repositories as they stood; lines marked BLANK are for the maintainer. Repository slugs: `orielphp/oriel` (core), `orielphp/vue3` (the renderer, the directory `oriel-vue3`) and `orielphp/playground` (the directory `oriel-playground`). All three are private today.

## State measured before the gate

| Repository | Local head when written | Ahead of origin/main | origin/main | Last CI on origin |
| --- | --- | --- | --- | --- |
| core | the head before this file's own commit is `c0072c6` | 111 once this correction is committed (110 at `3838d66`) | `800e987` | `run-tests`, `phpstan` and `Fix PHP code style issues` green at `800e987` (run 36961915029 for tests) |
| renderer | `2b6c4cf` | 76 | `b91f7c9` | `ci` green at `b91f7c9` (push run 36961933131) |
| playground | `9066dcc` | 210 | `2beffac` | `tests` RED at `2beffac` (browser step, renderer skew) and at `f972536` and `4240757` (feature tests, core skew); `linter` green at `4240757` |

Nothing above the origin heads has run in CI. The start suites were run locally on 2026-10-06 before this file was last edited: core 6202 passed (`php8.5 vendor/bin/pest -p`), renderer 2689 passed and 1 skipped (`npm test`), playground 800 passed (`php8.5 -d memory_limit=1G artisan test --exclude-testsuite=Browser`). Core reads 6194 passed after the nested manager import change (nine matrix rows removed, one test added). The counts and heads move if any commit lands after this file; re-measure with `git rev-list --count origin/main..HEAD` and `git rev-parse --short HEAD` in each repository.

Open Dependabot pull requests, measured with `gh pr list` and `gh pr checks` on 2026-10-06 against the old origin heads. Every row below is STALE until the three `main` branches carry the new heads, because each ran against a base that predates the gate, so none of these checks says anything about the merge. Re-read each after `@dependabot rebase`.

| Repository | PR | Bump | Check state measured | What it needs |
| --- | --- | --- | --- | --- |
| core | `#3` | `openspout/openspout` `^4.23` to `^5.12` | `run-tests` failing on all three matrix legs (run 37285694042): the branch still carries the old code, which does not run on openspout 5 | CLOSE it. The commit `8d17aa2` already moves `composer.json` to `^5.0` and ports `Exporter`, so after the push the pull request would conflict, not merge |
| renderer | `#8` | `brace-expansion` 2.1.4 to 2.1.7 | `build` green (run 36962126121) | rebase and merge |
| renderer | `#6` | `@vitest/mocker` and `vitest` | `build` green (run 36962137798) | rebase, read the run, merge |
| renderer | `#4` | `postcss` 8.5.19 to 8.5.28 | `build` green (run 34076438205, from before the gate existed) | rebase, read the run, merge |
| playground | `#8` | `league/flysystem` 3.35.2 to 3.36.0 | `ci` red (run 37222736642): `OrielProjectTasksTest` 500 instead of 200, the core skew the push removes | `@dependabot rebase` after the push |
| playground | `#7` | `laravel/framework` 13.19.0 to 13.30.0 | `ci` died at checkout with `fatal: repository 'https://github.com/orielphp/playground/' not found` (run 36675044352, 2026-09-30) | `@dependabot rebase`, so it meets the gate; a normal commit on its branch only if the rebased run dies the same way |
| playground | `#4` | `guzzlehttp/guzzle` 7.15.1 to 7.15.3 | `ci` died at checkout with `fatal: repository 'https://github.com/orielphp/oriel/' not found` (run 31318859289, 2026-08-09), the Dependabot context jam | `@dependabot rebase`; a normal commit on its branch only if the rebased run dies the same way |
| playground | `#3` | `actions/checkout` 7.0.0 to 7.0.1 | `ci` red after 20 minutes (run 35592412657) on a test, from the same skew | `@dependabot rebase` after the push |

The merge order, once all three `main` branches are green at the new heads: close core `#3` first. Renderer next, smallest risk first: `#8`, `#4`, then `#6` (it moves the test runner). Playground after the renderer, because its CI builds the renderer's `main`: `#3` (workflow only), `#4`, `#8`, then `#7` last (it moves Laravel by eleven minor versions). One at a time, with CI finished and green between merges. The playground's own `main` must be green before any of these, since a red `main` hides what a bump broke.

## The checklist

Decide visibility before step 1: line 4 and line 7 depend on whether the repositories are public at the tag, and a public repository changes how the sibling checkout token behaves (the checkout falls back to `github.token` where the secret is absent). Record the decision here: BLANK.

1. **Push the three repositories in order, within one CI cycle.** Run `git push origin main` in `oriel`, then in `oriel-vue3`, then in `oriel-playground`, one straight after the other, because each repository's CI checks out the siblings' `main` and a late push reads the old one (the playground's red runs are exactly this skew). Evidence: the three push SHAs, each equal to the local head after the last commit (`git rev-parse HEAD`).
   - core pushed, SHA: BLANK
   - renderer pushed, SHA: BLANK
   - playground pushed, SHA: BLANK

2. **All three CI runs green at the new heads, and the playground TESTS run read, not the Dependabot rows.** Run `gh run list --limit 6` in each repository and open the `run-tests` (all three matrix legs), `phpstan`, `ci` and `tests` runs for the pushed SHAs. Dependabot Updates rows are green regardless and prove nothing. The core `run-tests` workflow only fires on commits that touch `**.php`, `composer.json`, `composer.lock`, `phpunit.xml.dist` or the workflow file, so a head that is docs only has no `run-tests` run of its own: the evidence is then the newest run for a commit that did touch those paths, with no later commit touching them (or start one with `gh workflow run`). The renderer `ci` and playground `tests` workflows run on every push to `main`. Evidence: one run URL per repository.
   - core run URL (`run-tests`, `phpstan`, code style): BLANK
   - renderer run URL (`ci`): BLANK
   - playground `tests` run URL, including the browser step: BLANK

3. **Close core `#3`, then merge the Dependabot pull requests in the order above, then re-run CI.** Close core `#3` with `gh pr close 3 --repo orielphp/oriel --comment "Superseded: openspout 5 is already on main (8d17aa2)."`. Then renderer `#8`, `#4`, `#6` and playground `#3`, `#4`, `#8`, `#7`. In the GitHub UI use Rebase and merge (or `gh pr merge <n> --rebase`) one at a time and let CI finish between them. After each renderer merge, wait for a playground `tests` run that began after it, because that run builds the renderer's `main`. A Dependabot run cannot read the cross repository checkout token unless the token also sits in the Dependabot secrets store, so if a run dies with `fatal: repository 'https://github.com/orielphp/oriel/' not found`, add the same `ORIEL_CHECKOUT_TOKEN` under Settings, Secrets and variables, Dependabot, and comment `@dependabot rebase`. `#7` moves Laravel from 13.19 to 13.30 and `#6` moves vitest, so read their runs rather than assuming. After the last merge in each repository, run `npm install` in `oriel-playground` and commit its `package-lock.json` if it changed, then check the version in all three places: `jq -r .version oriel-vue3/package.json` and `jq -r '.packages[""].version' oriel-vue3/package-lock.json` and `jq -r '.packages["../oriel-vue3"].version' oriel-playground/package-lock.json` must each answer `1.0.0`. Merges stop here: after the final green run, nothing merges into any `main` until the tags exist. Evidence: the closed state of core `#3`, the seven merge commit SHAs and a green run URL per repository after them.
   - renderer merges and the green run URL: BLANK
   - playground merges and the green run URL: BLANK

4. **The branch ruleset.** Settings, Rules, Rulesets, New branch ruleset on each repository, targeting `main`, requiring a pull request and the CI checks named above. Measured: `gh api repos/orielphp/oriel/rulesets` answers 403 ("Upgrade to GitHub Pro or make this repository public to enable this feature"), so a ruleset cannot be created while the repositories are private on this plan. Private repositories cannot carry rulesets on this plan: make the repositories public at the tag, or strike this line (the maintainer's call). If a ruleset is created on core, give the GitHub Actions app a bypass, because `update-changelog.yml` pushes its commit straight to `main` and a pull request requirement would break it. Evidence: the ruleset's page URL for each repository, or the struck line.
   - core: BLANK
   - renderer: BLANK
   - playground: BLANK

5. **The release date, committed and verified before any tag.** `docs/releases/1.0.md` reads "Release date: to be set at tagging" (measured). Replace it with the date, commit, push, and repeat steps 1 and 2 for that head, so the tag lands on a commit whose notes carry the date and whose CI is green. Evidence: the date commit SHA and its run URL.
   - date commit SHA: BLANK

6. **Renderer version and the npm scope.** `@oriel/vue3` reads version `1.0.0` in `package.json` and in both lockfiles (renderer `2b6c4cf`, playground `9066dcc`, committed by a session). `npm view @oriel/vue3` answers E404 (measured 2026-10-06) and will keep answering it until the package is published, so the playground consumes the renderer through `file:../oriel-vue3`, never from the registry. Confirm the `@oriel` scope belongs to the account that will publish (`npm org ls oriel` or create the org on npmjs.com, then `npm whoami` must answer). The package metadata (repository, homepage, keywords) is already in `package.json`. Publish only from the commit that carries the tag, so do it after step 8 has tagged the renderer: from `oriel-vue3` at that commit run `npm run build`, then `npm pack --dry-run` to read the file list, then `npm publish --access public` (a scoped package defaults to restricted; the account's two factor prompt asks for a one time password). Evidence: the `npm whoami` answer and `npm view @oriel/vue3 version` answering `1.0.0` after the publish.
   - version bump commit: `2b6c4cf` (measured, unpushed)
   - scope owner: BLANK
   - published, `npm view` answer: BLANK

7. **Packagist for `oriel/oriel`.** Submit `https://github.com/orielphp/oriel` at packagist.org/packages/submit (a private repository needs Packagist's private package route, so decide visibility first, see the decision above step 1). `composer.json` carries no `version` key by design (measured: the file has only `name`), and Composer's schema says to omit it for a VCS package because a hardcoded version conflicts with the tag names, so Packagist reads the tag. Evidence: the package page URL.
   - package page: BLANK

8. **Tag `v1.0.0` on all three, in the same order as the push, then create one GitHub release on core.** In each repository, immediately before tagging, prove the head is pushed and green: `git fetch origin`, `git status -sb` shows no `ahead`, `git rev-parse HEAD` equals `git rev-parse origin/main`, and `gh run list --commit $(git rev-parse HEAD) --json name,conclusion` shows success for every workflow named in step 2 (core's `run-tests` per the path rule there). The playground tag must follow a playground `tests` run that began after the last core or renderer merge. Then `git tag -s v1.0.0 -m "Oriel 1.0.0"`, verify it with `git tag -v v1.0.0` (this needs `gpg.ssh.allowedSignersFile` configured, which it is not on the machine the sessions use), and `git push origin v1.0.0`, core, then renderer, then playground. Only the core repository gets a release; the renderer and playground carry the tag alone. The changelog workflow runs on a published GitHub release (`on: release: types: [released]`), not on a bare tag, and not on a draft or a prerelease, so the release is created after the core tag has been pushed, as a normal release, with the notes file from the tagged commit as its body: `git diff --quiet origin/main -- docs/releases/1.0.md && gh release create v1.0.0 --repo orielphp/oriel --verify-tag --title v1.0.0 --notes-file docs/releases/1.0.md`. Read the file once for the date before running it. Evidence: the three tag SHAs (`git rev-parse v1.0.0`) and the release URL.
   - core tag SHA and release URL: BLANK
   - renderer tag SHA: BLANK
   - playground tag SHA: BLANK

9. **The changelog.** The `Update Changelog` workflow takes the version from the release name (`v1.0.0`, with the `v`) and pushes its commit to `main` after the tag, so `main` is one commit past the tag by design. Confirm it ran green on the release and that `CHANGELOG.md` on `main` gained the 1.0.0 section (`gh run list --workflow "Update Changelog"`). Evidence: the workflow run URL and the `CHANGELOG.md` commit SHA.
   - changelog workflow run URL: BLANK
   - changelog commit SHA: BLANK
