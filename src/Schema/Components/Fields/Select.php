<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * A choice field (ADR-0006, broadened by ADR-0031). Options serialize as an
 * ordered array of {value, label} objects so option order and value types
 * survive the wire, and the initial selection reuses the shared `default`
 * prop. multiple() switches to array state (ADR-0027 compound contract),
 * searchable() to a combobox presentation, optionsUrl() adds the async
 * options contract (a read-only GET returning pairs, ADR-0018 D3
 * containment), and relationship() preloads options from an Eloquent
 * relation resolved through the schema's model context (Form::model() or
 * the owning table's query model). The current value's pair is guaranteed
 * present at serialization through the selectedOptions prop (ADR-0031 D5),
 * so a prefilled form renders its label with zero fetches.
 */
final class Select extends Field
{
    use HasAffixes;
    use HasPlaceholder;
    use NormalizesOptions {
        optionValuesForValidation as protected closedOptionValuesForValidation;
    }

    /**
     * The two option-form slots (ADR-0053 D2b). Kebab-case because the protocol
     * requires it of every slot name, and symmetric because the alternative was one
     * form in `children` and the other in a slot.
     */
    public const string CREATE_OPTION_SLOT = 'create-option';

    public const string EDIT_OPTION_SLOT = 'edit-option';

    /**
     * The placeholder an editOptionUrl() carries, substituted client side with the
     * selected value. Deliberately the SAME token a row action's url uses
     * (ADR-0012 D4), because it means the same thing: the key of the one record
     * this url addresses.
     */
    public const string OPTION_KEY_PLACEHOLDER = '{key}';

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private ?Closure $getSearchResultsUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $getOptionLabelsUsing = null;

    private int|Closure $optionsLimit = 50;

    /**
     * The declared server-side search columns (ADR-0061 V2). Null is "the
     * author never said", which the accessor answers with the relationship's
     * title attribute; an empty array cannot arise, because the setter only
     * writes this from a non-empty array literal it also validates.
     *
     * @var list<string>|null
     */
    private ?array $searchColumns = null;

    /**
     * Tri-state on purpose (ADR-0061 D1). Null is "the author never said", which
     * is not the same fact as `preload(false)`: the first takes v5's default and
     * the second is an explicit request the guards can refuse where v5 would
     * accept it and do nothing.
     */
    private bool|Closure|null $preloaded = null;

    private string|Closure|null $searchPrompt = null;

    private string|Closure|null $loadingMessage = null;

    private string|Closure|null $noSearchResultsMessage = null;

    private string|Closure|null $noOptionsMessage = null;

    private string|Closure|null $createOptionUrl = null;

    private string|Closure|null $createOptionModalHeading = null;

    private string|Closure|null $editOptionUrl = null;

    private string|Closure|null $editOptionModalHeading = null;

    /**
     * The option modal's submit label and width (ADR-0061 V3).
     *
     * ORIEL-ONLY EXTENSIONS RATHER THAN PORTS, on the maintainer's election, and
     * the reason is worth keeping beside them: v5 has NO
     * `createOptionModalSubmitActionLabel()` and NO `createOptionModalWidth()` —
     * verified three times now, most recently at v5.7.6, against
     * `createOptionModalHeading` as a working positive control. Both are generic
     * `Action` chrome in v5 (`CanOpenModal.php:266` and `:336`), reachable only
     * through `createOptionAction(fn (Action))`, the closure-over-a-live-Action
     * seam ADR-0046 refused and ADR-0053 refused again.
     *
     * ONE PAIR SERVES BOTH MODALS, which is the ADR-0053 amendment this carries:
     * the create and edit modals render through one path, so a lever on one and
     * not its twin would be a fork inside a shared seam. v5's own symmetry agrees
     * on the part it has — `createOptionModalHeading()` and
     * `editOptionModalHeading()` both exist (`Select.php:309` and `:316`).
     */
    private string|Closure|null $optionModalSubmitActionLabel = null;

    private ?Width $optionModalWidth = null;

    /**
     * The two option-form slots, held here as well as on the node so each guard can
     * ask whether ITS form was declared: the base class flattens every slot
     * together, which cannot tell a create form from an edit one.
     *
     * @var list<Component>
     */
    private array $createOptionComponents = [];

    /** @var list<Component> */
    private array $editOptionComponents = [];

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    /**
     * The initial selection. For a single select it matches one option's
     * value; under multiple() it is a list of option values (ADR-0027 array
     * state, an empty list omitted per canonical form). An unset default
     * means no initial selection, so the placeholder shows.
     *
     * @param  string|int|float|array<array-key, mixed>|Closure  $default
     */
    public function default(string|int|float|array|Closure $default): static
    {
        if (is_array($default)) {
            return $this->propUnlessResolved('default', $default, []);
        }

        return $this->prop('default', $default);
    }

    /**
     * ADR-0029 fill: a scalar fills a single select as-is; a list fills a
     * multiple() select. A shape that does not fit the field's mode is caught
     * loudly at serialization, not here, because multiple() may still be a
     * closure at fill time.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);

            return;
        }

        parent::fillDefault($value);
    }

    /**
     * Switches the field to array state (ADR-0031 D4): the wire value becomes
     * a list of option values, the renderer seeds [] and renders chips through
     * the combobox composition. A multi-select is searchable by construction,
     * mirroring Filament v5's isSearchable() ?? isMultiple().
     */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /**
     * Swaps the presentation from the listbox to a combobox with a filter
     * input (ADR-0031 D5). Static options filter client-side; an optionsUrl
     * adds the async path.
     *
     * An ARRAY declares the columns the server-side search ORs across
     * (ADR-0061 V2), v5's own overload (`Select.php:504-515` at v5.7.6) and the
     * dialect `Column::searchable(['a', 'b'])` already speaks. The columns are
     * SQL and nothing else: they shape the query the options route runs and
     * never reach the wire, because a client that knew them could not use them.
     * A dot traverses, per OptionSearch's one dialect.
     *
     * @param  bool|array<array-key, string>|Closure  $condition
     */
    public function searchable(bool|array|Closure $condition = true): static
    {
        if (is_array($condition)) {
            if ($condition === []) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares searchable([]) with no columns to search. v5 accepts this and silently matches every record; pass the columns, or call searchable() to search the relationship title attribute.', $this->fieldName()));
            }

            $this->searchColumns = array_values($condition);

            return $this->propUnlessResolved('searchable', true, false);
        }

        $this->searchColumns = null;

        return $this->propUnlessResolved('searchable', $condition, false);
    }

    /**
     * The columns the server-side search ORs across: those the author declared,
     * else the relationship's own title attribute, which is the one column the
     * built-in search has always used. v5's fallback is the same `??=`
     * (`Select.php:696-705`).
     *
     * @return list<string>|null
     */
    public function searchColumns(): ?array
    {
        $columns = $this->searchColumns;

        if ($this->relationshipName !== null && $this->relationshipTitleAttribute !== null) {
            $columns ??= [$this->relationshipTitleAttribute];
        }

        return $columns;
    }

    /**
     * The async options contract (ADR-0031 D1): an app-owned GET endpoint the
     * renderer queries with ?search= through useHttp, expecting the ADR-0006
     * pairs encoding [{value, label}]. Read-only per ADR-0018 D3; the app
     * authorizes the route, and submitted values are validated by the
     * FormRequest — an async select never creates trust. An Oriel extension;
     * on a resource-owned schema, getSearchResultsUsing() and
     * relationship()->searchable() produce this URL automatically.
     */
    public function optionsUrl(string|Closure $url): static
    {
        return $this->prop('optionsUrl', $url);
    }

    /**
     * Whether a relationship's options are embedded at serialization, following
     * Filament's name and, from 2026-08-12, Filament's default (ADR-0061 D1).
     *
     * BREAKING against ADR-0031, which preloaded by CONSTRUCTION: a
     * `relationship()` select always plucked its options into the node, so the
     * parity row read "preload() as a lazy/eager switch not shipped". There are
     * now two modes and v5's default is the lazy one, so **a searchable
     * relationship select no longer ships its options** and needs `preload()` to
     * get them back. Nothing else changes: a select that is not searchable still
     * embeds, because that is v5's behaviour too and there is nothing to be lazy
     * about when the whole list renders anyway.
     *
     * WHAT v5 DOES, verified at v5.7.6: the flag is read only on the
     * relationship options path (`Select.php:1065`, `1592-1599`, `1613-1619`),
     * gating a `return null` that leaves the list empty until a search. Two
     * things it does there are NOT reproduced, per the inert-controls doctrine.
     * On a non-searchable select every one of those three sites short-circuits
     * on `! isSearchable()`, so v5 accepts `preload()` and changes nothing; here
     * an explicit `preload(false)` on such a field is refused instead. And on a
     * STATIC-options select v5's non-relationship branch flips
     * `hasDynamicOptions()` true, costing a round trip per dropdown open that
     * re-fetches the identical array it already rendered; here `preload()`
     * without `relationship()` is refused rather than reproduced.
     */
    public function preload(bool|Closure $condition = true): static
    {
        $this->preloaded = $condition;

        return $this;
    }

    /**
     * A form for creating a new option without leaving this one (ADR-0046),
     * following Filament's name. The renderer opens the fields in a modal over
     * whatever the field already sits in.
     *
     * The submit is an ordinary Inertia visit to the route createOptionUrl()
     * names, so the form's validation, its error path, and the modal that stays
     * open on failure are the shipped machinery, unchanged.
     *
     * BREAKING, ADR-0053 D2b. These fields used to serialize as the node's own
     * CHILDREN. They now ride the named `create-option` slot, because the edit
     * form needed a home of its own and one of the two forms sitting in `children`
     * while the other sat in a slot would have been a shape a reader has to learn
     * rather than read. The AUTHORING surface is unchanged; what moved is the wire.
     *
     * @param  list<Component>  $components
     */
    public function createOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares createOptionForm() with no fields; a create modal needs at least one field to fill.', $this->fieldName()));
        }

        $this->createOptionComponents = $components;

        return $this->slot(self::CREATE_OPTION_SLOT, $components);
    }

    /**
     * A form for editing the option currently selected, without leaving this field
     * (ADR-0053 D2), following Filament's name. It rides the named `edit-option`
     * slot beside the create form, and the affordance appears only while something
     * is selected, which is v5's own `visible(fn () => filled($this->getState()))`.
     *
     * HOW THE MODAL COMES UP FILLED, which is the half v5 does differently. v5
     * reads the selected record server side at open time
     * (`fillEditOptionActionFormUsing`, defaulting to
     * `getSelectedRecord()?->attributesToArray()`) inside the live component that
     * owns the field. Oriel has no live component, so the fill is the shipped
     * prefill seam (ADR-0018 A2): the renderer GETs editOptionUrl() when the modal
     * opens and fills the form from the JSON it returns. That keeps v5's actual
     * property, which is that the values are read FRESH rather than replayed from
     * whatever the client happened to be holding.
     *
     * @param  list<Component>  $components
     */
    public function editOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() with no fields; an edit modal needs at least one field to fill.', $this->fieldName()));
        }

        $this->editOptionComponents = $components;

        return $this->slot(self::EDIT_OPTION_SLOT, $components);
    }

    /**
     * Both forms at once, following Filament's name and its body: v5's
     * `manageOptionForm()` is sugar that calls `createOptionForm()` and
     * `editOptionForm()` with the same schema, and so is this. The two urls are
     * still named separately, because a create posts to a collection and an edit
     * addresses one record.
     *
     * @param  list<Component>  $components
     */
    public function manageOptionForm(array $components): static
    {
        // Cloned for the second slot rather than aliased: the same instance in two
        // slots would be one object the tree reaches twice, and every traversal
        // that writes to a component (fill(), the reactive walk) would then write
        // to it twice. A Component's clone is deep through children and slots.
        return $this->createOptionForm($components)->editOptionForm(
            array_map(static fn (Component $component): Component => clone $component, $components),
        );
    }

    /**
     * The route the create form submits to, which validates, creates, flashes
     * the pair with CreatedOption, and redirects back.
     *
     * RULE 10, STATED. Filament v5 does this work in a closure
     * (`createOptionUsing()`) executed inside the Livewire component that owns
     * the field, and reaches the built modal through a second closure
     * (`createOptionAction()`). Neither seam exists here: Oriel has no live
     * server component and no server-side action resolution (the ADR-0018 D3
     * deferral), so the work moves to a route the app owns, and the field names
     * that route. The name follows the shipped `optionsUrl()` rather than v5's
     * `createOptionAction()`, because that method takes a closure that mutates
     * an Action object and reusing the name for a URL would be a false friend.
     */
    public function createOptionUrl(string|Closure $url): static
    {
        $this->createOptionUrl = $url;

        return $this;
    }

    /**
     * The create modal's heading, following Filament's name exactly. It is the only
     * chrome setter v5 has for this modal (re-verified at v5.7.6), which is why the
     * two beside it carry Oriel's own names rather than v5's absent ones.
     */
    public function createOptionModalHeading(string|Closure $heading): static
    {
        $this->createOptionModalHeading = $heading;

        return $this;
    }

    /**
     * The label on the option modal's submit button, replacing the localized
     * default ("Create" on the create modal, "Save" on the edit one).
     *
     * ONE SETTER FOR BOTH MODALS, not `createOptionModalSubmitActionLabel()` and a
     * twin: v5 has neither name to follow (ADR-0061 V3), both modals render through
     * one path, and a select that declares only one of the two forms is the common
     * case, so the shared name says what it does without an author having to write
     * the same string twice. The ADR-0053 amendment records this.
     */
    public function optionModalSubmitActionLabel(string|Closure $label): static
    {
        $this->optionModalSubmitActionLabel = $label;

        return $this;
    }

    /**
     * The option modal's width, over the same `Width` enum and the same wire key an
     * Action's `modalWidth()` uses (ADR-0061 V3), so one vocabulary describes every
     * modal Oriel opens. An enum rather than a string because the renderer maps a
     * fixed set of tokens to classes and a free string would silently paint nothing.
     */
    public function optionModalWidth(Width $width): static
    {
        $this->optionModalWidth = $width;

        return $this;
    }

    /**
     * The route the edit form reads from and submits to, carrying `{key}` where the
     * selected value goes. The renderer substitutes it, GETs the url when the modal
     * opens to fill the form, and submits to the same url, so ONE route states both
     * halves of an edit and there is nothing to keep in step.
     *
     * RULE 10, STATED. v5's setter is `updateOptionUsing()`, not `editOptionUsing()`
     * (which does not exist at v5.7.5, checked because an earlier annotation
     * assumed it), and it is a closure run inside the Livewire component that owns
     * the field, which then mutates its own options array in place. Oriel owns
     * neither half, so the work moves to a route the app owns and the field names
     * it, exactly as createOptionUrl() re-shaped createOptionUsing(). The name
     * follows the shipped url setters rather than v5's `editOptionAction()`, which
     * takes a closure over an Action object no field here builds.
     */
    public function editOptionUrl(string|Closure $url): static
    {
        $this->editOptionUrl = $url;

        return $this;
    }

    /**
     * The edit modal's heading, following Filament's name. As with the create
     * modal, it is the only chrome setter v5 has for this one: there is no
     * editOptionModalSubmitActionLabel() and no width setter (verified at v5.7.5),
     * v5 reaching both only through the editOptionAction() closure that does not
     * port. The submit label defaults to the localized `Save`, which is the label
     * v5 hardcodes on this modal.
     */
    public function editOptionModalHeading(string|Closure $heading): static
    {
        $this->editOptionModalHeading = $heading;

        return $this;
    }

    /**
     * The debounce in milliseconds before a search fires, following Filament
     * (v5 default 1000). Omitted from the wire at the default.
     */
    public function searchDebounce(int|Closure $debounce): static
    {
        return $this->propUnlessResolved('searchDebounce', $debounce, 1000);
    }

    /**
     * Caps the relationship preload and the resource options route's query,
     * following Filament (v5 default 50). Server-side only, never serialized;
     * an app-owned optionsUrl endpoint enforces its own limit.
     */
    public function optionsLimit(int|Closure $limit): static
    {
        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * The Filament-named request-time closure (ADR-0030's category) behind
     * the async search. It never serializes: on a resource-owned schema it is
     * served by the resource options route (ADR-0031 D2), which injects the
     * `search` term; anywhere else serialization throws, naming optionsUrl()
     * as the alternative.
     */
    public function getSearchResultsUsing(Closure $callback): static
    {
        $this->getSearchResultsUsing = $callback;

        return $this;
    }

    /**
     * Resolves the current value's label when it is absent from the options
     * (ADR-0031 D5, the edit-value guarantee). Evaluated at serialization with
     * `value` injected; the pair rides the selectedOptions prop.
     */
    public function getOptionLabelUsing(Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * The multiple() twin of getOptionLabelUsing(), following Filament's
     * plural naming: evaluated with `values` injected, returning a
     * value-to-label map for the current values absent from the options.
     */
    public function getOptionLabelsUsing(Closure $callback): static
    {
        $this->getOptionLabelsUsing = $callback;

        return $this;
    }

    /**
     * Resolves the options from an Eloquent relationship (ADR-0031 D6): the
     * related titleAttribute plucked keyed by the related primary key at
     * serialization, modifyQueryUsing applied, capped at optionsLimit —
     * preload by construction. Resolution needs model context: Form::model()
     * supplies it on a page form (the Resource pages call it automatically),
     * and a table supplies its query model to action-schema fields. With
     * searchable() on a resource-owned schema, the resource options route
     * serves the built-in title-attribute search and the field serializes
     * its optionsUrl automatically.
     */
    public function relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null): static
    {
        if ($name === '' || $titleAttribute === '') {
            throw new InvalidArgumentException('A relationship select requires a non-empty relationship name and title attribute.');
        }

        if ($this->hasProp('options')) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares both options() and relationship(); they are mutually exclusive.', $this->fieldName()));
        }

        $this->relationshipName = $name;
        $this->relationshipTitleAttribute = $titleAttribute;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * Author overrides for the combobox chrome, following the v5 names. Each
     * resolves at serialization into the node's translations bag over the
     * localized default (the ADR-0030 D3 pattern).
     */
    public function searchPrompt(string|Closure $message): static
    {
        $this->searchPrompt = $message;

        return $this;
    }

    public function loadingMessage(string|Closure $message): static
    {
        $this->loadingMessage = $message;

        return $this;
    }

    public function noSearchResultsMessage(string|Closure $message): static
    {
        $this->noSearchResultsMessage = $message;

        return $this;
    }

    public function noOptionsMessage(string|Closure $message): static
    {
        $this->noOptionsMessage = $message;

        return $this;
    }

    /**
     * Supplies the model the relationship() resolves against (ADR-0031 D6).
     * Called by Form::model() and by the owning table for action-schema
     * fields; idempotent, first context wins.
     *
     * @param  class-string<Model>  $model
     */
    public function resolveUsingModel(string $model): void
    {
        $this->modelClass ??= $model;
    }

    /**
     * Whether this field has a server-side search the resource options route
     * can serve (ADR-0031 D2): an explicit getSearchResultsUsing closure, or
     * the built-in relationship search when the field is searchable (a
     * multiple select is searchable by construction).
     */
    public function hasAsyncSearch(): bool
    {
        if ($this->getSearchResultsUsing !== null) {
            return true;
        }

        return $this->relationshipName !== null
            && ((bool) $this->evaluate($this->propValue('searchable')) || (bool) $this->evaluate($this->propValue('multiple')));
    }

    /**
     * Executes the server-side search for the resource options route
     * (ADR-0031 D2), returning the ADR-0006 pairs encoding. The explicit
     * closure wins; otherwise the built-in relationship search runs the
     * title-attribute LIKE with modifyQueryUsing applied, capped at
     * optionsLimit.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function searchResults(string $search): array
    {
        if ($this->getSearchResultsUsing !== null) {
            $results = $this->evaluate($this->getSearchResultsUsing, ['search' => $search]);

            return is_array($results) ? OptionList::normalize($results) : [];
        }

        $query = OptionSearch::apply(
            $this->relationshipQuery(),
            $this->searchColumns() ?? [],
            $search,
            sprintf('search column on the select "%s"', $this->fieldName()),
        );

        return $this->pluckPairs($query->limit($this->resolvedOptionsLimit()));
    }

    protected function type(): string
    {
        return 'select';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $searchable = (bool) ($props['searchable'] ?? false);

        $this->guardPreload($searchable);
        $this->guardSearchColumns();

        if ($this->relationshipName !== null) {
            if (array_key_exists('options', $props)) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares both options() and relationship(); they are mutually exclusive.', $this->fieldName()));
            }

            if ($this->preloadsOptions($searchable)) {
                $props['options'] = $this->pluckPairs($this->relationshipQuery()->limit($this->resolvedOptionsLimit()));
            } else {
                if (! array_key_exists('optionsUrl', $props)) {
                    throw new InvalidArgumentException(sprintf('The select "%s" is a searchable relationship select that does not preload, so its options come from the async endpoint, and it has none. Give it optionsUrl(), put it on a resource-owned schema (which injects the resource options route), or call preload() to embed the options as before.', $this->fieldName()));
                }

                // A POSITIVE flag: Vue coerces an absent boolean prop to false,
                // so "lazy" is what travels and "preloaded" is the absence.
                $props['lazyOptions'] = true;
            }
        }

        $props = $this->withNormalizedOptions($props);

        $multiple = (bool) ($props['multiple'] ?? false);
        $combobox = $multiple || (bool) ($props['searchable'] ?? false) || array_key_exists('optionsUrl', $props);

        $this->guardDefaultShape($props, $multiple);

        if ($this->getSearchResultsUsing !== null && ! array_key_exists('optionsUrl', $props)) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares getSearchResultsUsing() outside a resource context; the closure needs the resource options route to serve it, or use optionsUrl() with your own route.', $this->fieldName()));
        }

        $selected = $this->resolveSelectedOptions($props, $multiple);

        if ($selected !== []) {
            $props['selectedOptions'] = $selected;
        }

        if ($combobox) {
            $props['translations'] = $this->comboboxChrome($multiple);
        }

        $createOption = $this->resolveCreateOption($multiple);

        if ($createOption !== null) {
            $props['createOption'] = $createOption;
        }

        $editOption = $this->resolveEditOption($multiple);

        if ($editOption !== null) {
            $props['editOption'] = $editOption;
        }

        return $props + $this->affixProps();
    }

    /**
     * The base's helper, narrowed to a non-null string: every call site here
     * interpolates the name into an exception message, so '' is the useful
     * answer for an unnamed select rather than null.
     */
    protected function fieldName(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }

    /**
     * The default's shape must match the field's mode (ADR-0031 D4): a list
     * requires multiple(), and multiple() rejects a scalar. Checked at
     * serialization because multiple() may be a closure until then.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardDefaultShape(array $props, bool $multiple): void
    {
        if (! array_key_exists('default', $props)) {
            return;
        }

        if (is_array($props['default']) && ! $multiple) {
            throw new InvalidArgumentException(sprintf('The select "%s" has a list default but is not multiple().', $this->fieldName()));
        }

        if (! is_array($props['default']) && $multiple) {
            throw new InvalidArgumentException(sprintf('The multiple select "%s" requires a list default.', $this->fieldName()));
        }
    }

    /**
     * Whether the options ride the node (ADR-0061 D1). v5's own gate, read the
     * other way up: it returns null from the options query when searchable and
     * not preloaded, which is the one case that does not embed.
     */
    private function preloadsOptions(bool $searchable): bool
    {
        if (! $searchable) {
            return true;
        }

        return $this->preloaded !== null && (bool) $this->evaluate($this->preloaded);
    }

    /**
     * The two shapes where v5 accepts preload() and nothing happens. Both are
     * refused rather than reproduced, per the inert-controls doctrine, and both
     * name the state the author is actually in.
     */
    private function guardPreload(bool $searchable): void
    {
        if ($this->preloaded === null) {
            return;
        }

        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares preload() without relationship(), and there is nothing to preload: declared options already ride the node, and an author-supplied optionsUrl cannot be resolved server-side. Drop preload().', $this->fieldName()));
        }

        if (! $searchable && ! (bool) $this->evaluate($this->preloaded)) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares preload(false) without searchable(), which would do nothing: a select that renders its whole list has no lazy mode to elect. Add searchable(), or drop preload(false).', $this->fieldName()));
        }
    }

    /**
     * The two shapes where declared search columns would compile to no SQL
     * (ADR-0061 V2). Both are about a COMPANION declaration, so neither is
     * decidable in the setter, which is the placement ADR-0061 D1 and V1 both
     * used. v5 accepts the first and searches nothing; the second it resolves
     * silently in the closure's favour.
     */
    private function guardSearchColumns(): void
    {
        if ($this->searchColumns === null) {
            return;
        }

        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares searchable() with columns but no relationship(), and there is no query for those columns to search: declared options filter client-side on their labels, and an author-supplied optionsUrl is the app\'s own route. Drop the columns, or add relationship().', $this->fieldName()));
        }

        if ($this->getSearchResultsUsing !== null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares searchable() with columns and getSearchResultsUsing(); the closure owns the whole search, so the columns would never run. Drop one of the two.', $this->fieldName()));
        }
    }

    /**
     * The edit-value guarantee (ADR-0031 D5): every current value's pair is
     * present at serialization. Values already among the options need
     * nothing; the rest resolve through a targeted relationship whereIn or
     * the author's getOptionLabel(s)Using closure. With neither surface the
     * prop is honestly omitted and the renderer falls back to the raw value.
     *
     * Under ADR-0061 D1's lazy mode there ARE no options, so every current
     * value takes the resolution path and the pair is the only thing that can
     * render the label. The guarantee gets stronger there, not weaker.
     *
     * @param  array<string, mixed>  $props
     * @return list<array{value: mixed, label: mixed}>
     */
    private function resolveSelectedOptions(array $props, bool $multiple): array
    {
        $default = $props['default'] ?? null;
        $values = $multiple ? (is_array($default) ? array_values($default) : []) : ($default !== null ? [$default] : []);

        if ($values === []) {
            return [];
        }

        $options = is_array($props['options'] ?? null) ? $props['options'] : [];
        $known = array_column($options, 'value');
        $missing = array_values(array_filter($values, static fn (mixed $value): bool => ! in_array($value, $known, true)));

        if ($missing === []) {
            return [];
        }

        if ($this->relationshipName !== null) {
            $query = $this->relationshipQuery();

            return $this->pluckPairs($query->whereIn($query->qualifyColumn($query->getModel()->getKeyName()), $missing));
        }

        if ($multiple && $this->getOptionLabelsUsing !== null) {
            $labels = $this->evaluate($this->getOptionLabelsUsing, ['values' => $missing]);
            $pairs = [];

            foreach ($missing as $value) {
                if (is_array($labels) && (is_string($value) || is_int($value)) && array_key_exists($value, $labels)) {
                    $pairs[] = ['value' => $value, 'label' => $labels[$value]];
                }
            }

            return $pairs;
        }

        if (! $multiple && $this->getOptionLabelUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelUsing, ['value' => $missing[0]]);

            return $label === null ? [] : [['value' => $missing[0], 'label' => $label]];
        }

        return [];
    }

    /**
     * The combobox chrome (ADR-0031 D8), emitted only when a combobox mode
     * renders so a plain select's wire stays byte-identical. The per-chip
     * remove template reuses the tags key under multiple().
     *
     * @return array<string, string>
     */
    private function comboboxChrome(bool $multiple): array
    {
        $chrome = [
            'search_prompt' => $this->overriddenChrome($this->searchPrompt, 'forms.select_search_prompt'),
            'loading' => $this->overriddenChrome($this->loadingMessage, 'forms.select_loading'),
            'no_results' => $this->overriddenChrome($this->noSearchResultsMessage, 'forms.select_no_results'),
            'no_options' => $this->overriddenChrome($this->noOptionsMessage, 'forms.select_no_options'),
        ];

        if ($multiple) {
            $chrome['remove'] = $this->chrome('forms.tag_remove');
        }

        return $chrome;
    }

    /**
     * The create-option chrome (ADR-0046), emitted as one object beside the form
     * that rides the `create-option` slot, or null when the field declares no
     * create form at all.
     *
     * The three guards are stated here rather than at the setters because the
     * order an author chains them in is their business: what has to hold is
     * that the serialized node is coherent. A form with no url has nowhere to
     * submit; a url or a heading with no form describes a modal that never
     * opens, which is the silently-inert setter the ADR-0018 D8 unification
     * existed to delete.
     *
     * @return array<string, mixed>|null
     */
    private function resolveCreateOption(bool $multiple): ?array
    {
        if ($this->createOptionComponents === []) {
            if ($this->createOptionUrl !== null || $this->createOptionModalHeading !== null) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares create-option chrome without createOptionForm(), so the modal it describes can never open.', $this->fieldName()));
            }

            return null;
        }

        if ($this->createOptionUrl === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares createOptionForm() without createOptionUrl(), so the form has nowhere to submit. Point it at a route that creates the record and flashes CreatedOption::make().', $this->fieldName()));
        }

        $url = $this->evaluate($this->createOptionUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved createOptionUrl() to something other than a non-empty string.', $this->fieldName()));
        }

        $chrome = [
            'url' => $url,
            'label' => $this->chrome('forms.create_option_label'),
            'heading' => $this->overriddenChrome($this->createOptionModalHeading, 'forms.create_option_heading'),
        ];

        // ONLY WHEN DECLARED, unlike the edit modal's. The create modal's three
        // words are all "Create", so the renderer reuses `label` as the submit
        // label and a serialized default would be the same string twice — the
        // canonical-minimisation rule, and the reason no frozen fixture moves.
        if ($this->optionModalSubmitActionLabel !== null) {
            $chrome['submitLabel'] = $this->overriddenChrome($this->optionModalSubmitActionLabel, 'forms.create_option_label');
        }

        // "Create & create another" (ADR-0093), and the multiple() gate is v5's
        // own (`forms/src/Components/Select.php:289` at v5.8.4). It is not a
        // shortcut: this field appends a created option under multiple() and
        // REPLACES otherwise, so on a single select the second create would
        // silently discard the first. There is no author setter, because v5 has
        // none either — the word is chrome and the affordance is the feature.
        if ($multiple) {
            $chrome['createAnotherLabel'] = $this->chrome('forms.create_another_option_label');
        }

        return $this->withOptionModalChrome($chrome);
    }

    /**
     * The chrome both option modals share (ADR-0061 V3). Width is the only member
     * that can be genuinely absent, so it is the only one this adds conditionally,
     * keeping canonical minimisation: a modal with no declared width takes the
     * renderer's default exactly as an Action's does.
     *
     * @param  array<string, mixed>  $chrome
     * @return array<string, mixed>
     */
    private function withOptionModalChrome(array $chrome): array
    {
        if ($this->optionModalWidth !== null) {
            $chrome['width'] = $this->optionModalWidth->value;
        }

        return $chrome;
    }

    /**
     * The edit-option chrome (ADR-0053 D2), shaped exactly like its create sibling
     * so the renderer opens both modals through one path, plus the two guards this
     * one needs of its own.
     *
     * THE PLACEHOLDER IS REQUIRED, not optional. An edit url without `{key}`
     * addresses the same record whatever is selected, which is not an edit of the
     * selected option; it is a bug that would look like one only for the first row
     * an author tried. Refused with the token named.
     *
     * MULTIPLE IS REFUSED, and it is refused rather than accepted-and-ignored (D5).
     * v5 has no edit affordance under `multiple()` at all: `getEditOptionAction()`
     * returns null when `isMultiple()` and even the label-refresh listener is gated
     * off (verified at v5.7.5). So the CAPABILITY here matches v5 exactly; what
     * differs is that v5 accepts the setter and silently renders nothing, and this
     * says so. There is no per-chip edit in either.
     *
     * @return array<string, mixed>|null
     */
    private function resolveEditOption(bool $multiple): ?array
    {
        if ($this->editOptionComponents === []) {
            if ($this->editOptionUrl !== null || $this->editOptionModalHeading !== null) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares edit-option chrome without editOptionForm(), so the modal it describes can never open.', $this->fieldName()));
            }

            return null;
        }

        if ($multiple) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() beside multiple(), and editing one of several selected options is not a surface this field has: Filament v5 has none either, its edit action returning null for a multiple() select. Drop editOptionForm() or drop multiple().', $this->fieldName()));
        }

        if ($this->editOptionUrl === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() without editOptionUrl(), so the form has nowhere to read from or submit to. Point it at a route carrying %s that returns the option\'s values on GET and flashes UpdatedOption::make() on submit.', $this->fieldName(), self::OPTION_KEY_PLACEHOLDER));
        }

        $url = $this->evaluate($this->editOptionUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved editOptionUrl() to something other than a non-empty string.', $this->fieldName()));
        }

        if (! str_contains($url, self::OPTION_KEY_PLACEHOLDER)) {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved editOptionUrl() to "%s", which carries no %s placeholder, so it would edit the same record whichever option is selected.', $this->fieldName(), $url, self::OPTION_KEY_PLACEHOLDER));
        }

        return $this->withOptionModalChrome([
            'url' => $url,
            'label' => $this->chrome('forms.edit_option_label'),
            'heading' => $this->overriddenChrome($this->editOptionModalHeading, 'forms.edit_option_heading'),
            // The two modals' submit defaults still differ — the create modal's
            // three words are all "Create", while this one is labelled "Edit" and
            // submits with "Save", which is what v5 hardcodes on it. What changed
            // in ADR-0061 V3 is that both are now OVERRIDABLE, through one setter,
            // rather than the edit modal alone carrying a hardcoded default.
            'submitLabel' => $this->overriddenChrome($this->optionModalSubmitActionLabel, 'forms.edit_option_submit'),
        ]);
    }

    private function overriddenChrome(string|Closure|null $override, string $key): string
    {
        if ($override !== null) {
            $resolved = $this->evaluate($override);

            if (is_string($resolved)) {
                return $resolved;
            }
        }

        return $this->chrome($key);
    }

    /**
     * The related query the relationship options, search, and edit-value
     * resolution all share, with modifyQueryUsing applied (a request-time
     * closure injected with `query`, ADR-0030 D1 semantics).
     *
     * @return Builder<covariant Model>
     */
    private function relationshipQuery(): Builder
    {
        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" has no relationship() to resolve.', $this->fieldName()));
        }

        if ($this->modelClass === null) {
            throw new InvalidArgumentException(sprintf('The relationship select "%s" needs model context: call Form::model() after the schema is complete, or declare it on a resource form or a table action schema.', $this->fieldName()));
        }

        $model = new $this->modelClass;
        $name = $this->relationshipName;

        if (! method_exists($model, $name)) {
            throw new InvalidArgumentException(sprintf('The select "%s" names an unknown relationship "%s" on %s.', $this->fieldName(), $name, $this->modelClass));
        }

        $relation = $model->{$name}();

        if (! $relation instanceof Relation) {
            throw new InvalidArgumentException(sprintf('The select "%s" expects "%s" on %s to be an Eloquent relationship.', $this->fieldName(), $name, $this->modelClass));
        }

        $query = $relation->getRelated()->newQuery();

        if ($this->modifyRelationshipQueryUsing !== null) {
            $query = $this->evaluateBuilder(
                $this->modifyRelationshipQueryUsing,
                ['query' => $query],
                $query,
                sprintf('modifyRelationshipQueryUsing() on select "%s"', $this->fieldName()),
            );
        }

        return $query;
    }

    /**
     * Plucks the related titleAttribute keyed by primary key into pairs, the
     * key's native type preserved (ADR-0006 value typing: an integer key
     * reaches the wire as an integer).
     *
     * @param  Builder<covariant Model>  $query
     * @return list<array{value: mixed, label: mixed}>
     */
    private function pluckPairs(Builder $query): array
    {
        $pairs = [];

        foreach ($query->pluck($query->qualifyColumn((string) $this->relationshipTitleAttribute), $query->getModel()->getKeyName()) as $value => $label) {
            $pairs[] = ['value' => $value, 'label' => is_scalar($label) ? (string) $label : ''];
        }

        return $pairs;
    }

    private function resolvedOptionsLimit(): int
    {
        $limit = $this->evaluate($this->optionsLimit);

        return is_numeric($limit) ? (int) $limit : 50;
    }

    /**
     * An OPEN option set derives no whitelist: a select that also searches an
     * endpoint, a relationship, or a search closure offers values its static
     * list never names (ADR-0031 E2, the static list shows when the search is
     * empty), so an `in` over that list would refuse honest input. The
     * application's FormRequest carries the `exists`/`in` for those.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        if ($this->hasProp('optionsUrl') || $this->getSearchResultsUsing !== null || $this->relationshipName !== null) {
            return null;
        }

        return $this->closedOptionValuesForValidation();
    }

    /** The whitelist applies to each chosen value (`{name}.*`), since the state is a list. */
    protected function validatesOptionsPerItem(): bool
    {
        return $this->evaluate($this->propValue('multiple'), $this->evaluationBag()) === true;
    }
}
