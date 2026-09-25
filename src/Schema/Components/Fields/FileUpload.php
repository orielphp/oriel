<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Uploads\Upload;
use Oriel\Oriel\Uploads\UploadDescriptor;

/**
 * The wire value is a string: the signed token the application's upload endpoint minted (an array
 * of them under multiple()). A token rather than a multipart submit, because Inertia converts the
 * whole payload to FormData once a File appears, which drops empty arrays, stringifies booleans
 * and nulls, breaks PUT/PATCH and fights Precognition. The endpoint validates the file and the
 * FormRequest validates the token (SignedUpload); the constraints here only narrow the picker and
 * refuse locally.
 */
final class FileUpload extends Field
{
    /**
     * Required: without an endpoint the field cannot do its one job, so serialization fails. The
     * app owns the route and its authorization; the returned token is what the FormRequest
     * verifies.
     */
    public function uploadUrl(string|Closure $url): static
    {
        return $this->prop('uploadUrl', $url);
    }

    /**
     * Array state: the renderer seeds [], dotted child errors (`attachments.1`) aggregate under
     * the field, and reset restores the whole array.
     */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /** Only on a multiple() field. */
    public function maxFiles(int|Closure $count): static
    {
        return $this->prop('maxFiles', $count);
    }

    /** Only on a multiple() field. */
    public function minFiles(int|Closure $count): static
    {
        return $this->prop('minFiles', $count);
    }

    /**
     * MIME types for the picker's accept attribute and the renderer's pre-flight refusal; the
     * endpoint validates for real.
     *
     * @param  array<array-key, mixed>|Closure  $types
     */
    public function acceptedFileTypes(array|Closure $types): static
    {
        return $this->propUnlessResolved('acceptedFileTypes', $types, []);
    }

    public function image(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('image', $condition, false);
    }

    /** In kilobytes, as in v5. */
    public function maxSize(int|Closure $kilobytes): static
    {
        return $this->prop('maxSize', $kilobytes);
    }

    /** In kilobytes. */
    public function minSize(int|Closure $kilobytes): static
    {
        return $this->prop('minSize', $kilobytes);
    }

    /**
     * Fill: a record holds a storage path, so a retained token is minted for it, letting an
     * unchanged submit pass SignedUpload with no bytes sent. The descriptor rides beside it so the
     * filename renders with no fetch. Ignored without a disk().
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

    /** A display concern: where a claimed file lands is the application's claim handler's decision. */
    public function disk(string $disk): static
    {
        return $this->prop('disk', $disk);
    }

    /**
     * A display concern like disk(): it says how to build a stored file's URL (a private disk gets
     * a signed one) and sets nothing. Only private() crosses the wire.
     */
    public function visibility(string $visibility): static
    {
        if (! in_array($visibility, [Upload::VISIBILITY_PUBLIC, Upload::VISIBILITY_PRIVATE], true)) {
            throw new InvalidArgumentException('visibility() accepts \''.Upload::VISIBILITY_PUBLIC.'\' or \''.Upload::VISIBILITY_PRIVATE.'\', not \''.$visibility.'\'.');
        }

        return $this->propUnless('visibility', $visibility, Upload::VISIBILITY_PUBLIC);
    }

    /**
     * For a record whose file only the application can locate.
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
     * The remove, drop-zone and progress chrome rides the translations bag; the refusal messages
     * interpolate client side from the props.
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
     * Read from stored props: resolveProps() would recurse and throw mid-fill. A closure
     * multiple() is evaluated so the fill lands on the right shape.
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
}
