# Oriel public PHP API checkpoint

Source: 138 proposals from eight reviewers in the 2026-10-19 API review, each checked against the code today, Filament v5.9.0 source and the decision records. Paths are relative to ~/Code/oriel unless they start with `vue3/` (~/Code/oriel-vue3), `pg/` (~/Code/oriel-playground) or `v5/` (a local copy of the v5.9.0 source). Proposal ids are `area#n` from the input.

Counts: 135 verified (3 failed), 52 free wins, 42 decisions in 3 rounds, 19 dropped (3 failed, 16 merged into a surviving entry).

## 1. Free wins

Additive, low risk, no design question. One line each: what, why, size, evidence.

All 52 built on 2026-10-19 (ADR-0145 records the build, its deviations and the migration lines).

1. CustomField keeps an array on fill (adv#0, fill half only): `Form::fill()` silently drops a structured custom value. XS. src/Schema/Components/Fields/Field.php:359, src/Schema/Components/Fields/CustomField.php:18
2. SchemaAssertions accept a Component, Envelope or Page (adv#3): every page test repeats `envelope()->toArray()['schema']`. XS. src/Testing/SchemaAssertions.php:83
3. Add `assertSchemaComponentStateSet()`, a Closure form, and v5's `assertEquals` (adv#4): Set uses assertSame while NotSet uses assertNotEquals, so both can fail at once. S. src/Testing/SchemaAssertions.php:136, :171; v5/schemas/src/Testing/TestsSchemas.php:191, :206
4. `OrielImports::tableRoutes()` / `OrielExports::tableRoutes()` returning a group like PageRoutes (adv#7): three hand registered import routes can carry different middleware. S. docs/advanced/imports.mdx:250; src/Routing/PageRoutes.php:19
5. Validate a custom `nodeType()` in `instantiate()` (adv#8): the docblock promises unconstructable invalid states but it throws only at serialization. XS. src/Schema/CustomComponent.php:13, src/Schema/Component.php:261
6. Relation manager `routes(except:)` accepts `store` and `update`, and asks for each request only when bound (res#2): attach only managers name dummy requests. S. src/Resources/RelationManagers/RelationManager.php:78, :1005; pg/app/Resources/RelationManagers/CollaboratorsRelationManager.php:16
7. A `{key}` route helper plus `Resource::deleteAction()/restoreAction()/forceDeleteAction()` and the missing `RelationManager::deleteAction()` (res#3, an#7, tfa#8): docs teach a `__KEY__` str_replace or a hard coded path. S. src/Resources/Resource.php:408; docs/resources/authorization-and-tenancy.mdx:140; src/Resources/RelationManagers/RelationManager.php:1209
8. Default a resource table's source to `getModel()::query()` when table() sets none (res#6): the model is declared twice in every resource. S. src/Resources/Resource.php:152@696f1e40; src/Schema/Components/Table.php:1561
9. Make `Resource::form()` non abstract, like infolist() and v5 (res#7): index only resources return the form unchanged. XS. src/Resources/Resource.php:107; v5/filament/src/Resources/Resource.php:58
10. Add `modifyRecordSelectOptionsQuery()` with `modifyPickerQuery()` as a deprecated alias (res#10, query half): v5's recordSelect vocabulary, which the sibling statics already use. XS. src/Resources/RelationManagers/RelationManager.php:914; v5/actions/src/AttachAction.php:145
11. Deprecate `RelationManager::$recordLabel` in favour of `$modelLabel` (res#11): two singular labels with different reach. XS. src/Resources/RelationManagers/RelationManager.php:116, :1430, :1444
12. `$isGlobalSearchForcedCaseInsensitive` on Resource, folding on pgsql by default (res#12): global search is the one search that skips LikeTerm's rule. S. src/Resources/Concerns/HasGlobalSearch.php:206; src/Schema/Support/LikeTerm.php:112; v5/filament/src/Resources/Resource/Concerns/HasGlobalSearch.php:26
13. `recordNavigation()` on record pages, and `RecordNavigation::record(Model|int|string)` (res#14): three inputs the page already knows. (withdrawn 2026-11-25, see ADR-0075's amendment.) S. src/Schema/Components/RecordNavigation.php:38@b607002e; docs/resources/viewing.mdx:138@b607002e
14. `Resource::requestForm()` = `prepareForm(authorForm(Form::make()))` (res#15): the documented recipe skips authorForm(). XS. docs/resources/overview.mdx:152; src/Resources/Resource.php:317
15. A composing request refuses a Precognition request that reached it without the middleware (fs#1): otherwise live() blur runs the controller. Oriel's own `Precognition::answer()` sets the flag, so it passes. S. src/Http/Concerns/ComposesSchemaValidation.php:124; src/Http/Precognition.php:24
16. `$get('../x')` and `$get('/x')` in StatePath (fs#2): ADR-0048:178 says v5 has none, but v5 does. S. src/Schema/Support/StatePath.php:22@696f1e40; v5/schemas/src/Components/Concerns/HasState.php:851
17. `MountedItem::fromRequestOrFail()` (fs#8): item routes are only reached from an item, and repeater.mdx:316 calls a method on a nullable. XS. src/Actions/MountedItem.php:54
18. `addBetweenAction()` refuses a closure typed `Action` with a message (fs#10): a ported v5 call dies with a container error. XS. src/Schema/Components/Fields/Builder.php:165; v5/forms/src/Components/Builder.php:330
19. `disabledOn()` on containers (fs#11, additive half): containers have visibleOn()/hiddenOn()/disabled() only. XS. src/Schema/Concerns/CanBeDisabled.php:18; src/Schema/Components/Fields/Field.php:281
20. `Repeater::defaultItems(int|Closure)` (fs#13): v5 takes a Closure and min/maxItems beside it do. XS. src/Schema/Components/Fields/Repeater.php:160; v5/forms/src/Components/Repeater.php:724
21. `Flex::alignment()` with `align()` as a deprecated alias (ld#0): ADR-0032:66 misread v5's name. XS. src/Schema/Components/Flex.php:61; v5/schemas/src/Components/Flex.php:21
22. `imageSize()/imageWidth()/imageHeight(int|string|Closure)` on ImageEntry and ImageColumn, `size()` deprecated (ld#6, tc#8): v5's names, which Image already uses; size() lacks the Closure its docblock promises. S. src/Schema/Concerns/Display/HasImageDisplay.php:74; src/Schema/Components/Image.php:44
23. `UnorderedList::columns(1)` emits one column (ld#7): the wire default is 1 while the renderer default is `{sm: 2}`, so the call is swallowed. XS. src/Schema/Components/UnorderedList.php:50; vue3/src/components/OrielUnorderedList.vue:41
24. Entries placed directly in a Form read the form's record (ld#9): the Infolist wrapper only repeats it. Inside a relation container keep today's refusal. S. src/Schema/Entries/Entry.php:167; src/Schema/Components/Infolist.php:65
25. `copyMessage()` implies `copyable()` on entries and columns, as on Text (null exempt) (ld#13): two rules for one pair. XS. src/Schema/Concerns/StylesStatelessText.php:87; src/Schema/Concerns/Display/CanBeCopied.php:39
26. `Chart::dataset(..., options: [...])` merged under the mapped keys (ld#16): no area, mixed or dual axis chart is possible. S. src/Schema/Components/Chart.php:116; vue3/src/components/OrielChart.vue:153
27. IconColumn: static `icon()`, `boolean(Closure|bool)`, and `color()` honoured in boolean mode (tc#3): ADR-0024:51 specified the wider signatures. XS. src/Schema/Concerns/Display/HasIconDisplay.php:36, :47, :139
28. Grouping: strings in `groups()`, a direction in `defaultGroup()`, the pair check at serialization (tc#5): v5 shape; strings hit an engine Error today. S. src/Schema/Components/Table/Concerns/CanGroupRecords.php:46, :72, :266
29. ImageColumn `disk()`, `visibility()`, `defaultImageUrl()` (tc#7): FileUpload already speaks them. S. src/Schema/Concerns/Display/HasImageDisplay.php; v5/tables/src/Columns/ImageColumn.php:63
30. A `VerticalAlignment` enum (tc#9): the only v5 support enum Oriel lacks. XS. src/Schema/Enums/; src/Schema/Columns/Column.php:474@696f1e40
31. `completeEdit()` returns the `{cell}` body (tc#12): each controller rebuilds the wire contract. XS. src/Schema/Components/Table/Concerns/HasEditableColumns.php:142; docs/tables/columns/editable.mdx:421
32. `searchDebounce()` accepts v5's duration string (tc#15): pollingInterval() on the same table does. XS. src/Schema/Components/Table/Concerns/CanSearchRecords.php:48; v5/tables/src/Table/Concerns/CanSearchRecords.php:70
33. `money()` takes a per row currency Closure (tc#16): v5 does; the workaround loses money()'s null handling. S. src/Schema/Concerns/Display/FormatsNumericState.php:40; v5/tables/src/Columns/Concerns/CanFormatState.php:221
34. `Table::selectedQuery(Request)` (tfa#2): ADR-0050:49 waited for a second consumer; pg NotificationReadController and Table::export() are two. S. pg/app/Http/Controllers/NotificationReadController.php:33; src/Schema/Components/Table.php:918
35. Saved views omit the delete control where the authorization closure refuses (tfa#3): a control certain to be refused. S. src/Schema/Components/Table/Concerns/HasSavedViews.php:80, :169
36. Filter layout setters take null, Closure and string (tfa#9): a configureUsing() width cannot be cleared on an inline layout. XS. src/Schema/Components/Table/Concerns/HasFilterLayout.php:42, :55, :71
37. Renderer: no filter trigger for BeforeContent/AfterContent, recorded as a divergence (tfa#13): the button toggles nothing. XS. vue3/src/lib/filterFormClasses.ts:36, :78
38. `recordActionsColumnLabel()` (tfa#14): v5 has it; the header is a fixed translation. XS. v5/tables/src/Table/Concerns/HasRecordActions.php:76
39. `filtersApplyAction()` and siblings accept a plain string (tfa#15): the closure ignores `$default` in nearly every use. XS. src/Schema/Components/Table/Concerns/HasFilters.php:219
40. Refuse an `action()`/`url()` closure that resolves to a non string (an#0): v5's handler habit runs on render and ships a dead button. XS. src/Schema/Components/Action.php:145, :1071
41. A preset's own confirmation gives way to `schema()` (an#6): the default the author never wrote blocks a normal customisation. S. src/Schema/Components/DeleteAction.php:29; src/Schema/Components/Action.php:317
42. `method()` validated and normalised at the call (get, post, put, patch, delete; get is handled at vue3/src/composables/orielAction.ts:138 and src/Schema/Components/Action.php:660), refused beside `url()` (an#9). XS. src/Schema/Components/Action.php:214
43. `ActionGroup::actions()` (an#13): v5's setter name; Callout and Notification use it. XS. v5/actions/src/ActionGroup.php:140
44. `Notification::status()` public and `send(): static`, also on Effect (an#14): v5 shape. XS. src/Notifications/Notification.php:221, :360; src/Effects/Effect.php:125
45. `BulkProcessingReport::notification()` returns the unsent notification (an#15). XS. src/Actions/BulkProcessingReport.php:102
46. `Notification::storedFor($notifiable)` (an#18): the safe scoped query is prose behind a Warning. XS. docs/notifications/database.mdx:88
47. `default()` and the date bounds accept numbers and DateTimeInterface, as fill() already does (ff#0): `minDate(now())` is a TypeError. S. src/Schema/Components/Fields/TextField.php:20; src/Schema/Components/Fields/Concerns/HasDateTuners.php:20; v5/forms/src/Components/DateTimePicker.php:408
48. `minItems()/maxItems()` on multiple Select and CheckboxList via CanLimitItemsLength; correct ADR-0073:122 (ff#2): v5 has both. S. v5/forms/src/Components/Select.php:58; v5/forms/src/Components/CheckboxList.php:37
49. `Select::boolean()` (ff#6): Radio and ToggleButtons have it; v5 Select.php:168. XS. src/Schema/Components/Fields/Radio.php:42
50. `FileUpload::validateUpload(Request)` from the declaration (ff#13): the editors already ship `validateFileAttachment()`. S. src/Schema/Components/Fields/Concerns/HasFileAttachments.php:88
51. `markdown()` on TextEntry and TextColumn through MarkdownRenderer (ff#15): docs teach Str::markdown with safety flags. S. src/Markdown/MarkdownRenderer.php:35; v5/infolists/src/Components/Concerns/CanFormatState.php:53
52. KeyValue `keyPlaceholder()/valuePlaceholder()` defaulting to the labels (ff#21). XS. src/Schema/Components/Fields/KeyValue.php:38; v5/forms/src/Components/KeyValue.php:294

## 2. Decisions

Round plan, 42 decisions in 3 rounds. Round 1 elected 2026-10-19, every decision as recommended (A). Round 2 elected 2026-10-20: A for every decision except D16 and D20, which took B. Round 3 elected 2026-10-20, every decision as recommended (A, and B for D35).

* Round 1 (8): the rules later entries inherit. D1 closure sweep, D2 parameter names, D3 reorderable positions, D4 inert configuration, D5 refusals whose ground is gone, D6 default flips, D7 derived rules under composition, D8 record conditions in a header.
* Round 2 (18): questions that inherit round 1 and do not depend on each other. D9 to D26.
* Round 3 (16): entries that depend on a round 2 verdict (D27 to D32), then the M and L build elections, placed last so rounds 1 and 2 have set their signatures (D33 to D42).

### Round 1

**D1. Closure sweep** (adv#2 canonical; merges an#2, ld#12, tc#10, tc#17, tfa#11, ff#20, tc#11 Closure half). About 40 scalar only setters (Action disabled/color/outlined/badge/modal text, column and entry label, Text/Badge color, Heading level, Tab icon, splitSearchTerms, filter booleans, Textarea rows, FileUpload disk). Widen to `T|Closure`? Amends ADR-0017.
A. Widen every non record setter now, resolved once at serialization; a row action closure asking `$record` stays refused. Uniform, matches docs/advanced/closures.mdx:6.
B. Widen only labels and Action chrome. Smaller, leaves the inconsistency elsewhere.
C. Keep the curated set. No work, docs keep overpromising.
Recommend A. Evidence: src/Schema/Components/Action.php:219, :218; src/Schema/Concerns/Display/HasDisplayLabel.php:17 vs src/Schema/Columns/ColumnGroup.php:65; v5/actions/src/Concerns/CanBeDisabled.php:11.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D2. Parameter names to v5** (fs#11 `$disabled`, ld#5 with tc#2 `$decimals`, tc#1 `$page/$all`). BREAKING for named argument callers only.
A. Rename to `$condition`, `$decimalPlaces`, `$pageCondition/$allTableCondition`. Breaks `disabled(disabled:)`, `numeric(decimals:)`, `summaries(page:, all:)`; cost is a grep, docs/infolists/text-entry.mdx:62 and the summaries snippets.
B. Keep. Ported v5 calls fail with unknown named parameter.
Recommend A. Amends ADR-0034:36 (false v5 claim). Evidence: src/Schema/Components/Fields/Field.php:96; src/Schema/Concerns/Display/FormatsNumericState.php:20 vs :40; src/Schema/Components/Table/Concerns/HasSummaries.php:41; v5/tables/src/Table/Concerns/CanSummarizeRecords.php:14.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D3. reorderable() positions** (tc#14). v5 is `($column, $condition, $direction)`; Oriel's second argument is the direction.
A. BREAKING: adopt v5 order with a Closure condition. Breaks positional `reorderable('x', 'desc')`; only tests/TableReorderTest.php:228, :344 do it.
B. Additive: keep order, add `condition:` third. No break, but v5's second argument still changes meaning.
Recommend A. Amends ADR-0055:114 (false premise). Evidence: src/Schema/Components/Table/Concerns/CanReorderRecords.php:61@696f1e40; v5/tables/src/Table/Concerns/CanReorderRecords.php:37.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D4. Refuse inert configuration at build** (ld#11, ld#14, ld#17, an#8, ff#8, an#10, adv#11). BREAKING only for calls that already do nothing: collapsible on a headingless section; Callout status outside the four names (enum or string); image `limit()` without `stacked()`; modal chrome without a modal and `outlined()` on a link; Hidden's remaining chrome setters; a mountUsing closure with a declared non void return; `href` in `extraRecordLinkAttributes()`. Migration: delete the call.
A. Refuse all seven. One doctrine, removes seven Warnings.
B. All but ld#14 and adv#11, which narrow an author value (ADR-0086 status, ADR-0134:88 href). Keeps recorded tolerances.
C. Keep the Warnings.
Recommend A (for ld#17 the alternative is to make limit() work unstacked, v5 behaviour; pick refusal unless D6 wants v5). Interacts with D14 (form modal cancel). Evidence: src/Schema/Concerns/CanBeCollapsed.php:23; src/Schema/Components/Callout.php:58; src/Schema/Concerns/Display/HasImageDisplay.php:299; src/Schema/Concerns/CanOpenModal.php:420; src/Schema/Components/Fields/Hidden.php:36; src/Schema/Concerns/CanBeMounted.php:78; docs/adr/0134-the-attribute-bag-surfaces.md:88.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D5. Lift refusals whose recorded ground is gone** (adv#10, ld#3, tc#6, tc#13, tfa#7, tfa#10, ff#7, ff#14, an#12). Each refusal's reason was superseded: working ExportAction `csvDelimiter()` (ADR-0106:55); a deferred Section keyed from its heading inside `deferredLoadingKey()` only, no wire change (ADR-0099:122, v5 Section.php:104); lift the first column summarizer throw the renderer already handles (ADR-0034:94, vue3/src/components/table/OrielTableSummaryRow.vue:66); imply `selectCurrentPageOnly()` on a closure source (ADR-0102:66, v5 HasBulkActions.php:131); `SelectFilter::query()` (ADR-0012 D3); `preload(false)` as a no op (ADR-0061:47); `accepted()/declined()` (ADR-0060:19); MarkdownEditor attachment storage (ADR-0056:84 vs ADR-0110); `fillForm()` as a data only alias of `prefill()` (ADR-0018:159 vs ADR-0065). All additive.
A. Lift all nine, one amendment per record. 
B. Lift all but adv#10 (lowest value).
C. Keep.
Recommend A.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D6. Default flips** (ld#4, ff#9, ld#18, tc#4). BREAKING output only.
* Tab and Step lay out one column and inherit a new `Tabs::columns()`/`Wizard::columns()` (v5). Breaks two column tabs; add `->columns(2)` per container. src/Schema/Components/Tabs/Tab.php:135; v5/schemas/src/Components/Tabs/Tab.php:71; ADR-0032:23 misread v5.
* `Country::make()` searchable by default; ADR-0076:75's ground is fixed (src/Schema/Component.php:1117). Restore with `searchable(false)`.
* Derived page title strips the `Page` suffix (src/Page.php:1931). Pin with `$title`.
* IconColumn boolean draws nothing for null instead of a red "No" (src/Schema/Concerns/Display/HasIconDisplay.php:138; v5 IconColumn.php:182).
A. Flip all four. B. Flip the last three, keep two column tabs. C. None.
Recommend A (v5 is the tiebreaker; the null case is an accessibility fix).
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D7. Derive the remaining contract rules under composition** (fs#9, ff#1, ff#3, ff#5, ff#12, ff#16, ff#22). Additive for hand written requests; a composing request starts refusing values the field cannot produce: Block `maxItems()`, date_format plus min/max date bounds, `array` on TagsInput and KeyValue, `boolean` on `Radio/ToggleButtons::boolean()`, SignedUpload and file counts, Phone/Currency/ColorPicker shape rules, Slider differences.
A. All seven, each format rule tested against the value the renderer actually submits.
B. Shape and security rules only (fs#9, ff#3, ff#5, ff#12); value formats later.
C. None.
Recommend A. Amends ADR-0073, ADR-0066:86, ADR-0042:62, ADR-0076:55. Evidence: src/Schema/Components/Fields/Concerns/CanBeValidated.php:294; src/Schema/Components/Builder/Block.php:55@696f1e40 (docblock already claims enforcement); src/Uploads/Rules/SignedUpload.php:12.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

**D8. Record conditions in a page header** (res#4 canonical with tfa#0). DeleteAction/RestoreAction/ForceDeleteAction throw in an Edit header because the presets use `hiddenForRecord()`.
A. Presets switch to `hidden()/visible()` reading `$record` (asked per row since ADR-0118, lent the page record in a header); `*ForRecord` become deprecated aliases. v5 shape.
B. Keep `*ForRecord`, ask them against the page record on record pages. Smaller, keeps two pairs.
C. Keep the refusal.
Recommend A. Amends ADR-0080 D1, ADR-0123 I12. Evidence: src/Schema/Components/DeleteAction.php:29@9b74bf61; src/Resources/Pages/InteractsWithHeader.php:121@4ef965cf; src/Schema/Component.php:469; v5/actions/src/DeleteAction.php:43.
**Elected 2026-10-19: A. Built 2026-10-19, see ADR-0145.**

### Round 2

**D9. Global search asks the viewAny policy** (res#0). Behaviour change, BREAKING for readers a policy refuses.
A. Default `canGloballySearch()` adds `PolicyCheck::allows('viewAny', model)`; no policy, no change. B. Keep `true`.
Recommend A: ADR-0052:71 committed to it once a policy layer landed (ADR-0124). src/Resources/Concerns/HasGlobalSearch.php:51.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D10. Reserved wire names at make()** (adv#1). BREAKING only for already broken apps.
A. Refuse the row keys on columns and `_oriel_*` on fields. B. Also `_token`/`_method`, which an app may set on purpose. C. Docs only.
Recommend A. src/Schema/Components/Table.php:1356.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D11. Derive a required action key from a literal label** (tfa#4 canonical with an#4).
A. Derive `Str::slug(label)` only where a key is required and the label is a literal; collisions still throw. Risk: a translated label yields a per locale key.
B. Keep explicit `key()`.
Recommend A. Amends ADR-0080 D1a. src/Schema/Components/Table/Concerns/HasRecordActions.php:228; src/Schema/Concerns/CanReevaluateModal.php:290.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D12. validateSave() returns validated values** (fs#5). Today raw input for every writable field, rule or not.
A. BREAKING: intersect with `validated()`; a field without a rule stops being written. B. Additive `validatedSave()`. C. Keep.
Recommend A (an unvalidated field is force filled today). src/Schema/Components/Form/Concerns/CanSaveWithoutNavigating.php:132.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D13. Composing request refuses its own attributes()/messages()** (fs#6). BREAKING; migration renames to `ownAttributes()/ownMessages()`.
A. Refuse, as rules() is. B. Keep the docs paragraph.
Recommend A. src/Http/Concerns/ComposesSchemaValidation.php:124.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D14. Form modal Cancel** (an#1). `modalCancelActionLabel()/modalCancelAction(false)` reach only a confirmation.
A. Draw v5's worded Cancel in every form modal footer, removable. Visible change to every form modal.
B. Refuse both setters on a non confirmation modal (joins D4).
Recommend A. Amends ADR-0087:33. vue3/src/components/OrielModal.vue:509; v5/actions/src/Concerns/CanOpenModal.php:538.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D15. downloads() on a toast** (an#16). A. Map each download to a link action within the action limit. B. Refuse on send(). Recommend A. src/Notifications/Notification.php:130, :344.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D16. A notification with no title** (an#17). A. Refuse in send()/sendToDatabase(), as the docs require. B. Make title nullable like v5 (body only toasts). Recommend A. src/Notifications/Notification.php:49; docs/notifications/overview.mdx:49.
**Elected 2026-10-20: B (against the recommendation). Built 2026-10-20, see ADR-0146.**

**D17. Render time Precognition middleware check** (ld#10 canonical with an#11). Free win 15 covers composing requests at request time only.
A. Also check at render, for gating wizards, `steps()` actions and live() forms, via non binding route match and gathered middleware (precedent src/Page.php:1220). Catches hand written requests; middleware resolution is fiddly.
B. Rely on free win 15 plus the Warnings.
Recommend A.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D18. Form::fill()/model() before schema()** (fs#7 canonical with ff#11). A. Store and replay in schema(). B. Throw on a form with no children. C. Keep the ordering rule. Recommend A (additive). src/Schema/Components/Form.php:114, :536.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D19. Text::badge()** (ld#15). Sugar emitting the existing Badge > Text node; color and icon then mean the badge's. A. Add. B. Keep Badge::make(). Recommend A. v5/schemas/src/Components/Text.php:77.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D20. sortable(array)** (tc#11). v5 reverses the array relative to ORDER BY (ADR-0045:122). A. Written order, recorded divergence. B. v5's reversed order. Recommend A. src/Schema/Columns/Column.php:176; v5/tables/src/Columns/Concerns/CanBeSortable.php:21.
**Elected 2026-10-20: B (against the recommendation). Built 2026-10-20, see ADR-0146.**

**D21. configureUsing() registry scoped to the container** (adv#6). A. v5's singleton plus per request scoped clone (an Octane safe copy, not a bare `scoped`). B. Keep the static and the flush. Recommend A. Amends ADR-0013. src/Schema/ComponentConfiguration.php:17@696f1e40; v5/support/src/SupportServiceProvider.php:88.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D22. Manager query string identifier in kebab case** (res#8). A. BREAKING: default to `getSlug()`; multi word managers' URL state key moves. B. Keep camel and the mandatory override. Recommend A. src/Resources/RelationManagers/RelationManager.php:366; src/Schema/Components/Region.php:36.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D23. Child routes default to the parent's registered prefix** (res#13). A. BREAKING: read the parent's registered index route (registration order now matters). B. Additive: a declared `$routePrefix` on the parent that children read. C. Keep restating. Recommend B (one source of truth, no ordering trap). src/Resources/Resource.php:548; ADR-0139:47.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D24. Owner bound relation manager API** (res#9). A. `static::for($parent)` instance delegating to today's statics. B. Keep `($resource, $parent)` everywhere. Recommend A. src/Resources/RelationManagers/RelationManager.php:557, :1502.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D25. Relationship Repeater in Form::fillRelationships()/saveRelationships()** (fs#0, M). Today a resource page neither fills nor saves it and passes `tasks` as an attribute. A. Join both walks, save from validated rows, derive the `__key` rule. B. Refuse a relationship Repeater on resource pages. Recommend A. Amends ADR-0104. src/Schema/Components/Fields/Repeater.php:34; src/Schema/Components/Form.php:152, :264; src/Resources/Pages/EditRecord.php:87@85a05969.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

**D26. Actions::make() button row** (an#5). A thin Flex whose children default to `grow(false)`, with `alignment()` and `fullWidth()`. A. Add. B. Keep per child grow(false). Recommend A. Amends ADR-0082:71, ADR-0083:124. v5/schemas/src/Components/Actions.php:50.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0146.**

### Round 3

**D27. Relation manager create, edit, delete and bulk delete factories reusing form()** (res#1, after D24). A. Add, schema from form(), chrome from the model label. B. Keep hand built. Recommend A. v5/filament/src/Resources/RelationManagers/RelationManager.php:386.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D28. Hide Oriel built actions the policy refuses** (res#5, after D8 and D24). Must call the overridable `authorizeMutation()` so button and route agree; v5 does not check attach/detach policies (v5 RelationManager.php:346) but Oriel's routes do. A. Hide defaults and factories. B. Keep (ADR-0125:145 PARK). Recommend A.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D29. Repeater::relationship() scoping** (fs#3, after D25). Today save deletes every unclaimed record of the unscoped relation, so a scoped fill deletes hidden rows. A. `relationship(?name, ?Closure $modifyQueryUsing)` scoping fill, claims and deletes; name defaults to the field. B. Docs only. Recommend A. Amends ADR-0067:91. src/Schema/Components/Fields/Concerns/CanSaveToRelationship.php:43, :198.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D30. mutateRelationshipData* hooks on relation containers** (fs#4, after D25). Resource pages have no author controller. A. Add the three. B. Keep refused. Recommend A. Amends ADR-0104:70.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D31. Section footerActions()/footerActionsAlignment()** (ld#1, after D26). A. Sugar over the D26 row. B. Keep composition. Recommend A. Amends ADR-0086:50.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D32. Opt in header hooks for any Page** (ld#2, after D26). A. Generalise InteractsWithHeader as an opt in trait. B. Keep the recipe. Recommend A. Amends ADR-0100 D1. src/Resources/Pages/InteractsWithHeader.php:109@4ef965cf.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D33. Action icon, iconPosition, iconButton, tooltip, size** (an#3, L). A. Build, ActionGroup trigger included; an icon button keeps its label as the name. B. Defer. Recommend A. src/Schema/Components/Action.php:312.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D34. Repeater and Builder item action customisers** (fs#12, M). A. `deleteAction()/cloneAction()/addAction()` in selectAction()'s bounded shape. B. Keep refused. Recommend A. Amends ADR-0062 D4. src/Schema/Components/Fields/ModalTableSelect.php:151.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D35. Repeater inside a Builder block** (fs#14, L). A. One nesting level. B. Keep refused. Recommend B until a consumer asks (cost recorded at ADR-0043:92).
**Elected 2026-10-20: B (as recommended; stays refused, recorded in ADR-0147).**

**D36. Filters as components** (tfa#1, M). `visible()/hidden()` dropping a hidden filter from the declared set, `columnSpan()`, `configureUsing()`. A. Build. B. Defer. Recommend A. src/Schema/Filters/BaseFilter.php:24@696f1e40; v5/tables/src/Filters/BaseFilter.php:8.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D37. QueryBuilder depth** (tfa#5 canonical with tfa#6, M). A. Scalar constraints across a relationship plus a searchable RelationshipConstraint picker. B. Relationship constraints only. C. Neither. Recommend A. src/Schema/QueryBuilder/Constraint.php:80 (stale "next slice"); v5/query-builder/src/Constraints/Constraint.php:226.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D38. Options route for Pages** (tfa#12 canonical with ff#17, M). A. `Page::route()` registers `_oriel/options` beside the reactive POST under the same middleware. B. Keep resources only. Recommend A. src/Page.php:167; src/Resources/Resource.php:660.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D39. createOptionUsing() on resource schemas** (ff#18, M). A. Resource route validating with the modal's rules and the create policy. B. Keep createOptionUrl() only. Recommend A. Amends ADR-0046:92.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D40. disableOptionWhen() on the four option fields** (ff#19, M). A. One concern, disabled values subtracted from the in: whitelist (ADR-0091:40, ADR-0061:210). B. Defer. Recommend A.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D41. Rescue whenVisible() regions** (adv#5, M). A. A Rescuable OptionalProp subclass plus renderer error and retry. B. Keep the documented split. Recommend A. src/Page.php:1767; vendor/inertiajs/inertia-laravel/src/OptionalProp.php:5; ADR-0070:108.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

**D42. Per row disabled() on editable columns** (tc#0, M). A. A record asking closure resolves per cell and in validateEdit(). B. Keep column wide. Recommend A (IsEditable's v5 claim is false). src/Schema/Columns/Concerns/IsEditable.php:92; v5/tables/src/Concerns/HasColumns.php:59.
**Elected 2026-10-20: A. Built 2026-10-20, see ADR-0147.**

## 3. Considered and dropped

Failed verification or not worth it:
1. adv#9 renderer seeds from props.default without a resolver: the resolver is the field marker (vue3/src/lib/formSeed.ts:15), so the fallback would seed every named display node; a renderer API question.
2. ld#8 region table adopts the region name: the same table rebuilt by a route (select all matching, export) would read state under another key (src/Schema/Components/Table/Concerns/HasQueryStringIdentifier.php:67).
3. ff#10 Country locale()/only() as a Select subclass: Select is final (src/Schema/Components/Fields/Select.php:32) and Country::make() returns a Select; the make() argument already covers it.
4. adv#0 default(mixed) half: narrows nothing in PHP terms; any subclass with `default(array|Closure)` (docs example, pg/app/Schema/AddressField.php:35) becomes a fatal signature error. Fill half kept as free win 1.
5. res#10 getRecordSelectOptionsLimit() half: v5 has no such name (limit comes from the Select). Query half kept as free win 10.

Merged:
6. an#2, ld#12, tc#10, tc#17, tfa#11, ff#20 into D1 (adv#2).
7. tc#2 into D2 (ld#5).
8. tc#8 into free win 22 (ld#6).
9. tfa#0 into D8 (res#4).
10. an#4 into D11 (tfa#4).
11. an#7 and tfa#8 into free win 7 (res#3).
12. an#11 into D17 (ld#10).
13. ff#11 into D18 (fs#7).
14. ff#17 into D38 (tfa#12).
15. tfa#6 into D37 (tfa#5).
