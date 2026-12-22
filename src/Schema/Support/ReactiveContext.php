<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * What a schema closure can see beyond its own component: the named bag, pushed down a form's
 * subtree by {@see Form::reactive()} (and by the Resource pages, for `$operation` alone) before
 * serialization, as `fill()`, `model()` and `prepareAsyncOptionUrls()` walk an assembled tree.
 *
 * Pushed rather than ambient: a page can serialize a page form and a modal form in one request,
 * so an ambient holder would let one form's state answer the other's `$get`.
 */
final readonly class ReactiveContext
{
    /**
     * @param  Closure(string): ?Field  $fieldAt
     * @param  Model|array<string, mixed>|null  $record  a records() table's row is its array, as in v5
     * @param  class-string<Model>|null  $model
     * @param  list<MountedAction>  $mountedActions
     */
    private function __construct(
        public FormState $state,
        public ?Operation $operation,
        private Closure $fieldAt,
        public Model|array|null $record = null,
        public bool $reacts = true,
        public ?string $model = null,
        public array $mountedActions = [],
        public bool $relationScoped = false,
    ) {}

    /**
     * @param  Closure(string): ?Field  $fieldAt
     * @param  Model|array<string, mixed>|null  $record
     * @param  class-string<Model>|null  $model  the form's model, for `$model` when it has no record
     * @param  list<MountedAction>  $mountedActions  a nested modal's chain, root first, itself last
     */
    public static function make(FormState $state, ?Operation $operation, Closure $fieldAt, Model|array|null $record = null, ?string $model = null, array $mountedActions = []): self
    {
        return new self($state, $operation, $fieldAt, $record, model: $model, mountedActions: $mountedActions);
    }

    /**
     * A record without a re-evaluation behind it, for a modal no page wires: its closures read the
     * record, and a `live()` field in it still refuses.
     *
     * @param  Model|array<string, mixed>|null  $record
     * @param  class-string<Model>|null  $model
     */
    public static function recordOnly(Model|array|null $record, ?Operation $operation = null, ?string $model = null): self
    {
        return new self(FormState::unavailable(), $operation, static fn (string $path): ?Field => null, $record, reacts: false, model: $model);
    }

    /**
     * For an options search in a modal no form wires: the record, and the state its request posted,
     * so a field in an item resolves `$get`. No `$set` writes.
     *
     * @param  Model|array<string, mixed>|null  $record
     */
    public static function forSearch(Model|array|null $record, ?FormState $state, ?Operation $operation = null): self
    {
        return $state === null ? self::recordOnly($record, $operation) : self::make($state, $operation, static fn (string $path): ?Field => null, $record);
    }

    /**
     * The same context for a subtree bound to another record: a relation container's children.
     * Binding a record other than the current one marks the subtree `relationScoped`, and the mark
     * stays on whatever is derived from it.
     *
     * @param  class-string<Model>|null  $model
     */
    public function withRecord(?Model $record, ?string $model = null): self
    {
        return new self($this->state, $this->operation, $this->fieldAt, $record, $this->reacts, $model ?? $this->model, $this->mountedActions, $this->relationScoped || $record !== $this->record);
    }

    /**
     * The context of a component no form has claimed. Its state refuses reads, so a closure asking
     * for `$get` outside a reactive form is told what is missing rather than handed null. See
     * Component::evaluationBag().
     */
    public static function unavailable(): self
    {
        return new self(FormState::unavailable(), null, static fn (string $path): ?Field => null);
    }

    /**
     * The named bag {@see EvaluatesClosures::evaluate()} resolves against. `get` and `set` also
     * resolve by type, so `fn (Get $get)` and `fn ($get)` both work, as in v5.
     *
     * `record` is the form's record, a relation container's related record inside it, or null,
     * never the container's empty instance of a typed model.
     *
     * `operation` injects the string, not the enum, as v5 does. The key is always present, so
     * `?string $operation` on a form with no operation resolves to null, where an enum-typed
     * parameter falling through to the container would try to instantiate an enum. `context` is
     * v5's other name for it.
     *
     * `model` is v5's class string: the record's class, or the form's model when it has none.
     *
     * `parentAction` and `mountedActions` are v5's: the nearest parent, null at a root action, and
     * the chain, root first, the current action last. Only a nested modal's re-evaluation carries
     * them, so a first paint sees null and an empty chain.
     *
     * @return array<string, mixed>
     */
    public function namedBag(string $prefix = ''): array
    {
        return [
            'get' => new Get($this->state, $prefix),
            'set' => new Set($this->state, $this->fieldAt, $prefix),
            'operation' => $this->operation?->value,
            'context' => $this->operation?->value,
            'record' => $this->record,
            'model' => $this->record instanceof Model ? $this->record::class : $this->model,
            'parentAction' => $this->mountedActions[count($this->mountedActions) - 2] ?? null,
            'mountedActions' => $this->mountedActions,
        ];
    }
}
