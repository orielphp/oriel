<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;

/**
 * Truncating a displayed value by characters or by words (ADR-0024 D4 for
 * limit(), widened by ADR-0049), shared by TextColumn and TextEntry.
 *
 * BOTH truncate in the RENDERER, not at serialization. That is the ADR-0024 D4
 * decision extended rather than revisited: keeping the full value on the wire
 * preserves it for the tooltip and keeps sorting on the underlying value honest.
 * Filament v5 truncates server side with Str::limit()/Str::words() and therefore
 * cannot do either; the divergence is recorded, and words() inherits it so the
 * two truncations cannot disagree about where they happen.
 *
 * v5 applies the character limit first and then the word limit to the already
 * truncated string, which makes the pair order-dependent and the second one
 * mostly meaningless. Oriel refuses the pair at construction instead.
 */
trait TruncatesDisplayText
{
    protected int|Closure|null $limit = null;

    protected int|Closure|null $words = null;

    /** Truncates the displayed value to a character count with an ellipsis. */
    public function limit(int|Closure $length): static
    {
        $this->limit = $length;

        $this->guardSingleTruncation();

        return $this;
    }

    /**
     * Truncates the displayed value to a word count with an ellipsis, matching
     * Filament v5's words().
     */
    public function words(int|Closure $count): static
    {
        $this->words = $count;

        $this->guardSingleTruncation();

        return $this;
    }

    /**
     * The truncation wire keys in canonical form, each omitted when unset or
     * non-positive.
     *
     * @return array<string, mixed>
     */
    protected function truncationProps(): array
    {
        $props = [];

        $limit = $this->limit === null ? null : $this->evaluate($this->limit);

        if (is_int($limit) && $limit > 0) {
            $props['limit'] = $limit;
        }

        $words = $this->words === null ? null : $this->evaluate($this->words);

        if (is_int($words) && $words > 0) {
            $props['words'] = $words;
        }

        return $props;
    }

    /**
     * One truncation per value. v5 accepts both and silently composes them in a
     * fixed order; Oriel refuses rather than picking an order the author did not
     * write (ADR-0049 D7).
     */
    private function guardSingleTruncation(): void
    {
        if ($this->limit !== null && $this->words !== null) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" sets both limit() and words(); it truncates by characters or by words, not both.',
                $this->selfInjectionName(),
                $this->stateKey(),
            ));
        }
    }
}
