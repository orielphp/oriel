<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * The `data-id` a stored attachment carries: its disk, path and visibility, encrypted, so a render
 * signs a URL only for a file this application stored. A reader can copy an id out of content they
 * can already see, never make one for a file they cannot.
 */
final class FileAttachmentId
{
    /** Binds the payload to this use, so no other encrypted value of the app decodes as one. */
    private const string PURPOSE = 'oriel-rich-attachment';

    public static function encode(string $disk, string $path, string $visibility): string
    {
        return Crypt::encryptString(json_encode(['o' => self::PURPOSE, 'd' => $disk, 'p' => $path, 'v' => $visibility], JSON_THROW_ON_ERROR));
    }

    /**
     * Null for anything this application did not issue, never an exception: the id is read out of
     * stored content, which holds whatever was posted.
     *
     * @return array{disk: string, path: string, visibility: string}|null
     */
    public static function decode(string $id): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($id), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($payload) || ($payload['o'] ?? null) !== self::PURPOSE) {
            return null;
        }

        ['d' => $disk, 'p' => $path, 'v' => $visibility] = $payload + ['d' => null, 'p' => null, 'v' => null];

        if (! is_string($disk) || ! is_string($path) || ! in_array($visibility, ['public', 'private'], true)) {
            return null;
        }

        return ['disk' => $disk, 'path' => $path, 'visibility' => $visibility];
    }
}
