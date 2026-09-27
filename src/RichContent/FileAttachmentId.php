<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use JsonException;

/**
 * The `data-id` a stored attachment carries: its disk, path and visibility, encrypted, so a render
 * signs a URL only for a file this application stored. A reader can copy an id out of content they
 * can already see, never make one for a file they cannot.
 *
 * Encrypted under a key derived from the application key for this purpose alone, not the key
 * itself: Laravel's `encrypted:json` casts store `Crypt::encryptString(json_encode(...))`, so a
 * reader who could shape and read one would otherwise hold a way to mint ids.
 */
final class FileAttachmentId
{
    /** Binds the payload to this use, so no other encrypted value of the app decodes as one. */
    private const string PURPOSE = 'oriel-rich-attachment';

    public static function encode(string $disk, string $path, string $visibility): string
    {
        return self::encrypter()->encryptString(json_encode(['o' => self::PURPOSE, 'd' => $disk, 'p' => $path, 'v' => $visibility], JSON_THROW_ON_ERROR));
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
            $payload = json_decode(self::encrypter()->decryptString($id), true, flags: JSON_THROW_ON_ERROR);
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

    /** The application's encrypter, its current and previous keys each derived for this purpose. */
    private static function encrypter(): Encrypter
    {
        /** @var Encrypter $application */
        $application = app('encrypter');
        $derive = static fn (string $key): string => substr(hash_hmac('sha256', self::PURPOSE, $key, true), 0, strlen($key));
        $cipher = config('app.cipher');

        return (new Encrypter($derive($application->getKey()), is_string($cipher) ? $cipher : 'aes-256-cbc'))
            ->previousKeys(array_map($derive, $application->getPreviousKeys()));
    }
}
