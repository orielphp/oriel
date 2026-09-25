<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\HasFileAttachments;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithToolbarButtons;

/**
 * The state is an HTML string, v5's default, so this is a TextField and the server needs no
 * document model (which would pull in tiptap-php and a Node process). The client emits getHTML();
 * the server stores it verbatim; RichContentRenderer sanitizes on the read side. The widget is
 * Tiptap, an optional peer behind a dynamic import (a rule-2 exception; about 180 KB gzipped).
 *
 * Not ported: `json()` storage (a compound state and a document model); `linkProtocols()` (the
 * scheme allow-list is the security boundary); v5's length rules (they count plain text; a
 * FormRequest `max:` here counts HTML); custom blocks, merge tags, mentions, plugins, floating
 * toolbars, text colours, resizable images and the other extension points; the dropdown toolbar
 * group (v5's is a `role="menu"` with no keyboard model).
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
        'table', 'attachFiles',
        'clearFormatting', 'undo', 'redo',
    ];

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

        // Localized on the server; the labels name icon-only buttons.
        $props['translations'] = [
            'toolbar' => $this->chrome('forms.rich_toolbar'),
            'attachment_failed' => $this->chrome('forms.rich_attachment_failed'),
            'attaching' => $this->chrome('forms.rich_attaching'),
            'wrong_type' => $this->chrome('forms.file_upload_wrong_type'),
            ...$this->buttonTranslations(),
            ...$this->tableToolTranslations(),
        ];

        return $props;
    }

    /**
     * v5's six default groups, with `attachFiles` only when attachments are on. v5's custom blocks
     * and merge tags are not configurable here, so never appear.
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
            $this->hasFileAttachments() ? ['table', 'attachFiles'] : ['table'],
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
