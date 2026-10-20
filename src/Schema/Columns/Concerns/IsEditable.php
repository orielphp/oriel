<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * The shared surface of an editable column: the endpoint a committed edit posts to, its method,
 * the per-column validation rules, and the disabled state.
 *
 * updateStateUsing() carries v5's name with a stateless meaning: v5 takes a Closure run against a
 * live Livewire component; with no such component, the equivalent is an addressable endpoint, as
 * with Action::action().
 *
 * The endpoint is the security gate: a column emits one only when the author declared it, so a
 * column nobody made editable has no way to be written. The server still validates the column name
 * against its own declared list.
 *
 * The lifecycle hooks belong on the column for the reason `rules()` does: one handler serves every
 * editable column on a table, so per-column logic there would become a `match ($column)`
 * duplicating the declaration. An action's handler is that one action, which is why action
 * lifecycle hooks stay rejected. Neither hook reaches the wire: the table's `validateEdit()` and
 * `completeEdit()` call them server side.
 */
trait IsEditable
{
    private ?string $updateEndpoint = null;

    private string $updateMethod = 'post';

    private bool|Closure $disabled = false;

    private ?Closure $beforeStateUpdated = null;

    private ?Closure $afterStateUpdated = null;

    /** @var array<int|string, mixed>|Closure */
    private array|Closure $rules = [];

    /** @var array<string, string>|Closure */
    private array|Closure $validationMessages = [];

    private string|Closure|null $validationAttribute = null;

    private string|Closure|null $inputName = null;

    /**
     * The `name` the drawn control carries, for native form participation. v5's `CheckboxColumn`
     * is a real `<input type="checkbox">` and posts inside an enclosing form for free. Neither
     * Oriel primitive is native: reka's `SwitchRoot` and `CheckboxRoot` are ARIA `<button>`s that
     * emit their hidden native input only when given a `name`. The commit is unchanged; the name
     * is for a surrounding form that wants the value in its own submission.
     */
    public function name(string|Closure $name): static
    {
        if ($name === '') {
            throw new InvalidArgumentException(sprintf('The column "%s" was given an empty name(); a control with no name cannot take part in a form submission, which is the only thing this setter is for.', $this->key));
        }

        $this->inputName = $name;

        return $this;
    }

    /**
     * The endpoint a committed edit posts to. The url may carry the {key} placeholder, substituted
     * per row as a row action's is; the body carries the record key regardless, so a
     * placeholder-free endpoint is equally valid.
     */
    public function updateStateUsing(string $url, string $method = 'post'): static
    {
        PlaceholderScope::Row->assert($url);

        $method = strtolower($method);

        if (! in_array($method, ['post', 'put', 'patch'], true)) {
            throw new InvalidArgumentException(sprintf(
                'An editable column updates through post, put, or patch, got "%s".',
                $method,
            ));
        }

        $this->updateEndpoint = $url;
        $this->updateMethod = $method;

        return $this;
    }

    /**
     * Blocks editing without hiding the value. A closure that asks for `$record` resolves per row,
     * as v5 binds the record before isDisabled() both when it draws the cell and when it accepts
     * the write: the cell carries `disabled: true` and validateEdit() refuses a write to it. Any
     * other condition is column-wide, resolved once at serialization. Omitted from the wire when
     * false.
     */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    /** The column-wide answer: false for a per-row condition, which only a record can answer. */
    public function isDisabled(): bool
    {
        return ! $this->isDisabledPerRecord() && (bool) $this->evaluate($this->disabled);
    }

    /**
     * Whether this row's cell refuses writes: a per-row condition asked with the record, else the
     * column-wide answer. A per-row condition asked with no record throws, since a wider answer
     * would let a write through to a row the author locked.
     */
    public function isDisabledFor(mixed $record): bool
    {
        if (! $this->isDisabledPerRecord()) {
            return $this->isDisabled();
        }

        if ($record === null) {
            throw new InvalidArgumentException(sprintf('The column "%s" declares a disabled() closure that reads the record, so it can only be answered for a row. Pass the record being written.', $this->key));
        }

        return (bool) $this->evaluate($this->disabled, ['record' => $record, 'column' => $this]);
    }

    private function isDisabledPerRecord(): bool
    {
        if (! $this->disabled instanceof Closure) {
            return false;
        }

        foreach (new ReflectionFunction($this->disabled)->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($parameter->getName() === 'record' || ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_a($type->getName(), Model::class, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The cell's half of a per-row condition: `disabled: true` on a locked row's cell only.
     *
     * @return array<string, true>
     */
    private function disabledCell(mixed $record): array
    {
        return $this->updateEndpoint !== null && $this->isDisabledPerRecord() && $this->isDisabledFor($record) ? ['disabled' => true] : [];
    }

    /**
     * Runs server side after the edit is validated and before the application writes it, v5's
     * `beforeStateUpdated()`. `$state` is the value about to be written, `$record` the row as it
     * stands now, and `$column` this builder.
     *
     * A single closure that replaces any previous one, null clearing it: v5's column shape (a
     * `?Closure` property), unlike Field::afterStateUpdated(), which appends because v5's field
     * hook does. The asymmetry is v5's.
     *
     * It can veto, which v5's cannot: a ValidationException from here refuses the write, and
     * because the hook runs inside `Table::validateEdit()` the handler's catch turns it into the
     * 422 the cell already renders. v5 calls its hook as a bare statement, outside the error
     * contract that wraps only its rules check.
     *
     * No old value is injected, as in v5: this runs before the write, so `$record` still holds it.
     */
    public function beforeStateUpdated(?Closure $callback): static
    {
        $this->beforeStateUpdated = $callback;

        return $this;
    }

    /**
     * Runs server side after the application has written the edit, v5's `afterStateUpdated()`,
     * with the same injections and replace shape. `$record` is the row as written, so an author
     * needing the previous value captures it in the before-hook.
     *
     * It cannot veto: `Table::completeEdit()` catches nothing, so a throw reaches the
     * application's handler with the write committed. v5 is the same: no transaction wraps its
     * save and after-hook.
     */
    public function afterStateUpdated(?Closure $callback): static
    {
        $this->afterStateUpdated = $callback;

        return $this;
    }

    /**
     * Fires the before-hook. Public because the caller is the owning Table's
     * `validateEdit()`, which is not an ancestor.
     *
     * @throws ValidationException when the author's hook refuses the write
     */
    public function callBeforeStateUpdated(mixed $state, mixed $record): void
    {
        if ($this->beforeStateUpdated === null) {
            return;
        }

        $this->evaluate($this->beforeStateUpdated, [
            'state' => $state,
            'record' => $record,
            'column' => $this,
        ]);
    }

    /** Fires the after-hook. Public for the same reason as its sibling. */
    public function callAfterStateUpdated(mixed $state, mixed $record): void
    {
        if ($this->afterStateUpdated === null) {
            return;
        }

        $this->evaluate($this->afterStateUpdated, [
            'state' => $state,
            'record' => $record,
            'column' => $this,
        ]);
    }

    /** Whether the author declared either lifecycle hook. Gates the guard below. */
    private function hasStateHooks(): bool
    {
        return $this->beforeStateUpdated !== null || $this->afterStateUpdated !== null;
    }

    /**
     * Per-column validation rules, v5's CanBeValidated::rules(). They never reach the wire: the
     * application's edit handler enforces them server side through Table::validateEdit(), and the
     * client is never the validation authority.
     *
     * A Closure resolves when a rule set is read, in validateEdit(), with no record.
     *
     * @param  array<int|string, mixed>|Closure  $rules
     */
    public function rules(array|Closure $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * @param  array<string, string>|Closure  $messages
     */
    public function validationMessages(array|Closure $messages): static
    {
        $this->validationMessages = $messages;

        return $this;
    }

    public function validationAttribute(string|Closure|null $label): static
    {
        $this->validationAttribute = $label;

        return $this;
    }

    /**
     * The declared rules, with Filament's nullable default appended when the
     * author declared no required rule, so an unconstrained editable column
     * accepts an empty value rather than rejecting it.
     *
     * @return array<int|string, mixed>
     */
    public function getRules(): array
    {
        $rules = $this->evaluate($this->rules);

        if (! is_array($rules)) {
            throw new InvalidArgumentException(sprintf('The rules() closure on the column "%s" must resolve to an array of rules, got %s.', $this->key, get_debug_type($rules)));
        }

        if ($rules === []) {
            return ['nullable'];
        }

        return in_array('required', $rules, true)
            ? $rules
            : [...$rules, 'nullable'];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array
    {
        $messages = $this->evaluate($this->validationMessages);

        if (! is_array($messages)) {
            throw new InvalidArgumentException(sprintf('The validationMessages() closure on the column "%s" must resolve to an array of messages, got %s.', $this->key, get_debug_type($messages)));
        }

        /** @var array<string, string> $messages */
        return $messages;
    }

    public function getValidationAttribute(): string
    {
        $attribute = $this->evaluate($this->validationAttribute);

        return is_string($attribute) && $attribute !== '' ? $attribute : $this->getLabel();
    }

    public function isEditable(): bool
    {
        return $this->updateEndpoint !== null;
    }

    /**
     * The editable half of the column's wire object: the endpoint, the method when not post, and
     * the disabled flag when true. A column with no endpoint emits none of it and renders
     * read-only.
     *
     * @return array<string, mixed>
     */
    private function editableWire(): array
    {
        if ($this->updateEndpoint === null) {
            // A hook on a column with no endpoint can never fire, since only the edit path an
            // endpoint opens calls it, so it is refused by name. Checked here rather than in the
            // setter because an author may chain in either order.
            if ($this->hasStateHooks()) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" declares a state lifecycle hook but no updateStateUsing() endpoint, so the hook could never fire. Give the column an endpoint, or drop the hook.',
                    $this->key,
                ));
            }

            return [];
        }

        $wire = ['editable' => ['url' => $this->updateEndpoint]];

        if ($this->updateMethod !== 'post') {
            $wire['editable']['method'] = $this->updateMethod;
        }

        if ($this->isDisabled()) {
            $wire['editable']['disabled'] = true;
        }

        $inputName = $this->evaluate($this->inputName);

        if ($inputName === '') {
            throw new InvalidArgumentException(sprintf('The column "%s" resolved an empty name(); a control with no name cannot take part in a form submission, which is the only thing this setter is for.', $this->key));
        }

        if (is_string($inputName)) {
            $wire['editable']['name'] = $inputName;
        }

        return $wire;
    }
}
