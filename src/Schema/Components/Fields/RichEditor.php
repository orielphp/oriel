<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\HasFileAttachments;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithToolbarButtons;

/**
 * A rich text editor (ADR-0057), the larger half of the editor pair and the last
 * field type Filament v5 had that Oriel did not.
 *
 * THE STATE IS AN HTML STRING (D2), which is v5's DEFAULT and is what keeps this a
 * TextField rather than a compound one. v5's `RichEditorStateCast::get()` is a
 * single branch — `$editor->{$this->richEditor->isJson() ? 'getDocument' :
 * 'getHtml'}()` (line 57, verified at v5.7.6) — and `isJson()` defaults to false,
 * so a plain `RichEditor::make('body')` writes sanitized HTML to the column. Oriel
 * takes that default and does not offer the other branch (see the refusals below).
 *
 * WHAT THAT BUYS, and it is the reason the recommendation followed v5 rather than
 * fighting it. The ADR-0027 leaf contract applies unchanged: one string state, one
 * FormRequest rule key, one Inertia error-bag key, `default()` from TextField, and
 * `useForm`'s native reset. And the server needs NO document model: v5 converts
 * between HTML and a ProseMirror tree with `ueberdosis/tiptap-php`, whose 2.1.1
 * release hard-requires `spatie/shiki-php` — a package that locates and executes
 * the `node` binary. Electing HTML kept that dependency, and a Node process on the
 * request path, out of Oriel entirely.
 *
 * WHAT TRAVELS, AND IN WHICH DIRECTION. The client emits `editor.getHTML()`; the
 * server stores it verbatim; the READ side renders it through
 * `Oriel\Oriel\RichContent\RichContentRenderer`, which is where the trust
 * statement lives. This field deliberately does NOT sanitize on the way in: the
 * reasoning is ADR-0056's and it is recorded there and in the renderer, that
 * safety is owed at render time rather than at write time.
 *
 * THE WIDGET IS TIPTAP, LAZILY, under a standing-rule-2 exception recorded in
 * ADR-0057 D1 with its own case rather than an inherited one. ADR-0056 set the bar
 * deliberately narrow — a dependency is taken when the field's semantics cannot be
 * expressed without one — and this field meets it where markdown did not: v5's
 * RichEditor IS ProseMirror, and nested nodes, marks, table cell operations and
 * the extension seam its filed features are built on are a document model rather
 * than formatted text. It is also the heaviest dependency Oriel has taken
 * (662,622 bytes raw, 178,810 gzipped, measured), which is why it is an optional
 * peer behind a dynamic import and never reaches a consumer who renders no rich
 * field.
 *
 * WHAT v5 HAS THAT THIS DOES NOT, each for a stated reason:
 *
 *  - `json()`. The opt-in ProseMirror-document storage mode. Taking it would make
 *    the field compound (a nested tree is outside ADR-0027's `FieldValue`), put a
 *    document in front of the FormRequest, and require the PHP document model this
 *    field exists without. D2 elected the default and refused the branch.
 *  - `linkProtocols()`. v5 lets the author widen the schemes a link may carry, and
 *    ships `ftp`, `tel`, `sms`, `cid` and `xmpp` among them. Here the scheme
 *    allow-list IS the security boundary and lives in the renderer, so the only
 *    interesting thing a setter could do is widen it — the same refusal ADR-0056
 *    made for `commonMarkOptions()`.
 *  - `length()` / `minLength()` / `maxLength()`. Oriel fields carry no validation
 *    rules on the wire (ADR-0005). Worth noting what v5's would have counted: it
 *    parses the state with tiptap-php and measures `getText()`, so its limit is in
 *    PLAIN-TEXT characters. A `max:` rule in a FormRequest here counts the HTML,
 *    which is a real difference and is recorded rather than hidden.
 *  - `customBlocks()`, `mergeTags()`, `mentions()`, `plugins()`, `tools()`,
 *    `floatingToolbars()`, `activePanel()`, `textColors()`, `customTextColors()`,
 *    `resizableImages()`, `runCommands()`, `uploadingFileMessage()`,
 *    `preventFileAttachmentPathTampering()`. Filed in ADR-0057 with sizes rather
 *    than stubbed, because each needs machinery this slice does not build; the
 *    largest of them rests on nine framework primitives in v5.
 *  - The dropdown toolbar GROUP (`ToolbarButtonGroup`). Not reproduced: v5 gives
 *    it `role="menu"` with `role="menuitem"` children that are all `tabindex="-1"`
 *    and have no arrow-key handler, so the semantics promise a keyboard model that
 *    does not exist. Reproducing it would mean reproducing that.
 */
final class RichEditor extends TextField
{
    use HasFileAttachments;
    use InteractsWithToolbarButtons;

    /**
     * Every toolbar button this field renders.
     *
     * It is v5's default set plus the tools v5 registers that the elected extension
     * set already provides for free (`h1`, `paragraph`, `code`, `horizontalRule`,
     * `alignJustify`, `clearFormatting`). Names v5 registers that are NOT here —
     * `highlight`, `small`, `lead`, `details`, `grid`, `textColor`, `customBlocks`,
     * `mergeTags`, `h4` to `h6` — each need a node type or a panel this slice does
     * not ship, and a name accepted here that drew no button would be exactly the
     * inert control the doctrine refuses.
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
     * The floating toolbar that appears inside a table, v5's `table` floating
     * toolbar verbatim (`getDefaultFloatingToolbars()`, verified at v5.7.6).
     *
     * It is not part of `BUTTONS` because it is not configurable: v5 exposes
     * `floatingToolbars()` and this field does not, so these eleven travel as a
     * fixed set whenever the main toolbar carries `table`, and not at all
     * otherwise.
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
     * The toolbar reaches the wire only when it DIFFERS from the default this
     * field's attachment state implies, which is the same canonical-form treatment
     * MarkdownEditor gives its own: the adapter holds the same default and the same
     * conditional, so an untouched editor serializes no toolbar at all.
     *
     * A toolbar that resolves to NOTHING is a real state rather than an absent one,
     * and it travels as an empty list.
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

        // Chrome is localized on the SERVER and travels resolved, as every other
        // field with its own chrome does. These labels are the accessible names of
        // icon-only buttons, so without them the toolbar is a row of unnamed
        // controls rather than a decorated one.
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
     * The default toolbar, v5's six groups verbatim (verified at v5.7.6,
     * `RichEditor::getDefaultToolbarButtons()`), with `attachFiles` present only
     * when attachments are, which is v5's own conditional.
     *
     * v5's fifth group also admits `customBlocks` and `mergeTags` when those are
     * configured. Neither is configurable here, so neither appears — which is the
     * same conditional resolving to nothing rather than a departure from it.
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
     * The eleven cell-operation labels, and only when the toolbar can reach a
     * table at all. An editor without the `table` button ships none of them, for
     * the same reason `buttonTranslations()` is scoped to the resolved toolbar.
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
