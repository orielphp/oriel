<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The attachment surface both editors share, v5's HasFileAttachments. The application's endpoint
 * answers with a durable public URL (not an upload token), because a URL embedded in a document
 * must outlive the form. v5's disk, directory, visibility and save-callback setters are not
 * ported: they configure a write v5 performs itself, and here the application's controller
 * performs it. Private attachment delivery is therefore not built.
 */
trait HasFileAttachments
{
    /** v5's default accepted types. */
    public const array DEFAULT_ATTACHMENT_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** v5's default ceiling, in kilobytes. */
    public const int DEFAULT_ATTACHMENT_MAX_SIZE = 12288;

    private bool|Closure|null $fileAttachments = null;

    /**
     * Left alone, attachments follow the endpoint: fileAttachmentsUsing() turns them on, since an
     * attach button with nowhere to post is inert.
     */
    public function fileAttachments(bool|Closure $condition = true): static
    {
        $this->fileAttachments = $condition;

        return $this;
    }

    /**
     * Where the renderer POSTs an attachment; the application answers with the URL to embed.
     * Oriel's own, since v5 uses Livewire's upload channel.
     */
    public function fileAttachmentsUsing(string|Closure $url, string $method = 'post'): static
    {
        $this->prop('fileAttachmentsUrl', $url);

        return $this->propUnlessResolved('fileAttachmentsMethod', strtolower($method), 'post');
    }

    /**
     * Narrows the picker and refuses locally; validateFileAttachment() enforces.
     *
     * @param  list<string>|Closure  $types
     */
    public function fileAttachmentsAcceptedFileTypes(array|Closure $types): static
    {
        return $this->propUnlessResolved('fileAttachmentsAcceptedFileTypes', $types, self::DEFAULT_ATTACHMENT_TYPES);
    }

    /** In kilobytes, as in v5. */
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
     * The attachment boundary: the application's endpoint hands over the request and gets a file
     * to store or a ValidationException to return. The wire constraints are only an affordance, so
     * they are re-checked here. v5 returns null on failure, which looks like a successful upload
     * with no URL; this raises.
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

        $this->validateAttachedFile($file, $key);

        return $file;
    }

    /**
     * The field's declared type and size, checked on the server where the wire copies were only an
     * affordance.
     *
     * @throws ValidationException
     */
    protected function validateAttachedFile(UploadedFile $file, string $key = 'file'): void
    {
        if (! $this->hasFileAttachments()) {
            throw ValidationException::withMessages([
                $key => [__($this->attachmentMessageKey('attachments_unavailable'))],
            ]);
        }

        // Resolved: either constraint may be a closure, and a wrong answer must not drop its rule.
        $types = $this->evaluate($this->propValue('fileAttachmentsAcceptedFileTypes')) ?? self::DEFAULT_ATTACHMENT_TYPES;
        $maxSize = $this->evaluate($this->propValue('fileAttachmentsMaxSize')) ?? self::DEFAULT_ATTACHMENT_MAX_SIZE;

        $name = $this->propValue('name');
        $name = is_string($name) ? $name : '';
        $mimeTypes = is_array($types) ? array_values(array_filter($types, is_string(...))) : null;

        if ($mimeTypes === null || count($mimeTypes) !== count($types)) {
            throw new InvalidArgumentException(sprintf('fileAttachmentsAcceptedFileTypes() on the field "%s" must resolve to a list of mime type strings; it resolved to %s.', $name, get_debug_type($types)));
        }

        if (! is_int($maxSize)) {
            throw new InvalidArgumentException(sprintf('fileAttachmentsMaxSize() on the field "%s" must resolve to an int number of kilobytes; it resolved to %s.', $name, get_debug_type($maxSize)));
        }

        $rules = ['file', 'max:'.$maxSize];

        if ($mimeTypes !== []) {
            $rules[] = 'mimetypes:'.implode(',', $mimeTypes);
        }

        Validator::validate([$key => $file], [$key => $rules]);
    }

    /**
     * Every attachment prop, dropped together when attachments are off.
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

    /** Each editor keeps its own message wording. */
    abstract protected function attachmentMessageKey(string $suffix): string;
}
