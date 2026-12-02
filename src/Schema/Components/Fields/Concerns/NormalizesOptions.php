<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Concerns\CanDisableOptions;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasDescription;
use Oriel\Oriel\Support\Contracts\HasIcon;
use UnitEnum;

/**
 * The option map normaliser shared by Select, Radio, CheckboxList and ToggleButtons, with
 * disableOptionWhen(): a disabled option is drawn flagged and leaves the derived `in` whitelist.
 * SelectFilter keeps its own string cast deliberately. Call withNormalizedOptions() after
 * parent::resolveProps().
 */
trait NormalizesOptions
{
    use CanDisableOptions;
    use CanFixIndistinctState;

    /** @var class-string<UnitEnum>|null */
    private ?string $enum = null;

    /**
     * A value-to-label map, a list of `['value' => ..., 'label' => ...]` when a value's type must
     * survive (an array key would coerce it), a closure returning either, or an enum class, which
     * also calls enum() as v5 does (ADR-0156).
     *
     * @param  array<array-key, mixed>|class-string<UnitEnum>|Closure  $options
     */
    public function options(array|string|Closure $options): static
    {
        if (is_string($options)) {
            $this->enum($options);
        }

        return $this->prop('options', $options);
    }

    /**
     * The enum the options, and an unset colour, icon or description map, are read from (ADR-0156).
     *
     * @param  class-string<UnitEnum>  $enum
     */
    public function enum(string $enum): static
    {
        $this->enum = $enum;

        return $this->hasProp('options') ? $this : $this->prop('options', $enum);
    }

    /**
     * distinct() and live(), then disables every option a sibling repeater or builder item holds
     * and this one does not. As in v5 it replaces earlier disableOptionWhen() conditions. The set is
     * computed on the server on each pass, so the `in` whitelist refuses what is drawn disabled
     * (ADR-0158).
     */
    public function disableOptionsWhenSelectedInSiblingRepeaterItems(): static
    {
        $this->distinct();
        $this->live();

        return $this->disableOptionWhen(static function (Field $component, Get $get, mixed $value): bool {
            return in_array($value, self::itemValues($component->siblingItemStates($get) ?? []))
                && ! in_array($value, self::itemValues([$get((string) $component->fieldName(), isAbsolute: true)]));
        });
    }

    /**
     * A disable condition reading state counts, as a visibility condition does: its options are
     * only recomputed on a re-evaluation (ADR-0158).
     */
    #[\Override]
    public function needsReactivity(): bool
    {
        return parent::needsReactivity() || array_any($this->isOptionDisabled, static fn (bool|Closure|null $condition): bool => $condition instanceof Closure && self::readsState($condition));
    }

    /**
     * Rewrites the resolved options in the key position parent::resolveProps() produced.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withNormalizedOptions(array $props): array
    {
        if (array_key_exists('options', $props) && (is_array($props['options']) || is_string($props['options']))) {
            $props['options'] = $this->markDisabledOptions(OptionList::normalize($props['options']));
        }

        return $props;
    }

    /**
     * Fills each named map the author left unset from the enum's contract, as v5's HasColors,
     * HasIcons and HasDescriptions fall back to getEnum().
     *
     * @param  array<string, mixed>  $props
     * @param  array<string, class-string<HasColor|HasIcon|HasDescription>>  $maps
     * @return array<string, mixed>
     */
    protected function withEnumMaps(array $props, array $maps): array
    {
        foreach ($maps as $key => $contract) {
            if (! array_key_exists($key, $props) && ($map = OptionList::enumContractMap($this->enum, $contract)) !== null) {
                $props[$key] = $map;
            }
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

        $options = $this->evaluate($this->propValue('options'));

        if (! is_array($options) && ! is_string($options)) {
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
     * Options 1 and 0 labelled from the localized chrome unless named. They are not the only
     * honest values: a JSON `false` fails `in` while passing `boolean`, so the field derives
     * `boolean` instead of the whitelist.
     */
    protected function withBooleanOptions(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null): static
    {
        $this->holdsBooleanOptions = true;

        return $this->options([
            ['value' => 1, 'label' => $trueLabel === null ? $this->chrome('forms.boolean_true') : $this->evaluate($trueLabel)],
            ['value' => 0, 'label' => $falseLabel === null ? $this->chrome('forms.boolean_false') : $this->evaluate($falseLabel)],
        ]);
    }

    /** @return list<mixed> */
    protected function derivedFormatRules(): array
    {
        return $this->holdsBooleanOptions ? ['boolean'] : [];
    }
}
