<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;

/**
 * Truncates a displayed value by characters or by words, shared by TextColumn and TextEntry.
 *
 * Both truncate in the renderer, not at serialization, so the full value stays on the wire for the
 * tooltip and sorting stays on the underlying value. v5 truncates server side with Str::limit()
 * and Str::words() and can do neither.
 *
 * v5 applies the character limit and then the word limit to the truncated string, which makes the
 * pair order-dependent; Oriel refuses the pair at construction.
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

    /** Truncates the displayed value to a word count with an ellipsis, v5's words(). */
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
     * One truncation per value: v5 silently composes both in a fixed order, and Oriel refuses
     * rather than pick an order the author did not write.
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
