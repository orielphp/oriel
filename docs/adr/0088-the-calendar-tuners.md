# ADR-0088: The calendar tuners, and a normalisation that changes nothing

Date: 2026-09-19
Status: accepted

Position 6 of the 1.0 gap sequence, cluster F's leading work item. Parity rows 41 and 42 are ONE job because both Oriel fields share `HasDateTuners` and both renderers mount the same vendored calendar; sizing them apart double-counts.

## What shipped

All seven members the map named, plus the eighth it never counted. `closeOnDateSelection()`, `defaultFocusedDate()`, `disabledDates()`, `firstDayOfWeek()` with its `weekStartsOnMonday()`/`weekStartsOnSunday()` sugar, `resetFirstDayOfWeek()` and `locale()`. Both rows go `partial` to `full`.

**Re-sized M to S-M at entry, and the measurement is the reason.** The map's M rested on "five of the six are prop-forwards the vendored calendar already accepts". Checked at the installed reka-ui 2.10.1 rather than at its types, every prop this needs is not merely declared but READ: `weekStartsOn` at `CalendarRoot.js:184`, `locale` through `useLocale()` at `:161`, `isDateDisabled` destructured into the calendar composable at `:159`, `defaultPlaceholder` inside `getDefaultDate()` at `:174`. And the vendored `Calendar.vue` types its props as the whole of `CalendarRootProps` and forwards them through `reactiveOmit` + `useForwardPropsEmits`, so **no vendored edit was in scope at all** and the vendored-edit policy is not engaged.

## D1 — three of the five are derivations, not forwards, and that is where the work is

The wire carries scalars and a list of ISO strings, because that is all it can carry. The vendored calendar wants none of those three shapes:

- `disabledDates` is a list on the wire and reka types `isDateDisabled` as `Matcher = (date: DateValue) => boolean`. A predicate cannot cross a wire, so the list does and the predicate is built here. It compares by `toString()` rather than by value, because two parses of one day are not `===`.
- `defaultFocusedDate` is an ISO string and reka wants a `DateValue`.
- `firstDayOfWeek` is v5's 1-through-7 and reka declares `WeekStartsOn = 0|1|2|3|4|5|6`.

Both pickers need all three, so they live in one composable (`orielCalendarTuners.ts`) rather than twice in two components.

## D2 — the week renumbering is INERT, and it ships anyway

**Found by a served proof that failed to move.** Mutating the `% 7` and rebuilding both sides changed nothing on the page, which is the opposite of what a served proof is supposed to do. Measured directly rather than assumed: mounted at reka-ui 2.10.1, `weekStartsOn` 7 and 0 both render `["S","M","T","W","T","F","S"]` while 1 renders `["M","T","W","T","F","S","S"]`. reka already tolerates v5's out-of-range 7.

So the normalisation fixes no visible bug, and the honest question is whether it should exist at all. **It ships, and the ground is the contract rather than the behaviour**: reka DECLARES a six-value union, and passing a value outside a library's own type union rests the result on internals instead. A later version that clamps or throws would break precisely the one weekday a v5 author names by hand. One operator now, against a silent regression on a version bump nobody schedules.

**What this cost is honesty about the assertion.** No served page can distinguish this mapping from its absence, so the unit test says so in place of a served proof it cannot have. That is the limit, stated where it is asserted.

## D3 — an out-of-range day is refused where v5 swallows it

v5 coerces a day outside 0-7 to null (`forms/src/Components/DateTimePicker.php:378-387`), so `firstDayOfWeek(9)` there is a no-op the author never hears about. Refused by name here, which is the line `captionLayout()` already draws in the same trait. 0 is accepted as Sunday, because v5's own client treats it that way (`date-time-picker.js:364`).

## D4 — TimePicker is not scored against this, and that is v5's doing

v5's `TimePicker extends DateTimePicker` and overrides `hasDate(): false`; the calendar grid is gated on it (`DateTimePicker.php:245`). So v5's own date tuners are dead on that subclass, and counting them against Oriel's TimePicker would score it against a v5 control that does nothing. Oriel's TimePicker carries `HasTimeTuners` and not `HasDateTuners`, which is the same boundary drawn one layer up.

The test that pins this needed its positive control corrected mid-flight: `displayFormat()` was the obvious control and is the WRONG one, because it lives on the date trait too. `minutesStep()` is the control that actually distinguishes the two traits.

## D5 — the demo got its own field rather than loading onto an existing one

Putting all five tuners on the profile page's `reminder` broke an ADR-0027 guard that clicks `[data-today]` and hovers the selected cell: a focused month puts today out of view and `closeOnDateSelection()` dismisses the panel under the hover. Two of the five tuners are simply incompatible with what that test is for.

They went on a field of their own (`deadline`). Two consequences, both recorded because both touched shipped tests rather than new ones: four tests using a bare `[data-slot="popover-trigger"]` became ambiguous with two pickers on the page and are now scoped by accessible name — MORE specific, with their assertions untouched — and the ADR-0027 D4 polarity test's trigger count moves 1 to 2, which leaves the polarity it exists for (one native input against the calendar triggers) exactly as it was.

## Verification

- Wire: `fixtures/nodes/calendar-tuners.json`, an ADDITION with its parity builder and its rendering case. No fixture was modified.
- Served, 1 to 0 to 1 on the two tuners a page can actually show: shipped renders disabled days `[5,6]` and the month `März 2026`; with the predicate and the placeholder dropped and both sides rebuilt, `[]` and `September 2026` (today's month); reverted and rebuilt, `[5,6]` and `März 2026`. The German month name is `locale()` and the focused month is `defaultFocusedDate()` in one string.
- Live: the panel dismisses on a day click with the value still written, which is the only tuner a click is needed to see.
- Axe: both modes, on the open panel, with a disabled cell asserted present first so the scan is of the state that has new paint.
