<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use LogicException;
use Oriel\Oriel\Schema\Concerns\CanDisableOptions;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * The option map normaliser shared by Select, Radio, CheckboxList and ToggleButtons, with v5's
 * disableOptionWhen(): a disabled option is drawn flagged and leaves the derived `in` whitelist.
 * SelectFilter keeps its own string cast deliberately. Call withNormalizedOptions() after
 * parent::resolveProps().
 */
trait NormalizesOptions
{
    use CanDisableOptions;

    /**
     * A value-to-label map, a list of `['value' => ..., 'label' => ...]` when a value's type must
     * survive (an array key would coerce it), or a closure returning either.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Rewrites the resolved options in the key position parent::resolveProps() produced.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withNormalizedOptions(array $props): array
    {
        if (array_key_exists('options', $props) && is_array($props['options'])) {
            $props['options'] = $this->markDisabledOptions(OptionList::normalize($props['options']));
        }

        return $props;
    }

    private bool $holdsBooleanOptions = false;

    /**
     * For v5's implicit `in` rule, so a permissive FormRequest cannot accept a value the reader
     * was never offered. Select derives nothing for an open option set.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        // boolean()'s `boolean` alone cannot refuse one of its two values.
        if ($this->holdsBooleanOptions && ! $this->hasDisabledOptions()) {
            return null;
        }

        $options = $this->evaluate($this->propValue('options'), $this->evaluationBag());

        if (! is_array($options)) {
            return null;
        }

        return array_values(array_map(
            static fn (array $option): mixed => $option['value'],
            array_filter($this->markDisabledOptions(OptionList::normalize($options)), static fn (array $option): bool => ! isset($option['disabled'])),
        ));
    }

    /**
     * An open option set derives no whitelist to subtract a disabled option from, so the control
     * would grey out a value the server still accepts.
     */
    protected function refuseDisabledOptionsOnOpenSet(bool $open): void
    {
        if ($open && $this->hasDisabledOptions()) {
            throw new LogicException(sprintf(
                "%s::make('%s') declares disableOptionWhen() over options the server does not list (a relationship, an options endpoint or a search closure), so a disabled option would be greyed out and still accepted. Use options(), or refuse the value in your form request.",
                class_basename(static::class),
                $this->fieldName() ?? '',
            ));
        }
    }

    /**
     * boolean()'s 1 and 0 are not the only honest values: a JSON `false` fails `in` while passing
     * `boolean`. So the field derives `boolean` instead of the whitelist.
     */
    protected function withBooleanOptions(): static
    {
        $this->holdsBooleanOptions = true;

        return $this;
    }

    /** @return list<mixed> */
    protected function derivedFormatRules(): array
    {
        return $this->holdsBooleanOptions ? ['boolean'] : [];
    }
}
