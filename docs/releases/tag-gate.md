# The 1.0 tag gate

A checklist the maintainer walks, in order. Sessions never push without the one time phrase "Authorize this session to push" in the brief, and never tag. Each line names the command or the UI step, and the evidence that proves it. Lines marked MEASURED were filled by a session on 2026-10-06 from the repositories as they stood; lines marked BLANK are for the maintainer. Repository slugs: `orielphp/oriel` (core), `orielphp/vue3` (the renderer, the directory `oriel-vue3`) and `orielphp/playground` (the directory `oriel-playground`). All three are private today.

## State measured at the pushed heads

The maintainer pushed all three repositories on 2026-10-06 at 10:16 UTC. Local `main` equals `origin/main` in each (measured with `git status -sb`: no `ahead`).

| Repository | Pushed head | First CI at the head |
| --- | --- | --- |
| core | `13e1272` | `PHPStan` green (run 37448716551), `Fix PHP code style issues` green (run 37448716276), `run-tests` RED (run 37448716278): `P8.5 - L12.* - prefer-stable` failed on `tests/NestedRelationManagerTest.php:674` "Expected response status code [419] but received 302", the other two legs (`prefer-lowest`, `L13.* prefer-stable`) cancelled by fail-fast, so Laravel 13 has not yet been read at this head |
| renderer | `2b6c4cf` | `ci` green (run 37448729953) |
| playground | `9066dcc` | `linter` green, `tests` run 37448769781: `tests` green (run 37448769781), Type analysis, Tests (feature and unit) and the Browser tests step all success, the browser step taking 29 minutes 33 seconds (the workflow sets no `timeout-minutes`) |

The core red was a test defect, not a product defect: the test rebound `PreventRequestForgery`, a Laravel 13 class, and Laravel 12's `web` group runs `ValidateCsrfToken`, so on 12 the rebinding was inert and the forged write succeeded. It is fixed in a commit after `13e1272` (ADR-0033's second amendment, ADR-0125 amendment 6), proven red on a Laravel 12.69.3 install and green on 12 and 13 locally, and NOT yet pushed. Until it is pushed and all three core legs are read green, the tag gate stays closed at step 2.

Local suites at the fixed core head: core 6194 passed on Laravel 13.34.0 and on Laravel 12.69.3 (`php8.5 vendor/bin/pest -p`).

Open Dependabot pull requests, re-derived with `gh pr list` and `gh pr view` on 2026-10-06 after the push. The old core `#3` and the renderer `#8` and `#6` are closed, and the playground `#8`, `#7`, `#6` and `#5` are closed.

| Repository | PR | Bump | State measured | Verdict |
| --- | --- | --- | --- | --- |
| renderer | `#10` | `postcss-selector-parser` 7.1.4 to 7.1.6 | mergeable, `build` green (run 37448896079) | merge after the gate is green and the tags exist (see the freeze line) |
| renderer | `#9` | `source-map-js` 1.2.1 to 1.2.2 | mergeable, `build` green (run 37448892040) | same as `#10` |
| renderer | `#4` | `postcss` 8.5.19 to 8.5.28 | conflicting; `package-lock.json` on `main` already resolves `postcss` 8.5.28 | CLOSE as superseded |
| playground | `#4` | `guzzlehttp/guzzle` 7.15.1 to 7.15.3 | conflicting, `ci` and `quality` red; `composer.lock` on `main` already resolves guzzle 8.2.0 | CLOSE as superseded |
| playground | `#3` | `actions/checkout` 7.0.0 to 7.0.1 (workflow pins only) | mergeable, `ci` red (run 35592412657, 2026-07-27, an old base), `quality` green | `@dependabot rebase`, read the new run, then merge |

The merge freeze stands: nothing merges anywhere until the three `main` branches are green at the fixed heads (step 2), then only the pull requests in step 3 merge, and after step 3's final green run nothing merges until the tags exist. Merging earlier moves the heads the gate has just proven.

## The checklist

Decide visibility before step 1: line 4 and line 7 depend on whether the repositories are public at the tag, and a public repository changes how the sibling checkout token behaves (the checkout falls back to `github.token` where the secret is absent). Record the decision here: BLANK.

1. **Push the three repositories in order, within one CI cycle.** Run `git push origin main` in `oriel`, then in `oriel-vue3`, then in `oriel-playground`, one straight after the other, because each repository's CI checks out the siblings' `main` and a late push reads the old one (the playground's red runs are exactly this skew). Evidence: the three push SHAs, each equal to the local head after the last commit (`git rev-parse HEAD`).
   - core pushed, SHA: `13e1272` (maintainer, 2026-10-06 10:16 UTC; the fix commit after it is still to push)
   - renderer pushed, SHA: `2b6c4cf` (maintainer, 2026-10-06 10:16 UTC)
   - playground pushed, SHA: `9066dcc` (maintainer, 2026-10-06 10:16 UTC)

2. **All three CI runs green at the new heads, and the playground TESTS run read, not the Dependabot rows.** Run `gh run list --limit 6` in each repository and open the `run-tests` (all three matrix legs), `phpstan`, `ci` and `tests` runs for the pushed SHAs. Dependabot Updates rows are green regardless and prove nothing. The core `run-tests` workflow only fires on commits that touch `**.php`, `composer.json`, `composer.lock`, `phpunit.xml.dist` or the workflow file, so a head that is docs only has no `run-tests` run of its own: the evidence is then the newest run for a commit that did touch those paths, with no later commit touching them (or start one with `gh workflow run`). The renderer `ci` and playground `tests` workflows run on every push to `main`. Evidence: one run URL per repository.
   - core run URL (`run-tests`, `phpstan`, code style): `phpstan` https://github.com/orielphp/oriel/actions/runs/37448716551 green, code style https://github.com/orielphp/oriel/actions/runs/37448716276 green, `run-tests` https://github.com/orielphp/oriel/actions/runs/37448716278 RED at `13e1272` (the Laravel 12 test defect), to re-read after the fix is pushed with all three legs completed
   - renderer run URL (`ci`): https://github.com/orielphp/vue3/actions/runs/37448729953 (green at `2b6c4cf`)
   - playground `tests` run URL, including the browser step: https://github.com/orielphp/playground/actions/runs/37448769781 (green at `9066dcc`)

3. **Close the superseded pull requests, then merge the rest in the order below, then re-run CI.** Core `#3` is already closed. Close renderer `#4` (postcss 8.5.28 is already in the lockfile) with `gh pr close 4 --repo orielphp/vue3 --comment "Superseded: postcss 8.5.28 is already on main."` and playground `#4` (guzzle 8.2.0 is already in the lockfile) with `gh pr close 4 --repo orielphp/playground --comment "Superseded: guzzle 8.2.0 is already on main."`. Then merge renderer `#10` and `#9`, then playground `#3` after `@dependabot rebase`. In the GitHub UI use Rebase and merge (or `gh pr merge <n> --rebase`) one at a time and let CI finish between them. After each renderer merge, wait for a playground `tests` run that began after it, because that run builds the renderer's `main`. A Dependabot run cannot read the cross repository checkout token unless the token also sits in the Dependabot secrets store, so if a run dies with `fatal: repository 'https://github.com/orielphp/oriel/' not found`, add the same `ORIEL_CHECKOUT_TOKEN` under Settings, Secrets and variables, Dependabot, and comment `@dependabot rebase`. After the last merge in each repository, run `npm install` in `oriel-playground` and commit its `package-lock.json` if it changed, then check the version in all three places: `jq -r .version oriel-vue3/package.json` and `jq -r '.packages[""].version' oriel-vue3/package-lock.json` and `jq -r '.packages["../oriel-vue3"].version' oriel-playground/package-lock.json` must each answer `1.0.0`. Merges stop here: after the final green run, nothing merges into any `main` until the tags exist. Evidence: the closed state of core `#3`, renderer `#4` and playground `#4`, the three merge commit SHAs and a green run URL per repository after them.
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
