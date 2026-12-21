<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Support\Arr;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\StylesStatelessText;

/**
 * Badge is its own node rather than a Text modifier, so badge() is sugar that serializes as
 * `Badge > Text`: the node in the layout is the badge, and the text is its label.
 */
final class Text extends Component
{
    use CanReceiveExtraAttributes;
    use StylesStatelessText;

    /**
     * What styles the label. Everything else a text holds (its color, grow, columnOrder) places or
     * colors the node in the layout, which is the badge when there is one.
     */
    private const array LABEL_PROPS = ['content', 'weight', 'size', 'fontFamily', 'icon', 'iconPosition', 'iconSize', 'tooltip', 'copyable', 'copyMessage'];

    private bool|Closure $badge = false;

    #[\Override]
    public static function make(?string $content = null): static
    {
        $text = self::instantiate();

        if ($content !== null) {
            $text->content($content);
        }

        $text->configure();

        return $text;
    }

    public function content(string|Closure $content): static
    {
        return $this->prop('content', $content);
    }

    /**
     * Draws the text as a badge. color() then colors the badge, which is `primary` unless set, and
     * icon() sits inside it; neither reaches the label. v5's text defaults to gray where this
     * defaults to primary, as Badge and TextColumn::badge() do.
     */
    public function badge(bool|Closure $condition = true): static
    {
        $this->badge = $condition;

        return $this;
    }

    #[\Override]
    protected function type(): string
    {
        return $this->isBadge() ? 'badge' : 'text';
    }

    /**
     * A badge's label is a child text node, so the children are rebuilt from the resolved props
     * each time this serializes, and a flag that resolves differently next time leaves none behind.
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (! $this->isBadge()) {
            $this->schema([]);

            return $props;
        }

        // The badge's own default, as Badge omits it; only plain text draws an explicit primary.
        if (($props['color'] ?? null) === 'primary') {
            unset($props['color']);
        }

        $label = Arr::only($props, self::LABEL_PROPS);
        $text = self::instantiate();

        foreach ($label as $name => $value) {
            $text->prop($name, $value);
        }

        $this->schema($label === [] ? [] : [$text]);

        return array_diff_key($props, $label);
    }

    private function isBadge(): bool
    {
        return (bool) $this->evaluate($this->badge);
    }
}
