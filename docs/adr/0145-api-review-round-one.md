# ADR-0145: API review, round one

Status: accepted. The first round of the 2026-10-19 public PHP API review is built: all eight elected decisions (D1 to D8) and all 52 free wins. Rounds two and three of the checkpoint stay open and are not part of this record.

## Terms used in this record

- **The checkpoint**: `docs/api-review.md`, the review's output. Section 1 lists 52 free wins, section 2 the decisions in three rounds.
- **A free win**: an additive change with no design question, numbered 1 to 52 in the checkpoint.
- **A closure widening**: a setter that took a scalar now takes `T|Closure`, resolved once at serialization through the existing plumbing (`propUnlessResolved()`, `evaluate()`), with a default resolved value omitted from the wire.
- **A composing request**: a FormRequest built from a page's schema, whose rules the schema derives (ADR-0073).
- **Inert configuration**: a call that changes nothing, which until now was accepted and recorded as a Warning on a docs page.
- **A deviation**: a place where a builder's report says the code differs from the checkpoint's wording. Each is listed under the entry it belongs to.

## Context

The review gathered 138 proposals from eight reviewers, each checked against the code as it stands, Filament v5.9.0 source and the decision records. 135 verified and three failed. Of the 135, 52 are free wins and 42 are decisions in three rounds. Round one holds the rules that later entries inherit, and the maintainer elected every one of its eight decisions as option A the same day.

Five builders worked in parallel by area (actions, notifications and resources; forms, Http and uploads; tables, columns and filters; layout and display; testing, imports, exports and routing). Every entry was re-verified in the code before it was built, and no entry was skipped. Where the checkpoint's wording turned out to be wrong or too narrow, the builder reported the difference and the section below records it.

Several of the checkpoint's evidence lines cited a decision record whose claim about v5 was false or whose ground has since moved. The records are amended in place (one dated line each, "Amended by ADR-0145"), as the doctrine on decaying research requires.

## Decisions

### D1. The closure sweep

About 40 scalar only setters accept `T|Closure` now. A row action closure that asks for `$record` where no record exists stays refused, as it is today, with a positive control in the tests.

- **Actions and groups.** `Action`: `disabled`, `color`, `outlined`, `badge`, `badgeColor`, `openUrlInNewTab`, `keepOpen`. `CanOpenModal`: the heading, description, width, both button labels, `slideOver`, both sticky flags, `modalCloseButton`, `modalAutofocus`, `modalHidden`, `modalClickThrough`, `closeModalByClickingAway` and `closeModalByEscaping`. `ActionGroup`: `dropdownPlacement`, `dropdownAutoPlacement`, `dropdownWidth`, `dropdownMaxHeight`, `dropdownOffset`, `buttonGroup`, with the placement and offset checks run on the resolved value. `isDisabled()` evaluates the closure, and a closure that reads state counts as enabled, as a field's does.
- **Labels, text and containers.** `HasDisplayLabel::label()` (columns, entries and a table's `Group`), `Text::color`, `Badge::color`, `Heading::level`, `Tab::icon`. A null result drops the prop where its default is null.
- **Tables, columns and filters.** `Table::splitSearchTerms`, `Table::deferFilters`, `Filter::toggle`, `SelectFilter::multiple/searchable/attribute`, `TernaryFilter::nullable/attribute/trueLabel/falseLabel/placeholder`, `BaseFilter::label`, the IconColumn setters, the `numeric()` and `money()` arguments. A second pass widened 19 more: `Group::collapsible` and `titlePrefixedWithLabel`, `Summarizer::label/prefix/suffix/numeric/money`, the four QueryBuilder limits, `IsEditable::name/rules/validationMessages/validationAttribute`, `paginationPageOptions`, `defaultPaginationPageOption`, `queryStringIdentifier`, `ColumnGroup::translateLabel`. A summary has no record, so a summarizer closure that asks `$record` is refused by the evaluator. A QueryBuilder keeps the closure and hands the resolved limits to its rule builder before serializing, parsing a request or drawing chips.
- **Fields.** `Textarea::rows` and `FileUpload::disk` from the checkpoint's list, then a second pass over every other non record scalar setter the field builders had: Phone `defaultCountry()` and `countries()`, ColorPicker `format()`, the pickers' storage `format()` and `seconds()` and the three time steps (the storage format, the fill, the derived `date_format` and the wire all read the resolved value), ToggleButtons `size()`, FileUpload `visibility()` and `imageEditorMode()`, `firstDayOfWeek()`, Builder `blockPickerColumns()` and `blockPickerWidth()`, RuleBuilder `maxRules()`, `maxNestingDepth()` and the two picker setters (resolved at the parse, so a closure bound is a real bound), Select `optionModalWidth()`, and `disableAllToolbarButtons()` on both editors. Each is checked on resolution with the message a literal gets at the call.

Deliberately not widened, each on a stated ground:

- `Action::method()`, `requiresConfirmation()`, `savesForm()`, `keyBindings()`, `button()` and `link()`, and `modalSubmitAction()` and `modalCancelAction()`: each is structural and checked at the call, or has no value form (the last two take false only).
- `Column::sortable()`: v5 reads a Closure in that first position as the sort query, so a boolean closure would be ambiguous, and the sort whitelist reads the property as a plain bool.
- `Column::jsonPath()`: read as a plain property while SQL is composed. This is a scoping call, not a hard block.
- `Group::column()` and `date()`, the structural methods on `ColumnGroup` and `Summarizer`, `SelectColumn::createOptionForm()`: not scalar flags.
- `MorphToSelect::columnNames()`: structural, since the two names are the state paths of the type and key selects, fixed before any state exists. `disableToolbarButtons()` and `enableToolbarButtons()` on the editors: list edits applied in call order and checked against the vocabulary at the call, where `toolbarButtons(array|Closure|null)` already covers a dynamic toolbar. The other scalar only field signatures (`schema()`, `blocks()`, `constraints()`, `types()`, the option form setters, the error message slots, `name()`, `files()`) are structural and were never candidates.

Amends ADR-0017.

### D2. Parameter names to v5

Breaking for named argument callers only. `Field::disabled(bool|Closure $condition = true)` (containers and Action already used `$condition`), `numeric(..., $decimalPlaces)`, `summaries($pageCondition, $allTableCondition)`. A test asserts the old names are refused with PHP's own unknown named parameter error.

Migration: `disabled(disabled: $x)` becomes `disabled(condition: $x)`. `numeric(decimals: 2)` becomes `numeric(decimalPlaces: 2)`. `summaries(page: false, all: false)` becomes `summaries(pageCondition: false, allTableCondition: false)`. Positional calls are unaffected. Amends ADR-0034:36, whose claim that v5 used `$page` and `$all` was false.

### D3. `reorderable()` positions

Breaking. `reorderable(string $column, bool|Closure|string $condition = true, string|Closure|null $direction = null)`, v5's order. A false condition hides the toggle and the claim is refused, and the direction takes a closure that is validated when it resolves. The `string` arm on the second parameter exists only to refuse the old form: `reorderable('x', 'desc')` throws naming `reorderable('x', direction: 'desc')`, because PHP would otherwise coerce `'desc'` to `true` for a bool in a non strict caller and silently drop the direction.

Migration: `->reorderable('position', 'desc')` becomes `->reorderable('position', direction: 'desc')` or `->reorderable('position', true, 'desc')`. Amends ADR-0055:114, whose premise that Oriel's second parameter matched v5's was false.

### D4. Inert configuration refused at build

All seven refused. Breaking only for calls that already did nothing, and each removes a Warning from a docs page.

1. `collapsible()`, `collapsed()` and `persistCollapsed()` on a Section with no heading throw at serialization (a heading or a condition may arrive later or be a closure).
2. A Callout `status()` outside danger, info, success and warning is refused: a literal at the call, a closure when it resolves, with `error` pointed at `danger`.
3. Image `limit()` without `stacked()` is refused in either order.
4. Modal chrome on an action that opens no modal (the five text and width setters, both sticky flags, `modalCloseButton(false)`, `modalAutofocus(false)`, `modalHidden()`, `modalSubmitAction(false)` and `modalCancelAction(false)`), and `outlined()` on a link or on a toast action left at the toast's link default.
5. Hidden's remaining chrome setters (the hint family, `hiddenLabel()`, `inlineLabel()`, the eight label and content slots, both error message slots) throw at the call. `extraFieldWrapperAttributes()` is refused at serialization instead, because overriding the setter would have made the extra attributes test's text scan count the refusal as a bag surface.
6. A `mountUsing()` closure with a declared return type other than void, never or null is refused at the call.
7. An `href` key (any case) in `extraRecordLinkAttributes()` is refused at the call for an array and at serialization for what a closure resolves to.

Migration: delete the call, with these specifics. A collapsible section needs a heading. Use `danger()` for `error`. Call `stacked()` before `limit()`. Drop modal chrome from an action with no modal. Drop `outlined()` or `link()`, and on a toast add `button()` or drop `outlined()`. Drop a mount closure's return type or declare it void. Delete the `href` key, since the address is `recordUrl()`. Amends ADR-0086 (Callout status and Section chrome), ADR-0082 (modal flags and `outlined()`), ADR-0114 (`mountUsing()`), ADR-0049 D4 (Hidden) and ADR-0134:88 (the recorded tolerance for a record anchor's `href`).

### D5. Refusals whose ground is gone

All nine lifted.

- **`ExportAction::csvDelimiter()` works.** The setter is on the shared `CanExportRecords` trait, so `ExportAction` and `ExportBulkAction` both have it, not on `ExportAction` alone as the checkpoint's wording implied. It takes one character or a closure returning one, checked when set and again when the export starts, before any Export row exists. The action's delimiter wins over `Exporter::getCsvDelimiter()` for the header file, every chunk file and the XLSX job that reads them back. v5 stores the value and never reads it, so this is a deliberate divergence in the direction of working. The three jobs gained a trailing `?string $csvDelimiter = null` constructor argument, and `startExport()` passes it as the seventh argument to the class named by `job()`: a custom job class with its own constructor must accept and forward it, or the delimiter is dropped for it. Amends ADR-0106:55.
- **A deferred Section keys itself from its heading, and the key does go on the wire.** The checkpoint said no wire change, and that premise was wrong: the renderer asks for a withheld node by `node.key`, and `OrielWithheldContent.vue` warns and never loads without one, so a key derived only inside `deferredLoadingKey()` would ship a section that never loads. `Section::deferLoading()` (and `heading()`, in either order) therefore sets the node key to the heading slug when the section has no `key()`. An explicit `key()` wins before or after, and a closure heading, `deferLoading(false)` or an empty slug derives nothing. The key appears on the wire only for sections that previously threw. Amends ADR-0099:122.
- **The first column may carry a summarizer.** The guard is removed. The renderer already shares the heading cell (`OrielTableSummaryRow.vue`, with a vitest that pins it). Amends ADR-0034:94.
- **A closure source implies `selectCurrentPageOnly()`.** `selectsCurrentPageOnly()` is true whenever the table has a closure source and the select-all refusal is gone, so `selectCurrentPageOnly: true` now rides the wire for such a table. A `records()` array keeps select-all and implies nothing. Amends ADR-0102:66.
- **`SelectFilter::query(Closure)`.** It replaces the equality, `whereIn` or `whereHas`, receives `query`, `data` and `state` (`['value' => x]`, or `['values' => [...]]` under `multiple()`), and runs only while the filter has a value that passed the whitelist. v5 also runs it with a blank value; Oriel's `Filter::query()` already diverged the same way. The entry named only the method, so the data shape and the run-when-active rule were taken from v5 and from `Filter::query()`. It is not served in memory, so a `records()` closure source refuses it as it refuses `Filter::query()`. Amends ADR-0012 D3.
- **`preload(false)` is a no op** wherever nothing could be lazy (not searchable, or no relationship). `preload()` resolving true without `relationship()` stays refused. Amends ADR-0061:47.
- **`accepted()` and `declined()`** on Checkbox and Toggle, as v5's `rule('accepted', $condition)`. Amends ADR-0060:19.
- **MarkdownEditor stores attachments.** `fileAttachmentsDisk()`, `fileAttachmentsDirectory()` and the store step moved from RichEditor into the shared `HasFileAttachments`, so RichEditor behaves as before and MarkdownEditor gains `saveUploadedFileAttachment(UploadedFile): array{url}`, always public as in v5 (`local` becomes `public`). Amends ADR-0056:84, which ADR-0110 had already outrun for the rich editor.
- **`fillForm()`** sets a data only prefill: a closure must resolve to an array (a url or a bool is refused, pointing at `prefill()`), null clears it, and the form modal only guard applies. The `mountUsing()` beside prefill message names it too. Amends ADR-0018:159 and ADR-0065.

### D6. Default flips

Breaking output, all four.

- **Tab and Step lay out one column** and inherit a new `Tabs::columns()` and `Wizard::columns()`. A tab's own `columns()` wins, `columns(1)` included (tracked explicitly, since 1 is now the omitted default). The container's columns are pushed to its children as it serializes and never appear on the tabs or wizard node. Renderer: `OrielTabs.vue` and `OrielWizard.vue` default 2 becomes 1. Migration: add `->columns(2)` to each tab or step that relied on two columns, or call `Tabs::columns(2)` or `Wizard::columns(2)` once. Three fixtures lost `"columns": 1` (listed below). Amends ADR-0032:23, which misread v5.
- **`Country::make()` is searchable.** `searchable(false)` unsets it. ADR-0076:75's ground, that `propUnless()` could not unset a stored prop, was fixed in `Component`. Migration: `->searchable(false)` restores the old output. Amends ADR-0076:75.
- **A derived page title drops the `Page` suffix** (`Str::chopEnd`; a bare `Page` keeps itself, lower case `page` is not the suffix). Migration: pin the old title with `$title`. Amends ADR-0021.
- **A null boolean IconColumn state draws nothing** instead of a red "No": the cell serializes `null`, a table cell draws no icon and announces nothing, an IconEntry draws its placeholder. `false` and `0` still draw the cross. No renderer code changed. Migration: if null should still read as No, give the attribute a boolean cast with a default, or normalise it in the `records()` rows. Amends ADR-0024.

### D7. Derived rules under composition

All seven families, behind one new hook, `CanBeValidated::derivedFormatRules()`, composed after the `in` rule and before the author's rules. Each rule is tested against the value the renderer actually submits, with the source cited in the test, and a mutation removing the hook turned 18 tests red.

1. Block `maxItems()`: the Builder's key gets a rule counting rows per type, message `oriel::validation.builder_block_max`.
2. Dates: `date_format:<storageFormat>` on all three pickers, `after_or_equal` and `before_or_equal` for the bounds (the upper bound at `23:59:59` on a DateTimePicker, as the renderer's `nativeMax` does). So the rule never refuses an untouched value, a filled string that is not already in storage shape is now parsed in `app.timezone` and reformatted, as v5's hydration does.
3. `array` on TagsInput and KeyValue.
4. `boolean` on `Radio`, `ToggleButtons` and `Select::boolean()`, replacing `withoutOptionWhitelist()` with `withBooleanOptions()`.
5. Uploads: a single FileUpload derives `new SignedUpload`, a multiple one derives `array`, `min:` and `max:` from `minFiles()` and `maxFiles()` and `SignedUpload` under `{name}.*`. `SignedUpload` gained an optional binding and FileUpload an `@internal uploadBinding()`, because `ImportAction` binds its tokens to its own key. `ImportAction` passes it.
6. Shapes: Phone `regex:/^\+[0-9]+$/`, Currency `numeric`, `min:0` unless `allowNegative()` and `decimal:0,N` for a declared `decimalPlaces()`, ColorPicker `hex_color` or a per format pattern.
7. Slider: a new `HandleSpacing` rule on a range slider's key, neighbouring gaps within `minDifference()` and `maxDifference()` and in order, with `slider_min_difference` and `slider_max_difference` messages. The lang file gained three keys, not the two the coordinator had cleared.

Additive for hand written requests. A composing request now refuses values the control cannot produce, and the date reshaping changes what an edit form shows for a filled string in another shape (an `attributesToArray()` ISO string from a `date` cast, a TIME column's seconds on a minutes field). Migration: an app that accepted another shape on purpose replaces the key in `ownRules()`. Amends ADR-0073, ADR-0066:86, ADR-0042 and ADR-0076:55.

### D8. Record conditions in a page header

Built whole, as a v5 shaped change. DeleteAction uses `hidden(fn (mixed $record) => isTrashed)`, RestoreAction and ForceDeleteAction use `visible(...)`. `visibleForRecord()` and `hiddenForRecord()` are `@deprecated` aliases of `visible()` and `hidden()`. `hasRecordVisibility()` became `isAskedPerRow()` and `isVisibleForRecord()` became `recordConditionsHold()`. The action fields, `declaresRecordConditions()`, `refuseRecordConditionsAt()`, `refuseRecordConditionsInSlots()` and the page walker `refuseRecordConditionsInBody()` are deleted, along with every call to them. A resource page header can now draw `DeleteAction` and its siblings against the page record.

Migration:

- Replace `visibleForRecord()` and `hiddenForRecord()` with `visible()` and `hidden()`.
- An action that declares both forms of one pair now keeps only the last call. Fold both conditions into one closure.
- Your own `hidden()` on DeleteAction, or `visible()` on RestoreAction or ForceDeleteAction, now replaces the trashed check, as in v5. Include `SoftDeleteState::isTrashed($record)` in it.
- A record closure on an action drawn where no record is lent now runs on draw: type the record nullable.
- A `*ForRecord` closure that names no record now hides or shows the action outright rather than per row.

Amends ADR-0080 D1, ADR-0123 I12 and ADR-0122 D13 (the modal refusal is superseded).

## The free wins

All 52 are built. One line each, with the deviations the reports name.

**Forms, Http and uploads**

1. `CustomField::fillDefault()` keeps a structured value whole, and an empty array clears the default.
15. A composing request refuses a Precognition request that reached it without `HandlePrecognitiveRequests` (`LogicException`); Oriel's own routes pass because `Precognition::answer()` sets the flag. Migration: add the middleware to the route the form submits to.
16. `$get('../x')` and `$get('/x')` follow v5's `resolveRelativeStatePath()` (a leading `/` is absolute, each `../` climbs one container). `$set` shares the resolver. ADR-0048:178's claim that v5 has no relative vocabulary was false.
17. `MountedItem::fromRequestOrFail()` throws the same `ValidationException` a malformed item does.
18. `addBetweenAction()` refuses a closure typed `Action` or with a parameter named `$action`, naming the fix. Migration: pass `true`, `false` or a boolean closure.
19. `disabledOn()` on every container, through the shared `CanBeDisabled`.
20. `Repeater::defaultItems(int|Closure)`, with the guards run on the resolved count.
47. `default()` and the date bounds accept numbers and `DateTimeInterface`; the three pickers share a new `FormatsTemporalState` trait.
48. `minItems()` and `maxItems()` on a multiple Select and CheckboxList through `CanLimitItemsLength` (`array`, `min:`, `max:` under composition); either on a single select is refused. The counts stay off the wire, since the renderer draws no limit. v5's select also stops the reader adding past the limit, which is recorded as a renderer follow-up and not built. ADR-0073:122's claim that v5's multiple Select and CheckboxList never carry the limits was false.
49. `Select::boolean()`, refused with `multiple()` as ToggleButtons refuses it.
50. `FileUpload::validateUpload(Request, string $key = 'file')` checks the declaration (`file`, `mimetypes:`, `max:` and `min:`, and v5's aspect ratio dimensions rule) and returns the `UploadedFile`.
52. KeyValue `keyPlaceholder()` and `valuePlaceholder()` default to the labels. This one has a renderer half in `OrielKeyValue.vue`.

**Testing, imports, exports and routing**

2. Every `SchemaAssertions` method takes an array node, a `Component`, an `Envelope` or a `Page`.
3. `assertSchemaComponentStateSet()`, a Closure form of `assertSchemaStateSet()` and v5's `assertEquals` (the comparison is now loose, `3` matches `'3'`). Deviation: the entry did not say what the closure receives, so it gets every serialized default keyed by the name that addresses it, and a field with no default is absent.
4. `OrielImports::tableRoutes()` and `OrielExports::tableRoutes()` return a new `RouteGroup` whose `middleware()`, `withoutMiddleware()`, `where()` and `defaults()` reach every route and whose `name()` suffixes the siblings. The submit routes exclude `HandlePrecognitiveRequests`, as the resource routes do. The table is a `Closure(Request): Table`, built per request.
5. A custom `nodeType()` is checked when the node is built. Deviation: the check is a `configure()` override, not an `instantiate()` override, because `Custom::make()` sets its holder type after `instantiate()`. It lives in the `GuardsApplicationNode` trait so `CustomComponent` and `CustomField` both get it with no edit to either class. Migration: only a class whose `nodeType()` is already invalid and that was never serialized newly throws; fix `nodeType()`.

**Resources, actions and notifications**

6. `RelationManager::routes(except:)` accepts `store` and `update` and asks for each request only when that route binds. One existing test asserted `store` was refused and now uses `show`.
7. `Resource::rowRouteUrl()` returns a route with `{key}` in place of `record`. `Resource::deleteAction()`, `restoreAction()` and `forceDeleteAction()` and `RelationManager::deleteAction()` (through `writeAction()`, so a read only manager hides it) point the presets at the right route. The resource presets are for list rows; a record page header keeps `DeleteAction::make()->action(routeUrl('destroy', ['record' => $record]))`.
8. `Resource::getTable()` defaults the source to `getModel()::query()`. A new public `Table::hasDataSource()` tells a `records()` table apart, so no try and catch probe is needed.
9. `Resource::form()` is no longer abstract and returns the form unchanged.
10. `modifyRecordSelectOptionsQuery()`, whose default delegates to `modifyPickerQuery()` so an existing override is still honoured.
11. `$recordLabel` is deprecated for `$modelLabel`. Deviation: `getRecordLabel()` carries `@deprecated`, but the property and `modifyPickerQuery()` are deprecated in prose only, because phpstan-deprecation-rules reports the bridge call and a suppression is not allowed.
12. `$isGlobalSearchForcedCaseInsensitive`, folding case through `LikeTerm::foldsCaseInsensitively()` on the driver of the query being constrained, relation paths included.
13. `recordNavigation()` on record pages and `RecordNavigation::record(Model|int|string)` (withdrawn, see ADR-0075's amendment).
14. `Resource::requestForm()` is `prepareForm(authorForm(Form::make()))`.
40. An `action()` or `url()` closure that resolves to a non string is refused. Migration: return the url string and move the work into the route it names.
41. A preset's confirmation gives way to a non empty `schema()`; an author's own `requiresConfirmation()` still pairs with it as a refusal. Built by recording whether `instantiate()` turned confirmation on, so the six confirming presets (the bulk ones too) needed no edit.
42. `method()` takes get, post, put, patch or delete in any case, stores it lowercased, and is refused beside `url()` in either order. Migration: `method('head')` and any other verb now throw, and `method()` beside `url()` throws.
43. `ActionGroup::actions()` as v5's name for `schema()`.
44. `Notification::status()` is public and validated against the four names the toaster draws (the toaster crashes on an unknown one), null clears it, and `send()` returns `static` on Notification and Effect. There is no closure form, since Notification evaluates none.
45. `BulkProcessingReport::notification()` returns the unsent notification.
46. `Notification::storedFor($notifiable)`.

**Tables, columns and filters**

27. IconColumn: static `icon()`, `boolean(Closure|bool)`, and `color()` honoured in boolean mode. `->boolean(false)` used to be a no op and now means not boolean, and a column that set `color()` while relying on the true and false colours gets `color()` in both states, as in v5.
28. Grouping: strings in `groups()`, a direction in `defaultGroup()` (carried on the wire as `group.direction`), and the default group pair checked at serialization and resolution so call order is free. A `defaultGroup()` naming an undeclared id now throws at serialization instead of at the call.
30. A `VerticalAlignment` enum, taken by `Column::verticalAlignment()`. `Flex` and the repeater `TableColumn` still take strings.
31. `completeEdit()` returns `['cell' => ...]` read after the hook ran. The return type moved from `void` to an array, so callers that ignore it are unaffected.
32. `searchDebounce()` takes `'500ms'` or `'1s'`; the wire stays integer milliseconds.
33. `money()` takes a per row currency closure, asked only after the null and non numeric states pass through.
34. `Table::selectedQuery(Request)`. `Table::export()` still builds its own selection query and was not switched over.
35. Saved views omit the delete control where the authorization closure refuses it, through a new wire key `savedViews.items[].undeletable` (true only) read by `OrielTableSavedViews.vue`. The closure now also runs once per view per render.
36. The three filter layout setters take null, closure and string.
37. Renderer: no filter trigger or count badge for `BeforeContent` and `AfterContent`, recorded as a divergence from v5, which draws a trigger that toggles nothing.
38. `recordActionsColumnLabel()`, overriding the `translations.actions` key the renderer already reads.
39. `filtersApplyAction()`, `filtersResetAction()` and `filtersRemoveAllAction()` take a plain string; an empty literal is refused.

**Layout and display**

21. `Flex::alignment()`, with `align()` as a deprecated alias. `justify` stays refused.
22. `imageSize()`, `imageWidth()` and `imageHeight()` on ImageColumn and ImageEntry, `size()` deprecated. Equal axes collapse to `size`, so no fixture changed. The renderer half for independent axes landed in `displayTuners.ts` and `OrielTableCell.vue` with v5's rule: height is the declared height or the default, width is the declared width, else the height when circular, else automatic.
23. `UnorderedList::columns(1)` emits one column; the only omitted value is `['sm' => 2]`. The array only `lg` collapse is not part of this change.
24. Entries placed directly in a Form read the form's record (`Entry` reads the reactive context's record when no Infolist set one, and an Infolist's own record wins). Inside a relation container the refusal stays, through a new readonly `ReactiveContext::relationScoped` flag.
25. `copyMessage()` implies `copyable()` on entries and columns, null exempt. A copyable already declared, a closure included, is kept, on Text too, where it was overwritten with `true`. It now throws beside `url()` or `action()`, where it was silently inert. Migration: drop the message or the link.
26. `Chart::dataset(..., options: [...])`, merged under the mapped keys so `label`, `data` and the colours win and `borderWidth` and `tension` are only defaults (`OrielChart.vue`).
29. ImageColumn and ImageEntry `disk()`, `visibility()` and `defaultImageUrl()`, with v5's rules (a stored path resolves through a disk only when one is declared; a private disk gets `temporaryUrl()` with the plain `url()` as the fall through). Deviation: `checkFileExistence()` was added, which v5 has and the entry did not list, because without it a remote disk pays one request per image with no way off.
51. `markdown()` on TextEntry and TextColumn. The value is converted by `MarkdownRenderer` and then crosses the same `RichContentRenderer` sanitizing belt every html cell does, convert first and sanitize after, never skipped, so the doctrine on markup stays whole. `limit()`, `words()` and `badge()` are refused as for `html()`.

## Migration lines

Every breaking item in one place. A line names what to change, and positional and additive callers are unaffected unless stated.

- `disabled(disabled: $x)` to `disabled(condition: $x)`. (D2)
- `numeric(decimals: 2)` to `numeric(decimalPlaces: 2)`. (D2)
- `summaries(page:, all:)` to `summaries(pageCondition:, allTableCondition:)`. (D2)
- `reorderable('c', 'desc')` to `reorderable('c', direction: 'desc')`. (D3)
- Delete each of the seven inert calls named under D4.
- Add `->columns(2)` to a tab or step that relied on two columns, or set it on `Tabs` or `Wizard`; `->searchable(false)` on a Country field that should not search; pin `$title` on a page that kept the `Page` suffix; give a null boolean attribute a cast if it should still read as No. (D6)
- Replace `visibleForRecord()` and `hiddenForRecord()` with `visible()` and `hidden()`, fold doubled conditions into one closure, include `SoftDeleteState::isTrashed($record)` in an own `hidden()` or `visible()` on the soft delete presets, and type the record nullable in a closure drawn where none is lent. (D8)
- A composing request refuses what a control cannot produce; replace the key in `ownRules()` if another shape was intended. (D7)
- Add `HandlePrecognitiveRequests` to a route a composing form submits to. (Free win 15)
- Pass `true`, `false` or a boolean closure to `addBetweenAction()`. (Free win 18)
- Return a url string from an `action()` or `url()` closure. (Free win 40)
- `method()` takes one of five verbs and not beside `url()`. (Free win 42)
- Fix an invalid `nodeType()`. (Free win 5)
- Drop `copyMessage()` or the link beside it. (Free win 25)
- `->boolean(false)` on an IconColumn is no longer a no op. (Free win 27)

## Consequences

- **Fixtures.** `fixtures/nodes/tabs.json`, `fixtures/pages/tabbed-form.json` and `fixtures/nodes/wizard.json` lost `"columns": 1`, which is the omitted default now (D6). `fixtures/nodes/callout-custom-status.json` is deleted, because a status outside the four can no longer be built (D4), and the renderer's tolerance for a hand written unknown status moved into `callout-unknown-status.test.ts`. No other fixture changed.
- **Wire.** New or newly emitted keys: `savedViews.items[].undeletable`, `group.direction`, `imageWidth` and `imageHeight` on a column definition, a dataset's `options`, a deferred Section's node `key`, `selectCurrentPageOnly: true` for a closure source, and `recordActionsColumnLabel()` through the existing translation key. No key was renamed.
- **Renderer.** `OrielChart.vue`, `OrielTabs.vue`, `OrielWizard.vue`, `OrielImageEntry.vue`, `OrielKeyValue.vue`, `OrielTableSavedViews.vue`, `OrielTableToolbar.vue` (comments), `filterFormClasses.ts`, `displayTuners.ts`, `OrielTableCell.vue`, and the `SavedViewItem` type, with new vitest files for each behaviour. No build and no playground browser suite was run by the builders.
- **Docs images to regenerate.** `docs/images/tables/filters/layout/before-content.png` and its dark twin lose the filter button, and the tabs and wizard images where a tab or step holds more than one field now lay out in one column.
- **Playground.** `OrielContainerChromePage` loses the unknown status callout and its browser test, `align()` becomes `alignment()`, tabs and steps that used two columns gained `columns(2)`, two `mountUsing()` closures dropped `: array`, four relation managers moved from `$recordLabel` to `$modelLabel`, and `CollaboratorsRelationManager` registers with `except: ['store']`. The browser suite has not been run on any of it.
- **Existing tests changed because an elected change altered them.** `PageTest`, `CalloutTest`, `WizardTest`, `PageDeferLoadingTest`, `TableGroupingTest`, `TableReorderTest`, `TableSummariesTest`, `TableRecordsClosureTest`, `ActionArgumentsTest`, `MountUsingRowTest`, `RowModalContentRecordTest`, `SoftDeleteTest`, `RelationManagerReadOnlyTest`, `OmittedRoutesTest`, `CountryCurrencyPhoneTest`, `SelectBreadthTest`, `BuilderParityTest` (three mount closures and one removed fixture entry).
- **Rows.** The matching rows in `docs/filament-parity.md` are updated to the state above. No status changed, so the 1.0 gap count is unchanged.
- **Not part of this record.** Rounds two and three of the checkpoint (D9 to D42) are open, and the checkpoint file itself is the elections' record.

## Corrected by ADR-0146 (2026-10-20)

D1's bullet "Deliberately not widened: `Column::sortable()`" rested on a false claim about v5. In v5.9.0 the Closure in the first position of `sortable(bool|array|Closure $condition = true, ?Closure $query = null)` is the boolean condition, which `isSortable()` evaluates, and the sort query is the separate second parameter, so a boolean closure was never ambiguous. `Column::sortable()` accepts a Closure condition now, resolved with no record each time the flag is read (ADR-0146 D20). The checkpoint's closure half of tc#11 is closed by that, and the "Not part of this record" bullet's round two is recorded in ADR-0146.

Free win 15 (a composing request refuses a Precognition request that reached it without the middleware) is kept, and is still the only check at request time. The review's D17 adds the render time check beside it (ADR-0146).

## Amendment (2026-10-23): the cheap Part C elections

Three small elections are built, and two are closed as by design. Each v5 ground was re-read at v5.9.0 on the day.

**Q2, `IconColumn::formatStateUsing()` formats first.** v5's `Column` carries no `CanFormatState` (`tables/src/Columns/Column.php` lists its traits and it is not among them), and only `TextColumn` mixes it in (`TextColumn.php:39`), so v5's `IconColumn` has no formatting and resolves its icon and colour from the raw `getState()` (`IconColumn.php:172` onward). Oriel's `Column` and `Entry` both carried the slot through `CanFormatState` while the icon cell ignored it, so `formatStateUsing()` was accepted and did nothing. The shared `HasIconDisplay` now formats the state before it resolves the icon, the colour, the boolean reading and the accessible label, so `IconColumn` and `IconEntry` cannot drift. An unformatted cell serialises exactly as before, and no fixture changed. The docs page carries the divergence: Oriel only.

**Q3, country labels follow the application locale.** v5 has no Country field, so there is nothing to mirror. `Countries::name()` and the collation read `app()->getLocale()` where they read PHP's default locale, so `Country::make()`, `Countries::options()` and `Phone`'s country list follow the application. An explicit locale argument still wins. This is breaking in the small: an application whose locale differs from `intl.default_locale` sees its labels change language. The field's docs page states the default and that it is Oriel's own.

**Q5, `Stat::iconPosition()` is refused at the call.** v5's `Stat` positions only its description icon (`StatsOverviewWidget/Stat.php:100` and `:170`, `descriptionIcon()` and `getDescriptionIconPosition()`) and has no `iconPosition()` at all. Oriel's `Stat` inherited one from `HasTextIcon`, which serialised a prop the renderer never reads. The method now throws `InvalidArgumentException` naming `descriptionIcon()`. No test, doc or fixture used it.

**Q4, `pushColumns()` keeps v5 parity.** Closed as by design. v5's `columns()` is a reset followed by `pushColumns()` (`tables/src/Table/Concerns/HasColumns.php:41` to `:51`), the reset clearing the pushed set too, and Oriel's is the same shape (`HasColumns.php:58`). A push made inside `Table::configureUsing()` therefore survives only on a table that never calls `columns()`, in both.

**Q6, `minFiles()` stays a server rule.** Closed as by design. v5 reads `getMinFiles()` only to build the `min` validation rule (`BaseFileUpload.php:711`), and its FilePond configuration takes `maxFiles` alone (`forms/resources/js/components/file-upload.js:234`). The renderer's `OrielFileUpload.vue` mirrors that, enforcing `maxFiles` in the browser and leaving `minFiles` to the composed `min:` rule.
