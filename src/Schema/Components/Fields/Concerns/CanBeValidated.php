<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;

/**
 * The rules a field DECLARES, under Filament v5's names
 * (`Filament\Forms\Components\Concerns\CanBeValidated`), and what it derives from
 * them (ADR-0073).
 *
 * THIS IS A RULES SOURCE, NOT A VALIDATION AUTHORITY. Nothing here validates and
 * nothing here reaches the wire. The application's FormRequest composes the
 * result through `Form::getValidationRules()` and may override any key; where the
 * two disagree the FormRequest wins (ADR-0005's authority line, unchanged). ADR-0033
 * D2b ported the same three names to a table column, which has no FormRequest and
 * so enforces its own; a field belongs to a form that HAS one, which is why this
 * is composition rather than a second authority.
 *
 * The assembled list follows v5's own order: `required` or `nullable` first, then
 * the length rules a length-constrained field carries, then the `in` rule a field
 * with a declared option list carries, then the author's rules in declaration
 * order. A Closure in a rule slot is a RESOLVER, as in v5: it is evaluated with the
 * ordinary bag (`$get`, `$operation`, `$record`) and its return value is the rule,
 * so a rule can read another field on a reactive form.
 */
trait CanBeValidated
{
    /** @var list<array{0: mixed, 1: bool|Closure}> */
    private array $validationRules = [];

    /** @var array<string, string|Closure> */
    private array $validationMessages = [];

    /** @var list<array{0: mixed, 1: bool|Closure}> */
    private array $nestedRecursiveValidationRules = [];

    private string|Closure|null $validationAttribute = null;

    private bool|Closure $dehydrated = true;

    /**
     * Marks the field required. A display hint since ADR-0005 (the asterisk),
     * and since ADR-0073 also the source of the field's `required` rule when the
     * application's FormRequest composes the schema's rules. v5's signature:
     * a Closure resolves through the ordinary bag, so `required(fn (Get $get) =>
     * $get('type') === 'company')` is legal on a reactive form.
     */
    public function required(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('required', $condition, false);
    }

    /**
     * Whether the field is required, with a Closure condition resolved through
     * the evaluation bag. Mirrors isDisabled().
     */
    public function isRequired(): bool
    {
        return $this->evaluate($this->propValue('required'), $this->evaluationBag()) === true;
    }

    /**
     * One rule, with an optional condition (v5's `rule()`). The rule may be a
     * string, a rule object, or a Closure resolver returning either or a list.
     */
    public function rule(mixed $rule, bool|Closure $condition = true): static
    {
        $this->validationRules[] = [$rule, $condition];

        return $this;
    }

    /**
     * Several rules sharing one condition (v5's `rules()`). A pipe-delimited
     * string is exploded; a Closure is appended whole and resolved later.
     *
     * @param  string|array<int, mixed>|Closure  $rules
     */
    public function rules(string|array|Closure $rules, bool|Closure $condition = true): static
    {
        if ($rules instanceof Closure) {
            return $this->rule($rules, $condition);
        }

        foreach (is_string($rules) ? explode('|', $rules) : $rules as $rule) {
            if (is_string($rule) && trim($rule) === '') {
                throw new InvalidArgumentException('A validation rule cannot be an empty string.');
            }

            $this->rule($rule, $condition);
        }

        return $this;
    }

    /**
     * One rule for EACH VALUE of an array-valued field (v5's
     * `nestedRecursiveRule()`), emitted under `{name}.*`: `distinct` on a tags
     * input, or `email` on each address.
     */
    public function nestedRecursiveRule(mixed $rule, bool|Closure $condition = true): static
    {
        if ($this instanceof OwnsSubtreeState) {
            throw new InvalidArgumentException('A repeater or builder compiles its rows from its item schema, so a rule for each item belongs on the fields inside the item, not on the owner. nestedRecursiveRule() is for a field whose value is a plain list, such as a tags input or a multiple select.');
        }

        $this->nestedRecursiveValidationRules[] = [$rule, $condition];

        return $this;
    }

    /**
     * @param  string|array<int, mixed>  $rules
     */
    public function nestedRecursiveRules(string|array $rules, bool|Closure $condition = true): static
    {
        foreach (is_string($rules) ? explode('|', $rules) : $rules as $rule) {
            if (is_string($rule) && trim($rule) === '') {
                throw new InvalidArgumentException('A validation rule cannot be an empty string.');
            }

            $this->nestedRecursiveRule($rule, $condition);
        }

        return $this;
    }

    /**
     * The name Laravel's messages give this field. Defaults to the label with
     * its first character lowercased, as v5 does, so "The company name field is
     * required." reads as a sentence.
     */
    public function validationAttribute(string|Closure|null $label): static
    {
        $this->validationAttribute = $label;

        return $this;
    }

    /**
     * Custom messages keyed by rule name (`['required' => 'Say who to bill.']`),
     * v5's shape. Replaces the whole map, as v5's does.
     *
     * @param  array<string, string|Closure>  $messages
     */
    public function validationMessages(array $messages): static
    {
        foreach (array_keys($messages) as $rule) {
            if (trim($rule) === '') {
                throw new InvalidArgumentException('Validation messages are keyed by rule name, such as "required" or "max".');
            }
        }

        $this->validationMessages = $messages;

        return $this;
    }

    /**
     * Whether the submitted value is part of what the application receives (v5's
     * `dehydrated()`). `dehydrated(false)` derives an `exclude` rule, so the key
     * is dropped from the validated data and its own rules are skipped, and
     * removes the field from a non-navigating save's writable set (ADR-0068). A
     * sibling rule such as `confirmed` still reads the posted value. DIVERGENCE,
     * recorded in ADR-0073: v5 keeps validating a non-dehydrated field unless
     * `validatedWhenNotDehydrated(false)` is also called; Laravel has no rule for
     * "validate, then drop", so Oriel has one lever rather than two.
     */
    public function dehydrated(bool|Closure $condition = true): static
    {
        $this->dehydrated = $condition;

        return $this;
    }

    public function isDehydrated(): bool
    {
        return $this->evaluate($this->dehydrated, $this->evaluationBag()) === true;
    }

    /**
     * The rules this field derives for its own key, in v5's order. Visibility
     * and dehydration are NOT decided here: the Form's walk decides them per
     * component, as v5's schema-level trait does, because a hidden container
     * hides everything beneath it.
     *
     * @return list<mixed>
     */
    public function getValidationRules(): array
    {
        $rules = [$this->isRequired() ? 'required' : 'nullable'];

        foreach ([...$this->derivedShapeRules(), ...$this->derivedLengthRules()] as $rule) {
            $rules[] = $rule;
        }

        $values = $this->optionValuesForValidation();

        if ($values !== null && ! $this->validatesOptionsPerItem()) {
            $rules[] = Rule::in($values);
        }

        return [...$rules, ...$this->resolveDeclaredRules($this->validationRules)];
    }

    /**
     * The rules each VALUE of an array-valued field derives, emitted under
     * `{name}.*` (v5's `getNestedRecursiveValidationRules()`): the option
     * whitelist of a multi-valued choice field, then the author's nested rules.
     *
     * @return list<mixed>
     */
    public function getNestedRecursiveValidationRules(): array
    {
        $rules = [];
        $values = $this->optionValuesForValidation();

        if ($values !== null && $this->validatesOptionsPerItem()) {
            $rules[] = Rule::in($values);
        }

        return [...$rules, ...$this->resolveDeclaredRules($this->nestedRecursiveValidationRules)];
    }

    /**
     * @param  list<array{0: mixed, 1: bool|Closure}>  $declared
     * @return list<mixed>
     */
    private function resolveDeclaredRules(array $declared): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        foreach ($declared as [$rule, $condition]) {
            if ($this->evaluate($condition, $bag) !== true) {
                continue;
            }

            $resolved = $this->evaluate($rule, $bag);

            if (is_array($resolved)) {
                foreach ($resolved as $member) {
                    $rules[] = $member;
                }

                continue;
            }

            if ($resolved !== null) {
                $rules[] = $resolved;
            }
        }

        return $rules;
    }

    /**
     * The values a choice field declares, for v5's implicit `in` rule
     * (`getInValidationRuleValues()`), or null for a field with no closed option
     * list. Fields with a declared option list override this; the base has none.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        return null;
    }

    /** Whether the option whitelist applies per value (`{name}.*`) rather than to the key. */
    protected function validatesOptionsPerItem(): bool
    {
        return false;
    }

    /**
     * The rules a field's SHAPE derives before any length or option rule. A field
     * whose whitelist or nested rules apply per VALUE holds a list, so it derives
     * `array`: without it a forged scalar would satisfy `nullable`, match no
     * `{name}.*` rule, and reach validated() untouched. v5 derives `array` only
     * from `minItems()`/`maxItems()`, which its multiple Select and CheckboxList
     * do not carry, so this is a recorded divergence rather than a port. An item
     * owner overrides this with `array` and its item bounds.
     *
     * @return list<string>
     */
    protected function derivedShapeRules(): array
    {
        return $this->validatesOptionsPerItem() || $this->nestedRecursiveValidationRules !== [] ? ['array'] : [];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array
    {
        $bag = $this->evaluationBag();
        $messages = [];

        foreach ($this->validationMessages as $rule => $message) {
            $resolved = $this->evaluate($message, $bag);

            if (is_string($resolved) && $resolved !== '') {
                $messages[$rule] = $resolved;
            }
        }

        return $messages;
    }

    public function getValidationAttribute(): ?string
    {
        $bag = $this->evaluationBag();
        $explicit = $this->evaluate($this->validationAttribute, $bag);

        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        $label = $this->evaluate($this->propValue('label'), $bag);

        return is_string($label) && $label !== '' ? Str::lcfirst($label) : null;
    }

    /**
     * v5's length slot: a field constrained with `maxLength()`/`minLength()`
     * derives `max:`/`min:`. ADR-0060 documented those tuners as the browser's
     * own attributes; under composition the same declaration also reaches the
     * server, which is what v5's `CanBeLengthConstrained` does.
     *
     * @return list<string>
     */
    private function derivedLengthRules(): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        foreach (['minLength' => 'min', 'maxLength' => 'max'] as $prop => $rule) {
            $length = $this->evaluate($this->propValue($prop), $bag);

            if (is_int($length)) {
                $rules[] = $rule.':'.$length;
            }
        }

        return $rules;
    }
}
