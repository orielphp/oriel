<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\ModalTableSelect\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * v5's scope enforcement for a picker: the submitted key must be one its query offers, so a
 * forged or out-of-scope key fails as `in` does.
 */
final readonly class InQuery implements ValidationRule
{
    /**
     * @param  Closure(): Builder<covariant Model>  $query
     */
    public function __construct(
        private Closure $query,
        private string $column,
    ) {}

    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ((is_string($value) || is_int($value)) && ($this->query)()->where($this->column, $value)->exists()) {
            return;
        }

        $fail('validation.in')->translate();
    }
}
