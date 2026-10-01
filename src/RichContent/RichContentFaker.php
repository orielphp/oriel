<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Faker\Generator;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\ContentFaker;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

/**
 * v5's `RichContentFaker`, ported onto ADR-0057's HTML-string state rather than a TipTap document:
 * Oriel's rich editor has no server-side document model, so this faker writes the HTML string the
 * editor itself would emit directly, in the shape read off `OrielRichEditor.vue`'s extensions
 * (StarterKit at heading levels 1-6, subscript, superscript, highlight, small, the class-based
 * text-align, the colour span, the lead, grid and details blocks, the `data-id` image, the table
 * kit, and the merge-tag span), rather than building a node tree and converting it.
 *
 * `toHtml()` is the unsanitized stored value (v5's contract: verbatim, matching ADR-0057 D2).
 * `toRenderedHtml()` is the display door, `RichContentRenderer`, both belts included, and
 * `toText()` is its plain-text reading of the same value.
 *
 * Refused, because Oriel has no such concept (ADR-0128): `mention()`/`mentions()`, `customBlock()`,
 * the raw `block()`/`inline()` node escape hatches (there is no node tree to splice one into), and
 * JSON mode (`toArray()`/`toValue()`, ADR-0057 D2).
 */
final class RichContentFaker extends ContentFaker
{
    use Macroable;

    /**
     * @var array<int, array{tag: string, html: string}>
     */
    private array $content = [];

    private ?RichContentRenderer $renderer = null;

    public function __construct(
        Generator $faker,
        private ?RichEditor $field = null,
    ) {
        parent::__construct($faker);
    }

    public static function make(Generator $faker, ?RichEditor $field = null): static
    {
        return app(self::class, ['faker' => $faker, 'field' => $field]);
    }

    /** v5's `attribute()`, renamed to what Oriel reads: the field, not a model attribute. */
    public function field(?RichEditor $field): static
    {
        $this->field = $field;
        $this->renderer = null;

        return $this;
    }

    public function getField(): ?RichEditor
    {
        return $this->field;
    }

    protected function addArticleIntroduction(): void
    {
        $this->lead();
    }

    protected function addArticleHeading(int $level): void
    {
        $this->heading($level);
    }

    protected function addArticleParagraphs(int $count, bool $links, bool $bold, bool $italic): void
    {
        $this->paragraphs($count, $links, $bold, $italic);
    }

    /** Levels 1-6, the range the editor's StarterKit is configured for. */
    public function heading(int $level = 2): static
    {
        if ($level < 1 || $level > 6) {
            throw new InvalidArgumentException('Heading level must be between 1 and 6, the levels the rich editor is configured for.');
        }

        $text = e($this->makeHeadingText());
        $this->content[] = ['tag' => "h{$level}", 'html' => "<h{$level}>{$text}</h{$level}>"];

        return $this;
    }

    public function paragraphs(
        int $count = 1,
        bool $links = false,
        bool $bold = false,
        bool $italic = false,
        bool $underline = false,
        bool $strike = false,
        bool $subscript = false,
        bool $superscript = false,
        bool $code = false,
        bool $small = false,
        bool $highlight = false,
    ): static {
        if ($count < 0) {
            throw new InvalidArgumentException('Paragraph count must be at least 0.');
        }

        for ($paragraph = 0; $paragraph < $count; $paragraph++) {
            $this->content[] = ['tag' => 'p', 'html' => $this->makeParagraphHtml($links, $bold, $italic, $underline, $strike, $subscript, $superscript, $code, $small, $highlight)];
        }

        return $this;
    }

    public function bulletList(int $items = 3): static
    {
        return $this->list('ul', $items);
    }

    public function orderedList(int $items = 3): static
    {
        return $this->list('ol', $items);
    }

    private function list(string $tag, int $items): static
    {
        if ($items < 1) {
            throw new InvalidArgumentException('List item count must be at least 1.');
        }

        $itemsHtml = '';

        for ($item = 0; $item < $items; $item++) {
            $itemsHtml .= '<li><p>'.e($this->makeParagraphText(sentence: true)).'.</p></li>';
        }

        $this->content[] = ['tag' => $tag, 'html' => "<{$tag}>{$itemsHtml}</{$tag}>"];

        return $this;
    }

    public function blockquote(int $paragraphs = 1): static
    {
        if ($paragraphs < 1) {
            throw new InvalidArgumentException('Blockquote paragraph count must be at least 1.');
        }

        $inner = '';

        for ($paragraph = 0; $paragraph < $paragraphs; $paragraph++) {
            $inner .= '<p>'.e($this->makeParagraphText()).'.</p>';
        }

        $this->content[] = ['tag' => 'blockquote', 'html' => "<blockquote>{$inner}</blockquote>"];

        return $this;
    }

    public function codeBlock(?string $language = null, ?string $code = null): static
    {
        $code ??= $this->faker->text(120);
        $class = $language === null ? '' : ' class="language-'.e($language).'"';

        $this->content[] = ['tag' => 'pre', 'html' => "<pre><code{$class}>".e($code).'</code></pre>'];

        return $this;
    }

    public function horizontalRule(): static
    {
        $this->content[] = ['tag' => 'hr', 'html' => '<hr>'];

        return $this;
    }

    public function hardBreak(): static
    {
        $this->insertIntoLastParagraph('<br>');

        return $this;
    }

    /** The whole first row is `<th>`, as v5's own `table()` builds it, never only its first column. */
    public function table(int $columns = 3, int $rows = 2): static
    {
        if ($columns < 1 || $rows < 1) {
            throw new InvalidArgumentException('Table column and row counts must be at least 1.');
        }

        $rowsHtml = '';

        for ($row = 0; $row < $rows; $row++) {
            $cellTag = $row === 0 ? 'th' : 'td';
            $cellsHtml = '';

            for ($column = 0; $column < $columns; $column++) {
                $text = $row === 0
                    ? e(Str::title($this->faker->word()))
                    : e($this->words(1, 3));

                $cellsHtml .= "<{$cellTag}><p>{$text}</p></{$cellTag}>";
            }

            $rowsHtml .= "<tr>{$cellsHtml}</tr>";
        }

        $this->content[] = ['tag' => 'table', 'html' => "<table><tbody>{$rowsHtml}</tbody></table>"];

        return $this;
    }

    /**
     * `$width` and `$height` size the placeholder the URL serves. No `width` or `height` attribute
     * is written unless `$displayWidth` or `$displayHeight` is given, which is what a resized image
     * carries: `setImage()` writes only `src`, `alt` and `data-id`, and a resize adds the sizes.
     */
    public function image(?string $url = null, ?string $alt = null, int $width = 1280, int $height = 720, ?int $displayWidth = null, ?int $displayHeight = null): static
    {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException('Image width and height must be at least 1.');
        }

        if (($displayWidth !== null && $displayWidth < 1) || ($displayHeight !== null && $displayHeight < 1)) {
            throw new InvalidArgumentException('Image display width and height must be at least 1.');
        }

        $url ??= $this->makeImageUrl($width, $height);
        $alt ??= $this->faker->sentence();
        $size = ($displayWidth === null ? '' : sprintf(' width="%d"', $displayWidth)).($displayHeight === null ? '' : sprintf(' height="%d"', $displayHeight));

        $this->content[] = ['tag' => 'p', 'html' => sprintf('<p><img src="%s" alt="%s"%s></p>', e($url), e($alt), $size)];

        return $this;
    }

    /**
     * v5's `fileAttachment()`, honest under ADR-0110: the id is `FileAttachmentId::encode()`, the
     * same call `saveUploadedFileAttachment()` makes, so it decodes and re-signs like a real
     * upload's rather than being an arbitrary string no render pass could ever resolve.
     */
    public function fileAttachment(string $disk, string $path, string $visibility = 'public', ?string $url = null, ?string $alt = null): static
    {
        $id = FileAttachmentId::encode($disk, $path, $visibility);
        $url ??= $this->makeImageUrl(1280, 720);
        $alt ??= $this->faker->sentence();

        $this->content[] = ['tag' => 'p', 'html' => sprintf('<p><img src="%s" data-id="%s" alt="%s"></p>', e($url), e($id), e($alt))];

        return $this;
    }

    public function mergeTag(?string $id = null): static
    {
        if ($id === null) {
            $tags = array_keys($this->field?->getMergeTags() ?? []);

            if ($tags === []) {
                throw new LogicException('No merge tags are configured on the rich editor field.');
            }

            $id = $tags[$this->faker->numberBetween(0, count($tags) - 1)];
        }

        $this->insertIntoLastParagraph(sprintf('<span data-type="mergeTag" data-id="%s"></span>', e($id)));

        return $this;
    }

    public function mergeTags(int $count = 1): static
    {
        if ($count < 0) {
            throw new InvalidArgumentException('Merge tag count must be at least 0.');
        }

        for ($mergeTag = 0; $mergeTag < $count; $mergeTag++) {
            $this->mergeTag();
        }

        return $this;
    }

    public function textAlignment(?string $alignment = null): static
    {
        $alignments = ['start', 'center', 'end', 'justify'];
        $alignment ??= $alignments[$this->faker->numberBetween(0, count($alignments) - 1)];

        if (! in_array($alignment, $alignments, strict: true)) {
            throw new InvalidArgumentException('Text alignment must be start, center, end, or justify.');
        }

        $eligible = array_keys(array_filter($this->content, fn (array $block): bool => in_array($block['tag'], ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true)));

        if ($eligible === []) {
            $this->paragraphs();
            $eligible = [count($this->content) - 1];
        }

        $index = $eligible[$this->faker->numberBetween(0, count($eligible) - 1)];
        $tag = $this->content[$index]['tag'];
        $replaced = preg_replace(
            '/^<'.$tag.'>/',
            sprintf('<%s class="oriel-align-%s">', $tag, $alignment),
            $this->content[$index]['html'],
            limit: 1,
        );

        if ($replaced !== null) {
            $this->content[$index]['html'] = $replaced;
        }

        return $this;
    }

    /** v5's `lead()`: an introduction block of one or more paragraphs. */
    public function lead(int $paragraphs = 1): static
    {
        if ($paragraphs < 1) {
            throw new InvalidArgumentException('Lead paragraph count must be at least 1.');
        }

        $inner = '';

        for ($paragraph = 0; $paragraph < $paragraphs; $paragraph++) {
            $inner .= '<p>'.e($this->makeParagraphText()).'.</p>';
        }

        $this->content[] = ['tag' => 'div', 'html' => "<div class=\"oriel-lead\">{$inner}</div>"];

        return $this;
    }

    /**
     * v5's `textColor()`: a colour span over some words of the last paragraph. The name is drawn
     * from the field's own palette, or v5's defaults, and the span is written as the editor writes
     * it, name and both shades.
     */
    public function textColor(?string $color = null): static
    {
        $palette = $this->field?->getTextColors() ?? TextColor::getDefaults();

        if ($color === null) {
            $names = array_keys($palette);
            $color = (string) $names[$this->faker->numberBetween(0, count($names) - 1)];
        }

        $shades = isset($palette[$color]) ? $palette[$color] : null;
        $light = $shades?->getColor() ?? CssColor::sanitize($color);

        if ($light === null || ! TextColor::isStorableName($color)) {
            throw new InvalidArgumentException(sprintf('"%s" is neither a colour in the palette nor a colour the rich content belt carries.', $color));
        }

        $this->insertIntoLastParagraph(sprintf(
            '<span class="oriel-color" data-color="%s" style="--color: %s; --dark-color: %s">%s</span>',
            e($color),
            e($light),
            e($shades?->getDarkColor() ?? $light),
            e($this->words(1, 3)),
        ));

        return $this;
    }

    /**
     * v5's `grid()`: one column per entry, each entry that column's span, collapsing to one column
     * below `$breakpoint` (`default` for always side by side).
     *
     * @param  list<int>  $columns
     */
    public function grid(array $columns = [1, 1], string $breakpoint = 'lg'): static
    {
        if ($columns === []) {
            throw new InvalidArgumentException('A grid must contain at least one column.');
        }

        if (! in_array($breakpoint, ContentAttributeSanitizer::BREAKPOINTS, true)) {
            throw new InvalidArgumentException(sprintf('A grid breakpoint is one of [%s].', implode(', ', ContentAttributeSanitizer::BREAKPOINTS)));
        }

        $tracks = 0;
        $columnsHtml = '';

        foreach ($columns as $span) {
            if ($span < 1) {
                throw new InvalidArgumentException('Grid column spans must be at least 1.');
            }

            $tracks += $span;
            $columnsHtml .= sprintf('<div class="oriel-grid-col" data-col-span="%d"><p>%s.</p></div>', $span, e($this->makeParagraphText()));
        }

        if ($tracks > ContentAttributeSanitizer::MAX_GRID_TRACKS) {
            throw new InvalidArgumentException(sprintf('A grid spans at most %d tracks, and these columns span %d.', ContentAttributeSanitizer::MAX_GRID_TRACKS, $tracks));
        }

        $this->content[] = ['tag' => 'div', 'html' => sprintf('<div class="oriel-grid" data-cols="%d" data-from-breakpoint="%s">%s</div>', $tracks, e($breakpoint), $columnsHtml)];

        return $this;
    }

    /** v5's `details()`: a summary and one or more paragraphs behind it. */
    public function details(int $paragraphs = 1): static
    {
        if ($paragraphs < 1) {
            throw new InvalidArgumentException('Details paragraph count must be at least 1.');
        }

        $inner = '';

        for ($paragraph = 0; $paragraph < $paragraphs; $paragraph++) {
            $inner .= '<p>'.e($this->makeParagraphText()).'.</p>';
        }

        $this->content[] = ['tag' => 'details', 'html' => '<details><summary>'.e(rtrim($this->faker->sentence(), '.')).'</summary><div data-type="detailsContent">'.$inner.'</div></details>'];

        return $this;
    }

    public function mention(): never
    {
        throw new LogicException('Oriel\'s rich editor has no mentions (ADR-0128 refuses them); not built.');
    }

    public function mentions(): never
    {
        throw new LogicException('Oriel\'s rich editor has no mentions (ADR-0128 refuses them); not built.');
    }

    public function customBlock(): never
    {
        throw new LogicException('Oriel\'s rich editor has no custom blocks (ADR-0128 refuses them); not built.');
    }

    public function block(): never
    {
        throw new LogicException('Oriel\'s rich editor has no node tree to insert a raw block node into (ADR-0057 D2 stores an HTML string); not built.');
    }

    public function inline(): never
    {
        throw new LogicException('Oriel\'s rich editor has no node tree to insert a raw inline node into (ADR-0057 D2 stores an HTML string); not built.');
    }

    public function toArray(): never
    {
        throw new LogicException('Oriel\'s rich editor has no JSON storage mode (ADR-0057 D2); use toHtml().');
    }

    public function toValue(): never
    {
        throw new LogicException('Oriel\'s rich editor has no JSON storage mode (ADR-0057 D2); use toHtml().');
    }

    /** The display door's plain-text reading, merge tags resolved and the belts applied. */
    public function toText(): string
    {
        return ($this->renderer ?? new RichContentRenderer)->toText($this->toHtml());
    }

    public function renderUsing(RichContentRenderer $renderer): static
    {
        $this->renderer = $renderer;

        return $this;
    }

    /** The unsanitized stored value, verbatim as ADR-0057 D2 keeps it, hostile catalogue included. */
    public function toHtml(): string
    {
        $html = implode('', array_column($this->content, 'html'));

        return $this->hostile ? $html.$this->hostileCatalogue() : $html;
    }

    /** The display door: both belts, merge tags and attachment ids resolved first (ADR-0110). */
    public function toRenderedHtml(): string
    {
        return ($this->renderer ?? new RichContentRenderer)->render($this->toHtml());
    }

    private function insertIntoLastParagraph(string $inline): void
    {
        $index = $this->lastParagraphIndex();

        if ($index === null) {
            $this->paragraphs();
            $index = count($this->content) - 1;
        }

        $html = $this->content[$index]['html'];
        $closingTag = strrpos($html, '</p>');

        if ($closingTag === false) {
            $closingTag = strlen($html);
        }

        $this->content[$index]['html'] = substr($html, 0, $closingTag).' '.$inline.substr($html, $closingTag);
    }

    private function lastParagraphIndex(): ?int
    {
        for ($index = count($this->content) - 1; $index >= 0; $index--) {
            if ($this->content[$index]['tag'] === 'p') {
                return $index;
            }
        }

        return null;
    }

    private function makeParagraphHtml(bool $links, bool $bold, bool $italic, bool $underline, bool $strike, bool $subscript, bool $superscript, bool $code, bool $small, bool $highlight): string
    {
        $html = '<p>'.e($this->makeParagraphText()).'.';

        $marks = [
            'strong' => $bold,
            'em' => $italic,
            'u' => $underline,
            's' => $strike,
            'sub' => $subscript,
            'sup' => $superscript,
            'code' => $code,
            'small' => $small,
            'mark' => $highlight,
        ];

        foreach ($marks as $tag => $isEnabled) {
            if (! $isEnabled) {
                continue;
            }

            $html .= " <{$tag}>".e($this->words(1, 4))."</{$tag}>";
        }

        if ($links) {
            $html .= sprintf(' <a href="%s">%s</a>', e($this->makeLinkUrl()), e($this->words(2, 5)));
        }

        return $html.'</p>';
    }

    /**
     * The belts' whole catalogue, mixed into one value so a hostile-mode test reaches both: a
     * `<script>`, an `on*` handler, a `javascript:` link, a `style` attribute, a class outside the
     * allowed tokens, `srcset`, `data:` and `javascript:` media, an `<iframe>`, and an
     * `<svg onload>`, and each tail attribute at a value the belt refuses: a colour span with an
     * injected declaration, a custom property carrying a `url()`, a page-sized image, a grid
     * outside its twelve tracks, a scoped token on the wrong element, a v5 class alias on the wrong element or beside a host utility, a stray `data-type`, and the elements that change how the rest of a document parses or moves.
     */
    private function hostileCatalogue(): string
    {
        return '<script>alert(1)</script>'
            .'<p><img src="https://example.com/a.png" onerror="alert(1)" alt="hostile"></p>'
            .'<p><a href="javascript:alert(1)">hostile link</a></p>'
            .'<p style="position:fixed;inset:0">hostile style</p>'
            .'<p class="not-an-alignment-class">hostile class</p>'
            .'<p><img src="https://example.com/a.png" srcset="https://example.com/b.png 2x" alt="hostile"></p>'
            .'<p><img src="data:image/png;base64,AAAA" alt="hostile"></p>'
            .'<p><img src="javascript:alert(1)" alt="hostile"></p>'
            .'<iframe src="https://evil.example"></iframe>'
            .'<svg onload="alert(1)"></svg>'
            .'<p><span class="oriel-color" data-color="red;position:fixed" style="position:fixed;inset:0">hostile colour</span></p>'
            .'<p><span style="--color: url(https://evil.example/x); --dark-color: #fff">hostile property</span></p>'
            .'<p><img src="https://example.com/a.png" alt="hostile" width="100000" height="100000"></p>'
            .'<div class="oriel-grid" data-cols="99" data-from-breakpoint="evil"><div class="oriel-grid-col" data-col-span="0"><p>hostile grid</p></div></div>'
            .'<p class="oriel-grid oriel-lead">hostile scoped class</p>'
            .'<p class="lead">hostile alias</p><div class="color">hostile alias</div><div class="lead fixed inset-0"><p>hostile alias beside a utility</p></div>'
            .'<div data-type="other"><p>hostile data-type</p></div>'
            .'<xmp>hostile raw</xmp><listing>hostile raw</listing><template><p>hostile template</p></template><marquee>hostile motion</marquee>';
    }
}
