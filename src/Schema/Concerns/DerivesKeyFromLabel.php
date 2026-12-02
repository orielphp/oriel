<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Support\Str;

/** A slug of the label as the key, as v5's Tab and Step setUp() derive it. An unlabelled node keeps its authored key. */
trait DerivesKeyFromLabel
{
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
}
