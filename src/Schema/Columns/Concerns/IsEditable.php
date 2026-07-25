<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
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
 */
trait IsEditable
{
    private ?string $updateEndpoint = null;

    private string $updateMethod = 'post';

    private bool|Closure $disabled = false;

    /** @var array<int|string, mixed> */
    private array $rules = [];

    /** @var array<string, string> */
    private array $validationMessages = [];

    private ?string $validationAttribute = null;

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
            return [];
        }

        $wire = ['editable' => ['url' => $this->updateEndpoint]];

        if ($this->updateMethod !== 'post') {
            $wire['editable']['method'] = $this->updateMethod;
        }

        if ((bool) $this->evaluate($this->disabled)) {
            $wire['editable']['disabled'] = true;
        }

        return $wire;
    }
}
