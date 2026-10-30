<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Faker\Provider\Base;
use Oriel\Oriel\Markdown\MarkdownFaker;
use Oriel\Oriel\RichContent\RichContentFaker;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

/**
 * Adds `orielRichContent()` and `orielMarkdown()` to the Faker generator. Registered by
 * `OrielServiceProvider`, idempotently and `afterResolving`-guarded.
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
