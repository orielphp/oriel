<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The display half of the 2026-10-19 API review, round 1: the image size trio and its disk, the
 * label closure on columns and entries, copyMessage() implying copyable(), dataset options on a
 * chart, markdown() on text, and an entry reading the record of the Form it sits in.
 */
class ArdMember extends Model
{
    protected $table = 'ard_members';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<ArdProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(ArdProfile::class, 'ard_member_id');
    }
}

class ArdProfile extends Model
{
    protected $table = 'ard_profiles';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('ard_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ard_profiles', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('ard_member_id');
        $table->string('bio');
    });
});

/** One entry's serialized props, read from an infolist holding $record. */
function ardEntryProps(TextEntry|ImageEntry $entry, mixed $record): array
{
    return Infolist::make()->schema([$entry])->record($record)->toNode()['children'][0]['props'];
}

// --- Image size: imageSize(), imageWidth(), imageHeight() --------------------

it('draws both axes from imageSize(), and keeps size() as the same call', function (): void {
    expect(ImageColumn::make('a')->imageSize(24)->toArray()['size'])->toBe('24px')
        ->and(ImageColumn::make('a')->imageSize('2.5rem')->toArray()['size'])->toBe('2.5rem')
        ->and(ImageColumn::make('a')->size(24)->toArray())->toBe(ImageColumn::make('a')->imageSize(24)->toArray())
        ->and(ardEntryProps(ImageEntry::make('a')->imageSize(24), ['a' => '/x.png'])['size'])->toBe('24px');
});

it('carries each axis under the Image prime\'s names when the two differ', function (): void {
    $width = ImageColumn::make('a')->imageWidth(64)->toArray();
    $both = ImageColumn::make('a')->imageWidth(64)->imageHeight('3rem')->toArray();

    expect($width)->toHaveKey('imageWidth', '64px')
        ->and($width)->not->toHaveKey('imageHeight')
        ->and($width)->not->toHaveKey('size')
        ->and($both)->toMatchArray(['imageWidth' => '64px', 'imageHeight' => '3rem'])
        ->and($both)->not->toHaveKey('size');
});

it('collapses two equal axes onto size, however they were set', function (): void {
    expect(ImageColumn::make('a')->imageWidth(32)->imageHeight('32px')->toArray())->toHaveKey('size', '32px')
        ->and(ImageColumn::make('a')->imageWidth(32)->imageHeight('32px')->toArray())->not->toHaveKey('imageWidth')
        ->and(ImageColumn::make('a')->imageSize(32)->imageHeight(48)->toArray())->toMatchArray(['imageWidth' => '32px', 'imageHeight' => '48px']);
});

it('resolves an image size closure once, at serialization, and treats null as unset', function (): void {
    expect(ImageColumn::make('a')->imageSize(fn (): int => 40)->toArray()['size'])->toBe('40px')
        ->and(ImageColumn::make('a')->imageWidth(fn (): string => '5rem')->toArray()['imageWidth'])->toBe('5rem')
        ->and(ImageColumn::make('a')->imageSize(fn (): ?int => null)->toArray())->not->toHaveKey('size')
        ->and(ardEntryProps(ImageEntry::make('a')->imageSize(fn (): int => 40), ['a' => '/x.png'])['size'])->toBe('40px');
});

it('refuses a width, a height or a closure result that is not a CSS length', function (): void {
    expect(fn (): ImageColumn => ImageColumn::make('a')->imageWidth('wide'))
        ->toThrow(InvalidArgumentException::class, 'The image size [wide] is not a CSS length')
        ->and(fn (): ImageColumn => ImageColumn::make('a')->imageHeight('lg'))
        ->toThrow(InvalidArgumentException::class, 'imageSize(48)')
        ->and(fn (): array => ImageColumn::make('a')->imageSize(fn (): string => 'wide')->toArray())
        ->toThrow(InvalidArgumentException::class, 'The image size [wide] is not a CSS length')
        ->and(fn (): array => ImageColumn::make('a')->imageWidth(fn (): array => [])->toArray())
        ->toThrow(InvalidArgumentException::class, 'must resolve to an integer, a CSS length or null, got array')
        ->and(ImageColumn::make('a')->imageWidth('4rem')->toArray()['imageWidth'])->toBe('4rem');
});

it('refuses a size closure that asks for the record, which a column has none of', function (): void {
    expect(fn (): array => ImageColumn::make('a')->imageSize(fn ($record): int => 1)->toArray())
        ->toThrow(InvalidArgumentException::class, 'Unable to resolve closure parameter $record');
});

// --- Image limit() needs stacked() ------------------------------------------

it('refuses limit() on an image that is not stacked, which v5 draws and a single image cannot', function (): void {
    expect(fn (): ImageColumn => ImageColumn::make('a')->limit(2))
        ->toThrow(InvalidArgumentException::class, 'sets limit() without stacked()')
        ->and(fn (): ImageEntry => ImageEntry::make('a')->limit())
        ->toThrow(InvalidArgumentException::class, 'sets limit() without stacked()');
});

it('takes limit() once stacked() came first, and refuses the other order', function (): void {
    expect(ImageColumn::make('a')->stacked()->limit(2)->toArray())->toMatchArray(['stacked' => true, 'limit' => 2])
        ->and(fn (): ImageColumn => ImageColumn::make('a')->limit(2)->stacked())
        ->toThrow(InvalidArgumentException::class, 'without stacked()');
});

// --- Image disk, visibility and default image --------------------------------

it('builds a stored path\'s URL from the declared disk, and leaves a URL and a bare value alone', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('a/ada.png', 'x');

    $column = ImageColumn::make('avatar')->disk('public');
    $plain = ImageColumn::make('avatar');

    expect($column->serializeCell('a/ada.png')['value'])->toBe(Storage::disk('public')->url('a/ada.png'))
        ->and($column->serializeCell('https://cdn.test/a.png')['value'])->toBe('https://cdn.test/a.png')
        ->and($column->serializeCell('data:image/png;base64,AAAA')['value'])->toBe('data:image/png;base64,AAAA')
        // The positive control for the declared disk: with none, the value is the URL, as before.
        ->and($plain->serializeCell('a/ada.png')['value'])->toBe('a/ada.png');
});

it('draws nothing for a stored path the disk does not hold, and the default image when one is declared', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('a/ada.png', 'x');

    $column = ImageColumn::make('avatar')->disk('public');
    $withDefault = ImageColumn::make('avatar')->disk('public')->defaultImageUrl('/img/anon.png');

    expect($column->serializeCell('a/missing.png')['value'])->toBeNull()
        ->and($withDefault->serializeCell('a/missing.png')['value'])->toBe('/img/anon.png')
        ->and($withDefault->serializeCell('a/ada.png')['value'])->toBe(Storage::disk('public')->url('a/ada.png'));
});

it('skips the existence check when asked, trading the default for a request saved', function (): void {
    Storage::fake('public');

    $column = ImageColumn::make('avatar')->disk('public')->checkFileExistence(false);

    expect($column->serializeCell('a/missing.png')['value'])->toBe(Storage::disk('public')->url('a/missing.png'))
        // The positive control: with the check on, the same missing path draws nothing.
        ->and(ImageColumn::make('avatar')->disk('public')->serializeCell('a/missing.png')['value'])->toBeNull();
});

it('signs a private file\'s URL where the disk can, and falls back to the plain URL where it cannot', function (): void {
    $filesystem = Mockery::mock(FilesystemAdapter::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('url')->andReturnUsing(static fn (string $path): string => '/files/'.$path);
    $filesystem->shouldReceive('temporaryUrl')->once()->andThrow(new RuntimeException('This driver does not support creating temporary URLs.'));
    Storage::set('vault', $filesystem);

    // No signer: v5's fall-through to the plain URL.
    expect(ImageColumn::make('avatar')->disk('vault')->visibility('private')->serializeCell('a/ada.png')['value'])->toBe('/files/a/ada.png');

    $signing = Mockery::mock(FilesystemAdapter::class);
    $signing->shouldReceive('exists')->andReturn(true);
    $signing->shouldReceive('url')->andReturnUsing(static fn (string $path): string => '/files/'.$path);
    $signing->shouldReceive('temporaryUrl')->andReturnUsing(static fn (string $path): string => 'https://signed.test/'.$path);
    Storage::set('vault', $signing);

    expect(ImageColumn::make('avatar')->disk('vault')->visibility('private')->serializeCell('a/ada.png')['value'])->toBe('https://signed.test/a/ada.png')
        ->and(ImageColumn::make('avatar')->disk('vault')->visibility('public')->serializeCell('a/ada.png')['value'])->toBe('/files/a/ada.png')
        // v5's rule when visibility is unset: any disk but the one named public is private.
        ->and(ImageColumn::make('avatar')->disk('vault')->serializeCell('a/ada.png')['value'])->toBe('https://signed.test/a/ada.png');
});

it('refuses a visibility that is neither public nor private', function (): void {
    expect(fn (): ImageColumn => ImageColumn::make('a')->visibility('hidden'))
        ->toThrow(InvalidArgumentException::class, 'visibility() accepts \'public\' or \'private\', not \'hidden\'')
        ->and(fn (): array => ImageColumn::make('a')->visibility(fn (): string => 'hidden')->serializeCell('a/b.png'))
        ->toThrow(InvalidArgumentException::class, 'not \'hidden\'');
});

it('draws the default image for a blank value, single or stacked, and not for a present one', function (): void {
    $single = ImageColumn::make('avatar')->defaultImageUrl('/img/anon.png');
    $stacked = ImageColumn::make('avatars')->stacked()->defaultImageUrl('/img/anon.png');

    expect($single->serializeCell(null)['value'])->toBe('/img/anon.png')
        ->and($single->serializeCell('')['value'])->toBe('/img/anon.png')
        ->and($single->serializeCell('/a.png')['value'])->toBe('/a.png')
        ->and(array_column($stacked->serializeCell([])['images'], 'value'))->toBe(['/img/anon.png'])
        ->and(array_column($stacked->serializeCell(['/a.png', '/b.png'])['images'], 'value'))->toBe(['/a.png', '/b.png'])
        // The positive control: no default, nothing drawn.
        ->and(ImageColumn::make('avatars')->stacked()->serializeCell([])['images'])->toBe([])
        ->and(ImageColumn::make('avatar')->serializeCell(null)['value'])->toBeNull();
});

it('hands the source and the record to a disk, visibility and default closure', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('a/ada.png', 'x');

    $column = ImageColumn::make('avatar')
        ->disk(fn (array $record): string => $record['disk'])
        ->defaultImageUrl(fn (?string $state): string => '/img/'.($state ?? 'blank').'.png');

    expect($column->serializeCell('a/ada.png', ['disk' => 'public'])['value'])->toBe(Storage::disk('public')->url('a/ada.png'))
        ->and($column->serializeCell('a/gone.png', ['disk' => 'public'])['value'])->toBe('/img/a/gone.png.png');
});

// --- Column and entry labels as closures --------------------------------------

it('resolves a column or entry label closure when it serializes', function (): void {
    expect(TextColumn::make('name')->label(fn (): string => 'Full name')->toArray()['label'])->toBe('Full name')
        ->and(ardEntryProps(TextEntry::make('name')->label(fn (): string => 'Full name'), ['name' => 'Ada'])['label'])->toBe('Full name')
        ->and(TextColumn::make('name')->label('Full name')->toArray()['label'])->toBe('Full name');
});

it('falls back to the derived label for a closure that resolves null, and refuses one that resolves a non string', function (): void {
    expect(TextColumn::make('created_at')->label(fn (): ?string => null)->toArray()['label'])->toBe('Created at')
        ->and(fn (): array => TextColumn::make('name')->label(fn (): int => 5)->toArray())
        ->toThrow(InvalidArgumentException::class, 'A label closure on "name" must resolve to a string or null, got int');
});

it('widens a table group\'s label the same way, since the group shares the concern', function (): void {
    expect(Group::make('owner')->label(fn (): string => 'Owner')->getLabel())->toBe('Owner')
        ->and(Group::make('owner')->label('Owner')->getLabel())->toBe('Owner');
});

it('leaves an image alt on the resolved label, so a closure label names the image too', function (): void {
    expect(ImageColumn::make('avatar')->label(fn (): string => 'Profile photo')->serializeCell('/a.png')['alt'])->toBe('Profile photo');
});

it('refuses a column label closure that asks for the record, which a label has none of', function (): void {
    expect(fn (): array => TextColumn::make('name')->label(fn ($record): string => 'x')->toArray())
        ->toThrow(InvalidArgumentException::class, 'Unable to resolve closure parameter $record');
});

// --- copyMessage() implies copyable() ------------------------------------------

it('makes a column or entry copyable when it is given a copy message, as Text is', function (): void {
    expect(TextColumn::make('ref')->copyMessage('Copied')->toArray())->toMatchArray(['copyable' => true, 'copyMessage' => 'Copied'])
        ->and(ardEntryProps(TextEntry::make('ref')->copyMessage('Copied'), ['ref' => 'A1']))->toMatchArray(['copyable' => true, 'copyMessage' => 'Copied'])
        ->and(ColorColumn::make('hex')->copyMessage('Copied')->toArray())->toMatchArray(['copyable' => true, 'copyMessage' => 'Copied'])
        ->and(Text::make('A1')->copyMessage('Copied')->toNode()['props'])->toMatchArray(['copyable' => true, 'copyMessage' => 'Copied']);
});

it('exempts a null message, which clears one and implies nothing', function (): void {
    expect(TextColumn::make('ref')->copyMessage(null)->toArray())->not->toHaveKey('copyable')
        ->and(TextColumn::make('ref')->copyable()->copyMessage('Copied')->copyMessage(null)->toArray())->toMatchArray(['copyable' => true])
        ->and(TextColumn::make('ref')->copyable()->copyMessage('Copied')->copyMessage(null)->toArray())->not->toHaveKey('copyMessage');
});

it('keeps a copyable closure the author declared, on a column, an entry and Text alike', function (): void {
    $off = fn (): bool => false;

    expect(TextColumn::make('ref')->copyable($off)->copyMessage('Copied')->toArray())->not->toHaveKey('copyable')
        ->and(TextColumn::make('ref')->copyMessage('Copied')->toArray())->toHaveKey('copyable')
        ->and(Text::make('A1')->copyable($off)->copyMessage('Copied')->toNode()['props'])->not->toHaveKey('copyable')
        ->and(Text::make('A1')->copyMessage('Copied')->toNode()['props'])->toHaveKey('copyable');
});

it('refuses the copy a message implies where the column is also a link', function (): void {
    expect(fn (): TextColumn => TextColumn::make('ref')->url('/x')->copyMessage('Copied'))
        ->toThrow(InvalidArgumentException::class);
});

// --- Chart dataset options -------------------------------------------------------

it('carries a series\' Chart.js options on its dataset, and nothing when it has none', function (): void {
    $props = Chart::make('Revenue')
        ->labels(['Q1', 'Q2'])
        ->dataset('Revenue', [1, 2])
        ->dataset('Margin', [3, 4], 'success', ['type' => 'line', 'yAxisID' => 'y1', 'fill' => true])
        ->toNode()['props'];

    expect($props['datasets'][0])->toBe(['label' => 'Revenue', 'data' => [1, 2]])
        ->and($props['datasets'][1])->toBe([
            'label' => 'Margin',
            'data' => [3, 4],
            'color' => 'success',
            'options' => ['type' => 'line', 'yAxisID' => 'y1', 'fill' => true],
        ]);
});

// --- markdown() on text ------------------------------------------------------------

it('renders markdown as sanitized html in the one markup cell, on an entry and a column alike', function (): void {
    $source = "**bold** and [docs](https://example.test/docs)\n\n- one\n- two";

    $entry = TextEntry::make('body')->markdown()->serializeCell($source);
    $column = TextColumn::make('body')->markdown()->serializeCell($source);

    expect($entry)->toBe($column)
        ->and(array_keys($entry))->toBe(['html'])
        ->and($entry['html'])->toContain('<strong>bold</strong>')
        ->and($entry['html'])->toContain('<a href="https://example.test/docs" rel="noopener noreferrer">docs</a>')
        ->and($entry['html'])->toContain('<li>one</li>');
});

it('neutralises a script tag and a javascript link in markdown, and keeps what is harmless beside them', function (): void {
    $source = "<script>window.__xss = 1</script>\n\n[click](javascript:alert(1))\n\n![pic](data:text/html;base64,AAAA)\n\n<img src=x onerror=alert(1)>\n\n**kept**";

    $html = TextEntry::make('body')->markdown()->serializeCell($source)['html'];

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('onerror=')
        ->and($html)->not->toContain('data:text/html')
        // The positive control: the same cell still carries the markdown it should.
        ->and($html)->toContain('<strong>kept</strong>')
        ->and($html)->toContain('click');
});

it('crosses the same belt html() does, so formatStateUsing markup is converted first and sanitized after', function (): void {
    $cell = TextEntry::make('body')->markdown()->formatStateUsing(static fn (string $state): string => '*'.$state.'*')->serializeCell('hi');

    expect($cell)->toBe(['html' => "<p><em>hi</em></p>\n"]);
});

it('renders a blank markdown state as null, so the placeholder path applies', function (): void {
    expect(TextEntry::make('body')->markdown()->serializeCell(null))->toBeNull()
        ->and(TextEntry::make('body')->markdown()->serializeCell('  '))->toBeNull()
        ->and(TextEntry::make('body')->markdown(false)->serializeCell('**x**'))->toBe('**x**');
});

it('takes a markdown condition closure and reports itself as rich content', function (): void {
    $on = TextEntry::make('body')->markdown(fn (): bool => true);

    expect($on->isMarkdown())->toBeTrue()
        ->and($on->isHtml())->toBeTrue()
        ->and(TextEntry::make('body')->markdown(fn (): bool => false)->isHtml())->toBeFalse()
        ->and(TextEntry::make('body')->html()->isMarkdown())->toBeFalse();
});

it('refuses markdown beside a truncation or a badge, as html does, and merge tags without html()', function (): void {
    expect(fn (): array => TextEntry::make('body')->markdown()->limit(20)->toNode())
        ->toThrow(InvalidArgumentException::class, 'cuts a tag in half')
        ->and(fn (): array => TextColumn::make('body')->markdown()->badge()->toArray())
        ->toThrow(InvalidArgumentException::class, 'scalar chip')
        ->and(fn (): array => TextEntry::make('body')->markdown()->mergeTags(['a' => 'b'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'need html()')
        ->and(TextColumn::make('body')->markdown()->toArray())->toBeArray();
});

// --- An entry in a Form reads the form's record --------------------------------------

it('reads an entry\'s value from the record of the Form it sits in, nested in containers too', function (): void {
    $member = ArdMember::query()->create(['name' => 'Ada']);

    $node = Form::make('/members')->record($member)->schema([
        TextEntry::make('name'),
        Section::make('Details')->schema([TextEntry::make('name')->label('Again')]),
    ])->toNode();

    expect($node['children'][0]['props']['value'])->toBe('Ada')
        ->and($node['children'][1]['children'][0]['props']['value'])->toBe('Ada');
});

it('lets an entry\'s own infolist record win over the form\'s', function (): void {
    $member = ArdMember::query()->create(['name' => 'Ada']);

    $node = Form::make('/members')->record($member)->schema([
        Infolist::make()->record(['name' => 'Grace'])->schema([TextEntry::make('name')]),
    ])->toNode();

    expect($node['children'][0]['children'][0]['props']['value'])->toBe('Grace');
});

it('still refuses an entry in a form that has no record, naming the form as a way out', function (): void {
    expect(fn (): array => Form::make('/members')->schema([TextEntry::make('name')])->toNode())
        ->toThrow(RuntimeException::class, 'The entry "name" has no record to resolve against. An entry reads its value from the record its Infolist provides, or from the record of the Form it sits in');
});

it('keeps refusing an entry inside a relation container, which is bound to the related record', function (): void {
    $member = ArdMember::query()->create(['name' => 'Ada']);
    ArdProfile::query()->create(['ard_member_id' => $member->getKey(), 'bio' => 'Mathematician']);

    $form = static fn (Form $form): Form => $form->record($member);

    // The positive control: the same form reads its own record outside the container.
    expect($form(Form::make('/members')->schema([
        TextEntry::make('name'),
        Section::make('Profile')->relationship('profile')->schema([]),
    ]))->toNode()['children'][0]['props']['value'])->toBe('Ada');

    expect(fn (): array => $form(Form::make('/members')->schema([
        Section::make('Profile')->relationship('profile')->schema([TextEntry::make('bio')]),
    ]))->toNode())
        ->toThrow(RuntimeException::class, 'An entry inside a relation container does not read the related record.');
});
