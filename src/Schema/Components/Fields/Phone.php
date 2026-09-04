<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\Countries;

/**
 * A telephone number input with a country dial-code picker (ADR-0076).
 *
 * WHAT v5 HAS, AND WHY IT IS NOT THIS. `TextInput::tel()` is two things and
 * nothing else (`TextInput.php:199-205` at v5.7.8, `c75e0a9`): it makes
 * `getType()` return `'tel'`, and it registers one regex,
 * `/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/`, which accepts any run of
 * digits and punctuation and validates no country, no length and no
 * plausibility. Oriel can already say both halves — `inputType('tel')` is in
 * `TextInput::TYPES` and a rule is what `rules()` is for since ADR-0073 — so
 * v5 parity on phone was reached before this record started. What v5 has no
 * word for, and what the consumer actually builds, is the PICKER.
 *
 * NO LIBRARY, WHICH WAS THE CHECKPOINT. `intl-tel-input` is what the consumer vendors
 * and it fails the rule-2 interlock test rather than the weight one: it owns
 * its markup (25 `createEl()` calls, 20 `appendChild`, 306 `.iti` CSS rules and
 * four flag sprites), which is the hand-rolled lookalike ADR-0003 exists to
 * refuse, and the consumer pays that cost visibly in a 302-line stylesheet of which
 * 258 lines are the library's own sprite table copied out. `libphonenumber-js`
 * would clear the bar, and it was weighed and declined: its contribution is
 * per-country validity, and the consumer's dominant field does not use it either —
 * that family validates with its own `/^\+[0-9 ]+$/` and lets the SERVER decide
 * with `propaganistas/laravel-phone`, which is exactly where ADR-0005 and
 * ADR-0073 put validation anyway. So the picker is Oriel's, the dial codes are
 * data beside the ISO list, and validity is the FormRequest's.
 *
 * THE VALUE IS CANONICAL E.164: a `+`, then digits, and nothing else. This
 * goes PAST the consumer deliberately — the consumer emits `+<dial><national>` with
 * the reader's spaces still in it and strips them only on one of its two
 * submission paths, so the same number reaches its server in two shapes. One
 * shape is the point of a value contract.
 *
 * WHAT THE PICKER CANNOT DO, stated rather than discovered later. Eleven
 * calling codes are shared and `+1` alone covers twenty-five countries, so
 * splitting a STORED value back into a country and a national number is a
 * longest-prefix best effort (`Countries::countryForDialCode()`). It decides
 * which flag is shown and never what is submitted, and `defaultCountry()`
 * settles the tie for the country an application actually cares about.
 */
final class Phone extends Field
{
    /** @var list<string>|null */
    private ?array $countryCodes = null;

    /**
     * The country selected when the field has no value. Also the tie-breaker
     * when a stored value's dial code is shared, which is the case for every
     * `+1` number.
     */
    public function defaultCountry(string $code): static
    {
        $code = strtoupper($code);

        if (Countries::dialCode($code) === null) {
            throw new InvalidArgumentException(sprintf(
                Countries::has($code)
                    ? '"%s" has no country calling code of its own, so it cannot be a phone country.'
                    : '"%s" is not an assigned ISO 3166-1 alpha-2 country code.',
                $code,
            ));
        }

        return $this->prop('defaultCountry', $code);
    }

    /**
     * Narrow the picker to these countries. An unknown or dial-code-less code
     * is refused rather than dropped, on the `Countries::only()` reasoning: a
     * curated list that quietly loses a member cannot be checked by its author.
     *
     * @param  list<string>  $codes
     */
    public function countries(array $codes): static
    {
        if ($codes === []) {
            throw new InvalidArgumentException('A phone field needs at least one country to pick from.');
        }

        $normalized = [];

        foreach ($codes as $code) {
            $code = strtoupper($code);

            if (Countries::dialCode($code) === null) {
                throw new InvalidArgumentException(sprintf(
                    Countries::has($code)
                        ? '"%s" has no country calling code of its own, so it cannot be a phone country.'
                        : '"%s" is not an assigned ISO 3166-1 alpha-2 country code.',
                    $code,
                ));
            }

            $normalized[] = $code;
        }

        $this->countryCodes = array_values(array_unique($normalized));

        return $this;
    }

    /**
     * The initial number, canonical E.164. A value that is not E.164 is refused
     * at construction rather than at submit, because a default is authored code
     * and a wrong one would seed every empty form with a value the field's own
     * contract rejects.
     */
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
     * ADR-0029 fill, and DELIBERATELY TOLERANT where `default()` is strict.
     *
     * The asymmetry is ADR-0066's, which settled that an unparseable stored
     * value renders as it can and submits as it arrived rather than throwing.
     * The two callers are different in kind: `default()` takes AUTHORED code, so
     * a non-E.164 literal there is a bug worth refusing at construction, while
     * this takes whatever a record column or a failed submit's old input holds,
     * and refusing that turns a 422 redirect into a 500. That is not
     * hypothetical — it is what this method did until a validation test posted
     * the reader-spaced form and got an exception instead of an error bag.
     *
     * A value that is not E.164 still reaches the renderer, which shows it whole
     * rather than blank (see `OrielPhone.vue`), so a number stored before this
     * field existed stays visible and editable.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) && $value !== '') {
            $this->prop('default', $value);
        }
    }

    protected function type(): string
    {
        return 'phone';
    }

    /**
     * The picker's own list rides the node, because the client cannot derive a
     * dial code from anything it already has: `Intl` has no phone member at all
     * and `Intl.supportedValuesOf('region')` throws, so there is no browser
     * source for either half of a country-plus-dial-code row.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $codes = $this->countryCodes ?? Countries::dialableCodes();
        $labels = Countries::only($codes);

        $countries = [];

        foreach ($labels as $code => $label) {
            $countries[] = ['value' => $code, 'label' => $label, 'dial' => Countries::dialCode($code)];
        }

        return parent::resolveProps() + ['countries' => $countries];
    }
}
