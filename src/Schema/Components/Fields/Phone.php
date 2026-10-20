<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\Countries;

/**
 * A telephone input with a dial-code picker; v5 has only `TextInput::tel()` (an input type and a
 * loose regex, both expressible here already). No library: intl-tel-input owns its markup, and
 * libphonenumber-js's per-country validity belongs in the FormRequest. The value is canonical
 * E.164 (`+` then digits). Several countries share a calling code (`+1` covers twenty-five), so
 * splitting a stored value back into a country is a best-effort longest-prefix match that only
 * picks the flag; defaultCountry() breaks the tie.
 */
final class Phone extends Field
{
    /** @var list<string>|Closure|null */
    private array|Closure|null $countryCodes = null;

    /** Also the tie-breaker for a shared dial code such as `+1`. A closure is checked when it resolves. */
    public function defaultCountry(string|Closure $code): static
    {
        return $this->prop('defaultCountry', $code instanceof Closure ? $code : self::dialableCode($code));
    }

    /**
     * An unknown code, or one without a dial code, is refused rather than dropped.
     *
     * @param  list<string>|Closure  $codes
     */
    public function countries(array|Closure $codes): static
    {
        $this->countryCodes = $codes instanceof Closure ? $codes : self::dialableCodes($codes);

        return $this;
    }

    private static function dialableCode(mixed $code): string
    {
        $code = is_string($code) ? strtoupper($code) : $code;

        if (! is_string($code) || Countries::dialCode($code) === null) {
            throw new InvalidArgumentException(sprintf(
                is_string($code) && Countries::has($code)
                    ? '"%s" has no country calling code of its own, so it cannot be a phone country.'
                    : '"%s" is not an assigned ISO 3166-1 alpha-2 country code.',
                is_string($code) ? $code : get_debug_type($code),
            ));
        }

        return $code;
    }

    /** @return list<string> */
    private static function dialableCodes(mixed $codes): array
    {
        if (! is_array($codes) || $codes === []) {
            throw new InvalidArgumentException('A phone field needs at least one country to pick from.');
        }

        return array_values(array_unique(array_map(self::dialableCode(...), $codes)));
    }

    /** Canonical E.164; anything else is refused at construction, since a default is authored code. */
    public function default(string|Closure $default): static
    {
        if (is_string($default) && $default !== '' && preg_match('/^\+[0-9]+$/', $default) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'A phone default must be canonical E.164 — a "+" followed by digits only — got "%s".',
                $default,
            ));
        }

        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * Fill is tolerant where default() is strict: a record column or a failed submit's old input
     * may hold any shape, and refusing it would turn a 422 into a 500. A non-E.164 value renders
     * whole in the renderer.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) && $value !== '') {
            $this->prop('default', $value);
        }
    }

    /**
     * The renderer writes `+`, the dial code and the digits the reader typed, or nothing.
     *
     * @return list<mixed>
     */
    protected function derivedFormatRules(): array
    {
        return ['regex:/^\+[0-9]+$/'];
    }

    protected function type(): string
    {
        return 'phone';
    }

    /**
     * The country list rides the node: the browser's Intl has no dial-code data.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $codes = $this->countryCodes instanceof Closure
            ? self::dialableCodes($this->evaluate($this->countryCodes, $this->evaluationBag()))
            : $this->countryCodes ?? Countries::dialableCodes();
        $labels = Countries::only($codes);

        $countries = [];

        foreach ($labels as $code => $label) {
            $countries[] = ['value' => $code, 'label' => $label, 'dial' => Countries::dialCode($code)];
        }

        $props = parent::resolveProps();

        if (array_key_exists('defaultCountry', $props)) {
            $props['defaultCountry'] = self::dialableCode($props['defaultCountry']);

            if (! in_array($props['defaultCountry'], $codes, true)) {
                throw new InvalidArgumentException(sprintf('The default country "%s" is not one of the countries() the picker offers.', $props['defaultCountry']));
            }
        }

        return $props + ['countries' => $countries];
    }
}
