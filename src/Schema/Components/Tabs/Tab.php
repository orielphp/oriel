<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Tabs;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\InheritsColumns;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * v5's Tabs\Tab: a label, its own schema and grid (one column, or the Tabs container's), an icon
 * and a badge. Its node key is derived
 * from the label when unset (v5's key() is a label slug), so it stays stable when a visible()
 * condition removes another tab.
 */
final class Tab extends Component implements DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use HasInlineLabel;
    use HasLabel;
    use InheritsColumns;

    /** @var array<string, mixed> */
    private array $badge = [];

    public static function make(?string $label = null): static
    {
        $tab = self::instantiate();

        if ($label !== null) {
            $tab->label($label);
        }

        $tab->configure();

        return $tab;
    }

    /** Resolved by the renderer's registry, which warns and skips an unknown name. */
    public function icon(string|Closure $icon): static
    {
        return $this->propUnlessResolved('icon', $icon, null);
    }

    /** "before" is the default and omitted. */
    public function iconPosition(string $position): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException(sprintf('A tab icon position must be "before" or "after", not "%s".', $position));
        }

        return $this->propUnless('iconPosition', $position, 'before');
    }

    /**
     * Refused: the label is the tab's only accessible name, and the renderer does not yet fall
     * back to the icon.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a tab: the tab strip\'s label is the tab\'s only accessible name today. Rendering an icon-only tab from this flag needs the renderer to read hiddenLabel, which it does not yet.');
    }

    /** Numbers are cast to string, as v5 does, so the renderer never formats them. */
    public function badge(string|int|float|Closure $badge): static
    {
        return $this->setBadge('label', $badge);
    }

    /** Only with a badge; "primary" is omitted. */
    public function badgeColor(string $color): static
    {
        return $color === 'primary' ? $this : $this->setBadge('color', $color);
    }

    public function badgeIcon(string $icon): static
    {
        return $this->setBadge('icon', $icon);
    }

    /**
     * A slug of the label, as v5 derives it; an unlabelled tab keeps its authored key. Called by
     * Tabs.
     */
    public function defaultKeyFromLabel(): static
    {
        if ($this->hasKey()) {
            return $this;
        }

        $label = $this->propValue('label');

        if (! is_string($label) || $label === '') {
            return $this;
        }

        $slug = Str::slug(Str::transliterate($label, strict: true));

        return $slug === '' ? $this : $this->key($slug);
    }

    /**
     * One prop rather than three, so a colour or icon never appears without its badge.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = $this->withInheritedColumns(parent::resolveProps());

        /** @var array<string, mixed> $badge */
        $badge = array_map(fn (mixed $value): mixed => $this->evaluate($value), $this->badge);

        if (! array_key_exists('label', $badge) || $badge['label'] === null || $badge['label'] === '') {
            return $props;
        }

        $badge['label'] = is_float($badge['label']) || is_int($badge['label'])
            ? (string) $badge['label']
            : $badge['label'];

        $props['badge'] = (object) $badge;

        return $props;
    }

    protected function type(): string
    {
        return 'tab';
    }

    private function setBadge(string $key, mixed $value): static
    {
        $this->badge[$key] = $value;

        return $this;
    }
}
