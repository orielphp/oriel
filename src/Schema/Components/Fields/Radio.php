<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * A single-choice radio group (ADR-0027 D5). The wire value is a scalar
 * matching one option's value (ADR-0006 value typing). Options serialize
 * through the shared normaliser, per-option descriptions ride an optional map,
 * and boolean() is the two-option Yes/No sugar.
 */
final class Radio extends Field
{
    use NormalizesOptions;

    /**
     * The initial selection, matching one option's value. Always emitted once
     * set, following Select: a scalar has no natural empty to minimise against.
     */
    public function default(string|int|float|Closure $default): static
    {
        return $this->prop('default', $default);
    }

    /**
     * Per-option helper text, an associative map keyed by option value
     * (['pro' => 'For power users']), matching Filament's descriptions().
     *
     * @param  array<array-key, mixed>|Closure  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        return $this->prop('descriptions', $descriptions);
    }

    /**
     * Lays the options out horizontally rather than stacked. Omitted at its
     * false default per ADR-0002 canonical form.
     */
    public function inline(bool|Closure $inline = true): static
    {
        return $this->propUnlessResolved('inline', $inline, false);
    }

    /**
     * The two-option Yes/No sugar (Filament's boolean()). It populates the
     * options with the integer pair 1 and 0, matching Filament and keeping the
     * value within the renderer radio group's accepted scalar types, with
     * labels defaulting to the localized chrome. Pair with a boolean validation
     * rule in the FormRequest, which accepts 1 and 0.
     */
    public function boolean(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null): static
    {
        return $this->options([
            ['value' => 1, 'label' => $trueLabel === null ? $this->chrome('forms.boolean_true') : $this->evaluate($trueLabel)],
            ['value' => 0, 'label' => $falseLabel === null ? $this->chrome('forms.boolean_false') : $this->evaluate($falseLabel)],
        ]);
    }

    protected function type(): string
    {
        return 'radio';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return $this->withNormalizedOptions(parent::resolveProps());
    }

    /**
     * The declared option values, for v5's implicit `in` rule (ADR-0073): a value
     * must be one the author declared, or the rule fails, so a permissive
     * FormRequest cannot be talked into a value the reader was never offered. A
     * Closure option list resolves through the ordinary bag; a field whose options
     * arrive asynchronously has none to whitelist and derives no rule.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        $options = $this->evaluate($this->propValue('options'), $this->evaluationBag());

        if (! is_array($options)) {
            return null;
        }

        return array_map(
            static fn (array $option): mixed => $option['value'],
            OptionList::normalize($options),
        );
    }
}
