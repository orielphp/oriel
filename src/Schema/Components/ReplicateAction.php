<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * v5's ReplicateAction (`actions/src/ReplicateAction.php`): its closure copies the record itself on
 * the page's call route (ADR-0170), leaving out `excludeAttributes()`, filling the copy with the
 * modal form's data, or with `mutateRecordDataUsing()` over the record's attributes when there is
 * no form, and saving it after `beforeReplicaSaved()`. A modal form is filled from the record the
 * same way. `$replica` reaches its closures. `action('/url')` posts to an application's route
 * instead.
 */
class ReplicateAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'replicate';

    private ?Closure $beforeReplicaSaved = null;

    private ?Closure $mutateRecordDataUsing = null;

    /** @var list<string>|Closure|null */
    private array|Closure|null $excludedAttributes = null;

    private ?Model $replica = null;

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        // A copy is a POST, the default.
        return $action
            ->label(self::chrome('actions.replicate'))
            ->key(self::KEY)
            ->tableIcon('copy')
            ->groupedIcon('copy')
            ->successNotificationTitle(self::chrome('actions.replicated'))
            ->defaultAction(static function (Model $record, ReplicateAction $action, array $data = []): void {
                $action->process(static function (array $data, Model $record) use ($action): void {
                    $action->replicate($record, $data);
                }, ['data' => $data, 'record' => $record]);
                $action->success();
            });
    }

    /** v5 heads the modal "Replicate :label" by the record title and submits with "Replicate", once there is a modal. */
    #[\Override]
    public function requiresConfirmation(bool $condition = true): static
    {
        parent::requiresConfirmation($condition);

        return $condition ? $this->headModal() : $this;
    }

    private function headModal(): static
    {
        return $this->modalHeading(self::recordConfirmationHeading('actions.replicate_title', 'actions.replicate'))
            ->modalSubmitActionLabel(self::chrome('actions.replicate'));
    }

    /** @param  array<string, mixed>  $data */
    private function replicate(Model $record, array $data): void
    {
        if (! $this->opensFormModal() && $data === [] && $this->mutateRecordDataUsing !== null) {
            $data = $this->recordData($record);
        }

        $replica = $this->replica = $record->replicate($this->getExcludedAttributes())->fill($data);

        $this->callBeforeReplicaSaved();

        $replica->save();
    }

    /** @return array<string, mixed> */
    private function recordData(Model $record): array
    {
        $data = Arr::except($record->attributesToArray(), $this->getExcludedAttributes() ?? []);

        if ($this->mutateRecordDataUsing === null) {
            return $data;
        }

        $mutated = $this->evaluate($this->mutateRecordDataUsing, ['data' => $data]);

        if (! is_array($mutated)) {
            throw new InvalidArgumentException(sprintf('The mutateRecordDataUsing() closure of the action "%s" resolved to %s. Return the data the copy is filled with, as an array.', $this->requireCallKey(), get_debug_type($mutated)));
        }

        /** @var array<string, mixed> $mutated */
        return $mutated;
    }

    /** Its modal form is filled from the record, unless the author fills it, and headed as v5 heads it. */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        parent::schema($components);

        if ($components === []) {
            return $this;
        }

        if (! $this->declaresPrefill()) {
            $this->fillForm(fn (Model $record): array => $this->recordData($record));
        }

        return $this->headModal();
    }

    public function beforeReplicaSaved(?Closure $callback): static
    {
        $this->beforeReplicaSaved = $callback;

        return $this;
    }

    public function mutateRecordDataUsing(?Closure $callback): static
    {
        $this->mutateRecordDataUsing = $callback;

        return $this;
    }

    /** v5 deprecates it for `after()`, which it sets. */
    public function afterReplicaSaved(?Closure $callback): static
    {
        return $this->after($callback);
    }

    /** @param  list<string>|Closure|null  $attributes */
    public function excludeAttributes(array|Closure|null $attributes): static
    {
        $this->excludedAttributes = $attributes;

        return $this;
    }

    public function callBeforeReplicaSaved(): void
    {
        $this->evaluate($this->beforeReplicaSaved);
    }

    /** @return list<string>|null */
    public function getExcludedAttributes(): ?array
    {
        /** @var list<string>|null */
        return $this->evaluate($this->excludedAttributes);
    }

    public function getReplica(): ?Model
    {
        return $this->replica;
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function evaluationBag(): array
    {
        return [...parent::evaluationBag(), 'replica' => $this->replica];
    }
}
