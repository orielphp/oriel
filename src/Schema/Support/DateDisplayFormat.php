<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The one date display-format vocabulary. A date field needs the bound because the renderer
 * computes the format and knows only these tokens (`lib/temporalDisplay.ts`). A grouped table's
 * header is computed on the server, where `date()` would accept any token, but it is held to the
 * same set: two spellings of "date display format", one stricter, with no way to tell them apart
 * at the call site, would surface as a bug report.
 */
final class DateDisplayFormat
{
    /**
     * The PHP date() tokens the vocabulary understands: day and month numbers and names, both year
     * widths, both hour clocks with a meridiem, minutes and seconds.
     */
    private const string TOKENS = 'djmnMFYyDlHGishgAa';

    /**
     * Refuses a token the vocabulary lacks, honouring date()'s backslash escape, so `\a\t H:i`
     * renders a literal "at".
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
