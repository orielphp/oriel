<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The attachment surface both editor fields share (ADR-0057), under Filament's own
 * name for it (`Filament\Forms\Components\Concerns\HasFileAttachments`, used by
 * both editors, verified at v5.7.6).
 *
 * THE URL CONTRACT IS ADR-0056 D3's, UNCHANGED, and ADR-0057 D4 inherited it
 * rather than reshaping it: the application owns the endpoint, and it answers with
 * a DURABLE PUBLIC URL rather than an ADR-0042 token. The reason is the same for
 * both editors and it is v5's own — a token is field-bound, TTL'd and resolved
 * when the form submits, whereas a URL embedded in a document has to outlive the
 * form and resolve in any renderer that later displays it.
 *
 * WHAT v5 CONFIGURES THAT THIS DOES NOT: `fileAttachmentsDisk()`,
 * `fileAttachmentsDirectory()`, `getFileAttachmentUrlUsing()`,
 * `saveUploadedFileAttachmentUsing()` and `fileAttachmentsVisibility()`. All five
 * configure a WRITE that v5 performs inside its own Livewire lifecycle. Oriel does
 * not perform that write (ADR-0042 U2 gives the endpoint to the application), so
 * the application's own controller is all five of them. That is the rule-10 line
 * rather than a gap, and ADR-0057 records the one real consequence: private
 * attachment delivery, which v5 builds on `fileAttachmentsVisibility()` plus a
 * render-time `src` rewrite, is filed rather than shipped.
 */
trait HasFileAttachments
{
    /** v5's default accepted types for an editor attachment, verified at v5.7.6. */
    public const array DEFAULT_ATTACHMENT_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** v5's default attachment ceiling, in kilobytes, verified at v5.7.6. */
    public const int DEFAULT_ATTACHMENT_MAX_SIZE = 12288;

    private bool|Closure|null $fileAttachments = null;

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
     * THE ATTACHMENT BOUNDARY, the twin of `Table::validateReorder()`: the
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
                $key => [__($this->attachmentMessageKey('attachments_unavailable'))],
            ]);
        }

        $file = $request->file($key);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                $key => [__($this->attachmentMessageKey('attachment_missing'))],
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

    /**
     * Every attachment prop, dropped together when attachments are off so the
     * adapter never has to ask two questions to answer one.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withoutAttachmentPropsWhenOff(array $props): array
    {
        if ($this->hasFileAttachments()) {
            return $props;
        }

        unset(
            $props['fileAttachmentsUrl'],
            $props['fileAttachmentsMethod'],
            $props['fileAttachmentsAcceptedFileTypes'],
            $props['fileAttachmentsMaxSize'],
        );

        return $props;
    }

    /**
     * The translation key for one attachment refusal. Each editor keeps its own
     * wording, so extracting the mechanism did not renumber anyone's messages.
     */
    abstract protected function attachmentMessageKey(string $suffix): string;
}
