<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Utilities;

use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;

/**
 * v5's Get, so `visible(fn (Get $get) => $get('type') === 'company')` reads the same. A path is
 * relative by default, as in v5: inside a repeater row, `$get('kind')` means that row's `kind`. An
 * unknown path returns null, so a chain of conditions on hidden fields collapses as expected. The
 * typed readers are v5's, with its casts: a nullable read returns null for a blank value.
 */
final readonly class Get
{
    public function __construct(
        private FormState $state,
        private string $prefix = '',
    ) {}

    public function __invoke(string $path = '', bool $isAbsolute = false): mixed
    {
        return $this->state->get(StatePath::resolve($this->prefix, $path, $isAbsolute));
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?string : string)
     */
    public function string(string $key, bool $isNullable = false, bool $isAbsolute = false): ?string
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        return (string) self::scalar($state);
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?int : int)
     */
    public function integer(string $key, bool $isNullable = false, bool $isAbsolute = false): ?int
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        return (int) self::scalar($state);
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?float : float)
     */
    public function float(string $key, bool $isNullable = false, bool $isAbsolute = false): ?float
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        return (float) self::scalar($state);
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?bool : bool)
     */
    public function boolean(string $key, bool $isNullable = false, bool $isAbsolute = false): ?bool
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        return (bool) $state;
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?array<mixed, mixed> : array<mixed, mixed>)
     */
    public function array(string $key, bool $isNullable = false, bool $isAbsolute = false): ?array
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && ! is_array($state)) {
            return null;
        }

        return (array) ($state ?? []);
    }

    /**
     * @template TNullable of bool
     *
     * @param  TNullable  $isNullable
     * @return (TNullable is true ? ?CarbonInterface : CarbonInterface)
     */
    public function date(string $key, bool $isNullable = false, bool $isAbsolute = false): ?CarbonInterface
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        return Carbon::parse($state instanceof \DateTimeInterface ? $state : (string) self::scalar($state));
    }

    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enumClass
     * @return T|null
     */
    public function enum(string $key, string $enumClass, bool $isNullable = false, bool $isAbsolute = false): ?BackedEnum
    {
        $state = $this($key, $isAbsolute);

        if ($isNullable && blank($state)) {
            return null;
        }

        if ($state instanceof BackedEnum) {
            return $state;
        }

        if (! is_int($state) && ! is_string($state)) {
            return null;
        }

        // A posted value is a string; v5's loose tryFrom() reads '2' for an int backed case, which strict types refuse.
        $isIntBacked = (string) (new \ReflectionEnum($enumClass))->getBackingType() === 'int';

        if ($isIntBacked && ! is_numeric($state)) {
            return null;
        }

        return $enumClass::tryFrom($isIntBacked ? (int) $state : (string) $state);
    }

    public function filled(string $key, bool $isAbsolute = false): bool
    {
        return filled($this($key, $isAbsolute));
    }

    public function blank(string $key, bool $isAbsolute = false): bool
    {
        return blank($this($key, $isAbsolute));
    }

    /** The state as v5's casts read it: a scalar or null as is, anything else as nothing. */
    private static function scalar(mixed $state): bool|float|int|string|null
    {
        return is_scalar($state) ? $state : null;
    }
}
