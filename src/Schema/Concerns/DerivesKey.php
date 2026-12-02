<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Support\Str;

trait DerivesKey
{
    /**
     * The key, for a caller that requires one. Unset, it is derived from a literal label's slug
     * and stamped, so the node carries what the caller names it by; a Closure label derives none.
     *
     * @internal
     */
    public function deriveKey(): ?string
    {
        $label = $this->propValue('label');
        $slug = is_string($label) ? Str::slug($label) : '';

        return $this->keyValue() ?? ($slug === '' ? null : $this->key($slug)->keyValue());
    }
}
