# ADR-0049: The display long tail, and the leaf fields

Status: accepted (2026-07-31)

## Context

Item 2 of the third parity election, the bundle its own preamble described as carrying "the best rows-per-session ratio in the document, and every one of them sits on a renderer seam Oriel owns outright". The scope was `since()`/`time()` and the `*Tooltip()` variants, `money()`, `weight()`, an icon beside text, a styled tooltip, ImageColumn `stacked()`, TextEntry `words()`/`size()`/`copyable()`, and RepeatableEntry `grid()`/`contained()` (`table()` having shipped early on 2026-07-29 alongside bundle 3). Item 5's leaf fields rode along, elected at the checkpoint: ColorPicker, Hidden, DateTimePicker, TimePicker.

Every Filament claim below was re-verified against **v5.7.5** (commit `0a93995`), not inherited from an earlier record. The previous session cited v5.7.4, and the "research decays, decisions keep" doctrine is why the whole surface was read again rather than diffed.

## The finding that reshaped the bundle, found before building

The election called this "additive props on existing node types", and it very nearly was. But the premise underneath it, that the shared display concerns are where a tuner lands so a Column and an Entry acquire it together, **was already false for text**.

ADR-0036 E1 extracted the display surface out of `Column` into `Schema/Concerns/Display/`, under the contract "extraction, never duplication". It did that correctly for images, icons and colour swatches, which share `HasImageDisplay`, `HasIconDisplay` and `HasColorSwatchDisplay` to this day. It did not do it for text. `date()`, `dateTime()`, `numeric()`, `badge()`, `color()`, `limit()` and both `cellDecoration()` halves were **copied verbatim** into `TextColumn` and `TextEntry`, and `TextEntry`'s own docblock asserted the opposite in as many words: "Every formatter and decoration below is the SHARED implementation both types use, not a second copy." The parity row claiming `oriel-only` superiority over v5 on exactly this axis rested on that claim.

Nothing caught it because nothing could. A docblock cannot fail, and no test compared the two surfaces. It surfaced only because this bundle went to add eight more tuners to that surface and would have had to write each of them twice.

So the work split in two. A refactor first, extracting `HasTextDisplay` (composing five capability traits plus `CanBeCopied`, itself lifted out of `HasColorSwatchDisplay`, which had owned copyable since ADR-0034 when the swatch was its only caller), carrying ADR-0036's own contract: **both existing suites stay green unchanged, and the wire is byte identical across it**. Both held; the suite passed at 1660 tests with no test edited. Then the tuners, landing once each.

The enforceable half is `tests/TextColumnEntryParityTest.php`, and it is deliberately reflective rather than a hand-kept list: it derives the shared API from the trait itself and asserts both classes expose all of it, so a tuner added to only one of them fails without anyone remembering to extend a fixture. It also compares the serialized KEY SET of both surfaces for one configuration, and asserts both format a value identically, because a fork that copied the setters but not the formatter would pass the first check alone.

Filament v5, for its own part, duplicates this same surface across two near-identical `CanFormatState` traits in its Tables and Infolists packages, plus a third copy for summarizers. Sharing it is Oriel going past v5. The row now says so truthfully.

## Checkpoint verdicts

Two rounds, protocol v3. Every decision was elected as recommended except D8, where the maintainer took the breaking option on both halves.

### D1 — the relative-time locus

**Elected: (c), a server-rendered string plus the wire instant, with the client re-rendering once mounted.**

v5 computes `since()` with `Carbon::parse($state)->setTimezone(...)->diffForHumans()` at `packages/tables/src/Columns/Concerns/CanFormatState.php:130`, entirely server side. The JS and Blade trees were searched for a ticker and there is none; the string is recomputed on the next Livewire render and is otherwise stale.

That fact settles the decision rather than merely informing it. v5's staleness is bounded by how often its component re-renders, which for a table is "on any interaction". Oriel's page is a static Inertia render with no next render at all, so option (a), a server string alone, would be **strictly staler here than in v5** while looking like parity. Option (b), client-only from the instant, stays fresh but moves the wording to `Intl.RelativeTimeFormat`, which does not phrase things as Carbon does, so `since()` would stop reading like v5's `since()`.

(c) pays for both code paths and buys both properties: v5's exact wording on first paint (which also avoids a hydration mismatch), then a client-computed phrase refreshed every 30 seconds from one shared interval. The freshness claim is asserted in the browser rather than promised.

The client thresholds truncate rather than round, because Carbon truncates and rounding would make the mount-time switch change the wording for no reason.

`sinceTooltip()` deliberately does NOT carry an instant. A tooltip is revealed on demand rather than read at a glance, so its staleness is bounded by how long the reader had the page open before hovering, and a second live clock per cell buys less than it costs.

### D2 — the formatting locus for `money()`

**Elected: server side at serialization, the formatted string replacing the value.**

Research did not falsify the recommendation. v5 calls `Illuminate\Support\Number::currency($state, $currency, $locale, $decimalPlaces)` (`CanFormatState.php:250`), applying `divideBy` first. Formatting is display-only in v5 and here: a sort orders the database column, and a summarizer aggregates in SQL and then formats its own result.

The wire consequence is stated rather than discovered: the cell carries only the formatted string, exactly as `date()` has since ADR-0024. Nothing consumes a raw money value, so nothing needed one.

### D3 — the tooltip and copy accessibility posture

**Elected: keyboard-reachable for both, recorded as a divergence.**

v5's tooltip is Tippy via an `x-tooltip` attribute on a `<span>` that carries no `tabindex`, and there is no `aria-describedby` anywhere in the path. v5's copy affordance on `TextColumn` and `TextEntry` is a bare `x-on:click` on an equally unfocusable span.

The finding that made this cheap to argue is that **v5 already wrote the accessible version and simply did not use it here**: `packages/schemas/src/Components/Text.php:214-227` gives its copyable span `role="button"`, `tabindex="0"` and Enter/Space handlers. v5 is internally inconsistent, so adopting its better half is closer to parity than mirroring its worse one.

The tooltip is the CLI-vendored reka-ui tooltip (rule 2), whose trigger is focusable and which emits a real `aria-describedby`, replacing the native `title` ADR-0024 D4 shipped. The copy affordance reuses the real-`<button>`-plus-toast pattern ADR-0034 C1b already established for the colour swatch, and the two now share one implementation rather than two: a composable, with the colour cell rewritten onto it.

Where a cell is both tooltipped and copyable the trigger IS the button, so there is exactly one focus stop either way.

The rule-6 hazard rides along unchanged and is recorded rather than discovered: `navigator.clipboard` needs a secure context, so the success path cannot be proven by either Pest layer. The failure path reports rather than no-ops, and that is the half that is testable.

### D4 — the leaf-fields ride-along

**Elected: IN, all four.**

Research made this cheaper than the election assumed. v5's `DatePicker` is an eleven-line class that **extends `DateTimePicker`** and overrides `hasTime()` to return false; `TimePicker` does the same with `hasDate()`. So `DateTimePicker` adds no new method surface over the already-shipped `DatePicker`, and the entire delta is behaviour gated on those two flags.

Oriel does not copy that inheritance, because it is what makes five of v5's `DatePicker` methods dead (`seconds()`, `time()`, `hoursStep()`, `minutesStep()`, `secondsStep()` — every reader sits behind `hasTime()`). Three concerns instead: `CanBeNative`, `HasDateTuners`, `HasTimeTuners`, composed per field so each exposes only what it renders.

That split is also where re-reading v5 earned its keep a second time. Filing `native()` under the DATE tuners looked obviously right and was wrong: v5 sits `CanBeNative` on the `DateTimePicker` base and lets `getType()` pick `date`, `datetime-local` or `time` from the one flag (`DateTimePicker.php:811-822`), so a native `<input type="time">` is `TimePicker`'s **default** rendering. The first cut of this work had silently removed it, and a test asserting `method_exists(TimePicker::class, 'native') === false` was passing on the defect. That is rule 11's shape exactly, in a new place: the test asserted an adjacent property (which trait the method lives in) rather than the observable one (whether the field has a native control).

`ColorPicker::hsla()` does not exist in v5 despite its alpha support, and was not invented.

### D5 — stacked-image geometry

**Elected: overlap 2 and ring 2 as defaults, illegal values refused.**

v5 defaults `overlap` to 2 when stacked and `ring` to nothing, and its CSS defines `-space-x-1` through `-space-x-8` but ring rules for **only 1, 2 and 4**, so `ring(3)` emits a class matching no rule and silently renders the default width.

Two constraints bind Oriel. Interpolated Tailwind classes cannot be generated by a consumer's `@source` scan (ADR-0010), so overlap and ring must resolve to literal class strings from a fixed lookup — which means the legal set is a real, finite thing rather than a taste. And Oriel's ImageColumn already uses its own `sm`/default/`lg` sizing vocabulary rather than v5's bare rems, an ADR-0024 divergence kept here.

The ring default is the one place this goes past v5, for the reason ADR-0034 C1 always rings a colour swatch: v5 defines `ring-white` on its base ring class precisely to make the overlap legible and merely never turns it on, and overlapping photographs with no separating edge are the same class of defect as an invisible `#ffffff` swatch. `ring(0)` reaches v5's default and stays available.

The geometry is stated on the WIRE rather than defaulted in the renderer, so a reader of the envelope can see what it means, and the `limit()` overflow is counted server side so the renderer is never handed sources it must then decline to draw. The count crosses only when `limitedRemainingText()` asked for it, which is v5's own gate.

### D6 — demos and fixtures

**Elected: extend the existing resources; nine fixtures pre-flagged by name.**

The playground's two resources already carried the right data, so no new route or demo seed was needed.

### D7 — the omission list

**Elected: refuse all nine, throwing where v5 silently ignores.**

Recorded as divergences, each a departure from a v5 behaviour rather than an absence:

1. `overlap()`/`ring()` without `stacked()` are inert in v5 (both readers sit inside an `$isStacked && ...` ternary, `ImageColumn.php:502`). Refused here.
2. Ring widths v5 has no CSS for are accepted by v5 and silently degrade. Only the four Oriel draws are accepted.
3. `grid()`/`contained()` alongside `table()` never reach v5's grid code path at all, because `toEmbeddedHtml()` early-returns into the table branch (`RepeatableEntry.php:104-106`). Refused, which is the same call ADR-0036's amendment made about v5's silently truncated column pairing.
4. `limit()` and `words()` together are composed by v5 in a fixed order (characters first, then words over the already-truncated string), making the second mostly meaningless. Refused.
5. v5's `->time()` never sets the private `isDateTime` flag its timezone resolution gates on, so it falls through to `config('app.timezone')` while v5's own docs promise the global timezone applies (`packages/tables/docs/02-columns/02-text.md:284-287` against `CanFormatState.php:478`). Oriel applies the resolved timezone to all four formatters. **This is a bug fix, not a preference.**
6. v5's `TextEntry` carries `isDate()`/`isMoney()`/`isNumeric()`/`isTime()`/`isDateTime()` getters no reader anywhere consults. Oriel has no such flags.
7. v5's `DatePicker` carries five dead time methods. Oriel's carries none.
8. The tooltip's keyboard unreachability (D3).
9. The copy affordance's keyboard unreachability on columns and entries (D3).

### D8 — two conflicts research surfaced

**Elected: BREAKING on both** — the maintainer took the breaking option over the recommendation on the second half.

**(a) `Summarizer::money()` had shipped without v5's `locale`,** which sits THIRD in v5's signature (`currency, divideBy, locale, decimalPlaces`, identical on the column and the summarizer at v5.7.5). Appending it would have left Oriel with two `money()` methods whose third argument meant different things, which is a trap an author hits exactly once. It is inserted in v5's position instead. A positional `money('USD', 0, 2)` now reads `2` as a locale and must become `money('USD', 0, decimalPlaces: 2)`. The only call sites in this workspace pass `money('USD')`, so the migration cost was zero.

**(b) `RepeatableEntry::contained()` now defaults TRUE, as v5's does.** Oriel's repeatable had always drawn rule-separated rows, which is **neither of v5's two states**, so there was no "keep Oriel's default" option that was also a defensible design. Every existing repeatable reshapes into cards; `contained(false)` is the opt-out and reaches the old rows. Because true is now the wire default, canonical minimisation omits it and only the explicit `contained: false` crosses.

## Consequences

The parity dashboard moves from 88 full / 52 partial / 15 missing to **96 / 47 / 12**, over an unchanged 188 rows: no row was added, so the movement is a pure status shift. `Tables: columns` and `Infolists / entries` both reach zero `partial` rows in the display vocabulary this bundle names.

Three things are worth stating as ongoing consequences rather than results.

The shared-concern seam is now enforced rather than asserted, and the enforcement is reflective, so it covers tuners nobody has written yet. That is the durable output of this session, more than any individual tuner.

Relative time is the first thing Oriel renders that changes without a request. It is a display concern that owns a timer, which is a genuinely new shape for this renderer, and its correctness is time-dependent — which is why the fixture that pins it freezes the clock, and why Laravel's `TestCase` teardown clearing `Carbon::setTestNow()` is what makes that safe rather than leaky.

`contained()`'s new default is the second breaking reshape this project has taken for v5 fidelity in two sessions (after `live()`'s signature in ADR-0048). Both were elected rather than silent, and both were cheap only because the workspace is the only consumer. That stops being true at 1.0.

## Note (2026-08-18, the refactoring pass): the residue Part B left, and the false claim that kept it

Part B extracted the whole text display surface into `HasTextDisplay` under
ADR-0036 E1's contract, "extraction, never duplication". Four pairs of methods
stayed behind, hand-copied onto the Column and the Entry: the one-line
`serializeCell()` delegations for icon, image and colour, and the
`cellDecoration()` merge on the text pair. All four now sit in the trait that owns
their delegate.

THE TEXT PAIR HAD A STATED REASON, AND IT WAS FALSE. `HasTextDisplay`'s own
docblock said the merge "cannot live in a trait" because "PHP resolves `parent::`
against a class" — while the `serializeCell()` override a few lines above it had
been calling `parent::serializeCell()` from inside that same trait for as long as
the claim stood. A trait is inlined into the composing class at compile time, so
`parent::` resolves against Column or Entry exactly as if written there. The
docblock is corrected in place rather than deleted, because that comment is what a
future session reads to learn where the two surfaces diverge. `TextColumnEntryParityTest`
still keeps them honest; 2632 tests unchanged.

## Amended by ADR-0145 (2026-10-19)

Hidden refuses its remaining chrome setters at the call (and `extraFieldWrapperAttributes()` at serialization), and an image `limit()` without `stacked()` is refused.

## Amended by ADR-0147 (2026-10-20)

D3's vendored tooltip now also serves action triggers. ADR-0147 D33 draws an action's and an action group trigger's `tooltip()` through it, opened on hover and focus with `aria-describedby`, in place of the native `title` the group trigger carried (ADR-0082), and an icon button's label is its default tooltip.

## Amendment (2026-12-02): since() keeps the application's language when the client takes over

The first paint of a `since()` cell is Carbon's phrase in the application's locale, and the renderer's relative time took over after mount in the browser's own language, so a French application read in an English browser went from "il y a 2 heures" to "2 hours ago". The wording change from Carbon to Intl was recorded here; a change of language was not, and nothing chose it. The shared `oriel` bag now carries `locale`, `app()->getLocale()` as a BCP 47 tag (`pt_BR` is sent as `pt-BR`), once per page and read at response time, so a locale set by middleware is the one sent. The renderer formats the relative phrase in it. Additive; no node changed.
