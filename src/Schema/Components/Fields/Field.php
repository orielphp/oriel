<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * Shared base for form field builders. It holds the props every field type
 * carries; type-specific props (placeholder, rows, default) live on the
 * concrete builders.
 *
 * Per ADR-0005 the boolean indicators are emitted only when true, and the
 * name is the state path that ties the form value, the FormRequest rule
 * key, and the Inertia error-bag key together.
 */
abstract class Field extends Component
{
    use HasLabel;

    /**
     * The name is the essential argument and comes first, Filament-style
     * (TextInput::make('email')). It is the state path binding the form value,
     * the FormRequest rule key, and the Inertia error-bag key together, so a
     * nameless field is author misuse and fails fast, in the same spirit as
     * Table::make()'s empty-id guard.
     */
    public static function make(?string $name = null): static
    {
        if ($name === null || $name === '') {
            throw new InvalidArgumentException('A field requires a non-empty name.');
        }

        $field = static::instantiate();
        $field->name($name);
        $field->configure();

        return $field;
    }

    public function name(string $name): static
    {
        return $this->prop('name', $name);
    }

    public function helperText(string|Closure $helperText): static
    {
        return $this->prop('helperText', $helperText);
    }

    public function disabled(bool|Closure $disabled = true): static
    {
        return $this->propUnlessResolved('disabled', $disabled, false);
    }

    /**
     * A user-interface indicator only in v1; the server FormRequest remains
     * the validation source of truth (ADR-0005).
     */
    public function required(bool $required = true): static
    {
        return $required ? $this->prop('required', true) : $this;
    }

    /**
     * Opts the field into live validation via Precognition on blur.
     */
    public function live(bool $live = true): static
    {
        return $live ? $this->prop('live', true) : $this;
    }

    /**
     * ADR-0029 fill: the base mapping serves the always-stored scalar
     * defaults (Select, Radio). A boolean maps to int 1/0, matching Radio's
     * boolean() sugar; any other scalar passes through; a value that does not
     * fit is ignored per the fill tolerance contract, because record state is
     * looser than an author-supplied default.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_bool($value)) {
            $this->prop('default', (int) $value);

            return;
        }

        if (is_int($value) || is_float($value) || is_string($value)) {
            $this->prop('default', $value);
        }
    }
}
