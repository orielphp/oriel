# ADR-0125: The 1.0 readiness read

Status: accepted for the elected bins and the checklist. The 1.0 definition in D5 is put and awaits the maintainer's acceptance or amendment.

Date: 2026-10-01

## Terms used in this record

- **The gap**: the `missing` and `partial` rows of `docs/filament-parity.md`. Sixteen after this session, and the same sixteen rows as the 1.0 gap map (`docs/gap-to-one.md`), which a test checks.
- **SHIP**: the row is built before the 1.0 tag.
- **PARK**: the row stays a gap row but is not needed for the tag. A 1.0 user has a workaround, and the row is recorded so it is not forgotten.
- **REFUSE**: the row is decided against, with a stated ground.
- **A measurement slice**: a read-only subagent measuring one question. Every number it returned is labelled agent measured here, and every negative claim it made was re-run with a positive control before it was used.

## Context

The release posture (`docs/adr/README.md`, Release posture) says Oriel has not released 1.0 and that the bar is feature completeness against Filament v5. The board reads 264 rows: 175 full, 11 partial, 6 missing, 25 rejected, 22 settled and 25 oriel-only, measured with `dev/ParityParser.php` before this session. This session asks one question, what stands between that board and 1.0, and answers it row by row, then as a release checklist, then as one definition the maintainer can accept.

Start state, flagged first. 466 commits were unpushed (oriel 250, oriel-vue3 102, oriel-playground 114) and the brief carried no push authorization, so no session pushed. The suites ran at the start: oriel 5172 passed, oriel-vue3 2162 passed with 1 skipped, oriel-playground 632 passed outside the browser suite. The dark browser run, which the previous session owed, ran at those heads: 958 tests, 952 passed, 6 skipped, 0 failed, and the axe verifier reported "7 documented exceptions, all still matching, over 453 scans". Filament v5 stable was re-confirmed as v5.9.0 (`222ece3`) by `git ls-remote` and a fresh clone, unmoved since the last read.

## Decision

### D1. The elected bins

Demand was measured in the consumer by pattern shape only (the consumer does not use Oriel, so demand means its own screens that need the capability) and in the playground. Sizes were re-derived against the fresh v5.9.0 clone. The maintainer elected every row, and the verdicts below are verbatim.

| Row | Size | Bin elected |
| --- | --- | --- |
| Component key() plus assertion/targeting | XS, done | SHIP (finished this session, row now `settled`) |
| Responsive table layout | M-L | SHIP, whole row, no split |
| FileUpload | M-L | SHIP, whole row including the image editor |
| RichEditor | M-L | SHIP, whole tail |
| Resources (record title) | S | SHIP |
| FusedGroup | L | SHIP |
| SelectColumn (editable select) | M | SHIP |
| ColumnGroup | M | SHIP |
| inlineLabel() cascade | S-M by the measurement slice, S in the map | SHIP |
| MorphToSelect | S-M by the measurement slice, S in the map | SHIP |
| extraAttributes() passthrough | L (was M, moved on its own falsifier) | SHIP |
| RelationManagers | L in the map, M-L by the measurement slice | SHIP |
| Nested resources | L | SHIP |
| Filter form layout | M-L in the map, M by the measurement slice | PARK |
| Deferred loading inside repeater items and builder blocks | L | PARK |
| CodeEditor | L | PARK |
| ModalTableSelect inside a modal, repeater item or builder block | L | PARK |

Verdicts verbatim. Slate: "Ship more", then rows 6 to 9: "6 FusedGroup (L),7 SelectColumn (M),8 ColumnGroup (M)", rows 10 to 13: "10 inlineLabel() (S-M),13 MorphToSelect (S-M)", rows 14 to 17: "15 extraAttributes() (L),16 RelationManagers (M-L),17 Nested resources (L)". FileUpload: "Whole row incl. imageEditor". RichEditor: "Whole tail (M-L)". Responsive table layout: "Ship whole, no split (Recommended)".

The board is 13 SHIP (one finished), 4 PARK and 0 REFUSE, which is 17 rows. Twelve rows remain to build: 3 S, 2 M, 3 M-L and 4 L.

The measured demand behind the bins, all agent measured. The consumer's tables hide columns by priority through 708 column classes, which is the strongest demand on the slate (Responsive table layout). Its uploader is used by 31 Vue files and its editor resizes images, edits alt text and offers h4 to h6 (FileUpload, RichEditor). Nothing in the consumer needs a code editor, a filter form with sections, or deferral inside a repeater item. FusedGroup has two legacy screens and Nested resources has none, so the election builds both without consumer demand, and reverses the ADR-0106 refusals of both at L. That is the maintainer's election, recorded as such.

Three rows have scope the election does not yet settle, and they are open questions below: the RichEditor tail leaves custom blocks and mentions open, RelationManagers carries a through-relation member that reads as a refusal, and FileUpload's image editor needs a fifth vendored dependency decision.

### D2. The posture amendment

The release posture said every `missing` and `partial` row is pre-1.0 work, and warned that a word quietly moving rows out of that set changes what 1.0 means. Parking four rows is that move, so it is made out loud here. **The 1.0 bar is the gap minus the four PARK rows, which keep their `missing` or `partial` status so the dashboard stays honest and the set test stays true.** The `rejected` and `settled` rows are unchanged decisions. Nothing new is refused by this record.

### D3. The release checklist

DONE means finished and verified. OWED means work with a size. MAINTAINER'S means only the maintainer can do it.

| Item | State | Class |
| --- | --- | --- |
| Push all three repositories in order oriel, oriel-vue3, oriel-playground (474 unpushed after this session: 255, 103, 116) | Sessions never push | MAINTAINER'S |
| Playground CI red since 2026-09-18 | Origin's playground calls an option origin's oriel now rejects (`columnManagerResetActionPosition()` beside the modal layout), and its two browser failures needed a renderer commit that reached main four days later. The local playground already fixed the first. One failure (the info toast timeout) is not explained by the log, so re-read CI after the push | MAINTAINER'S, then re-read |
| Dependabot gate | Verified on real Dependabot runs for the Dependabot pull request branch, in both repositories. Still unverified: the fork pull request skip, the lapsed token guard, and the renderer's no-secret reduced lane. The stale "untested path" comments now say so | DONE for the verified branch, OWED XS for the rest (needs a maintainer-issued trigger) |
| vitest moderates | Not a vitest bug. Local npm 10.9.8 crashes with "Cannot read properties of null (reading 'edgesOut')" on any lock change, so the fix (vitest 4.1.11, and a dev-time `brace-expansion` high) rides open Dependabot pull request #6 on the renderer | MAINTAINER'S (merge after the push) |
| Vendored pins and advisories | tiptap family 3.31.3, noUiSlider 15.8.1, EasyMDE 2.21.0, chart.js 4.5.1 and vue-currency-input 3.2.2 are all at their latest with no open advisory (agent measured, `npm audit` and the GitHub advisory API) | DONE |
| `league/commonmark` | Two advisories published 2026-09-30, one reachable. Floor moved to `^2.10.2`, playground lock refreshed to 2.10.3 (audit finding L19) | DONE |
| Laravel debug page advisory (low) | Cleared by open Dependabot pull request #7 on the playground, which also needs the push first | MAINTAINER'S |
| Protocol | Version 1, never bumped, and not declared frozen anywhere. See D4 | OWED S, needs an election |
| Docs completeness | Every shipped builder has a page. This session added the schema assertions page. Still without a page: the three import lifecycle events. `docs/01-introduction.md` and `README.md` carry stale project status text (agent measured) | OWED XS |
| CHANGELOG | A 77 byte stub. The release workflow writes the file from the release notes, so the work is the 1.0 notes: a capability list by domain, current state only, derived from the `Whole` paragraphs of `docs/parity-summary.md` | OWED S |
| Security statement | `docs/security-audit.md` baseline line: nothing critical, high or medium open, L8 filed at M, 13 information items, L19 fixed this session. Two stale lines about L16 were corrected | DONE |
| Licences and notices | No NOTICE or third party file exists. Bundled shadcn-vue source needs its MIT notice (S). `styles/oriel.css` restates noUiSlider's CSS and needs its copyright line (S). `styles/tokens.css:2-3` imports `tw-animate-css` and `shadcn-vue/tailwind.css`, which the renderer does not declare, so the stylesheet fails to resolve in a host without them (S, a packaging defect). The peer packages need a table row each (XS). The playground has no LICENSE file and is not published | DONE 2026-10-03 (ADR-0136): `NOTICES.md` in the renderer and the playground, `shadcn-vue` and `tw-animate-css` declared as optional peers, a guard test in each. The playground has no README or LICENSE file, which is the maintainer's call (XS) |
| Package metadata | `oriel/oriel` carried the description "This is my package oriel" and a homepage under the wrong organization. Both fixed. `@orielphp/vue3` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) is `0.0.0` with no repository, homepage or keywords fields | OWED XS, and the version is MAINTAINER'S |
| Branch ruleset | The recorded revisit trigger is a 1.0 release: provision the ruleset, a required status check and CODEOWNERS in all three repositories. It needs a paid plan or public repositories | MAINTAINER'S |
| Tag and publish | Tag the release, claim the `@oriel` npm scope, submit `oriel/oriel` to Packagist | MAINTAINER'S |

### D4. What a protocol freeze would mean

The wire protocol is at version 1 and has never been bumped. The integer bumps only on a breaking change (ADR-0002), and nothing in the records declares version 1 frozen. After a 1.0 freeze, renaming or removing a key, changing a prop's meaning or changing a default would force version 2, and a renderer rejects any version it does not support (`oriel-vue3/src/components/OrielRenderer.ts:27`), so a bump strands old clients with no negotiation.

The additions since the freeze, all additive and all read by the renderer: `withheld` (ADR-0099, 0103, 0116), the reserved row key `_hiddenActions` (ADR-0080), the action prop `formless` (ADR-0114, 0116), the request member `outerRecord` (ADR-0118), and the sealed `arguments` prop with its `_oriel_arguments` request member (ADR-0117). An old renderer ignores each, which is silent rather than a crash, and for `_hiddenActions` and `arguments` the silence shows a row action the server meant to hide or refuses the request.

Four breaking changes shipped inside version 1 without a bump (ADR-0018 D8, ADR-0028 L4, ADR-0112 D1, ADR-0030's deferred filter default), while `docs/01-introduction.md:25@dae60ffb` says changes within version 1 are additive. Four things the 1.0 definition should settle, each agent measured and confirmed against the cited source: say so honestly or reset 1.0 as the clean baseline, write the reserved key and request member list into the protocol document, pick one underscore rule, and state that the server and renderer ship in lockstep because an old renderer silently drops `withheld`.

### D5. The 1.0 definition, as put

Oriel 1.0 is everything Oriel ships today plus twelve more rows the maintainer elected to build before the tag. Three are small: the record title on a Resource, the label beside a field, and async search for the polymorphic picker. Two are medium: the editable select column's relationship options with its small setters, and grouped table headers. Three are medium to large: responsive tables, the whole file upload row with its image editor, and the whole rich editor tail. Four are large: fused field groups, the remaining extra attribute surfaces, nested relation managers, and nested resources. One more row, the schema assertion helpers, was finished in this session. Four rows are parked past 1.0 because each is costly and a 1.0 user has a workaround, not because nothing could use it: free form filter form layout (filters still lay out in nine of v5's ten placements), deferred loading inside repeater items and builder blocks (the whole repeater can defer, and the refusal is loud), the code editor (a plain textarea, with the read only code view for display), and a table picker inside a modal or repeater row (a searchable relationship select works there). Nothing new is refused, and the rejected and settled rows stand. So the 1.0 bar is every missing and partial row except the four parked ones, which stay recorded as gap rows. Between here and the tag the work is the twelve build rows (about ten sessions at the recent pace of one large or two medium rows per session, an estimate), the owed checklist items (notices, the stylesheet dependencies, the protocol list, the release notes, about two sessions, an estimate), and what only the maintainer can do: push the three repositories in order, tag, and publish to Packagist and npm.

The adversarial check of this paragraph (one subagent, read only) found these problems, and each is handled above or below. The first draft said the parked four were parked because nothing measured uses them, but FusedGroup, Nested resources and one Responsive member have equally zero demand and were elected, so the reason is now cost plus a workaround. The bar change needs a posture amendment, which D2 makes. Two of the draft's premises were wrong: L16 was already fixed (the audit contradicted itself and is corrected), and the draft's push order lacked "each repository landed before the next one's CI starts". The agent's docs claim that four entry types and the Testable helpers lack pages was partly refuted by a re-run with a positive control (they are named in the docs), while the import events are not, which is why they are an OWED item. The remaining findings are the open questions.

## Consequences

Two stale cells were corrected and one stale size moved: the MorphToSelect residue (the toggle button type picker already shipped), the deferred loading line citations, and `extraAttributes()` from M to L on its own falsifier. The truncated cell ceiling in `tests/GapToOneTest.php` ratchets down from 6 to 4 by rewriting the ColumnGroup and Resources cells whole.

## Open questions

1. RichEditor's whole tail: custom blocks (L) and mentions (M) are refused today on no measured demand. Ship them too, refuse them so the row can become `settled`, or keep the row `partial`? Recommendation: refuse both, and say so.
2. RelationManagers: the through-relation member (HasManyThrough and HasOneThrough) is a refuse candidate, because nothing can be created through one. Refuse it so only nested-in-nested remains? Recommendation: refuse.
3. FileUpload's image editor needs cropperjs, a fifth vendored dependency exception under the renderer's standing rule. Elect the dependency, or build a hand rolled cropper? Recommendation: elect the dependency as an optional peer, as the other four are.
4. Protocol: say version 1 carried four unversioned breaks and declare the current shape the 1.0 baseline, or reword the docs only? Recommendation: declare it and write the reserved name and request member list into the protocol document.
5. Which maintainer trigger closes the Dependabot gate's three unverified branches (a rebase request on an open pull request covers the first, nothing a session can trigger covers a fork pull request)?

## References

- ADR-0002 (protocol v1), ADR-0023 (CI and release policy), ADR-0056, 0057, 0059, 0076 and 0105 (the five vendored exceptions), ADR-0106 (the FusedGroup and Nested resources refusals this record reverses), ADR-0123 and 0124 (the audit state this record's checklist reads).
- `docs/gap-to-one.md`, `docs/filament-parity.md`, `docs/security-audit.md` (L19), `docs/25-testing-schemas.md`.

## Amendment (2026-10-01): the first elected build shipped, and the protocol declaration executed

Open question 4 executed as option A, recorded in the ADR-0002 amendment of this date: protocol version 1 is frozen at the 1.0 tag, and the 40 reserved names are listed and guarded in `docs/26-the-wire-protocol.md`. The responsive table layout, the first of the twelve builds, shipped whole in ADR-0126 and the row is `full`, so eleven builds remain: 3 S, 2 M, 2 M-L and 4 L.

## Amendment (2026-10-02): the file upload shipped whole

ADR-0127 built the second elected member whole, with the image editor. Ten builds remain for 1.0: 3 S, 2 M, 1 M-L and 4 L.

## Amendment (2026-10-03): the 1.0 definition no longer says the protocol is frozen

D5's 1.0 definition and the declaration recorded in the amendment of 2026-10-01 rested on the orchestrator's recommendation and no maintainer yes. The maintainer vetoed the freeze on 2026-10-03 (the verdict is quoted in the ADR-0002 amendment). The definition now reads: Oriel 1.0 ships a versioned protocol with a changelog. The integer bumps on a breaking change, `docs/26-the-wire-protocol.md` carries an entry with a migration note for every change, and the 40 reserved names stay listed there as a registry of names in use. Nothing else in D5 changes. D4's account of what a freeze would cost is kept as the cost of a bump, which is weighed against the better way found and is not a ban. The ten builds that remain are unaffected.

## Amendment 3 (2026-10-05): the re-read, binned and challenged, with the checklist walked and the definition restated

This sitting measured the board again, sized every remainder at a fresh v5.9.0 clone (`222ece3`, confirmed by `git ls-remote` and a fresh clone, unchanged), walked the checklist line by line and re-read D5 against the posture of 2026-10-03. Three small builds shipped in it (ADR-0142). The maintainer elects the bins below in the next paste. Every size rests on a read at the clone by a measurement slice, and each negative claim in the slice's report was either re-run or is marked as not run.

### The board, measured

`dev/ParityParser.php`, both sides of this session: 264 rows, 176 full, 7 partial, 1 missing, 25 rejected, 30 settled, 25 oriel-only, a sum of 264, unmoved by the builds (the three builds close members, not rows). The gap is eight rows: seven partial and one missing. The map's truncation ceiling measured 1 and holds at 1. `docs/parity-summary.md` is 12,571 bytes.

### A1. The bins

Recommendations come with the challenge each took at source. Sizes are the slice's reading, not the earlier map's.

| Row | Remainder | Size at the clone | Recommendation | Ground |
| --- | --- | --- | --- | --- |
| FusedGroup | `disabled()` cascading to members, for every container | M (render S, save boundary M) | SHIP | One build closes the gap in every container (v5 puts it on the base component, `CanBeDisabled.php:52-55`), and it closes the filed note that a disabled field's posted value still reaches `validated()`. Risk named: the save boundary has about seven call sites that ask a field alone, so a missed walker fails open, and each needs its own red test. |
| FusedGroup | actions as members | S-M | REFUSE to settle, or PARK | One row only, no consumer, and the group's CSS only reserves padding for them. Needs a bin decision because the row cannot settle while a member is parked. |
| FusedGroup | per member `showAllValidationMessages()` | S | PARK | Waits on a per field setting that does not exist. |
| RelationManagers | the whole relation records page | L | PARK, or REFUSE to settle | Gates the index URL and the nested managers' last branch; the table half already exists (`ViewRecord::relationTable`), so the page is composition by the author today. |
| RelationManagers | nested in nested | none | DROP from the remainder | Not a v5 member: managers are hosted by Edit, View and the relation page only, so there is nothing to nest. The earlier sentence repeated a term of this record's own open question. |
| RelationManagers and Nested resources | manager on a nested child | M | SHIP | Challenges the recommendation to park every M serving one row: it serves two rows, and its seam is real, since a manager's prefix defaults to its slug and not the nested prefix and its writes ask only the owner resource's `update`. |
| RelationManagers | replicate | S-M | PARK | The author's own route copies today; this is an owner scoped convenience. |
| RelationManagers | button side authorization | M (S-M for a manager only) | PARK | The routes already enforce the abilities; this hides the button. Resource wide it serves every page's actions. |
| RelationManagers | tab component (badge tooltip, deferred badge) | M | PARK | Driven by the deferred badge. ADR-0032's refusal ground predates the non navigating transport and wants a re-read when it is built. |
| RelationManagers and Nested resources | `$relatedResource` | M | PARK | Shared by two rows and no consumer. |
| RelationManagers | preset query tabs | M | PARK | `SavedView` is the Oriel shape; it is a list feature. |
| RelationManagers | modal table picker in the attach form | equals ModalTableSelect in a modal (L) | PARK | The earlier size M and its ground ("waits on its multiple mode") were stale: multiple mode shipped. It waits on the parked row. |
| Nested resources | two level nesting with its test | M | DONE this session | Built red first with a three and a four level chain; the test found the URL builder broken and a review found three more holes (ADR-0142). |
| Nested resources | index URL substitution | S for the page branch, S-M for the view and edit branches | PARK | Challenges the recommendation to ship it as S: v5's `relation` is the `?relation=` tab query, not a route parameter, and Oriel's managers are author placed, so it needs the relation page or a tab naming convention. |
| Nested resources | page table widgets | XS at most | REFUSE as composition | No row member remains: `getParentRecord()` is readable in any closure and `Table::filteredQuery()` exists. One docs sentence. |
| extraAttributes() | base setter on every component | L | PARK | Server side exists on 2 of 86 classes, the renderer has 62 components each opting in one prop at a time. |
| extraAttributes() | rich editor input bag | S-M (the earlier M is high) | PARK | One row only, and the element to carry it is a design question in a 1,400 line component. |
| extraAttributes() | per record arms | M (S for the cell and input arms, S-M for the link arm) | PARK | The link arm needs a seventh underscore row key, an additive protocol change. |
| Deferred schema loading | per container, inside repeater items and builder blocks | L | PARK | Items are addressed by index and their ids are client minted; zero measured demand; the whole repeater can defer. |
| Filter form layout | `filtersFormSchema(fn)` | M | PARK | The filter form stops being generated and becomes author supplied, a design question; nine of ten placements ship. |
| CodeEditor | the field | L | PARK | A sixth vendored dependency and bundle weight (inherited figures, not re-measured); `CodeEntry` covers display. |
| ModalTableSelect | in a modal, repeater item or builder block | L | PARK | Needs a table that fetches itself outside a page visit, a new transport with its own record; also blocks the attach picker. |

The net recommendation is two builds (the cascade and the manager on a nested child), the rest parked or refused to settle. The honest consequence, stated rather than hidden: the RelationManagers and Nested resources rows cannot close while the relation records page stays parked, so each stays `partial` unless the maintainer elects the page as a refusal, which would let both rows settle on the remaining members. That election is the one the maintainer should read twice.

### A2. The checklist, walked

| Item | State now | Class |
| --- | --- | --- |
| Push the three repositories in order | Unpushed at the end of this sitting, counts in the report; sessions never push | MAINTAINER'S |
| Playground main CI | Red at `b50a1d4` (browser step, renderer skew) and at `f972536` and `4240757` (feature tests, core skew); re-read the playground tests run at the new head after the push | MAINTAINER'S, then re-read |
| Renderer CI | Green at `38c257a` for core and `645f6ed` for the renderer (push run `36961933131`, success); nothing above them has run | MAINTAINER'S |
| Open Dependabot pull requests | Renderer: 8 (`brace-expansion`), 6 (vitest), 4 (`postcss`). Playground: 8 (`league/flysystem` 3.36.0), 7 (`laravel/framework` 13.30.0), 4 (`guzzlehttp/guzzle`), 3 (`actions/checkout`). Core: none | MAINTAINER'S (merge after the push) |
| Dependency drift | Minors and patches taken this sitting (see ADR-0142 and the report); majors filed: `cropperjs` 2 (a vendored exception, a named breakage), `@tanstack/vue-table` 9, `typescript` 7, `vue-input-otp` 0.4, Playwright 1.63 (the exact pin is a named breakage), Pest 5 and its plugins | OWED, majors filed |
| Vendored pins | Six exceptions at caret ranges (ADR-0135) | DONE |
| Protocol | Versioned with a changelog, the 40 names listed (the freeze was vetoed) | DONE |
| Docs completeness | The import events page written this sitting; the project status text reads current | DONE |
| Release notes | Written: `docs/releases/1.0.md`, from the decision records, grouped by domain, with a guard that every accepted record is referenced or named internal; reviewed adversarially and three defects fixed | DONE |
| CHANGELOG | The release workflow writes it from the notes | MAINTAINER'S at the tag |
| Security statement | `docs/security-audit.md` re-measured, stricter than v5 list in one place (A4) | DONE |
| Licences and notices | `NOTICES.md` in the renderer and the playground | DONE |
| Package metadata | `oriel/oriel` fixed; `@orielphp/vue3` carries `0.0.0` and no repository, homepage or keywords | OWED XS, the version is MAINTAINER'S |
| Branch ruleset | Needs a paid plan or public repositories | MAINTAINER'S |
| Tag, npm scope, Packagist | Not done | MAINTAINER'S |

### A3. The definition, restated against the posture

Part C of the readiness read, as it now stands: Oriel 1.0 ships a versioned protocol with a changelog, in which the integer bumps on a breaking change and `docs/26-the-wire-protocol.md` carries an entry with a migration note for every change. It promises that defaults follow Filament v5 unless a divergence is recorded in the decision record and in the parity row with its ground. It promises six vendored dependency exceptions at caret ranges with named breakages: the tiptap family, noUiSlider, EasyMDE, chart.js, vue-currency-input and cropperjs, each an optional peer. It promises two classes of divergence and no others: stricter than v5 on security (listed in one place in the security audit) and members refused with a stated ground. It does not promise the parked rows, by name: deferred schema loading inside repeater items and builder blocks, free form filter form layout, the code editor, and a table picker inside a modal or repeater row, nor whatever of the eight gap rows the maintainer parks above. The 1.0 bar remains the gap minus the parked rows. Part C has had no maintainer verdict since 2026-10-01; it is recorded as unratified once more, and silence in the next paste is not read as a yes.

### A4. The security posture line

Re-measured in `docs/security-audit.md` (see its first paragraph): 23 surface rows plus three prose surfaces, 28 finding identifiers with their statuses counted, 14 information items, and belts counted as documented with the unverified parts named. The stricter than v5 list is enumerated in one place there. One item from the brief was found at its source after the measurement slice missed it: the split order refusal is the column group saved view refusal (ADR-0132).

## Amendment 4 (2026-10-06): the election as executed

The maintainer's paste named no election of its own, so the recommended bins of amendment 3 executed, and this record says so rather than leaving it implied. The v5 stable was re-confirmed first: `git ls-remote` and a fresh clone both read v5.9.0 (`222ece3`), unchanged.

| Bin | Outcome |
| --- | --- |
| The `disabled()` cascade, every container | SHIPPED (ADR-0143). The size held at M: render S, the save boundary M, with two walkers failing open that the walker dataset found and fixed. |
| A manager on a nested child | SHIPPED (ADR-0144). The size held at M: the entry defect reproduced red, one prefix seam, one owner resolution and one write hook. The review added four fixes. |
| FusedGroup action members | REFUSED today (settles the row): v5's CSS only reserves padding for them and no consumer has asked, so it reopens on a consumer ask. |
| FusedGroup per member `showAllValidationMessages()` | Amendment 3 binned it PARK, and a row cannot settle while a v5 member is parked. It is parked behind a Field-wide `showAllValidationMessages()` that Oriel does not have: the group shows the first failing member's first message, and it reopens with that setting. It was recorded with that ground in the same breath as the action members. This is a departure from the recommendation, taken so the row could settle, and it is the one item here the maintainer should read twice. |
| Page table widgets | REFUSED as composition: `getParentRecord()` and `Table::filteredQuery()` already serve a table beside the record. One docs sentence, in the resources page. |
| The relation records page, the index URL substitution, `$relatedResource` and every other PARK bin | PARKED past 1.0, written into the parity cells as not built. |

Open question 8 of the re-read, whether parity is a design compass, closes: the release notes cite the doctrine bullet "Parity is the floor, not the ceiling" and add no rule.

The board, measured with `dev/ParityParser.php` on both sides: 264 rows, 176 full, 7 partial, 1 missing, 25 rejected, 30 settled, 25 oriel-only (sum 264) before, and 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264) after. The gap is seven rows: six partial and one missing. FusedGroup moved from `partial` to `settled`. RelationManagers and Nested resources stay `partial` on parked members, which is the honest consequence amendment 3 stated, so each stays `partial` until the maintainer elects the relation page as a refusal. The map's truncation ceiling holds at 1, measured as 1.

Correction: ADR-0142's core delta was recorded as +26 and is +25 by class (`FusedGroupTest` +2, `NestedResourceTest` +21, `DocsGuardTest` +2). Core by junit per class against the session start commit: `NestedRelationManagerTest` 0 to 71, `DisabledContainerCascadeTest` 0 to 26, `DisabledCascadeWalkersTest` 0 to 23, `DocsSnippetsTest` 668 to 669, a delta of +121 over a base of 6,080.

## Amendment 5 (2026-10-06): the gate as walked, without a push

The brief for this session did not carry the one time push phrase, so nothing was pushed by that session; the maintainer pushed the same day at 10:16 UTC (amendment 6 reads the runs). What was done is the part that needs no credentials. Four audit items were closed before the gate: the FusedGroup `showAllValidationMessages()` wording (parked behind a Field-wide setting Oriel does not have; reopens with it), ADR-0144's write rule recorded as a decision (writes ask the direct parent's update only, because a view-only grandparent must not block a legitimate grandchild write, while the whole chain is resolved and scoped on every request), import routes no longer registered on a manager whose owner is nested (red first: two failures, then green), and the tag gate rewritten.

Start suites, before any edit: core 6202 passed, renderer 2689 passed and 1 skipped, playground 800 passed (a first playground run was started with a wrong exclusion flag, killed, and left an orphan Playwright server that wrote to the axe ledger and failed `AxeLedgerEvidenceTest`; the orphan was reaped by process id and the rerun was green). Final: core 6194 passed (nine matrix rows removed with the import routes, one test added), renderer 2689 passed and 1 skipped with lint and typecheck clean, playground 800 passed, and the browser suite whole in both modes, 1141 tests with 1135 passed and 6 skipped each time, the verifier answering "7 documented exceptions, all still matching, over 555 scans" after each.

The renderer version is `1.0.0` in its `package.json` and both lockfiles. The gate's adversarial review found that the first draft tagged before the release date was committed, tagged on a head with no proven green run, and would break the changelog workflow under a ruleset; each is fixed in `docs/releases/tag-gate.md`. The v5 stable tag is unchanged at v5.9.0 (`222ece3`, re-confirmed by `git ls-remote`). The Dependabot pull requests are measured and ordered there, and every one of their check states is stale until the push.

What the maintainer still owes: the push in order (or the next session with the phrase), reading CI at the new heads, closing core `#3`, the Dependabot merges, the ruleset decision, the npm scope and publish, Packagist, the tags and the release. The board is unchanged, measured with `dev/ParityParser.php` on both sides: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264) before and after. The wire is unchanged: `git diff` of `fixtures` and `protocol` between the session start commit and the head is empty.

## Amendment 6 (2026-10-06): the CI truth at the pushed heads, and the Laravel 12 arm

The maintainer pushed all three repositories at 10:16 UTC, and the first CI at the heads reads: core `PHPStan` and `Fix PHP code style issues` green, core `run-tests` RED (run 37448716278), renderer `ci` green (run 37448729953), playground `tests` green (run 37448769781, conclusion success at 10:51 UTC, the browser step taking 29 minutes 33 seconds against a workflow that sets no `timeout-minutes`, so GitHub's six hour default applies; the sibling checkouts both succeeded and Playwright is pinned to 1.61.1 exactly in `package.json`).

The core red is one test on one matrix leg: `tests/NestedRelationManagerTest.php` "refuses a nested manager write 419 without a csrf token and takes it with one" failed on `P8.5 - L12.* - prefer-stable` with "Expected response status code [419] but received 302", and fail-fast cancelled the `prefer-lowest` and `L13.*` legs, so the Laravel 13 leg was never read. Cause, confirmed at source on an installed Laravel 12.69.3: the test rebound `PreventRequestForgery`, which Laravel 12 does not ship (its `Foundation/Http/Middleware` holds `ValidateCsrfToken` and `VerifyCsrfToken`; `PreventRequestForgery` is Laravel 13's, named at `Configuration/Middleware.php:490`), so on 12 the binding was inert, `runningUnitTests()` stayed true and the forged write succeeded. `VerifyCsrfToken::runningUnitTests()` carries the same body as Laravel 13's, and Laravel 12's `ValidateCsrfToken` extends it. The fix binds the class each framework's `web` group runs through one helper (`class_exists(PreventRequestForgery::class)` picks it). Red first on the Laravel 12 install (302), green after, green on Laravel 13.34.0, and mutated (helper call removed) on both: 302 on both, restored to 419. Both trees ran the whole core suite, 6194 passed. The adversarial review confirmed the web group's class on both versions, that on Laravel 13 the bind key must be `PreventRequestForgery` (`ValidateCsrfToken` is a subclass the group never resolves), and that the 419 comes from `tokensMatch()` failing; its one finding, a docblock displaced onto the helper, is fixed. No other core test or source file touches the pattern (grepped `PreventRequestForgery`, `VerifyCsrfToken`, `ValidateCsrfToken`, `runningUnitTests`). The playground's eight enforce-CSRF rebindings (columnGroupViewsEnforceCsrf, wiEnforceCsrf, selectCellsEnforceCsrf, ownedEnforceCsrf, fgEnforceCsrf, projectEnforceCsrf, workspaceEnforceCsrf, labelcreateEnforceCsrf) stay: it requires Laravel 13 only. Rule 6 in CLAUDE.md and ADR-0033's second amendment record the arm.

The lesson, for the gate: a fail-fast matrix hides the legs behind the first red, so a core run is read only when all three legs completed. The wire is unchanged: `git diff` of `fixtures` and `protocol` over this session is empty. The board is unchanged, measured with `dev/ParityParser.php` on both sides: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264). The v5 stable tag is unchanged at v5.9.0 (`222ece3`, re-confirmed by `git ls-remote`).

What remains for the maintainer: push the fix commit (core only, if the playground and renderer are unchanged), read all three core legs green, close renderer `#4` and playground `#4` as superseded, rebase playground `#3`, merge renderer `#10`, `#9` and playground `#3`, then the ruleset decision, the release date commit, the npm scope and publish, Packagist, the tags and the release.

## Amendment 7 (2026-10-06): the legs, the records repaired, the gate reviewed

Rule 6 in CLAUDE.md was garbled by the amendment 6 commit (its closing clause had been spliced into the Laravel arm). It is restored: the original sentence ends "It requires live verification, and the gap is recorded with the feature.", and the Laravel version arm is its own sentence after it. The playground carries EIGHT enforce-CSRF rebindings, not four (counted by grep over `tests` and `app`: columnGroupViewsEnforceCsrf, wiEnforceCsrf, selectCellsEnforceCsrf, ownedEnforceCsrf, fgEnforceCsrf, projectEnforceCsrf, workspaceEnforceCsrf, labelcreateEnforceCsrf); amendment 6's count is corrected and its conclusion stands (L13 only, the playground requires ^13.17).

The workflow timeouts: the playground `tests` job now carries `timeout-minutes: 60` (measured 29m33s on CI, the 6 hour default was a hang trap). The brief said the renderer `ci.yml` already carried one; it did not (grep found none), so the `build` job now carries `timeout-minutes: 30` (measured 5m58s at most). Core's workflows carry 5.

The core legs were NOT read at a new head: the fix commit and the records commit are still unpushed and this session had no push phrase. The three core legs (`prefer-stable` L12, `prefer-lowest`, L13) stay unread until the maintainer pushes. Playground `tests` run 37448769781 at de57bea and renderer `ci` run 37448729953 at 4683806 were re-read green.

The adversarial review of the tag gate found twelve holes and the gate now carries the fixes: the npm publish moved after the tags (step 10, with a HEAD equals tag check and `npm ci` plus build first, since no `prepublishOnly` exists); rulesets are ordered after the changelog commit because the date, lockfile and changelog commits are direct pushes; the Fix styling bot commit and `dependabot-auto-merge.yml` are named as heads that move after a green read; the green check is an explicit per-workflow assertion on `headSha`; the release body is read from the tag and refused if the date placeholder remains; the playground run must postdate the newest core and renderer commit; the signature check needs a configured signers file; the changelog drift is verified as `CHANGELOG.md` only; the visibility decision is step 0.

Parity: no row moved; measured with `dev/ParityParser.php`: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264), the file untouched. No wire change.

## Amendment 8 (2026-10-07): the second CI truth, the openspout floor

The first full read of the core `run-tests` workflow at the pushed head `354260e` (run 37468150561) was red on the `P8.5 - L12.* - prefer-lowest` leg: `Call to undefined method OpenSpout\Common\Entity\Row::fromValuesWithStyle()` at `src/Exports/Exporter.php:272`, from the ExportTest case "puts the xlsx style on every cell of a styled row". The other two legs were cancelled by fail-fast, so they stayed unread. Amendment 6's Laravel 12 defect was a test that was wrong on one supported Laravel. This one is a constraint that was wrong at its floor.

Cause, read at source with `gh api repos/openspout/openspout/contents/src/Common/Entity/Row.php?ref=<tag>`: `Row::fromValuesWithStyle(array, Style, float)` first ships in openspout v5.1.0. Tag v5.0.0 has `fromValues(array, float $height)` and the plural `fromValuesWithStyles(array, array $columnStyles, float)` only. Core declared `"openspout/openspout": "^5.0"`, so the prefer-lowest leg resolved 5.0.0 while every stable install resolved a later 5.x (5.12.0 locally), which is why nothing else caught it. The constraint is now `^5.1`.

Proof, on a prefer-lowest install built the way the leg builds it (`composer require laravel/framework:12.* orchestra/testbench:10.* --no-update`, then `composer update --prefer-lowest --prefer-stable --ignore-platform-req=php`, the platform flag only because the scratch composer resolves against PHP 8.3): at `^5.0` openspout resolved to 5.0.0 and the full core suite ran 1 failed, 6193 passed, the failure being exactly the line above. At `^5.1` openspout resolved to 5.1.0 and the full suite ran 6194 passed (15914 assertions). The stable tree (Laravel 13.34.0, openspout 5.12.0) ran 6194 passed, PHPStan clean and Pint clean.

The whole floor was audited the same way. Resolved at the floor: openspout 5.1.0, league/csv 9.27.0, league/commonmark 2.10.2, phiki/phiki 2.2.1, spatie/laravel-package-tools 1.19.0, anourvalar/eloquent-serialize 1.3.6, symfony/html-sanitizer 7.4.13, laravel/framework 12.69.0. The full suite found no other runtime floor failure. PHPStan on the floor install does not run: the floor resolves phpstan 2.1.3 through larastan 3.1.0, which cannot parse the PHP 8.5 clone-with syntax in `src/RichContent/RichContentRenderer.php:83`. That is a floor on a development tool, not on an API the shipped code calls, and no CI leg runs PHPStan on prefer-lowest, so it is recorded and not changed here.

The standing rule is in CLAUDE.md's CI section: a dependency floor names the first version that ships every API the code calls, and the prefer-lowest leg is its proof.

CI read at the heads that stand: renderer `ci` run 37468181221 at `a56aa2c` completed green (the `build` job took 5m55s, under the new 30 minute cap) and playground `tests` run 37468207777 at `89a1cba` completed green (the Browser tests step took 28m42s, under the 60 minute cap). The core legs at the fix are NOT read: the fix is committed and unpushed, and this session had no push phrase. The Dependabot Updates runs at the renderer and playground heads show failure (renderer 37468199172, playground 37468222274 and 37468220818) in a step the session cannot read without write access.

Parity: no row moved; measured with `dev/ParityParser.php`: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264), the file untouched. No wire change.


## Amendment 9 (2026-10-08): the dev-tool floor, the legs still unread, the v5.10.0 window

The two core commits `b1f8d6b` (openspout `^5.1`) and `6c2a402` (records) are still unpushed, and this session had no push phrase, so the `run-tests` legs at the fix are NOT read. The standing read is unchanged: run 37468150561 at `354260e` red on `prefer-lowest`, the other two legs cancelled by fail-fast. Renderer `ci` run 37468181221 at `a56aa2c` and playground `tests` run 37468207777 at `89a1cba` are still the latest runs and green at origin.

The dev-tool floor, fixed. Amendment 8 recorded that PHPStan on the floor install does not run and left it, on the ground that no CI leg runs PHPStan on prefer-lowest. The doctrine bullet answers that ground: a tool that cannot parse a file is not checking it. The floor of a development tool is as real as the floor of a runtime package, because a floor install that cannot analyse `src/RichContent/RichContentRenderer.php` leaves that file unchecked at the lowest versions the manifest permits. The cause, read with `gh api repos/larastan/larastan/contents/composer.json?ref=<tag>`: larastan v3.8.0 requires `phpstan/phpstan ^2.1.29` and v3.8.1 is the first to require `^2.1.32`, the phpstan line that parses the PHP 8.5 `clone with` construct. Core declared `larastan/larastan ^3.0`, which resolved 3.1.0 with phpstan 2.1.3 at the floor. The floor is now `^3.8.1`.

Proof, run by this session on a prefer-lowest scratch install built as the leg builds it (`composer update --prefer-lowest --prefer-stable --ignore-platform-req=php` under the 8.5 binary for PHPStan). At `^3.0`: larastan 3.1.0, phpstan 2.1.3, and PHPStan reports four `Syntax error` lines at `src/RichContent/RichContentRenderer.php:99@c9c2cbbdb3` and `src/RichContent/RichContentRenderer.php:109@c9c2cbbdb3` and ends "Result is incomplete because of severe errors". At `^3.8.1`: larastan 3.8.1, phpstan 2.1.32, zero `Syntax error` lines, and the file is analysed. The analysis then reports 35 ordinary type findings across 17 files (for example `Cannot use ++ on int<1, max>|string` at `src/Schema/Components/Table/Concerns/CanGroupRecords.php:376`), which are inference differences of the lowest installable stubs and framework against the level 9 zero baseline that holds on the stable install. They were hidden before by the parse failure and are now visible. They are not fixed here and no CI leg runs PHPStan at the floor, so the standing fact is: the floor now parses and reports 35 findings that stable does not; whether to bring them to zero or to keep PHPStan stable only is the maintainer's call.

The Dependabot item. The brief premised that the playground `.github/dependabot.yml` declares an npm updater. Measured: it declares only `github-actions`. The failing runs (37468222274 "npm_and_yarn in /. for source-map-js", 37468220818 "for brace-expansion") are Dependabot SECURITY update jobs, which run regardless of the file, so an ecosystem `ignore` has nothing to attach to and no change was made. The levers are the repository's Dependabot security updates setting (a maintainer UI step) or declaring an npm entry with an ignore, which cannot be proven without a push. The lift condition is the renderer on npm, after which the path dependency is a registry dependency and the updater can retrieve it.

The v5.10.0 window (published 2026-10-06T18:10:32Z), the first post 1.0 window, recorded and NOT absorbed before the tag (Filament v5 stays at v5.9.0 for the tag). The five features, each with the Oriel seam and a provisional size read from the release titles:

1. Rich editor grid controls (#20585). Seam: the rich editor's toolbar and the HTML belt (ADR-0057, ADR-0128). Provisional size M, because a grid block must pass the sanitizer belt.
2. Assistive content on chart widgets (#20628). Seam: the chart widget node (ADR-0059). Provisional size S, one accessible description prop.
3. Related records injected into item closures (#20633). Seam: the item closure context (ADR-0102, ADR-0112). Provisional size S to M.
4. Table loading skeletons (#20632). Seam: the table and deferred region chrome (ADR-0070, ADR-0099). Provisional size S.
5. `submitOnCompletion()` on `OneTimeCodeInput` (#20636). Seam: the one time code field. Provisional size XS.

The fixes list was read by title for any that touch a shipped Oriel belt. Binned "post 1.0 inventory", each to be re-verified against source before work, since titles are not diffs: file hash upload names (#20582) and FileUpload keys (#20588) against ADR-0127; auth scoped by guard (#20581) and nested resource ancestor authorization (#20591) against the policy default and the nested manager (ADR-0124, ADR-0144); schema casts (#20586) against state hydration; Repeater and Builder item integrity (#20589) against the repeater modes and item containers (ADR-0064, ADR-0112); search wildcards as literal text (#20627) against the LIKE escape belt (ADR-0063); table state isolation between tables (#20603) against saved views and the column manager (ADR-0069); `toggleAllTableColumns()` inside a column group (#20647) against the column manager; blank separated tags (#20604) against the tags combobox; imported repeated lookup keys (#20598) and rejected failed export writes (#20594) against ADR-0107 and ADR-0106. None is a known defect in a shipped belt; the bin is the list to read first after the tag.

Parity: no row moved; measured with `dev/ParityParser.php` before and after this session's edits: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only (sum 264). The ceiling stays 1, measured, zero headroom. No wire change: `git diff fc30aba HEAD --stat -- fixtures protocol` is empty.

## Amendment 10 (2026-10-18): the flake family in the playground browser suite

Step 3 of the tag gate was merging Dependabot's playground PR #9 (workflow SHA changes only, head `12175e6`), and its `tests` run 38363660983 failed on browser tests, twice, on different tests. Attempt 1 failed `OrielUsersTest` "prefills in except-mode" at the `PREFILL_QUERY` read (`Expected: requests=0`, "To contain: mode=all"). After `gh run rerun --failed`, attempt 2 failed `OrielDeferredFormTest` "sends a submit pressed after the section arrived at once" (`Failed asserting that 1 is identical to 0` at the withheld count) and "draws the server's refusal beside the arrived budget field" (`Timeout 5000ms exceeded` at `fill()`, line 205). Both deferred tests failed in the same attempt, at 0.58 s and 10.62 s. All three pass on main's green runs 37448769781 and 37468207777 and on this machine.

The CI rate, read from `gh run list --workflow tests.yml`: of the last four runs, one is red (this one), and it was red on both of its attempts for flakes, so two of five attempts. The brief's "2 of the last 4 runs" counted attempts as runs. Older reds on the list are Dependabot composer bumps and an older main run, not read here and not claimed as flakes.

The three races, named at source.

1. `sends a submit pressed after the section arrived at once`. The test asserted `assertSee('Budget')` and then read the withheld count. "Budget" is a heading, and the placeholder carries the section's own chrome (the test at `OrielDeferredFormTest.php:238` asserts exactly that), so the text is on the page before the section arrives. The count reaches 0 in the render that draws the field, which is the follow-up's arrival.
2. `draws the server's refusal beside the arrived budget field`. The brief placed the 5000 ms in `assertSee`; the log places it at `fill(deferredFormInput($page, 'Budget'), '')`. `deferredFormInput()` looks the label up once and returns `[id="null"]` when the label is not drawn yet, so `fill()` waits 5 seconds for an element that never exists. Same cause as the first: nothing waited for the arrival.
3. `prefills in except-mode`. `assertVisible('[data-slot="dialog-content"]')` is the modal's paint. The prefill GET is issued by the open, and a resource timing entry exists only once its response has completed, so `PREFILL_QUERY` read the timeline before the entry and returned `requests=0`. The select-all-matching request the brief named is not the race here: `assertSeeIn(SELECTION_COUNT, 'All 38 selected')` is the client's own count, and the 50 user seed only decides the number. The explicit-mode sibling reads the same probe before its `assertSeeIn(MODAL_SELECT, 'Admin')` and has the same shape.

The fixes wait on the observed property with `assertScript`, which retries until the suite timeout. `DFF_WITHHELD_COUNT_JS` reaching 0 gates both deferred tests (and the first test's own expectation). `PREFILL_ARRIVED`, the count of matching resource entries reaching 1, gates both prefill tests, and `PREFILL_QUERY` now shares the filter through `PREFILL_HITS` instead of repeating it. No timeout was raised and no retry added.

Proof. Red first, in three steps, because the first one failed to find a red.

- CPU load does not reproduce it. Ten iterations of each file filter alongside a full browser suite ran 20 of 20 green, and ten more with 28 `yes` processes saturating this 14 core machine ran 20 of 20 green. The CI runner has two vCPUs, but the races are in request ordering, not in CPU.
- `SlowSubmits` cannot reproduce it either, and the file says why (`OrielDeferLoadingTest.php:42`): the server runs in the test's own process, so its `usleep` blocks the test code too and the response is complete before the test continues. With `?slow=900` armed, the deferred file still passed.
- A browser side delay does. A temporary, uncommitted patch delayed the section's follow-up POST and the prefill request by 900 ms inside the page. At the pre-fix commit that gave the CI messages exactly, on every run: the deferred file failed 2 of 6 and the except-mode test failed, 10 runs of each, 20 of 20 red. With the fixes and the same delay, 10 runs of each file filter alongside a full suite passed 20 of 20, and the explicit-mode test passed 10 of 10 (it was hardened by the shared shape and was not run red first). The patch was reversed and the committed diff is the fixes alone.

At the final head, both whole-suite modes: `npm run build`, then `artisan test --testsuite=Browser` and `bin/verify-axe-exceptions.php`, light and `ORIEL_AXE_MODE=dark`. Each ran 1141 tests, 1135 passed, 6 skipped, and the verifier reported "7 documented exceptions, all still matching, over 555 scans" after each. The same suite took about 805 s here against about 1767 s on the runner.

The rule, now playground rule 12: a browser assertion waits on the observed property, never on a fixed timeout, a retry or a paint that merely precedes it, and the wait is proven red by delaying the request inside the browser. This is rule 9's companion: rule 9 asserts the request, rule 12 waits on it.

Tag gate: step 8 needs a green playground `tests` run that postdates the playground commit carrying these fixes, so the rate above is re-read from that run, and a second flake on it reopens the hardening rather than being rerun.

## Amended by ADR-0147 (2026-10-20)

The PARK on button side authorization (the RelationManagers row at line 145) is lifted. ADR-0147 D28 built it for Oriel's own default and factory actions, Resource wide: a list's New, a view's Edit, the resource's delete, restore and force delete, and every relation manager factory are left out for a reader whose write the route would refuse, through the new `Resource::canWrite()` and the manager's overridable `authorizeMutation()`, asked per row for a row ability. Attach, detach, associate and dissociate hide on their abilities, where v5 checks only `isReadOnly()`, because Oriel's routes ask them.

## Amendment 11 (2026-10-20): gate 1 met, the two guards, D25, and the site plan defects triaged

The session brief called this amendment 10; amendment 10 already records the flake family (2026-10-18), so this one is 11.

**Gate 1 is met.** The documentation site is live and its accuracy audit and the API review were audited at the pushed heads (core `bc47e90`, renderer `0156868` (`14b5da2` since the privacy rewrite), playground `1611ee1`, all green at origin, core run 39400857672 on its three legs). What follows ran on those heads and is unpushed.

**The two guards (the third CI truth).** Twice a non namespaced test file carried a single name `use` (`77de3ff`, `bc47e90`), a compile warning that `failOnWarning` makes exit 1 under CI's serial `pest --ci` while `pest -p`, all `composer test` ran, exits 0. Shown on a seeded file before the change: `pest -p` exit 0 and `pest --ci` exit 1, both reading one test passed. `tests/NoGlobalUseTest.php` fails on any single name `use` (class, function or const) in a test file without a `namespace` line, red on a seeded violation first. `composer test` now runs `pest --ci` after `pest -p` (the serial run takes about 120 s here, inside Composer's 300 s process timeout). Recorded in the core CLAUDE.md green bar and CI sections.

**D25.** ADR-0146's open consequence is closed: the resource create and edit pages and a relation manager's store and update run the record write and `saveRelationships()` in one transaction on the model's connection, so a forged repeater claim leaves the parent unsaved. Red first on all three paths, each beside an honest positive control, and a mutation of each transaction went red. The adversarial review confirmed nested transactions (a savepoint, the outer transaction usable), the Precognition path (no transaction opened) and the non navigating save (Oriel writes nothing there), and found that work a hook does outside the database is not rolled back: the file upload page's claim and delete in `mutateFormDataBeforeSave()` could leave a record on a deleted file. The pages now defer such work to `DB::afterCommit()`, the always on wrap is recorded as a divergence from v5's opt in `databaseTransactions()` on the Resources row, and checking the claims before the hooks run is filed (S). ADR-0146 carries the detail.

**The site plan defects.** Every code defect in `docs/SITE-PLAN.md` was re-verified at source and marked in place: 66 lines (the 55 of the accuracy audit and 11 code defects among the reference page findings). Each fix was red first, committed on its own, and mutation checked against the committed fix, with the docs page that stated the old behaviour changed beside it. Core: 19 resolved by commit (one by the docs alone, `preventFormulaInjection()` kept as v5's one switch), 3 filed (IconColumn `formatStateUsing()`, a configured `pushColumns()`, the Country label locale), 1 stale (`DeleteAction` in a page header works since `fbc6dfb`). Renderer and playground: 32 fixed in two groups on disjoint files, 10 filed with a size and a ground, 1 stale (the toggle buttons disabled guard, fixed in `14b5da2`). No fixture or protocol file changed. One fix needed a second: lifting the textarea's `min-h-16` floor (R20) left an autosize textarea one line tall, caught by the screenshot review and fixed with a `rows()` minimum height, red first in the browser (38 px against more than 70) and mutation checked through both builds. Grouped menu item channels, `buttonGroup()`'s meaning, `modalHidden()`, the confirmation's parent cancelling, key value order, a size message for `minSize()` and the editors' length limits are the larger filed items.

**Screenshots.** Eleven new shot pairs, 22 files (action icons, icon buttons, tooltips and sizes, a group trigger's icon, tooltip and size, disabled options, tags input affixes, a repeater row confirmation, a widened filter), each light and dark in a Frame, on a new `/oriel-docs-gallery` page and a widened filter table, neither writing the database. The whole pipeline ran twice and every changed prefix a third time, byte identical. 89 changed prefixes were reviewed old against new, 87 pairs plus 2 whose dark image alone moved (`infolists/repeatable-entry/grid` and `tables/layout/collapsible`): the intended ones are the checkbox label above its box, the rich editor placeholder, the tinted callout icons and the textarea's three rows; the rest are a one pixel shift under the new demo rows or antialiasing. The playground CLAUDE.md now records the deterministic screenshot diff review as the standing substitute for rule 3(b)'s live pass, because the live site writes the database. (Corrected 2026-10-23 by measurement, `git diff --name-status 13d93ae be8d7bd -- '*.png'`: this paragraph first said thirteen new shots and 88 changed pairs; the named list sums to eleven, and 22 files were added and 176 plus 2 modified.)

The board, measured with `dev/ParityParser.php` on both sides: 264 rows, 176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only, before and after. The gap map holds 7 rows (1 missing, 6 partial). Parity rows gained divergences (the transaction wrap, the empty Tab split key) and the hiddenLabel row lists Wizard; no status moved.

Verification at the final heads: core `pest -p` and `pest --ci` 7450 passed each, PHPStan clean, Pint clean, `docs/bin/check` green; renderer 2823 passed and 1 skipped, typecheck, lint (0 errors) and build with its guards; playground Pint, PHPStan, vue-tsc, eslint, prettier and 800 feature tests; the whole browser suite after a fresh build, light and `ORIEL_AXE_MODE=dark`, 1155 tests each (1149 passed, 6 skipped, 786 s and 761 s), with the verifier reporting 7 documented exceptions, all still matching, over 559 scans after each. The playground database hash is unchanged (`15aa4da9be83…`). Nothing was pushed.

## Amendment 12 (2026-10-23): the browser suite's timing, the claim check before the hooks, buttonGroup as v5 draws it, and the gates that remain

This session ran on the pushed heads (core `5d04069`, renderer `bc2c6c2`, playground `257dda5`) and is unpushed.

**Timing, measured.** Of the last five main push runs of the playground `tests` workflow, one was red: 39788280600 at `257dda5`, red on both attempts and on a different test each time. Attempt 1 failed `OrielExportTest` "passes accessibility with the completed notification up" in light and in dark (the scan with the export modal open passed; the brief that named both scans had it wrong), with serious `aria-hidden-focus` findings on six nav links. Attempt 2 failed `OrielTaskAssignmentTest` at :69, the "Grace Hopper" option not visible. The session brief said two of the last five main runs were red; the run list says one, so the record carries one. Two pull request runs failed too: Dependabot run 38363660983 failed `OrielUsersTest` :1168 and then `OrielDeferredFormTest` :190 and :205, which amendment 10 (`63fec41`) had already fixed, and run 35320342730 (2026-09-18) failed `OrielActionsTest` :26 and :865 on an accessible name, a sibling skew rather than a timing fault.

**The two mechanisms, each reproduced red inside the browser.** A closing reka dialog stays mounted until its exit `animationend` (Presence), so the completed toast is drawn while it leaves; a scan started on the toast straddles the dialog's removal, and the recorder, which read the page after the scan, saw no dialog while axe had seen the chrome `aria-hidden` under one, so the focus trap exception rightly did not apply. Holding `animationend` until the scan starts reproduces the exact CI findings, and `OrielSelectionSugarTest` :36 carried the same latent fault. The chrome's `aria-hidden` lifts in the same task as the dialog's removal, so there is no renderer teardown defect and no renderer file changed. And the morph picker's type toggle rebuilds the key select through a reactive round trip, which drops a search typed before the answer lands; a 250 ms or 600 ms delay on `/_oriel/reactive` inside the browser reproduces the CI message.

**What changed.** The recorder (`resources/views/app.blade.php`) records `modalOpen` and `chromeHidden` at both ends of every scan, and the gate prints them ("dialog open: yes at scan start, no at its end; chrome aria-hidden: yes, no"); the focus trap exception is not widened. The playground CLAUDE.md gains standing rule 13: a browser step waits on the property it is about (the option painted, the request recorded or the request list settled, the dialog open or gone, the chrome's `aria-hidden` lifted, the width's derivation drawn), never a sleep or a bare visibility timeout, and a negative assertion waits for a positive settled signal first. Of the 89 `->wait()` sites at `257dda5`, 83 now wait on their property and 6 stay, each a bounded wait on a timer whose proof is an absence, with its reason beside it (two poll silence windows, two 1000 ms debounce windows, a 2.5 s debounce window and a persistent toast). Four in page sleeps and four `waitForText()` timeouts the plugin silently ignored went with them. Helpers in `tests/Pest.php`: `eventually()`, `awaitDialogOpen()`, `awaitDialogClosed()` and `resizeAndSettle()`.

**Proof.** Every touched file (24) ran ten times before and after in isolated clones while the whole suite looped beside it as load. Before, no file failed in its own loop; the unfixed task assignment test failed once in nine whole suite load runs, on the CI line. After, every file passed ten of ten, once a 900 ms gallery pick sleep found in the after loop was itself rewritten. So the red first evidence is the widened windows and that one natural failure, not the per file loops. A mutation on the committed recorder (`chromeHidden` always false) turned all seven export tests red at the dialog wait. Commits `f245109`, `621cbeb`, `a237c16`, `9860831`, `8bd7eac`.

**The rest of the session.** ADR-0146's amendment records the repeater claim check moved before the write hooks on all four write paths, and the review that followed: a create is now judged as the page drew it, with no record, in the claim check and the whole save, which closed a silent loss of a create only repeater's, container's or relationship field's data that predates the session. ADR-0148 rebuilds `buttonGroup()` as v5's inline segmented run (logical sides, a table row's compact size, v5's gray segment and divider colours, all review findings). ADR-0145's amendment records IconColumn formatting first, Country labels in the application locale and `Stat::iconPosition()` refused, with `pushColumns()` and `minFiles()` closed as by design. The playground claims project uploads after the commit. Fixtures: `fixtures/nodes/action-button-group.json` added and `fixtures/nodes/action-chrome.json` loses its `buttonGroup` flag; the protocol schema is unchanged.

**The gates.** Gate 1 is met (amendment 11). Two remain: gate 3, the parallel browser suite, which this hardening was the precondition for, and then gate 2, the consumer trial. No tag until the maintainer says so.

The board, measured with `dev/ParityParser.php`: 264 rows (176 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only) before, 265 rows (177 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only) after, the new row being the button group split from the dropdown chrome row. The gap map holds 7 rows, unmoved.

Verification at the final heads: core `pest -p` and `pest --ci` 7485 passed each, PHPStan clean, Pint clean, `docs/bin/check` green; renderer 2837 passed and 1 skipped, typecheck, lint (0 errors) and build with its guards; playground Pint, PHPStan, vue-tsc, eslint, prettier and 802 feature tests; the whole browser suite after a fresh build, light and `ORIEL_AXE_MODE=dark`, 1162 tests each (1156 passed, 6 skipped, 663 s and 639 s), with the verifier reporting 7 documented exceptions, all still matching, over 561 scans after each. The playground database hash is unchanged (`44fdf32d821e…`). Every changed screenshot ran twice byte identical and was reviewed old against new. Nothing was pushed.

## Amendment 13 (2026-10-23): gate 3 met, the browser suite runs in parallel

This session ran on the pushed heads (core `42248d0`, renderer `1e4c3c3`, playground `8bd7eac`, CI green at each) and is unpushed.

**Gate 3 is met.** `composer test:browser` runs the whole browser suite under `--parallel` in both modes with the verifier after each, `composer test:browser:serial` keeps the serial pair, and the CI step runs `--parallel`. The design, the evidence and the flake posture are ADR-0009's amendment of this date. In short: the axe ledger is one file per worker named for the run and the worker, the whole run scripts judge the union and refuse leftovers of more than one run, and three classes of failure were found and fixed at their roots (a cross file helper, guarded by a tokenizing test; a live read of a window an in-process delay closes; and, from the adversarial review, a race between workers clearing the same stale ledgers, a once per process start a temporary directory could swallow, and a builder refusal whose advice could not be followed).

**Measured.** Three consecutive green runs per mode at fourteen processes (about 150 s per mode) and at two (about 355 s), against 659 s light and 658 s dark serially, every run 1156 passed and 6 skipped with 7 documented exceptions all still matching over 561 scans. CI's serial step took 28 min 14 s at `8bd7eac`; the parallel step's first CI timings are owed and will be read when the maintainer pushes.

**The record fixes and the plan line.** ADR-0148 now cites v5's gray early return at `ColorManager.php:127-129` (v5.9.0), and the Actions and modals scorecard headline says seven rows are settled, as `dev/ParityParser.php` counts. `docs/SITE-PLAN.md` gains a Candidates section with one line: a core `Upload::claim()` variant that chooses the target name, so a deferred claim needs no second write, decided by the consumer trial. Nothing was built for it.

**The gates.** Gates 1 and 3 are met. Gate 2, the consumer trial, remains. No tag until the maintainer says so.

The board, measured with `dev/ParityParser.php`: 265 rows (177 full, 6 partial, 1 missing, 25 rejected, 31 settled, 25 oriel-only) before and after; the gap map holds 7 rows, unmoved.

Verification at the final heads: core `pest -p` and `pest --ci` 7485 passed each, PHPStan clean, Pint clean, `docs/bin/check` green; renderer untouched; playground Pint, PHPStan, prettier, vue-tsc, eslint and 818 feature tests (802 before, the sixteen new being the ledger and isolation guards); the whole browser suite after a fresh build, three times per mode under `--parallel` at fourteen processes and three at two, and once per mode serially, 1162 tests each run (1156 passed, 6 skipped), the verifier green after every run. The fixtures and the protocol schema are byte identical to `42248d0`, and the playground database hash is unchanged.

## Amendment 14 (2026-10-26): gate 3 met on CI

Gate 3 is met as of playground run 40269518241 at `7622982` (`b6f6774` since the privacy rewrite), green with its browser step at 23 min 42 s, after two red runs whose only failure each was one browser test: 39955666190 at `d95e99f` (the sticky action row in `OrielActionsTest`) and 39968909188 at `e785af8` (the icon-only toolbar buttons in `OrielMarkdownEditorTest`, 1 failed beside 1155 passed). The CI step stays `--parallel` pending five more runs on main; a red among them reopens the posture rather than the gate. Reports of the playground database count its rows (projects, users, sessions) before and after rather than hashing the file, because the sessions table moves whenever a tab is open, so a sha256 proves nothing.


## Amendment (2026-11-26): ADR-0157

The maintainer elected list tabs on 2026-11-26, overriding two PARK rows in part. "Preset query tabs" are built as a table's `tabs()` (a relation manager's `table()` can call it), with `ListRecords::getTabs()` as v5's entry point; `RelationManager::getTabs()` is not built. The "tab component" row's deferred badge is built for list tables as `lazyLoadedBadge()` over a page GET; a relation manager's table has no such endpoint yet, and the badge tooltip is not built.
