<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The item a repeater or builder item action was clicked in, as its handler reads it. v5 hands the
 * action `$arguments['item']` and reads the item off the Livewire component that holds the whole
 * form; here the click posts the field's rows and the position it was clicked at, so the handler
 * names the field, as it names a parent for MountedAction, and the request supplies state, never a
 * schema. The position is the reader's own input: an item added in the browser has no identity the
 * server could seal, so the handler treats it as it treats any posted value.
 *
 * Rows are cut to the fields the schema declares and validated with the rules the form composes for
 * them. A field the reader may not write (disabled, hidden, not dehydrated) is dropped from the
 * validated state as it is from any save.
 */
final class MountedItem
{
    /** Where the click carries the field's name, the item's position and the field's rows. */
    public const string REQUEST_KEY = '_oriel_item';

    private ?Form $form = null;

    /**
     * @param  list<mixed>  $rows
     */
    private function __construct(
        private readonly Repeater|Builder $field,
        private readonly string $name,
        private readonly array $rows,
        private readonly int $index,
        private readonly ?Model $record,
    ) {}

    /**
     * The item `$field` names, over the rows the request carries, or null when the request carries
     * none: the handler was not reached from an item.
     *
     * @throws ValidationException when the payload is not the field's, its position is not one of
     *                             its rows, its rows are not a list, or they number more than its maxItems()
     */
    public static function fromRequest(Request $request, Repeater|Builder $field, ?Model $record = null): ?self
    {
        $payload = $request->input(self::REQUEST_KEY);

        if ($payload === null) {
            return null;
        }

        $name = $field->stateName();
        $rows = is_array($payload) ? ($payload['state'] ?? null) : null;
        $index = is_array($payload) ? ($payload['index'] ?? null) : null;

        if (
            $name === null
            || ! is_array($payload)
            || ($payload['field'] ?? null) !== $name
            || ! is_array($rows)
            || ! array_is_list($rows)
            || (! is_int($index) && ! (is_string($index) && ctype_digit($index)))
            || ! array_key_exists((int) $index, $rows)
            || (is_int($max = $field->getDeclaredMaxItems()) && count($rows) > $max)
        ) {
            throw ValidationException::withMessages([self::REQUEST_KEY => [__('oriel::actions.item_malformed')]]);
        }

        return new self($field, $name, $rows, (int) $index, $record);
    }

    /**
     * fromRequest() for a route only an item reaches: a request carrying no item is malformed too.
     *
     * @throws ValidationException
     */
    public static function fromRequestOrFail(Request $request, Repeater|Builder $field, ?Model $record = null): self
    {
        return self::fromRequest($request, $field, $record)
            ?? throw ValidationException::withMessages([self::REQUEST_KEY => [__('oriel::actions.item_malformed')]]);
    }

    /** The position the click came from, counted from zero in the rows as the reader held them. */
    public function getIndex(): int
    {
        return $this->index;
    }

    /**
     * The key of the record a relationship-backed item holds, or null for an item not yet saved.
     * A claim like any posted key: the handler authorizes it as it authorizes a route parameter.
     */
    public function getRecordKey(): string|int|null
    {
        $key = is_array($this->rows[$this->index]) ? ($this->rows[$this->index][Repeater::RECORD_KEY] ?? null) : null;

        return is_string($key) || is_int($key) ? $key : null;
    }

    /**
     * v5's `getRawItemState()`: the item's declared fields as the reader's browser holds them,
     * unvalidated.
     *
     * @return mixed a row's fields by name, or the bare value of a simple() row
     */
    public function getRawItemState(): mixed
    {
        $item = $this->cutRows()[$this->index];

        return is_array($item) ? Arr::except($item, [Repeater::RECORD_KEY]) : $item;
    }

    /**
     * v5's `getItemState()`: the item validated with the rules its field composes, numbers cast as
     * validated() casts them. An invalid item stops the action and reports its fields at their own
     * paths (`members.2.email`), which the renderer paints on that item.
     *
     * @return mixed a row's fields by name, or the bare value of a simple() row
     *
     * @throws ValidationException
     */
    public function getItemState(): mixed
    {
        $form = $this->form();
        $request = $this->request();
        $prefix = $this->name.'.'.$this->index;
        $data = $this->nested([$this->index => $this->rows[$this->index]]);
        $rules = array_filter(
            $form->getValidationRules($request),
            fn (string $key): bool => $key === $prefix || str_starts_with($key, $prefix.'.') || (str_contains($key, '*') && $key !== $this->name),
            ARRAY_FILTER_USE_KEY,
        );

        $validator = Validator::make($data, $rules, $form->getValidationMessages($request), $form->getValidationAttributes($request));

        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->messages());
        }

        /** @var array<array-key, mixed> $validated */
        $validated = $form->castNumericState($validator->validated());

        return Arr::get($validated, $prefix, []);
    }

    /**
     * v5's `$component->getState()`: every row of the field cut to its declared fields, each
     * relationship-backed row keeping its record key, unvalidated.
     *
     * @return list<mixed>
     */
    public function getState(): array
    {
        return $this->cutRows();
    }

    /**
     * v5's `$component->state($state)`: the rows the field should hold. Nothing is written here and
     * nothing is fixed at the server: the answer is the `state` a non-navigating write hands back,
     * which the renderer writes over the field, and the form validates whatever it then submits.
     * Rows are cut to the declared fields; a row keeping its record key is a claim the save checks
     * against the relation, and a row without one is a new item.
     *
     * ```php
     * return response()->json(['state' => $item->fillState($rows)]);
     * ```
     *
     * @param  array<array-key, mixed>  $rows
     * @return array<string, list<mixed>>
     */
    public function fillState(array $rows): array
    {
        if ($this->field->isDisabled()) {
            throw new LogicException(sprintf('fillState() writes a field the reader may edit, and "%s" is disabled.', $this->name));
        }

        $rows = $this->cutRows(array_values($rows));

        $this->assertFlagsHold($rows);

        return [$this->name => $rows];
    }

    /**
     * The flags are controls, and an answer draws none, so they hold here as they hold at a
     * relationship save. A row is its record key where it has one, counted where it has none, and
     * a key is counted as often as it appears: an answer adds when it holds more rows, more
     * keyless rows or a key more often than the list did, and removes when it holds fewer of any.
     * A row that gains or loses its key is therefore a removal beside an addition.
     *
     * Keys compare as strings. The list is the request's own, so this holds a handler to what it was
     * given; it is no check on what a reader posts.
     *
     * @param  list<mixed>  $answer
     *
     * @throws ValidationException
     */
    private function assertFlagsHold(array $answer): void
    {
        $held = $this->cutRows();
        $heldKeys = array_count_values(self::recordKeys($held));
        $answerKeys = array_count_values(self::recordKeys($answer));
        $heldKeyless = count($held) - array_sum($heldKeys);
        $answerKeyless = count($answer) - array_sum($answerKeys);
        $context = $this->flagContext();

        $grows = count($answer) > count($held)
            || $answerKeyless > $heldKeyless
            || array_filter($answerKeys, static fn (int $count, string $key): bool => $count > ($heldKeys[$key] ?? 0), ARRAY_FILTER_USE_BOTH) !== [];
        $shrinks = count($answer) < count($held)
            || $answerKeyless < $heldKeyless
            || array_filter($heldKeys, static fn (int $count, string $key): bool => $count > ($answerKeys[$key] ?? 0), ARRAY_FILTER_USE_BOTH) !== [];

        if ($grows && ! $this->field->isAddable($context)) {
            throw ValidationException::withMessages([$this->name => [__('oriel::actions.item_not_addable')]]);
        }

        if ($shrinks && ! $this->field->isDeletable($context)) {
            throw ValidationException::withMessages([$this->name => [__('oriel::actions.item_not_deletable')]]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<string>
     */
    private static function recordKeys(array $rows): array
    {
        $keys = [];

        foreach ($rows as $row) {
            $key = is_array($row) ? ($row[Repeater::RECORD_KEY] ?? null) : null;

            if (is_string($key) || is_int($key)) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * What a flag closure receives, as it does at a relationship save: the record and the operation
     * the page drew it for. No record lent reads a create.
     *
     * @return array<string, mixed>
     */
    private function flagContext(): array
    {
        $operation = $this->record === null || ! $this->record->exists || $this->record->wasRecentlyCreated ? 'create' : 'edit';

        return ['record' => $this->record, 'operation' => $operation, 'context' => $operation];
    }

    /**
     * @param  list<mixed>|null  $rows
     * @return list<mixed>
     */
    private function cutRows(?array $rows = null): array
    {
        $rows ??= $this->rows;

        // A simple row is its value, and its rules sit on the wildcard, so nothing names its parts.
        if ($this->field instanceof Repeater && $this->field->isSimple()) {
            return $rows;
        }

        $cut = [];

        foreach ($rows as $position => $row) {
            foreach ($this->declaredPaths($position, $row) as $path) {
                if (Arr::has($this->nested($rows), $path)) {
                    Arr::set($cut, $path, Arr::get($this->nested($rows), $path));
                }
            }
        }

        $kept = [];

        foreach (array_keys($rows) as $position) {
            $row = Arr::get($cut, $this->name.'.'.$position) ?? (is_array($rows[$position]) ? [] : null);
            $key = is_array($rows[$position]) ? ($rows[$position][Repeater::RECORD_KEY] ?? null) : null;

            if (is_array($row) && (is_string($key) || is_int($key))) {
                $row[Repeater::RECORD_KEY] = $key;
            }

            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * The paths one row's schema declares, as validation keys them (`members.2.email`, a block's
     * `content.1.data.text` beside its `content.1.type`).
     *
     * @return list<string>
     */
    private function declaredPaths(int $position, mixed $row): array
    {
        $paths = $this->field instanceof Builder ? [$this->name.'.'.$position.'.type'] : [];

        foreach ($this->field->itemSchemaFor((string) $position, $row)->subtreeComponents() as $component) {
            $name = $component instanceof Field ? $component->stateName() : null;

            if ($name !== null) {
                $paths[] = $name;
            }
        }

        return $paths;
    }

    /**
     * The rows under the field's name as a body carries them, so a name that is a path nests.
     *
     * @param  array<array-key, mixed>  $rows
     * @return array<string, mixed>
     */
    private function nested(array $rows): array
    {
        $data = [];
        Arr::set($data, $this->name, $rows);

        return $data;
    }

    private function request(): Request
    {
        return Request::create('/', 'POST', $this->nested($this->rows));
    }

    private function form(): Form
    {
        return $this->form ??= Form::make()->record($this->record)->schema([$this->field]);
    }
}
