<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Markdown\MarkdownRenderer;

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
 * WHAT v5 HAS THAT THIS DOES NOT, each for a stated reason rather than by
 * omission:
 *
 *  - `commonMarkOptions()` / `commonMarkExtensions()`. v5 exposes the parser's
 *    configuration to the author. Here the parser's configuration IS the security
 *    boundary (`html_input`, `allow_unsafe_links`), so the only interesting thing
 *    an author could do with the setter is disable it. Refused rather than ported.
 *  - `length()` / `minLength()` / `maxLength()` (v5's `CanBeLengthConstrained`).
 *    Oriel fields carry no validation rules on the wire (ADR-0005); the
 *    FormRequest is the source of truth, and no other Oriel text field has these.
 *    Porting them here alone would make this field the exception.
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

    /** @var list<list<string>>|Closure|null */
    private array|Closure|null $toolbarButtons = null;

    private bool $disableAllToolbarButtons = false;

    /** @var list<string> */
    private array $disabledToolbarButtons = [];

    /** @var list<string> */
    private array $enabledToolbarButtons = [];

    private bool|Closure|null $fileAttachments = null;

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
     * The toolbar, as v5's grouped list of lists: the grouping is what draws the
     * separators, so it is structure rather than presentation and it travels.
     * Filament's own name and its `array|Closure|null` signature.
     *
     * @param  list<list<string>>|Closure|null  $buttons
     */
    public function toolbarButtons(array|Closure|null $buttons): static
    {
        if (is_array($buttons)) {
            $this->guardButtonGroups($buttons, 'toolbarButtons');
        }

        $this->toolbarButtons = $buttons;
        $this->disabledToolbarButtons = [];
        $this->enabledToolbarButtons = [];

        return $this;
    }

    /** Filament's name. Leaves the editing surface with no toolbar at all. */
    public function disableAllToolbarButtons(bool $condition = true): static
    {
        $this->disableAllToolbarButtons = $condition;

        return $this;
    }

    /**
     * Filament's name: removes buttons from whatever the current set is.
     *
     * v5 throws when this is combined with a Closure-valued `toolbarButtons()`,
     * because the modification has nothing to apply to until the closure resolves.
     * The same refusal is reproduced, message and all, since it is a genuine
     * ordering error rather than an inert control.
     *
     * @param  list<string>  $buttons
     */
    public function disableToolbarButtons(array $buttons = []): static
    {
        $this->guardModifiable('disableToolbarButtons');
        $this->guardButtonNames($buttons, 'disableToolbarButtons');

        $this->disabledToolbarButtons = [...$this->disabledToolbarButtons, ...$buttons];

        return $this;
    }

    /**
     * Filament's name: puts buttons back that a `disableToolbarButtons()` or a
     * `disableAllToolbarButtons()` had removed.
     *
     * @param  list<string>  $buttons
     */
    public function enableToolbarButtons(array $buttons = []): static
    {
        $this->guardModifiable('enableToolbarButtons');
        $this->guardButtonNames($buttons, 'enableToolbarButtons');

        $this->enabledToolbarButtons = [...$this->enabledToolbarButtons, ...$buttons];

        return $this;
    }

    /** Whether the resolved toolbar carries a given button. Filament's name. */
    public function hasToolbarButton(string $button): bool
    {
        foreach ($this->resolveToolbarButtons() as $group) {
            if (in_array($button, $group, true)) {
                return true;
            }
        }

        return false;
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
     * Filament's name: turns attachments on or off explicitly.
     *
     * Left alone, attachments follow the endpoint: declaring
     * `fileAttachmentsUsing()` turns them on and omitting it leaves them off,
     * because an attach button with nowhere to post is an inert control. v5
     * reaches the same default from the other direction, keying
     * `hasFileAttachmentsByDefault()` off whether the `attachFiles` button is in
     * the toolbar.
     */
    public function fileAttachments(bool|Closure $condition = true): static
    {
        $this->fileAttachments = $condition;

        return $this;
    }

    /**
     * Where the renderer POSTs an attachment, and the application answers with the
     * URL to embed. Oriel's own dialect, because v5's counterpart seam is
     * Livewire's temporary-upload channel and Oriel has no counterpart to it.
     *
     * THE ADR-0042 TOKEN DELIBERATELY DOES NOT EXTEND HERE, and the reason is v5's
     * own: a token is field-bound, TTL'd and resolved when the form submits,
     * whereas a URL embedded in markdown has to outlive the form and resolve in
     * any renderer that later displays the text. v5 concedes the same point by
     * making `fileAttachmentsVisibility()` throw — markdown attachments are always
     * public, because there is nothing left to mint a temporary URL at read time.
     */
    public function fileAttachmentsUsing(string|Closure $url, string $method = 'post'): static
    {
        $this->prop('fileAttachmentsUrl', $url);

        return $this->propUnlessResolved('fileAttachmentsMethod', strtolower($method), 'post');
    }

    /**
     * Filament's name and Filament's default set. It narrows the file picker and
     * refuses locally before a pointless round trip; `validateFileAttachment()`
     * is the enforcement.
     *
     * @param  list<string>|Closure  $types
     */
    public function fileAttachmentsAcceptedFileTypes(array|Closure $types): static
    {
        return $this->propUnlessResolved('fileAttachmentsAcceptedFileTypes', $types, self::DEFAULT_ATTACHMENT_TYPES);
    }

    /** Filament's name, in KILOBYTES as v5's is, and v5's 12288 default. */
    public function fileAttachmentsMaxSize(int|Closure $kilobytes): static
    {
        return $this->propUnlessResolved('fileAttachmentsMaxSize', $kilobytes, self::DEFAULT_ATTACHMENT_MAX_SIZE);
    }

    /** v5's default accepted types for a markdown attachment, verified at v5.7.6. */
    public const array DEFAULT_ATTACHMENT_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** v5's default attachment ceiling, in kilobytes, verified at v5.7.6. */
    public const int DEFAULT_ATTACHMENT_MAX_SIZE = 12288;

    /**
     * THE ATTACHMENT BOUNDARY, the second twin of `validateReorder()`: the
     * application's endpoint hands over the request and gets back a file it may
     * store, or a ValidationException it may return.
     *
     * The declared constraints are re-checked HERE, on the server, because the
     * ones on the wire are an affordance rather than an enforcement — the same
     * split FileUpload draws (ADR-0042). v5 performs the identical second check in
     * `getUploadedFileAttachment()`, though it swallows the failure and returns
     * null where this raises, because a silent null is indistinguishable from a
     * file that uploaded fine and produced no URL.
     *
     * @throws ValidationException
     */
    public function validateFileAttachment(Request $request, string $key = 'file'): UploadedFile
    {
        if (! $this->hasFileAttachments()) {
            throw ValidationException::withMessages([
                $key => [__('oriel::forms.markdown_attachments_unavailable')],
            ]);
        }

        $file = $request->file($key);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                $key => [__('oriel::forms.markdown_attachment_missing')],
            ]);
        }

        // Resolved rather than read raw: either constraint may be a Closure, and a
        // Closure compared against a size is a rule that never fires.
        $resolvedTypes = $this->evaluate($this->propValue('fileAttachmentsAcceptedFileTypes')) ?? self::DEFAULT_ATTACHMENT_TYPES;
        $maxSize = $this->evaluate($this->propValue('fileAttachmentsMaxSize')) ?? self::DEFAULT_ATTACHMENT_MAX_SIZE;

        // Narrowed to strings rather than trusted: a closure may return anything,
        // and a non-string smuggled into a `mimetypes:` rule would either break the
        // rule string or quietly widen it.
        $types = is_array($resolvedTypes)
            ? array_values(array_filter($resolvedTypes, is_string(...)))
            : [];

        $rules = ['file'];

        if (is_int($maxSize)) {
            $rules[] = 'max:'.$maxSize;
        }

        if ($types !== []) {
            $rules[] = 'mimetypes:'.implode(',', $types);
        }

        Validator::validate([$key => $file], [$key => $rules]);

        return $file;
    }

    /** Whether attachments are on: an explicit call wins, otherwise the endpoint decides. */
    public function hasFileAttachments(): bool
    {
        $explicit = $this->evaluate($this->fileAttachments);

        if (is_bool($explicit)) {
            return $explicit;
        }

        return $this->propValue('fileAttachmentsUrl') !== null;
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
     * The attachment props drop out entirely when attachments are off, so the
     * adapter never has to ask two questions to answer one.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $buttons = $this->resolveToolbarButtons();

        if ($buttons !== $this->defaultToolbarButtons()) {
            $props['toolbarButtons'] = $buttons;
        }

        if (! $this->hasFileAttachments()) {
            unset(
                $props['fileAttachmentsUrl'],
                $props['fileAttachmentsMethod'],
                $props['fileAttachmentsAcceptedFileTypes'],
                $props['fileAttachmentsMaxSize'],
            );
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
     * One accessible name per button that this field's toolbar actually carries.
     * Scoped to the resolved set rather than to the whole vocabulary, so an editor
     * with three buttons ships three names instead of thirteen.
     *
     * @return array<string, string>
     */
    private function buttonTranslations(): array
    {
        $labels = [];

        foreach ($this->resolveToolbarButtons() as $group) {
            foreach ($group as $button) {
                $labels[$button] = $this->chrome('forms.markdown_'.$button);
            }
        }

        return $labels;
    }

    /**
     * The default toolbar, v5's five groups verbatim (verified at v5.7.6,
     * `MarkdownEditor::getDefaultToolbarButtons()`), with `attachFiles` present
     * only when attachments are, which is v5's own conditional.
     *
     * @return list<list<string>>
     */
    private function defaultToolbarButtons(): array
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
     * The toolbar after every modification, in v5's order: the declared (or
     * default) set, then disableAll, then the removals, then the restorations.
     * Emptied groups collapse so a separator never draws around nothing.
     *
     * @return list<list<string>>
     */
    private function resolveToolbarButtons(): array
    {
        $declared = $this->evaluate($this->toolbarButtons);

        $groups = $this->disableAllToolbarButtons
            ? []
            : $this->normalizeGroups(is_array($declared) ? $declared : $this->defaultToolbarButtons());

        $resolved = [];

        foreach ($groups as $group) {
            $kept = array_values(array_filter(
                $group,
                fn (string $button): bool => ! in_array($button, $this->disabledToolbarButtons, true),
            ));

            if ($kept !== []) {
                $resolved[] = $kept;
            }
        }

        // Restorations land in a group of their own, because a button that was
        // removed has no group left to go back to.
        $present = array_merge(...($resolved === [] ? [[]] : $resolved));

        $restored = array_values(array_filter(
            $this->enabledToolbarButtons,
            static fn (string $button): bool => ! in_array($button, $present, true),
        ));

        if ($restored !== []) {
            $resolved[] = $restored;
        }

        return $resolved;
    }

    /**
     * A closure-returned toolbar has not been through the construction guard, so
     * it is validated here on the way out rather than trusted.
     *
     * @param  array<array-key, mixed>  $groups
     * @return list<list<string>>
     */
    private function normalizeGroups(array $groups): array
    {
        $this->guardButtonGroups($groups, 'toolbarButtons');

        $normalized = [];

        foreach ($groups as $group) {
            /** @var array<array-key, string> $group */
            $normalized[] = array_values($group);
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $groups
     */
    private function guardButtonGroups(array $groups, string $setter): void
    {
        foreach ($groups as $group) {
            if (! is_array($group)) {
                throw new InvalidArgumentException(sprintf('%s() on the markdown editor "%s" takes a list of GROUPS, each of them a list of button names, because the grouping is what draws the toolbar separators.', $setter, $this->stateKey()));
            }

            $this->guardButtonNames($group, $setter);
        }
    }

    /**
     * @param  array<array-key, mixed>  $buttons
     */
    private function guardButtonNames(array $buttons, string $setter): void
    {
        foreach ($buttons as $button) {
            if (! is_string($button) || ! in_array($button, self::BUTTONS, true)) {
                throw new InvalidArgumentException(sprintf('%s() on the markdown editor "%s" names "%s", which is not one of the toolbar buttons [%s].', $setter, $this->stateKey(), is_string($button) ? $button : get_debug_type($button), implode(', ', self::BUTTONS)));
            }
        }
    }

    private function guardModifiable(string $setter): void
    {
        if ($this->toolbarButtons instanceof Closure) {
            throw new InvalidArgumentException(sprintf('You cannot use %s() when the toolbar buttons are returned from a closure: the modification has nothing to apply to until that closure resolves. Leave the buttons out of what the closure returns instead.', $setter));
        }
    }

    private function stateKey(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }
}
