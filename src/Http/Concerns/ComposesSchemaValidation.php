<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http\Concerns;

use Illuminate\Support\ValidatedInput;
use LogicException;
use Oriel\Oriel\Schema\Components\Form;
use ReflectionMethod;

/**
 * The request side of validation composition, for a `FormRequest`: name the form, and the rules,
 * attributes and messages its fields declare are composed under the request's own, so the request
 * stays the validation authority and wins wherever the two disagree.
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
 * The merge is a plain replace by key (`array_replace`, which keeps a numeric field name a spread
 * would renumber): a key from ownRules() replaces the derived entry, a derived `exclude` included.
 * The same holds for ownAttributes() and ownMessages().
 *
 * Composition widens validated(): the derived map has an entry for every named field, so
 * mass-assigning validated() writes every schema field. Narrow it with the field's
 * dehydrated(false) or an ownRules() entry of ['exclude'].
 *
 * A request that declares rules(), attributes() or messages() is refused: a class method overrides
 * a trait's and would bypass composition. A Precognition request that reached the request without
 * the HandlePrecognitiveRequests middleware is refused. The form is built once per request with the
 * posted body as its state, so do not reuse it to render.
 */
trait ComposesSchemaValidation
{
    private ?Form $composedSchema = null;

    /** Build it as the page or resource builds it; its action URL is irrelevant here. */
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
     * The validated data with each numeric field's posted string as a number, so a hand-made
     * `"1e2"` arrives as `100.0` rather than a string. See Form::castNumericState().
     */
    public function validated(mixed $key = null, mixed $default = null): mixed
    {
        return data_get($this->composedSchema()->castNumericState($this->validator->validated()), $key, $default);
    }

    /**
     * @param  array<int, string>|null  $keys
     * @return ($keys is null ? ValidatedInput : array<string, mixed>)
     */
    public function safe(?array $keys = null): ValidatedInput|array
    {
        $input = new ValidatedInput((array) $this->validated());

        return $keys === null ? $input : $input->only($keys);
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
        // A class's own method hides the composed one while the other two still compose, a partial
        // failure that passes a casual read. A trait method reports the using class as its
        // declaring class, so the file is what tells them apart.
        foreach (['rules' => 'ownRules', 'attributes' => 'ownAttributes', 'messages' => 'ownMessages'] as $method => $own) {
            if (new ReflectionMethod($this, $method)->getFileName() !== __FILE__) {
                throw new LogicException(sprintf('%s declares its own %s(), which bypasses the composed schema %s silently. Put the request\'s own %s in %s() instead.', static::class, $method, $method, $method, $own));
            }
        }

        // Without the middleware a live check validates in full and then runs the controller as a
        // submission. Oriel's own write routes mark the request through Precognition::answer().
        if ($this->isAttemptingPrecognition() && ! $this->isPrecognitive()) {
            throw new LogicException(sprintf('%s received a Precognition request on a route without HandlePrecognitiveRequests, so the controller would run it as an ordinary submission. Add the middleware to the route the form submits to.', static::class));
        }

        return $this->composedSchema ??= $this->schema()->adoptRequestContext($this);
    }
}
