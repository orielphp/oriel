<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Support\PurposeEncrypter;

/**
 * The upload token, the only part of an upload Oriel owns. The application owns the route, as it
 * owns the async options route and the cell-edit endpoint; Oriel owns the format of the string
 * that route returns. A bare storage path as a field's value is a path-injection bug waiting for
 * its first forged request, and "the file exists on the disk" is not "this reader uploaded it". A
 * signed token makes those one claim, testable rather than documented.
 *
 * A token has two kinds. `pending`: bytes that arrived at the app's endpoint and were written to
 * the temporary store; claiming one moves it to its final home. `retained`: a file the record
 * already points at, minted while rendering an edit form so an unchanged field submits something
 * the same rule verifies; claiming one returns the path it had.
 *
 * Both are bound to the field they were minted for, so an avatar's token cannot be replayed into
 * an attachments field on another form. A retained token minted for a record also names it, and
 * claim() refuses it for another record, and for none, so the caller says which record it writes.
 */
final class Upload
{
    /**
     * Binds the token to this use, so no other encrypted value of the application decrypts as one.
     */
    private const string PURPOSE = 'oriel-upload-token';

    /** Payload keys are short because the token is base64 of ciphertext and rides in form state. */
    private const KIND_PENDING = 'p';

    private const KIND_RETAINED = 'r';

    /** The two visibilities a descriptor's URL can be built for, v5's vocabulary. */
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    /**
     * Receives a file at the application's endpoint and parks it in the temporary store. The
     * caller validates the file first: this stores what it is given and says nothing about whether
     * it should have been.
     */
    public static function receive(UploadedFile $file, string $field): UploadDescriptor
    {
        $disk = self::temporaryDisk();
        $directory = self::temporaryDirectory();

        $path = $file->store($directory, $disk);

        if (! is_string($path) || $path === '') {
            throw new InvalidArgumentException('The upload could not be written to the temporary store.');
        }

        $name = $file->getClientOriginalName();

        return new UploadDescriptor(
            value: self::encode([
                'k' => self::KIND_PENDING,
                'd' => $disk,
                'p' => $path,
                'n' => $name,
                'f' => $field,
                'e' => self::expiry(),
            ]),
            name: $name,
            size: $file->getSize() === false ? null : $file->getSize(),
            mime: $file->getMimeType(),
        );
    }

    /**
     * Mints the token an edit form carries for a file the record already holds. No expiry: the
     * file is the record's current value, and a form left open over lunch must still submit. The
     * record, when given, is named in the token (its morph class and key).
     */
    public static function retain(string $disk, string $path, string $field, string $visibility = self::VISIBILITY_PUBLIC, ?Model $record = null): UploadDescriptor
    {
        $filesystem = Storage::disk($disk);
        $owner = $record === null ? null : self::ownerOf($record);

        return new UploadDescriptor(
            value: self::encode([
                'k' => self::KIND_RETAINED,
                'd' => $disk,
                'p' => $path,
                'n' => basename($path),
                'f' => $field,
                ...($owner === null ? [] : ['o' => $owner]),
            ]),
            name: basename($path),
            size: $filesystem->exists($path) ? $filesystem->size($path) : null,
            mime: $filesystem->exists($path) ? $filesystem->mimeType($path) ?: null : null,
            url: self::urlFor($disk, $path, $visibility),
        );
    }

    /**
     * Turns a submitted token into the path the record should store. A pending token's file moves
     * out of the temporary store and stops being sweepable; a retained token's file is returned as
     * is, so an unchanged file writes no bytes.
     *
     * Throws when the token is forged, expired, bound to another field, or names a file that has
     * gone. A caller that validated with SignedUpload has already been told; this is the second
     * gate. A retained token minted for a record is refused for another record, and for none:
     * `$record` is the one the caller writes, so pass it wherever the claim saves onto a record,
     * since the token alone cannot know where it was posted. A token minted with no record (a
     * create form's, one in a repeater item that is not a relationship, or one made by hand) names
     * none and is claimed for any record or none.
     */
    public static function claim(string $token, string $field, string $disk, string $directory = '', ?Model $record = null): string
    {
        $payload = self::verify($token, $field);

        if ($payload === null) {
            throw new InvalidArgumentException('This upload token is not valid for the ['.$field.'] field.');
        }

        if ($payload['k'] === self::KIND_RETAINED) {
            if (isset($payload['o'])) {
                if ($record === null) {
                    throw new InvalidArgumentException('This upload token names a record, and the claim for the ['.$field.'] field passes none. Pass the record you save onto as the fifth argument of Upload::claim().');
                }

                if ($payload['o'] !== self::ownerOf($record)) {
                    throw new InvalidArgumentException('This upload token was minted for another record than the one the ['.$field.'] field is saved on.');
                }
            }

            return $payload['p'];
        }

        $source = Storage::disk($payload['d']);

        if (! $source->exists($payload['p'])) {
            throw new InvalidArgumentException('The uploaded file for ['.$field.'] is no longer in the temporary store.');
        }

        $target = trim(trim($directory, '/').'/'.self::storageName($payload['p']), '/');

        // Same disk is the common case, and a rename beats a read and write, as in v5.
        if ($payload['d'] === $disk) {
            $source->move($payload['p'], $target);

            return $target;
        }

        $stream = $source->readStream($payload['p']);

        if ($stream === null) {
            throw new InvalidArgumentException('The uploaded file for ['.$field.'] could not be read.');
        }

        Storage::disk($disk)->writeStream($target, $stream);
        $source->delete($payload['p']);

        return $target;
    }

    /**
     * The decoded payload when the token is authentic, unexpired and bound to this field; null
     * otherwise. A `multiple()` field validates under a dotted attribute (`attachments.0`), so the
     * index is stripped first: the binding is to the field, never a position in it.
     *
     * @return array{k: string, d: string, p: string, n: string, f: string, e?: int, o?: string}|null
     */
    public static function verify(string $token, string $field): ?array
    {
        $payload = self::decode($token);

        if ($payload === null) {
            return null;
        }

        if ($payload['f'] !== self::baseField($field)) {
            return null;
        }

        if (isset($payload['e']) && $payload['e'] < now()->getTimestamp()) {
            return null;
        }

        return $payload;
    }

    /** Whether the token is an authentic retained one for this field: a file the record already holds, which expires never and moves no bytes when claimed. */
    public static function isRetained(string $token, string $field): bool
    {
        return (self::verify($token, $field)['k'] ?? null) === self::KIND_RETAINED;
    }

    /** The record as a token names it: its morph class and key. */
    private static function ownerOf(Model $record): ?string
    {
        $key = $record->getKey();

        return is_scalar($key) ? $record->getMorphClass().':'.$key : null;
    }

    /** Strips a trailing array index, so `attachments.2` binds against `attachments`. */
    public static function baseField(string $attribute): string
    {
        return (string) preg_replace('/\.\d+$/', '', $attribute);
    }

    /**
     * Deletes every pending upload older than the configured TTL, returning how many. It sweeps by
     * modified time rather than reading tokens, because the token lives in the reader's form state
     * and the store holds only files: a file older than the TTL has a token that can no longer be
     * claimed, so the two agree by construction.
     */
    public static function prune(): int
    {
        $disk = self::temporaryDisk();
        $directory = self::temporaryDirectory();
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($directory)) {
            return 0;
        }

        $cutoff = now()->getTimestamp() - (self::ttlMinutes() * 60);
        $deleted = 0;

        foreach ($filesystem->allFiles($directory) as $path) {
            if ($filesystem->lastModified($path) > $cutoff) {
                continue;
            }

            $filesystem->delete($path);
            $deleted++;
        }

        return $deleted;
    }

    /**
     * A new random name with the temporary copy's extension, which `store()` derived from the
     * file's content. The reader's own name travels in the descriptor for display only: its
     * extension is theirs to choose, and a sniffed PNG stored as `.html` is a page on a public
     * disk.
     */
    private static function storageName(string $temporaryPath): string
    {
        $extension = strtolower(pathinfo($temporaryPath, PATHINFO_EXTENSION));

        return Str::random(40).($extension === '' ? '' : '.'.$extension);
    }

    /** @param array<string, mixed> $payload */
    private static function encode(array $payload): string
    {
        return PurposeEncrypter::for(self::PURPOSE)->encryptString((string) json_encode($payload));
    }

    /**
     * Authenticity comes from the encrypter's MAC, so a tampered token fails to decrypt rather
     * than decrypting to something attacker-chosen. A malformed token is a null, never an
     * exception, since this runs inside a validation rule.
     *
     * @return array{k: string, d: string, p: string, n: string, f: string, e?: int, o?: string}|null
     */
    private static function decode(string $token): ?array
    {
        try {
            $decoded = json_decode(PurposeEncrypter::for(self::PURPOSE)->decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        foreach (['k', 'd', 'p', 'n', 'f'] as $key) {
            if (! isset($decoded[$key]) || ! is_string($decoded[$key])) {
                return null;
            }
        }

        /** @var array{k: string, d: string, p: string, n: string, f: string, e?: int, o?: string} $decoded */
        return $decoded;
    }

    /**
     * The URL a descriptor carries so the renderer can link or preview a stored file without a
     * fetch. A private disk has no permanent URL, so it is asked for a signed temporary one, which
     * is why visibility() exists beside disk(). The temporary URL expires while a retained token
     * does not: the token is the record's value and must submit after a long lunch, but a stale
     * preview link is only a broken image.
     */
    private static function urlFor(string $disk, string $path, string $visibility = self::VISIBILITY_PUBLIC): ?string
    {
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($path)) {
            return null;
        }

        // A disk that cannot produce the URL throws rather than returning null, and an absent
        // preview is not worth failing a render over. A local disk with no temporary-URL support
        // lands here.
        try {
            return $visibility === self::VISIBILITY_PRIVATE
                ? $filesystem->temporaryUrl($path, now()->addMinutes(self::previewTtlMinutes()))
                : $filesystem->url($path);
        } catch (\RuntimeException) {
            return null;
        }
    }

    /**
     * How long a private-disk preview URL stays valid. Defaults to the upload TTL, and is
     * separately configurable because the two answer different questions: one bounds unclaimed
     * garbage, the other a link already in a reader's page.
     */
    private static function previewTtlMinutes(): int
    {
        $ttl = self::config('preview_ttl', null);

        return is_int($ttl) && $ttl > 0 ? $ttl : self::ttlMinutes();
    }

    private static function temporaryDirectory(): string
    {
        $directory = self::config('directory', 'oriel-tmp');

        return is_string($directory) && $directory !== '' ? trim($directory, '/') : 'oriel-tmp';
    }

    private static function temporaryDisk(): string
    {
        $disk = self::config('disk', null);

        if (is_string($disk) && $disk !== '') {
            return $disk;
        }

        $default = config('filesystems.default', 'local');

        return is_string($default) && $default !== '' ? $default : 'local';
    }

    private static function ttlMinutes(): int
    {
        $ttl = self::config('ttl', 60);

        return is_int($ttl) && $ttl > 0 ? $ttl : 60;
    }

    private static function expiry(): int
    {
        return now()->getTimestamp() + (self::ttlMinutes() * 60);
    }

    private static function config(string $key, mixed $default): mixed
    {
        return config('oriel.uploads.'.$key, $default);
    }
}
