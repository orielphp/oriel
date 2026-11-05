<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * v5's scope enforcement for a relationship field: every submitted key must be one its query
 * returns, so a forged or out-of-scope key fails as `in` does. A list field's value is checked
 * whole, in chunks bounded by the database's parameter limit; a single field's may not be a
 * list.
 */
final readonly class InQuery implements ValidationRule
{
    private const int CHUNK = 500;

    /**
     * @param  Closure(): Builder<covariant Model>  $query
     */
    public function __construct(
        private Closure $query,
        private string $column,
        private bool $many = false,
    ) {}

    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || ($this->many && $value === [])) {
            return;
        }

        if (is_array($value) !== $this->many) {
            $fail('validation.in')->translate();

            return;
        }

        $keys = [];

        foreach (is_array($value) ? $value : [$value] as $key) {
            if (! is_string($key) && ! is_int($key)) {
                $fail('validation.in')->translate();

                return;
            }

            $keys[(string) $key] = true;
        }

        $keys = array_keys($keys);
        $found = [];

        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            foreach (($this->query)()->whereIn($this->column, $chunk)->pluck($this->column) as $key) {
                $found[(string) (is_scalar($key) ? $key : '')] = true;
            }
        }

        foreach ($keys as $key) {
            if (! isset($found[(string) $key])) {
                $fail('validation.in')->translate();

                return;
            }
        }
    }
}
