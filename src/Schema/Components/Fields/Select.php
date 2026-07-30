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
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Schema\Support\OptionList;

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
    use HasPlaceholder;
    use NormalizesOptions;

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private ?Closure $getSearchResultsUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $getOptionLabelsUsing = null;

    private int|Closure $optionsLimit = 50;

    private string|Closure|null $searchPrompt = null;

    private string|Closure|null $loadingMessage = null;

    private string|Closure|null $noSearchResultsMessage = null;

    private string|Closure|null $noOptionsMessage = null;

    private string|Closure|null $createOptionUrl = null;

    private string|Closure|null $createOptionModalHeading = null;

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
     */
    public function searchable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('searchable', $condition, false);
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
     * A form for creating a new option without leaving this one (ADR-0046),
     * following Filament's name. The fields serialize as this node's children,
     * exactly as an action's modal form does (ADR-0018 D2), and the renderer
     * opens them in a modal over whatever the field already sits in.
     *
     * The submit is an ordinary Inertia visit to the route createOptionUrl()
     * names, so the form's validation, its error path, and the modal that stays
     * open on failure are the shipped machinery, unchanged.
     *
     * @param  list<Component>  $components
     */
    public function createOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf('The select "%s" declares createOptionForm() with no fields; a create modal needs at least one field to fill.', $this->fieldName()));
        }

        return $this->schema($components);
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
     * The create modal's heading, following Filament's name exactly. It is the
     * only chrome setter v5 has for this modal: v5 has no
     * createOptionModalSubmitActionLabel() and no width setter (verified at
     * v5.7.4), reaching both only through the createOptionAction() closure that
     * does not port. Oriel therefore ships the heading alone rather than
     * inventing setters on a field for controls that belong to an action.
     */
    public function createOptionModalHeading(string|Closure $heading): static
    {
        $this->createOptionModalHeading = $heading;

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

        $query = $this->relationshipQuery();

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where($query->qualifyColumn((string) $this->relationshipTitleAttribute), 'like', "%{$escaped}%");
        }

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

        if ($this->relationshipName !== null) {
            if (array_key_exists('options', $props)) {
                throw new InvalidArgumentException(sprintf('The select "%s" declares both options() and relationship(); they are mutually exclusive.', $this->fieldName()));
            }

            $props['options'] = $this->pluckPairs($this->relationshipQuery()->limit($this->resolvedOptionsLimit()));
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

        $createOption = $this->resolveCreateOption();

        if ($createOption !== null) {
            $props['createOption'] = $createOption;
        }

        return $props;
    }

    private function fieldName(): string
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
     * The edit-value guarantee (ADR-0031 D5): every current value's pair is
     * present at serialization. Values already among the options need
     * nothing; the rest resolve through a targeted relationship whereIn or
     * the author's getOptionLabel(s)Using closure. With neither surface the
     * prop is honestly omitted and the renderer falls back to the raw value.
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
     * The create-option chrome (ADR-0046), emitted as one object beside the
     * form that rides the node's children, or null when the field declares no
     * create form at all.
     *
     * The three guards are stated here rather than at the setters because the
     * order an author chains them in is their business: what has to hold is
     * that the serialized node is coherent. A form with no url has nowhere to
     * submit; a url or a heading with no form describes a modal that never
     * opens, which is the silently-inert setter the ADR-0018 D8 unification
     * existed to delete.
     *
     * @return array{url: string, label: string, heading: string}|null
     */
    private function resolveCreateOption(): ?array
    {
        $hasForm = $this->componentChildren() !== [];

        if (! $hasForm) {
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

        return [
            'url' => $url,
            'label' => $this->chrome('forms.create_option_label'),
            'heading' => $this->overriddenChrome($this->createOptionModalHeading, 'forms.create_option_heading'),
        ];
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
}
