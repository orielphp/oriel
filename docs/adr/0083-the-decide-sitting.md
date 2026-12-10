# ADR-0083: The DECIDE sitting

Date: 2026-09-18
Status: accepted

A DECISION SITTING, between positions 3 and 4 of the 1.0 gap sequence. The decidable subset of the gap map's DECIDE rows, put to the maintainer in one pass with every ground re-derived at source. Four verdicts, two of them shipped whole in the same session, and three false claims found in this project's own records on the way.

## Part 0 — the ground

Baseline: `oriel` and `oriel-playground` at `origin/main`; `oriel-vue3` **one commit ahead** (`6e2307d`), so the exception applied and its suite ran at session start (85 files, 1560 passed, 1 skipped). `6781749`'s CI landed green (push run `35319903743`). Filament v5 re-confirmed current stable at **v5.8.2** (`7f52d19e35887ffda6cd63754a3cb19898fdaab5`) on a fresh clone rather than inherited.

**One thing to flag on the push order.** Playground `b50a1d4` and renderer `6e2307d` carry the same commit timestamp, and the playground one is pushed while its renderer sibling is not. The recorded order is renderer before playground.

## Part 0b — the Yerd listener, and the standing note was wrong in both directions

Sessions had been recording that Chromium cannot reach the playground while curl can. Diagnosed and **fixed**, and the cause is that **`:8443` is the wrong address**.

- `yerd status` reports `https 443 → 8443 (redirected)`. `nc` to `127.0.0.1:443` succeeds and `127.0.0.1:8080` succeeds; `127.0.0.1:8443` **times out** — a drop, not a refusal — although `lsof` shows `yerdd` listening there. So the port both CLAUDE.mds named as the site is the one address that does not work. curl on `https://oriel-playground.test/` returns 200 three times of three, and Chromium loads it; Chromium on `:8443` returns `net::ERR_CONNECTION_TIMED_OUT`.
- Separately and also real: the Yerd resolver answers `.test` with an AAAA `::1` as well as an A `127.0.0.1`, while `yerdd` binds **IPv4 only** and the pf redirects are `inet` only, so `::1` is `Connection refused` on 443, 8443 and 8080 alike.
- The other half of the standing note is false too: `http://oriel-playground.test` returns **301**, not the connection refusal recorded as "reads exactly like a dead site".

The canonical URL is `https://oriel-playground.test/`. Both renderer and playground CLAUDE.mds are corrected.

## The four verdicts

Every ground below was re-derived at source before the sitting, because the map's own cells for these rows are truncated mid-sentence by its generator. Two of the four re-derivations changed what was being voted on.

### D1 — `extraAttributes()`: **RAW**

**Elected against this session's recommendation of a bounded whitelist**, and the override is recorded because the argument against it was the strongest evidence the sitting produced.

**What v5 does, measured.** Eighteen setters across roughly fourteen distinct DOM landing points — the row's "nine carrying surfaces" undercounts. The bag is raw and unescaped by design: `getExtraAttributes()` folds every entry through `->merge(…, escape: false)` (`support/src/Concerns/HasExtraAttributes.php:45`), and Laravel's `ComponentAttributeBag::__toString()` emits `' '.$key.'="'.str_replace('"','\\"',trim($value)).'"'` — attribute **names** verbatim, never filtered.

**Proved by execution** rather than by reading, against Laravel 13.19.0: a bag carrying `onclick`, `onerror`, `class`, `style`, `x-data` and `srcdoc` emits every one of them, on BOTH the escaped and the unescaped path, with zero names dropped. Escaping touches values only; **the attribute name is the sink**, so no amount of escaping bounds this channel.

v5 says so itself, twice. A security comment repeated at sixteen setter bodies (`HasExtraAttributes.php:21-22`, *"Never pass unsanitized user input as attribute names or values"*), and its shipped security documentation (`filament/docs/09-advanced/06-security.md:126`): the methods *"render their values into HTML without escaping. This is by design"*, the stated reason being Alpine.js directives and Livewire attributes.

**What the verdict costs, stated rather than glossed.** This becomes the **first wire-to-DOM-attribute channel in the codebase**. Today `OrielNodeRenderer.ts:132-137` drops every wire prop the resolved component does not declare, which is precisely the property ADR-0077's ELECTED component hatch rests on (*"wire props the component does not declare are dropped before they can fall through as DOM attributes"*, `0077:83`, proved by its probe 5 at `0077:127`). A bag inverts that by construction: its purpose is to spread unfiltered keys onto an element, and the declared-prop filter works on the prop NAME, never on the keys inside it. The two attacks ADR-0077's probe 2 measured surviving even a wide sanitizer belt — a fixed-position full-page overlay, and exfiltration by a `background: url()` request — become reachable with no belt at all, and `src/RichContent/AlignmentClassSanitizer.php:17-23@c3ca9aa7dd` records that Oriel already refused v5's `style` permissiveness once, deliberately.

The threat model does not forbid it: the author is trusted by design (`security-audit.md:27`) and the bag travels outbound, which is author-shaped. What changes is the blast radius of any FUTURE defect that lets a reader claim reach an outbound prop, because until now no such defect could have become an XSS by construction.

**Consequences the building session owes.** The `security-audit.md` outbound-sinks table gains a row when the channel ships, and this record's D1 is the trust statement it will cite. The work is **M and FILED**: the renderer's prop filter makes a bag a per-adapter opt-in rather than a protocol one-liner, and at least six of roughly fifty registered types have no single root element for one to land on.

**Two premises of the row itself were refuted at source and are corrected on it.**

1. `filament-parity.md`'s cell said the channel *"carries no executable source, so it is the low-risk member of the escape-hatch family"*. **False.** `onclick` is a key/value HTML attribute and is executable source.
2. *"Raw `class` defeats the theme and retires the pinned-class guarantee"* — **refuted by measurement.** The guarantee is about the RENDERER's own class literals surviving into `dist` for the consumer's `@source "../dist"` scan; an author's class does not touch it. A probe wrote a static class literal into a consumer's own PHP and the consumer's Tailwind **generated it** (`.bg-fuchsia-700{background-color:var(--color-fuchsia-700)}`), while a computed sibling in the same file was **not** generated — the static one being the positive control that the scan reached the file at all. The renderer's own scan was confirmed working through the `file:` symlink in the same run. The real `class` cost is narrower and worth carrying instead: an author class merges with the adapter's own utilities and collisions resolve by stylesheet source order, not by attribute order.

### D2 — the Wizard's completion controls: **port them as label setters**

**Elected against this session's recommendation of a refusal.** `Wizard::submitLabel()` and `Wizard::cancelLabel()` shadow the enclosing form's, rather than v5's Action-or-HTML slot. **S, FILED.**

**What the re-derivation found, and it refines the map's own correction.** v5's setters are typed `string | Htmlable | null` (`schemas/src/Components/Wizard.php:243,250`) and render through `<?= e($this->getSubmitAction()) ?>` (`:525,540`). So the declared contract is a **pre-rendered HTML slot**; an Action satisfies it only because `Action implements Htmlable`. The map's "the refusal ground DISSOLVED" is half right: v5 does accept an Action, and the setter is still an HTML slot rather than an Action slot. Both branches were already refused by shipped Oriel doctrine — the string branch by ADR-0077 D1, the Action branch by the `modalSubmitAction()` refusal whose thrown message already names the alternative (`src/Schema/Concerns/CanOpenModal.php:190@696f1e40`). The verdict takes neither branch: what ships is the label, which is the want underneath both.

**The question was already half-answered in shipped code, and no record knew it.** `OrielWizard.vue:343-345` draws the wizard's submit from the enclosing form host — `{{ host?.submitLabel.value }}` — with the doctrine written in a source comment at `:337-341`. So `Form::submitLabel()` (`src/Schema/Components/Form.php:69`) already reaches a wizard's submit today. A `Wizard::submitLabel()` therefore has to be a shadow with a defined precedence, which is the design the building session owes. Oriel's `Form` has **no** cancel control at all, so `Wizard::cancelLabel()` needs a control to label as well as a word for it.

**`hiddenHeader()` is re-sized XS → XS-S, and the reason is an accessibility trap.** The map priced it as one `propUnless` plus one `v-if` on the step strip. Measured, a bare `v-if` is wrong: every panel is named by its step button (`OrielWizard.vue:308`, `aria-labelledby="buttonId(step.id)"`), which lives inside the strip, so removing it leaves a dangling idref on every panel — the `aria-valid-attr-value` / `noId` class the axe-incomplete gate exists to catch. The correct shape keeps the buttons and hides them visually.

**One member no record names:** v5's Wizard also carries `alpineSubmitHandler()` (`:325`), a raw JS string, which is the JS-expression row's own standing refusal.

### D3 — `CheckboxColumn`: **ship it, and give both editable boolean controls a `name`**

**Elected past this session's recommendation**, which was the column alone. **S-M, FILED**, because the second half touches shipped `ToggleColumn` markup.

The capability ground re-verified whole at v5.8.2: both columns extend `Column`, implement `Editable` and `HasEmbeddedView`, pull `CanBeValidated` and `CanUpdateState`, and run the identical `setUp()` body (`tables/src/Columns/CheckboxColumn.php:14-31`, `ToggleColumn.php:22-40`). The delta is the drawn control plus `HasExtraInputAttributes` against `HasToggleColors`/`HasToggleIcons`.

**One correction shrinks the prize and is what earned the second half of the verdict.** v5's `CheckboxColumn` is a genuine native `<input type="checkbox">` (`:82-98`). **Neither** Oriel primitive is native: reka's `SwitchRoot` and `CheckboxRoot` are both ARIA-emulating `<button>`s, and each emits its hidden native input only when a `name` prop is supplied, which Oriel passes nowhere. So porting the column alone would buy the role announcement and the keyboard contract (`role="checkbox"` with a `mixed` state available and Enter a documented no-op, against `role="switch"`, boolean-only, Enter toggles) and would leave the native-participation gap open on both controls. The verdict closes both.

Build sites confirmed exact at the map's own line numbers: `OrielTableEditableCell.vue:399` (type guard) and `:418` (template branch). The Vue control is pure reuse of the `ui/checkbox` primitive the form field already uses; the PHP needs one new final class, because the Column hierarchy is not the Field hierarchy.

### D4 — the two XS carve-outs: **both ship, this session**

`constraintPickerColumns()`/`constraintPickerWidth()` on the rule builder, and `modalClickThrough()`. Both are built and are the subject of the next section.

## `modalClickThrough()` was never blocked, and two records said it was

**ADR-0082:72 and `filament-parity.md:243` both state a false blocking claim.** They file `modalClickThrough()` alongside the two modal attribute bags as blocked on the `extraAttributes()` DECIDE. It has nothing to do with any attribute bag. Measured at v5.8.2: the setter is `bool | Closure | null` (`actions/src/Concerns/CanOpenModal.php:105-107`), and the render is five plain behaviours plus a class — `aria-modal="false"` (`support/resources/views/components/modal/index.blade.php:130`), `isScrollLocked: false` and `shouldRestoreFocus: false` (`:136-137`), the `fi-modal-click-through` class (`:164`), the overlay element skipped entirely (`:168`), the focus trap skipped (`:186`) — plus close-by-clicking-away silently disabled (`:87-92`). The `$extraModalOverlayAttributeBag` on that page sits at `:171`, **inside the branch this flag skips**, which is the likeliest source of the misreading.

The consequence is not cosmetic: the sitting was convened on the premise that the `extraAttributes()` verdict was worth three rows at once, and it is worth two. `Modal chrome tail` could not have reached `settled` on that verdict however it went.

**Shipped.** `modalClickThrough()` is one flag in `CanOpenModal` and one prop in `OrielModal.vue`, and every behaviour it turns off is reached by ONE reka prop, because reka gates all five on the dialog root's own `modal` flag: the overlay is `v-if="rootContext?.modal.value"` (`DialogOverlay.vue:27`), the body scroll lock lives inside that overlay (`DialogOverlayImpl.vue:19-20`), and `DialogContent` branches to `DialogContentNonModal`, which sets `:trap-focus="false"` (`:40`) and drops the `useHideOthers()` its modal sibling calls (`DialogContentModal.vue:20`). **No vendored file is touched.**

**Two deliberate departures from v5.** reka never writes `aria-modal` at all, where v5 writes `aria-modal="false"`; an absent attribute and an explicit false say the same thing to assistive technology, and writing one would mean editing a vendored file to contradict nothing. And focus restore is suppressed at the content rather than at the root, because reka restores it from `FocusScope` regardless of trapping and only a prevented `closeAutoFocus` stops it (`FocusScope.vue:226-227`).

**One structural note worth keeping.** v5 needs `fi-modal-click-through { pointer-events: none; }` on the modal root with `pointer-events: auto` back on the window (`support/resources/css/components/modal.css:143,170`) because its window container is `fixed inset-0`. reka's non-modal content is sized to itself and has no full-screen container, so the page is reachable everywhere the card is not, with no pointer-events dance at all. The card's own treatment — a ring and a shadow — is what v5 gives its window on the same line, so the visual result matches rather than diverging.

## The constraint picker's two levers

**Two corrections to the map's account of v5.** There are **two independent pairs**, not one: `constraintPickerColumns()` on the form component (`query-builder/src/Forms/Components/RuleBuilder.php:188`, delegating to the `Builder` it extends) and **both** on the table filter (`tables/src/Filters/QueryBuilder.php:287,324`), which forwards them into that builder at `:52-53`. The field has no `constraintPickerWidth()` at all. And at the author-facing door the width is `string | Closure | null`, **not** a `Width` enum.

**Oriel's citations were exact and its "rides a shipped mechanism" framing was half true.** The PHP vocabulary genuinely rides — `GridVocabulary::normalizeColumns()`, the `Width` enum, and v5's own derivation of an undeclared width from the largest column count. The RENDERER half does not: the Builder's block picker (`OrielBuilder.vue`) and the rule builder's constraint picker (`rulebuilder/OrielRuleList.vue`) are different components, and Oriel's `RuleBuilder` deliberately does not extend its `Builder` (its own docblock says why, on the ADR-0043 nesting guard), so v5's one-line delegation is unavailable. What shipped therefore includes a small extraction: the picker width map moves from inside `OrielBuilder.vue` to `lib/pickerWidth.ts` and both menus read it, which is the only thing that keeps two pickers speaking one PHP enum.

Both levers sit on the field and on the filter. Putting the width on the field is a deliberate divergence from v5, and it is forced rather than chosen: the field is the node that serializes the prop.

**Rule 3(c) is satisfied on the Builder's own precedent rather than on a fresh guess.** That picker is where a geometry assertion has already been the WRONG geometry once, passing a track-count and max-width check while the painted menu was ~128px wide and its label wrapped to three lines inside the first track. So the browser assertions here are the width a TRACK paints, the width the PANEL paints, and the label's position above the grid, in both modes, with the open menu as its own axe target.

## What shipped, and what is filed

| Verdict | Outcome |
| --- | --- |
| D1 `extraAttributes()` RAW | FILED at M. Owes a `security-audit.md` sink row when built. |
| D2 Wizard label setters | FILED at S, with `hiddenHeader()` re-sized XS-S beside it. |
| D3 `CheckboxColumn` plus `name` on both controls | FILED at S-M. |
| D4 `constraintPicker*` | **SHIPPED.** |
| D4 `modalClickThrough()` | **SHIPPED**, and its blocking claim corrected in two records. |

## Rows

- **Custom constraint authoring** — `missing` to **`settled`**. Its authoring half was refused on 2026-09-17 and its presentation half ships here, so every v5 member is now built or refused on a stated ground.
- **Modal chrome tail** — stays `partial`, on the two attribute bags alone now that `modalClickThrough()` is built and its false blocker corrected.
- **Action trigger chrome** — stays `partial` on `extraAttributes()`, now BUILD rather than blocked.
- **`extraAttributes()` passthrough** — stays `missing`, re-binned BUILD at M with the verdict on it.
- **Wizard** — stays `partial`, re-binned BUILD at S.
- **CheckboxColumn (editable boolean)** — stays `partial`, re-binned BUILD at S-M.

The gap map's DECIDE list falls from ten rows to six, and all six that remain are the session-shaped ones this sitting excluded by name: container-level `relationship()`, the closure data source, cursor pagination, the action modal's reactive scope, the View page, and resource-page widgets. The last two are one question and belong to position 8.

**The map's own census was stale and is corrected with them.** It read "45 BUILD, 11 DECIDE" over 56 rows; measured after ADR-0082 it is 36 BUILD, 10 DECIDE over 46, with the anchor/tail split 34/12 rather than 36/20. Those tallies are guarded nowhere, which is why they rotted; the guarded line (the gap total) was correct throughout.

## Corrections to this session's own brief

Three, each found by following a citation rather than trusting it.

- **`Actions::make() sticky()/fullWidth()` was presented as a live candidate and is already closed.** The row reads `settled` in the inventory, is absent from the map's tables, `Flex::sticky()` ships at `src/Schema/Components/Flex.php:126`, and `fullWidth()` was refused as redundant at ADR-0082:71. It dissolved before the sitting rather than in it.
- **"Worth three rows at once" is worth two**, for the `modalClickThrough()` reason above.
- **The three rows are not symmetric.** `Action trigger chrome` and `Modal chrome tail` are `partial` rows held short of `settled` by a named member; the `extraAttributes()` passthrough row is `missing` and IS the decision's subject rather than a co-equal victim of it.

## Amended by ADR-0146 (2026-10-20)

The correction at line 124, that `Actions::make() sticky()/fullWidth()` was already closed, no longer holds for `fullWidth()`. `sticky()` still ships on Flex and `Actions` inherits it, and the review's D26 built the row itself with `fullWidth()` on it, replacing the ADR-0082 refusal this record repeats (ADR-0146 D26).
