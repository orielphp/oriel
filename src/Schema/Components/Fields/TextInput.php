<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\HasAffixes;

/**
 * A single-line free-text field (ADR-0005), extended with the ADR-0060 tuners.
 *
 * `mask()` IS REFUSED, and this is the seam that decided it. v5 writes an
 * `x-mask` attribute onto the input (`packages/forms/src/Components/
 * TextInput.php:370`) and the masking itself is done by Alpine's mask plugin,
 * which Filament does not ship and does not declare — it arrives from Livewire's
 * own Alpine bundle, which registers `directive("mask")`. So the capability
 * lives in a JS behaviour layer Oriel deliberately does not have, and that is
 * the rule-10 answer on its own.
 *
 * The deciding line is what the SERVER receives, and v5's own documentation
 * states it: "Alpine.js will send the entire masked value to the server, so you
 * may need to strip certain characters from the state before validating"
 * (`packages/forms/docs/02-text-input.md:306`). `mask()` and `stripCharacters()`
 * are unlinked — nothing in `mask()` reaches the other — so a masked field
 * submits its DISPLAY string and the author is expected to remember a second,
 * separate call to clean it. Porting that would import a value contract this
 * project would then have to defend. The dynamic half (`RawJs`) is refused for
 * the reason ADR-0059 already refused `Chart::options()`-as-RawJs: a prop that
 * carries executable source is a script-injection channel on a JSON wire.
 *
 * What ships instead is the part of that row that was never a behaviour layer:
 * `maxLength()`/`minLength()` (through the shared `CanBeLengthConstrained`),
 * `inputMode()`, `step()` and `type()`. Each is a plain HTML attribute the
 * browser already honours, and none of them changes the submitted value's shape.
 */
final class TextInput extends TextField
{
    use HasAffixes;

    /**
     * The input types the renderer styles and the axe gate has seen, matching
     * `TextInputColumn::TYPES` exactly — one vocabulary for the same attribute
     * on both surfaces, rather than two that drift.
     */
    public const array TYPES = ['text', 'number', 'email', 'url', 'tel', 'password'];

    /**
     * v5's own default `tel` pattern, copied verbatim from
     * `TextInput::getTelRegex()` (`:273` at v5.8.0). Held as a constant so the
     * one place it can drift from upstream is visible.
     */
    private const string TEL_PATTERN = '/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/';

    /** The `inputmode` values the HTML standard defines. */
    private const array INPUT_MODES = ['none', 'text', 'decimal', 'numeric', 'tel', 'search', 'email', 'url'];

    /**
     * The input's `type` attribute. Bounded where v5 passes any string through,
     * for the reason the column's vocabulary is bounded: an unstyled, unscanned
     * type renders as something nobody designed.
     *
     * NAMED `inputType()` RATHER THAN v5's `type()`, on the `Chart::chartType()`
     * precedent (ADR-0059): `type()` is the protocol's own node-type hook on
     * every Component, so the two cannot share a name. `TextInputColumn::type()`
     * keeps v5's name because a Column declares its node type as a PROPERTY and
     * has no collision to resolve — the asymmetry is forced by the two base
     * classes rather than chosen, and it is recorded here so nobody 'fixes' it.
     *
     * FOUR OF v5's FIVE SUGAR METHODS NOW SIT BESIDE THIS, and the paragraph
     * they replace is worth keeping because its reasoning was right and has
     * since expired. It read: every one of those also registers a validation
     * rule, the FormRequest owns validation under ADR-0005, so a method doing
     * only the attribute half under v5's name would silently do less than the
     * name promises. ADR-0073 removed the premise by making a field a rules
     * source its FormRequest composes, so the rule half is now expressible
     * without taking enforcement away from the request. `email()`, `url()`,
     * `tel()` and `password()` therefore each do BOTH halves.
     *
     * `numeric()` IS STILL EXCLUDED, and structurally rather than on policy:
     * v5's installs a `NumberStateCast` that changes the PHP type of the
     * submitted value, and Oriel has no field-level state-cast mechanism at
     * all. That is a separate and larger decision than this one.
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

    /**
     * v5's `email()`: the `email` type attribute plus the `email` rule.
     *
     * The pairing is v5's own (`TextInput.php:79-86` at v5.8.0), and the rule
     * rides ADR-0073's composition, so the FormRequest keeps sole enforcement
     * authority and this only CONTRIBUTES the rule the type implies. Writing
     * `inputType('email')->rule('email')` says exactly the same thing; this is
     * sugar over that and nothing more.
     */
    public function email(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('email', 'email', $condition);
    }

    /**
     * v5's `url()`: the `url` type attribute plus the `url` rule
     * (`TextInput.php:222-229` at v5.8.0).
     */
    public function url(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('url', 'url', $condition);
    }

    /**
     * v5's `tel()`: the `tel` type attribute plus v5's own default pattern.
     *
     * There is NO `tel` rule in Laravel and v5 does not invent one; it
     * registers a regex (`TextInput.php:199-206`, pattern at `:273`, v5.8.0)
     * that accepts any run of digits and punctuation and validates no country,
     * no length and no plausibility. That weakness is ported deliberately
     * rather than improved, because a field claiming to validate a phone
     * number and not doing so is worse than one that says what it checks.
     * `Phone` (ADR-0076) is the field for a real number.
     *
     * v5's `telRegex()` override is NOT ported: an author who wants a
     * different pattern writes their own `rule('regex:...')`, which is the
     * same call with one fewer name to learn.
     */
    public function tel(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('tel', 'regex:'.self::TEL_PATTERN, $condition);
    }

    /**
     * v5's `password()`: the `password` type attribute and NOTHING ELSE.
     *
     * It registers no rule in v5 either (`TextInput.php:150-155` at v5.8.0,
     * the body is an assignment and a return), so this is pure attribute sugar
     * upstream too. It is listed with the other three because v5 lists it
     * there, not because it validates anything.
     */
    public function password(bool|Closure $condition = true): static
    {
        return $this->inputTypeSugar('password', null, $condition);
    }

    /**
     * The shared body of the four sugar methods above.
     *
     * A literal `false` returns the field untouched, which is the idiom
     * `Section::collapsed()` and `Section::persistCollapsed()` already use for
     * a declined option: it leaves both the type and the rule unset rather
     * than writing a `text` that would overwrite an explicit `inputType()`
     * call. A Closure is stored on both halves, so the type and its rule stay
     * in step whichever way it resolves.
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
     * The `inputmode` attribute, which asks a touch keyboard for a particular
     * layout without changing what the field accepts or submits.
     *
     * v5 reaches this only as a side effect — `numeric()` sets it to `decimal`
     * along with a cast and a rule — so exposing it directly is Oriel offering
     * the presentational half on its own, which is the half a server-driven
     * renderer can honestly own.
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

    /**
     * The `step` attribute, granularity for a numeric or temporal input. v5
     * accepts a number or the string `any`, and so does this.
     */
    public function step(int|float|string|Closure $step): static
    {
        if (is_string($step) && $step !== 'any' && ! is_numeric($step)) {
            throw new InvalidArgumentException(sprintf('step() takes a number or "any", not "%s".', $step));
        }

        return $this->prop('step', $step);
    }

    protected function type(): string
    {
        return 'text-input';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
