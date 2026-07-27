<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

/**
 * What the wire carries so a file can be RENDERED without a fetch (ADR-0042 U4a).
 *
 * This is the ADR-0031 D5 `selectedOptions` shape applied one field over: the
 * field's own value stays a single opaque string, and everything needed to draw
 * a filename beside it travels in a distinct prop. The upload endpoint returns
 * exactly this shape too, so a file the reader just uploaded and a file the
 * record already held render through one code path in the renderer.
 */
final readonly class UploadDescriptor
{
    public function __construct(
        /** The signed token. The field's value, and the only part the form submits. */
        public string $value,
        /** The original client filename, for display only. Never a storage path. */
        public string $name,
        /** Bytes. Null when the file has gone missing since it was written. */
        public ?int $size = null,
        /** The stored MIME type, which is what the renderer reads to decide it has an image. */
        public ?string $mime = null,
        /** A URL the renderer may link or preview, when the disk can produce one. */
        public ?string $url = null,
    ) {}

    /**
     * Canonical minimisation reaches here too: a null is never emitted, so a
     * descriptor for a file on a disk with no public URL is three keys, not five.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter(
            [
                'value' => $this->value,
                'name' => $this->name,
                'size' => $this->size,
                'mime' => $this->mime,
                'url' => $this->url,
            ],
            static fn (mixed $value): bool => $value !== null,
        );
    }
}
