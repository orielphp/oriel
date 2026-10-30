<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Faker\Generator;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The article skeleton and the text/image/link helpers both concrete fakers share.
 *
 * `hostile()` mixes the belts' whole catalogue into the next generated value. Well-formed content
 * never reaches a sanitizer belt, so a test built on it cannot prove the belts work; the
 * catalogue is drawn from the same Faker generator every well-formed call uses, so output stays
 * seeded and reproducible.
 */
abstract class ContentFaker
{
    protected bool $hostile = false;

    public function __construct(
        protected Generator $faker,
    ) {}

    public static function make(Generator $faker): static
    {
        return app(static::class, ['faker' => $faker]);
    }

    /** Opts into the hostile catalogue documented on the concrete class. */
    public function hostile(bool $hostile = true): static
    {
        $this->hostile = $hostile;

        return $this;
    }

    public function article(int $depth = 1): static
    {
        if ($depth < 1 || $depth > 5) {
            throw new InvalidArgumentException('Article depth must be between 1 and 5.');
        }

        $this->addArticleIntroduction();
        $this->addArticleSections(level: 2, depth: $depth, isRoot: true);

        return $this;
    }

    abstract protected function addArticleIntroduction(): void;

    protected function addArticleSections(int $level, int $depth, bool $isRoot = false): void
    {
        $sectionCount = $this->faker->numberBetween($isRoot ? 2 : 1, $isRoot ? 4 : 2);

        for ($section = 0; $section < $sectionCount; $section++) {
            $this->addArticleHeading($level);
            $this->addArticleParagraphs(
                count: $this->faker->numberBetween(1, 3),
                links: $this->faker->boolean(30),
                bold: $this->faker->boolean(40),
                italic: $this->faker->boolean(20),
            );

            if ($depth > 1) {
                $this->addArticleSections(level: $level + 1, depth: $depth - 1);
            }
        }
    }

    abstract protected function addArticleHeading(int $level): void;

    abstract protected function addArticleParagraphs(int $count, bool $links, bool $bold, bool $italic): void;

    protected function makeHeadingText(): string
    {
        return Str::title($this->words(3, 8));
    }

    /**
     * A run of random words as one string, built one at a time rather than through Faker's
     * `words(..., true)`, whose stub types the whole call `array|string` regardless of the literal
     * passed and so cannot be cast to `string` without lying to the type checker.
     */
    protected function words(int $min, int $max): string
    {
        $words = [];

        for ($remaining = $this->faker->numberBetween($min, $max); $remaining > 0; $remaining--) {
            $words[] = $this->faker->word();
        }

        return implode(' ', $words);
    }

    protected function makeParagraphText(bool $sentence = false): string
    {
        return rtrim($sentence ? $this->faker->sentence() : $this->faker->paragraph(), '.');
    }

    protected function makeImageUrl(int $width, int $height): string
    {
        return "https://picsum.photos/seed/{$this->faker->uuid()}/{$width}/{$height}";
    }

    protected function makeLinkUrl(): string
    {
        return $this->faker->url();
    }
}
