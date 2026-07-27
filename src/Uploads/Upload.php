<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The upload token, and the only part of an upload Oriel owns (ADR-0042 U2/U3).
 *
 * The application owns the ROUTE, exactly as it owns the async options route
 * (ADR-0031 D1) and the cell-edit endpoint (ADR-0033 D2). What Oriel owns is the
 * FORMAT of the string that route hands back, and it owns it for one reason: a
 * field whose submitted value is a bare storage path is a path-injection bug
 * waiting for its first forged request, and "the file exists on the disk" is not
 * the same claim as "this reader uploaded it". A signed token makes the two the
 * same claim, and makes the security pin something a test can hold rather than
 * something the documentation asks an author to remember.
 *
 * A token has two kinds and one lifecycle:
 *
 * - `pending` — bytes that arrived at the app's endpoint and were written to the
 *   temporary store. Claiming one MOVES it to its final home.
 * - `retained` — a file the record already points at, minted while rendering an
 *   edit form so an unchanged field submits something the same rule can verify.
 *   Claiming one is a no-op that returns the path it already had.
 *
 * Both are bound to the field they were minted for, so a token issued for an
 * avatar cannot be replayed into an attachments field on another form.
 */
final class Upload
{
    /** Payload keys are short because the token is base64 of ciphertext and rides in form state. */
    private const KIND_PENDING = 'p';

    private const KIND_RETAINED = 'r';

    /** The two visibilities a descriptor's URL can be built for. Filament's own vocabulary. */
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    /**
     * Receives a file at the application's own endpoint and parks it in the
     * temporary store. The caller validates the file FIRST: this method stores
     * what it is given and says nothing about whether it should have been given
     * it, which is the boundary ADR-0033 D2 draws in the same place.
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
     * Mints the token an edit form carries for a file the record already holds.
     * No expiry: the file is not garbage waiting to be claimed, it is the record's
     * current value, and a form left open over lunch must still submit.
     */
    public static function retain(string $disk, string $path, string $field, string $visibility = self::VISIBILITY_PUBLIC): UploadDescriptor
    {
        $filesystem = Storage::disk($disk);

        return new UploadDescriptor(
            value: self::encode([
                'k' => self::KIND_RETAINED,
                'd' => $disk,
                'p' => $path,
                'n' => basename($path),
                'f' => $field,
            ]),
            name: basename($path),
            size: $filesystem->exists($path) ? $filesystem->size($path) : null,
            mime: $filesystem->exists($path) ? $filesystem->mimeType($path) ?: null : null,
            url: self::urlFor($disk, $path, $visibility),
        );
    }

    /**
     * Turns a submitted token into the path the record should store. A pending
     * token's file moves out of the temporary store and stops being sweepable; a
     * retained token's file is already where it belongs and is returned as is, so
     * a form submitted with an unchanged file writes no bytes and costs nothing.
     *
     * Throws when the token is forged, expired, bound to another field, or names
     * a file that has gone. A caller that validated with the SignedUpload rule
     * has already been told; this is the second gate rather than the first.
     */
    public static function claim(string $token, string $field, string $disk, string $directory = ''): string
    {
        $payload = self::verify($token, $field);

        if ($payload === null) {
            throw new InvalidArgumentException('This upload token is not valid for the ['.$field.'] field.');
        }

        if ($payload['k'] === self::KIND_RETAINED) {
            return $payload['p'];
        }

        $source = Storage::disk($payload['d']);

        if (! $source->exists($payload['p'])) {
            throw new InvalidArgumentException('The uploaded file for ['.$field.'] is no longer in the temporary store.');
        }

        $target = trim(trim($directory, '/').'/'.self::storageName($payload['n']), '/');

        // Same disk is the common case and a rename beats a read-and-write, which
        // is the same reasoning behind Filament's own moveFiles().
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
     * The decoded payload when the token is authentic, unexpired, and bound to
     * this field; null otherwise. A `multiple()` field validates under a dotted
     * attribute (`attachments.0`), so the index is stripped before the binding is
     * compared: the binding is to the FIELD, never to a position in it.
     *
     * @return array{k: string, d: string, p: string, n: string, f: string, e?: int}|null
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

    /** Strips a trailing array index, so `attachments.2` binds against `attachments`. */
    public static function baseField(string $attribute): string
    {
        return (string) preg_replace('/\.\d+$/', '', $attribute);
    }

    /**
     * Deletes every pending upload older than the configured TTL, returning how
     * many went. It sweeps by modified time rather than by reading tokens,
     * because the token lives in the reader's form state and the store holds only
     * files: a file older than the TTL is one whose token can no longer be
     * claimed, so the two agree by construction rather than by lookup.
     *
     * This is the one place Oriel goes past Filament v5 rather than beside it.
     * Livewire's local-disk cleanup runs opportunistically inside the NEXT
     * successful upload and ships no command at all, so an application whose
     * uploads go quiet keeps its garbage indefinitely. A command the host
     * schedules has no such dependency on traffic.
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
     * A stored file keeps its extension and loses its name. The original name
     * travels in the descriptor for display; letting it reach the filesystem is
     * how a path separator or a double extension gets a second chance.
     */
    private static function storageName(string $originalName): string
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        return Str::random(40).($extension === '' ? '' : '.'.$extension);
    }

    /** @param array<string, mixed> $payload */
    private static function encode(array $payload): string
    {
        return Crypt::encryptString((string) json_encode($payload));
    }

    /**
     * Authenticity comes from the encrypter's own MAC, so a tampered token fails
     * to decrypt rather than decrypting to something attacker-chosen. A malformed
     * token is a null, never an exception: this runs inside a validation rule.
     *
     * @return array{k: string, d: string, p: string, n: string, f: string, e?: int}|null
     */
    private static function decode(string $token): ?array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true);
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

        /** @var array{k: string, d: string, p: string, n: string, f: string, e?: int} $decoded */
        return $decoded;
    }

    /**
     * The URL a descriptor carries so the renderer can link or preview a stored
     * file with no fetch of its own.
     *
     * A private disk has no permanent URL to give, so it is asked for a signed
     * temporary one instead. That is the whole reason visibility() exists beside
     * disk(): without it a private-disk descriptor arrived with no URL at all and
     * the renderer had nothing to draw a thumbnail from, which made the preview a
     * public-disk-only feature by accident rather than by decision.
     *
     * A temporary URL expires while a retained token does not, deliberately: the
     * token is the record's value and must still submit after a long lunch, but a
     * preview link is display only, and a stale one is a broken image rather than
     * a broken form.
     */
    private static function urlFor(string $disk, string $path, string $visibility = self::VISIBILITY_PUBLIC): ?string
    {
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($path)) {
            return null;
        }

        // A disk that cannot produce the asked-for URL throws rather than
        // returning null, and an absent preview is not an error worth failing a
        // render over. A local disk with no temporary-URL support lands here.
        try {
            return $visibility === self::VISIBILITY_PRIVATE
                ? $filesystem->temporaryUrl($path, now()->addMinutes(self::previewTtlMinutes()))
                : $filesystem->url($path);
        } catch (\RuntimeException) {
            return null;
        }
    }

    /**
     * How long a private-disk preview URL stays valid. Defaults to the upload
     * TTL rather than inventing a second number, and is separately configurable
     * because the two answer different questions: one bounds unclaimed garbage,
     * the other bounds a link already in a reader's page.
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
