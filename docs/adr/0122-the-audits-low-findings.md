# ADR-0122: The audit's low findings

Status: accepted

Date: 2026-09-30

## Terms used in this record

- **A belt**: a server side check that holds even when the interface would never send the request, added beside a feature that already worked for honest readers.
- **A grouped scope**: a hook's additions to a query's where clause wrapped in one AND group, so an `orWhere` in it cannot loosen the constraints around it. ADR-0121 gave the importer one.
- **A membership test**: using a query only to say which keys qualify, and finding the record in the model's own query limited to those keys.
- **A claim**: a list the client sends and the server must not trust, such as selected keys or a search term.
- **The outer row**: the row of the table whose row action opened a modal that draws another table.
- **The row gate**: the check that a round trip from a modal names its row so the page can ask the row's visibility again.
- **Red first**: the test was written and seen failing before the fix.

## Context

The 2026-09-30 audit refresh filed twelve low findings (L7 to L18). This session took them in order, plus the exporter's scope (filed as information at ADR-0121) and the two information items the brief named. Filament v5 was re-cloned fresh at v5.9.0 (`222ece3`, confirmed by `git ls-remote`, unchanged since 2026-09-27, so no per path diff and an empty tag window). Every comparison below was re-derived there.

## Decisions

**D0. The exporter's scope.** `startExport()` runs `Exporter::modifyQuery()` and the action's `modifyQueryUsing()` as grouped scopes and refuses a hook that returns another builder (a review finding: it was silently ignored). A table's own base query is grouped before a key is appended (`GroupedScope::groupExisting()`, in the table's single read of its query).

**D1. L7, record binding (fixed, v5 looser).** v5 shares `getEloquentQuery()` between its list and its binding. Oriel's table carries its own query, so the record is found in the model's query limited to the keys the table's scoped query selects (a membership test), read with `isResolvingRecord` true. A `records()` table binds through the model; a table query with a `limit()` or `offset()` is refused. The first version bound the table's query itself and was wrong under `orWhere`, `join()` and `select()`; the review caught it and the membership test replaced it.

**D2. L8, prefill read (re-sized to M, filed).** The route cannot know which fields the modal draws; the update request's rules are a proxy that blanks display only fields. The sound fix reads the declaring action from the manager's table and falls back to today's behaviour.

**D3. L9, header labels (fixed, equal in code and not in effect).** Labels are reader typed and a policy can hand the file to another reader, so every header passes the formula quote. A deliberate divergence from v5.

**D4. L10, retention (opt in fixed, link expiry refused).** The signature only names the guard; the owner or policy check runs on every download, so an expiry would decide nothing. `Export` is `Prunable` with `oriel.exports.retention_days` (null keeps everything, as v5). The setting accepts a numeric string.

**D5. L11, import upload leftovers (file fixed, two claims refused).** A file `maxRows()` refused is deleted. Scheduling stays the host's (ADR-0042) and a quota is route middleware; both are stated in `docs/24-imports.md`.

**D6. L12, attachment ids (refused, docs corrected).** v5's opt in belt lives in the fill Oriel does not own, and an id cannot bind a record that does not exist at upload. The documentation claimed a copied id gave a reader nothing; it now says what it gives.

**D7. L13, attachment constraints (fixed).** A wrong typed closure answer throws instead of dropping its rule.

**D8. L14, claims (fixed).** 10,000 keys per list and 50 words per term (a table's and the global search), refused with a 413 before any query, and the relation manager reads a claim's size before validating it entry by entry. The review found the bound reachable from the interface only on a table that shows more than 10,000 rows on a page; the documentation says so.

**D9. L15, merge tags (fixed, measured).** A 1 MB value in 420 tags took about 398 MB for one cell. Tags past a value that fills the 20,000 byte cut are dropped.

**D10. L16, import token (re-sized to M, filed).** Binding the token to the action's key, then to its url, passed every in process test and broke the playground's browser import tests, because the mapper reads the file on the page's reactive path where the action is another instance. Both were reverted. A stable action identity on both paths, or re-running the upload rules at submit, is the fix.

**D11. L17, raw parent data (documentation).** The code matches ADR-0113; the documentation now states that hidden, disabled and non dehydrated fields and a repeater's whole subtree pass, and points at `getValidatedData()`.

**D12. L18, the row gate (fixed).** Whether a table in a row modal names the outer row is read when a request needs it, including the layouts on the way. What was true at registration stays true, and a later condition adds to it.

**D13. Information: `hiddenForRecord()` inside a modal (refused at build).** Only a table asks these closures, so a silent no-op was a lie. The build refuses them on an action a modal's content, footer or form draws, naming `visible()` and `hidden()`, which read the row the modal lends. Making them effective would need per row wire for nested actions and was not chosen.

**D14. Information: item answers (fixed).** `MountedItem` refuses rows past a numeric `maxItems()`.

## Consequences

- No wire change: no protocol, schema or fixture moved, and no renderer or playground code changed.
- Breaking, loud, at build: `visibleForRecord()`/`hiddenForRecord()` on a nested action; a table query with a `limit()` behind a resource; an export hook returning another builder; a wrong typed attachment constraint closure at upload.
- Coverage: core 4958 to 5016 tests (58 added).

## Review

Three Opus reviewers ran by execution against the committed fixes and found seven defects in their first versions (see the audit's review paragraph). All were fixed red first and mutation checked. Filed as information: global search's scope, filter list bounds, a very long single search word, the modal form residue of D13, and a Builder block's own `maxItems()`.

## Amendments

**2026-10-01, D10 corrected (ADR-0123).** The cause D10 gave, that the mapper reads the upload through an action instance with another key or url, does not hold: the four instances carry the same importer, key and url. The reverted binding failed the browser tests because the playground's browser harness minted an importer only token. L16 is fixed by binding the token to the importer, key and url, with the harness minting the real binding.

## Amended by ADR-0145 (2026-10-19)

D13's refusal of `hiddenForRecord()` in a modal is superseded by the `hidden()` and `visible()` semantics of ADR-0145 D8: a record closure is asked per row where there is a row and lent the page record on a record page.
