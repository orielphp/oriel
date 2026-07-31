<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Whether a temporal field renders the browser's own control or Oriel's
 * vendored one, Filament v5's `CanBeNative` (ADR-0027, generalised past the
 * DatePicker by ADR-0049).
 *
 * It is deliberately NOT part of HasDateTuners. The native switch is not about
 * having a date: v5 sits it on the DateTimePicker base and lets `getType()`
 * pick `date`, `datetime-local` or `time` from the same flag (verified at
 * v5.7.5, DateTimePicker.php:811-822), so all three temporal fields have a
 * native control and all three may decline it. Filing it under the date tuners
 * cost TimePicker its native `<input type="time">`, which is v5's DEFAULT
 * rendering for that field, and was caught by re-reading v5 rather than by a
 * test.
 */
trait CanBeNative
{
    /**
     * Whether the browser's native control renders (the default) or, when
     * false, Oriel's vendored one. Omitted at its true default and emitted only
     * when the vendored control is elected, so a native field carries no flag.
     */
    public function native(bool|Closure $native = true): static
    {
        return $this->propUnlessResolved('native', $native, true);
    }
}
