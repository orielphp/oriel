# ADR-0130: The trio's tails, the locked type selector, the editor's aliases, the inline label's residue and the picker's last members

Status: accepted

Date: 2026-10-02

## Terms used in this record

- **The trio**: the three small rows of ADR-0129 (the Resource record title, the `inlineLabel()` cascade and the polymorphic picker) plus its rider (v5's class aliases).
- **The tails**: what ADR-0129 left open on each of them, and what its adversarial review filed.
- **The options route**: the GET a searchable select asks for its choices, under the visibility gate of ADR-0121.
- **The discriminator**: the value that tells a shared route which of several candidates a request means. Here it is the polymorphic picker's chosen type.
- **A locked type selector**: a type selector disabled on the edit page, so a reader cannot change which type the record holds.
- **The display door**: `RichContentRenderer`, the one place where stored markup becomes markup on a page. **The belts** are the three filters it applies (ADR-0128).
- **The declared select**: the key select as the author built it, the one the options route and the save judge, as against the copy a per-type callback shapes.
- **Own chrome**: a field that draws its own label and frame instead of going through the shared field frame of ADR-0081.
- **A mutant**: a deliberate one line breakage of committed code, made to prove a test can go red. A **survivor** is a mutant no test caught.

## Context

ADR-0129 shipped three small rows and a rider and left each with a sized residue: a locked type selector answered its key search 404, the editor's parse dropped a v5 document's formatting on save, the inline label sat above on five fields and on RepeatableEntry, the picker lacked two per-type members, and Resources lacked a scaffolding command. This record closes all five. The gap map goes from 13 rows to 10.

The brief and the records disagreed with the code in these places, reported as found:

1. **No sentence says the class aliases are mapped "before the belts".** The brief asks for that sentence to be corrected in ADR-0129 and the parity cell. Neither carries it. ADR-0129 D1 already says the aliases are mapped by the class filter and the colour alias is resolved by the colour pass, and the only "before the belts" sentence in the records is ADR-0128's, which is about the colour pass and is true. Nothing was edited for it. For the record: the alias is renamed inside the class filter belt (`AlignmentClassSanitizer::sanitizeAttribute`), and only the colour palette pass runs before that filter.
2. **ADR-0129 refused something v5 never offers.** It said `inlineLabelVerticalAlignment` was "refused as an author setting". v5 has no such setting, only an internal argument each field class passes to the wrapper (Start by default, Center for Toggle and Checkbox). The ADR, its divergence list and the parity cell now say that.
3. **The brief expected fixture removals from the honesty fix, and there are none.** No fixture carries `inlineLabel` on a rich editor, repeater, builder or rule builder, so stopping the wire from sending it changes no fixture byte. The check ran (`git diff --stat` over `fixtures` and `protocol` for the session's core commits is empty).
4. **CheckboxList was not on the shared frame at all.** The brief said it draws its own chrome. It drew its own label and group and silently dropped the hint family as well as the inline label. Moving it onto the frame fixes both, and a label-less list no longer emits an `aria-labelledby` that points at nothing.
5. **"The first save migrates a v5 document" is the first edit.** The editor writes its value on Tiptap's `update` event only, so an editor opened and saved without an edit sends the stored string back unchanged. The display door still reads it, so nothing is lost, but the wording was wrong.
6. **The MorphToSelect row cannot honestly be `full`.** The brief says the row goes full. Five v5 members stay refused on stated grounds (below), and the parser's own definition says `full` would then be false and `settled` is the status for a row built out to its refused edge.

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3031c5e3d93f215bf82daff261b358061d`) is the latest stable tag by `git ls-remote --tags`, unchanged since the previous session, and everything below was read from a fresh clone of that tag.

- `Type::modifyKeySelectUsing()`: `packages/forms/src/Components/MorphToSelect/Type.php:267-269`. `Type::forceSearchCaseInsensitive()` and `isSearchForcedCaseInsensitive()`: `Type.php:364-374`.
- Inline label inheritance: `packages/schemas/src/Concerns/HasInlineLabels.php` (`hasInlineLabel()` falls back to `getParentComponent()`), and `BelongsToParentComponent.php`, which a modal action's schema does not set. v5 therefore does not carry a container's setting into a modal either.
- The editor classes: `rich-editor/extension-lead.js`, `extension-grid.js`, `extension-grid-column.js` and `extension-text-color.js`.

## Decisions

### D1. A locked type selector answers its key search from the record

The options route had two rules for the polymorphic picker's type selector. A hidden one answers 404, which is right. A disabled one also answered 404 (ADR-0129 pinned it on purpose), so a type locked on edit left a key select that offered a search which always failed. Disabled is not hidden for a read route.

A disabled type selector now takes the discriminator from the record's stored morph type on the server, and the request's `type` must equal it exactly or the answer is 404. The request never widens what the record already says. With no record, which is the create page, it answers 404 as before. The hidden case is unchanged.

The route trust statement, each clause pinned by a test:

- A hidden type selector answers 404 even when the request matches the record.
- A disabled type selector with a record answers 200 for the stored type, and 404 for any other declared type, an undeclared one, an empty or missing one, an array, a case variant or a class name.
- A record whose stored type is null, empty, undeclared or only differs in case or whitespace answers 404 for every request value.
- A disabled type selector with no record, or with a record that does not exist, answers 404.
- An enabled type selector, with or without a record, behaves as before.
- The save was already safe: a disabled field's posted value is replaced by the record's stored value before the key rule reads it, and a test forges the posted type and shows the key is still judged against the stored type.

The adversarial review (below) found one more gap that belongs to the same decision: on the reactive POST, posted state won over the stored type for a disabled selector, so a forged posted type could make the key select embed the other type's options or carry an options URL for it. The route still refused that URL, so nothing was disclosed beyond what an enabled picker shows, but the contract "the request never widens" did not hold there. The picker's chosen type now comes from the record whenever the type selector is disabled without state and a record is held, for the key select's label, options, options URL and validation alike.

The key select keeps its options URL on a create page with a disabled type selector and no record, and the route answers 404 there, the same as for a hidden selector. Dropping the URL would need a second code path for a case the author controls.

### D2. The editor reads v5's four class names and writes Oriel's

`richTail.ts` accepts `lead`, `color`, `grid-layout` and `grid-layout-col` on parse as well as `oriel-lead`, `oriel-color`, `oriel-grid` and `oriel-grid-col`, each on the element its Oriel token is scoped to (a `div`, a `span`, a `div`, a `div`). Rendering is unchanged, so only Oriel's classes are ever written. A v5 document is migrated by the first edit.

The client parse is a second reading of stored markup, so it must not be wider than the display belt, and the review checked that. The colour name rule is unchanged: v5 stores `data-color` as Oriel does, so the editor and the server's colour pass agree, and a v5 `style` on a grid or column is dropped on parse as the server drops it. An alias beside a host utility class is kept as the Oriel token alone, which is what the server does (the brief listed it as rejected, and the server keeps the alias and strips the utility).

Proof: a vitest layer is the first red layer, since happy-dom does reproduce Tiptap's parse. It loads a document built from what v5 writes (a lead, a colour span and a nested grid with four columns), serializes it, and asserts Oriel's classes and no v5 class or style survive, with a stable second save, seven rejections (the alias on the wrong element, `leader`, `color-red`, `grid-layoutx`, an unstorable colour name) and a positive control beside each family. One browser pin edits a record whose body holds v5 markup, saves through the real editor, and asserts the request payload carries `oriel-lead`, `oriel-color`, `oriel-grid`, `oriel-grid-col` and no v5 class and no `grid-template-columns`, and that the persisted body is migrated.

### D3. The inline label: two builds, four refusals, an honest wire

CheckboxList and RepeatableEntry draw the label in its own column.

- CheckboxList now goes through the shared frame like every other field, with the group in the wide column, the label level with the first box (a `shortRow` flag on the frame drops the label row's input height), and the group named by its label.
- RepeatableEntry takes an `inlineLabel` prop: a two column wrapper from `sm`, its items, table and empty state in the wide column, and the wrapper is a `role="group"` named by its label. The naming also applies without an inline label.

RichEditor, Repeater, Builder and RuleBuilder keep the label above. The ground: block content beside a one third label column leaves the content cramped, so Oriel does not draw it there. And the wire is made honest. `drawsInlineLabel()` returns false for those four, so they no longer emit `inlineLabel: true` that the renderer ignored. A repeater's item fields still inherit the setting, and a field's own `inlineLabel()` on one of the four is accepted and has no effect. A modal action's schema stays its own root, which is v5's behaviour too.

The row closes as `settled`: built to its refused edge, the four refusals on a stated ground. It is not `full`, because v5 draws those four inline.

### D4. The scaffolding command is refused

Refused today, with the ground that a generator is tooling, not behaviour. The hand written resource is a class with `$model`, `form()` and `table()`, about a dozen lines before the author lists fields and columns:

```php
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')->required()]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(Project::query())->columns([TextColumn::make('name')->searchable()]);
    }
}
```

A generator would write those same lines from the model's columns, and it needs a schema reader and stubs Oriel does not have. The resources guide now says so. The first consumer ask reopens it. This was a maintainer veto point in the brief, and the brief carried no instruction to build it, so it is refused. The Resources row settles.

### D5. The picker's two per-type members

**`Type::modifyKeySelectUsing()`.** One key select serves every type, so the per-type callback has to run against form state. The key select carries an internal resolver (`modifyWhenResolvedUsing()`): on each serialization and each rules build it asks which type is chosen, clones the declared select, runs that type's callback on the clone, and uses the clone's props and rules. The declared select is never mutated, so one type's changes cannot reach another, and the picker-wide `modifyKeySelectUsing()` still runs first.

The review found that a per-type callback which changes visibility, disabled state or dehydration would affect only the serialized props: the options route and the save judge the declared select, so a per-type `hidden()` still answered 200 and a per-type `dehydrated(false)` still let the key be saved. The chosen design refuses loudly. A callback that changes any of those throws, naming the type, and says those belong to the picker's own `modifyKeySelectUsing()`. What a type callback may change is presentation and, through `required()` and `rule()`, validation for that type alone.

**`Type::forceSearchCaseInsensitive()`.** What Oriel's search already did per driver: `LikeTerm` emits `column like ? escape '!'` with no folding, so SQLite and a typical MySQL collation match case insensitively for ASCII and PostgreSQL's `like` is case sensitive. The flag wraps the column in `lower()` and folds the term to match. It defaults to on for PostgreSQL, as v5's does, and applies to a `Type`'s built in search only (a `getSearchResultsUsing()` closure owns its own matching, as in v5). SQLite's `lower()` folds ASCII only, so on SQLite the term is folded ASCII only: the review found that a Unicode fold of the term made a capital `É` stop matching the column it should have matched. The other option searches (Select, RelationManager, SelectFilter) are unchanged. The SQLite ASCII fold is an Oriel choice with no v5 counterpart: v5's search helpers branch only on PostgreSQL and MySQL, so v5 does nothing special on SQLite.

Members after this record: `Type::modifyKeySelectUsing()` and `forceSearchCaseInsensitive()` are built. Refused, as in ADR-0092 and ADR-0129: `types(Closure)`, `preload()`, `native()`, `allowHtml()` and `searchingMessage()`.

## Corrections

- **An empty alias is refused at declaration.** `Type::alias('')` was accepted, which is why the route's empty alias guard looked equivalent and was only untested. The declaration now throws, with a test red first. The guard `$alias !== ''` in the route is now equivalent, since the lookup can only hit a declared alias and every declared alias is non empty (the one remaining hole is a model whose `getMorphClass()` returns an empty string, which the declaration does not see). Refusing an empty alias is Oriel's own guard and not v5 parity: v5 has no `alias()` setter at all, and its `getAlias()` returns the model's morph class.
- **A posted list for a single select answers 422.** It was a 500 in `Select::guardDefaultShape` on the reactive endpoint. The shape check now throws a validation error when the mismatch came from a filled value (a posted or stored one), and still throws a plain exception for an author's own `default()` mismatch. A record value of the wrong shape on a GET answers 422 as well, where it was a 500. A list for a `multiple()` select still answers 200.
- **Row 2's mutants were re-run by the session.** ADR-0129 took them on a subagent's word and did not record which three they were, so three were derived from the ADR's own claims and run here (below).
- **The +87 core tests of ADR-0129 are reconciled.** Per file, over junit logs of the commit before ADR-0129 and the one after it: `InlineLabelTest` +21, `MorphToSelectAsyncTest` +34, `RichEditorV5AliasTest` +12, `ResourceRecordTitleTest` +7, `BuilderParityTest` +6, `DocsSnippetsTest` +3, `ProtocolFixturesTest` +3, `ReactivityTest` +1, which sums to 87. The 60 `it()` blocks in the diff become more cases because datasets expand and the three new fixtures add a builder parity, a schema and a protocol case each.

## Adversarial review

D1's route and D2's parser were each reviewed by a separate agent that wrote and deleted its own probes, with a positive control beside every negative.

**D1 (route and per-type members).** The route trust boundary held. Forged types (case, whitespace, a null byte, arrays, duplicated parameters, a class name, a numeric alias), stored type variants (null, empty, undeclared, integer, whitespace), a record from another resource, and the save with a forged posted type were all as intended. Findings and what became of each:

1. **Fixed (D5).** A per-type `hidden()`, `disabled()` or `dehydrated(false)` changed only the serialized props. The route gate answered 200 and the key was still validated and kept, where the picker level equivalent answers 404 and excludes it. Now refused loudly.
2. **Fixed (D1).** Posted state won over the stored type on the reactive POST for a disabled type selector.
3. **Fixed (D5).** On SQLite a forced search with a non ASCII term stopped matching.
4. **Noted.** A record value of the wrong shape now answers 422 where it answered 500, and never turns a correct 200 into a 422. `defaultFilled` is sticky, so an author default mismatch combined with any fill would surface as 422, and the author default still throws a plain exception.
5. **Noted.** The options route answers 200 or 404 for a disabled selector depending on whether the record's stored type equals the request's, an oracle for a type the edit page already shows, reachable only for records in the listed query, exactly as the enabled path is.
6. **Noted, pre-existing.** A 60000 character term gives a SQLite "pattern too complex" 500 on both paths. Real servers cap the URL first.

**D2 (parser).** Clean. About 55 inputs went through real Tiptap and were re-parsed, and nowhere does the client read wider than the server belt on the four aliases. One finding is filed and two are recorded:

1. **Filed, XS, pre-existing.** A link keeps any `class` it arrives with, so the client is wider than the server's class filter there and a host utility class inside the editing surface survives a re-save. The display door still strips it. The fix is a `class` override on the configured link in `OrielRichEditor.vue`.
2. **Accepted.** A vertical tab separating an alias from another class is not read as a separator by the client's `classList`, while PHP's `\s+` split reads it as one, so the wrapper is lost on save. v5 never writes that character.
3. **Recorded.** The first edit migrates, not the first save (context 5).

## Filed

- A link inside the editor keeps a `class` (XS, above).
- CheckboxList's extra content slots still do not render, because the adapter does not receive its node (`orielReceivesNode`). Pre-existing, found while moving it onto the frame (XS-S).

## Divergences from v5

- A `Type`'s key select callback may not change visibility, disabled state or dehydration (v5 lets it).
- The forced case insensitive search is on by default for PostgreSQL in a `Type`'s built in search only, and folds the term ASCII only on SQLite.
- The four block editors keep the label above where v5 draws it inline.

## Deviations from the brief

1. The MorphToSelect row is `settled`, not `full` (context 6).
2. No fixture changed for D3's honesty fix (context 3).
3. The `Type::modifyKeySelectUsing()` and `forceSearchCaseInsensitive()` implementations were written before their tests, so their tests were not seen red first. They were proved with mutants run by the session instead (below), and the review fixes after them were red first.
4. Row 2's three mutants had to be derived, since none were recorded.
5. The brief's "alias beside a utility class is rejected" is the reverse of what the server does, and the client now agrees with the server.

## Verification

See the session report. The mutants the session ran itself, all against committed work and hand reverted with `git diff --stat` shown before and after:

- **D1 and corrections.** The empty alias throw removed, the default shape guard forced off, the `defaultFilled` assignment removed, the stored type equality forced true, the disabled block skipped and the hidden abort skipped each turned the named tests red. One survivor, `$stored !== ''` removed, is equivalent: an empty stored type fails the equality against any non empty request, and an empty request is refused by the route's own empty alias guard.
- **D2.** Seven mutants on `richTail.ts` (the alias branch dropped, widened to a substring match, each of the four call sites' alias name changed, and the written class changed back to v5's) all turned vitest red. A served proof ran 1 to 0 to 1: with the mutant built into both bundles the browser pin failed on `class="oriel-lead"`, and passed again after both bundles were rebuilt from the restored source.
- **D3.** The four `drawsInlineLabel()` overrides flipped to true each turned the dataset red, and seven renderer mutants (the column class, the besideValue array, the `inline-label` binding, the group naming and the label id) turned vitest red. The `shortRow` mutant survived vitest and was killed by the browser geometry pin, `8.375 is less than 6`.
- **D5.** The per-type resolver, its clone, its two call sites, the gate comparison and its three parts, the driver default, the `lower()` wrap, the term fold and its ASCII branch, and each of the option search call sites turned tests red. One survivor, the relation path of the option search, was found and killed by a new test (compiled SQL for three drivers and a live SQLite case sensitive pragma test).
- **Row 2.** The reactive seed removed, the leaf's own setting made to lose to its container, and the draw gate made to ignore `drawsInlineLabel()` each turned `InlineLabelTest` red. The frame's column class removed survived vitest entirely (a layout class has no unit assertion) and was killed in the served browser, where five geometry tests failed and `check:classes` also refused the build.

## Consequences

The 1.0 gap is 10 rows (4 `missing`, 6 `partial`), down from 13. The three rows that left it are `settled`, so the dashboard moves 9 partial and 25 settled to 6 partial and 28 settled with 176 full unchanged. The truncated cell ceiling holds at 1: the one truncated bullet left is not a row cell of this session's.
