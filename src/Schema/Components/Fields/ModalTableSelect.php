<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect\Rules\InQuery;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * v5's ModalTableSelect: a select whose value is picked from a Table in the field's own slide-over.
 * It serializes as a `select` node carrying its select action in a slot, the action's modal
 * holding the table, so the renderer composes Select, the modal and Table rather than a new type.
 * Single mode only.
 */
final class ModalTableSelect extends Field
{
    use HasPlaceholder;

    public const string SELECT_ACTION_SLOT = 'select-action';

    /** staudenmeir/belongs-to-through's class, which v5 imports but does not require. */
    private const string BELONGS_TO_THROUGH = 'Znck\Eloquent\Relations\BelongsToThrough';

    /** The modal chrome the picker's slide-over draws; anything else on the action is refused. */
    private const array MODAL_KEYS = ['heading', 'description', 'submitLabel', 'cancelLabel', 'width', 'slideOver', 'closeByClickingAway', 'closeByEscaping', 'closeButton', 'stickyHeader', 'stickyFooter'];

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private string|Closure|null $tableConfiguration = null;

    /** @var array<array-key, mixed>|Closure */
    private array|Closure $tableArguments = [];

    private ?Closure $modifySelectActionUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $getOptionLabelFromRecordUsing = null;

    private ?Closure $getSelectedRecordUsing = null;

    private bool|Closure $hasBadge = false;

    private string|Closure|null $badgeColor = null;

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    private ?Action $selectAction = null;

    private ?Table $table = null;

    /**
     * Refused past false: multiple mode is not built yet.
     */
    public function multiple(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        throw new LogicException(sprintf('The modal table select "%s" declares multiple(), and multiple mode is not built yet: it needs the BelongsToMany, HasMany and HasManyThrough saves. Use a single picker, or a multiple Select.', $this->fieldName()));
    }

    /**
     * v5's signature. The name defaults to the field's; the title attribute may be omitted when
     * getOptionLabelFromRecordUsing() labels the record.
     */
    public function relationship(?string $name = null, ?string $titleAttribute = null, ?Closure $modifyQueryUsing = null): static
    {
        $name ??= $this->fieldName();

        if ($name === '' || $titleAttribute === '') {
            throw new InvalidArgumentException(sprintf('The modal table select "%s" needs a non-empty relationship name, and a title attribute that is either omitted or non-empty.', $this->fieldName()));
        }

        if (str_contains($this->fieldName(), '.')) {
            throw new InvalidArgumentException(sprintf('The modal table select "%s" has a dotted name, which would store the key where its relationship never reads it. Name it for the relation\'s foreign key or for the relation itself; inside a relation container, name it as the related record\'s own field.', $this->fieldName()));
        }

        if (str_contains($name, '.')) {
            throw new InvalidArgumentException(sprintf('The modal table select "%s" names the nested relationship "%s". A nested relationship has no record to fill from or save to; declare the picker inside a Section or Group with relationship() on the first hop instead.', $this->fieldName(), $name));
        }

        $this->relationshipName = $name;
        $this->relationshipTitleAttribute = $titleAttribute;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * A class with a static `configure(Table $table): Table`, v5's contract, often the resource's own
     * table class so the list and the picker share one declaration.
     */
    public function tableConfiguration(string|Closure $tableConfiguration): static
    {
        $this->tableConfiguration = $tableConfiguration;

        return $this;
    }

    /**
     * Handed to the table as Table::arguments() before configure() runs. A closure sees the record
     * and operation; the table's own requests carry no form state, so it cannot read other fields.
     *
     * @param  array<array-key, mixed>|Closure  $arguments
     */
    public function tableArguments(array|Closure $arguments): static
    {
        $this->tableArguments = $arguments;

        return $this;
    }

    /** Receives the "Select" action by `$action`, as v5's selectAction(). */
    public function selectAction(?Closure $callback): static
    {
        $this->modifySelectActionUsing = $callback;

        return $this;
    }

    /** Refused: Oriel has no TableSelect component; its members sit on this field. */
    public function tableSelect(?Closure $callback): never
    {
        throw new LogicException(sprintf('tableSelect() on the modal table select "%s" is refused: Oriel has no TableSelect component to modify. Its members are this field\'s own: tableConfiguration(), tableArguments() and relationship().', $this->fieldName()));
    }

    public function getOptionLabelUsing(?Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /** Labels the selected record and every row the table offers. */
    public function getOptionLabelFromRecordUsing(?Closure $callback): static
    {
        $this->getOptionLabelFromRecordUsing = $callback;

        return $this;
    }

    /** The selected record for a picker without relationship(), with `$state` injected. */
    public function getSelectedRecordUsing(?Closure $callback): static
    {
        $this->getSelectedRecordUsing = $callback;

        return $this;
    }

    public function badge(bool|Closure $condition = true): static
    {
        $this->hasBadge = $condition;

        return $this;
    }

    public function badgeColor(string|Closure|null $color): static
    {
        $this->badgeColor = $color;

        return $this;
    }

    public function default(string|int|Closure $default): static
    {
        return $this->prop('default', $default);
    }

    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value)) {
            $this->default($value);
        }
    }

    /**
     * Called by Form::model() and a relation container, as for a Select; the first context wins.
     *
     * @param  class-string<Model>  $model
     */
    public function resolveUsingModel(string $model): void
    {
        $this->modelClass ??= $model;
    }

    public function getRelationshipName(): ?string
    {
        return $this->relationshipName;
    }

    /** The state path, as the form's lifecycle keys it. */
    public function getName(): string
    {
        return $this->fieldName();
    }

    /**
     * The single-mode relation on a model of the form's class; refused for any other type.
     *
     * @return Relation<covariant Model, covariant Model, *>|null
     */
    public function getRelationship(?Model $record = null): ?Relation
    {
        if ($this->relationshipName === null) {
            return null;
        }

        $model = $record ?? $this->newModel();
        $name = $this->relationshipName;

        if (! method_exists($model, $name) || ! ($relation = $model->{$name}()) instanceof Relation) {
            throw new InvalidArgumentException(sprintf('The modal table select "%s" names "%s", which is not an Eloquent relationship on %s.', $this->fieldName(), $name, $model::class));
        }

        return match (true) {
            $relation instanceof MorphTo => throw new InvalidArgumentException(sprintf('The modal table select "%s" names the MorphTo "%s": its related model differs per record, so there is no one table to pick from.', $this->fieldName(), $name)),
            $relation instanceof BelongsTo, $relation instanceof HasOne, $relation instanceof MorphOne, $relation instanceof HasOneThrough, $relation::class === self::BELONGS_TO_THROUGH => $relation,
            default => throw new InvalidArgumentException(sprintf('The modal table select "%s" names "%s", a %s, which holds many records: multiple mode is not built yet. A single picker takes a BelongsTo, a HasOne, a MorphOne, a HasOneThrough or a BelongsToThrough.', $this->fieldName(), $name, class_basename($relation))),
        };
    }

    /**
     * What the picker offers and validation accepts: the related model's query, or the table's own
     * without a relationship, with modifyQueryUsing applied.
     *
     * @return Builder<covariant Model>
     */
    public function baseQuery(): Builder
    {
        $relation = $this->getRelationship();

        if ($relation === null) {
            $query = $this->getTable()->getQuery()
                ?? throw new LogicException(sprintf('The modal table select "%s" has no relationship(), so its table\'s query() is what it picks from and validates against, and the configured table has none. Feed it with query(), or add relationship().', $this->fieldName()));

            return $query->clone();
        }

        return $this->scoped($relation->getRelated()->newQuery());
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function scoped(Builder $query): Builder
    {
        $modify = $this->modifyRelationshipQueryUsing;

        if ($modify === null) {
            return $query;
        }

        // A scope rather than a direct call, so Eloquent groups what it adds apart from the key and
        // parent constraints: an orWhere in it cannot widen them.
        return $query->withGlobalScope(self::class, fn (Builder $scoped): Builder => $this->evaluateBuilder(
            $modify,
            ['query' => $scoped],
            $scoped,
            sprintf('modifyQueryUsing() on the modal table select "%s"', $this->fieldName()),
        ));
    }

    /** The column a picked record is known by: a BelongsTo's owner key, else the related key. */
    public function keyColumn(): string
    {
        $relation = $this->getRelationship();

        if ($relation instanceof BelongsTo) {
            return $relation->getOwnerKeyName();
        }

        return ($relation?->getRelated() ?? $this->baseQuery()->getModel())->getKeyName();
    }

    /** Whether the value is written through the relation rather than riding the record's attributes. */
    public function savesThroughRelationship(): bool
    {
        $relation = $this->getRelationship();

        if ($relation instanceof BelongsTo) {
            return $relation->getForeignKeyName() !== Str::afterLast($this->fieldName(), '.');
        }

        return $relation !== null;
    }

    /** The value a record holds for this picker. */
    public function stateFromRelationship(Model $record): mixed
    {
        $relation = $this->getRelationship($record);

        if ($relation instanceof BelongsTo) {
            return $record->getAttribute($relation->getForeignKeyName());
        }

        $related = $relation?->getResults();

        return $related instanceof Model ? $related->getAttribute($this->keyColumn()) : null;
    }

    /**
     * Writes the picked value through the relation, after the record is saved. A BelongsTo whose
     * name is its foreign key rode the record's attributes already; a through relation is read-only
     * as in v5. Any key reaching here passed validation against baseQuery(), and the writes are
     * scoped by it again.
     */
    public function saveRelationship(Model $record, mixed $state): void
    {
        $relation = $this->getRelationship($record);

        if ($relation instanceof BelongsTo) {
            // v5's guard: a new record whose key something else already set keeps it.
            if ($record->wasRecentlyCreated && filled($record->getAttribute($relation->getForeignKeyName()))) {
                return;
            }

            $related = $state === null ? null : $this->baseQuery()->where($this->qualifiedKeyColumn(), $state)->first();
            $related === null ? $relation->dissociate() : $relation->associate($related);
            $record->save();

            return;
        }

        if (! $relation instanceof HasOne && ! $relation instanceof MorphOne) {
            return;
        }

        $attach = [$relation->getForeignKeyName() => $record->getAttribute($relation->getLocalKeyName())];

        // With its type, or a child claimed from another model would still point there. v5 saves no
        // MorphOne at all.
        if ($relation instanceof MorphOne) {
            $attach[$relation->getMorphType()] = $relation->getMorphClass();
        }

        // v5's order: release every in-scope child, then claim the picked one.
        $this->scoped($relation->getQuery())->update([$relation->getForeignKeyName() => null]);

        if ($state !== null) {
            $this->baseQuery()->where($this->qualifiedKeyColumn(), $state)->update($attach);
        }

        $record->unsetRelation((string) $this->relationshipName);
    }

    /**
     * @return list<mixed>
     */
    public function getValidationRules(): array
    {
        return [...parent::getValidationRules(), new InQuery(fn (): Builder => $this->baseQuery(), $this->qualifiedKeyColumn())];
    }

    /** The label of one record, as the collapsed field and the table's rows show it. */
    public function optionLabelFromRecord(Model $record): ?string
    {
        if ($this->getOptionLabelFromRecordUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelFromRecordUsing, ['record' => $record]);
        } elseif ($this->relationshipTitleAttribute !== null) {
            $label = data_get($record, str_replace('->', '.', $this->relationshipTitleAttribute));
        } else {
            $label = $record->getAttribute($this->keyColumn());
        }

        return is_scalar($label) ? (string) $label : null;
    }

    /** The select action, built with its table once model context is known. */
    public function getSelectAction(): Action
    {
        if ($this->selectAction !== null) {
            return $this->selectAction;
        }

        $action = Action::make($this->chrome('forms.modal_table_select_label'))
            ->slideOver()
            ->modalWidth(Width::FourExtraLarge)
            ->modalHeading($this->headingLabel())
            ->modalSubmitActionLabel($this->chrome('forms.modal_table_select_submit'))
            ->modalCancelActionLabel($this->chrome('actions.confirm_cancel'))
            ->modalContent([$this->getTable()]);

        if ($this->modifySelectActionUsing !== null) {
            $modified = $this->evaluate($this->modifySelectActionUsing, ['action' => $action]);

            if ($modified instanceof Action) {
                $action = $modified;
            }
        }

        return $this->selectAction = $action;
    }

    /** The picker's table: the configuration applied, then v5's TableSelect overrides. */
    public function getTable(): Table
    {
        if ($this->table !== null) {
            return $this->table;
        }

        $configuration = $this->evaluate($this->tableConfiguration);

        if (! is_string($configuration) || ! method_exists($configuration, 'configure')) {
            throw new LogicException(sprintf('The modal table select "%s" needs tableConfiguration(), naming a class with a static configure(Table $table): Table.', $this->fieldName()));
        }

        $arguments = $this->evaluate($this->tableArguments);
        $identifier = (string) preg_replace('/[^A-Za-z0-9_]/', '_', $this->fieldName()).'_table_select';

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
            $table->query($this->baseQuery());

            // A BelongsTo to a custom owner key picks that key; v5 writes the primary key instead.
            if ($this->keyColumn() !== $relation->getRelated()->getKeyName()) {
                $table->recordKey($this->keyColumn(), $this->qualifiedKeyColumn());
            }
        }

        return $table
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([])
            ->emptyStateActions([])
            ->recordUrl(null)
            ->withoutSavedViews()
            ->selectable()
            ->maxSelectableRecords(1)
            ->deselectAllRecordsWhenFiltered(false)
            ->deferLoading()
            ->recordLabelUsing(fn (Model $record): ?string => $this->optionLabelFromRecord($record))
            ->forModalTableSelect($this->fieldName());
    }

    /**
     * The action and table exist once the model is known, so the page's deferral walk finds the
     * table; before that there is nothing to walk.
     *
     * @return list<Component>
     */
    protected function slotComponents(): array
    {
        if ($this->isBuildable()) {
            $this->slot(self::SELECT_ACTION_SLOT, [$this->getSelectAction()]);
        }

        return parent::slotComponents();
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
        if ($this->tableConfiguration === null) {
            throw new LogicException(sprintf('The modal table select "%s" needs tableConfiguration(), naming a class with a static configure(Table $table): Table.', $this->fieldName()));
        }

        if ($this->relationshipName !== null && $this->modelClass === null) {
            throw new LogicException(sprintf('The modal table select "%s" needs model context for relationship("%s"): call Form::model() after the schema is complete, or declare it on a resource form.', $this->fieldName(), $this->relationshipName));
        }

        $this->slot(self::SELECT_ACTION_SLOT, [$this->getSelectAction()]);
        $this->assertSelectActionIsDrawable();

        $props = parent::resolveProps();

        $selected = $this->selectedOption($props['default'] ?? null);

        if ($selected !== null) {
            $props['selectedOptions'] = [$selected];
        }

        if ((bool) $this->evaluate($this->hasBadge)) {
            $props['badge'] = true;

            $color = $this->evaluate($this->badgeColor);

            if (is_string($color) && $color !== '') {
                $props['badgeColor'] = $color;
            }
        }

        return $props;
    }

    /** @return array{value: mixed, label: string}|null */
    private function selectedOption(mixed $value): ?array
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        if ($this->getOptionLabelUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelUsing, ['value' => $value]);

            return is_scalar($label) ? ['value' => $value, 'label' => (string) $label] : null;
        }

        $record = $this->getSelectedRecordUsing !== null
            ? $this->evaluate($this->getSelectedRecordUsing, ['state' => $value])
            : $this->baseQuery()->where($this->qualifiedKeyColumn(), $value)->first();

        $label = $record instanceof Model ? $this->optionLabelFromRecord($record) : null;

        return $label === null ? null : ['value' => $value, 'label' => $label];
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
                throw new LogicException(sprintf('The select action of the modal table select "%s" declares %s, and it posts nowhere: the picked record is written into the field, and saved with its form.', $this->fieldName(), $key));
            }
        }

        $unsupported = array_values(array_diff(array_keys($modal), self::MODAL_KEYS));

        if ($unsupported !== []) {
            throw new LogicException(sprintf('The select action of the modal table select "%s" sets %s, which its slide-over does not draw.', $this->fieldName(), implode(', ', $unsupported)));
        }
    }

    private function isBuildable(): bool
    {
        return $this->tableConfiguration !== null && ($this->relationshipName === null || $this->modelClass !== null);
    }

    private function qualifiedKeyColumn(): string
    {
        return $this->baseQuery()->qualifyColumn($this->keyColumn());
    }

    /** v5's label: the authored one, else the relationship's name as words. */
    private function headingLabel(): string
    {
        $label = $this->evaluate($this->propValue('label'), $this->evaluationBag());

        if (is_string($label) && $label !== '') {
            return $label;
        }

        return Str::of($this->relationshipName ?? $this->fieldName())->kebab()->replace(['-', '_'], ' ')->ucfirst()->toString();
    }

    private function newModel(): Model
    {
        if ($this->modelClass === null) {
            throw new LogicException(sprintf('The modal table select "%s" needs model context for relationship("%s"): call Form::model() after the schema is complete, or declare it on a resource form.', $this->fieldName(), (string) $this->relationshipName));
        }

        return new $this->modelClass;
    }

    /** Non-null: every caller interpolates it into a message. */
    protected function fieldName(): string
    {
        return parent::fieldName() ?? '';
    }
}
