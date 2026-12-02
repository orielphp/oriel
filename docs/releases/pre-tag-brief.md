# Pre-tag brief

Written 2026-11-06 for the maintainer. It decides nothing. It sizes the three rows that 1.0 still ships as partial, lays out the tag gate's steps 3 to 10 as the commands you run, and lists what recreating the repositories for publication would lose. Every fact below was read on 2026-11-06 with read only commands. At the time of writing, local `main` is ahead of `origin/main` in all three repositories (core by 8 before this brief's own commit, renderer by 1, playground by 2), so the gate's step 1 push has not happened for these heads.

## Part 1. The three partial rows

`docs/releases/1.0.md:23` names three rows that 1.0 ships as `partial`: the `extraAttributes()` passthrough, relation managers and nested resources. Each is broken below into the sub items that sentence names. For each: what Filament v5 does, with a citation into the v5.11.1 source, read from a fresh clone of tag `v5.11.1` (a citation written `v5/<package>/src/...` stands for that clone's `packages/<package>/src/...`, and `filament/docs/...` for its documentation); what Oriel has today, with a core citation; a size and its reason; and whether the wire protocol changes. Sizes: XS under half a day in one file, S about a day over a few files, M two to four days across core and the renderer or a new route family, L a week or more. Then two options per row, each with what it means for `1.0.md`. There is no recommendation.

Summary:

| Row | Sub item | Size | Protocol |
| --- | --- | --- | --- |
| extraAttributes | Base setter on most components | L | yes |
| extraAttributes | The six refused setters | XS (nothing to build) | no |
| Relation managers | `HasManyThrough` and `HasOneThrough` | S (read only) | no |
| Relation managers | The whole page for one relation | M | no |
| Relation managers | Replicate route | S | no |
| Relation managers | Manager tab badges | S | yes |
| Relation managers | Preset query tabs | M | yes |
| Relation managers | Modal table picker in the attach form | L | yes |
| Nested resources | The child's index URL from a parent's page | M | no for the URL alone |
| Nested resources | `$relatedResource` on a manager | M | no |

### Row 1. The `extraAttributes()` passthrough

**1a. The base setter on most components. Size L. Protocol: yes.**

- v5: one trait, `HasExtraAttributes`, carries the setter and is used by 11 classes, among them the schema `Component` base, so every field, entry, layout component and prime inherits it; between 88 and 93 v5 files read the bag, depending on the search pattern. `v5/support/src/Concerns/HasExtraAttributes.php:19`, `v5/schemas/src/Components/Component.php:66`, `v5/tables/src/Columns/Column.php:57`, `v5/actions/src/Action.php:104`.
- Oriel: three classes have a public `extraAttributes()`: `Action` (`src/Schema/Components/Action.php:513`), `ActionGroup` (`src/Schema/Components/ActionGroup.php:265`) and `Table` (`src/Schema/Components/Table/Concerns/HasChromeAttributes.php:18`). `Component`, `Column` and `ColumnGroup` use only the bag machinery (`src/Schema/Concerns/HasExtraAttributes.php:29`), which has no public setter, so no field (35 files), entry (9), column (14), layout, prime or widget has it.
- Size reason: each element family needs a public setter, a serialized prop and a renderer binding, with a mutation and browser proof per slice, across core and the renderer. The machinery for the non base slots already exists (`src/Schema/Components/Fields/Field.php:306` and `:313`, `src/Schema/Entries/Entry.php:240`), so each family adds a slot and a binding, not a mechanism. The total stays L because of the number of families.
- Protocol: an optional `extraAttributes` map in `props` on every node that gains the setter, the key that `Action`, `ActionGroup` and `Table` already emit. Each renderer component must bind it, because components run with `inheritAttrs` off.

**1b. The six refused setters. Size XS. Protocol: no.**

- v5: `extraAlpineAttributes` (`v5/support/src/Concerns/HasExtraAlpineAttributes.php:19`, read by Section at `v5/schemas/src/Components/Section.php:315`), `extraDropdownAttributes` (`v5/actions/src/ActionGroup.php:757`, landing on the root dropdown element at `:535`), `extraSidebarAttributes` and `extraTopbarAttributes` (`v5/panels/src/Navigation/Concerns/HasExtraSidebarAttributes.php:19`, `HasExtraTopbarAttributes.php:19`), `Js::extraAttributes` (`v5/support/src/Assets/Js.php:99`) and `MentionProvider::extraAttributes` (`v5/forms/src/Components/RichEditor/MentionProvider.php:87`).
- Oriel: none has a method; each is refused by absence with a ground recorded in `docs/adr/0085-the-author-attribute-bag.md:40-46` and `docs/adr/0134-the-attribute-bag-surfaces.md:64`: no Alpine, a renderless dropdown that draws no element of its own, no panel, no asset registry, no mentions. `RichEditor::mentions()` itself throws (`src/Schema/Components/Fields/RichEditor.php:622-624`).
- Size reason: nothing to build. Reversing one refusal (mentions, for example) would be its own feature, not this row.

### Row 2. Relation managers

**2a. `HasManyThrough` and `HasOneThrough`. Size S for a read only manager. Protocol: no.**

- v5: v5's documentation lists `HasManyThrough` as compatible with a relation manager (not `HasOneThrough`); the manager has no through handling of its own, attach needs `BelongsToMany` and associate needs a `BelongsTo` inverse, and `CreateAction` saves a new through record without linking it to the owner, so it never appears in the manager. `v5/actions/src/CreateAction.php:87-94`, `v5/actions/src/AttachAction.php:371`, and the v5 documentation at `filament/filament/docs/03-resources/07-managing-relationships.md:12` in the same clone.
- Oriel: refused at construction; `getRelationship()` accepts `HasMany`, `MorphMany` and `BelongsToMany` and throws on anything else, on the ground that a through relationship cannot be created through. `src/Resources/RelationManagers/RelationManager.php:406-435`.
- Size reason: a read only through manager means relaxing the refusal and the three type unions, forcing read only so the create, attach and associate routes are refused, and tests, in core only. Allowing v5's unlinked create would add a store branch that writes a row the manager cannot show.

**2b. The whole page for one relation. Size M. Protocol: no.**

- v5: `ManageRelatedRecords` is a resource page that mounts one owner record and draws one relation's table as the page, with tabs, its own active tab in the URL, a breadcrumb, optional further managers beneath, and authorization asked of the related model or resource, never the owner. `v5/panels/src/Resources/Pages/ManageRelatedRecords.php:79-80`, `:118-142`, `:180-191`, `:279-302`.
- Oriel: no such page kind. `Resource::getPages()` knows four pages and `getUrl()` validates against them (`src/Resources/Resource.php:829-846`). The manager's table and routes exist under `{record}/{relation}`, and `ViewRecord::relationTable()` (`src/Resources/Pages/ViewRecord.php:47`) already places a manager's table on a page by composition.
- Size reason: a new page class and a fifth page kind in resource routing and `getUrl()`, the owner resolved through the nested chain, and tests, in core and the playground, with no renderer change. ADR-0137 and ADR-0138 size this L; that estimate predates nested managers, which have since shipped. Oriel draws no breadcrumb, so v5's breadcrumb half has no counterpart and is not in this size.

**2c. A replicate route. Size S. Protocol: no.**

- v5: `ReplicateAction` replicates the record without the excluded attributes, fills optional form data, runs `beforeReplicaSaved` and saves the copy without touching the relationship; on a manager it asks the related record's `replicate` policy. `v5/actions/src/ReplicateAction.php:46-71`, `v5/panels/src/Resources/Concerns/InteractsWithRelationshipTable.php:333-336`.
- Oriel: a `ReplicateAction` preset with a label and key only, refusing `excludeAttributes()`, `mutateRecordDataUsing()` and `beforeReplicaSaved()` (`src/Schema/Components/ReplicateAction.php:7-26`). A manager has no replicate route, factory or `getUrl()` key (`src/Resources/RelationManagers/RelationManager.php:1235-1239`), and the resource has none either.
- Size reason: one parent scoped POST in the manager controller, a factory, the `replicate` ability through the existing `authorizeMutation()` (`RelationManager.php:757-759`), the URL key and the two hooks, following the restore route's pattern, in core and the playground.

**2d. Manager tab badges. Size S. Protocol: yes, one key.**

- v5: a manager's `getTabComponent()` builds a tab from the manager's title, icon, badge, badge colour and badge tooltip, the badge optionally loaded lazily. `v5/panels/src/Resources/RelationManagers/RelationManager.php:168-216`.
- Oriel: a manager has no tab component and no `getBadge()`, `getBadgeColor()` or `getBadgeTooltip()`; the author places a manager's table in a tab by hand. A tab already carries a badge with label, colour and icon on the wire (`src/Schema/Components/Tabs/Tab.php:116-135`) and the renderer draws it.
- Size reason: three statics and a `getTabComponent()` returning the existing tab, plus a tooltip drawn by the renderer, across core and the renderer. Badge, colour and icon alone need no wire change and are XS to S in core. v5's lazily loaded badge is a separate member (about M: a value route and a new tab prop) and is not in this size.
- Protocol: `props.badge.tooltip` on the tab node.

**2e. Preset query tabs. Size M. Protocol: yes.**

- v5: `getTabs()` returns named tabs whose `modifyQueryUsing()` narrows the table query; the first is the default and switching resets pagination. On a list page the active tab is in the URL; on a relation manager it is component state only. `v5/panels/src/Resources/Concerns/HasTabs.php:33-60`, `:73-92`, `v5/panels/src/Resources/Pages/ListRecords.php:57-58`.
- Oriel: nothing, on a manager or on a list page or table; saved views (`src/Schema/Components/Table/Concerns/HasSavedViews.php:22-27`) are named table state, not query scopes.
- Size reason: this is a table feature, not a manager increment: a tab list on the table applied inside its state for rows, export and bulk selection, a tab strip in the renderer, and a `getTabs()` hook on the manager, across core, renderer and playground. A record reachable only under another tab must still resolve for the manager's show and update routes.
- Protocol: a `tabs` prop on the table node and a `tab` entry in the table's query string state. Putting a manager's tab in the query string would differ from v5, which keeps it out of the URL there.

**2f. The modal table picker in the attach form. Size L. Protocol: yes.**

- v5: `AttachAction::tableSelect()` swaps the record select for a modal table picker built from the relationship, with `ignoreRelatedRecords()` and `multiple()`; `BelongsToMany` only, and `AssociateAction` has no such option. `v5/actions/src/AttachAction.php:54-64`, `:218-221`, `:367-381`.
- Oriel: `ModalTableSelect` ships on a page form in single and multiple mode, and is refused inside any action modal, because its table loads on page requests that do not redraw an open modal (`src/Schema/Components/Action.php:1067`). The attach form is an action modal whose picker is a select on the attachable options route (`RelationManager.php:1596`).
- Size reason: a table inside an open modal must fetch its own pages and searches, which is a new fetch path in core and the renderer; the manager wiring after that is S to M. This is the same missing capability that keeps `ModalTableSelect` out of modals on its own row. ADR-0137 sizes the picker M on the premise that it waited for multiple mode, which has since shipped.
- Protocol: a route and envelope for a table hosted in a modal, and the attach field changing from a select to the picker node.

### Row 3. Nested resources

**3a. The child's index URL given by a parent's page. Size M. Protocol: no for the URL alone.**

- v5: a nested resource has no index route; `getIndexUrl()` returns, in order, the parent's page named by the registration, else the parent's view page with a `relation` URL parameter, else the parent's edit page with the same parameter, else the parent's index, and only then the resource's own index. The parent page reads `relation` to select the manager tab. `v5/panels/src/Resources/Resource/Concerns/CanGenerateUrls.php:83-126`, `v5/panels/src/Resources/ParentResourceRegistration.php:102-110`, `v5/panels/src/Resources/Pages/Concerns/HasRelationManagers.php:22-23`.
- Oriel: `getUrl('index')` on a nested child returns the child's own scoped list route; no parent page is substituted (`src/Resources/Resource.php:829-846`). No page reads a `relation` parameter, and there is no manager tab component, only `ViewRecord::relationTable()`.
- Size reason: the substitution is one method in core (S), but v5's view and edit branches point at a `relation` parameter nothing in Oriel reads, so landing on the child's list also needs a page convention or manager tab chosen from the query, in core and the renderer. Adding the substitution changes what `getUrl('index')` returns for a nested child, which today is its own registered route by design (`docs/adr/0139-nested-resources.md:41`).
- Protocol: a URL string adds no prop; a tab selected from the query would add one if built as a new prop on the page's manager tabs.

**3b. `$relatedResource` on a manager. Size M. Protocol: no.**

- v5: setting `$relatedResource` makes the manager take from the child resource its relationship name, form, infolist, table configuration, labels, authorization, title, `canAccess()` and the create, edit and view row URLs. `v5/panels/src/Resources/Concerns/InteractsWithRelationshipTable.php:32-39`, `:256-260`, `:456-463`, `v5/panels/src/Resources/RelationManagers/RelationManager.php:433-462`.
- Oriel: not built. A manager declares `$relationship`, writes `table()` itself (abstract, `src/Resources/RelationManagers/RelationManager.php:256`), and authorizes through the related model's policy; nothing reads a child resource. The child side exists: `Resource::table()`, `form()`, `infolist()`, `getTable($parent)` scoped to the parent (`src/Resources/Resource.php:161-175`) and `getParentRelationshipName()` (`:200-202`).
- Size reason: core only, but the child's `getTable($parent)` builds its own query, parent scope and option, export and import URLs bound to the child's routes, while a manager has its own query and routes, so the derivation cannot simply call it; which query wins on a manager is a design choice. A manager's show route answers form state, so v5's infolist half has nothing to feed.

### Two options per row

The options are the same for each row. Their consequence for `1.0.md` is below.

**Row 1, extraAttributes.**
- Build before 1.0 (L). The row becomes `full` in `docs/filament-parity.md:313` (the six refusals are grounded, so they leave the row whole), the extraAttributes sentence leaves `1.0.md:23`, and the "Schemas and layout" paragraph's line on the attribute bag no longer says "on the surfaces that carry it". The parity rowset hash changes.
- Ship as a named partial. `1.0.md:23` keeps its sentence. Two stale records stay as they are unless corrected: ADR-0134 says the base setter exists only on an action and an action group (the parity row already adds the table), and `docs/adr/0085-the-author-attribute-bag.md:46` cites `RichEditor.php:65` for the mentions refusal, which now sits at `:622-624` on a "no consumer asked" ground rather than ADR-0085's "zero substrate".
- Chosen 2026-11-06 by the maintainer: ship as a named partial (recorded, not settled).

**Row 2, relation managers.**
- Build before 1.0 (sum of six: one L, two M, three S). The row becomes `full`, or `settled` if the through relationships stay refused with their ground, and the relation manager clause leaves `1.0.md:23`. The "What 1.0 does not promise" paragraph loses its "relation manager ... members listed below are parked" phrase. Any subset leaves the row `partial` and the sentence shortened to what is left.
- Ship as a named partial. `1.0.md:23` keeps its clause. Records that disagree with the source today: `RelationManager.php:406-409` says v5 is "read only in practice" for through relationships, while v5's `CreateAction` saves an unlinked through record; ADR-0137 sizes the page L and the attach picker M on premises that have since moved; `deferBadge()`, which v5.11.1 deprecates in favour of `lazyLoadedBadge()`, is still the name ADR-0032 (`docs/adr/0032-layout-completion.md:25`, `:139`), ADR-0041 (`docs/adr/0041-wizard-and-multi-step-actions.md:48`) and ADR-0033 (`docs/adr/0033-editable-columns-and-cell-links.md:36`) give it, as does the Tabs parity row (`docs/filament-parity.md:47`), not the relation manager row.
- Chosen 2026-11-06 by the maintainer: ship as a named partial (recorded, not settled).

**Row 3, nested resources.**
- Build before 1.0 (two M). The row becomes `full`, the nested resources clause leaves `1.0.md:23`, and a nested child's `getUrl('index')` changes meaning.
- Ship as a named partial. `1.0.md:23` keeps its clause. ADR-0139:41 files the substitution with the relation page, on the ground that only that page provides the relation; ADR-0142:14 already corrects this: v5's view and edit branches pass `relation` as a URL parameter.
- Chosen 2026-11-06 by the maintainer: ship as a named partial (recorded, not settled).

### Open judgements the sizing surfaced

These are the maintainer's, and the sizes above assume none of them:

1. A read only through manager: parity, or a named divergence from v5's unlinked create?
2. The relation page: must it also host further managers beneath, as v5's does?
3. Replicate on a `BelongsToMany` manager: copy v5 (the copy gets no pivot row and does not appear), or link the replica to the owner?
4. Tab badges: the tooltip without the lazily loaded badge, or both?
5. Query tabs on a manager: in the query string (Oriel's table state) or out of it (v5)?
6. `$relatedResource`: which query wins, the manager's relation query or the child resource's own?

## Part 2. The tag gate, steps 3 to 10

Each step names the commands you run, what they need, what can be checked before you run them, and what this session checked. The gate file itself (`docs/releases/tag-gate.md`) was written on 2026-10-06 and several of its facts have moved since; the moved facts are listed under each step.

### Step 3. Dependabot pull requests, then the merge freeze

Commands, one repository at a time, letting CI finish between merges:

```bash
gh pr view 16 --repo orielphp/vue3 --json mergeable,mergeStateStatus,statusCheckRollup
```

```bash
gh pr merge 16 --repo orielphp/vue3 --rebase
```

```bash
gh pr view 10 --repo orielphp/playground --json mergeable,mergeStateStatus,statusCheckRollup
```

```bash
gh pr merge 10 --repo orielphp/playground --rebase
```

Then the three version checks, each of which must answer `1.0.0`:

```bash
jq -r .version oriel-vue3/package.json; jq -r '.packages[""].version' oriel-vue3/package-lock.json; jq -r '.packages["../oriel-vue3"].version' oriel-playground/package-lock.json
```

Needs: write access to both repositories. Nothing else.

Checkable beforehand: the open pull requests, their checks, their mergeability and how far their base is behind `main`.

Checked by this session:

| Repository | PR | Bump | Files | State | Checks | Base |
| --- | --- | --- | --- | --- | --- | --- |
| renderer | `#16` | `node-forge` 1.4.0 to 1.4.2 | `package-lock.json` | open, `MERGEABLE`, `CLEAN` | `build` success (run 41383243603) | `32e2bd4`, 18 commits behind `origin/main` |
| playground | `#10` | the github-actions group: `actions/checkout` 7.0.0 to 7.0.1, `shivammathur/setup-php` 2.37.2 to 2.40.0, `actions/setup-node` 7.0.0 to 7.1.0 | `.github/workflows/lint.yml`, `.github/workflows/tests.yml` | open, `MERGEABLE`, `CLEAN` | `quality` success (run 41434533697), `ci` success (run 41434533701) | `d26c99c`, 13 commits behind `origin/main` |

Core has no open pull request. Both green runs were made on the old bases, so neither run tested the bump against today's `main`. The three version checks answer `1.0.0`, `1.0.0` and `1.0.0` today. Moved since the gate file was written: its step 3 table names renderer `#10`, `#9`, `#4` and playground `#4`, `#3`, all of which are closed; the two open pull requests are the ones above, and the gate file's table now names them.

### Step 4. Branch rulesets

Commands (only if the repositories are public, or the organisation's plan allows rulesets on private repositories):

```bash
gh api repos/orielphp/oriel/rulesets
```

The ruleset itself is created in Settings, Rules, Rulesets, New branch ruleset, on each repository, after step 9 (the gate file's ORDER note: the date commit, the lockfile commit and the changelog commit are direct pushes to `main`).

Needs: public repositories, or a paid plan (GitHub Team for the organisation). Admin access on each repository.

Checkable beforehand: whether the API answers.

Checked by this session: `gh api repos/orielphp/<repo>/rulesets` answers 403 "Upgrade to GitHub Pro or make this repository public to enable this feature" on `oriel`, `vue3` and `playground`. `gh api repos/orielphp/<repo>/branches/main/protection` answers the same 403 on all three. The organisation's plan reads `free`. All three repositories are private. `gh api orgs/orielphp/rulesets` answers 404; the session's token carries `read:org` and not `admin:org`, so that answer may be a scope refusal rather than an absence.

### Step 5. The release date commit

Commands, in `oriel`:

```bash
sed -i '' 's/^Release date: to be set at tagging$/Release date: 2026-MM-DD/' docs/releases/1.0.md
```

```bash
git commit -S -am "Set the 1.0 release date"
```

```bash
git push origin main
```

```bash
gh run list --repo orielphp/oriel --branch main --limit 4 --json headSha,workflowName,conclusion
```

Needs: push access to core. A playground `tests` run that starts after this push (it builds core `main`).

Checkable beforehand: the line to replace.

Checked by this session: `docs/releases/1.0.md:3` reads `Release date: to be set at tagging`. Origin CI at today's pushed heads is green: core `7be86aee` (`run-tests` 42042208043, `PHPStan` 42042208021, code style 42042207890), renderer `825b69d` (`ci` 42042241664), playground `81ab7e7` (`tests` 42007376957, `linter` 42007376769). None of these runs covers the local commits not yet pushed.

### Step 6. The renderer version and the npm scope

Commands:

```bash
npm login
```

```bash
npm whoami
```

```bash
npm org ls orielphp
```

```bash
npm view @orielphp/vue3 version
```

Needs: an npm account that owns the `@orielphp` scope, either as that user's own name or as an npm organisation named `orielphp`, with two factor authentication for publishing.

Checkable beforehand: whether the package name and the scope are free.

Checked by this session:

- `npm view @oriel/vue3 version` answers E404, so no package of that name exists. The registry answers 404 for `@orielphp/vue3` as well.
- `npm whoami` on this machine answers ENEEDAUTH: no npm account is logged in here.
- The name `oriel` is held on npm. `GET https://registry.npmjs.org/-/org/oriel/package` answers 200 and lists three unscoped packages (`icomoon-fetcher`, `smooth-scroll-into-center`, `express-maskdata-middleware`), whose maintainer is an npm user named `oriel`; the packages were last modified in 2022 and 2024. The same endpoint answers 404 for an unused name. On npm, user names and organisation names share one namespace and a scope belongs to the user or organisation of that name, so `@oriel` is that user's scope. Unless that account is yours, `npm publish` of `@oriel/vue3` will be refused and `@oriel` cannot be created as an organisation.
- A registry search for `scope:oriel` returns no packages.
- `@orieljs` is a different, existing scope: the same endpoint answers 200 for it and lists the packages of an unrelated framework (`@orieljs/framework`, `@orieljs/container` and others). `@orielphp` answers 404 "Scope not found".
- `oriel-vue3/package.json` names `@orielphp/vue3` version `1.0.0` (renamed from `@oriel/vue3` on 2026-11-06), has no `publishConfig`, and its `files` list is `dist`, `styles`, `NOTICES.md`.

Moved since the gate file was written: the gate's step 6 (`tag-gate.md:57` as written on 2026-10-06) offered "create the org on npmjs.com" as a way to own `@oriel`. It never said the scope was free, but the offer assumed the name could be created, and the registry answer above shows it cannot. The 2026-10-06 session notes that recorded the scope check are not in any of the three repositories, so this brief cannot cite them. The maintainer then elected `@orielphp/vue3` on 2026-11-06 (the fallback `docs/adr/0001-repository-topology-and-local-linking.md:33` had named), and the commands above and in step 10 carry that name.

### Step 7. Packagist for `oriel/oriel`

Commands: submit `https://github.com/orielphp/oriel` at packagist.org/packages/submit while logged in. Then:

```bash
http GET https://repo.packagist.org/p2/oriel/oriel.json
```

Needs: a Packagist account linked to GitHub. A public repository (Packagist's public site reads public repositories only; a private repository needs Private Packagist, a paid service). The GitHub hook that Packagist installs for update notifications.

Checkable beforehand: whether the vendor and the package name are taken.

Checked by this session: `https://repo.packagist.org/p2/oriel/oriel.json` answers 404, and `packagist.org/packages/list.json?vendor=oriel` answers an empty list, so the vendor `oriel` has no packages and the name `oriel/oriel` is free. A search for `oriel` returns one similar name under another vendor, `tghp/oriel`. `composer.json` names `oriel/oriel` and carries no `version` key.

### Step 8. Tags and the core release

Commands, in each repository in the order core, renderer, playground, after the checks the gate file lists:

```bash
echo "$(git config --get user.email) namespaces=\"git\" $(git config --get user.signingkey)" >> ~/.ssh/allowed_signers
```

```bash
git config gpg.ssh.allowedSignersFile ~/.ssh/allowed_signers
```

```bash
git tag -s v1.0.0 -m "Oriel 1.0.0"
```

```bash
git tag -v v1.0.0
```

```bash
git push origin v1.0.0
```

Then on core only:

```bash
git show v1.0.0:docs/releases/1.0.md > notes.md && ! grep -q "to be set at tagging" notes.md && grep -q "^Release date: 2026" notes.md && gh release create v1.0.0 --repo orielphp/oriel --verify-tag --title v1.0.0 --notes-file notes.md
```

```bash
gh release view v1.0.0 --repo orielphp/oriel --json tagName,isDraft,isPrerelease
```

Needs: the SSH signing key, an allowed signers file that names it, push access, and release rights on core.

Checkable beforehand: the signing configuration, and that no tag or release exists yet.

Checked by this session: all three repositories set `gpg.format` to `ssh` and carry an `ssh-ed25519` `user.signingkey`, and none sets `gpg.ssh.allowedSignersFile`. Without it, `git tag -v` fails with "gpg.ssh.allowedSignersFile needs to be configured and exist for ssh signature verification" (this session met that message on its own commit). `tag.gpgSign` is unset, so the `-s` flag is needed. `gh api repos/orielphp/<repo>/tags` answers an empty list on all three, and `gh release list` is empty on all three.

### Step 9. The changelog

Commands:

```bash
gh run list --repo orielphp/oriel --workflow "Update Changelog" --limit 1
```

```bash
git fetch origin && git log origin/main -2 --format="%h %an %s"
```

Needs: nothing beyond step 8. The workflow pushes with `GITHUB_TOKEN`, so a ruleset with a pull request requirement must not exist yet (step 4's order).

Checkable beforehand: that the workflow is active and what triggers it.

Checked by this session: `Update Changelog` is `active`. `.github/workflows/update-changelog.yml` runs `on: release: types: [released]`, takes the version from `github.event.release.name` and the notes from the release body, and commits to `main` with `contents: write`. `CHANGELOG.md` exists with only its header.

### Step 9b. The changelog commit is the only drift

Commands:

```bash
git diff --stat v1.0.0 origin/main
```

```bash
git rev-parse origin/main^ v1.0.0^{commit}
```

```bash
gh workflow enable dependabot-auto-merge --repo orielphp/oriel
```

Needs: admin or write access on core for the workflow switch.

Checked by this session: `gh workflow list --all --repo orielphp/oriel` shows `dependabot-auto-merge` as `disabled_manually`. Its file is still in `.github/workflows/`. The gate's instruction to disable it before step 2 is therefore already met; this step turns it back on.

### Step 10. Publish `@orielphp/vue3`

Commands, in `oriel-vue3` at the tagged commit:

```bash
git fetch --tags && git status --porcelain && [ "$(git rev-parse HEAD)" = "$(git rev-parse v1.0.0^{commit})" ] && git tag -v v1.0.0
```

```bash
npm whoami && npm ci && npm run build
```

```bash
npm pack --dry-run --json | jq -r '.[0].files[].path'
```

```bash
npm publish --access public
```

```bash
npm view @orielphp/vue3 version
```

Needs: step 6's scope owner logged in with two factor authentication, and step 8's renderer tag.

Checkable beforehand: the file list the publish would send.

Checked by this session: `npm pack --dry-run --json` at the local head, after the rename to `@orielphp/vue3`, lists 411 entries, 1,078,192 bytes packed and 5,126,431 unpacked (1,078,166 and 5,126,380 before the rename): 405 under `dist`, 2 under `styles`, and `LICENSE`, `NOTICES.md`, `README.md` and `package.json`. There is no `prepublishOnly` or `prepack` script, so the publish sends whatever `dist` holds; `md5 dist/index.js` at the local head begins `dcf7a37e` (it began `f0dd3518` before the rename changed two console messages). Without `publishConfig`, a scoped package publishes as restricted unless `--access public` is passed.

## Part 3. What recreating the repositories loses

The orchestrator's record says publication means deleting and recreating the three GitHub repositories (or creating fresh ones), so that no pull request reference to the history from before the privacy rewrite survives. No document in any of the three repositories records that plan; it lives only in the session records. The facts below describe what a recreation would remove and what it would keep. They make no choice between recreating and keeping. Update 2026-11-06: the maintainer recorded keeping the repositories and purging instead (tag-gate.md step 0b); read this Part as what recreating would have lost.

### What is on GitHub today that only GitHub holds

| | core `orielphp/oriel` | renderer `orielphp/vue3` | playground `orielphp/playground` |
| --- | --- | --- | --- |
| Pull requests, all states | 5 | 16 | 10 |
| Open pull requests | none | `#16` | `#10` |
| `refs/pull/*/head` refs served | 5 | 16 | 10 |
| of which reach only history from before the rewrite | 5 | 12 | 5 |
| of which share history with today's `main` | 0 | 1 (`#16`) | 1 (`#10`) |
| of which point at a commit absent from the local clone | 0 | 3 | 4 |
| Actions runs (total count) | 404 | 180 | 350 |
| Issues, releases, tags | 0, 0, 0 | 0, 0, 0 | 0, 0, 0 |
| Actions secrets | none | `ORIEL_CHECKOUT_TOKEN` | `ORIEL_CHECKOUT_TOKEN` |
| Dependabot secrets | none | `ORIEL_CHECKOUT_TOKEN` | `ORIEL_CHECKOUT_TOKEN` |
| Dependabot security updates | enabled | enabled | disabled |
| Workflow state set by hand | `dependabot-auto-merge` disabled | none | none |
| Homepage setting | `https://oriel.mintlify.site` | none | none |
| Webhooks, deploy keys | 0, 0 | 0, 0 | 0, 0 |
| Stars, forks | 0, 0 | 0, 0 | 0, 0 |

Not read: the organisation's GitHub App installations (the Mintlify app that builds the docs site among them), because the session's token lacks `admin:org`. A recreated repository would need the Mintlify app granted to it again if the app is installed per repository.

### Run ids cited in the documents

Every Actions run belongs to its repository and is deleted with it, so a run id cited in a document stops resolving.

- Before session 14, DocsGuard's sha scan skipped every token that is all digits as a run id. At the commit that first carried this sentence (`32dada4f`) it read 36 such tokens in `docs/` and `CLAUDE.md`; 11 of them are this brief's own list below, so 25 sit outside this brief. Only 7 are run ids (11 digits, cited in `ADR-0077` ×2, `ADR-0083`, `ADR-0084`, `ADR-0141`, `ADR-0142`, `ADR-0125`). The other 29 (18 outside this brief) are short commit hashes that happen to contain no letter (7 digits, 11 distinct, in 13 files, 12 outside this brief), which the scan therefore never checked. It now checks a 7 digit token as a hash and skips only 8 or more digits (`tests/DocsGuardTest.php:146`). Of those 11: 5 resolve on a current `main` (`0224311` core; `0362538`, `4683806`, `6781749` renderer; `9860831` playground); 5 resolve only to local commits from before the rewrite (`6914608` core; `0156868`, `7239267` renderer; `7622982`, `9633088` playground); `4240757` resolves in no local clone and is the head of the playground's `refs/pull/8` on GitHub, so a recreation removes the last copy of it. The ADRs that cited the five now cite each one's rewritten twin, a commit with the same subject, author date and patch id (`650864b2` core; `14b5da2`, `b756b8d` renderer; `b6f6774`, `74adbb1` playground), where the citation names content; where it names the commit a CI run or a measurement was made on, the old hash stays with the twin beside it. DocsGuard lists the five old hashes under a "history before the rewrite" label, which also covers this paragraph's deliberate citation of them, and `4240757` under the playground's pull request heads.
- Counting every 11 digit run id in the tracked Markdown outside this brief, cited or not inside backticks, `docs/releases/tag-gate.md` included: 29 distinct run ids, 60 occurrences, in 10 core files: `ADR-0125` 27, `docs/releases/tag-gate.md` 15, `ADR-0009` 10, `ADR-0077` 2, and one each in `ADR-0033`, `ADR-0083`, `ADR-0084`, `ADR-0141`, `ADR-0142` and `docs/SITE-PLAN.md`. The playground cites one, at `../oriel-playground/CLAUDE.md:23`. The renderer cites none. The five 11 digit numbers in `docs/forms/phone.mdx` and `ADR-0076` are phone numbers, not run ids, and are excluded.
- Pull request citations (`PR #n`, `` `#n` ``, `pull/n`) in the same scope as the run ids (tracked Markdown outside this brief, `docs/releases/tag-gate.md` included): 29 matches on 16 lines in 6 files (`docs/releases/tag-gate.md` 10, `ADR-0125` 8, `docs/adr/README.md` 6, `ADR-0077` 2, `docs/security-audit.md` 2, `ADR-0033` 1). Without the tag gate, which held 22 before this commit rewrote its step 3 table, the count is 19 matches on 12 lines in 5 files. Three of the 29 name `reka-ui` pull request 2923, an upstream repository a recreation does not touch. The rest stay as text; the pull requests they name would no longer exist.

### What a recreation keeps

Everything git carries: every commit on `main` with its signature, author, dates and message, the merges, the workflow files, the docs, the fixtures and the code, pushed from the local clones. A new repository has no tags or releases to lose today. Settings that git does not carry are recreated by hand: the two secrets in two stores on two repositories, the security update switch, the disabled auto merge workflow, the homepage, the Mintlify connection, and the visibility chosen at step 0.
