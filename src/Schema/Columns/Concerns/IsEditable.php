<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * The shared surface of an editable column (ADR-0033 D1/D2): the endpoint a
 * committed edit posts to, the method it uses, the per-column validation rules
 * (D2b), and the disabled state.
 *
 * updateStateUsing() carries Filament v5's method name with Oriel's stateless
 * meaning. v5 takes a Closure that runs against a live Livewire component; with
 * no such component, Oriel's equivalent of "how this state gets updated" is an
 * addressable endpoint. This is the identical transform the parity report
 * already records for Action::action(), applied one level down.
 *
 * The endpoint is the ADR-0033 D2 security gate: a column emits one only when
 * the author declared it, so a column nobody made editable carries no way to
 * write to it. The server still validates the column name against its own
 * declared list; the wire is never the authority on what may be written.
 *
 * THE LIFECYCLE HOOKS (ADR-0071 completion) are the last member of this
 * surface, and the reason they belong on the COLUMN rather than in the
 * application's handler is the same reason `rules()` does (ADR-0033 D2b). One
 * handler serves every editable column on a table, so per-column logic written
 * there becomes a `match ($column)` that duplicates the declaration this builder
 * already holds. That is what separates this member from the Action lifecycle
 * hooks, which stay rejected: an action's handler IS that one action, so its
 * before and after are simply earlier and later lines in a route the author
 * already writes per action.
 *
 * Neither hook reaches the wire. They are server-side declarations that the
 * table's own `validateEdit()` and `completeEdit()` call, so nothing about them
 * is knowable to, or forgeable by, a client.
 */
trait IsEditable
{
    private ?string $updateEndpoint = null;

    private string $updateMethod = 'post';

    private bool|Closure $disabled = false;

    private ?Closure $beforeStateUpdated = null;

    private ?Closure $afterStateUpdated = null;

    /** @var array<int|string, mixed> */
    private array $rules = [];

    /** @var array<string, string> */
    private array $validationMessages = [];

    private ?string $validationAttribute = null;

    private ?string $inputName = null;

    /**
     * The `name` the drawn control carries, for NATIVE FORM PARTICIPATION
     * (ADR-0094, executing ADR-0083 D3).
     *
     * This exists because of a correction that shrank a different prize. v5's
     * `CheckboxColumn` is a genuine `<input type="checkbox">`
     * (`tables/src/Columns/CheckboxColumn.php:82-98` at v5.8.4), so it posts
     * inside an enclosing form for free. NEITHER Oriel primitive is native:
     * reka's `SwitchRoot` and `CheckboxRoot` are both ARIA-emulating `<button>`s
     * that emit their hidden native input only when a `name` prop is supplied,
     * and Oriel passed one nowhere. So shipping the checkbox column alone would
     * have bought the role announcement and the keyboard contract and left this
     * gap open on BOTH controls; the election widened the verdict rather than
     * take half of it.
     *
     * It changes nothing about how an edit commits. The commit is still the
     * ADR-0033 non-navigating POST, and the name is for a surrounding form that
     * wants the value in its own submission.
     */
    public function name(string $name): static
    {
        if ($name === '') {
            throw new InvalidArgumentException(sprintf('The column "%s" was given an empty name(); a control with no name cannot take part in a form submission, which is the only thing this setter is for.', $this->key));
        }

        $this->inputName = $name;

        return $this;
    }

    /**
     * The endpoint a committed edit posts to (ADR-0033 D1). The url may carry
     * the {key} placeholder, substituted per row by the renderer exactly as a
     * row action's url is (ADR-0012 D4); the request body carries the record
     * key regardless, so a placeholder-free endpoint is equally valid and is
     * the shape the demo uses.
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
     * Blocks editing without hiding the value (ADR-0033 C1). Column wide,
     * resolved once at serialization, matching Filament's CanBeDisabled.
     * Omitted from the wire when false.
     */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    /**
     * Runs server side after the edit has been validated and BEFORE the
     * application writes it (ADR-0071 completion), Filament v5's
     * `beforeStateUpdated()`. `$state` is the value about to be written,
     * `$record` is the row as it stands NOW, and `$column` is this builder.
     *
     * A SINGLE closure that REPLACES any previous one, with null clearing it.
     * That is v5's column shape (`CanUpdateState.php:20,31-36`, a `?Closure`
     * property the setter assigns) and it is deliberately NOT the shape of
     * Field::afterStateUpdated() beside it, which appends to an array because
     * v5's FIELD hook does (`schemas/.../HasState.php:126-137`). Two shapes for
     * one method name is v5's own asymmetry, ported rather than smoothed over.
     *
     * IT CAN VETO, and that is the one place this member exceeds v5 (ADR-0071
     * completion, D1). Throwing a ValidationException from here refuses the
     * write, and because the hook runs inside `Table::validateEdit()` the
     * handler's existing catch turns it into the same 422 the cell already
     * knows how to render. v5's cannot: `updateState()` calls its hook as a bare
     * statement and discards the return, nothing in `packages/tables` catches
     * `Halt`, and a ValidationException thrown there escapes v5's own error
     * contract entirely because `updateTableColumnState()` wraps only the rules
     * check, not the write (`Concerns/HasColumns.php:67-75`).
     *
     * NO OLD VALUE IS INJECTED, matching v5 exactly, and none is needed: this
     * runs before the write, so `$record` still holds the previous value.
     */
    public function beforeStateUpdated(?Closure $callback): static
    {
        $this->beforeStateUpdated = $callback;

        return $this;
    }

    /**
     * Runs server side after the application has written the edit (ADR-0071
     * completion), Filament v5's `afterStateUpdated()`. Same injections and
     * same replace-not-append shape as the sibling above, with one difference
     * that follows from the ordering: `$record` here is the row AS WRITTEN, so
     * the previous value is gone. An author who needs it captures it in the
     * before-hook.
     *
     * IT CANNOT VETO, because there is nothing left to veto. `Table::completeEdit()`
     * catches nothing, so a throw propagates to the application's handler with
     * the write already committed (D2b). v5 is identical here and for the same
     * reason: no transaction wraps its save and its after-hook, verified against
     * the one `DB::transaction` in its tables package, which is the reorder.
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
     * Per-column validation rules (ADR-0033 D2b), Filament v5's
     * CanBeValidated::rules(). These never reach the wire: they are resolved
     * and enforced server side by the application's edit handler through
     * Table::validateEdit(). The ADR-0005 rule that the client is never the
     * validation authority is unchanged; what D2b amends is only where a
     * table's rules may be *declared*.
     *
     * @param  array<int|string, mixed>  $rules
     */
    public function rules(array $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * @param  array<string, string>  $messages
     */
    public function validationMessages(array $messages): static
    {
        $this->validationMessages = $messages;

        return $this;
    }

    public function validationAttribute(?string $label): static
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
        if ($this->rules === []) {
            return ['nullable'];
        }

        return in_array('required', $this->rules, true)
            ? $this->rules
            : [...$this->rules, 'nullable'];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array
    {
        return $this->validationMessages;
    }

    public function getValidationAttribute(): string
    {
        return $this->validationAttribute ?? $this->getLabel();
    }

    /** Whether the author declared this column editable (ADR-0033 D2). */
    public function isEditable(): bool
    {
        return $this->updateEndpoint !== null;
    }

    /**
     * The editable half of the column's wire object: the endpoint, the method
     * when it is not the post default, and the disabled flag when true. A
     * column with no endpoint emits none of it and renders read-only, which is
     * the D2 security posture expressed in canonical form.
     *
     * @return array<string, mixed>
     */
    private function editableWire(): array
    {
        if ($this->updateEndpoint === null) {
            // A hook on a column with no endpoint can never fire, because the
            // only thing that calls one is the edit path an endpoint opens. That
            // is the silently-inert setter ADR-0018 D8 deleted, so it is refused
            // by name instead. The check runs HERE rather than in the setter
            // because an author may chain in either order and the pair is not
            // knowable until both have been called, which is the guardStriping()
            // precedent (ADR-0071 D2).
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

        if ((bool) $this->evaluate($this->disabled)) {
            $wire['editable']['disabled'] = true;
        }

        if ($this->inputName !== null) {
            $wire['editable']['name'] = $this->inputName;
        }

        return $wire;
    }
}
