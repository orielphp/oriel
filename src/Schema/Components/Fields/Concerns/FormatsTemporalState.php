<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Carbon\Exceptions\InvalidFormatException;
use Closure;
use DateTime;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * The state of the three date and time pickers: a string in storageFormat(), which is what the
 * renderer submits and so the `date_format` rule composition derives. default() and a fill format
 * a date instance into it. A filled string in another shape (an `attributesToArray()` ISO string,
 * a TIME column's seconds on a minutes field) is parsed in the app timezone and reformatted, as in
 * v5; one that does not parse is kept for validation to name.
 */
trait FormatsTemporalState
{
    abstract public function storageFormat(): string;

    public function default(string|DateTimeInterface|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /** An instance default is held as given and formatted when read, so seconds() and format() may come after it. */
    #[\Override]
    protected function propValue(string $name): mixed
    {
        $value = parent::propValue($name);

        return $name === 'default' ? $this->formattedDefaultProp($value) : $value;
    }

    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof DateTimeInterface) {
            $this->default($value);

            return;
        }

        if (! is_string($value)) {
            return;
        }

        $this->default($this->inStorageFormat($value));
    }

    /** A closure default that answered with a date instance is formatted too. */
    protected function formattedDefaultProp(mixed $default): mixed
    {
        return $default instanceof DateTimeInterface ? $default->format($this->storageFormat()) : $default;
    }

    /** `date_format` under composition: the one shape the renderer writes. */
    protected function storageFormatRule(): string
    {
        return 'date_format:'.$this->storageFormat();
    }

    private function inStorageFormat(string $value): string
    {
        $format = $this->storageFormat();
        $parsed = DateTime::createFromFormat('!'.$format, $value);

        // Laravel's date_format check: a value that round trips is already in shape.
        if ($value === '' || ($parsed !== false && $parsed->format($format) === $value)) {
            return $value;
        }

        $timezone = config('app.timezone');
        $timezone = is_string($timezone) ? $timezone : 'UTC';

        try {
            return Carbon::parse($value, $timezone)->setTimezone($timezone)->format($format);
        } catch (InvalidFormatException) {
            return $value;
        }
    }
}
