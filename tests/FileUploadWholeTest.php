<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\FileUpload;

function wholeUpload(): FileUpload
{
    return FileUpload::make('photo')->uploadUrl('/upload');
}

/** @return array<string, mixed> */
function wholeProps(FileUpload $field): array
{
    return $field->toNode()['props'];
}

const ORIGINAL_NINE = ['browse', 'drop', 'remove', 'uploading', 'cancel', 'failed', 'too_large', 'wrong_type', 'too_many'];

describe('defaults stay off the wire', function (): void {
    it('keeps a plain field to its original shape', function (): void {
        $props = wholeProps(wholeUpload());

        expect(array_keys($props))->toBe(['name', 'label', 'uploadUrl', 'translations'])
            ->and(array_keys($props['translations']))->toBe(ORIGINAL_NINE);
    });

    it('omits every default passed explicitly', function (): void {
        $props = wholeProps(wholeUpload()
            ->previewable()->deletable()->pasteable()->panelLayout('compact')
            ->automaticallyUpscaleImagesWhenResizing()->orientImagesFromExif()->editableSvgs()
            ->imageEditorMode(1)->openable(false)->downloadable(false)->imageEditor(false)
            ->imageAspectRatio([])->panelAspectRatio(null));

        expect(array_keys($props))->toBe(['name', 'label', 'uploadUrl', 'translations']);
    });
});

describe('presentation', function (): void {
    it('writes the flags that differ from their default', function (): void {
        $props = wholeProps(wholeUpload()->multiple()->reorderable()->openable()->downloadable()->appendFiles()
            ->previewable(false)->deletable(false)->pasteable(false)->maxParallelUploads(2)
            ->placeholder('Drop your photos')->imagePreviewHeight('120px')->panelLayout('grid')
            ->panelAspectRatio('16/9')->itemPanelAspectRatio('1:1'));

        expect($props)->toMatchArray([
            'reorderable' => true, 'openable' => true, 'downloadable' => true, 'appendFiles' => true,
            'previewable' => false, 'deletable' => false, 'pasteable' => false, 'maxParallelUploads' => 2,
            'placeholder' => 'Drop your photos', 'imagePreviewHeight' => '120px', 'panelLayout' => 'grid',
            'panelAspectRatio' => '16:9', 'itemPanelAspectRatio' => 1.0,
        ]);
    });

    it('turns an item ratio into a number', function (): void {
        expect(wholeProps(wholeUpload()->itemPanelAspectRatio('16:9'))['itemPanelAspectRatio'])->toBe(16 / 9)
            ->and(wholeProps(wholeUpload()->itemPanelAspectRatio(2))['itemPanelAspectRatio'])->toBe(2.0)
            ->and(wholeProps(wholeUpload()->itemPanelAspectRatio(0.5))['itemPanelAspectRatio'])->toBe(0.5);
    });

    it('resolves closures at serialization', function (): void {
        $props = wholeProps(wholeUpload()->multiple()
            ->reorderable(fn (): bool => true)->deletable(fn (): bool => true)->previewable(fn (): bool => false)
            ->panelLayout(fn (): string => 'circle')->maxParallelUploads(fn (): int => 3)
            ->imagePreviewHeight(fn (): string => '8rem')->itemPanelAspectRatio(fn (): string => '4/3'));

        expect($props)->toMatchArray([
            'reorderable' => true, 'previewable' => false, 'panelLayout' => 'circle',
            'maxParallelUploads' => 3, 'imagePreviewHeight' => '8rem', 'itemPanelAspectRatio' => 4 / 3,
        ])->and($props)->not->toHaveKey('deletable');
    });

    it('refuses what a style attribute or a layout cannot take, and accepts the valid value', function (): void {
        expect(wholeProps(wholeUpload()->imagePreviewHeight('10.5vh'))['imagePreviewHeight'])->toBe('10.5vh');

        foreach (['10px; background:url(x)', 'auto', '12', 'px'] as $hostile) {
            expect(fn () => wholeProps(wholeUpload()->imagePreviewHeight($hostile)))->toThrow(InvalidArgumentException::class, 'imagePreviewHeight');
        }

        expect(fn () => wholeProps(wholeUpload()->panelLayout('masonry')))->toThrow(InvalidArgumentException::class, 'panelLayout')
            ->and(fn () => wholeProps(wholeUpload()->panelAspectRatio('wide')))->toThrow(InvalidArgumentException::class, 'panelAspectRatio')
            ->and(fn () => wholeProps(wholeUpload()->itemPanelAspectRatio('0:1')))->toThrow(InvalidArgumentException::class, 'itemPanelAspectRatio')
            ->and(fn () => wholeProps(wholeUpload()->itemPanelAspectRatio(-1)))->toThrow(InvalidArgumentException::class, 'itemPanelAspectRatio')
            ->and(fn () => wholeProps(wholeUpload()->maxParallelUploads(0)))->toThrow(InvalidArgumentException::class, 'maxParallelUploads');
    });

    it('refuses reorderable and appendFiles on a single field, and allows them on multiple', function (): void {
        expect(wholeProps(wholeUpload()->multiple()->reorderable()->appendFiles()))->toMatchArray(['reorderable' => true, 'appendFiles' => true])
            ->and(fn () => wholeProps(wholeUpload()->reorderable()))->toThrow(InvalidArgumentException::class, 'reorderable() applies to a multiple()')
            ->and(fn () => wholeProps(wholeUpload()->appendFiles()))->toThrow(InvalidArgumentException::class, 'appendFiles() applies to a multiple()');
    });
});

describe('avatar', function (): void {
    it('sets the whole bundle', function (): void {
        $props = wholeProps(wholeUpload()->avatar());

        expect($props)->toMatchArray([
            'avatar' => true,
            'image' => true,
            'imageAspectRatio' => ['1:1'],
            'automaticallyResizeImagesMode' => 'cover',
            'automaticallyUpscaleImagesWhenResizing' => false,
            'automaticallyCropImagesToAspectRatio' => true,
            'automaticallyResizeImagesToHeight' => 500,
            'automaticallyResizeImagesToWidth' => 500,
            'panelLayout' => 'compact circle',
        ]);
    });

    it('lets a later call override the bundle', function (): void {
        $props = wholeProps(wholeUpload()->avatar()->panelLayout('compact')->automaticallyResizeImagesToWidth('250'));

        expect($props)->not->toHaveKey('panelLayout')
            ->and($props['automaticallyResizeImagesToWidth'])->toBe(250);
    });
});

describe('image rules', function (): void {
    it('normalises ratios to a list', function (): void {
        expect(wholeProps(wholeUpload()->imageAspectRatio('16/9'))['imageAspectRatio'])->toBe(['16:9'])
            ->and(wholeProps(wholeUpload()->imageAspectRatio(['1:1', '4/3', '1:1']))['imageAspectRatio'])->toBe(['1:1', '4:3'])
            ->and(wholeProps(wholeUpload()->imageAspectRatio(fn (): array => ['3:2']))['imageAspectRatio'])->toBe(['3:2'])
            ->and(fn () => wholeProps(wholeUpload()->imageAspectRatio('wide')))->toThrow(InvalidArgumentException::class, 'imageAspectRatio');
    });

    it('writes the resize and orientation settings', function (): void {
        $props = wholeProps(wholeUpload()->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth(1280)->automaticallyResizeImagesToHeight('720')
            ->automaticallyUpscaleImagesWhenResizing(false)->orientImagesFromExif(false));

        expect($props)->toMatchArray([
            'automaticallyResizeImagesMode' => 'contain',
            'automaticallyResizeImagesToWidth' => 1280,
            'automaticallyResizeImagesToHeight' => 720,
            'automaticallyUpscaleImagesWhenResizing' => false,
            'orientImagesFromExif' => false,
        ]);
    });

    it('refuses bad modes and sizes', function (): void {
        expect(fn () => wholeProps(wholeUpload()->automaticallyResizeImagesMode('stretch')))->toThrow(InvalidArgumentException::class, 'automaticallyResizeImagesMode')
            ->and(fn () => wholeProps(wholeUpload()->automaticallyResizeImagesToWidth('wide')))->toThrow(InvalidArgumentException::class, 'automaticallyResizeImagesToWidth')
            ->and(fn () => wholeProps(wholeUpload()->automaticallyResizeImagesToHeight(0)))->toThrow(InvalidArgumentException::class, 'automaticallyResizeImagesToHeight');
    });

    it('refuses an automatic crop with no ratio, and accepts one with a ratio', function (): void {
        expect(wholeProps(wholeUpload()->imageAspectRatio('1:1')->automaticallyCropImagesToAspectRatio())['automaticallyCropImagesToAspectRatio'])->toBeTrue()
            ->and(fn () => wholeProps(wholeUpload()->automaticallyCropImagesToAspectRatio()))->toThrow(InvalidArgumentException::class, 'automaticallyCropImagesToAspectRatio');
    });
});

describe('image editor', function (): void {
    it('writes the editor flags', function (): void {
        $props = wholeProps(wholeUpload()->imageEditor()->circleCropper()->editableSvgs(false)->confirmSvgEditing()
            ->imageEditorMode(2)->imageEditorEmptyFillColor('#fff'));

        expect($props)->toMatchArray([
            'imageEditor' => true, 'circleCropper' => true, 'editableSvgs' => false,
            'confirmSvgEditing' => true, 'imageEditorMode' => 2, 'imageEditorEmptyFillColor' => '#fff',
        ]);
    });

    it('accepts modes 1 to 3 only', function (): void {
        expect(fn () => wholeUpload()->imageEditorMode(0))->toThrow(InvalidArgumentException::class, 'must be either 1, 2 or 3')
            ->and(fn () => wholeUpload()->imageEditorMode(4))->toThrow(InvalidArgumentException::class, '[4] given')
            ->and(wholeProps(wholeUpload()->imageEditor()->imageEditorMode(3))['imageEditorMode'])->toBe(3);
    });

    it('refuses colours that could escape a style attribute, and accepts the valid ones', function (): void {
        foreach (['#fff', '#ffff', '#ffffff', '#ffffff80', 'rgb(0, 0, 0)', 'rgba(0,0,0,.5)', 'hsl(120 50% 50%)', 'transparent', 'rebeccapurple'] as $valid) {
            expect(wholeProps(wholeUpload()->imageEditor()->imageEditorEmptyFillColor($valid))['imageEditorEmptyFillColor'])->toBe($valid);
        }

        foreach (['red;x', '10px; background:url(x)', '#ff', '#fffff', 'rgb(0,0,0);x', 'url(x)', 'Red'] as $hostile) {
            expect(fn () => wholeProps(wholeUpload()->imageEditor()->imageEditorEmptyFillColor($hostile)))->toThrow(InvalidArgumentException::class, 'imageEditorEmptyFillColor');
        }
    });

    it('keeps a decimal ratio in the viewport instead of truncating it to a square', function (): void {
        $props = wholeProps(wholeUpload()->imageEditor()->imageAspectRatio('1.5:1')->automaticallyCropImagesToAspectRatio());

        expect($props['imageEditorViewportWidth'] / $props['imageEditorViewportHeight'])->toBe(1.5);
    });

    it('derives the viewport from the resize target, then the crop ratio, then the explicit value', function (): void {
        $resize = wholeProps(wholeUpload()->imageEditor()->automaticallyResizeImagesToWidth(1280)->automaticallyResizeImagesToHeight(720)
            ->imageEditorViewportWidth(10)->imageEditorViewportHeight(10));
        $crop = wholeProps(wholeUpload()->imageEditor()->imageAspectRatio('16/9')->automaticallyCropImagesToAspectRatio()
            ->imageEditorViewportWidth(10)->imageEditorViewportHeight(10));
        $explicit = wholeProps(wholeUpload()->imageEditor()->imageEditorViewportWidth(400)->imageEditorViewportHeight(300));
        $avatar = wholeProps(wholeUpload()->avatar()->imageEditor());

        expect([$resize['imageEditorViewportWidth'], $resize['imageEditorViewportHeight']])->toBe([360, 203])
            ->and([$crop['imageEditorViewportWidth'], $crop['imageEditorViewportHeight']])->toBe([16, 9])
            ->and([$explicit['imageEditorViewportWidth'], $explicit['imageEditorViewportHeight']])->toBe([400, 300])
            ->and([$avatar['imageEditorViewportWidth'], $avatar['imageEditorViewportHeight']])->toBe([360, 360])
            ->and(wholeProps(wholeUpload()->imageEditor()))->not->toHaveKeys(['imageEditorViewportWidth', 'imageEditorViewportHeight']);
    });

    it('keeps editor-only props off a field with no editor', function (): void {
        $props = wholeProps(wholeUpload()->imageEditorViewportWidth(400)->imageEditorAspectRatioOptions(['1:1', null]));

        expect($props)->not->toHaveKeys(['imageEditor', 'imageEditorViewportWidth', 'imageEditorAspectRatioOptions']);
    });

    it('derives the ratio options like v5', function (): void {
        $props = fn (FileUpload $field): array => wholeProps($field->imageEditor());

        expect($props(wholeUpload()->imageEditorAspectRatioOptions(['1:1', '16/9', null]))['imageEditorAspectRatioOptions'])->toBe(['1:1', '16:9', null])
            ->and($props(wholeUpload()->imageEditorAspectRatioOptions(['1:1']))['imageEditorAspectRatioOptions'] ?? null)->toBeNull()
            ->and($props(wholeUpload()->imageEditorAspectRatioOptions([]))['imageEditorAspectRatioOptions'] ?? null)->toBeNull()
            ->and($props(wholeUpload()->imageEditorAspectRatioOptions(['1:1', '1/1']))['imageEditorAspectRatioOptions'] ?? null)->toBeNull()
            ->and($props(wholeUpload()->imageEditorAspectRatioOptions(['1:1'])->imageAspectRatio('16:9')->automaticallyCropImagesToAspectRatio())['imageEditorAspectRatioOptions'])->toBe(['1:1', '16:9'])
            ->and($props(wholeUpload()->imageEditorAspectRatioOptions(fn (): array => ['4:3', null]))['imageEditorAspectRatioOptions'])->toBe(['4:3', null])
            ->and(fn () => $props(wholeUpload()->imageEditorAspectRatioOptions(['wide', '1:1'])))->toThrow(InvalidArgumentException::class, 'imageEditorAspectRatioOptions');
    });

    it('opens the editor automatically for a single ratio and implies the editor', function (): void {
        $props = wholeProps(wholeUpload()->imageAspectRatio('16:9')->automaticallyOpenImageEditorForAspectRatio());

        expect($props)->toMatchArray(['automaticallyOpenImageEditorForAspectRatio' => true, 'imageEditor' => true])
            ->and($props['translations'])->toHaveKey('editor_save');
    });

    // v5's isImageEditorExplicitlyEnabled() (FileUpload.php:594-597) draws the editor's controls and Reset (:1034, :1163) only when imageEditor() was asked for.
    it('marks an editor opened only for the aspect ratio as crop only, and one asked for with imageEditor() as whole', function (): void {
        expect(wholeProps(wholeUpload()->imageAspectRatio('16:9')->automaticallyOpenImageEditorForAspectRatio())['imageEditorCropOnly'] ?? null)->toBeTrue()
            ->and(wholeProps(wholeUpload()->imageAspectRatio('16:9')->automaticallyOpenImageEditorForAspectRatio()->imageEditor()))->not->toHaveKey('imageEditorCropOnly')
            ->and(wholeProps(wholeUpload()->imageEditor()))->not->toHaveKey('imageEditorCropOnly');
    });

    it('refuses an automatic editor on its three conditions', function (): void {
        expect(fn () => wholeProps(wholeUpload()->multiple()->imageAspectRatio('1:1')->automaticallyOpenImageEditorForAspectRatio()))
            ->toThrow(InvalidArgumentException::class, 'needs a single-file field')
            ->and(fn () => wholeProps(wholeUpload()->automaticallyOpenImageEditorForAspectRatio()))
            ->toThrow(InvalidArgumentException::class, 'needs an imageAspectRatio()')
            ->and(fn () => wholeProps(wholeUpload()->imageAspectRatio(['1:1', '16:9'])->automaticallyOpenImageEditorForAspectRatio()))
            ->toThrow(InvalidArgumentException::class, 'exactly one imageAspectRatio()');
    });
});

describe('translations', function (): void {
    it('grows only for the features that are on', function (): void {
        $keys = fn (FileUpload $field): array => array_keys(wholeProps($field)['translations']);

        expect($keys(wholeUpload()))->toBe(ORIGINAL_NINE)
            ->and($keys(wholeUpload()->pasteable(false)->previewable(false)))->toBe(ORIGINAL_NINE)
            ->and($keys(wholeUpload()->openable()))->toBe([...ORIGINAL_NINE, 'open'])
            ->and($keys(wholeUpload()->downloadable()))->toBe([...ORIGINAL_NINE, 'download'])
            ->and($keys(wholeUpload()->multiple()->reorderable()))->toBe([...ORIGINAL_NINE, 'move_up', 'move_down'])
            ->and($keys(wholeUpload()->imageEditor()))->toContain('edit', 'editor_title', 'editor_failed', 'editor_svg_confirm', 'editor_reset')
            ->and(count($keys(wholeUpload()->imageEditor())))->toBe(9 + 28)
            ->and(wholeProps(wholeUpload()->openable())['translations']['open'])->toBe('Open :name');
    });
});

describe('refused members', function (): void {
    it('names the method and the ground', function (): void {
        $cases = [
            'loadingIndicatorPosition' => 'FilePond',
            'removeUploadedFileButtonPosition' => 'FilePond',
            'uploadButtonPosition' => 'FilePond',
            'uploadProgressIndicatorPosition' => 'FilePond',
            'directory' => 'Upload::claim',
            'storeFiles' => 'Upload::claim',
            'storeFileNamesIn' => 'Upload::claim',
            'preserveFilenames' => 'Upload::claim',
            'moveFiles' => 'Upload::claim',
            'fetchFileInformation' => 'Upload::claim',
            'preventFilePathTampering' => 'Upload::claim',
            'saveUploadedFileUsing' => 'Livewire',
            'getUploadedFileNameForStorageUsing' => 'Livewire',
            'getUploadedFileUsing' => 'Livewire',
            'getOpenableFileUrlUsing' => 'Livewire',
            'getDownloadableFileUrlUsing' => 'Livewire',
            'reorderUploadedFilesUsing' => 'Livewire',
            'deleteUploadedFileUsing' => 'Livewire',
            'mimeTypeMap' => 'sniffs',
        ];

        foreach ($cases as $method => $ground) {
            expect(fn () => wholeUpload()->{$method}(fn (): bool => true))
                ->toThrow(InvalidArgumentException::class, 'FileUpload::'.$method.'()');
            expect(fn () => wholeUpload()->{$method}())
                ->toThrow(InvalidArgumentException::class, $ground);
        }
    });
});

describe('the ratio refusal chrome', function (): void {
    it('rides the translations only when the field names a ratio the client can refuse', function (): void {
        $plain = wholeProps(wholeUpload())['translations'];
        $ratio = wholeProps(wholeUpload()->imageAspectRatio('16:9'))['translations'];

        expect($plain)->not->toHaveKey('wrong_ratio')
            ->and($ratio['wrong_ratio'])->toBe('That image does not have the required aspect ratio.')
            ->and(array_keys($ratio))->toBe([...ORIGINAL_NINE, 'wrong_ratio']);
    });
});

describe('the size floor refusal chrome', function (): void {
    it('rides the translations only when the field names a minimum size, so a small file is not called the wrong type', function (): void {
        $plain = wholeProps(wholeUpload())['translations'];
        $floor = wholeProps(wholeUpload()->minSize(10))['translations'];

        expect($plain)->not->toHaveKey('too_small')
            ->and($floor['too_small'])->toBe('That file is smaller than :min.')
            ->and(array_keys($floor))->toBe([...ORIGINAL_NINE, 'too_small']);
    });
});
