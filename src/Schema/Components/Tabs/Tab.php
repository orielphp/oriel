<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Tabs;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * One panel of a Tabs container (ADR-0032 T1), mirroring the verified Filament
 * v5 Tabs\Tab: a label, its own child schema, and its own column grid, plus the
 * icon and badge decorations.
 *
 * Identity is the ADR-0002 node key, which is exactly the role Filament's
 * Tab::setUp() gives key() (a slug of the label). It is auto-derived from the
 * label when the author sets none, because the renderer needs a stable value to
 * activate a tab by and to write into the query string (T3), and a positional
 * index would break the moment a visible() condition removed a tab.
 */
final class Tab extends Component implements DefersLoading
{
    use CanDeferLoading;
    use HasColumns;
    use HasLabel;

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

    /**
     * A lucide icon name beside the label. The curated registry that resolves
     * it lives renderer-side (ADR-0024), which warns and skips an unknown name
     * under the ADR-0002 tolerant runtime, so the name passes through here
     * exactly as IconColumn's does.
     */
    public function icon(string $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /**
     * Which side of the label the icon sits on. "before" is Filament's
     * IconPosition::Before default and is omitted per canonical form.
     */
    public function iconPosition(string $position): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException(sprintf('A tab icon position must be "before" or "after", not "%s".', $position));
        }

        return $this->propUnless('iconPosition', $position, 'before');
    }

    /**
     * Refused: the tab strip's label is the tab's only accessible name in the
     * renderer today. Tab does carry icon(), unlike Action and ActionGroup,
     * so an icon-only tab is not a missing API problem here, it is a missing
     * reader: the renderer would have to read this flag to stop announcing
     * the label and fall back to the icon, and it does not do that yet.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a tab: the tab strip\'s label is the tab\'s only accessible name today. Rendering an icon-only tab from this flag needs the renderer to read hiddenLabel, which it does not yet.');
    }

    /**
     * A count or short status beside the label. Filament accepts int and float
     * here and casts to string; the wire carries the cast value so the renderer
     * never formats numbers.
     */
    public function badge(string|int|float|Closure $badge): static
    {
        return $this->setBadge('label', $badge);
    }

    /**
     * A Filament color name for the badge. Emitted only alongside a badge, and
     * "primary" is the badge default so it is omitted.
     */
    public function badgeColor(string $color): static
    {
        return $color === 'primary' ? $this : $this->setBadge('color', $color);
    }

    /**
     * A lucide icon name inside the badge, resolved by the same renderer-side
     * registry as icon().
     */
    public function badgeIcon(string $icon): static
    {
        return $this->setBadge('icon', $icon);
    }

    /**
     * The default node key: a slug of the label, Filament's own derivation
     * (Str::slug of the transliterated label). A tab without a label has no
     * stable identity to derive, so it keeps whatever key the author set.
     * Hierarchy-internal, called by Tabs when it registers its children.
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
     * Assembles the badge object. The badge travels as one prop rather than
     * three flat ones, the same containment the action's "modal" chrome uses
     * (ADR-0018 D8), so a colour or icon can never appear without the badge it
     * decorates.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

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

    protected function columnsWireDefault(): int
    {
        return 2;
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
