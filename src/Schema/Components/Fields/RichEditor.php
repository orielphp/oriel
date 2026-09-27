<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Oriel\Oriel\RichContent\FileAttachmentId;
use Oriel\Oriel\RichContent\RichContentRenderer;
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
 * `data-id` and gets a fresh temporary URL each time it is filled or displayed.
 *
 * Not ported: `json()` storage (a compound state and a document model); `linkProtocols()` (the
 * scheme allow-list is the security boundary); v5's length rules (they count plain text; a
 * FormRequest `max:` here counts HTML); custom blocks, mentions, plugins, floating toolbars, text
 * colours, resizable images and the other extension points; the dropdown toolbar group (v5's is a
 * `role="menu"` with no keyboard model).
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
        'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code', 'link',
        'h1', 'h2', 'h3', 'paragraph',
        'alignStart', 'alignCenter', 'alignEnd', 'alignJustify',
        'blockquote', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule',
        'table', 'attachFiles', 'mergeTags',
        'clearFormatting', 'undo', 'redo',
    ];

    /** @var array<array-key, string>|Closure|null */
    private array|Closure|null $mergeTags = null;

    private string|Closure|null $activePanel = null;

    private string|Closure|null $noMergeTagSearchResultsMessage = null;

    private string|Closure|null $fileAttachmentsDisk = null;

    private string|Closure|null $fileAttachmentsDirectory = null;

    private string|Closure|null $fileAttachmentsVisibility = null;

    private ?Closure $getFileAttachmentUrlUsing = null;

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

    /** v5's name. Only `mergeTags` exists here, since custom blocks are not built. */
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
            'attaching' => $this->chrome('forms.rich_attaching'),
            'wrong_type' => $this->chrome('forms.file_upload_wrong_type'),
            ...$this->buttonTranslations(),
            ...$this->tableToolTranslations(),
            ...($mergeTags === [] ? [] : [
                'mergeTags' => $this->chrome('forms.rich_mergeTags'),
                'closePanel' => $this->chrome('forms.rich_closePanel'),
                'noMergeTagSearchResults' => $this->getNoMergeTagSearchResultsMessage(),
            ]),
        ];

        return $props;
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
}
