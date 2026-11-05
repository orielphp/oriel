<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasFileAttachments;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithToolbarButtons;

/**
 * The state is a plain markdown string, as in v5, so this is a TextField. The widget is EasyMDE,
 * loaded by dynamic import (a rule-2 exception). The preview is rendered server side through
 * MarkdownRenderer, and EasyMDE's own preview and its Cmd-P/F9 shortcuts are disabled: its
 * `marked` renderer does not sanitize.
 *
 * Not ported: `commonMarkOptions()`/`commonMarkExtensions()` (the parser's configuration is the
 * security boundary); `length()` (a validation rule with no attribute; minLength()/maxLength()
 * ship through TextField); the save-callback setters (the application's endpoint is the
 * callback); `fileAttachmentsVisibility()` (an embedded URL must outlive the form, so
 * attachments are public).
 */
final class MarkdownEditor extends TextField
{
    use HasFileAttachments;
    use InteractsWithToolbarButtons;

    /**
     * v5's thirteen toolbar names. An unknown name is refused rather than dropped.
     *
     * @var list<string>
     */
    public const array BUTTONS = [
        'bold', 'italic', 'strike', 'link',
        'heading',
        'blockquote', 'codeBlock', 'bulletList', 'orderedList',
        'table', 'attachFiles',
        'undo', 'redo',
    ];

    #[\Override]
    protected function type(): string
    {
        return 'markdown-editor';
    }

    /** A CSS length, since the surface is not a bare textarea. */
    public function minHeight(string|Closure $height): static
    {
        return $this->propUnlessResolved('minHeight', $height, '11.25rem');
    }

    /** Unset by default, as in v5. */
    public function maxHeight(string|Closure $height): static
    {
        return $this->prop('maxHeight', $height);
    }

    /**
     * The application owns the route and its authorization. Without one there is simply no preview
     * toggle; the editor still works.
     */
    public function previewUsing(string|Closure $url, string $method = 'post'): static
    {
        $this->prop('previewUrl', $url);

        return $this->propUnlessResolved('previewMethod', strtolower($method), 'post');
    }

    /**
     * The preview boundary: the application's controller hands over the request and gets back safe
     * HTML. The only door into MarkdownRenderer. A missing or non-string body renders empty.
     *
     * @throws ValidationException when the field declares no preview endpoint
     */
    public function renderPreview(Request $request): string
    {
        if (! $this->hasPreview()) {
            throw ValidationException::withMessages([
                'markdown' => [__('oriel::forms.markdown_preview_unavailable')],
            ]);
        }

        $markdown = $request->input('markdown');

        return is_string($markdown)
            ? new MarkdownRenderer()->render($markdown)
            : '';
    }

    /**
     * Validates and stores an attachment publicly on fileAttachmentsDisk() and
     * fileAttachmentsDirectory(), and answers the endpoint's JSON: the URL the editor embeds.
     *
     * @return array{url: string}
     */
    public function saveUploadedFileAttachment(UploadedFile $file): array
    {
        [$disk, $path] = $this->storeAttachedFile($file, 'public');

        return ['url' => Storage::disk($disk)->url($path)];
    }

    public function hasPreview(): bool
    {
        return $this->propValue('previewUrl') !== null;
    }

    /**
     * The toolbar travels only when it differs from the default the attachment state implies (the
     * adapter holds the same default). A toolbar resolving to nothing travels as an empty list,
     * meaning "no toolbar".
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = $this->withoutAttachmentPropsWhenOff(parent::resolveProps());

        $buttons = $this->resolveToolbarButtons();

        if ($buttons !== $this->defaultToolbarButtons()) {
            $props['toolbarButtons'] = $buttons;
        }

        // Localized on the server. The labels name thirteen icon-only buttons.
        $props['translations'] = [
            'write' => $this->chrome('forms.markdown_write'),
            'preview' => $this->chrome('forms.markdown_preview'),
            'preview_empty' => $this->chrome('forms.markdown_preview_empty'),
            'preview_failed' => $this->chrome('forms.markdown_preview_failed'),
            'attachment_failed' => $this->chrome('forms.markdown_attachment_failed'),
            'attaching' => $this->chrome('forms.markdown_attaching'),
            'wrong_type' => $this->chrome('forms.file_upload_wrong_type'),
            'toolbar' => $this->chrome('forms.markdown_toolbar'),
            ...$this->buttonTranslations(),
        ];

        return $props;
    }

    /**
     * v5's five default groups, with `attachFiles` only when attachments are on.
     *
     * @return list<list<string>>
     */
    #[\Override]
    protected function defaultToolbarButtons(): array
    {
        return [
            ['bold', 'italic', 'strike', 'link'],
            ['heading'],
            ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
            $this->hasFileAttachments() ? ['table', 'attachFiles'] : ['table'],
            ['undo', 'redo'],
        ];
    }

    /**
     * @return list<string>
     */
    #[\Override]
    protected function toolbarVocabulary(): array
    {
        return self::BUTTONS;
    }

    #[\Override]
    protected function toolbarTranslationKey(string $button): string
    {
        return 'forms.markdown_'.$button;
    }

    #[\Override]
    protected function toolbarNoun(): string
    {
        return 'markdown editor';
    }

    #[\Override]
    protected function attachmentMessageKey(string $suffix): string
    {
        return 'oriel::forms.markdown_'.$suffix;
    }
}
