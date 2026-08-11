<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * A character-count constraint on a free-text control (ADR-0060), Filament v5's
 * `CanBeLengthConstrained`.
 *
 * ITS CONSUMERS ARE v5's EXACTLY, and they cost nothing to reach: v5 uses the
 * trait on `TextInput`, `Textarea`, `MarkdownEditor` and `RichEditor`, and all
 * four of Oriel's equivalents already extend `TextField`, so the concern lands
 * once on the base and the set matches without anyone enumerating it.
 *
 * WHAT THIS IS, AND WHAT IT IS NOT. v5's `maxLength()` does two separate things:
 * it writes a `maxlength` attribute onto the input, and it registers a Laravel
 * `max:` validation rule. Only the FIRST crosses this wire. The attribute is an
 * input constraint the browser enforces while typing; the rule stays the
 * application's, in its FormRequest, exactly as ADR-0005 has required since the
 * first field shipped. A reader who defeats the attribute submits a value the
 * FormRequest still rejects.
 *
 * THIS CORRECTS ADR-0056 (amendment dated 2026-08-11). That record refused the
 * length family on `MarkdownEditor` on the grounds that "no Oriel field carries
 * validation rules on the wire (ADR-0005)". The premise is right and the
 * conclusion read it too widely: `DatePicker::minDate()`/`maxDate()` have
 * shipped since ADR-0027 D4 as precisely this shape — an author-set bound that
 * becomes an HTML `min`/`max` attribute while the FormRequest stays the
 * authority — so the rule being cited had an exception in the codebase before
 * the refusal was written. This is the fourth time a claim about ORIEL'S OWN
 * code, taken from a record's summary rather than from the code, has been found
 * false; the three before it were bundle sizings.
 *
 * v5's `length($n)` IS refused, and consistently: it registers `size:`/`digits:`
 * and writes NO attribute at all, so it is a validation rule wearing a tuner's
 * name and there is nothing of it this wire can carry.
 */
trait CanBeLengthConstrained
{
    /**
     * The `maxlength` attribute. A user-interface constraint only; the
     * FormRequest remains the validation authority (ADR-0005).
     */
    public function maxLength(int|Closure $length): static
    {
        return $this->prop('maxLength', $this->assertPositive($length, 'maxLength'));
    }

    /** The `minlength` attribute, on the same terms as maxLength(). */
    public function minLength(int|Closure $length): static
    {
        return $this->prop('minLength', $this->assertPositive($length, 'minLength'));
    }

    /**
     * A negative or zero bound is author misuse rather than a degenerate case:
     * `maxlength="0"` renders an input nobody can type into, and a negative one
     * is ignored by every browser. v5 passes both straight through. Guarded at
     * construction where the value is static, and left to the closure's own
     * resolution where it is not, matching how every other guarded prop here
     * treats a Closure.
     */
    private function assertPositive(int|Closure $length, string $method): int|Closure
    {
        if ($length instanceof Closure) {
            return $length;
        }

        if ($length < 1) {
            throw new InvalidArgumentException(sprintf('%s() takes a positive character count, not %d.', $method, $length));
        }

        return $length;
    }
}
