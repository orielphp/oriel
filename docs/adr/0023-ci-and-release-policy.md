# ADR-0023: Continuous integration and release policy

Status: accepted

Date: 2026-07-18

## Context

The three repositories have carried working GitHub Actions for a while, but the policy around them lived only in each repo's CLAUDE.md and in session memory rather than in a record. Two questions kept recurring at the start of a session: whether an agent may push, and how the renderer and playground workflows read the core package's fixtures across a repository boundary. A third question, what a release actually entails, has been deferred every time because the project is not ready to cut one. This record captures the first two as policy and names the third as explicitly deferred, so a future session inherits the decision instead of re-deriving it. It is deliberately slim: it settles process, not a feature, and feature records resume at ADR-0024.

The behavior it describes is the behavior already in the workflows and the standing rules, verified against the live `.github/workflows` of all three repos on 2026-07-18. Nothing here changes CI; it writes down what CI already does and why.

## Decision

### D1: Sessions never push

An agent works directly on `main`, commits in logical units, and never pushes. This is standing rule 4 in every repo, promoted here to a record so its rationale is durable. The maintainer keeps a manual review window between a local commit and the remote: the maintainer pushes and reads the resulting CI runs. A session's completion bar is therefore a green local build, not a green remote run. A local green that fails CI is treated as a CI bug to fix, never as a gate to skip, so the local bar and the remote bar are kept identical by construction.

### D2: CI topology

The core package is self contained. `run-tests.yml` runs Pest across the declared support matrix (PHP 8.5 on Laravel 11, 12, and 13, plus a prefer lowest floor on Laravel 11), `phpstan.yml` runs Larastan at level 9 against a zero baseline, and `fix-php-code-style-issues.yml` applies Pint. It needs no cross repo checkout because it owns the protocol, the builders, and the fixtures outright.

The renderer and the playground recreate the ADR-0001 sibling layout on the runner. The renderer's `ci.yml` checks out `orielphp/oriel` beside itself and points `ORIEL_FIXTURES_DIR` at `oriel/fixtures` so the fixture rendering tests read the same spec they read locally. The playground's `lint.yml` and `tests.yml` check out both `orielphp/oriel` and `orielphp/vue3` as siblings so the committed composer path repository and the `file:../oriel-vue3` npm link resolve on CI exactly as they do locally, with no manifest edits and no `composer.local.json`. This is the fixtures seam: the shared spec is read across the repo boundary through a recreated sibling topology, never through a published package during development.

### D3: Cross repo checkout token (C1)

> Superseded, see the amendment of 2026-07-18 ("repositories re-privatized, the PAT path taken") below. The decision text here elected public repositories; the repositories are private again and the `ORIEL_CHECKOUT_TOKEN` PAT is provisioned and in use. This pointer is added so the current posture is reachable from the decision, rather than only from the amendment that supersedes it. The decision text itself is dated history and stays as written.

The sibling checkouts need read access to the other repositories. The default `GITHUB_TOKEN` is scoped to its own repository and cannot read a different private one, so while the siblings were private the consuming workflows could not pass. Two ways forward were weighed: provision a fine grained read only PAT as `secrets.ORIEL_CHECKOUT_TOKEN` in the renderer and playground, or make the two source repositories public. The maintainer elected public (2026-07-18), so the default token now reads the siblings and no secret is required.

The workflows keep the `token: ${{ secrets.ORIEL_CHECKOUT_TOKEN || github.token }}` form on every cross repo checkout even though the PAT is unused today. The fallback is inert while the repos are public, and it means a future re-privatization only needs the secret set in repository settings, with no workflow edit. If the repositories return to private before release, provisioning the PAT is the recorded path back.

### D4: Release semantics deferred

What a release entails is not yet decided and is not decided here. The versioning scheme, the changelog automation already wired on the core repo (`update-changelog.yml` on a published release), the publish targets (Packagist for the two PHP packages, npm for the renderer, under the `@oriel` or `@orielphp` scope per ADR-0001), and the publish faithful `dist` consumer contract the renderer already follows all wait on a release record. The project is not releasing yet: the maintainer wants more feature surface and real documentation first. This record only pins that the deferral is intentional and names the surfaces a release record will have to settle.

2026-07-24: the maintainer elects continued private development toward parity; release semantics remain deferred until explicitly reopened.

### D5: Supply chain and repository hardening

Public repositories draw automated supply chain scanning, and the core repo failed four controls on 2026-07-18. This decision records the fixes as standing posture so a future session neither reintroduces the gaps nor rediscovers the rationale.

Every workflow `uses:` reference is pinned to a full length commit SHA with the version tag kept as a trailing comment. A mutable tag can be repointed at malicious code, as the `tj-actions/changed-files` compromise in 2025 demonstrated when every consumer on `@v1` instantly ran the attacker's payload; a SHA cannot be repointed. Pinning does not freeze versions because the Dependabot `github-actions` ecosystem already configured in `.github/dependabot.yml` bumps each pin weekly and preserves the tag comment.

Every workflow declares a top level `permissions` block, defaulting to `contents: read`. The three workflows that write to the repo (`fix-php-code-style-issues.yml` and `update-changelog.yml` commit, `dependabot-auto-merge.yml` merges) keep the read only default at the top and elevate to the minimum write scope at the job level only, so a compromised third party action starts with no write primitive rather than the full `write-all` an omitted block implies. A blunt external scanner counts any write grant as a failure whether it sits at the top level or the job level, so it continues to flag these three. The write in each is genuine and irreducible: committing a Pint style fix back to the pull request branch, committing the changelog on a published release, and merging a Dependabot pull request. The job level scoping is already the minimum that keeps the capability, so the residual finding is accepted as a documented exception rather than closed by deleting a needed workflow or laundering the write through a broad personal access token. If the project later provisions a scoped GitHub App, the commit and merge steps can move to an App token and the workflows can drop to `contents: read`, closing the finding without losing function; until then the exception stands here.

The default branch ruleset named `Main` targets `~DEFAULT_BRANCH`, which under the tag based release model of D4 is the release ref, and requires a pull request with at least one approving review, dismissal of stale approvals when new commits are pushed, approval of the most recent reviewable push, and code owner review. A root `.github/CODEOWNERS` names the maintainer so the code owner rule actually binds rather than passing vacuously. The `OrganizationAdmin` bypass (mode always) keeps the D1 direct to `main` maintainer workflow intact: the review gate constrains non admin contributors while the maintainer still commits directly, so a single compromised contributor account cannot land a patch unreviewed.

A root `SECURITY.md` funnels vulnerability reports to a private channel, GitHub private vulnerability reporting (already enabled on the repo) as the preferred path with maintainer email as a fallback, so a researcher never has to file a public issue with a working proof of concept to reach the maintainer.

## Consequences

The push policy, the CI topology, and the token verdict now have a single citable home, so a session can confirm the posture from a record rather than reconstructing it from three CLAUDE.md files and memory. Because the repositories are public, the previously documented cross repo blocker is resolved and the renderer and playground workflows can pass on GitHub without any secret. The retained `ORIEL_CHECKOUT_TOKEN` fallback keeps a re-privatization cheap. The supply chain hardening of D5 means an unpinned action reference or an omitted `permissions` block is now a regression a future session must not reintroduce, and the branch ruleset makes an unreviewed non admin merge impossible without weakening the record. Release remains a known gap with a named owner rather than an unbounded question.

## Correction (2026-08-18, found by the standing-instruction audit)

The support-matrix sentence in this record is stale. It says `run-tests.yml` runs
"PHP 8.5 on Laravel 11, 12, and 13, plus a prefer lowest floor on Laravel 11".
ADR-0016's M1 dropped out-of-support Laravel 11 and moved the prefer-lowest floor
onto Laravel 12, and the workflow was updated with it: `run-tests.yml` declares
`php: ['8.5']`, `laravel: ['12.*', '13.*']`, with the prefer-lowest cell on
Laravel 12 and testbench 10. ADR-0016 executed the change and never came back to
correct this sentence. The workflow is the source of truth; this note is the
correction the sentence needed.

## References

- ADR-0001 Repository topology and local linking (the sibling layout CI recreates, the package scopes a release record will use).
- ADR-0009 Testing strategy (the local verification layers CI mirrors).
- ADR-0016 Internal architecture conventions (the rigor levels each repo's CI enforces).
- The live `.github/workflows` of `orielphp/oriel`, `orielphp/vue3`, and `orielphp/playground`, verified 2026-07-18.
- The `orielphp/oriel` branch ruleset `Main` and root `SECURITY.md` and `.github/CODEOWNERS`, the D5 hardening surfaces, applied 2026-07-18.

## Amendment (2026-07-18): cross repo push ordering and the stale sibling hazard

D2 records that the renderer and the playground recreate the sibling layout on the runner by checking out the other repositories at run time. This amendment records a failure class that seam introduces, the interim policy that contains it, and one open question it leaves.

The failure class. The playground's `lint.yml` and `tests.yml` and the renderer's `ci.yml` check out `orielphp/oriel` and `orielphp/vue3` at their current `main` when the run starts, so a consuming run compiles against whatever the sibling's `main` happens to be at that moment, not against the sibling commit the consumer was developed against. A local green can therefore red on CI purely because a sibling `main` moved: the consumer pushes a commit that depends on a core or renderer change that is committed locally but not yet pushed, and the runner checks out the stale sibling. The reverse also bites, where a sibling `main` that advanced past what the consumer expects reds a consumer whose code was correct against the older sibling.

The interim policy. Push in dependency order, `oriel` first, then `oriel-vue3`, then `oriel-playground`, so a consumer's run never checks out a sibling that lags the code the consumer needs. When a playground or renderer run reds soon after a sibling push, first read the SHAs the run actually checked out (the checkout step logs them) and compare them against the expected sibling `main`, then re-run the job once the siblings are consistent before treating the failure as a real regression. This is process discipline, not a workflow change.

Matrix note. D2's support matrix description (PHP 8.5 on Laravel 11, 12, and 13, plus a prefer lowest floor on Laravel 11) predates the ADR-0016 M1 drop of end of life Laravel 11. The live `run-tests.yml` matrix, verified 2026-07-18, is PHP 8.5 on Laravel 12 and 13 with a prefer lowest floor on Laravel 12. The consuming repositories' CLAUDE.md CI sections also still carry the pre D3 stale text that the sibling checkouts cannot pass while the repositories are private; the repositories are public and the runs pass, so that text is noted here for a separate cleanup.

Open question, deferred. Pinning the sibling checkout to a recorded SHA, whether a lockfile of sibling commits or a checkout ref pinned per consumer commit, would remove the hazard structurally rather than by push discipline. The mechanism (where the pin lives, how it advances, how it interacts with the Dependabot bumps) is not decided here and is left to a future record, alongside the D4 release semantics it naturally pairs with.

## Amendment (2026-07-18): repositories re-privatized, the PAT path taken

D3 elected public so the default token could read the siblings with no secret. The maintainer has since chosen to re-privatize the three source repositories for now, which is exactly the reversal D3 kept a path open for. This amendment records the reversal and the concrete steps, so the posture is documented rather than rediscovered.

The workflows need no edit. Every cross repo checkout already carries `token: ${{ secrets.ORIEL_CHECKOUT_TOKEN || github.token }}` (the renderer's `ci.yml` checking out `oriel`, and the playground's `lint.yml` and `tests.yml` checking out `oriel` and `vue3`). While the repositories were public the `||` resolved to the inert default; once they are private the default token can no longer read a sibling, so the `||` resolves to the secret instead. The core package's `oriel` is self contained and checks out no sibling, so it needs no secret and passes private as is. A consumer's self checkout also keeps using the default token, which reads its own private repository; only the sibling checkouts consume the secret.

The token is a fine grained personal access token with resource owner `orielphp`, repository access limited to `orielphp/oriel` and `orielphp/vue3` (the two repositories checked out as siblings), and a single permission of Contents: Read. It is set as the `ORIEL_CHECKOUT_TOKEN` secret on the two consumers, `orielphp/vue3` and `orielphp/playground`, either as a repository secret on each or as one org level Actions secret scoped to those two repositories. If the org enforces PAT approval an org owner approves it. Order matters: set the secret before flipping visibility, so no run reds in the window between privatizing and the secret existing.

The trade off is that a fine grained PAT expires (at most about a year) and CI breaks silently when it lapses, and it is tied to a user account rather than the org. The durable alternative, a GitHub App installation token minted per run, has no expiry and is org owned; it is the path D5 already named for the write findings and is the natural next step if the PAT's expiry becomes a maintenance burden. It is not provisioned here.

The corresponding documentation is returned to this private with secret reality: the CI sections of the renderer and playground CLAUDE.md files (which the push ordering amendment's Matrix note had flagged for a public cleanup, done and now reversed) and the index summary of this record. The D3 decision text above is left as written, since a record's decisions are immutable and this amendment supersedes them.

## Amendment (2026-07-21): lean session baseline

Baseline verification is read-only: a session's baseline is that HEAD equals origin and the latest CI run on origin is green, both confirmed through gh, with no local suite runs to prove it. Session-start local runs are reserved for a repository with unpushed commits and for the playground browser suite when the session will touch UI, run lazily before the first UI-affecting change. Mid-session red attribution compares against the session-start commit on demand rather than via pre-runs, and the end-of-session full green remains the completion bar. Each repository's CLAUDE.md carries the same paragraph.

## Amendment (2026-09-07): the Dependabot context is secretless, and "the workflows need no edit" was false

The 2026-07-18 re-privatization amendment above opens with **"The workflows need no edit."** That sentence was true for `push` and for an ordinary same-repo pull request, and false for the one context that mattered most to a security bump. It is corrected here rather than left standing, because it is the sentence three CLAUDE.md CI paragraphs were derived from.

**The failure class.** A Dependabot pull request is not given regular repository or organization Actions secrets. GitHub treats such a run as coming from a forked repository and hands it a **separate Dependabot secrets store** instead, and the run header says so in as many words (`Secret source: Dependabot`). So `token: ${{ secrets.ORIEL_CHECKOUT_TOKEN || github.token }}` does not resolve to the PAT there: the left operand is empty, the `||` falls through to a token scoped to the calling repository alone, and the sibling checkout dies before any test with `fatal: repository 'https://github.com/orielphp/oriel/' not found` and `exit code 128`. A fork pull request is secretless the same way. The `||` fallback is doing exactly what D3 designed it to do; what was never true is that the expression could see a secret in every context.

**The blast radius, measured rather than described.** Five cross-repo checkout sites carry the expression: one in the renderer's `ci.yml`, two in the playground's `lint.yml`, two in its `tests.yml`. Six Dependabot pull requests were stuck on it, three per consumer repository, the oldest an `actions/checkout` bump open since 2026-07-27 and one of them the `@tiptap/core` security bump this amendment's session landed by hand instead. `orielphp/oriel` is unaffected and that was checked rather than assumed: it has zero cross-repo checkouts and had zero stuck pull requests. Positive control for the whole diagnosis: the identical workflow with the identical expression is green on `push` at the same SHA, so the PAT is valid and present and it is the context that cannot see it.

**The verdict (maintainer's election).** The PAT is set in the **Dependabot secrets store** of both consumers as well as the Actions store, so a dependency pull request gets the full lane. The alternative, gating the sibling checkout so a fixture-less run degrades, was this session's initial recommendation and was **reversed by its own research on two grounds**. First, the exposure it was avoiding is much narrower than it appears: every checkout site already sets `persist-credentials: false`, and a secret is interpolated only into the steps that reference it, so `npm ci` and `composer install`, the steps where an untrusted dependency's install script would run, never see the token. Its whole capability is Contents: Read on two repositories, with no write primitive anywhere. Second, a gate provably cannot serve the playground: `oriel/oriel` resolves through a composer `path` repository and `@orielphp/vue3` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) through an npm `file:` link, so both siblings are install-time requirements and composer stops at repository loading with "The `url` supplied for the path (../oriel) repository does not exist". A gated playground job would report green having run nothing.

**Consequence, and it is a new maintenance obligation.** The PAT now lives in two stores per consumer repository, so a rotation touches four places and updating only the Actions store silently reintroduces the jam. That is a worse failure mode than the expiry this ADR already warned about, so a **secret-presence gate ships as a belt regardless of the verdict**, shaped differently per repository for the reason above: the renderer runs a reduced lane behind it (1338 of 1482 tests, fixture conformance explicitly not covered), and the playground, which has no honest reduced lane, skips whole on a fork pull request and fails at a loud guard step on any other absence. The mechanics are dictated by GitHub's context rules, verified against the documentation and independently against `actionlint`: `secrets` is not available in a step-level `if:` (so the secret is mapped to a job-level `env`), and **neither `secrets` nor `env`** is available in a job-level `if:` (so the whole-job skip has to key off `github.event.pull_request.head.repo.fork`). A Dependabot pull request is deliberately not caught by that fork condition, because its branch lives in the base repository and `head.repo.fork` is false for it.

**What remains unverified, named rather than glossed.** No session can trigger a Dependabot-context run, because that requires posting `@dependabot rebase`, so the gate's branches have never been evaluated by GitHub's own expression evaluator. The debt and its trigger are recorded in a comment beside the gate in each workflow, with the expected truth table in the renderer's `ci.yml`.

**One adjacent posture drift, filed here because D5 is where a reader would look for it and NOT fixed by this session.** D5 records a default-branch ruleset named `Main` requiring a pull request with an approving review and code-owner review, applied 2026-07-18 while the repositories were public. The `orielphp` organization is on the **free** plan and the repositories are now private, where rulesets and branch protection are unavailable: both API endpoints return `403 Upgrade to GitHub Pro or make this repository public to enable this feature` on all three repositories, and `allow_auto_merge` is `false` everywhere. So the review gate D5 describes is almost certainly inert, and there is no required status check on any repository, which means a CI result on a pull request is advisory rather than enforcing. That does not change any verdict above (it lowers the stakes of a reduced lane rather than raising them) and it is the D1 maintainer workflow's own posture anyway, but D5 should not be read as describing an active control until someone re-checks it.

## Amendment (2026-09-08): the D5 ruleset is inert, accepted and recorded, with a revisit trigger

The 2026-09-07 amendment above filed the D5 posture drift as "almost certainly inert ... until someone re-checks it". It is re-checked here and the hedge is removed: the ruleset is inert, that is accepted rather than remediated, and the flag closes.

**Re-measured 2026-09-08, all three repositories.** `GET /repos/orielphp/{oriel,vue3,playground}/rulesets` returns `403 Upgrade to GitHub Pro or make this repository public to enable this feature` on each. `GET /repos/.../branches/main/protection` returns the identical 403 on each, which is the positive control the earlier reading needed: it is not that a specific ruleset is missing, it is that the whole class of default-branch controls is unavailable to a private repository on this plan. `orielphp` is on the `free` plan with one filled seat, and `allow_auto_merge` is `false` on all three. So the review gate, the stale-approval dismissal, the code-owner requirement and the required status check that D5 describes are all unenforceable today, and a CI result on a pull request is advisory.

**One fact the earlier filing did not carry, found by looking rather than inferring.** A root `.github/CODEOWNERS` exists in `orielphp/oriel` ONLY. The renderer and the playground have none. So even on a plan where the ruleset bound, `require_code_owner_review` would pass vacuously on two of the three repositories, which is the same vacuous-gate failure the doctrine's positive-control line exists to catch. Provisioning the plan without also writing the two missing CODEOWNERS files would restore a control on one repository and announce it on three.

**VERDICT: accepted as a documented exception, not remediated.** The two remediations are a paid plan (GitHub Pro or Team, which buys rulesets on private repositories) or making the repositories public again, reversing the D3 amendment of 2026-07-18. Both are the maintainer's call and neither is justified by the current threat model: D1 already elects direct-to-main maintainer commits, the organization has one member, and the `OrganizationAdmin` bypass D5 itself specifies means the maintainer was never subject to the gate. The control's whole value is against a second, non-admin contributor, and there is none. Spending a plan upgrade to enforce a review requirement on a set of contributors that is empty is paying for a control with nothing to control.

**REVISIT TRIGGER, and it is deliberately not a date.** Re-open this when either condition holds: a second contributor with write access is added to any of the three repositories, or the project publishes a 1.0 release. Whichever comes first, the D5 hardening surfaces (the `Main` ruleset, the required status check, and CODEOWNERS in ALL THREE repositories) are re-provisioned together or D5's ruleset paragraph is rewritten to describe what actually exists. Until then, the D5 text of 2026-07-18 is dated history describing a control that was live while the repositories were public and has not been live since they were re-privatized, and this amendment is the current posture.

**Status of the flag: ENDED.** It was carried as an open decision across three sessions. It is answered here by the default it was filed with, on silence rather than on a verdict, and it does not return to a slate.
