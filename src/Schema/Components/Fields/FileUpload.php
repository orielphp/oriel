<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Uploads\Upload;
use Oriel\Oriel\Uploads\UploadDescriptor;

/**
 * A file upload field (ADR-0042).
 *
 * The wire value is a STRING: the signed token the application's upload
 * endpoint minted (U1 option a). It is never bytes, and the protocol never
 * learns about bytes, which is the whole of why this field needed a record of
 * its own rather than a fourteenth entry in the field wave. A multiple() field
 * holds an array of those strings under the ADR-0027 D1 compound contract.
 *
 * The transport was elected over a multipart form submit with the alternative's
 * cost measured rather than guessed: Inertia converts the WHOLE payload to
 * FormData the moment any File appears anywhere in it, and in that encoding an
 * empty array or object vanishes from the request entirely, false becomes "0",
 * null becomes "", a PUT or PATCH form stops working because PHP populates no
 * $_FILES, and Precognition either strips the file or re-uploads it on every
 * blur. A token keeps every one of those guarantees intact.
 *
 * The field carries no validation rules on the wire (ADR-0005 stands). The
 * application validates the FILE at its own upload endpoint before storing, and
 * validates the TOKEN in its FormRequest with the shipped SignedUpload rule. The
 * constraints below are the browser-side affordance and the endpoint's own
 * reference, in the same spirit as required(): they narrow the file picker and
 * they refuse a file locally before a pointless round trip, and they are not the
 * enforcement.
 */
final class FileUpload extends Field
{
    /**
     * The app-owned endpoint the renderer POSTs a file to (ADR-0042 U2 option a).
     * Required: a FileUpload with no endpoint is a control that cannot do the one
     * thing it exists for, so this fails at serialization rather than rendering
     * an inert drop zone. The same posture as ADR-0033's editable columns, where
     * a missing endpoint means read-only, arrives here as a refusal instead,
     * because a read-only upload field has no meaning.
     *
     * The app owns the route, its middleware, and its authorization. Nothing
     * about this prop creates trust; the token the endpoint returns is what the
     * FormRequest then verifies.
     */
    public function uploadUrl(string|Closure $url): static
    {
        return $this->prop('uploadUrl', $url);
    }

    /**
     * Array state under the ADR-0027 D1 compound contract: the renderer seeds
     * [], an empty array default is never emitted, errorsFor aggregates dotted
     * child errors (`attachments.1`) under the one field, and reset restores the
     * whole array. Filament's own name and default.
     */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /** Filament's maxFiles(). Meaningful only on a multiple() field, guarded below. */
    public function maxFiles(int|Closure $count): static
    {
        return $this->prop('maxFiles', $count);
    }

    /** Filament's minFiles(). Meaningful only on a multiple() field, guarded below. */
    public function minFiles(int|Closure $count): static
    {
        return $this->prop('minFiles', $count);
    }

    /**
     * Filament's acceptedFileTypes(), a list of MIME types. It reaches the file
     * picker's accept attribute and the renderer's pre-flight refusal; the
     * endpoint validates the same set for real.
     *
     * @param  array<array-key, mixed>|Closure  $types
     */
    public function acceptedFileTypes(array|Closure $types): static
    {
        return $this->propUnlessResolved('acceptedFileTypes', $types, []);
    }

    /** Filament's image(): the accept shorthand for every image type. */
    public function image(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('image', $condition, false);
    }

    /** Filament's maxSize(), in KILOBYTES, matching v5's unit exactly. */
    public function maxSize(int|Closure $kilobytes): static
    {
        return $this->prop('maxSize', $kilobytes);
    }

    /** Filament's minSize(), in kilobytes. */
    public function minSize(int|Closure $kilobytes): static
    {
        return $this->prop('minSize', $kilobytes);
    }

    /**
     * ADR-0029 fill, and the half of the edit-value guarantee that lives in PHP
     * (ADR-0042 U4a). A record holds a storage path, not a token, so filling
     * mints a RETAINED token for it: the form then submits something the same
     * SignedUpload rule verifies whether the reader changed the file or not, and
     * an unchanged submit costs no bytes. The descriptor rides beside it so the
     * renderer draws the filename with zero fetches, which is the ADR-0031 D5
     * guarantee applied to files.
     *
     * A field with no disk() cannot resolve a path into a token, so a fill on one
     * is ignored rather than guessed at.
     */
    protected function fillDefault(mixed $value): void
    {
        $disk = $this->resolvedDisk();
        $name = $this->fieldName();

        if ($disk === null || $name === null) {
            return;
        }

        $visibility = $this->resolvedVisibility();

        if (is_string($value) && $value !== '') {
            $this->applyDescriptors([Upload::retain($disk, $value, $name, $visibility)]);

            return;
        }

        if (is_array($value) && array_is_list($value)) {
            $paths = array_values(array_filter($value, static fn (mixed $path): bool => is_string($path) && $path !== ''));

            /** @var list<string> $paths */
            $this->applyDescriptors(array_map(
                static fn (string $path): UploadDescriptor => Upload::retain($disk, $path, $name, $visibility),
                $paths,
            ));
        }
    }

    /**
     * The disk a stored value is read from when rendering it. Filament's name,
     * and here it is a DISPLAY concern only: where a claimed file finally lands
     * is the application's decision at claim time, because the application owns
     * the handler.
     */
    public function disk(string $disk): static
    {
        return $this->prop('disk', $disk);
    }

    /**
     * disk()'s sibling, and Filament's own name. It says how a stored file's URL
     * has to be built, which is the difference between a private-disk descriptor
     * that can render a thumbnail and one that arrives with no URL at all.
     *
     * Like disk(), this is a DISPLAY concern: it does not set the visibility of
     * anything, because the application's claim handler is what writes the file
     * and therefore what decides where and how it lands. It tells Oriel what the
     * disk will answer to, not what to ask it to become.
     *
     * The default is omitted from the wire, so only a declared private() shows up.
     */
    public function visibility(string $visibility): static
    {
        if (! in_array($visibility, [Upload::VISIBILITY_PUBLIC, Upload::VISIBILITY_PRIVATE], true)) {
            throw new InvalidArgumentException('visibility() accepts \''.Upload::VISIBILITY_PUBLIC.'\' or \''.Upload::VISIBILITY_PRIVATE.'\', not \''.$visibility.'\'.');
        }

        return $this->propUnless('visibility', $visibility, Upload::VISIBILITY_PUBLIC);
    }

    /**
     * Seeds the field from descriptors the application resolved itself, for the
     * case fillDefault cannot serve: a record whose file lives somewhere only the
     * application can name.
     *
     * @param  list<UploadDescriptor>  $files
     */
    public function files(array $files): static
    {
        $this->applyDescriptors($files);

        return $this;
    }

    /** @param list<UploadDescriptor> $descriptors */
    private function applyDescriptors(array $descriptors): void
    {
        if ($descriptors === []) {
            return;
        }

        $values = array_map(static fn (UploadDescriptor $file): string => $file->value, $descriptors);

        $this->prop('default', $this->isMultiple() ? $values : $values[0]);
        $this->prop('files', array_map(
            static fn (UploadDescriptor $file): array => $file->toArray(),
            $descriptors,
        ));
    }

    protected function type(): string
    {
        return 'file-upload';
    }

    /**
     * The remove control, the drop zone, and the progress region have no author
     * setter, so their chrome rides the translations bag (ADR-0014 D3). The two
     * refusal messages are interpolated client side, because the numbers they
     * name are the props above rather than anything the server knows at render
     * time about the file a reader has not chosen yet.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (! array_key_exists('uploadUrl', $props) || $props['uploadUrl'] === '') {
            throw new InvalidArgumentException('FileUpload::make(\''.($this->fieldName() ?? '').'\') requires uploadUrl(): the application owns the upload route, and a field with no endpoint cannot accept a file.');
        }

        $multiple = ($props['multiple'] ?? false) === true;

        foreach (['maxFiles', 'minFiles'] as $key) {
            if (! $multiple && array_key_exists($key, $props)) {
                throw new InvalidArgumentException($key.'() applies to a multiple() upload; a single-file field accepts exactly one by construction.');
            }
        }

        $props['translations'] = [
            'browse' => $this->chrome('forms.file_upload_browse'),
            'drop' => $this->chrome('forms.file_upload_drop'),
            'remove' => $this->chrome('forms.file_upload_remove'),
            'uploading' => $this->chrome('forms.file_upload_uploading'),
            'cancel' => $this->chrome('forms.file_upload_cancel'),
            'failed' => $this->chrome('forms.file_upload_failed'),
            'too_large' => $this->chrome('forms.file_upload_too_large'),
            'wrong_type' => $this->chrome('forms.file_upload_wrong_type'),
            'too_many' => $this->chrome('forms.file_upload_too_many'),
        ];

        return $props;
    }

    /**
     * Read from the stored props rather than through resolveProps(), which
     * validates and would both recurse and throw while a fill is still in
     * progress. A closure-valued multiple() is evaluated here so a fill lands on
     * the right shape; that is the one prop a fill cannot defer.
     */
    private function isMultiple(): bool
    {
        return $this->evaluate($this->propValue('multiple')) === true;
    }

    private function resolvedVisibility(): string
    {
        return $this->propValue('visibility') === Upload::VISIBILITY_PRIVATE
            ? Upload::VISIBILITY_PRIVATE
            : Upload::VISIBILITY_PUBLIC;
    }

    private function resolvedDisk(): ?string
    {
        $disk = $this->evaluate($this->propValue('disk'));

        return is_string($disk) && $disk !== '' ? $disk : null;
    }

    private function fieldName(): ?string
    {
        $name = $this->propValue('name');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
