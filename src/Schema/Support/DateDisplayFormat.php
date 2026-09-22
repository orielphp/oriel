<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The project's ONE date display-format vocabulary (ADR-0066 D2, extracted here
 * by ADR-0094 when a second surface needed it).
 *
 * WHY THE BOUND TRAVELS EVEN WHERE IT IS NOT FORCED. On a date field this set
 * exists because the RENDERER computes the format and can only compute these
 * tokens (`lib/temporalDisplay.ts`). A grouped table's header title is computed
 * on the SERVER, where PHP's own `date()` would accept every token, so nothing
 * technical stops the second surface accepting more. It does not, because two
 * spellings of "date display format" in one package — one stricter than the
 * other, with no way to tell from the call site which one an author is looking
 * at — is the kind of divergence that gets discovered from a bug report. One
 * vocabulary, and the reason the bound exists is recorded rather than guessed at
 * the second call site.
 */
final class DateDisplayFormat
{
    /**
     * The PHP date() tokens the vocabulary understands. Day and month numbers
     * and names, the two year widths, both hour clocks with a meridiem, minutes
     * and seconds.
     */
    private const string TOKENS = 'djmnMFYyDlHGishgAa';

    /**
     * Refuses a token the vocabulary does not carry, honouring the backslash
     * escape PHP's own date() uses, so `\a\t H:i` renders a literal "at".
     */
    public static function guard(string $format): void
    {
        for ($index = 0; $index < strlen($format); $index++) {
            $character = $format[$index];

            if ($character === '\\') {
                $index++;

                continue;
            }

            if (ctype_alpha($character) && ! str_contains(self::TOKENS, $character)) {
                throw new InvalidArgumentException(sprintf(
                    'Display format token "%s" is not supported; displayFormat() accepts %s, plus a backslash escape for a literal. Filament converts the whole PHP token set for its own client; this bounds it to what the renderer can compute and refuses the rest rather than rendering the letter into the date.',
                    $character,
                    implode(' ', str_split(self::TOKENS)),
                ));
            }
        }
    }
}
