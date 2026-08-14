<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use InvalidArgumentException;

/**
 * The STORAGE format of a temporal field that carries a time component
 * (ADR-0066), shared by DateTimePicker and TimePicker.
 *
 * This is a value contract rather than a tuner: it names the string the field's
 * state holds, the string the submitted body therefore carries, and so the
 * `date_format` rule the application's FormRequest owes it. Oriel owns
 * serialization OUT and the client's write; it owns no submit at all, so a
 * declared format is a contract the docs hand the FormRequest, never a
 * conversion Oriel performs on the way in (ADR-0005's validation authority,
 * unchanged).
 *
 * THE DEFAULT IS DERIVED, matching Filament v5's own `getFormat()`
 * (`packages/forms/src/Components/DateTimePicker.php:665-686`, monorepo
 * `filamentphp/filament` at v5.7.6 `e220b31`): v5 composes the storage format
 * from `hasDate()`/`hasTime()`/`hasSeconds()` rather than defaulting to a fixed
 * string, so `seconds(false)` shortens what is STORED and not only what is
 * shown. Oriel adopted both halves in ADR-0066, which is why this is the one
 * breaking change in that record.
 *
 * WHAT format() IS FOR, given the derivation. On DateTimePicker the free axis is
 * the SEPARATOR: v5 stores `Y-m-d H:i:s`, which is Carbon's own
 * `toDateTimeString()` and a MySQL `DATETIME` literal, while the HTML5
 * `datetime-local` control reads its value back `T`-separated. Both are legal
 * storage and only the author knows which their column wants. On TimePicker
 * every legal value is already reachable through `seconds()`, so a call here is
 * a way to STATE the contract rather than to change it — and stating it buys
 * something real, because the guard below then refuses a later `seconds()` flip
 * instead of silently moving the format the FormRequest was written against.
 *
 * The vocabulary is BOUNDED and every member is a format v5 itself produces
 * (`getFormat()` and `getInternalFormat()`), plus the `T` separator the native
 * control emits. Arbitrary PHP date tokens are refused: a general token engine
 * would have to run on the client in BOTH directions, and a presentation format
 * such as `d/m/Y` is what `displayFormat()` is for. Bounding a v5 vocabulary
 * Oriel cannot honour whole is the ADR-0051 D2 and ADR-0063 precedent.
 */
trait HasStorageFormat
{
    private ?string $declaredStorageFormat = null;

    /**
     * The storage format this field reads and writes, Filament's `format()`.
     * One of the field's own bounded vocabulary; an unknown format is refused
     * here, and a format whose precision disagrees with `seconds()` is refused
     * at serialization, where the pair is resolved whichever order it was
     * called in.
     */
    public function format(string $format): static
    {
        if (! in_array($format, $this->storageFormats(), true)) {
            throw new InvalidArgumentException(sprintf(
                'Storage format must be one of %s, got "%s". Filament v5 accepts any PHP date format here; this bounds the set to the formats both the server and the control can compose, and a presentation format belongs on displayFormat() instead.',
                implode(', ', array_map(static fn (string $format): string => '"'.$format.'"', $this->storageFormats())),
                $format,
            ));
        }

        $this->declaredStorageFormat = $format;

        return $this;
    }

    /** The resolved storage format: whatever `format()` declared, else v5's derivation. */
    public function storageFormat(): string
    {
        return $this->declaredStorageFormat ?? $this->derivedStorageFormat();
    }

    /**
     * Whether the seconds unit is shown, which is what the derivation reads.
     * `seconds()` omits the prop at its true default (ADR-0002 canonical form),
     * so an absent prop means seconds ARE shown.
     */
    protected function secondsAreShown(): bool
    {
        return $this->propValue('seconds') !== false;
    }

    /**
     * The wire carries the format only when it diverges from the derivation the
     * renderer performs for itself off `seconds`, per ADR-0002 canonical form.
     * So a plain field emits nothing, `seconds(false)` emits nothing either,
     * and only a genuine choice — the separator — reaches the client.
     *
     * @return array<string, mixed>
     */
    protected function storageFormatProps(): array
    {
        $format = $this->storageFormat();

        return $format === $this->derivedStorageFormat() ? [] : ['format' => $format];
    }

    /**
     * Refuses the ONE lossy pairing: a seconds-less format under a control that
     * offers a seconds unit, which discards whatever the reader picked there,
     * silently and on every write. v5 permits it and drops the seconds at its
     * final `format()` call, so this is a guard v5 does not ship.
     *
     * The other direction is deliberately LEGAL. `seconds(false)` beside
     * `format('H:i:s')` stores `:00` for a unit the reader cannot set, which
     * loses nothing and is what a MySQL `TIME` or `DATETIME` column wants from a
     * control that edits to the minute. Refusing it symmetrically would block a
     * real column shape to enforce a tidiness nobody asked for.
     *
     * It runs at serialization rather than inside `format()` because either call
     * may come first and both orders express the same intent (the ADR-0063
     * resolved-props precedent).
     */
    protected function guardStorageFormat(): void
    {
        if ($this->declaredStorageFormat === null) {
            return;
        }

        if (str_ends_with($this->declaredStorageFormat, ':s') || ! $this->secondsAreShown()) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'format("%s") stores no seconds while the control still offers a seconds unit, so every write would discard whatever the reader picked there. Filament v5 permits the pair and drops the seconds at save time; this refuses instead. Add seconds(false) to hide the unit too, or declare a format that keeps them.',
            $this->declaredStorageFormat,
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
