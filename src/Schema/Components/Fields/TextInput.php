<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeAutocapitalized;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeAutocompleted;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * A single-line text field. `mask()` takes v5's plain pattern; its RawJs half is refused as
 * executable source on the wire. The plain HTML attributes ship beside it: length, bounds,
 * inputMode(), step() and the input type.
 */
final class TextInput extends TextField
{
    use CanBeAutocapitalized;
    use CanBeAutocompleted;
    use HasAffixes;
    use HasExtraInputAttributes;
    use ResolvesChrome;

    /** The same vocabulary as TextInputColumn::TYPES. */
    public const array TYPES = ['text', 'number', 'email', 'url', 'tel', 'password'];

    /** v5's default `tel` pattern, verbatim. */
    private const string TEL_PATTERN = '/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/';

    /** The `inputmode` values the HTML standard defines. */
    private const array INPUT_MODES = ['none', 'text', 'decimal', 'numeric', 'tel', 'search', 'email', 'url'];

    private bool|Closure $isNumeric = false;

    private bool|Closure $isInteger = false;

    /**
     * Bounded: an unstyled, unscanned type renders as something nobody designed. Named
     * `inputType()` because `type()` is every Component's node-type hook (TextInputColumn keeps
     * `type()`: a column has no such hook). email(), url(), tel() and password() each set both the
     * attribute and the rule.
     */
    public function inputType(string|Closure $type): static
    {
        if (is_string($type) && ! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown input type "%s"; expected one of %s.',
                $type,
                implode(', ', self::TYPES),
            ));
        }

        return $this->propUnlessResolved('inputType', $type, 'text');
    }

    /** The `email` type plus the `email` rule, contributed through composition. */
    public function email(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('email', 'email', $condition);
    }

    /** The `url` type plus the `url` rule. */
    public function url(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('url', 'url', $condition);
    }

    /**
     * The `tel` type plus v5's loose pattern (Laravel has no `tel` rule). Use Phone for a real
     * number. `telRegex()` is not ported; write `rule('regex:...')`.
     */
    public function tel(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('tel', 'regex:'.self::TEL_PATTERN, $condition);
    }

    /** The type only; v5 registers no rule either. */
    public function password(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('password', null, $condition);
    }

    /** v5's show and hide password buttons, drawn and toggled by the renderer; a password() input only, as v5 throws. */
    public function revealable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('revealable', $condition, false);
    }

    /** The `number` type, a decimal keyboard, `step="any"` and the `numeric` rule. */
    public function numeric(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        $this->isNumeric = $condition;
        $this->inputTypeSugar('number', null, $condition);

        return $this->propUnlessResolved('inputMode', $this->whenOn($condition, 'decimal'), null)
            ->propUnlessResolved('step', $this->whenOn($condition, 'any'), null);
    }

    /** numeric() with a numeric keyboard, a step of 1 and the `integer` rule. */
    public function integer(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        $this->isInteger = $condition;
        $this->numeric($condition);

        return $this->propUnlessResolved('inputMode', $this->whenOn($condition, 'numeric'), null)
            ->propUnlessResolved('step', $this->whenOn($condition, 1), null);
    }

    /**
     * A number input's posted string is validated as a number: the renderer already posts one,
     * since Vue's v-model casts a `number` input.
     */
    #[\Override]
    public function castsStateToNumber(): bool
    {
        return $this->evaluate($this->propValue('inputType'), $this->evaluationBag()) === 'number';
    }

    #[\Override]
    public function castsStateToInteger(): bool
    {
        return $this->evaluate($this->isInteger) === true;
    }

    private function whenOn(bool|Closure $condition, string|int $value): string|int|Closure
    {
        return $condition === true
            ? $value
            : fn (): string|int|null => $this->evaluate($condition, $this->evaluationBag()) === true ? $value : null;
    }

    /**
     * A literal `false` leaves the field untouched, so it cannot overwrite an explicit
     * inputType(). A closure is stored on both halves so they stay in step.
     */
    private function inputTypeSugar(string $type, ?string $rule, bool|Closure $condition): static
    {
        if ($condition === false) {
            return $this;
        }

        $this->inputType($condition === true
            ? $type
            : fn (): string => $this->evaluate($condition, $this->evaluationBag()) === true ? $type : 'text');

        return $rule === null ? $this : $this->rule($rule, $condition);
    }

    /**
     * Asks a touch keyboard for a layout without changing what is accepted.
     */
    public function inputMode(string|Closure $mode): static
    {
        if (is_string($mode) && ! in_array($mode, self::INPUT_MODES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown inputmode "%s"; expected one of %s.',
                $mode,
                implode(', ', self::INPUT_MODES),
            ));
        }

        return $this->prop('inputMode', $mode);
    }

    /** A number or `any`, as in v5. */
    public function step(int|float|string|Closure $step): static
    {
        if (is_string($step) && $step !== 'any' && ! is_numeric($step)) {
            throw new InvalidArgumentException(sprintf('step() takes a number or "any", not "%s".', $step));
        }

        return $this->prop('step', $step);
    }

    /**
     * v5's plain pattern mask, Alpine's `x-mask`: `9` a digit, `a` a letter, `*` a letter or
     * digit, anything else a literal the mask writes. The field submits the masked text, as v5's
     * does.
     */
    public function mask(string|Closure|null $mask): static
    {
        if ($mask === '') {
            throw new InvalidArgumentException('mask() takes a pattern such as "(999) 999-9999"; pass null for no mask.');
        }

        return $this->propUnlessResolved('mask', $mask, null);
    }

    /** v5's `min` attribute and `min:` rule, a number for a number input or a length otherwise, as in v5. */
    public function minValue(int|float|string|Closure|null $value): static
    {
        return $this->propUnlessResolved('minValue', $value, null);
    }

    /** v5's `max` attribute and `max:` rule. */
    public function maxValue(int|float|string|Closure|null $value): static
    {
        return $this->propUnlessResolved('maxValue', $value, null);
    }

    /**
     * @return list<mixed>
     */
    #[\Override]
    protected function derivedFormatRules(): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        // Before the bounds, as v5's numeric() and integer() come before minValue() and maxValue(),
        // so a value that is no number is answered as such rather than as out of range.
        foreach (['numeric' => $this->isNumeric, 'integer' => $this->isInteger] as $rule => $condition) {
            if ($this->evaluate($condition, $bag) === true) {
                $rules[] = $rule;
            }
        }

        foreach (['minValue' => 'min', 'maxValue' => 'max'] as $prop => $rule) {
            $value = $this->evaluate($this->propValue($prop), $bag);

            if (is_int($value) || is_float($value) || (is_string($value) && $value !== '')) {
                $rules[] = $rule.':'.$value;
            }
        }

        return [...parent::derivedFormatRules(), ...$rules];
    }

    #[\Override]
    protected function type(): string
    {
        return 'text-input';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps() + $this->affixProps();

        if (($props['revealable'] ?? false) === true) {
            if (($props['inputType'] ?? 'text') !== 'password') {
                throw new LogicException(sprintf('The text input [%s] is not a [password()], so it cannot be [revealable()].', $this->fieldName() ?? ''));
            }

            $props['translations'] = [
                'show_password' => $this->chrome('forms.text_input_show_password'),
                'hide_password' => $this->chrome('forms.text_input_hide_password'),
            ];
        }

        return $props;
    }
}
