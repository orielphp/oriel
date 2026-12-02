<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Oriel\Oriel\Uploads\Rules\SignedUpload;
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
    use HasExtraInputAttributes;
    use HasPlaceholder;

    private const PANEL_LAYOUTS = ['integrated', 'compact', 'circle', 'compact circle', 'grid'];

    private const RESIZE_MODES = ['cover', 'contain', 'force'];

    private const EDITOR_VIEWPORT_PARENT_WIDTH = 360;

    private ?string $uploadBinding = null;

    private ?Model $retainedFor = null;

    /** @var list<string> */
    private array $descriptorValues = [];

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
        return $this->propUnlessResolved('multiple', $condition, false)->shapeDescriptorDefault();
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
    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        $disk = $this->resolvedDisk();
        $name = $this->fieldName();

        if ($disk === null || $name === null) {
            return;
        }

        $visibility = $this->resolvedVisibility();
        $record = $this->retainedFor;

        if (is_string($value) && $value !== '') {
            $this->applyDescriptors([Upload::retain($disk, $value, $name, $visibility, $record)]);

            return;
        }

        if (is_array($value) && array_is_list($value)) {
            $paths = array_values(array_filter($value, static fn (mixed $path): bool => is_string($path) && $path !== ''));

            /** @var list<string> $paths */
            $this->applyDescriptors(array_map(
                static fn (string $path): UploadDescriptor => Upload::retain($disk, $path, $name, $visibility, $record),
                $paths,
            ));
        }
    }

    /**
     * The record the form fills this field from, set by the form before it fills, so the retained
     * token it mints names that record.
     *
     * @internal
     */
    public function retainedFor(?Model $record): static
    {
        $this->retainedFor = $record;

        return $this;
    }

    /** A square, circular, 500 pixel image picker, as v5's avatar() sets. */
    public function avatar(): static
    {
        return $this->image()
            ->imageAspectRatio('1:1')
            ->automaticallyResizeImagesMode('cover')
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->automaticallyCropImagesToAspectRatio()
            ->automaticallyResizeImagesToHeight(500)
            ->automaticallyResizeImagesToWidth(500)
            ->panelLayout('compact circle')
            ->prop('avatar', true);
    }

    /** A CSS length: it lands in a style attribute, so nothing else is accepted. */
    public function imagePreviewHeight(string|Closure $height): static
    {
        return $this->prop('imagePreviewHeight', $height);
    }

    public function panelLayout(string|Closure $layout): static
    {
        return $this->propUnlessResolved('panelLayout', $layout, 'compact');
    }

    public function panelAspectRatio(string|Closure|null $ratio): static
    {
        return $this->propUnlessResolved('panelAspectRatio', $ratio, null);
    }

    public function itemPanelAspectRatio(string|int|float|Closure|null $ratio): static
    {
        return $this->propUnlessResolved('itemPanelAspectRatio', $ratio, null);
    }

    public function previewable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('previewable', $condition, true);
    }

    public function openable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('openable', $condition, false);
    }

    public function downloadable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('downloadable', $condition, false);
    }

    /** Only on a multiple() field. */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
    }

    public function deletable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('deletable', $condition, true);
    }

    public function pasteable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('pasteable', $condition, true);
    }

    /** Only on a multiple() field. */
    public function appendFiles(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('appendFiles', $condition, false);
    }

    public function maxParallelUploads(int|Closure $count): static
    {
        return $this->prop('maxParallelUploads', $count);
    }

    /**
     * "w:h" or "w/h" ratios the picked image must match.
     *
     * @param  string|array<array-key, mixed>|Closure|null  $ratios
     */
    public function imageAspectRatio(string|array|Closure|null $ratios): static
    {
        return $this->propUnlessResolved('imageAspectRatio', $ratios, null);
    }

    public function automaticallyCropImagesToAspectRatio(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('automaticallyCropImagesToAspectRatio', $condition, false);
    }

    public function automaticallyResizeImagesMode(string|Closure|null $mode): static
    {
        return $this->propUnlessResolved('automaticallyResizeImagesMode', $mode, null);
    }

    public function automaticallyResizeImagesToHeight(int|string|Closure|null $height): static
    {
        return $this->propUnlessResolved('automaticallyResizeImagesToHeight', $height, null);
    }

    public function automaticallyResizeImagesToWidth(int|string|Closure|null $width): static
    {
        return $this->propUnlessResolved('automaticallyResizeImagesToWidth', $width, null);
    }

    public function automaticallyUpscaleImagesWhenResizing(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('automaticallyUpscaleImagesWhenResizing', $condition, true);
    }

    public function orientImagesFromExif(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('orientImagesFromExif', $condition, true);
    }

    public function imageEditor(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('imageEditor', $condition, false);
    }

    public function circleCropper(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('circleCropper', $condition, false);
    }

    public function editableSvgs(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('editableSvgs', $condition, true);
    }

    public function confirmSvgEditing(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('confirmSvgEditing', $condition, false);
    }

    /** Implies imageEditor(); needs a single field with exactly one imageAspectRatio(). */
    public function automaticallyOpenImageEditorForAspectRatio(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('automaticallyOpenImageEditorForAspectRatio', $condition, false);
    }

    public function imageEditorViewportWidth(int|Closure|null $width): static
    {
        return $this->propUnlessResolved('imageEditorViewportWidth', $width, null);
    }

    public function imageEditorViewportHeight(int|Closure|null $height): static
    {
        return $this->propUnlessResolved('imageEditorViewportHeight', $height, null);
    }

    public function imageEditorMode(int|Closure $mode): static
    {
        return $this->propUnlessResolved('imageEditorMode', $mode instanceof Closure ? $mode : self::knownEditorMode($mode), 1);
    }

    private static function knownEditorMode(mixed $mode): int
    {
        if (! in_array($mode, [1, 2, 3], true)) {
            throw new InvalidArgumentException('The file upload editor mode must be either 1, 2 or 3. ['.(is_int($mode) ? $mode : get_debug_type($mode)).'] given, which is unsupported. Mode 0 is not supported, as it does not allow configuration via manual inputs.');
        }

        return $mode;
    }

    public function imageEditorEmptyFillColor(string|Closure|null $color): static
    {
        return $this->propUnlessResolved('imageEditorEmptyFillColor', $color, null);
    }

    /**
     * "w:h" ratios, null meaning no fixed ratio. Empty unless two or more end up on offer.
     *
     * @param  array<array-key, mixed>|Closure  $ratios
     */
    public function imageEditorAspectRatioOptions(array|Closure $ratios): static
    {
        return $this->propUnlessResolved('imageEditorAspectRatioOptions', $ratios, []);
    }

    public function loadingIndicatorPosition(mixed ...$arguments): never
    {
        $this->refuseLayout(__FUNCTION__);
    }

    public function removeUploadedFileButtonPosition(mixed ...$arguments): never
    {
        $this->refuseLayout(__FUNCTION__);
    }

    public function uploadButtonPosition(mixed ...$arguments): never
    {
        $this->refuseLayout(__FUNCTION__);
    }

    public function uploadProgressIndicatorPosition(mixed ...$arguments): never
    {
        $this->refuseLayout(__FUNCTION__);
    }

    public function directory(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function storeFiles(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function storeFileNamesIn(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function preserveFilenames(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function moveFiles(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function fetchFileInformation(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function preventFilePathTampering(mixed ...$arguments): never
    {
        $this->refuseWrite(__FUNCTION__);
    }

    public function saveUploadedFileUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function getUploadedFileNameForStorageUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function getUploadedFileUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function getOpenableFileUrlUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function getDownloadableFileUrlUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function reorderUploadedFilesUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function deleteUploadedFileUsing(mixed ...$arguments): never
    {
        $this->refuseHook(__FUNCTION__);
    }

    public function mimeTypeMap(mixed ...$arguments): never
    {
        throw $this->refusal('mimeTypeMap', 'the browser detects the type of a picked file, and the endpoint sniffs the bytes it stores.');
    }

    private function refuseLayout(string $method): never
    {
        throw $this->refusal($method, 'FilePond\'s layout engine places that element, and Oriel\'s panel is its own flow with no such coordinates.');
    }

    private function refuseWrite(string $method): never
    {
        throw $this->refusal($method, 'the upload token binds the path, and the application\'s claim handler, Upload::claim($token, $field, $disk, $directory, $record), owns where and under what name a file is stored.');
    }

    private function refuseHook(string $method): never
    {
        throw $this->refusal($method, 'it is a Livewire round trip Oriel has no counterpart of, and a descriptor carries what the hook would have computed.');
    }

    private function refusal(string $method, string $ground): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('FileUpload::%s() is not carried: %s', $method, $ground));
    }

    /**
     * A display concern: where a claimed file lands is the application's claim handler's decision.
     */
    public function disk(string|Closure $disk): static
    {
        return $this->prop('disk', $disk);
    }

    /**
     * The upload boundary: the application's endpoint hands over the request and gets back the file
     * to pass to Upload::receive(), checked against what this field declares (acceptedFileTypes()
     * or image(), maxSize(), minSize(), imageAspectRatio()). The wire copies are only an
     * affordance; these are the checks.
     *
     * @throws ValidationException
     */
    public function validateUpload(Request $request, string $key = 'file'): UploadedFile
    {
        $file = $request->file($key);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([$key => [__('validation.required', ['attribute' => $key])]]);
        }

        $rules = ['file'];
        $types = $this->evaluate($this->propValue('acceptedFileTypes'));
        $types = is_array($types) ? array_values(array_filter($types, is_string(...))) : [];

        if ($types === [] && $this->evaluate($this->propValue('image')) === true) {
            $types = ['image/*'];
        }

        if ($types !== []) {
            $rules[] = 'mimetypes:'.implode(',', $types);
        }

        foreach (['maxSize' => 'max', 'minSize' => 'min'] as $prop => $rule) {
            $kilobytes = $this->evaluate($this->propValue($prop));

            if (is_int($kilobytes)) {
                $rules[] = $rule.':'.$kilobytes;
            }
        }

        $ratios = $this->ratios($this->evaluate($this->propValue('imageAspectRatio')));

        if ($ratios !== []) {
            $rules[] = static function (string $attribute, mixed $value, Closure $fail) use ($ratios): void {
                foreach ($ratios as $ratio) {
                    [$width, $height] = array_map(floatval(...), explode(':', $ratio));

                    if (Validator::make([$attribute => $value], [$attribute => [Rule::dimensions()->ratio($width / $height)]])->passes()) {
                        return;
                    }
                }

                $fail('validation.dimensions')->translate();
            };
        }

        Validator::validate([$key => $file], [$key => $rules]);

        return $file;
    }

    /**
     * What the renderer submits: a token, or a list of them under multiple().
     *
     * @return list<mixed>
     */
    #[\Override]
    protected function derivedShapeRules(): array
    {
        if (! $this->isMultiple()) {
            return parent::derivedShapeRules();
        }

        $rules = ['array'];

        foreach (['minFiles' => 'min', 'maxFiles' => 'max'] as $prop => $rule) {
            $count = $this->evaluate($this->propValue($prop));

            if (is_int($count)) {
                $rules[] = $rule.':'.$count;
            }
        }

        return $rules;
    }

    /**
     * What the field's upload endpoint binds its tokens to, when not the field's own name: an
     * import action binds its own key.
     *
     * @internal
     */
    public function uploadBinding(string $binding): static
    {
        $this->uploadBinding = $binding;

        return $this;
    }

    /** @return list<mixed> */
    #[\Override]
    protected function derivedFormatRules(): array
    {
        return $this->isMultiple() ? [] : [new SignedUpload($this->uploadBinding)];
    }

    /** @return list<mixed> */
    #[\Override]
    public function getNestedRecursiveValidationRules(): array
    {
        $rules = parent::getNestedRecursiveValidationRules();

        return $this->isMultiple() ? [new SignedUpload($this->uploadBinding), ...$rules] : $rules;
    }

    /**
     * A display concern like disk(): it says how to build a stored file's URL (a private disk gets
     * a signed one) and sets nothing. Only private() crosses the wire.
     */
    public function visibility(string|Closure $visibility): static
    {
        return $this->propUnlessResolved('visibility', $visibility instanceof Closure ? $visibility : self::knownVisibility($visibility), Upload::VISIBILITY_PUBLIC);
    }

    private static function knownVisibility(mixed $visibility): string
    {
        if (! in_array($visibility, [Upload::VISIBILITY_PUBLIC, Upload::VISIBILITY_PRIVATE], true)) {
            throw new InvalidArgumentException('visibility() accepts \''.Upload::VISIBILITY_PUBLIC.'\' or \''.Upload::VISIBILITY_PRIVATE.'\', not \''.(is_string($visibility) ? $visibility : get_debug_type($visibility)).'\'.');
        }

        return $visibility;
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

        $this->descriptorValues = array_map(static fn (UploadDescriptor $file): string => $file->value, $descriptors);
        $this->forgetProp('default');
        $this->shapeDescriptorDefault();
        $this->prop('files', array_map(
            static fn (UploadDescriptor $file): array => $file->toArray(),
            $descriptors,
        ));
    }

    /** Reshaped by multiple() too, so files() and multiple() agree in either order. */
    private function shapeDescriptorDefault(): static
    {
        $values = $this->descriptorValues;
        $current = $this->propValue('default');

        if ($values === [] || ($current !== null && $current !== $values && $current !== $values[0])) {
            return $this;
        }

        return $this->prop('default', $this->isMultiple() ? $values : $values[0]);
    }

    #[\Override]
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
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (! array_key_exists('uploadUrl', $props) || $props['uploadUrl'] === '') {
            throw new InvalidArgumentException('FileUpload::make(\''.($this->fieldName() ?? '').'\') requires uploadUrl(): the application owns the upload route, and a field with no endpoint cannot accept a file.');
        }

        $multiple = ($props['multiple'] ?? false) === true;

        // A closure answered after the default comparison, so it is checked here.
        if (array_key_exists('visibility', $props)) {
            self::knownVisibility($props['visibility']);
        }

        if (array_key_exists('imageEditorMode', $props)) {
            self::knownEditorMode($props['imageEditorMode']);
        }

        foreach (['maxFiles', 'minFiles'] as $key) {
            if (! $multiple && array_key_exists($key, $props)) {
                throw new InvalidArgumentException($key.'() applies to a multiple() upload; a single-file field accepts exactly one by construction.');
            }
        }

        $props = $this->presentation($props, $multiple);
        $props = $this->imageRules($props, $multiple);
        $props = $this->editor($props, $multiple);

        $props['translations'] = $this->translations($props);

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function translations(array $props): array
    {
        $bag = [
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

        $groups = [
            'openable' => ['open'],
            'downloadable' => ['download'],
            'reorderable' => ['move_up', 'move_down'],
            'imageEditor' => [
                'edit', 'editor_title', 'editor_save', 'editor_cancel', 'editor_drag_move', 'editor_drag_crop',
                'editor_zoom_in', 'editor_zoom_out', 'editor_zoom_100', 'editor_move_left', 'editor_move_right',
                'editor_move_up', 'editor_move_down', 'editor_rotate_left', 'editor_rotate_right',
                'editor_flip_horizontal', 'editor_flip_vertical', 'editor_aspect_ratio', 'editor_no_fixed_ratio',
                'editor_x', 'editor_y', 'editor_width', 'editor_height', 'editor_rotation', 'editor_reset',
                'editor_svg_confirm', 'editor_svg_disabled', 'editor_failed',
            ],
        ];

        foreach ($groups as $flag => $keys) {
            if (($props[$flag] ?? false) !== true) {
                continue;
            }

            foreach ($keys as $key) {
                $bag[$key] = $this->chrome('forms.file_upload_'.$key);
            }
        }

        if (array_key_exists('minSize', $props)) {
            $bag['too_small'] = $this->chrome('forms.file_upload_too_small');
        }

        if (($props['imageAspectRatio'] ?? []) !== []) {
            $bag['wrong_ratio'] = $this->chrome('forms.file_upload_wrong_ratio');
        }

        return $bag;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function presentation(array $props, bool $multiple): array
    {
        foreach (['reorderable', 'appendFiles'] as $flag) {
            if (! $multiple && array_key_exists($flag, $props)) {
                throw new InvalidArgumentException($flag.'() applies to a multiple() upload; '.$this->describe().' is a single-file field.');
            }
        }

        if (array_key_exists('imagePreviewHeight', $props) && (! is_string($props['imagePreviewHeight']) || preg_match('/^\d+(\.\d+)?(px|rem|em|vh|%)$/', $props['imagePreviewHeight']) !== 1)) {
            throw new InvalidArgumentException('imagePreviewHeight() takes a CSS length such as \'120px\', \'8rem\' or \'30vh\', because it lands in a style attribute; '.$this->describe().' was given '.json_encode($props['imagePreviewHeight']).'.');
        }

        if (array_key_exists('panelLayout', $props) && ! in_array($props['panelLayout'], self::PANEL_LAYOUTS, true)) {
            throw new InvalidArgumentException('panelLayout() accepts '.implode(', ', self::PANEL_LAYOUTS).'; '.$this->describe().' was given '.json_encode($props['panelLayout']).'.');
        }

        if (array_key_exists('panelAspectRatio', $props)) {
            $props['panelAspectRatio'] = $this->ratio($props['panelAspectRatio'], 'panelAspectRatio');
        }

        if (array_key_exists('itemPanelAspectRatio', $props)) {
            $props['itemPanelAspectRatio'] = $this->ratioNumber($props['itemPanelAspectRatio']);
        }

        if (array_key_exists('maxParallelUploads', $props)) {
            $props['maxParallelUploads'] = $this->positiveInt($props['maxParallelUploads'], 'maxParallelUploads');
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function imageRules(array $props, bool $multiple): array
    {
        $ratios = $this->ratios($props['imageAspectRatio'] ?? null);

        if ($ratios === []) {
            unset($props['imageAspectRatio']);
        } else {
            $props['imageAspectRatio'] = $ratios;
        }

        if (($props['automaticallyCropImagesToAspectRatio'] ?? false) === true && $ratios === []) {
            throw new InvalidArgumentException('automaticallyCropImagesToAspectRatio() has nothing to crop to: '.$this->describe().' has no imageAspectRatio().');
        }

        if (array_key_exists('automaticallyResizeImagesMode', $props) && ! in_array($props['automaticallyResizeImagesMode'], self::RESIZE_MODES, true)) {
            throw new InvalidArgumentException('automaticallyResizeImagesMode() accepts '.implode(', ', self::RESIZE_MODES).'; '.$this->describe().' was given '.json_encode($props['automaticallyResizeImagesMode']).'.');
        }

        foreach (['automaticallyResizeImagesToHeight', 'automaticallyResizeImagesToWidth'] as $key) {
            if (array_key_exists($key, $props)) {
                $props[$key] = $this->positiveInt($props[$key], $key);
            }
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function editor(array $props, bool $multiple): array
    {
        $ratios = $this->ratios($props['imageAspectRatio'] ?? null);
        $autoOpen = ($props['automaticallyOpenImageEditorForAspectRatio'] ?? false) === true;

        if ($autoOpen) {
            if ($multiple) {
                throw new InvalidArgumentException('automaticallyOpenImageEditorForAspectRatio() needs a single-file field; '.$this->describe().' is multiple().');
            }

            if ($ratios === []) {
                throw new InvalidArgumentException('automaticallyOpenImageEditorForAspectRatio() needs an imageAspectRatio(); '.$this->describe().' has none.');
            }

            if (count($ratios) > 1) {
                throw new InvalidArgumentException('automaticallyOpenImageEditorForAspectRatio() needs exactly one imageAspectRatio(); '.$this->describe().' has '.count($ratios).'.');
            }

            // v5's isImageEditorExplicitlyEnabled(): opened only for the ratio, the editor crops and nothing more.
            if (($props['imageEditor'] ?? false) !== true) {
                $props['imageEditorCropOnly'] = true;
            }

            $props['imageEditor'] = true;
        }

        if (array_key_exists('imageEditorEmptyFillColor', $props)) {
            $color = $props['imageEditorEmptyFillColor'];

            if (! is_string($color) || ! $this->isColor($color)) {
                throw new InvalidArgumentException('imageEditorEmptyFillColor() takes a hex, rgb(), rgba(), hsl(), hsla() or lowercase named colour, because it lands in a style attribute; '.$this->describe().' was given '.json_encode($color).'.');
            }
        }

        if (($props['imageEditor'] ?? false) !== true) {
            unset($props['imageEditorViewportWidth'], $props['imageEditorViewportHeight'], $props['imageEditorAspectRatioOptions']);

            return $props;
        }

        $cropRatio = ($props['automaticallyCropImagesToAspectRatio'] ?? false) === true ? $ratios[0] : null;

        foreach (['Width', 'Height'] as $axis) {
            $viewport = $this->viewport($props, $axis, $cropRatio);

            if ($viewport === null) {
                unset($props['imageEditorViewport'.$axis]);

                continue;
            }

            $props['imageEditorViewport'.$axis] = $viewport;
        }

        $options = $this->aspectRatioOptions($props['imageEditorAspectRatioOptions'] ?? [], $cropRatio);

        if ($options === []) {
            unset($props['imageEditorAspectRatioOptions']);
        } else {
            $props['imageEditorAspectRatioOptions'] = $options;
        }

        return $props;
    }

    /**
     * The resize target scaled to the editor's parent first, then the crop ratio's own part, then
     * the explicit value, as in v5.
     *
     * @param  array<string, mixed>  $props
     */
    private function viewport(array $props, string $axis, ?string $cropRatio): ?int
    {
        $target = $this->resolvedInt($props, 'automaticallyResizeImagesTo'.$axis);
        $width = $this->resolvedInt($props, 'automaticallyResizeImagesToWidth');

        if ($target > 1) {
            $scale = $width === 0 ? 1 : self::EDITOR_VIEWPORT_PARENT_WIDTH / $width;

            return (int) round($target * $scale);
        }

        if ($cropRatio !== null) {
            [$ratioWidth, $ratioHeight] = array_map(floatval(...), explode(':', $cropRatio));
            $scale = floor($ratioWidth) === $ratioWidth && floor($ratioHeight) === $ratioHeight ? 1 : 100;

            return max(1, (int) round(($axis === 'Width' ? $ratioWidth : $ratioHeight) * $scale));
        }

        $explicit = $props['imageEditorViewport'.$axis] ?? null;

        return $explicit === null ? null : $this->positiveInt($explicit, 'imageEditorViewport'.$axis);
    }

    /** @return list<string|null> */
    private function aspectRatioOptions(mixed $options, ?string $cropRatio): array
    {
        if (! is_array($options)) {
            throw new InvalidArgumentException('imageEditorAspectRatioOptions() takes a list of "w:h" ratios and null; '.$this->describe().' was given '.get_debug_type($options).'.');
        }

        $list = array_map(
            fn (mixed $ratio): ?string => $ratio === null ? null : $this->ratio($ratio, 'imageEditorAspectRatioOptions'),
            array_values($options),
        );

        if ($cropRatio !== null) {
            $list[] = $cropRatio;
        }

        $list = array_values(array_unique($list, SORT_REGULAR));

        return count($list) < 2 ? [] : $list;
    }

    /** @param array<string, mixed> $props */
    private function resolvedInt(array $props, string $key): int
    {
        $value = $props[$key] ?? 0;

        return is_int($value) ? $value : 0;
    }

    private function describe(): string
    {
        return 'FileUpload::make(\''.($this->fieldName() ?? '').'\')';
    }

    /** @return list<string> */
    private function ratios(mixed $value): array
    {
        if ($value === null || $value === [] || $value === '') {
            return [];
        }

        return array_values(array_unique(array_map(
            fn (mixed $ratio): string => $this->ratio($ratio, 'imageAspectRatio') ?? '',
            is_array($value) ? $value : [$value],
        )));
    }

    private function ratio(mixed $value, string $method): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || preg_match('/^(\d+(?:\.\d+)?)\s*[:\/]\s*(\d+(?:\.\d+)?)$/', trim($value), $parts) !== 1 || (float) $parts[1] <= 0 || (float) $parts[2] <= 0) {
            throw new InvalidArgumentException($method.'() takes ratios written "w:h" or "w/h" with positive numbers; '.$this->describe().' was given '.json_encode($value).'.');
        }

        return $parts[1].':'.$parts[2];
    }

    private function ratioNumber(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            if ($value <= 0) {
                throw new InvalidArgumentException('itemPanelAspectRatio() takes a positive ratio; '.$this->describe().' was given '.$value.'.');
            }

            return (float) $value;
        }

        [$width, $height] = array_map(floatval(...), explode(':', (string) $this->ratio($value, 'itemPanelAspectRatio')));

        return $width / $height;
    }

    private function positiveInt(mixed $value, string $method): int
    {
        $integer = match (true) {
            is_int($value) => $value,
            is_string($value) && preg_match('/^\d+$/', $value) === 1 => (int) $value,
            default => 0,
        };

        if ($integer < 1) {
            throw new InvalidArgumentException($method.'() takes an integer of at least 1; '.$this->describe().' was given '.json_encode($value).'.');
        }

        return $integer;
    }

    private function isColor(string $color): bool
    {
        return preg_match('/^(#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|(?:rgba?|hsla?)\([0-9a-z\s.,%\/+-]*\)|[a-z]+)$/', $color) === 1;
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
        return self::knownVisibility($this->evaluate($this->propValue('visibility')) ?? Upload::VISIBILITY_PUBLIC);
    }

    private function resolvedDisk(): ?string
    {
        $disk = $this->evaluate($this->propValue('disk'));

        return is_string($disk) && $disk !== '' ? $disk : null;
    }
}
