<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The storage format of a field with a time component: the string its state holds and submits, and
 * so the `date_format` rule the FormRequest owes it. Oriel converts nothing on the way in. The
 * default is derived as v5's getFormat() does, so `seconds(false)` shortens what is stored.
 * format() picks the separator (v5's `Y-m-d H:i:s` or the `T` form the native control emits) or
 * states the contract so a later seconds() flip is refused. The vocabulary is bounded to formats
 * v5 produces; arbitrary tokens are displayFormat()'s job.
 */
trait HasStorageFormat
{
    private string|Closure|null $declaredStorageFormat = null;

    /**
     * v5's format(). An unknown format is refused here, or when a closure resolves; one whose
     * precision disagrees with seconds() is refused at serialization, whichever was called first.
     */
    public function format(string|Closure $format): static
    {
        $this->declaredStorageFormat = $format instanceof Closure ? $format : $this->knownStorageFormat($format);

        return $this;
    }

    /** The resolved storage format: whatever `format()` declared, else v5's derivation. */
    public function storageFormat(): string
    {
        return $this->resolvedDeclaredStorageFormat() ?? $this->derivedStorageFormat();
    }

    private function resolvedDeclaredStorageFormat(): ?string
    {
        if ($this->declaredStorageFormat === null) {
            return null;
        }

        return $this->knownStorageFormat($this->evaluate($this->declaredStorageFormat, $this->evaluationBag()));
    }

    private function knownStorageFormat(mixed $format): string
    {
        if (! is_string($format) || ! in_array($format, $this->storageFormats(), true)) {
            throw new InvalidArgumentException(sprintf(
                'Storage format must be one of %s, got "%s". Filament v5 accepts any PHP date format here; this bounds the set to the formats both the server and the control can compose, and a presentation format belongs on displayFormat() instead.',
                implode(', ', array_map(static fn (string $format): string => '"'.$format.'"', $this->storageFormats())),
                is_string($format) ? $format : get_debug_type($format),
            ));
        }

        return $format;
    }

    /** seconds() omits the prop at its true default, so absent means shown. */
    protected function secondsAreShown(): bool
    {
        return $this->evaluate($this->propValue('seconds'), $this->evaluationBag()) !== false;
    }

    /**
     * Emitted only when it differs from the derivation the renderer makes from `seconds`, so only
     * a separator choice crosses.
     *
     * @return array<string, mixed>
     */
    protected function storageFormatProps(): array
    {
        $format = $this->storageFormat();

        return $format === $this->derivedStorageFormat() ? [] : ['format' => $format];
    }

    /**
     * Refuses a seconds-less format under a control that offers seconds, which would silently drop
     * the picked seconds (v5 allows it). The reverse is legal: `seconds(false)` with `H:i:s`
     * stores `:00`, which is what a TIME or DATETIME column wants. Checked at serialization
     * because either call may come first.
     */
    protected function guardStorageFormat(): void
    {
        $declared = $this->resolvedDeclaredStorageFormat();

        if ($declared === null || str_ends_with($declared, ':s') || ! $this->secondsAreShown()) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'format("%s") stores no seconds while the control still offers a seconds unit, so every write would discard whatever the reader picked there. Filament v5 permits the pair and drops the seconds at save time; this refuses instead. Add seconds(false) to hide the unit too, or declare a format that keeps them.',
            $declared,
        ));
    }

    /**
     * The formats this field accepts, most precise first.
     *
     * @return list<string>
     */
    abstract protected function storageFormats(): array;

    /** v5's own derivation for this field, read off `secondsAreShown()`. */
    abstract protected function derivedStorageFormat(): string;
}
