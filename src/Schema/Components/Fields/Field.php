<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Component;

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
    /**
     * The name is the essential argument and comes first, Filament-style
     * (TextInput::make('email')).
     */
    public static function make(?string $name = null): static
    {
        $field = static::instantiate();

        if ($name !== null) {
            $field->name($name);
        }

        $field->configure();

        return $field;
    }

    public function name(string $name): static
    {
        return $this->prop('name', $name);
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    public function helperText(string $helperText): static
    {
        return $this->prop('helperText', $helperText);
    }

    public function disabled(bool $disabled = true): static
    {
        return $disabled ? $this->prop('disabled', true) : $this;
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
}
