<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Oriel\Oriel\RichContent\FileAttachmentId;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\RichContent\TextColor;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasFileAttachments;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithToolbarButtons;
use RuntimeException;

/**
 * The state is an HTML string, v5's default, so this is a TextField and the server needs no
 * document model (which would pull in tiptap-php and a Node process). The client emits getHTML();
 * the server stores it verbatim; RichContentRenderer sanitizes on the read side. The widget is
 * Tiptap, an optional peer behind a dynamic import (a rule-2 exception; about 180 KB gzipped).
 *
 * Merge tags are stored as v5 stores them, `<span data-type="mergeTag" data-id="…"></span>` with
 * no label, and resolve where the content is displayed. A private attachment carries an encrypted
 * `data-id` and gets a fresh temporary URL each time it is filled or displayed. A text colour is a
 * `span` carrying its palette name in `data-color`, resolved to a colour where the content is
 * displayed; a resized image carries `width` and `height` attributes, never a style.
 *
 * Not ported, each on a recorded ground (ADR-0128): `json()` storage (a compound state and a
 * document model); `linkProtocols()` (the scheme allow-list is the security boundary); v5's length
 * rules (they count plain text; a FormRequest `max:` here counts HTML); custom blocks with their
 * controls, mentions, and the plugin seam they would have been the consumers of; floating
 * toolbars (the table's is docked); the dropdown toolbar group (v5's is a `role="menu"` with no
 * keyboard model).
 */
final class RichEditor extends TextField
{
    use HasFileAttachments;
    use InteractsWithToolbarButtons;

    /**
     * v5's defaults plus the tools the extension set provides for free. v5 names that need an
     * unbuilt node or panel are absent, since an accepted name that drew nothing would be inert.
     *
     * @var list<string>
     */
    public const array BUTTONS = [
        'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code', 'link', 'textColor',
        'h1', 'h2', 'h3', 'paragraph', 'h4', 'h5', 'h6',
        'alignStart', 'alignCenter', 'alignEnd', 'alignJustify',
        'blockquote', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule',
        'highlight', 'small', 'lead',
        'table', 'attachFiles', 'mergeTags', 'grid', 'gridDelete', 'details',
        'clearFormatting', 'undo', 'redo',
    ];

    /** @var array<array-key, string>|Closure|null */
    private array|Closure|null $mergeTags = null;

    private string|Closure|null $activePanel = null;

    private string|Closure|null $noMergeTagSearchResultsMessage = null;

    private string|Closure|null $uploadingFileMessage = null;

    private string|Closure|null $fileAttachmentsDisk = null;

    private string|Closure|null $fileAttachmentsDirectory = null;

    private string|Closure|null $fileAttachmentsVisibility = null;

    private ?Closure $getFileAttachmentUrlUsing = null;

    /** @var array<array-key, mixed>|Closure|null */
    private array|Closure|null $textColors = null;

    private bool|Closure $customTextColors = false;

    private bool|Closure $resizableImages = false;

    private bool|Closure $editableImageAlt = false;

    private bool|Closure $stickyToolbar = false;

    private bool|Closure $stickyPanels = false;

    private string|Closure|null $stickyOffset = null;

    /**
     * v5's table floating toolbar, not configurable: it travels whole when the toolbar carries
     * `table`.
     *
     * @var list<string>
     */
    public const array TABLE_TOOLS = [
        'tableAddColumnBefore', 'tableAddColumnAfter', 'tableDeleteColumn',
        'tableAddRowBefore', 'tableAddRowAfter', 'tableDeleteRow',
        'tableMergeCells', 'tableSplitCell',
        'tableToggleHeaderRow', 'tableToggleHeaderCell', 'tableDelete',
    ];

    protected function type(): string
    {
        return 'rich-editor';
    }

    /**
     * v5's vocabulary: a list of ids, or ids keyed to the labels the editor shows. Labels are never
     * stored in the content.
     *
     * @param  array<array-key, string>|Closure|null  $tags
     */
    public function mergeTags(array|Closure|null $tags): static
    {
        $this->mergeTags = $tags;

        return $this;
    }

    /**
     * Tag id to label, as v5 normalizes it: a list entry is its own label.
     *
     * @return array<string, string>
     */
    public function getMergeTags(): array
    {
        $tags = $this->evaluate($this->mergeTags) ?? [];

        if (! is_array($tags)) {
            throw new InvalidArgumentException(sprintf('mergeTags() on rich editor "%s" must resolve to an array.', $this->stateKey()));
        }

        $normalized = [];

        // An integer key is a list entry, so an id made only of digits cannot be declared: PHP
        // turns the key '123' into 123 and renumbers after it, which no rule can undo. v5 alike.
        foreach ($tags as $id => $label) {
            if (! is_string($label) || $label === '') {
                throw new InvalidArgumentException(sprintf('Every merge tag label on rich editor "%s" must be a non-empty string.', $this->stateKey()));
            }

            $normalized[is_string($id) ? $id : $label] = $label;
        }

        return $normalized;
    }

    /**
     * v5's two forms: `TextColor` objects keyed by the name the editor stores, or a colour keyed
     * to its label (the colour is then its own stored name). Defaults to v5's Tailwind palette.
     * Every colour and name is checked here, because the display door drops what the belt would
     * not carry.
     *
     * @param  array<array-key, mixed>|Closure|null  $colors
     */
    public function textColors(array|Closure|null $colors): static
    {
        $this->textColors = $colors;

        return $this;
    }

    /**
     * The palette the picker offers.
     *
     * @return array<string, TextColor>
     */
    public function getTextColors(): array
    {
        $colors = $this->evaluate($this->textColors);

        if ($colors === null) {
            return TextColor::getDefaults();
        }

        if (! is_array($colors)) {
            throw new InvalidArgumentException(sprintf('textColors() on rich editor "%s" must resolve to an array.', $this->stateKey()));
        }

        return TextColor::normalize($colors, sprintf('rich editor "%s"', $this->stateKey()));
    }

    /** v5's name: a colour picker beside the palette, whose pick is stored as its own value. */
    public function customTextColors(bool|Closure $condition = true): static
    {
        $this->customTextColors = $condition;

        return $this;
    }

    public function hasCustomTextColors(): bool
    {
        return (bool) $this->evaluate($this->customTextColors);
    }

    /** v5's name: drag handles on the selected image, and a width field for those who cannot drag. */
    public function resizableImages(bool|Closure $condition = true): static
    {
        $this->resizableImages = $condition;

        return $this;
    }

    public function hasResizableImages(): bool
    {
        return (bool) $this->evaluate($this->resizableImages);
    }

    /**
     * An alt text field on the selected image, so an attachment's name-as-alt (or a stored image's
     * missing one) can be corrected afterwards. v5 offers this through its attach tool with no
     * switch; here it is opt-in, because its labels would otherwise travel with every editor that
     * can attach, changing the wire of every existing one.
     */
    public function editableImageAlt(bool|Closure $condition = true): static
    {
        $this->editableImageAlt = $condition;

        return $this;
    }

    public function hasEditableImageAlt(): bool
    {
        return (bool) $this->evaluate($this->editableImageAlt);
    }

    /** v5's name: the toolbar stays in view while a long document scrolls beneath it. */
    public function stickyToolbar(bool|Closure $condition = true): static
    {
        $this->stickyToolbar = $condition;

        return $this;
    }

    public function hasStickyToolbar(): bool
    {
        return (bool) $this->evaluate($this->stickyToolbar);
    }

    /** v5's name: the docked panels stay in view too. */
    public function stickyPanels(bool|Closure $condition = true): static
    {
        $this->stickyPanels = $condition;

        return $this;
    }

    public function hasStickyPanels(): bool
    {
        return (bool) $this->evaluate($this->stickyPanels);
    }

    /**
     * v5's name: the distance from the top of the scroll viewport the sticky toolbar holds, for a
     * page with its own fixed header. A length (`4rem`, `64px`) or a bare custom property
     * (`var(--topbar-height)`); anything else is refused, because the value reaches a style.
     */
    public function stickyOffset(string|Closure|null $offset): static
    {
        $this->stickyOffset = $offset;

        return $this;
    }

    public function getStickyOffset(): ?string
    {
        $offset = $this->evaluate($this->stickyOffset);

        if ($offset === null) {
            return null;
        }

        if (! is_string($offset) || preg_match('/^(?:0|[0-9]+(?:\.[0-9]+)?(?:px|rem|em|vh|%)|var\(--[a-zA-Z0-9_-]+\))$/D', $offset) !== 1) {
            throw new InvalidArgumentException(sprintf('stickyOffset() on rich editor "%s" takes a length such as "4rem" or "64px", or a custom property such as "var(--topbar-height)", not "%s".', $this->stateKey(), is_string($offset) ? $offset : get_debug_type($offset)));
        }

        return $offset;
    }

    /** v5's name. Only `mergeTags` exists here, since custom blocks are refused (ADR-0128). */
    public function activePanel(string|Closure|null $panel): static
    {
        $this->activePanel = $panel;

        return $this;
    }

    public function getActivePanel(): ?string
    {
        $panel = $this->evaluate($this->activePanel);

        return is_string($panel) ? $panel : null;
    }

    public function noMergeTagSearchResultsMessage(string|Closure|null $message): static
    {
        $this->noMergeTagSearchResultsMessage = $message;

        return $this;
    }

    public function getNoMergeTagSearchResultsMessage(): string
    {
        $message = $this->evaluate($this->noMergeTagSearchResultsMessage);

        return is_string($message) ? $message : $this->chrome('forms.rich_noMergeTagSearchResults');
    }

    /** v5's name: the line shown while an attachment uploads. */
    public function uploadingFileMessage(string|Closure|null $message): static
    {
        $this->uploadingFileMessage = $message;

        return $this;
    }

    public function getUploadingFileMessage(): string
    {
        $message = $this->evaluate($this->uploadingFileMessage);

        return is_string($message) ? $message : $this->chrome('forms.rich_attaching');
    }

    public function fileAttachmentsDisk(string|Closure|null $disk): static
    {
        $this->fileAttachmentsDisk = $disk;

        return $this;
    }

    public function fileAttachmentsDirectory(string|Closure|null $directory): static
    {
        $this->fileAttachmentsDirectory = $directory;

        return $this;
    }

    /** `public`, v5's default, or `private`, whose attachments get temporary URLs. */
    public function fileAttachmentsVisibility(string|Closure|null $visibility): static
    {
        $this->fileAttachmentsVisibility = $visibility;

        return $this;
    }

    public function getFileAttachmentsVisibility(): string
    {
        $visibility = $this->evaluate($this->fileAttachmentsVisibility) ?? 'public';

        if (! in_array($visibility, ['public', 'private'], true)) {
            throw new InvalidArgumentException(sprintf('fileAttachmentsVisibility() on rich editor "%s" must be "public" or "private".', $this->stateKey()));
        }

        return $visibility;
    }

    /**
     * v5's rule: the default disk, except that Laravel's private `local` disk becomes `public` for
     * a public attachment.
     */
    public function getFileAttachmentsDiskName(): string
    {
        $disk = $this->evaluate($this->fileAttachmentsDisk);
        $name = is_string($disk) ? $disk : config('filesystems.default');

        if (! is_string($name)) {
            throw new InvalidArgumentException(sprintf('Rich editor "%s" has no disk for its attachments.', $this->stateKey()));
        }

        return $name === 'local' && $this->getFileAttachmentsVisibility() === 'public' ? 'public' : $name;
    }

    /**
     * Replaces the URL an attachment resolves to when the editor is filled, `fn (string $file,
     * ?Model $record): ?string`; the display side takes the same closure on `html()`.
     */
    public function getFileAttachmentUrlUsing(?Closure $callback): static
    {
        $this->getFileAttachmentUrlUsing = $callback;

        return $this;
    }

    /**
     * Validates and stores an attachment and answers the endpoint's JSON: the URL the editor shows
     * now, and the id it stores on the image. Named by content, as `store()` names it, with the type
     * the content was sniffed as. It validates itself, so skipping `validateFileAttachment()` cannot
     * store a page as an image.
     *
     * @return array{url: string, id: string}
     */
    public function saveUploadedFileAttachment(UploadedFile $file): array
    {
        $this->validateAttachedFile($file);

        $disk = $this->getFileAttachmentsDiskName();
        $visibility = $this->getFileAttachmentsVisibility();
        $directory = $this->evaluate($this->fileAttachmentsDirectory);

        $path = $file->store(is_string($directory) ? $directory : '', [
            'disk' => $disk,
            'visibility' => $visibility,
            'mimetype' => $file->getMimeType(),
        ]);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException(sprintf('The attachment for rich editor "%s" could not be stored.', $this->stateKey()));
        }

        return [
            'url' => RichContentRenderer::fileAttachmentUrl($disk, $path, $visibility),
            'id' => FileAttachmentId::encode($disk, $path, $visibility),
        ];
    }

    /**
     * The toolbar travels only when it differs from the default the attachment state implies (the
     * adapter holds the same default); an empty toolbar travels as an empty list.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = $this->withoutAttachmentPropsWhenOff(parent::resolveProps());

        $buttons = $this->resolveToolbarButtons();

        if ($buttons !== $this->defaultToolbarButtons()) {
            $props['toolbarButtons'] = $buttons;
        }

        $mergeTags = $this->getMergeTags();

        if ($mergeTags === [] && $this->hasToolbarButton('mergeTags')) {
            throw new InvalidArgumentException(sprintf('Rich editor "%s" draws the mergeTags button but declares no mergeTags(), so the button would open nothing.', $this->stateKey()));
        }

        $panel = $this->getActivePanel();

        if ($panel !== null && ($panel !== 'mergeTags' || $mergeTags === [])) {
            throw new InvalidArgumentException(sprintf('activePanel("%s") on rich editor "%s" names no panel it draws; the one panel is mergeTags, and it needs mergeTags().', $panel, $this->stateKey()));
        }

        if ($mergeTags !== []) {
            $props['mergeTags'] = $mergeTags;
        }

        $props = [...$props, ...$this->tailProps()];

        if ($panel !== null) {
            $props['activePanel'] = $panel;
        }

        if (is_string($props['default'] ?? null)) {
            $props['default'] = $this->withFreshAttachmentUrls($props['default']);
        }

        // Localized on the server; the labels name icon-only buttons.
        $props['translations'] = [
            'toolbar' => $this->chrome('forms.rich_toolbar'),
            'attachment_failed' => $this->chrome('forms.rich_attachment_failed'),
            'attaching' => $this->getUploadingFileMessage(),
            'wrong_type' => $this->chrome('forms.file_upload_wrong_type'),
            ...$this->buttonTranslations(),
            ...$this->tableToolTranslations(),
            ...$this->tailTranslations(),
            ...($mergeTags === [] ? [] : [
                'mergeTags' => $this->chrome('forms.rich_mergeTags'),
                'closePanel' => $this->chrome('forms.rich_closePanel'),
                'noMergeTagSearchResults' => $this->getNoMergeTagSearchResultsMessage(),
            ]),
        ];

        return $props;
    }

    /**
     * What the tail tools need on the wire, each only when something in the field uses it.
     *
     * @return array<string, mixed>
     */
    private function tailProps(): array
    {
        $props = [];

        if ($this->hasToolbarButton('textColor')) {
            $props['textColors'] = array_map(
                static fn (TextColor $color): array => [
                    'label' => $color->getLabel(),
                    'color' => $color->getColor(),
                    ...($color->getDarkColor() === $color->getColor() ? [] : ['darkColor' => $color->getDarkColor()]),
                ],
                $this->getTextColors(),
            );

            if ($this->hasCustomTextColors()) {
                $props['customTextColors'] = true;
            }
        }

        if ($this->hasResizableImages()) {
            $props['resizableImages'] = true;
        }

        if ($this->hasEditableImageAlt()) {
            $props['editableImageAlt'] = true;
        }

        if ($this->hasStickyToolbar()) {
            $props['stickyToolbar'] = true;
        }

        if ($this->hasStickyPanels()) {
            $props['stickyPanels'] = true;
        }

        $offset = $this->getStickyOffset();

        if ($offset !== null) {
            $props['stickyOffset'] = $offset;
        }

        return $props;
    }

    /**
     * Chrome for the panels the tail adds, shipped only with the tool that opens each: the text
     * colour panel, the columns panel, and the image panel, which a field draws only when it asked
     * for alt editing or resizing (so an editor that merely attaches ships exactly what it did).
     *
     * @return array<string, string>
     */
    private function tailTranslations(): array
    {
        $keys = [
            ...($this->hasToolbarButton('textColor') ? ['textColorRemove', 'textColorCustom'] : []),
            ...($this->hasToolbarButton('grid') ? [
                'gridPreset', 'gridPresetPlaceholder', 'gridFromBreakpoint', 'gridColumns', 'gridAsymmetric', 'gridStartSpan', 'gridEndSpan', 'gridInsert',
                'gridPresetTwo', 'gridPresetThree', 'gridPresetFour', 'gridPresetFive',
                'gridPresetTwoStartThird', 'gridPresetTwoEndThird', 'gridPresetTwoStartFourth', 'gridPresetTwoEndFourth',
                'gridBreakpointDefault', 'gridBreakpointSm', 'gridBreakpointMd', 'gridBreakpointLg', 'gridBreakpointXl', 'gridBreakpoint2xl',
            ] : []),
            ...($this->hasEditableImageAlt() || $this->hasResizableImages() ? ['imageToolbar'] : []),
            ...($this->hasEditableImageAlt() ? ['imageAlt'] : []),
            ...($this->hasResizableImages() ? ['imageWidth'] : []),
        ];

        $labels = [];

        foreach ($keys as $key) {
            $labels[$key] = $this->chrome('forms.rich_'.$key);
        }

        return $labels;
    }

    /** A private attachment's stored URL has expired by the next visit, so each fill re-signs it. */
    private function withFreshAttachmentUrls(string $html): string
    {
        $callback = $this->getFileAttachmentUrlUsing;

        return (new RichContentRenderer)
            ->getFileAttachmentUrlUsing($callback === null ? null : fn (string $file): mixed => $this->evaluate($callback, ['file' => $file]))
            ->resolveFileAttachmentUrls($html);
    }

    /**
     * v5's six default groups, with `attachFiles` when attachments are on and `mergeTags` when tags
     * are declared.
     *
     * @return list<list<string>>
     */
    protected function defaultToolbarButtons(): array
    {
        return [
            ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
            ['h2', 'h3'],
            ['alignStart', 'alignCenter', 'alignEnd'],
            ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
            [
                'table',
                ...($this->hasFileAttachments() ? ['attachFiles'] : []),
                ...($this->getMergeTags() === [] ? [] : ['mergeTags']),
            ],
            ['undo', 'redo'],
        ];
    }

    /**
     * Only when the toolbar can reach a table.
     *
     * @return array<string, string>
     */
    private function tableToolTranslations(): array
    {
        if (! $this->hasToolbarButton('table')) {
            return [];
        }

        $labels = ['tableToolbar' => $this->chrome('forms.rich_tableToolbar')];

        foreach (self::TABLE_TOOLS as $tool) {
            $labels[$tool] = $this->chrome('forms.rich_'.$tool);
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    protected function toolbarVocabulary(): array
    {
        return self::BUTTONS;
    }

    protected function toolbarTranslationKey(string $button): string
    {
        return 'forms.rich_'.$button;
    }

    protected function toolbarNoun(): string
    {
        return 'rich editor';
    }

    protected function attachmentMessageKey(string $suffix): string
    {
        return 'oriel::forms.rich_'.$suffix;
    }

    /**
     * Refused by name, with the ground, so a Filament author's call fails where it is made instead
     * of as an undefined method (ADR-0128). Each ground is recorded there beside the member.
     */
    public function customBlocks(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::CUSTOM_BLOCKS);
    }

    public function customBlocksGrid(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::CUSTOM_BLOCKS);
    }

    public function minimalCustomBlockControls(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::CUSTOM_BLOCKS);
    }

    public function searchableCustomBlocks(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::CUSTOM_BLOCKS);
    }

    public function mentions(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'mentions need a provider contract and two search endpoints Oriel does not expose, and no consumer asked for them.');
    }

    public function plugins(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::SEAM);
    }

    public function tools(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, self::SEAM);
    }

    public function floatingToolbars(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'the table toolbar is docked, because a menu that appears on selection is invisible to axe, and the seam it would configure has no consumer (ADR-0057 D3).');
    }

    public function runCommands(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'it drives a live editor held by a server component, and Oriel holds no component between requests.');
    }

    public function json(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'document storage would make the field compound and put a document model in front of the FormRequest (ADR-0057 D2).');
    }

    public function linkProtocols(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'the scheme allow-list is the security boundary, so the only thing a setter could do is widen it.');
    }

    public function preventFileAttachmentPathTampering(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'an attachment id cannot be forged, so there is no path to tamper with (ADR-0110).');
    }

    public function saveUploadedFileAttachmentUsing(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'the endpoint is the application\'s own route, and saveUploadedFileAttachment() is the one call it makes (ADR-0056 D3).');
    }

    public function saveFileAttachmentFromAnotherRecordUsing(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'an attachment id names a file, not a record, so content pasted between records needs no copy (ADR-0110).');
    }

    public function getFileAttachmentUrlFromAnotherRecordUsing(mixed ...$arguments): never
    {
        throw $this->refusal(__FUNCTION__, 'an attachment id names a file, not a record, so content pasted between records needs no lookup (ADR-0110).');
    }

    private const string CUSTOM_BLOCKS = 'a custom block is a PHP class with its own views rendered through a document round trip the HTML-string state has no model for, it rests on nine framework primitives Oriel does not own, and no consumer asked for it.';

    private const string SEAM = 'the plugin seam had custom blocks and mentions as its only consumers, and both are refused, so a seam with none would be dead code.';

    private function refusal(string $method, string $ground): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('RichEditor::%s() is not carried on rich editor "%s": %s', $method, $this->stateKey(), $ground));
    }

    protected function drawsInlineLabel(): bool
    {
        return false;
    }
}
