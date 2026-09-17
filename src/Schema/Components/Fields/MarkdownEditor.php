<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasFileAttachments;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithToolbarButtons;

/**
 * A markdown editor (ADR-0056), the smaller half of the editor pair the depth
 * election split against the "untested L" that had bundled it with RichEditor.
 *
 * THE STATE IS A PLAIN MARKDOWN STRING, which is what makes this a TextField
 * rather than a compound one, and it is v5's shape too: v5's MarkdownEditor
 * declares no dehydration, hydration or validation-mutation hook of any kind
 * (verified at v5.7.6, `packages/forms/src/Components/MarkdownEditor.php`), so
 * what the reader types is what the column stores. Everything a text field
 * already guarantees therefore applies unchanged: the ADR-0027 leaf contract, the
 * FormRequest rule key, the Inertia error-bag key, and `default()`.
 *
 * THE WIDGET IS EasyMDE, LAZILY, and that is a standing-rule-2 exception recorded
 * in ADR-0056 D1 rather than a quiet npm install. It is the same library v5 uses,
 * and it is loaded through a dynamic import so that a consumer who never renders
 * a markdown field never pays for it. Nothing about the widget reaches this
 * class: the wire carries the field's DECLARATIONS and the adapter owns every
 * semantic, which is the same division rule 2 draws for the vendored tree.
 *
 * THE PREVIEW IS SERVER-RENDERED (D2), through `MarkdownRenderer`, and the
 * editor's OWN preview is switched off in the adapter. That second half is not
 * tidiness, it is the security posture: EasyMDE renders its preview with `marked`,
 * `marked` does not sanitize, and its Cmd-P / F9 shortcuts are bound by default.
 * v5 gets away with leaving them bound only because `marked` is undeclared in its
 * monorepo and the shortcut throws a ReferenceError instead of rendering
 * (verified at v5.7.6: the identifier is free in the shipped 523KB bundle). An
 * npm install fixes that bug and, in fixing it, would open an unsanitized
 * client-side render of reader-supplied HTML. So the shortcuts are unbound
 * deliberately and a test pins it.
 *
 * THE TOOLBAR AND ATTACHMENT MACHINERY MOVED OUT in ADR-0057, into
 * `InteractsWithToolbarButtons` and `HasFileAttachments`, which are v5's own names
 * for the two concerns both editors share. Nothing about this field's behaviour
 * changed with them: the vocabulary, the default groups and the message wording
 * all still live here, and the extraction is what stopped RichEditor from being a
 * second copy of them.
 *
 * WHAT v5 HAS THAT THIS DOES NOT, each for a stated reason rather than by
 * omission:
 *
 *  - `commonMarkOptions()` / `commonMarkExtensions()`. v5 exposes the parser's
 *    configuration to the author. Here the parser's configuration IS the security
 *    boundary (`html_input`, `allow_unsafe_links`), so the only interesting thing
 *    an author could do with the setter is disable it. Refused rather than ported.
 *  - `length()` alone, of v5's `CanBeLengthConstrained`. It registers `size:` /
 *    `digits:` and writes NO attribute, so it is a validation rule wearing a
 *    tuner's name, and Oriel fields carry no validation rules on the wire
 *    (ADR-0005); the FormRequest is the source of truth.
 *
 *    CORRECTED 2026-09-17 by the twelfth election's refusal slate. This bullet
 *    used to refuse the whole length family here, on the grounds that "no other
 *    Oriel text field has these" — and that was false when written and false
 *    since. `minLength()` and `maxLength()` SHIP on this field and have since
 *    2026-08-11 (ADR-0060), inherited because this class extends `TextField`,
 *    which uses `CanBeLengthConstrained`; all four of v5's length consumers
 *    carry them. That trait's own docblock already recorded the correction and
 *    called the over-broad version the fourth time a claim about Oriel's own
 *    code, taken from a record's summary rather than from the code, was found
 *    false. It did not reach this docblock or the parity row, so this is the
 *    fifth, and the class had been telling its own reader that two shipped
 *    setters were refused.
 *  - `fileAttachmentsDisk()`, `fileAttachmentsDirectory()`,
 *    `getFileAttachmentUrlUsing()`, `saveUploadedFileAttachmentUsing()`. All four
 *    configure a WRITE that v5 performs inside its own Livewire lifecycle. Oriel
 *    does not perform that write (ADR-0042 U2 gives the endpoint to the
 *    application), so the application's own controller is all four of them. This
 *    is the rule-10 line, not a gap.
 *  - `fileAttachmentsVisibility()`. v5's own implementation is a `throw`: it
 *    exists only to refuse, because markdown attachments must be public. A method
 *    whose whole body is an exception is not a capability to reproduce.
 */
final class MarkdownEditor extends TextField
{
    use HasFileAttachments;
    use InteractsWithToolbarButtons;

    /**
     * v5's toolbar vocabulary, exactly: the thirteen names its Alpine component's
     * `getToolbarButton()` dispatcher recognises, verified at v5.7.6. A name
     * outside this set is refused here, where v5 logs a console error and silently
     * drops the button — a typo that leaves the reader with a quietly missing
     * control is the failure mode the project doctrine says to fix rather than
     * mirror.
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

    protected function type(): string
    {
        return 'markdown-editor';
    }

    /**
     * The minimum height of the editing surface, v5's name and v5's default
     * (`'11.25rem'`). It is a CSS length rather than a row count because the
     * surface is not a bare textarea with a line-height.
     */
    public function minHeight(string|Closure $height): static
    {
        return $this->propUnlessResolved('minHeight', $height, '11.25rem');
    }

    /** The maximum height before the surface scrolls, v5's name. Unset by default, as v5's is. */
    public function maxHeight(string|Closure $height): static
    {
        return $this->prop('maxHeight', $height);
    }

    /**
     * Where the renderer POSTs markdown to have it rendered, the exact shape
     * `updateStateUsing()` (ADR-0033 D1) and `reorderUsing()` (ADR-0055 D4)
     * established: the application owns the route, its middleware and its
     * authorization, and Oriel registers nothing.
     *
     * A field with no preview endpoint simply has no preview toggle, which is the
     * editable-column posture rather than FileUpload's refusal: an upload field
     * with no endpoint cannot do the one thing it exists for, whereas a markdown
     * editor without a preview is still a perfectly good markdown editor. It is
     * also exactly what v5 ships, since v5 has no working preview at all.
     */
    public function previewUsing(string|Closure $url, string $method = 'post'): static
    {
        $this->prop('previewUrl', $url);

        return $this->propUnlessResolved('previewMethod', strtolower($method), 'post');
    }

    /**
     * THE PREVIEW BOUNDARY, the twin of `Table::validateReorder()`: the
     * application's controller hands over the request and gets back HTML that is
     * safe to render.
     *
     * It is the only way into `MarkdownRenderer` that the application is meant to
     * use, and it exists so that the trust statement has one door rather than a
     * convention. The markdown is read from the request as a string and nothing
     * else is trusted about it; a missing or non-string body renders as empty
     * rather than throwing, because an empty editor is an ordinary state.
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
            ? (new MarkdownRenderer)->render($markdown)
            : '';
    }

    /** Whether a preview endpoint was declared. */
    public function hasPreview(): bool
    {
        return $this->propValue('previewUrl') !== null;
    }

    /**
     * The toolbar reaches the wire only when it DIFFERS from the default this
     * field's attachment state implies, which is ADR-0002 canonical form applied
     * to a computed prop rather than a literal one. The adapter holds the same
     * default and the same conditional, exactly as it holds `minHeight`'s
     * '11.25rem', so an untouched editor serializes no toolbar at all and the
     * fixtures stay readable.
     *
     * A toolbar that resolves to NOTHING (disableAllToolbarButtons) is a real
     * state rather than an absent one, and it is the one case that must travel: it
     * serializes as an empty list, which the adapter reads as "no toolbar" instead
     * of "no opinion".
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

        // Chrome is localized on the SERVER and travels resolved, the arrangement
        // every other field with its own chrome uses (FileUpload, KeyValue, the
        // repeater family). The toolbar's labels are the accessible names of
        // thirteen icon-only buttons, so they are not decoration: without them the
        // toolbar is thirteen unnamed controls.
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
     * The default toolbar, v5's five groups verbatim (verified at v5.7.6,
     * `MarkdownEditor::getDefaultToolbarButtons()`), with `attachFiles` present
     * only when attachments are, which is v5's own conditional.
     *
     * @return list<list<string>>
     */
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
    protected function toolbarVocabulary(): array
    {
        return self::BUTTONS;
    }

    protected function toolbarTranslationKey(string $button): string
    {
        return 'forms.markdown_'.$button;
    }

    protected function toolbarNoun(): string
    {
        return 'markdown editor';
    }

    protected function attachmentMessageKey(string $suffix): string
    {
        return 'oriel::forms.markdown_'.$suffix;
    }
}
