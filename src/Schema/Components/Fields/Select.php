<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanLimitItemsLength;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasPivotData;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithRelationship;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * Options travel as an ordered list of {value, label} so order and value types survive. multiple()
 * switches to array state, searchable() to a combobox, optionsUrl() adds async options, and
 * relationship() loads options from an Eloquent relation through the schema's model context, and
 * fills from and saves to it. The current value's pair always rides selectedOptions, so a
 * prefilled form labels it with no fetch.
 */
final class Select extends Field implements CanSaveThroughRelationship
{
    use CanLimitItemsLength {
        derivedShapeRules as private itemCountRules;
    }
    use HasAffixes;
    use HasExtraInputAttributes;
    use HasPivotData;
    use HasPlaceholder;
    use InteractsWithRelationship;
    use NormalizesOptions {
        optionValuesForValidation as protected closedOptionValuesForValidation;
    }

    /** Kebab-case, as the protocol requires of slot names. */
    public const string CREATE_OPTION_SLOT = 'create-option';

    public const string EDIT_OPTION_SLOT = 'edit-option';

    /** The same token a row action's url uses: the key of the one record the url addresses. */
    public const string OPTION_KEY_PLACEHOLDER = '{key}';

    private bool $ignoresRelationshipRecord = false;

    private ?Closure $getSearchResultsUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $getOptionLabelsUsing = null;

    private ?Closure $optionsUrlQueryUsing = null;

    private bool $validatesOptionsElsewhere = false;

    private bool $defaultFilled = false;

    private ?Closure $modifiedWhenResolvedUsing = null;

    private int|Closure $optionsLimit = 50;

    /**
     * Null means undeclared (the accessor falls back to the title attribute); never empty.
     *
     * @var list<string>|null
     */
    private ?array $searchColumns = null;

    /**
     * Null means undeclared (v5's default), which differs from an explicit `preload(false)` the
     * guards can refuse.
     */
    private bool|Closure|null $preloaded = null;

    private string|Closure|null $searchPrompt = null;

    private string|Closure|null $loadingMessage = null;

    private string|Closure|null $noSearchResultsMessage = null;

    private string|Closure|null $noOptionsMessage = null;

    private string|Closure|null $createOptionUrl = null;

    private ?Closure $createOptionUsing = null;

    /** The resource's create-option route, injected by its form; createOptionUrl() wins over it. */
    private ?string $routedCreateOptionUrl = null;

    private string|Closure|null $createOptionModalHeading = null;

    private string|Closure|null $editOptionUrl = null;

    private string|Closure|null $editOptionModalHeading = null;

    /** One pair serves both option modals, which share one render path. */
    private string|Closure|null $optionModalSubmitActionLabel = null;

    private Width|Closure|null $optionModalWidth = null;

    /**
     * Kept separately so each guard can tell which form was declared.
     *
     * @var list<Component>
     */
    private array $createOptionComponents = [];

    /** @var list<Component> */
    private array $editOptionComponents = [];

    /**
     * One option value, or a list under multiple() (an empty list is omitted).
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
     * A scalar fills a single select, a list a multiple(); a mismatch is caught at serialization,
     * since multiple() may still be a closure here.
     */
    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        $this->defaultFilled = true;

        if (is_array($value) && array_is_list($value)) {
            $this->default($value);

            return;
        }

        parent::fillDefault($value);
    }

    /**
     * Array state rendered as chips. Searchable by construction, as in v5.
     */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /**
     * v5's CanSelectPlaceholder: a single select's value can be cleared back to the placeholder,
     * the renderer's clear button, unless this is false. Only false crosses the wire.
     */
    public function selectablePlaceholder(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('selectablePlaceholder', $condition, true);
    }

    /**
     * Options 1 and 0 labelled from the localized chrome, with a `-` placeholder, as in v5.
     * Composition derives `boolean` in place of the whitelist, as on Radio.
     */
    public function boolean(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null, string|Closure|null $placeholder = null): static
    {
        return $this->withBooleanOptions($trueLabel, $falseLabel)
            ->placeholder($placeholder ?? '-');
    }

    /**
     * A combobox with a filter input; static options filter client side. An array names the
     * columns the server-side search ORs across; they shape the options route's query and never
     * reach the wire. A dot traverses a relation.
     *
     * @param  bool|array<array-key, string>|Closure  $condition
     */
    public function searchable(bool|array|Closure $condition = true): static
    {
        if (is_array($condition)) {
            if ($condition === []) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares searchable([]) with no columns to search. v5 accepts this and silently matches every record; pass the columns, or call searchable() to search the relationship title attribute.', $this->nameOrEmpty()));
            }

            $this->searchColumns = array_values($condition);

            return $this->propUnlessResolved('searchable', true, false);
        }

        $this->searchColumns = null;

        return $this->propUnlessResolved('searchable', $condition, false);
    }

    /**
     * Declared columns, else the relationship's title attribute, as in v5.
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
     * An app-owned GET the renderer queries with `?search=`, answering with {value, label} pairs.
     * Read-only; the app authorizes the route and the FormRequest validates submitted values. On a
     * resource schema, getSearchResultsUsing() and a searchable relationship produce this URL
     * automatically.
     */
    public function optionsUrl(string|Closure $url): static
    {
        return $this->prop('optionsUrl', $url);
    }

    /**
     * Whether a relationship's options are embedded at serialization, v5's name and default: a
     * searchable relationship select is lazy unless preload() is called; a non-searchable one
     * always embeds. preload(false) is a no-op wherever there is nothing to make lazy, as in v5.
     * preload() without relationship() is refused.
     */
    public function preload(bool|Closure $condition = true): static
    {
        $this->preloaded = $condition;

        return $this;
    }

    /**
     * A modal form creating a new option without leaving this one. It submits as an ordinary
     * Inertia visit to createOptionUrl(), with the shipped validation and error path. The fields
     * ride the `create-option` slot.
     *
     * @param  list<Component>  $components
     */
    public function createOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares createOptionForm() with no fields; a create modal needs at least one field to fill.', $this->nameOrEmpty()));
        }

        $this->createOptionComponents = $components;

        return $this->slot(self::CREATE_OPTION_SLOT, $components);
    }

    /**
     * A modal form editing the selected option, in the `edit-option` slot; shown only while
     * something is selected, as in v5. The renderer GETs editOptionUrl() when it opens and fills
     * the form from the JSON, so values are read fresh, as v5 reads the record server side.
     *
     * @param  list<Component>  $components
     */
    public function editOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() with no fields; an edit modal needs at least one field to fill.', $this->nameOrEmpty()));
        }

        $this->editOptionComponents = $components;

        return $this->slot(self::EDIT_OPTION_SLOT, $components);
    }

    /**
     * v5's sugar for both forms with one schema. The two urls stay separate: a create posts to a
     * collection, an edit addresses one record.
     *
     * @param  list<Component>  $components
     */
    public function manageOptionForm(array $components): static
    {
        // Cloned: one instance in two slots would be written twice by fill() and the reactive
        // walk.
        return $this->createOptionForm($components)->editOptionForm(
            array_map(static fn (Component $component): Component => clone $component, $components),
        );
    }

    /**
     * The app route the create form submits to: it validates, creates, flashes the pair with
     * CreatedOption and redirects back.
     */
    public function createOptionUrl(string|Closure $url): static
    {
        $this->createOptionUrl = $url;

        return $this;
    }

    /**
     * On a resource form, the resource's create-option route validates the modal against its
     * fields' rules, asks the related model's `create` policy when the select has a relationship,
     * and calls this with the validated `$data`. It returns the new option's key. Without it, a
     * relationship select creates the related record, as in v5.
     */
    public function createOptionUsing(?Closure $callback): static
    {
        $this->createOptionUsing = $callback;

        return $this;
    }

    /**
     * Whether the resource's create-option route creates this select's options: a create form
     * with no createOptionUrl() of its own, and a closure or a relationship to create with.
     *
     * @internal
     */
    public function createsOptionsThroughRoute(): bool
    {
        return $this->createOptionComponents !== [] && $this->createOptionUrl === null && ($this->createOptionUsing !== null || $this->relationshipName !== null);
    }

    /** @internal Called by a resource form with its create-option route. */
    public function routeCreateOptionsTo(string $url): static
    {
        $this->routedCreateOptionUrl = $url;

        return $this;
    }

    /**
     * The create modal's fields, for the route to validate against.
     *
     * @internal
     *
     * @return list<Component>
     */
    public function createOptionComponents(): array
    {
        return $this->createOptionComponents;
    }

    /**
     * Creates the option from the modal's validated data, and answers the pair the select joins.
     *
     * @internal
     *
     * @param  array<string, mixed>  $data
     * @return array{value: string|int|float, label: string}
     */
    public function createOption(array $data): array
    {
        if ($this->createOptionUsing !== null) {
            $key = $this->evaluate($this->createOptionUsing, ['data' => $data]);
        } else {
            $relation = $this->getRelationship() ?? throw new LogicException(sprintf('%s has neither createOptionUsing() nor relationship(), so nothing says how to create an option.', $this->describeField()));
            $record = $relation->getRelated()->newInstance();
            $record->fill($data)->save();
            $key = $record->getAttribute($this->keyColumn());
        }

        if (! is_string($key) && ! is_int($key) && ! is_float($key)) {
            throw new InvalidArgumentException(sprintf('The createOptionUsing() closure of %s must return the new option\'s key; it returned %s.', lcfirst($this->describeField()), get_debug_type($key)));
        }

        return ['value' => $key, 'label' => $this->createdOptionLabel($key)];
    }

    /** The label the select shows for a new key, found as it finds a selected value's. */
    private function createdOptionLabel(string|int|float $key): string
    {
        $label = null;

        if ($this->relationshipName !== null) {
            $query = $this->optionsQuery();
            $label = $this->relatedOptionPairs($query->whereIn($query->qualifyColumn($this->keyColumn()), [$key]))[0]['label'] ?? null;
        } elseif ($this->getOptionLabelUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelUsing, ['value' => $key]);
        } else {
            $options = $this->evaluate($this->propValue('options'));

            foreach (is_array($options) ? OptionList::normalize($options) : [] as $option) {
                if (is_scalar($option['value']) && (string) $option['value'] === (string) $key) {
                    $label = $option['label'];
                }
            }
        }

        return is_scalar($label) ? (string) $label : (string) $key;
    }

    public function createOptionModalHeading(string|Closure $heading): static
    {
        $this->createOptionModalHeading = $heading;

        return $this;
    }

    /**
     * Replaces the localized default ("Create", or "Save" on the edit modal). One setter for both
     * modals, which render through one path.
     */
    public function optionModalSubmitActionLabel(string|Closure $label): static
    {
        $this->optionModalSubmitActionLabel = $label;

        return $this;
    }

    /** The Width enum an Action's modalWidth() uses; a free string would paint nothing. */
    public function optionModalWidth(Width|Closure $width): static
    {
        $this->optionModalWidth = $width;

        return $this;
    }

    /**
     * One route with `{key}` for the selected value: the renderer GETs it to fill the edit form
     * and submits to it.
     */
    public function editOptionUrl(string|Closure $url): static
    {
        $this->editOptionUrl = $url;

        return $this;
    }

    /** The submit label defaults to `Save`, as in v5. */
    public function editOptionModalHeading(string|Closure $heading): static
    {
        $this->editOptionModalHeading = $heading;

        return $this;
    }

    /** Omitted at v5's default of 1000. */
    public function searchDebounce(int|Closure $debounce): static
    {
        return $this->propUnlessResolved('searchDebounce', $debounce, 1000);
    }

    /**
     * Defaults to v5's 50. Server side only; an app-owned optionsUrl endpoint enforces its own
     * limit.
     */
    public function optionsLimit(int|Closure $limit): static
    {
        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * Never serializes: on a resource schema the resource options route serves it with `search`
     * injected; elsewhere serialization throws, naming optionsUrl().
     */
    public function getSearchResultsUsing(Closure $callback): static
    {
        $this->getSearchResultsUsing = $callback;

        return $this;
    }

    /**
     * The current value's label when it is absent from the options; evaluated at serialization
     * with `value` injected, riding selectedOptions.
     */
    public function getOptionLabelUsing(Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * @internal For MorphToSelect, whose key rule is scoped to the chosen type, so the options this
     * select draws (a capped first page, or another type's) must not also close its values.
     */
    public function validatesOptionsElsewhere(): static
    {
        $this->validatesOptionsElsewhere = true;

        return $this;
    }

    /**
     * Query parameters appended to the serialized optionsUrl, resolved with the form's state, so a
     * search can carry what the reader chose elsewhere (MorphToSelect's type). Null drops the url,
     * leaving the embedded options. Not v5's: v5 reads the state on the live component.
     *
     * @internal
     */
    public function optionsUrlQueryUsing(Closure $callback): static
    {
        $this->optionsUrlQueryUsing = $callback;

        return $this;
    }

    /** The multiple() twin, with `values` injected, returning a value-to-label map. */
    public function getOptionLabelsUsing(Closure $callback): static
    {
        $this->getOptionLabelsUsing = $callback;

        return $this;
    }

    /**
     * Options from an Eloquent relation, modifyQueryUsing applied and capped at optionsLimit, the
     * value filled from the relation and saved back through it, and every value validated against
     * the same query. The name defaults to the field's; the title attribute may be omitted when
     * getOptionLabelFromRecordUsing() labels the record. `ignoreRecord` leaves the form's own
     * record out, for a relation to its own model. Needs model context: Form::model() on a page
     * (Resource pages call it), or the owning table's model for action-schema fields. Searchable on
     * a resource schema, the resource options route serves the search and the field serializes its
     * optionsUrl.
     */
    public function relationship(?string $name = null, ?string $titleAttribute = null, ?Closure $modifyQueryUsing = null, bool $ignoreRecord = false): static
    {
        if ($this->hasProp('options')) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares both options() and relationship(); they are mutually exclusive.', $this->nameOrEmpty()));
        }

        $this->setRelationship($name, $titleAttribute, $modifyQueryUsing);
        $this->ignoresRelationshipRecord = $ignoreRecord;

        return $this;
    }

    /** These four resolve into the translations bag over the localized default. */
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
     * An explicit getSearchResultsUsing() closure, or the built-in relationship search on a
     * searchable field.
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
     * An item's select posts its search with the item's path and the form state, since its
     * closures read the row.
     *
     * @internal
     */
    public function postOptionsTo(string $url): void
    {
        $this->optionsUrl($url)->prop('optionsPost', true);
    }

    /**
     * What an options request is answered with: the labels of the values held, else the search.
     *
     * @internal
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function answerOptions(string $search, bool $labels): array
    {
        if (! $labels) {
            return $this->searchResults($search);
        }

        // Not through toNode(): a route's own form was not given an options url to serialize with.
        // The posted value is the reader's: only scalars are asked about, in the shape the field holds.
        $multiple = (bool) $this->evaluate($this->propValue('multiple'));
        $default = $this->propValue('default');
        $default = $multiple ? array_values(array_filter(is_array($default) ? $default : [], is_scalar(...))) : (is_scalar($default) ? $default : null);

        return $this->resolveSelectedOptions(['default' => $default], $multiple);
    }

    /**
     * For the resource options route: the explicit closure wins, else a title-attribute LIKE with
     * modifyQueryUsing, capped at optionsLimit.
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
            $this->optionsQuery(),
            $this->searchColumns() ?? [],
            $search,
            sprintf('search column on the select "%s"', $this->nameOrEmpty()),
        );

        return $this->relatedOptionPairs($query->limit($this->resolvedOptionsLimit()));
    }

    #[\Override]
    protected function type(): string
    {
        return 'select';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $modified = $this->modifiedForState();

        if ($modified !== null) {
            return $modified->resolveProps();
        }

        $props = parent::resolveProps();

        $searchable = (bool) ($props['searchable'] ?? false);

        $this->guardPreload();
        $this->guardSearchColumns();

        if ($this->relationshipName !== null) {
            if (array_key_exists('options', $props)) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares both options() and relationship(); they are mutually exclusive.', $this->nameOrEmpty()));
            }

            if ($this->preloadsOptions($searchable)) {
                $props['options'] = $this->relatedOptionPairs($this->optionsQuery()->limit($this->resolvedOptionsLimit()));
            } else {
                if (! array_key_exists('optionsUrl', $props)) {
                    throw new InvalidArgumentException(sprintf('The select "%s" is a searchable relationship select that does not preload, so its options come from the async endpoint, and it has none. Give it optionsUrl(), put it on a resource-owned schema or a page registered through Page::route() (either injects its options route), or call preload() to embed the options as before.', $this->nameOrEmpty()));
                }

                // Positive, because Vue coerces an absent boolean prop to false.
                $props['lazyOptions'] = true;
            }
        }

        $props = $this->withNormalizedOptions($props);
        $this->refuseDisabledOptionsOnOpenSet($this->holdsOpenOptionSet());

        if ($this->getSearchResultsUsing !== null && ! array_key_exists('optionsUrl', $props)) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares getSearchResultsUsing() outside a resource context or a page registered through Page::route(); the closure needs their options route to serve it, or use optionsUrl() with your own route.', $this->nameOrEmpty()));
        }

        $props = $this->withOptionsUrlQuery($props);

        $multiple = (bool) ($props['multiple'] ?? false);
        $combobox = $multiple || (bool) ($props['searchable'] ?? false) || array_key_exists('optionsUrl', $props);

        $props = $this->withoutItemCounts($props, $multiple);

        $this->guardDefaultShape($props, $multiple);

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
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withOptionsUrlQuery(array $props): array
    {
        if ($this->optionsUrlQueryUsing === null || ! is_string($props['optionsUrl'] ?? null)) {
            return $props;
        }

        $query = $this->evaluate($this->optionsUrlQueryUsing);

        if (! is_array($query)) {
            unset($props['optionsUrl']);

            return $props;
        }

        $props['optionsUrl'] .= (str_contains($props['optionsUrl'], '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $props;
    }

    /**
     * A list needs multiple(), and multiple() refuses a scalar; checked here since multiple() may
     * be a closure.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardDefaultShape(array $props, bool $multiple): void
    {
        if (! array_key_exists('default', $props)) {
            return;
        }

        $misshapen = is_array($props['default']) !== $multiple;

        // A filled value is the client's (or a record's), not the author's declaration: a 422, not
        // a 500.
        if ($misshapen && $this->defaultFilled) {
            throw ValidationException::withMessages([$this->nameOrEmpty() => sprintf('The %s field takes %s.', $this->nameOrEmpty(), $multiple ? 'a list of values' : 'one value')]);
        }

        if (is_array($props['default']) && ! $multiple) {
            throw new InvalidArgumentException(sprintf('The select "%s" has a list default but is not multiple().', $this->nameOrEmpty()));
        }

        if (! is_array($props['default']) && $multiple) {
            throw new InvalidArgumentException(sprintf('The multiple select "%s" requires a list default.', $this->nameOrEmpty()));
        }
    }

    /** v5's gate read the other way up: only searchable-and-not-preloaded fails to embed. */
    private function preloadsOptions(bool $searchable): bool
    {
        if (! $searchable) {
            return true;
        }

        return $this->preloaded !== null && (bool) $this->evaluate($this->preloaded);
    }

    /**
     * preload() without relationship() is refused: declared options already ride the node. A
     * preload that resolves false asks for nothing and is a no-op anywhere.
     */
    private function guardPreload(): void
    {
        if ($this->preloaded === null || $this->relationshipName !== null || ! (bool) $this->evaluate($this->preloaded)) {
            return;
        }

        throw new InvalidArgumentException(sprintf('The select "%s" declares preload() without relationship(), and there is nothing to preload: declared options already ride the node, and an author-supplied optionsUrl cannot be resolved server-side. Drop preload().', $this->nameOrEmpty()));
    }

    /**
     * The two shapes where declared search columns compile to no SQL: without a relationship
     * (nothing would be searched) and beside getSearchResultsUsing() (the closure would silently
     * win).
     */
    private function guardSearchColumns(): void
    {
        if ($this->relationshipName !== null && $this->getSearchResultsUsing === null && $this->searchColumns() === null && $this->hasAsyncSearch()) {
            throw new InvalidArgumentException(sprintf('The select "%s" labels its records through getOptionLabelFromRecordUsing() with no title attribute, so its search has no column to match. Name the columns with searchable([...]).', $this->nameOrEmpty()));
        }

        if ($this->searchColumns === null) {
            return;
        }

        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares searchable() with columns but no relationship(), and there is no query for those columns to search: declared options filter client-side on their labels, and an author-supplied optionsUrl is the app\'s own route. Drop the columns, or add relationship().', $this->nameOrEmpty()));
        }

        if ($this->getSearchResultsUsing !== null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares searchable() with columns and getSearchResultsUsing(); the closure owns the whole search, so the columns would never run. Drop one of the two.', $this->nameOrEmpty()));
        }
    }

    /**
     * Every current value's pair present at serialization: values already in the options need
     * nothing; the rest resolve through a targeted whereIn or the label closure. With neither, the
     * prop is omitted and the renderer shows the raw value. In lazy mode every value takes this
     * path.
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
            $query = $this->optionsQuery();

            return $this->relatedOptionPairs($query->whereIn($query->qualifyColumn($this->keyColumn()), $missing));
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
     * Only when a combobox renders; the chip remove template reuses the tags key.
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
     * Null without a create form. Guarded here so chaining order is free: a form needs a url, and
     * a url or heading needs a form.
     *
     * @return array<string, mixed>|null
     */
    private function resolveCreateOption(bool $multiple): ?array
    {
        if ($this->createOptionComponents === []) {
            if ($this->createOptionUrl !== null || $this->createOptionModalHeading !== null) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares create-option chrome without createOptionForm(), so the modal it describes can never open.', $this->nameOrEmpty()));
            }

            return null;
        }

        if ($this->createOptionUsing !== null && $this->createOptionUrl !== null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares both createOptionUsing() and createOptionUrl(). The url\'s route creates the option, so the closure would never run. Drop one.', $this->nameOrEmpty()));
        }

        if ($this->createOptionUrl === null && $this->routedCreateOptionUrl === null) {
            throw new InvalidArgumentException($this->createOptionUsing !== null
                ? sprintf('The select "%s" declares createOptionUsing() outside a resource form; the closure needs the resource\'s create-option route to serve it, or use createOptionUrl() with your own route.', $this->nameOrEmpty())
                : sprintf('The select "%s" declares createOptionForm() without createOptionUrl(), so the form has nowhere to submit. Point it at a route that creates the record and flashes CreatedOption::make().', $this->nameOrEmpty()));
        }

        $url = $this->evaluate($this->createOptionUrl ?? $this->routedCreateOptionUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved createOptionUrl() to something other than a non-empty string.', $this->nameOrEmpty()));
        }

        $chrome = [
            'url' => $url,
            'label' => $this->chrome('forms.create_option_label'),
            'heading' => $this->overriddenChrome($this->createOptionModalHeading, 'forms.create_option_heading'),
        ];

        // Only when declared: the renderer reuses `label` ("Create") as the submit label.
        if ($this->optionModalSubmitActionLabel !== null) {
            $chrome['submitLabel'] = $this->overriddenChrome($this->optionModalSubmitActionLabel, 'forms.create_option_label');
        }

        // "Create & create another", gated on multiple(), as in v5: a single select replaces its
        // value, so a second create would discard the first.
        if ($multiple) {
            $chrome['createAnotherLabel'] = $this->chrome('forms.create_another_option_label');
        }

        return $this->withOptionModalChrome($chrome);
    }

    /**
     * Width is added only when declared.
     *
     * @param  array<string, mixed>  $chrome
     * @return array<string, mixed>
     */
    private function withOptionModalChrome(array $chrome): array
    {
        $width = $this->evaluate($this->optionModalWidth);

        if ($width !== null && ! $width instanceof Width) {
            throw new InvalidArgumentException(sprintf('The select "%s" has optionModalWidth() resolving to %s, not a Width.', $this->nameOrEmpty(), get_debug_type($width)));
        }

        if ($width !== null) {
            $chrome['width'] = $width->value;
        }

        return $chrome;
    }

    /**
     * Shaped like the create chrome so both modals open through one path. The url must carry
     * `{key}`, or it edits the same record whatever is selected. multiple() is refused: there is no
     * edit affordance there.
     *
     * @return array<string, mixed>|null
     */
    private function resolveEditOption(bool $multiple): ?array
    {
        if ($this->editOptionComponents === []) {
            if ($this->editOptionUrl !== null || $this->editOptionModalHeading !== null) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares edit-option chrome without editOptionForm(), so the modal it describes can never open.', $this->nameOrEmpty()));
            }

            return null;
        }

        if ($multiple) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() beside multiple(), and editing one of several selected options is not a surface this field has: Filament v5 has none either, its edit action returning null for a multiple() select. Drop editOptionForm() or drop multiple().', $this->nameOrEmpty()));
        }

        if ($this->editOptionUrl === null) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares editOptionForm() without editOptionUrl(), so the form has nowhere to read from or submit to. Point it at a route carrying %s that returns the option\'s values on GET and flashes UpdatedOption::make() on submit.', $this->nameOrEmpty(), self::OPTION_KEY_PLACEHOLDER));
        }

        $url = $this->evaluate($this->editOptionUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved editOptionUrl() to something other than a non-empty string.', $this->nameOrEmpty()));
        }

        if (! str_contains($url, self::OPTION_KEY_PLACEHOLDER)) {
            throw new InvalidArgumentException(sprintf('The select "%s" resolved editOptionUrl() to "%s", which carries no %s placeholder, so it would edit the same record whichever option is selected.', $this->nameOrEmpty(), $url, self::OPTION_KEY_PLACEHOLDER));
        }

        return $this->withOptionModalChrome([
            'url' => $url,
            'label' => $this->chrome('forms.edit_option_label'),
            'heading' => $this->overriddenChrome($this->editOptionModalHeading, 'forms.edit_option_heading'),
            // The edit modal submits with "Save", as in v5; overridable through the shared
            // shared setter.
            'submitLabel' => $this->overriddenChrome($this->optionModalSubmitActionLabel, 'forms.edit_option_submit'),
        ]);
    }

    /**
     * @return Builder<covariant Model>
     */
    protected function boundQuery(): Builder
    {
        return $this->optionsQuery();
    }

    /**
     * Shared by the options, the search, the labels, validation and the writes: the related query
     * with modifyQueryUsing applied, less the form's own record under ignoreRecord.
     *
     * @return Builder<covariant Model>
     */
    private function optionsQuery(): Builder
    {
        $query = $this->relatedQuery();
        $record = $this->evaluationBag()['record'] ?? null;

        if ($this->ignoresRelationshipRecord && $record instanceof Model && $record->exists) {
            $query->where($record->getQualifiedKeyName(), '!=', $record->getKey());
        }

        return $query;
    }

    private function resolvedOptionsLimit(): int
    {
        $limit = $this->evaluate($this->optionsLimit);

        return is_numeric($limit) ? (int) $limit : 50;
    }

    /**
     * An open option set (an endpoint, relationship or search closure) offers values the static
     * list never names, so no `in` is derived; the FormRequest carries `exists`/`in`.
     *
     * @return list<mixed>|null
     */
    #[\Override]
    protected function optionValuesForValidation(): ?array
    {
        if ($this->holdsOpenOptionSet()) {
            $this->refuseDisabledOptionsOnOpenSet(true);

            return null;
        }

        return $this->closedOptionValuesForValidation();
    }

    private function holdsOpenOptionSet(): bool
    {
        return $this->validatesOptionsElsewhere || $this->hasProp('optionsUrl') || $this->getSearchResultsUsing !== null || $this->relationshipName !== null;
    }

    /** Applied per chosen value (`{name}.*`), since the state is a list. */
    #[\Override]
    protected function validatesOptionsPerItem(): bool
    {
        return $this->holdsManyRecords();
    }

    /**
     * minItems()/maxItems() on a multiple select: `array`, `min:` and `max:` under composition.
     *
     * @return list<mixed>
     */
    #[\Override]
    protected function derivedShapeRules(): array
    {
        return $this->holdsManyRecords() ? $this->itemCountRules() : parent::derivedShapeRules();
    }

    /**
     * A relationship select's values must be ones its query returns, as in v5.
     *
     * @return list<mixed>
     */
    #[\Override]
    public function getValidationRules(): array
    {
        $modified = $this->modifiedForState();

        if ($modified !== null) {
            return $modified->getValidationRules();
        }

        $rules = parent::getValidationRules();

        return $this->relationshipName === null ? $rules : [...$rules, $this->relationshipRule(fn (): Builder => $this->optionsQuery())];
    }

    /**
     * For a composite that owns the select (MorphToSelect): the closure, read against the form
     * state each time the select is resolved, returns `[callback, owner description]` to apply to
     * a copy of the select, or null for none. The callback may not change visibility, the disabled
     * state or dehydration, which the route and the save read from the declared select. The
     * declared select is never touched, so a callback for one state leaves nothing behind for the
     * next.
     *
     * @internal
     */
    public function modifyWhenResolvedUsing(?Closure $resolver): static
    {
        $this->modifiedWhenResolvedUsing = $resolver;

        return $this;
    }

    /** @return array<array-key, mixed> */
    private function gateDeclaration(): array
    {
        return [$this->visibilityDeclaration(), $this->dehydrationDeclaration(), $this->propValue('disabled')];
    }

    private function modifiedForState(): ?self
    {
        if ($this->modifiedWhenResolvedUsing === null) {
            return null;
        }

        $resolved = $this->evaluate($this->modifiedWhenResolvedUsing);

        if (! is_array($resolved)) {
            return null;
        }

        [$callback, $owner] = $resolved;
        $owner = is_string($owner) ? $owner : 'A per-state callback';

        $copy = clone ($this, ['modifiedWhenResolvedUsing' => null]);

        $result = $copy->evaluate($callback, ['select' => $copy]);
        $modified = $result instanceof self ? $result : $copy;

        if ($modified->gateDeclaration() !== $this->gateDeclaration()) {
            throw new InvalidArgumentException(sprintf('%s changes the key select\'s visibility, disabled state or dehydration. Those belong to the picker\'s own modifyKeySelectUsing(), because the options route and the save judge the declared select, not the copy a type callback shapes.', $owner));
        }

        return $modified;
    }

    #[\Override]
    protected function holdsManyRecords(): bool
    {
        return (bool) $this->evaluate($this->propValue('multiple'));
    }

    /**
     * The counts are validation only: the renderer draws no limit, so they leave the wire. On a
     * single select they bound nothing, and boolean() offers one of two values, so either beside
     * the other shape is refused.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withoutItemCounts(array $props, bool $multiple): array
    {
        $counts = array_keys(array_intersect_key(['minItems' => true, 'maxItems' => true], $props));

        if (! $multiple && $counts !== []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares %s without multiple(); a single select holds one value, so there is no count to bound.', $this->nameOrEmpty(), implode(' and ', array_map(static fn (string $prop): string => $prop.'()', $counts))));
        }

        if ($multiple && $this->holdsBooleanOptions) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares boolean() with multiple(); the two values are mutually exclusive, so a multi-select over them cannot mean anything.', $this->nameOrEmpty()));
        }

        unset($props['minItems'], $props['maxItems']);

        return $props;
    }
}
