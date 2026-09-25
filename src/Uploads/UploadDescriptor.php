<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

/**
 * What the wire carries so a file can be rendered without a fetch, the `selectedOptions` pattern
 * applied to uploads: the field's value stays an opaque string, and what draws a filename beside
 * it travels in a separate prop. The upload endpoint returns this shape too, so a just-uploaded
 * file and a file the record held render through one path.
 */
final readonly class UploadDescriptor
{
    public function __construct(
        /** The signed token. The field's value, and the only part the form submits. */
        public string $value,
        /** The original client filename, for display only. Never a storage path. */
        public string $name,
        public ?int $size = null,
        /** The stored MIME type, which tells the renderer it has an image. */
        public ?string $mime = null,
        /** A URL the renderer may link or preview, when the disk can produce one. */
        public ?string $url = null,
    ) {}

    /**
     * A null is never emitted, so a descriptor for a file on a disk with no public URL is three
     * keys, not five.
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
