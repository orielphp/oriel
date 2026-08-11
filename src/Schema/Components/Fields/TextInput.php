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
     * NOT v5's `email()`/`numeric()`/`url()`/`tel()`/`password()` SUGAR, and the
     * omission is deliberate rather than an oversight: every one of those also
     * registers a validation rule, and two of them go further — `numeric()`
     * installs a `NumberStateCast` that changes the PHP TYPE of the submitted
     * value. Under ADR-0005 the FormRequest owns all of that, so a method that
     * did the attribute half under v5's name would silently do less than the
     * name promises.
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
