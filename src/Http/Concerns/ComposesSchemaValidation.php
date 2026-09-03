<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http\Concerns;

use LogicException;
use Oriel\Oriel\Schema\Components\Form;
use ReflectionMethod;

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
 * THE MERGE IS A PLAIN REPLACE, BY KEY (`array_replace`, which keeps a numeric
 * field name where a spread would renumber it). A key the request returns from
 * ownRules() REPLACES the derived entry for that key, including a derived
 * `exclude`, so the request can always say the last word and the last word is
 * visible in its own code. There is no merge logic to learn and nothing to
 * configure. The same holds for ownAttributes() and ownMessages().
 *
 * COMPOSITION WIDENS validated(). Before it, a key absent from rules() was absent
 * from validated(); the derived map carries an entry for EVERY named field in the
 * schema, so a request that adopts this trait and mass-assigns validated() starts
 * writing every schema field. The two levers that narrow it back are the field's
 * own dehydrated(false) and an ownRules() entry of ['exclude'].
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
        return array_replace($this->composedSchema()->getValidationRules($this), $this->ownRules());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_replace($this->composedSchema()->getValidationAttributes($this), $this->ownAttributes());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_replace($this->composedSchema()->getValidationMessages($this), $this->ownMessages());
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
        // A request that declares rules() itself never reaches the composed rules
        // (PHP resolves a class method over a trait's), while attributes() and
        // messages() still compose, so the failure would look partial and pass a
        // casual read. Caught here, on the first composed call, and named. The
        // test is the method's FILE: a trait method reports the using class as its
        // declaring class, so only the file tells a class's own rules() apart.
        if (new ReflectionMethod($this, 'rules')->getFileName() !== __FILE__) {
            throw new LogicException(sprintf('%s declares its own rules(), which bypasses the composed schema rules silently. Put the request\'s own rules in ownRules() instead.', static::class));
        }

        return $this->composedSchema ??= $this->schema();
    }
}
