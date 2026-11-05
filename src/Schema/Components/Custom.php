<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\CustomComponent;

/**
 * A node of an application's own type without a class:
 * `Custom::make('acme:stat-card')->prop('label', 'Revenue')` serialises as `{"type":
 * "acme:stat-card", "props": {"label": "Revenue"}}`.
 */
final class Custom extends CustomComponent
{
    private string $wireType = '';

    /**
     * Nullable because PHP refuses a child that adds a required make() parameter; guardType()
     * refuses a missing one.
     */
    #[\Override]
    public static function make(?string $type = null): static
    {
        $custom = self::instantiate();
        $custom->wireType = self::guardType($type);
        $custom->configure();

        return $custom;
    }

    /** Public, unlike Component::prop(): a holder has no typed setters, so this is its API. */
    #[\Override]
    public function prop(string $name, mixed $value): static
    {
        return parent::prop($name, $value);
    }

    #[\Override]
    protected function nodeType(): string
    {
        return $this->wireType;
    }
}
