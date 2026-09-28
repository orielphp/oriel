<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Faker\Provider\Base;
use Oriel\Oriel\Markdown\MarkdownFaker;
use Oriel\Oriel\RichContent\RichContentFaker;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

/**
 * v5's `FakerProvider`, brand-swapped: `filamentRichContent()`/`filamentMarkdown()` become
 * `orielRichContent()`/`orielMarkdown()`. Registered on the Faker generator by
 * `OrielServiceProvider`, the same idempotent, `afterResolving`-guarded way v5 registers its own.
 */
final class FakerProvider extends Base
{
    public function orielRichContent(?RichEditor $field = null): RichContentFaker
    {
        return RichContentFaker::make($this->generator, $field);
    }

    public function orielMarkdown(?MarkdownEditor $field = null): MarkdownFaker
    {
        return MarkdownFaker::make($this->generator, $field);
    }
}
