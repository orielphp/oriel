<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;

/**
 * The wire value is one option's scalar; per-option descriptions ride an optional map; boolean()
 * is the Yes/No sugar.
 */
final class Radio extends Field
{
    use HasExtraInputAttributes;
    use NormalizesOptions;

    /** Always emitted once set: a scalar has no natural empty. */
    public function default(string|int|float|Closure $default): static
    {
        return $this->prop('default', $default);
    }

    /**
     * Keyed by option value.
     *
     * @param  array<array-key, mixed>|Closure  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        return $this->prop('descriptions', $descriptions);
    }

    /** Omitted at its false default. */
    public function inline(bool|Closure $inline = true): static
    {
        return $this->propUnlessResolved('inline', $inline, false);
    }

    /**
     * Options 1 and 0, as in v5, labelled from the localized chrome; pair it with a `boolean`
     * rule.
     */
    public function boolean(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null): static
    {
        return $this->withoutOptionWhitelist()->options([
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
}
