# ADR-0066: The date and time storage format

Date: 2026-08-14

Status: Accepted

## Context

The depth election's bundle 11 was filed as one gap across three fields: "`format()` is ONE gap across DatePicker, DateTimePicker and TimePicker, not three, and it is a decision about the field's VALUE CONTRACT (currently a hard ISO string) rather than a leaf tuner". That framing was right, and it understated the case. The contract was not merely undeclared — it was unstated, and two halves of this package had quietly disagreed about it since ADR-0054.

### Three corrections to the record, before anything was built

The session brief attributed the deferral to ADR-0053, quoting "format() storage-format still deferred, as on DatePicker". Verified with `rg -Fn 'format(' 0027 0049 0053 0055 0048 0016`: the only `format(` in any of those six ADRs is `TextColumn::format()` at `0016-internal-architecture-conventions.md:39`. **ADR-0053 mentions neither `format()` nor any picker.** The real sentence is "format() storage-format stays deferred, as on DatePicker" and it lives in `docs/filament-parity.md:239`, written by commit `8c1a1ce` on 2026-07-31 — ADR-0049's session. The deferral had never appeared in an ADR body at all. This is the fifth consecutive bundle whose brief needed correcting at the reconciliation.

Two further negatives, each re-run with the command seen to succeed:

- **ADR-0049 states no wire format for DateTimePicker or TimePicker anywhere** (`rg -n 'Y-m-d|H:i|wire value|ISO' 0049-*.md`, exit 1). The value contract for the two fields ADR-0049 shipped existed only in code docblocks, in the user docs, and in the parity rows.
- **ADR-0055 contains no date handling whatsoever** (`rg -ni 'carbon|LikeTerm|Grammar|date_format|datetime'`, exit 1). The planned "format × query compilation" interplay pin had no ADR basis, so it was pinned against code instead. That is where the defect was.

### The current state, read off code rather than prose

| Field | Stored string | Where fixed |
| --- | --- | --- |
| DatePicker | `Y-m-d` | `src/Schema/Components/Fields/DatePicker.php:49@b91cf50759` |
| DateTimePicker | `Y-m-d\TH:i:s` (a `T` separator) | `src/Schema/Components/Fields/DateTimePicker.php:55@b91cf50759` |
| TimePicker | `H:i:s` | `src/Schema/Components/Fields/TimePicker.php:57@b91cf50759` |

Each was hardcoded inside `fillDefault()`, `default()` accepted any string unchecked, and precision was always full: the renderer's `composeTime()` wrote three components unconditionally and `padSeconds()` topped up the native control's two-part output, so **`seconds(false)` did not shorten the stored string** — it wrote `:00` for a unit the reader could not set.

### Defect 1: the query builder could not read what its own picker wrote

`DateConstraint::absolute()` builds a real `DateTimePicker` as the control for its `date` setting (`src/Schema/QueryBuilder/DateConstraint.php:110-111@b91cf50759`). `RuleTree::dateTime()` accepts only `Carbon::canBeCreatedFromFormat($value, 'Y-m-d H:i:s')` — a **space** (`src/Schema/QueryBuilder/RuleTree.php:414-421@b91cf50759`). The picker emitted a `T`.

Proven through the real boundary rather than inferred: the setting serializes as a `date-time-picker` node, and `RuleTree::fromState()` throws `InvalidRuleTree` on `2026-06-01T10:00:00` while accepting `2026-06-01 10:00:00`. So `DateConstraint::time()`'s `isAfter` and `isBefore` were broken end to end, refusing every value a reader could enter, with ADR-0054's whole-tree 422.

Two things let it survive. **No test anywhere pinned a picker's storage string** — the only `T`-shaped strings in the suite were ISO-8601 display values for `TextColumn::date()`. And the one test covering the path, `tests/QueryBuilderTest.php:596`, hand-authored `'2026-06-01 10:00:00'`, a string only a test produces. It asserted the working half of a broken pair: rule 9's shape one level out, and the ADR-0063 precedent of a test asserting the defect as the feature.

The playground hid it too, for a different reason worth keeping: `call_at`'s rule was the tolerant `'date'`, which absorbs either separator. A tolerant rule does not merely fail to catch a wrong format; it guarantees nothing will ever catch it.

### Defect 2: `displayFormat()` was dead code in Oriel's own half

`displayFormat` was declared at `OrielDatePicker.vue:31` and `OrielDateTimePicker.vue:41`, travelled the wire, sat in two fixtures — and was **read by nothing** (`rg -n displayFormat src/` returned prop declarations and comments only, and zero tests). The DatePicker trigger hardcoded `Intl.DateTimeFormat(…dateStyle:"medium"…)`.

Meanwhile `docs/filament-parity.md:238` claimed "displayFormat() (calendar only, inert on native)" and `docs/05-forms/17-date-time-picker.md:75@b91cf507` documented it as applying to the calendar. Both were false, through ADR-0027, ADR-0049 and ADR-0053. The component comments were honest ("v1 renders a locale medium date there"); the two documents a reader would consult were not.

### Filament v5.7.6, verified at the pinned SHA

Read from the monorepo `filamentphp/filament` at tag `v5.7.6` = `e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`. Every claim below was read at that SHA, not from docs.

- `DatePicker extends DateTimePicker` overriding only `hasTime(): false`; `TimePicker` only `hasDate(): false`. Both files are 11 lines, read whole.
- **`format()` is the storage format**, derived by `getFormat()` (`:665-686`) from `hasDate`/`hasTime`/`hasSeconds`: `Y-m-d`, `H:i:s`, and `Y-m-d H:i:s` — a **space**. `seconds(false)` drops `:s` from storage.
- **`getInternalFormat()` is the wire format** (`:334-349`) and branches on native. For native date-and-time it returns `Y-m-d H:i:s`, a space-separated value for `<input type="datetime-local">`, whose `.value` the HTML5 microsyntax fixes at `T`-separated. v5 survives this only because `DateTimeStateCast::set()` falls back from a strict `createFromFormat` to a tolerant `Carbon::parse`. That is a self-healing defect in v5's own code, and the same shape as the tolerant rule hiding Oriel's.
- **The conversion seam is a `StateCast`, not lifecycle closures.** There is no `dehydrateStateUsing`, `afterStateHydrated` or `afterStateUpdated` anywhere in `DateTimePicker.php` (verified, exit 1); `getDefaultStateCasts()` (`:322-332`) hands `format`, `internalFormat` and `timezone` to `DateTimeStateCast`.
- **`displayFormat()` is presentation-only and inert under `native(true)`.** Exactly one read, `:194`, inside the `} else {` at `:188`. It feeds a **readonly** input's `displayText`; the wire state is written by a hardcoded `date.format('YYYY-MM-DD HH:mm:ss')` that never consults it.
- **`timezone()` is a storage concern in v5.** `DateTimeStateCast` shifts on both legs, pivoting through `config('app.timezone')`, so the saved string is converted back to app time before it is written.
- **v5 refuses nothing**: strict parse, tolerant parse, then a silent `null`. A format-versus-cast mismatch is absorbed, never surfaced.
- DatePicker's five dead time methods are confirmed: `time()`, `withoutTime()`, `hoursStep()`, `minutesStep()`, `secondsStep()`.

### Boundary facts, verified by running them

`date_format` re-formats what it parsed and string-compares it back (`ValidatesAttributes::validateDateFormat`, Laravel 13.24.0, Carbon 3.13.1). It is therefore **stricter** than `createFromFormat`, which accepts the overflow `2023-02-30` with only a warning and rolls it into March. `date_format:Y-m-d\TH:i:s` accepts the DateTimePicker's exact output and rejects the space form. One trap: an empty string passes `date_format` **vacuously** (a non-implicit rule is skipped for a trim-empty string) while an explicit `null` fails, so an optional date field needs `nullable`.

Measured in a real browser, not assumed: `<input type="date">` with `value="14/08/2026"` reports `.value === ""`. `<input type="datetime-local">` given `2026-08-14 10:00:00` **accepts** it and reports back `2026-08-14T10:00` — normalised to `T` and with the `:00` seconds dropped.

## Decision

### D1 — The contract: `format()` bounded, defaults v5-derived (BREAKING)

`format()` ships as a bounded storage-format setter on the two fields that carry a time component, in a shared `HasStorageFormat` concern (ADR-0016's placement rule). This is `ColorPicker::format()`'s shipped shape reused a second time: a per-field vocabulary, an `InvalidArgumentException` at construction naming the set, and the prop omitted from the wire at its default.

| Field | Vocabulary | Derived default |
| --- | --- | --- |
| DateTimePicker | `Y-m-d H:i:s`, `Y-m-d H:i`, `Y-m-d\TH:i:s`, `Y-m-d\TH:i` | `Y-m-d H:i:s`, or `Y-m-d H:i` under `seconds(false)` |
| TimePicker | `H:i:s`, `H:i` | `H:i:s`, or `H:i` under `seconds(false)` |
| DatePicker | — none — | `Y-m-d` |

**BREAKING.** The default is derived as v5 derives it, which moves two things:

1. DateTimePicker stores `Y-m-d H:i:s` where it stored `Y-m-d\TH:i:s`. This is v5's separator, Carbon's `toDateTimeString()`, a MySQL `DATETIME` literal, and what `RuleTree` already demanded.
2. `seconds(false)` shortens what is stored, so such a field's rule is `Y-m-d H:i` or `H:i`.

Migration is the `date_format` rule and nothing else: swap the `\T` for a space, and drop `:s` on a `seconds(false)` field. A tolerant `date` rule needs no change, which is exactly why it was the wrong rule.

The additive option was available and was not taken. Protocol v3 makes Filament's shape the tiebreaker for a superior conflicting design, and here the v5 shape also closed a live defect at its root with no change to the code that had the defect.

**Where the conversion seam is, in a stateless architecture.** Oriel owns serialization OUT (`fillDefault()`/`default()` format into the declared format) and the client's WRITE (the renderer composes it). Oriel owns no submit at all: the browser posts straight to the application's route. So a declared format is **a contract the docs hand the FormRequest, not a conversion Oriel performs on the way in.** v5 can convert inbound because its `StateCast` sits inside a component lifecycle that spans the request; that is the same seam ADR-0005 refused `rules()` on and ADR-0062 leans to refusing `relationship()` on.

Arbitrary PHP tokens are refused. A general engine would have to run on the client in both directions, and a format like `d/m/Y` describes how a value should LOOK — which is `displayFormat()`'s job. Bounding a v5 vocabulary Oriel cannot honour whole is the ADR-0051 D2 and ADR-0063 precedent. The cost is named: a legacy column holding `d/m/Y` is not reachable through `format()`, and an accessor on the model is the answer.

DatePicker carries no `format()`. A date-only value has exactly one legal storage shape under this vocabulary, so a setter would be a no-op with a guard attached; v5 inherits one from the DateTimePicker it extends, and declining it is the same call ADR-0049 made in declining to give TimePicker the date tuners it cannot render.

**One guard v5 lacks**, and only one. A seconds-less format beside a control that still offers a seconds unit is refused, because every write would discard whatever the reader picked there; v5 permits the pair and drops the seconds at save time. The reverse is deliberately LEGAL: `seconds(false)->format('H:i:s')` edits to the minute and stores `:00`, which is what a `TIME` or `DATETIME` column wants. The guard runs at serialization rather than inside `format()`, because either call may come first and both orders express the same intent (the ADR-0063 resolved-props precedent).

### D2 — `displayFormat()` made real; `timezone()` refused

`displayFormat()` is read for the first time. It formats the vendored trigger through a bounded one-way PHP-token subset in a separate `lib/temporalDisplay.ts` module: `d j m n M F Y y D l` for dates, `H G i s h g A a` for times, a backslash escape for a literal, month and weekday names in the reader's own locale, every unit read in UTC so a date-only value cannot shift across a day boundary. Any other token is refused where it is declared, in core, rather than rendered as a stray letter inside a date.

It stays inert under `native(true)`. That is **parity, not a divergence**: v5's only read of `getDisplayFormat()` sits inside its own non-native branch, and a native input's display belongs to the browser and its locale, which no attribute can change.

Storage and display live in separate modules on purpose. Conflating them is what left this prop dead for three records while two documents described it working.

`timezone()` is **REFUSED** on all three pickers. Their storage is timezone-naive by contract — every one of the three docblocks says "no timezone" — and ADR-0049 put timezone on the DISPLAY formatters, resolved through `config('app.timezone')` at serialization. v5 converts on both legs at its `DateTimeStateCast`, so porting it would silently turn a display posture into a storage one, which is the one thing this record exists to keep straight.

### D3 — The refusal boundary

**Who refuses a mismatched submitted string: the application's FormRequest, through `date_format`.** Oriel sees no submit, so it cannot refuse one, and pretending otherwise would be the rule-10 error. The docs now name the rule per picker — the first time `date_format` has appeared anywhere in `docs/` — including why it is `date_format` rather than the tolerant `date`, and the `nullable` trap.

Those snippets carry `class` and `public function`, so `DocsSnippetsTest` skips them, and their `Illuminate` imports are outside `DocsGuardTest`'s `Oriel\` regex. Nothing in CI would have caught a rule string that drifted from the builder in front of it, so `StorageFormatTest` closes that mechanically: it **builds** the rule from each field's own declared format and runs it against that field's own output, with the neighbouring format asserted to fail so the rule is proven to be doing the work.

**A stored value the control cannot parse renders empty and is preserved.** The control shows its placeholder; the raw string stays in form state and submits as it arrived. This needed a change: DatePicker's native input was bound two-way, and a native date input sanitizes a non-conforming value to the empty string, so the act of displaying such a value was what erased it. It is now bound one way like both siblings, and the native date-time input's `value` is a one-way projection into the `T`-separated form the microsyntax requires.

### D4 — Demos and the mutation seam

The demos ride the contact form, which validates and persists nothing, so no schema changed. Both existing picker demos already used `seconds(false)`, so the breaking change landed on live demos and their rules moved with it. One field was added, `follow_up_at`, carrying three things at once: the `T` storage variant, a `displayFormat` on a vendored date-time trigger (a surface that had never existed to scan), and a second distinct contract on the same page as the first.

The mutation seam is the client write path, asserted at the RAW submitted body **before** any repair. That ordering is the point: a tolerant rule or an Eloquent cast downstream absorbs a wrongly-separated string, so an assertion taken after either one passes on the defect.

## Consequences

- The value contract is stated in one place for the first time, and it is executable: the rule the docs teach is built from the builder in the test that checks it.
- `DateConstraint::time()` works. The join between the picker's declared format and the boundary that reads it is asserted rather than restated, which is what stops the two drifting again.
- `displayFormat()` does what two documents had claimed it did for three records.
- Both picker rows moved `partial` → `full`; the dashboard moved `full` 133 → 135 and `partial` 21 → 19 with no change in the row count.
- Authors on the previous DateTimePicker or `seconds(false)` contract must update one `date_format` rule per field. Anyone on a tolerant `date` rule is unaffected, and is the reader most likely to have had a latent bug.
- A legacy column in a non-ISO format is still not reachable through `format()`. Named, not hidden.

## Lessons

- **An unstated contract is not a small gap.** Bundle 10's defect and this one were both two features disagreeing about something neither of them declared. The missing artefact was a sentence, and the cost was a broken feature shipping green.
- **The mutation check caught the regression test written for the defect.** The first version of the query-builder test read `DateTimePicker::make('date')->storageFormat()` — a picker the TEST built — and asserted the boundary accepted that string. Flipping `DateConstraint`'s own control back to the `T` separator left all 21 assertions green, because a fresh picker reports the default no matter what the constraint declares. It was a tautology wearing the defect's name, and the record already claimed it "reads the format off the builder". Reaching the constraint's actual control (`operator('isAfter')->setting('date')->component($constraint)`) is what makes the mutation red. A test named after a join has to traverse the join.
- **A tolerant validation rule is worse than a missing one.** `'date'` on `call_at` guaranteed that no separator mismatch could ever fail, which is how a defect stayed invisible through four records.
- **A file-scope constant in a Pest browser test shares one global namespace across the whole suite.** A generic `RECORD_BODIES_JS` collided with `OrielCreateOptionTest`'s own; the first definition wins, so the test installed the other file's probe, read a window variable nothing wrote, and passed in isolation while reading `null` in the suite. Prefix every probe, as this suite's other four already do.
- **`agent-browser set viewport` needs its arguments word-split, and this shell does not split them.** `set -- $vp` under zsh passes `"1280 900"` as one argument, which silently no-ops and leaves the previous viewport in place — so a "measured at 390" claim was measured at 1280 four times over. The viewport also applies immediately and persists across `open`, so it must be set per state and re-read, never assumed. This is the second time the same flag has produced a false visual pass.

## Amended by ADR-0145 (2026-10-19)

A composing request now derives `date_format:<storage format>` and the min and max bounds, so the contract the docs hand the FormRequest is also derived. Oriel still converts nothing on the way in, but a filled string in another shape is reformatted on the way out.
