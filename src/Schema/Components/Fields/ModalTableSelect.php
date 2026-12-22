<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasPivotData;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithRelationship;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\ReactiveContext;

/**
 * A select whose value is picked from a Table in the field's own slide-over. It serializes as a
 * `select` node carrying its select action in a slot, the action's modal holding the table, so
 * the renderer composes Select, the modal and Table rather than a new type.
 */
final class ModalTableSelect extends Field implements CanSaveThroughRelationship
{
    use HasPivotData;
    use HasPlaceholder;
    use InteractsWithRelationship {
        keyColumn as private relationshipKeyColumn;
    }

    public const string SELECT_ACTION_SLOT = 'select-action';

    /** The modal chrome the picker's slide-over draws; anything else on the action is refused. */
    private const array MODAL_KEYS = ['heading', 'description', 'submitLabel', 'cancelLabel', 'width', 'slideOver', 'closeByClickingAway', 'closeByEscaping', 'closeButton', 'stickyHeader', 'stickyFooter'];

    private string|Closure|null $tableConfiguration = null;

    /** @var array<array-key, mixed>|Closure */
    private array|Closure $tableArguments = [];

    private ?Closure $modifySelectActionUsing = null;

    private ?Closure $scopeQueryUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $getOptionLabelsUsing = null;

    private ?Closure $getSelectedRecordUsing = null;

    private bool|Closure $isMultiple = false;

    private int|Closure|null $minItems = null;

    private int|Closure|null $maxItems = null;

    private bool|Closure $ignoresRelatedRecords = false;

    private bool|Closure|null $hasBadge = null;

    private string|Closure|null $badgeColor = null;

    private ?Action $selectAction = null;

    private ?Table $table = null;

    /** The context the action and table were built under: a closure they read sees that context's record. */
    private ?ReactiveContext $builtFor = null;

    /** The page's deferral walk marks the table it finds, before a context may rebuild it; the rebuilt table keeps the mark. */
    private bool $tableWithheld = false;

    /** Where the table is asked for, row and form state posted, when the page cannot hold it. */
    private ?string $tablePost = null;

    /**
     * The field's table is posted for, not drawn into the page: one inside a repeater item, a
     * builder block or an option form, or one whose table follows the form's state.
     *
     * @internal
     */
    public function postTableTo(string $url): static
    {
        $this->tablePost = $url;
        $this->selectAction = $this->table = null;

        return $this->prop('tablePost', $url);
    }

    /** @internal */
    public function postsItsTable(): bool
    {
        return $this->tablePost !== null;
    }

    /**
     * The answer to a table request: the table under this field's row and posted state.
     *
     * @internal
     *
     * @return array{table: array<string, mixed>}
     */
    public function answerOptions(string $search, bool $labels): array
    {
        return ['table' => $this->getTable()->toNode()];
    }

    /** A list of records: the table caps at maxItems(), and badges by default. */
    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    public function minItems(int|Closure|null $count): static
    {
        $this->minItems = $count;

        return $this;
    }

    /** Under multiple(): the most records the value may hold, and the table's selection cap. */
    public function maxItems(int|Closure|null $count): static
    {
        $this->maxItems = $count;

        return $this;
    }

    /**
     * Whether the table follows the form's state, which only a posted request carries.
     *
     * @internal
     */
    public function needsItsOwnTable(): bool
    {
        return $this->tableArguments instanceof Closure || $this->ignoresRelatedRecords instanceof Closure;
    }

    /**
     * Under multiple() on a BelongsToMany: the table leaves out the records the form's record
     * already holds, so it offers only what to add. What it holds stays picked.
     */
    public function ignoreRelatedRecords(bool|Closure $condition = true): static
    {
        $this->ignoresRelatedRecords = $condition;

        return $this;
    }

    /**
     * v5's signature. The name defaults to the field's; the title attribute may be omitted when
     * getOptionLabelFromRecordUsing() labels the record.
     */
    public function relationship(?string $name = null, ?string $titleAttribute = null, ?Closure $modifyQueryUsing = null): static
    {
        if (str_contains($this->nameOrEmpty(), '.')) {
            throw new InvalidArgumentException(sprintf('The modal table select "%s" has a dotted name, which would store the key where its relationship never reads it. Name it for the relation\'s foreign key or for the relation itself; inside a relation container, name it as the related record\'s own field.', $this->nameOrEmpty()));
        }

        $this->setRelationship($name, $titleAttribute, $modifyQueryUsing);

        return $this;
    }

    /**
     * A class with a static `configure(Table $table): Table`, v5's contract, often the resource's
     * own table class so the list and the picker share one declaration.
     */
    public function tableConfiguration(string|Closure $tableConfiguration): static
    {
        $this->tableConfiguration = $tableConfiguration;

        return $this;
    }

    /**
     * Handed to the table as Table::arguments() before configure() runs. A closure sees the form as
     * the reader has it, `$get`, `$state`, `$record` and `$operation`, those of its row inside a
     * repeater item or builder block.
     *
     * @param  array<array-key, mixed>|Closure  $arguments
     */
    public function tableArguments(array|Closure $arguments): static
    {
        $this->tableArguments = $arguments;

        return $this;
    }

    /**
     * Oriel only. Narrows a picker that names no relationship: the closure gets the configured
     * table's query (null when the configuration sets none) and returns it scoped, and the table,
     * the label lookup and the validation all read the scoped query. The relation manager's attach
     * picker is the author of this seam.
     *
     * @param  Closure(Builder<covariant Model>|null): Builder<covariant Model>  $callback
     */
    public function scopeQueryUsing(Closure $callback): static
    {
        $this->scopeQueryUsing = $callback;

        return $this;
    }

    /** Receives the "Select" action by `$action`, as in v5. */
    public function selectAction(?Closure $callback): static
    {
        $this->modifySelectActionUsing = $callback;

        return $this;
    }

    /** Refused: Oriel has no TableSelect component; its members sit on this field. */
    public function tableSelect(?Closure $callback): never
    {
        throw new LogicException(sprintf('tableSelect() on the modal table select "%s" is refused: Oriel has no TableSelect component to modify. Its members are this field\'s own: tableConfiguration(), tableArguments() and relationship().', $this->nameOrEmpty()));
    }

    public function getOptionLabelUsing(?Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /** The multiple() twin, with `values` injected, returning a value-to-label map. */
    public function getOptionLabelsUsing(?Closure $callback): static
    {
        $this->getOptionLabelsUsing = $callback;

        return $this;
    }

    /** The selected record for a picker without relationship(), with `$state` injected. */
    public function getSelectedRecordUsing(?Closure $callback): static
    {
        $this->getSelectedRecordUsing = $callback;

        return $this;
    }

    /** Defaults to badges under multiple(), as in v5, plain text otherwise. */
    public function badge(bool|Closure|null $condition = true): static
    {
        $this->hasBadge = $condition;

        return $this;
    }

    public function badgeColor(string|Closure|null $color): static
    {
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * One key, or a list under multiple() (an empty list is omitted).
     *
     * @param  string|int|array<array-key, string|int>|Closure  $default
     */
    public function default(string|int|array|Closure $default): static
    {
        if (is_array($default)) {
            return $this->propUnlessResolved('default', $default, []);
        }

        return $this->prop('default', $default);
    }

    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value)) {
            $this->default($value);
        } elseif (is_array($value) && array_is_list($value)) {
            $keys = array_filter($value, static fn (mixed $key): bool => is_string($key) || is_int($key));

            if (count($keys) === count($value)) {
                $this->default($keys);
            }
        }
    }

    /**
     * What the picker offers and validation accepts: the related model's query, or the table's own
     * without a relationship, with modifyQueryUsing applied.
     *
     * @return Builder<covariant Model>
     */
    public function baseQuery(): Builder
    {
        if ($this->getRelationshipName() !== null) {
            return $this->relatedQuery();
        }

        $query = $this->getTable()->getQuery()
            ?? throw new LogicException(sprintf('The modal table select "%s" has no relationship(), so its table\'s query() is what it picks from and validates against, and the configured table has none. Feed it with query(), or add relationship().', $this->nameOrEmpty()));

        return $query->clone();
    }

    /** The column a picked record is known by, the table's model key without a relationship. */
    public function keyColumn(): string
    {
        return $this->getRelationshipName() !== null ? $this->relationshipKeyColumn() : $this->baseQuery()->getModel()->getKeyName();
    }

    /**
     * @return list<mixed>
     */
    #[\Override]
    public function getValidationRules(): array
    {
        return [...parent::getValidationRules(), $this->relationshipRule(fn (): Builder => $this->baseQuery())];
    }

    /**
     * An array under multiple(), bounded by minItems() and maxItems().
     *
     * @return list<string>
     */
    #[\Override]
    protected function derivedShapeRules(): array
    {
        if (! $this->isMultiple()) {
            return [];
        }

        $rules = ['array'];

        foreach (['min' => $this->evaluate($this->minItems), 'max' => $this->evaluate($this->maxItems)] as $rule => $count) {
            if (is_int($count)) {
                $rules[] = $rule.':'.$count;
            }
        }

        return $rules;
    }

    #[\Override]
    protected function holdsManyRecords(): bool
    {
        return $this->isMultiple();
    }

    /** @internal */
    public function noRouteMessage(): string
    {
        return sprintf('The modal table select "%s" asks for its table with the form\'s state, and this page has no options route to ask: register it with Page::route(), and keep the picker out of an option form that is itself inside a repeater item or builder block.', $this->nameOrEmpty());
    }

    /** The select action, built with its table once model context is known. */
    public function getSelectAction(): Action
    {
        $this->dropBuildFromOtherContext();

        if ($this->selectAction !== null) {
            return $this->selectAction;
        }

        $action = $this->defaultSelectAction()->modalContent($this->tablePost === null ? [$this->getTable()] : [Text::make('')]);

        if ($this->modifySelectActionUsing !== null) {
            $modified = $this->evaluate($this->modifySelectActionUsing, ['action' => $action]);

            if ($modified instanceof Action) {
                $action = $modified;
            }
        }

        if (($context = $this->reactiveContext()) !== null) {
            $action->applyReactiveContext($context);
        }

        return $this->selectAction = $action;
    }

    /** The form hands a field its context after a first walk may already have built these, with none. */
    private function dropBuildFromOtherContext(): void
    {
        $context = $this->reactiveContext();

        if ($this->builtFor !== $context) {
            $this->builtFor = $context;
            $this->tableWithheld = $this->table?->isWithheld() ?? $this->tableWithheld;
            $this->selectAction = $this->table = null;
        }
    }

    private function defaultSelectAction(): Action
    {
        return Action::make($this->chrome('forms.modal_table_select_label'))
            ->slideOver()
            ->modalWidth(Width::FourExtraLarge)
            ->modalHeading($this->headingLabel())
            ->modalSubmitActionLabel($this->chrome('forms.modal_table_select_submit'))
            ->modalCancelActionLabel($this->chrome('actions.confirm_cancel'));
    }

    /** The picker's table: the configuration applied, then v5's TableSelect overrides. */
    public function getTable(): Table
    {
        $this->dropBuildFromOtherContext();

        if ($this->table !== null) {
            return $this->table;
        }

        $configuration = $this->evaluate($this->tableConfiguration);

        if (! is_string($configuration) || ! method_exists($configuration, 'configure')) {
            throw new LogicException(sprintf('The modal table select "%s" needs tableConfiguration(), naming a class with a static configure(Table $table): Table.', $this->nameOrEmpty()));
        }

        $arguments = $this->evaluate($this->tableArguments);
        // The field's own name, without a row's prefix: a row keeps its parameters wherever a
        // reorder moves it, and the posted answer is drawn by the field that asked.
        $identifier = (string) preg_replace('/[^A-Za-z0-9_]/', '_', (string) preg_replace('/^.*\.(\d+|\*)\.(data\.)?/', '', $this->nameOrEmpty())).'_table_select';

        $table = $configuration::configure(
            Table::make(str_replace('_', '-', $identifier))
                ->queryStringIdentifier($identifier)
                ->arguments(is_array($arguments) ? $arguments : []),
        );

        if (! $table instanceof Table) {
            throw new LogicException(sprintf('%s::configure() must return the Table it was given.', $configuration));
        }

        // Assigned before the query, which reads the table when there is no relationship.
        $this->table = $table;

        $relation = $this->getRelationship();

        if ($relation !== null) {
            $table->query($this->withoutRelatedRecords($this->baseQuery()));

            // A BelongsTo to a custom owner key picks that key, not the primary key.
            if ($this->keyColumn() !== $relation->getRelated()->getKeyName()) {
                $table->recordKey($this->keyColumn(), $this->qualifiedKeyColumn());
            }
        }

        if ($relation === null && $this->scopeQueryUsing !== null) {
            $table->query(($this->scopeQueryUsing)($table->getQuery()?->clone()));
        }

        if ($this->tableWithheld && $this->tablePost === null) {
            $table->withhold();
        }

        $cap = $this->isMultiple() ? $this->evaluate($this->maxItems) : 1;

        return $table
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([])
            ->emptyStateActions([])
            ->recordUrl(null)
            ->withoutSavedViews()
            ->persistInSession(false)
            ->selectable()
            ->maxSelectableRecords(is_int($cap) ? $cap : null)
            ->deselectAllRecordsWhenFiltered(false)
            ->deferLoading()
            ->recordLabelUsing(fn (Model $record): ?string => $this->rowLabel($record))
            ->forModalTableSelect($this->nameOrEmpty());
    }

    /**
     * The action and table exist once the model is known, so the page's deferral walk finds the
     * table; before that there is nothing to walk.
     *
     * @return list<Component>
     */
    #[\Override]
    protected function slotComponents(): array
    {
        // A posted table is never part of the page, and one that follows the form's state may be
        // about to be, so no walk builds either here.
        if ($this->isBuildable() && $this->reactiveContext() !== null && $this->tablePost === null && ! $this->needsItsOwnTable()) {
            $this->slot(self::SELECT_ACTION_SLOT, [$this->getSelectAction()]);
        }

        return parent::slotComponents();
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
        if ($this->tableConfiguration === null) {
            throw new LogicException(sprintf('The modal table select "%s" needs tableConfiguration(), naming a class with a static configure(Table $table): Table.', $this->nameOrEmpty()));
        }

        if ($this->relationshipName !== null && $this->modelClass === null) {
            $this->newRelationshipModel();
        }

        $this->assertMultipleMembersAreDeclaredWithMultiple();

        $this->slot(self::SELECT_ACTION_SLOT, [$this->getSelectAction()]);
        $this->assertSelectActionIsDrawable();

        $props = parent::resolveProps();
        $multiple = $this->isMultiple();

        if ($multiple) {
            $props['multiple'] = true;
        }

        $this->guardDefaultShape($props['default'] ?? null, $multiple);

        $selected = $this->selectedOptions($props['default'] ?? null, $multiple);

        if ($selected !== []) {
            $props['selectedOptions'] = $selected;
        }

        if ((bool) ($this->evaluate($this->hasBadge) ?? $multiple)) {
            $props['badge'] = true;

            $color = $this->evaluate($this->badgeColor);

            if (is_string($color) && $color !== '') {
                $props['badgeColor'] = $color;
            }
        }

        return $props;
    }

    /**
     * Each current key with its label; a key nothing resolves is left unlabelled.
     *
     * @return list<array{value: mixed, label: string}>
     */
    private function selectedOptions(mixed $default, bool $multiple): array
    {
        $values = array_values(array_filter(
            $multiple ? (is_array($default) ? $default : []) : [$default],
            static fn (mixed $value): bool => is_string($value) || is_int($value),
        ));

        if ($values === []) {
            return [];
        }

        if ($multiple ? $this->getOptionLabelsUsing !== null : $this->getOptionLabelUsing !== null) {
            $labels = $multiple
                ? $this->evaluate($this->getOptionLabelsUsing, ['values' => $values])
                : [$values[0] => $this->evaluate($this->getOptionLabelUsing, ['value' => $values[0]])];

            return $this->pairsFromLabels($values, is_array($labels) ? $labels : []);
        }

        if (! $multiple && $this->getSelectedRecordUsing !== null) {
            $record = $this->evaluate($this->getSelectedRecordUsing, ['state' => $values[0]]);
            $label = $record instanceof Model ? $this->optionLabelFromRecord($record) : null;

            return $label === null ? [] : [['value' => $values[0], 'label' => $label]];
        }

        $labels = [];

        foreach ($this->baseQuery()->whereIn($this->qualifiedKeyColumn(), $values)->get() as $record) {
            $key = $record->getAttribute($this->keyColumn());

            if (is_string($key) || is_int($key)) {
                $labels[(string) $key] = $this->optionLabelFromRecord($record);
            }
        }

        return $this->pairsFromLabels($values, $labels);
    }

    /**
     * @param  list<string|int>  $values
     * @param  array<array-key, mixed>  $labels
     * @return list<array{value: mixed, label: string}>
     */
    private function pairsFromLabels(array $values, array $labels): array
    {
        $pairs = [];

        foreach ($values as $value) {
            $label = $labels[(string) $value] ?? null;

            if (is_scalar($label)) {
                $pairs[] = ['value' => $value, 'label' => (string) $label];
            }
        }

        return $pairs;
    }

    /**
     * A list needs multiple(), and multiple() refuses a scalar; checked here since either may be a
     * closure.
     */
    private function guardDefaultShape(mixed $default, bool $multiple): void
    {
        if ($default === null || $multiple === is_array($default)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            $multiple
                ? 'The modal table select "%s" is multiple(), so its value is a list of keys, and it was given one key.'
                : 'The modal table select "%s" holds one key, and it was given a list; declare multiple() for a list.',
            $this->nameOrEmpty(),
        ));
    }

    /**
     * A member only a multiple picker reads is refused on a single one rather than ignored, as is
     * ignoreRelatedRecords() on anything but a BelongsToMany.
     */
    private function assertMultipleMembersAreDeclaredWithMultiple(): void
    {
        if (! $this->isMultiple()) {
            foreach (['minItems()' => $this->minItems, 'maxItems()' => $this->maxItems, 'getOptionLabelsUsing()' => $this->getOptionLabelsUsing] as $member => $value) {
                if ($value !== null) {
                    throw new LogicException(sprintf('The modal table select "%s" declares %s, which counts or labels the records of a multiple() picker, and this one holds one.', $this->nameOrEmpty(), $member));
                }
            }
        }

        if ($this->ignoresRelatedRecords !== false && ! $this->getRelationship() instanceof BelongsToMany) {
            throw new LogicException(sprintf('The modal table select "%s" declares ignoreRelatedRecords(), which leaves a BelongsToMany\'s attached records out of the table, and it has no BelongsToMany relationship.', $this->nameOrEmpty()));
        }
    }

    /**
     * Resolved when the table's query runs, which is when the form's record is known: a record not
     * yet saved holds nothing to leave out.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function withoutRelatedRecords(Builder $query): Builder
    {
        if ($this->ignoresRelatedRecords === false) {
            return $query;
        }

        return $query->withGlobalScope(self::class.'@ignoreRelatedRecords', function (Builder $query): void {
            $record = $this->evaluationBag()['record'] ?? null;

            if (! $this->evaluate($this->ignoresRelatedRecords) || ! $record instanceof Model || ! $record->exists) {
                return;
            }

            $relation = $this->getRelationship($record);

            if ($relation instanceof BelongsToMany) {
                // A subquery over the relation itself, as the relation manager's attach picker
                // excludes: morph-safe and legal for a self-referencing relation.
                $query->whereNotIn($relation->getQualifiedRelatedKeyName(), $relation->getQuery()->select($relation->getQualifiedRelatedKeyName())->getQuery());
            }
        });
    }

    /**
     * The slide-over draws a heading, a table and two buttons, and the trigger a label, so a
     * setter this surface cannot honour is refused rather than ignored.
     */
    private function assertSelectActionIsDrawable(): void
    {
        // A probe with placeholder content, so the check never serializes the table.
        $props = (clone $this->getSelectAction())->modalContent([Text::make('')])->toNode()['props'] ?? [];
        $props = is_array($props) ? $props : [];
        $modal = (array) ($props['modal'] ?? []);

        foreach (['action', 'url', 'confirm', 'savesForm'] as $key) {
            if (array_key_exists($key, $props)) {
                throw new LogicException(sprintf('The select action of the modal table select "%s" declares %s, and it posts nowhere: the picked record is written into the field, and saved with its form.', $this->nameOrEmpty(), $key));
            }
        }

        // The trigger draws its label beside a fixed pencil, so presentation set on the action
        // (an icon, a tooltip, a size, a color, an icon button) would be dropped.
        $default = $this->defaultSelectAction()->modalContent([Text::make('')])->toNode()['props'] ?? [];
        $default = is_array($default) ? $default : [];
        $undrawn = array_keys(array_filter(
            Arr::except($props, ['label', 'modal']),
            static fn (mixed $value, string $key): bool => ($default[$key] ?? null) !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($undrawn !== []) {
            throw new LogicException(sprintf('The select action of the modal table select "%s" sets %s, which its trigger does not draw: the trigger draws the action\'s label and nothing else.', $this->nameOrEmpty(), implode(', ', $undrawn)));
        }

        $unsupported = array_values(array_diff(array_keys($modal), self::MODAL_KEYS));

        if ($unsupported !== []) {
            throw new LogicException(sprintf('The select action of the modal table select "%s" sets %s, which its slide-over does not draw.', $this->nameOrEmpty(), implode(', ', $unsupported)));
        }
    }

    /**
     * A picked row's label: the record's own, or, for a picker with no relationship that names a
     * label callback for the value, that callback's answer for the row's key.
     */
    private function rowLabel(Model $record): ?string
    {
        $key = $record->getAttribute($this->keyColumn());
        $multiple = (bool) $this->evaluate($this->isMultiple);
        $callback = $multiple ? $this->getOptionLabelsUsing : $this->getOptionLabelUsing;

        if ($this->relationshipName !== null || $callback === null || (! is_string($key) && ! is_int($key))) {
            return $this->optionLabelFromRecord($record);
        }

        $label = $this->evaluate($callback, $multiple ? ['values' => [$key]] : ['value' => $key]);

        if ($multiple) {
            $label = is_array($label) ? ($label[$key] ?? null) : null;
        }

        return is_scalar($label) ? (string) $label : null;
    }

    private function isBuildable(): bool
    {
        return $this->tableConfiguration !== null && ($this->relationshipName === null || $this->modelClass !== null);
    }

    private function qualifiedKeyColumn(): string
    {
        return $this->baseQuery()->qualifyColumn($this->keyColumn());
    }

    /** The authored label, else the relationship's name as words, as in v5. */
    private function headingLabel(): string
    {
        $label = $this->evaluate($this->propValue('label'));

        if (is_string($label) && $label !== '') {
            return $label;
        }

        return Str::of($this->relationshipName ?? $this->nameOrEmpty())->kebab()->replace(['-', '_'], ' ')->ucfirst()->toString();
    }
}
