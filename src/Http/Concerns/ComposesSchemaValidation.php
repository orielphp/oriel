<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http\Concerns;

use Oriel\Oriel\Schema\Components\Form;

/**
 * The request-side half of validation composition (ADR-0073), for a
 * `FormRequest`: name the form, and the rules, attributes and messages its fields
 * declare are composed UNDER the request's own, so the request stays the single
 * validation authority (ADR-0005) and wins wherever the two disagree.
 *
 *     class AccountRequest extends FormRequest
 *     {
 *         use ComposesSchemaValidation;
 *
 *         protected function schema(): Form
 *         {
 *             return AccountPage::accountForm();
 *         }
 *
 *         protected function ownRules(): array
 *         {
 *             return ['type' => ['required', 'in:individual,company']];
 *         }
 *     }
 *
 * THE MERGE IS A PLAIN SPREAD, BY KEY. A key the request returns from ownRules()
 * REPLACES the derived entry for that key, including a derived `exclude`, so the
 * request can always say the last word and the last word is visible in its own
 * code. There is no merge logic to learn and nothing to configure. The same holds
 * for ownAttributes() and ownMessages().
 *
 * A request using this trait must not declare rules(), attributes() or
 * messages() itself: a class method overrides a trait's, so doing so would bypass
 * composition silently. Extend the three own*() hooks instead.
 *
 * The form is built once per request and consumed: the posted body is pushed
 * into it as state so every condition and rule resolver reads what the reader
 * submitted. Do not reuse the instance to render.
 */
trait ComposesSchemaValidation
{
    private ?Form $composedSchema = null;

    /**
     * The form whose schema supplies the rules. Build it exactly as the page or
     * resource builds it; the action URL is irrelevant here.
     */
    abstract protected function schema(): Form;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...$this->composedSchema()->getValidationRules($this), ...$this->ownRules()];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->composedSchema()->getValidationAttributes($this), ...$this->ownAttributes()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...$this->composedSchema()->getValidationMessages($this), ...$this->ownMessages()];
    }

    /**
     * The request's own rules. Every key here wins over the derived one.
     *
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function ownAttributes(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function ownMessages(): array
    {
        return [];
    }

    private function composedSchema(): Form
    {
        return $this->composedSchema ??= $this->schema();
    }
}
