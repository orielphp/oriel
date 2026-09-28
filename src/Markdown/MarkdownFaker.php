<?php

declare(strict_types=1);

namespace Oriel\Oriel\Markdown;

use Faker\Generator;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use Oriel\Oriel\ContentFaker;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;

/**
 * v5's `MarkdownFaker`, ported whole: every concept it generates (heading, paragraph marks, lists,
 * blockquote, code block, horizontal rule, hard break, table, image) is plain CommonMark or GitHub-
 * flavoured Markdown, which `MarkdownRenderer` already supports, so nothing here is refused.
 *
 * `$field` is accepted for the same reason `RichContentFaker` reads one: API symmetry with
 * `FakerProvider::orielMarkdown()`. Oriel's markdown editor has no faker-relevant configuration of
 * its own today (no merge tags, no link protocol allow-list), so no generator method reads it yet.
 *
 * `toRenderedHtml()` is new against v5, which never renders its own Markdown: it exists so hostile
 * mode (Oriel's own addition, D1) can prove the belt strips what it generates.
 */
final class MarkdownFaker extends ContentFaker
{
    use Macroable;

    /**
     * @var array<int, array{type: string, markdown: string}>
     */
    private array $content = [];

    private ?MarkdownRenderer $renderer = null;

    public function __construct(
        Generator $faker,
        private ?MarkdownEditor $field = null,
    ) {
        parent::__construct($faker);
    }

    public static function make(Generator $faker, ?MarkdownEditor $field = null): static
    {
        return app(self::class, ['faker' => $faker, 'field' => $field]);
    }

    public function field(?MarkdownEditor $field): static
    {
        $this->field = $field;

        return $this;
    }

    public function getField(): ?MarkdownEditor
    {
        return $this->field;
    }

    protected function addArticleIntroduction(): void
    {
        $this->paragraphs();
    }

    protected function addArticleHeading(int $level): void
    {
        $this->heading($level);
    }

    protected function addArticleParagraphs(int $count, bool $links, bool $bold, bool $italic): void
    {
        $this->paragraphs($count, $links, $bold, $italic);
    }

    public function heading(int $level = 2): static
    {
        if ($level < 1 || $level > 6) {
            throw new InvalidArgumentException('Heading level must be between 1 and 6.');
        }

        $this->content[] = [
            'type' => 'heading',
            'markdown' => str_repeat('#', $level).' '.$this->makeHeadingText(),
        ];

        return $this;
    }

    public function paragraphs(
        int $count = 1,
        bool $links = false,
        bool $bold = false,
        bool $italic = false,
        bool $strike = false,
        bool $code = false,
    ): static {
        if ($count < 0) {
            throw new InvalidArgumentException('Paragraph count must be at least 0.');
        }

        for ($paragraph = 0; $paragraph < $count; $paragraph++) {
            $markdown = $this->makeParagraphText();

            foreach ([
                '**' => $bold,
                '*' => $italic,
                '~~' => $strike,
                '`' => $code,
            ] as $delimiter => $isEnabled) {
                if ($isEnabled) {
                    $fragment = $this->words(1, 4);
                    $markdown .= " {$delimiter}{$fragment}{$delimiter}";
                }
            }

            if ($links) {
                $label = $this->words(2, 5);
                $markdown .= " [{$label}]({$this->makeLinkUrl()})";
            }

            $this->content[] = [
                'type' => 'paragraph',
                'markdown' => $markdown.'.',
            ];
        }

        return $this;
    }

    public function bulletList(int $items = 3): static
    {
        return $this->list('-', $items);
    }

    public function orderedList(int $items = 3): static
    {
        return $this->list('1.', $items);
    }

    private function list(string $marker, int $items): static
    {
        if ($items < 1) {
            throw new InvalidArgumentException('List item count must be at least 1.');
        }

        $lines = [];

        for ($item = 0; $item < $items; $item++) {
            $lines[] = "{$marker} {$this->makeParagraphText(sentence: true)}.";
        }

        $this->content[] = [
            'type' => 'list',
            'markdown' => implode("\n", $lines),
        ];

        return $this;
    }

    public function blockquote(int $paragraphs = 1): static
    {
        if ($paragraphs < 1) {
            throw new InvalidArgumentException('Blockquote paragraph count must be at least 1.');
        }

        $content = [];

        for ($paragraph = 0; $paragraph < $paragraphs; $paragraph++) {
            $content[] = '> '.$this->makeParagraphText().'.';
        }

        $this->content[] = [
            'type' => 'blockquote',
            'markdown' => implode("\n>\n", $content),
        ];

        return $this;
    }

    public function codeBlock(?string $language = null, ?string $code = null): static
    {
        $code ??= $this->faker->text(120);
        $fenceCharacter = str_contains($language ?? '', '`') ? '~' : '`';
        preg_match_all('/'.preg_quote($fenceCharacter, '/').'+/', $code, $fenceMatches);
        $fenceLength = max(3, 1 + max([0, ...array_map('strlen', $fenceMatches[0])]));
        $fence = str_repeat($fenceCharacter, $fenceLength);
        $info = filled($language) ? " {$language}" : '';

        $this->content[] = [
            'type' => 'codeBlock',
            'markdown' => "{$fence}{$info}\n{$code}\n{$fence}",
        ];

        return $this;
    }

    public function horizontalRule(): static
    {
        $this->content[] = [
            'type' => 'horizontalRule',
            'markdown' => '---',
        ];

        return $this;
    }

    public function hardBreak(): static
    {
        $paragraphIndexes = array_keys(array_filter(
            $this->content,
            static fn (array $block): bool => $block['type'] === 'paragraph',
        ));

        if ($paragraphIndexes === []) {
            $this->paragraphs();
            $paragraphIndexes = [count($this->content) - 1];
        }

        $paragraphIndex = $paragraphIndexes[$this->faker->numberBetween(0, count($paragraphIndexes) - 1)];
        $this->content[$paragraphIndex]['markdown'] .= "  \n{$this->makeParagraphText(sentence: true)}.";

        return $this;
    }

    public function table(int $columns = 3, int $rows = 2): static
    {
        if ($columns < 1 || $rows < 1) {
            throw new InvalidArgumentException('Table column and row counts must be at least 1.');
        }

        $lines = [];
        $headers = [];

        for ($column = 0; $column < $columns; $column++) {
            $headers[] = $this->makeHeadingText();
        }

        $lines[] = '| '.implode(' | ', $headers).' |';
        $lines[] = '| '.implode(' | ', array_fill(0, $columns, '---')).' |';

        for ($row = 1; $row < $rows; $row++) {
            $cells = [];

            for ($column = 0; $column < $columns; $column++) {
                $cells[] = $this->words(1, 3);
            }

            $lines[] = '| '.implode(' | ', $cells).' |';
        }

        $this->content[] = [
            'type' => 'table',
            'markdown' => implode("\n", $lines),
        ];

        return $this;
    }

    public function image(?string $url = null, int $width = 1280, int $height = 720, ?string $alt = null): static
    {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException('Image width and height must be at least 1.');
        }

        $alt = preg_replace_callback(
            '/[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/',
            static fn (array $matches): string => '\\'.$matches[0],
            $alt ?? $this->faker->sentence(),
        );
        $url ??= $this->makeImageUrl($width, $height);
        $url = str_replace(['\\', '<', '>', '&'], ['\\\\', '\\<', '\\>', '&amp;'], $url);

        $this->content[] = [
            'type' => 'image',
            'markdown' => "![{$alt}](<{$url}>)",
        ];

        return $this;
    }

    public function renderUsing(MarkdownRenderer $renderer): static
    {
        $this->renderer = $renderer;

        return $this;
    }

    /** The stored markdown, verbatim, hostile catalogue included. */
    public function toString(): string
    {
        $markdown = implode("\n\n", array_column($this->content, 'markdown'));

        if (! $this->hostile) {
            return $markdown;
        }

        return $markdown === '' ? $this->hostileCatalogue() : $markdown."\n\n".$this->hostileCatalogue();
    }

    /** The display door: `MarkdownRenderer`, parser escaping and the sanitizer belt both included. */
    public function toRenderedHtml(): string
    {
        return ($this->renderer ?? new MarkdownRenderer)->render($this->toString());
    }

    /**
     * Markdown's own hostile shapes: a raw HTML block, raw inline HTML, and a `javascript:` link and
     * image target, the equivalents the ADR-0057 sibling renderer strips.
     */
    private function hostileCatalogue(): string
    {
        return implode("\n\n", [
            '<script>alert(1)</script>',
            'A paragraph with <img src="x" onerror="alert(1)"> inline raw HTML.',
            '[hostile link](javascript:alert(1))',
            '![hostile image](javascript:alert(1))',
        ]);
    }
}
