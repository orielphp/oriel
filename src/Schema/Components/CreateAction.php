<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LogicException;
use Oriel\Oriel\Resources\Resource;

/**
 * v5's CreateAction (`actions/src/CreateAction.php`): "New :label", a modal of its schema() whose
 * closure, run on the page's call route (ADR-0170), fills a new record of its model and saves it
 * through its relationship() when it has one (a pivot's columns onto the pivot, as v5 does), saying
 * "Created", with v5's "Create & create another" submit that keeps the modal open. A related
 * records page gives it the owner's relationship and its form() by default.
 */
class CreateAction extends Action
{
    /** v5's default name. */
    public const string KEY = 'create';

    private ?Closure $getRelationshipUsing = null;

    /** @var class-string<Model>|Closure|null */
    private string|Closure|null $model = null;

    private ?string $modelLabel = null;

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate()
            ->label(static fn (CreateAction $action): string => self::chrome('resources.create', ['label' => $action->getModelLabel()]))
            ->key(self::KEY)
            ->groupedIcon('plus')
            ->modalHeading(static fn (CreateAction $action): string => self::chrome('resources.create_title', ['label' => Resource::titleCase($action->getModelLabel())]))
            ->modalSubmitActionLabel(self::chrome('resources.create_submit'))
            ->successNotificationTitle(self::chrome('resources.created'))
            ->action(static function (CreateAction $action, array $data): void {
                $record = $action->process(static fn (array $data): Model => $action->create($data), ['data' => $data]);
                $action->record($record instanceof Model ? $record : null);
                $action->success();
            });

        return $action->createAnother();
    }

    /** v5's: the relation the new record is saved through, receiving the page's injections. */
    public function relationship(?Closure $relationship): static
    {
        $this->getRelationshipUsing = $relationship;

        return $this;
    }

    public function hasRelationship(): bool
    {
        return $this->getRelationshipUsing !== null;
    }

    /** @return Relation<Model, Model, mixed>|null */
    public function getRelationship(): ?Relation
    {
        $relationship = $this->evaluate($this->getRelationshipUsing);

        return $relationship instanceof Relation ? $relationship : null;
    }

    /** @param  class-string<Model>|Closure|null  $model */
    public function model(string|Closure|null $model): static
    {
        $this->model = $model;

        return $this;
    }

    /** @return class-string<Model>|null */
    public function getModel(): ?string
    {
        $model = $this->evaluate($this->model);

        if (is_string($model)) {
            /** @var class-string<Model> $model */
            return $model;
        }

        $related = $this->getRelationship()?->getRelated();

        return $related === null ? null : $related::class;
    }

    public function modelLabel(?string $label): static
    {
        $this->modelLabel = $label;

        return $this;
    }

    /** v5's `get_model_label()`: the model's basename, kebab cased into words. */
    public function getModelLabel(): string
    {
        $model = $this->getModel() ?? throw new LogicException(sprintf('The create action "%s" has no model. Give it model() or relationship().', $this->requireCallKey()));

        return $this->modelLabel ?? Str::of(class_basename($model))->kebab()->replace('-', ' ')->toString();
    }

    /** v5's second submit, drawn by default: it creates, then keeps the modal open for the next. */
    public function createAnother(bool $condition = true): static
    {
        return $this->extraModalFooterActions($condition ? [
            $this->makeModalSubmitAction('createAnother', ['another' => true])->label(self::chrome('resources.create_another'))->keepOpen(),
        ] : []);
    }

    /** @param  array<string, mixed>  $data */
    private function create(array $data): Model
    {
        $model = $this->getModel() ?? throw new LogicException(sprintf('The create action "%s" has no model. Give it model() or relationship().', $this->requireCallKey()));
        $relationship = $this->getRelationship();
        $pivotData = [];

        if ($relationship instanceof BelongsToMany) {
            $pivotData = Arr::only($data, $relationship->getPivotColumns());
            $data = Arr::except($data, $relationship->getPivotColumns());
        }

        $record = new $model;
        $record->fill($data);

        match (true) {
            $relationship === null, $relationship instanceof HasOneOrManyThrough => $record->save(),
            $relationship instanceof BelongsToMany => $relationship->save($record, $pivotData),
            default => method_exists($relationship, 'save') ? $relationship->save($record) : throw new LogicException(sprintf('The create action "%s" cannot save through a %s.', $this->requireCallKey(), $relationship::class)),
        };

        return $record;
    }
}
