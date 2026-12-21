<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use League\Flysystem\UnableToCheckFileExistence;
use Throwable;

/**
 * Renders a value as an image, shared by ImageColumn and ImageEntry.
 *
 * Alt text is required: it defaults to the label so it is never empty, and alt() overrides it per
 * record. A single image's cell is `{ value, alt }`, value being the source.
 *
 * A stacked value is a list of sources, so the cell becomes `{ images: [{ value, alt }, ...],
 * overflow?: n }`. The overflow is counted server side, where limit() applies, so the renderer is
 * never handed sources it must decline to draw.
 *
 * overlap() and ring() are refused without stacked(), and limit() with them, since a single image
 * has no list to cut. ring() accepts only the widths the renderer draws, and defaults to 2 when
 * stacked so overlapping photographs have a separating edge.
 */
trait HasImageDisplay
{
    /** The overlaps the renderer has a literal class for, v5's -space-x-1 to 8. */
    private const OVERLAPS = [1, 2, 3, 4, 5, 6, 7, 8];

    /** The ring widths the renderer has a literal class for, the ones v5's CSS defines. */
    private const RINGS = [0, 1, 2, 4];

    protected bool|Closure $circular = false;

    protected bool|Closure $square = false;

    protected int|string|Closure|null $imageWidth = null;

    protected int|string|Closure|null $imageHeight = null;

    protected string|Closure|null $disk = null;

    protected string|Closure|null $visibility = null;

    protected string|Closure|null $defaultImageUrl = null;

    protected bool|Closure $checkFileExistence = true;

    protected string|Closure|null $alt = null;

    protected bool|Closure $stacked = false;

    protected ?int $overlap = null;

    protected ?int $ring = null;

    protected ?int $imageLimit = null;

    protected bool|Closure $limitedRemainingText = false;

    /**
     * On each <img> the cell or entry draws. A raw bag, so the names reach the image verbatim,
     * `src` and `alt` included. A closure that asks for the record or the state resolves per row.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraImgAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('img', $attributes, $merge);
    }

    /** Renders the image in a circle. Resolved once at serialization. */
    public function circular(bool|Closure $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    /** v5's: with no width set, the width is the height, as on a circular image. */
    public function square(bool|Closure $condition = true): static
    {
        $this->square = $condition;

        return $this;
    }

    /**
     * The image's drawn size as a CSS length (`int | string | Closure`, an int becoming `"{n}px"`),
     * setting width and height together, as in v5. Unset, a column draws `2.5rem`, or `2rem` when
     * stacked, and an entry `8rem` high, or `2.5rem` stacked, as in v5.
     *
     * A closure resolves once, at serialization, and a null resolution leaves the size unset. The
     * tokens `sm` and `lg` are refused by name with their exact replacements (`sm` is
     * `->imageSize(24)`, `lg` is `->imageSize(48)`), because a silent remap would hide the change.
     */
    public function imageSize(int|string|Closure|null $size): static
    {
        return $this->imageWidth($size)->imageHeight($size);
    }

    /** The drawn width alone, a CSS length as imageSize() takes it. */
    public function imageWidth(int|string|Closure|null $width): static
    {
        $this->imageWidth = $width instanceof Closure ? $width : self::imageLengthOrNull($width);

        return $this;
    }

    /** The drawn height alone, a CSS length as imageSize() takes it. */
    public function imageHeight(int|string|Closure|null $height): static
    {
        $this->imageHeight = $height instanceof Closure ? $height : self::imageLengthOrNull($height);

        return $this;
    }

    #[\Deprecated('Use imageHeight().')]
    public function height(int|string|Closure|null $height): static
    {
        return $this->imageHeight($height);
    }

    #[\Deprecated('Use imageSize().')]
    public function size(int|string|Closure|null $size): static
    {
        return $this->imageSize($size);
    }

    private static function imageLengthOrNull(int|string|null $length): ?string
    {
        return $length === null ? null : self::imageLength($length);
    }

    /**
     * A CSS length, or a refusal naming what was passed.
     *
     * @throws InvalidArgumentException when the value is neither an int nor a CSS length
     */
    private static function imageLength(int|string $size): string
    {
        if (is_int($size)) {
            return $size.'px';
        }

        if (preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw|ch)$/', $size) === 1) {
            return $size;
        }

        throw new InvalidArgumentException(sprintf(
            'The image size [%s] is not a CSS length. Pass an integer for pixels (imageSize(24)) or a length with a unit (imageSize(\'2.5rem\')). The tokens sm, md and lg were retired on 2026-09-16: they named three sizes out of a vocabulary that did not exist, and every other token was accepted and drawn as medium. Their exact replacements are imageSize(24), imageSize(36) and imageSize(48).',
            $size,
        ));
    }

    /**
     * The alternative text, a static string or a per-record closure. Unset, it falls back to the
     * always-derived label, so the alt is never empty.
     */
    public function alt(string|Closure $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * Renders a list value as an overlapping stack. Meaningful only for a list of sources.
     */
    public function stacked(bool|Closure $condition = true): static
    {
        $this->stacked = $condition;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * How far each image sits over its predecessor, in the renderer's overlap steps. Defaults to 2
     * when stacked, as in v5.
     */
    public function overlap(int $overlap): static
    {
        if (! in_array($overlap, self::OVERLAPS, true)) {
            throw new InvalidArgumentException(sprintf(
                'The overlap on %s "%s" must be one of %s, got %d. Those are the steps the renderer has a class for; v5 accepts any integer and then draws nothing for the rest.',
                $this->selfInjectionName(),
                $this->stateKey(),
                implode(', ', self::OVERLAPS),
                $overlap,
            ));
        }

        $this->overlap = $overlap;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * The separating ring around each stacked image, in the app's surface colour. Defaults to 2
     * when stacked; ring(0) removes it, which is v5's default.
     */
    public function ring(int $ring): static
    {
        if (! in_array($ring, self::RINGS, true)) {
            throw new InvalidArgumentException(sprintf(
                'The ring on %s "%s" must be one of %s, got %d. Those are the widths the renderer has a class for; v5 accepts any integer and silently falls back to its default width for the rest.',
                $this->selfInjectionName(),
                $this->stateKey(),
                implode(', ', self::RINGS),
                $ring,
            ));
        }

        $this->ring = $ring;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * Draws at most this many images (v5's default is 3). The remainder is counted server side and
     * rides the cell. A limit only means something on a stacked list, so it is refused without
     * stacked().
     */
    public function limit(int $limit = 3): static
    {
        if ($limit < 1) {
            throw new InvalidArgumentException(sprintf(
                'The image limit on %s "%s" must be at least 1, got %d.',
                $this->selfInjectionName(),
                $this->stateKey(),
                $limit,
            ));
        }

        $this->imageLimit = $limit;

        $this->guardStackingConfiguration();

        return $this;
    }

    /** Shows a "+N" counter for the images limit() withheld, as in v5. */
    public function limitedRemainingText(bool|Closure $condition = true): static
    {
        $this->limitedRemainingText = $condition;

        return $this;
    }

    /**
     * The disk a stored path is read from. A path is resolved through a disk only once disk() or
     * visibility() is declared, so a bare value stays the URL it always was; a URL or `data:`
     * source is never resolved. A closure sees the source and the record.
     */
    public function disk(string|Closure|null $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * `public` or `private`, as on FileUpload: a private file gets a signed temporary URL where the
     * disk can sign one. Unset, a disk named `public` is public and any other is private, as in v5.
     * Declaring it resolves paths through the default disk when disk() names none.
     */
    public function visibility(string|Closure|null $visibility): static
    {
        if (is_string($visibility)) {
            self::assertVisibility($visibility);
        }

        $this->visibility = $visibility;

        return $this;
    }

    /**
     * What draws when the value is blank, or names a file the disk does not hold. A closure sees
     * the source and the record.
     */
    public function defaultImageUrl(string|Closure|null $url): static
    {
        $this->defaultImageUrl = $url;

        return $this;
    }

    /**
     * Whether a stored path is checked to exist before its URL is built; on by default, as in v5.
     * Turn it off on a remote disk to save a request per image; a missing file then draws as a
     * broken image rather than the default.
     */
    public function checkFileExistence(bool|Closure $condition = true): static
    {
        $this->checkFileExistence = $condition;

        return $this;
    }

    private static function assertVisibility(string $visibility): void
    {
        if (! in_array($visibility, ['public', 'private'], true)) {
            throw new InvalidArgumentException(sprintf('visibility() accepts \'public\' or \'private\', not \'%s\'.', $visibility));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function imageDisplayProps(): array
    {
        $props = [];

        if ((bool) $this->evaluate($this->circular)) {
            $props['circular'] = true;
        }

        if ((bool) $this->evaluate($this->square)) {
            $props['square'] = true;
        }

        $props += $this->imageSizeProps();

        // A closure that reads the record resolves per row and rides each row's cell value.
        $attributes = $this->extraAttributesReadRecord('img') ? [] : $this->resolvedExtraAttributes('img');

        if ($attributes !== []) {
            $props['extraImgAttributes'] = (object) $attributes;
        }

        if (! $this->isStacked()) {
            return $props;
        }

        $props['stacked'] = true;
        // Defaulted here rather than in the renderer so the wire states the geometry it means.
        $props['overlap'] = $this->overlap ?? 2;
        $props['ring'] = $this->ring ?? 2;

        if ($this->imageLimit !== null) {
            $props['limit'] = $this->imageLimit;

            if ((bool) $this->evaluate($this->limitedRemainingText)) {
                $props['limitedRemainingText'] = true;
            }
        }

        return $props;
    }

    /**
     * `size` when both axes resolve to one length, the shape imageSize() has always written, else
     * each set axis under the name the Image prime uses.
     *
     * @return array<string, string>
     */
    private function imageSizeProps(): array
    {
        $width = $this->resolvedImageLength($this->imageWidth, 'width');
        $height = $this->resolvedImageLength($this->imageHeight, 'height');

        if ($width !== null && $width === $height) {
            return ['size' => $width];
        }

        return array_filter(['imageWidth' => $width, 'imageHeight' => $height], static fn (?string $length): bool => $length !== null);
    }

    private function resolvedImageLength(int|string|Closure|null $length, string $axis): ?string
    {
        if (! $length instanceof Closure) {
            return $length === null ? null : (string) $length;
        }

        $resolved = $this->evaluate($length);

        if ($resolved === null) {
            return null;
        }

        if (! is_int($resolved) && ! is_string($resolved)) {
            throw new InvalidArgumentException(sprintf(
                'The image %s closure on %s "%s" must resolve to an integer, a CSS length or null, got %s.',
                $axis,
                $this->selfInjectionName(),
                $this->stateKey(),
                get_debug_type($resolved),
            ));
        }

        return self::imageLength($resolved);
    }

    /**
     * The image cell. `{ value, alt }` for a single source; for a stacked list `{ images: [{
     * value, alt }, ...], overflow?: n }`, truncated to limit() here.
     */
    protected function serializeImageCell(mixed $value, mixed $record = null): mixed
    {
        if (! $this->isStacked()) {
            return [
                'value' => $this->imageUrl($value, $record),
                'alt' => $this->resolveAlt($value, $record),
            ] + $this->cellDecoration($value, $record);
        }

        $sources = is_iterable($value) ? [...$value] : [$value];
        $sources = array_values(array_filter($sources, static fn (mixed $source): bool => $source !== null && $source !== ''));

        if ($sources === [] && $this->imageDefault($value, $record) !== null) {
            $sources = [null];
        }

        $overflow = 0;

        if ($this->imageLimit !== null && count($sources) > $this->imageLimit) {
            $overflow = count($sources) - $this->imageLimit;
            $sources = array_slice($sources, 0, $this->imageLimit);
        }

        $images = array_map(fn (int $index, mixed $source): array => [
            'value' => $this->imageUrl($source, $record),
            // Each image is named from its own source, so an alt() closure sees one image at a
            // time and also receives `index`. An image source often cannot be traced back to a
            // person, so without the position a stack would repeat one shared label ("Members,
            // Members, Members"), which passes axe and tells a screen-reader user nothing.
            'alt' => $this->resolveAlt($source, $record, $index),
        ], array_keys($sources), $sources);

        // A source the disk does not hold and no default stands in for draws nothing.
        $cell = ['images' => array_values(array_filter($images, static fn (array $image): bool => $image['value'] !== null))];

        // The count crosses only when limitedRemainingText() asked for it, as in v5, so the
        // wire describes what is drawn and the renderer paints a "+N" whenever it receives one.
        if ($overflow > 0 && (bool) $this->evaluate($this->limitedRemainingText)) {
            $cell['overflow'] = $overflow;
        }

        return $cell + $this->cellDecoration($value, $record);
    }

    /**
     * The URL one source draws from: the formatted value, built through the declared disk when it
     * is a stored path, and the default image where the value is blank or the file is missing.
     */
    private function imageUrl(mixed $source, mixed $record): mixed
    {
        $url = $this->format($source, $record);

        if (! is_string($url) || $url === '') {
            return $this->imageDefault($source, $record) ?? $url;
        }

        $injections = $this->displayInjections($source, $record);
        $disk = $this->stringOrNull($this->evaluate($this->disk, $injections));
        $visibility = $this->stringOrNull($this->evaluate($this->visibility, $injections));

        if (($disk === null && $visibility === null) || filter_var($url, FILTER_VALIDATE_URL) !== false || str_starts_with($url, 'data:')) {
            return $url;
        }

        if ($visibility !== null) {
            self::assertVisibility($visibility);
        }

        $disk = $disk === '' || $disk === null ? config()->string('filesystems.default') : $disk;
        $visibility ??= $disk === 'public' ? 'public' : 'private';

        return $this->storedImageUrl($disk, $url, $visibility, $injections) ?? $this->imageDefault($source, $record);
    }

    /**
     * Null when the file is missing, a signed URL for a private one where the disk can sign, and
     * the plain URL otherwise.
     *
     * @param  array<string, mixed>  $injections
     */
    private function storedImageUrl(string $disk, string $path, string $visibility, array $injections): ?string
    {
        $storage = Storage::disk($disk);

        if ((bool) $this->evaluate($this->checkFileExistence, $injections)) {
            try {
                if (! $storage->exists($path)) {
                    return null;
                }
            } catch (UnableToCheckFileExistence) {
                return null;
            }
        }

        if ($visibility === 'private') {
            try {
                return $storage->temporaryUrl($path, now()->addMinutes(30)->endOfHour());
            } catch (Throwable) {
                // A disk that cannot sign falls through to its plain URL, as in v5.
            }
        }

        return $storage->url($path);
    }

    private function imageDefault(mixed $source, mixed $record): ?string
    {
        $default = $this->stringOrNull($this->evaluate($this->defaultImageUrl, $this->displayInjections($source, $record)));

        return $default === '' ? null : $default;
    }

    protected function isStacked(): bool
    {
        return (bool) $this->evaluate($this->stacked);
    }

    /**
     * overlap(), ring() and limit() describe how a list of images is laid out, so none means
     * anything without stacked(), and all three are refused. The guard fires in either declaration
     * order because every setter that can create the pair calls it.
     */
    private function guardStackingConfiguration(): void
    {
        if ($this->isStacked()) {
            return;
        }

        $set = match (true) {
            $this->overlap !== null => 'overlap()',
            $this->ring !== null => 'ring()',
            $this->imageLimit !== null => 'limit()',
            default => null,
        };

        if ($set !== null) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" sets %s without stacked(); overlap(), ring() and limit() describe a stacked list of images, so none means anything on a single image.',
                $this->selfInjectionName(),
                $this->stateKey(),
                $set,
            ));
        }
    }

    private function resolveAlt(mixed $value, mixed $record, ?int $index = null): string
    {
        if ($this->alt instanceof Closure) {
            $extra = $index === null ? [] : ['index' => $index];
            $alt = $this->stringOrNull($this->evaluate($this->alt, $this->displayInjections($value, $record) + $extra));

            if ($alt !== null && $alt !== '') {
                return $alt;
            }
        } elseif (is_string($this->alt)) {
            return $this->alt;
        }

        // A missing or unusable alt falls back to the label rather than an empty alt. getLabel()
        // always derives one, so an unlabelled component reads "Avatar url" rather than the raw
        // `avatar_url` a screen reader would spell out.
        return $this->getLabel();
    }

    /**
     * The image cell: `{ value, alt }`, the formatted source and an always non-empty alt. Wired
     * through the trait so ImageColumn and ImageEntry cannot drift.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeImageCell($value, $record);
    }
}
