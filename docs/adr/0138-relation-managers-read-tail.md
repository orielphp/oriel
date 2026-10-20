# ADR-0138: The RelationManagers read and label tail

Status: accepted. Builds six of the seven members ADR-0137 filed as S and pins the three features it said were unproven on a manager. The row stays `partial` on the remainder named at the end. No wire change: `git diff --stat fixtures protocol` is empty, the protocol integer and the 40 reserved names did not move.

## Terms used in this record

- **The owner**: the parent record a relation manager hangs from.
- **The read gate**: the policy check a manager's reads run, with `viewAny` for the manager and `view` for one row, asked of the related model's policy.
- **The write matrix**: every write route a manager registers, run with the read only switch on and again with it off.
- **A pin**: a test that holds a behaviour already true by composition, so a later change cannot lose it unseen.

## Context

ADR-0137 built three members and filed seven small ones plus the three pins. The inventory it now carries (its amendment) shows each against v5.9.0 at the clone: `RelationManager.php:220` for the read only switch, `:287` for `canViewForRecord`, `:346` for the per action authorization, `InteractsWithRelationshipTable.php:274` and `:279` for the viewAny and view getters, `AttachAction.php:77` for attach another and `:248` for the case folding setting.

## Decisions

**D1. The owner on the static hooks, `writeOwner()` (S, built).** The brief's name `owner()` collided with an existing manager's method of that name in the suite, so the accessor is `writeOwner()`. The store and update routes run `mutateFormDataBeforeCreate()`, `mutateFormDataBeforeSave()` and `handleRecordUpdate()` inside `withOwner($owner, $write)`, which sets a request scoped static, restores the previous value in a `finally` and so clears it when a hook throws. Outside a write it throws a `LogicException` with its grounds. No signature moved.

**D2. The read gate (S, built).** Reads ask `viewAny` (the options route, both pickers, the export submit and the import example) and the prefill read asks `view` for its row, through `authorizeView()`, the read twin of `authorizeMutation()`, so one override opts a manager out. A refusal answers 404, as a row outside the scope does. `canViewAny()` and `canView()` return the same answers for an author hiding a region or row action. v5 asks `viewAny` through `canViewForRecord()` (RM:287) to decide whether a manager shows at all, and `view` through the ViewAction branch (RM:354). The write routes do not ask `viewAny`, because a write asks its own ability, and the owner's own `view` is not asked on a read: the page that hosts the manager is the author's to gate, and the owner resolves through the resource's scoped query. Divergence stated: Oriel draws no view action of its own on a manager, so "hides when view is refused" is the helper plus the prefill route refusing, not a drawn button.

**D3. The shared read only switch (S, built).** `$readOnly` or `isReadOnly()` on a manager. On, `writableParent()`, the one choke every write handler passes through (store, update, destroy, the bulk and soft delete handlers, attach and detach, associate and dissociate, the import submit and upload), answers 403 after the parent resolves and before the owner's `update` is asked, so a missing parent still 404s. The ten action factories return hidden actions, and `getTable()` calls the new `Table::withoutReorder()`, which clears the reorder url so no toggle draws and a claim handed to `validateReorder()` is refused. v5 turns the switch on by default for a manager on a view page (RM:220, the panel flag defaulting to true at `HasComponents.php:117`); here the write routes are shared with the edit page and cannot tell which page asked, so the page decides: `getTable($parent, readOnly: true)` and `ViewRecord::relationTable()` take the reorder away for a render and the author declares no write action beside it. The export submit stays open, as it writes only its own bookkeeping. An action built by hand is refused on click, not hidden.

**D4. One title and model label seam (S, built).** `$title`, `$modelLabel` and `$pluralModelLabel` with `getTitle()`, `getModelLabel()` and `getPluralModelLabel()`. A declared title is the table's heading, a declared plural label names the empty state, and the bulk delete, detach and dissociate notifications count in the declared noun (singular for one). The model label words the attach and associate actions. Declared nothing, nothing changes: v5 always headings a manager, while Oriel's placement is the author's and the section already carries a title. The accessors take no owner or page, where v5's `getTitle()` takes both (RM:202).

**D5. Attach another and associate another (S, built, opt in).** `attachAction(..., another: true)` and `associateAction(..., another: true)` add the footer button through the shipped `makeModalSubmitAction()` with `keepOpen()`, `another` riding the sealed arguments. v5 draws it by default (`AttachAction.php:77`); a default would add a button to every modal already drawn, so it is opt in, a stated divergence. The handler needs no branch: the shipped `keepOpen()` holds the modal and resets it, and the route answers as before.

**D6. The case folding picker search (S, built).** The picker's `OptionSearch::apply()` takes the fold from the new `LikeTerm::foldsCaseInsensitively(?bool $forced, string $driver)`, v5's rule (forced on PostgreSQL, off elsewhere, an explicit setting winning, `AttachAction.php:248`). The rule was duplicated in `MorphToSelect\Type` and the select column's relationship search; both now call it, so there is one fold and no second path. `$forceSearchCaseInsensitive` on the manager is the explicit setting.

**D7. The three pins (S, pinned).** A playground page puts `TasksRelationManager::getTable($project)` under `stackedOnMobile()`, two saved views and a deferred region. Feature tests: no manager query runs on the first paint and all run on the region's partial; the region holds only the owner's rows; `?tasks[view]=open` and `done` filter inside the region; the table carries the stacked flag and the views. Browser tests: rows are blocks at 390 and table rows at 1100, a saved view applied in the region shows only its rows, and the table passes axe in both modes. None was a defect, with one rule found: a deferred table's region name must equal its query string identity, which a manager chooses (`tasks`), and the page fails loudly otherwise.

## The review

An adversarial slice read D3 across every route `routes()` and `relationshipRoutes()` register and found no path by which a read only manager reaches the related or parent tables, one real read gate gap, and four notes. Fixed: the export submit and the import example skipped `viewAny` (now asked, pinned by a test that sees the policy consulted, since a 404 from a missing action looks the same). Recorded, not changed: Precognition requests answer 204 on routes that do not opt out of `HandlePrecognitiveRequests` before the parent resolves, which predates this record and writes nothing; the export submit writes bookkeeping rows even for a read only manager; `relationTable()` on a manager that is not locked strips the reorder only, which the docblock now says.

## Remainder, sized

HasManyThrough (refused). A manager inside a manager and a manager on a nested resource's child (M each). A whole page for one relation (L). A replicate route (S-M). Button side authorization that hides a row action the policy refuses (M). A manager tab component with badge tooltip and deferred badge (M). `$relatedResource` (M, with ADR-0139). Preset query tabs (M). The modal table picker in the attach form (M, waits on its multiple mode).

## Verification

Core: `RelationManagerStaticOwnerTest` (6), `RelationManagerReadGateTest` (12), `RelationManagerLabelsTest` (7), `RelationManagerReadOnlyTest` (35, the write matrix of 14 routes with the switch on and the same 14 with it off as the positive control, plus the factories, the reorder and `ViewRecord::relationTable()`), `RelationManagerAttachAnotherTest` (3), `RelationManagerPickerFoldTest` (8). Playground: `OrielManagerPinsTest` Feature (5) and Browser (5). Mutants were run by the session after committing, each failing a test: clearing the scope reset (3 fail), not setting the owner (4), removing each gate (3 and 1), the 403 guard (14 of 35), hiding the factories (1), clearing the reorder (4), the noun branches (1 each), the case fold argument (1), the second submit's flag and argument (2 each), and in the playground the stacked flag, the view name and the region wrapper (2, 2 and 6). The 403 and 404 answers carry no 419 case of their own: the routes are the existing handlers, whose CSRF pair is ADR-0137's.

## Amended by ADR-0147 (2026-10-20)

The remainder at line 38 loses button side authorization, built by ADR-0147 D28. The rest of the list stands.
