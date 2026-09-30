<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\RichContent\FileAttachmentId;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Envelope;

/**
 * Merge tags (vocabulary on the editor, resolution on display) and private attachments (an
 * encrypted id re-signed on every fill and render).
 */
function mergeTagProps(RichEditor $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

function tag(string $id): string
{
    return '<span data-type="mergeTag" data-id="'.$id.'"></span>';
}

function renderTags(string $html, array $tags): string
{
    return (new RichContentRenderer)->mergeTags($tags)->render($html);
}

/** @return list<string|null> every image's src, read as a browser would, after character references decode */
function imageSources(string $html): array
{
    $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

    return array_map(fn (Element $image): ?string => $image->getAttribute('src'), iterator_to_array($document->querySelectorAll('img')));
}

// ---------------------------------------------------------------------------
// The vocabulary, on the editor
// ---------------------------------------------------------------------------

it('normalizes a list and a map as v5 does, a list entry being its own label', function () {
    expect(RichEditor::make('body')->mergeTags(['name', 'today' => "Today's date"])->getMergeTags())
        ->toBe(['name' => 'name', 'today' => "Today's date"]);
});

it('carries the vocabulary, the panel, the button and its chrome only when tags are declared', function () {
    $props = mergeTagProps(RichEditor::make('body')->mergeTags(['name' => 'Full name'])->activePanel('mergeTags'));

    expect($props['mergeTags'])->toBe(['name' => 'Full name'])
        ->and($props['activePanel'])->toBe('mergeTags')
        // The default toolbar gains the button, so the toolbar itself still does not travel.
        ->and($props)->not->toHaveKey('toolbarButtons')
        ->and($props['translations'])->toMatchArray([
            'mergeTags' => 'Merge tags',
            'closePanel' => 'Close panel',
            'noMergeTagSearchResults' => 'No merge tag results.',
        ]);

    $plain = mergeTagProps(RichEditor::make('body'));

    expect($plain)->not->toHaveKeys(['mergeTags', 'activePanel'])
        ->and($plain['translations'])->not->toHaveKeys(['mergeTags', 'closePanel', 'noMergeTagSearchResults']);
});

it('adds the button to the fifth default group, after attachFiles, as v5 does', function () {
    $field = RichEditor::make('body')->fileAttachmentsUsing('/attach')->mergeTags(['name']);

    expect($field->hasToolbarButton('mergeTags'))->toBeTrue()
        ->and(RichEditor::make('body')->hasToolbarButton('mergeTags'))->toBeFalse();
});

it('evaluates a closure vocabulary and the empty-search message', function () {
    $props = mergeTagProps(RichEditor::make('body')
        ->mergeTags(fn (): array => ['entry_field:ab12' => 'Entry title'])
        ->noMergeTagSearchResultsMessage(fn (): string => 'Nothing matches.'));

    expect($props['mergeTags'])->toBe(['entry_field:ab12' => 'Entry title'])
        ->and($props['translations']['noMergeTagSearchResults'])->toBe('Nothing matches.');
});

it('refuses a button, or a panel, that would open nothing', function (Closure $build, string $message) {
    expect(fn () => mergeTagProps($build()))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'the button without tags' => [fn () => RichEditor::make('body')->toolbarButtons([['bold', 'mergeTags']]), 'declares no mergeTags()'],
    'the panel without tags' => [fn () => RichEditor::make('body')->activePanel('mergeTags'), 'names no panel it draws'],
    'an unbuilt panel' => [fn () => RichEditor::make('body')->mergeTags(['name'])->activePanel('customBlocks'), 'names no panel it draws'],
]);

it('refuses a label that is not a non-empty string', function (array $tags) {
    RichEditor::make('body')->mergeTags($tags)->getMergeTags();
})->with([
    'a number' => [['name' => 5]],
    'empty' => [['name' => '']],
])->throws(InvalidArgumentException::class, 'must be a non-empty string');

// ---------------------------------------------------------------------------
// Resolution, and the trust statement: values reach the page only through both belts
// ---------------------------------------------------------------------------

it('resolves a tag to its value as escaped text', function () {
    expect(renderTags('<p>Dear '.tag('name').'</p>', ['name' => '<b>Ann</b> & Co']))
        ->toBe('<p>Dear &lt;b&gt;Ann&lt;/b&gt; &amp; Co</p>');
});

it('renders an Htmlable value as markup, and both belts still apply to it', function () {
    $html = renderTags('<p>'.tag('link').'</p>', [
        'link' => new HtmlString('<a href="/profile">Profile</a><script>window.__xss=1</script><a href="javascript:alert(1)">x</a><span class="fixed inset-0">y</span>'),
    ]);

    expect($html)->toContain('<a href="/profile" rel="noopener noreferrer">Profile</a>')
        ->not->toContain('script')
        ->not->toContain('javascript')
        ->not->toContain('fixed inset-0');
});

it('renders a tag the map lacks as nothing, and leaves every tag alone when there is no map', function () {
    expect(renderTags('<p>A'.tag('gone').'B</p>', ['name' => 'Ann']))->toBe('<p>AB</p>')
        ->and((new RichContentRenderer)->render('<p>A'.tag('name').'B</p>'))->toBe('<p>A<span></span>B</p>');
});

it('leaves a span with no id alone', function () {
    expect(renderTags('<p><span data-type="mergeTag">kept</span></p>', ['name' => 'Ann']))->toBe('<p><span>kept</span></p>');
});

it('calls a closure once however often its tag appears, and never when it does not', function () {
    $calls = ['name' => 0, 'absent' => 0];

    $html = renderTags('<p>'.tag('name').tag('name').tag('name').'</p>', [
        'name' => function () use (&$calls): string {
            $calls['name']++;

            return 'Ann';
        },
        'absent' => function () use (&$calls): string {
            $calls['absent']++;

            return 'x';
        },
    ]);

    expect($html)->toBe('<p>AnnAnnAnn</p>')->and($calls)->toBe(['name' => 1, 'absent' => 0]);
});

it('never resolves a tag that a value itself carries', function () {
    $html = renderTags('<p>'.tag('bio').'</p>', [
        'bio' => new HtmlString('Hi '.tag('secret')),
        'secret' => 'LEAKED',
    ]);

    expect($html)->not->toContain('LEAKED')->toBe('<p>Hi <span></span></p>');
});

it('agrees with the editor on which spans are tags: any case for the name, exact case for the value', function () {
    expect(renderTags('<p><SPAN DATA-TYPE="mergeTag" DATA-ID="name"></SPAN></p>', ['name' => 'Ann']))->toBe('<p>Ann</p>')
        ->and(renderTags('<p><span data-type="MergeTag" data-id="name">kept</span></p>', ['name' => 'Ann']))->toBe('<p><span>kept</span></p>')
        // A character reference decodes before matching, in the browser's parser and here alike.
        ->and(renderTags('<p><span data-type="merge&#84;ag" data-id="name"></span></p>', ['name' => 'Ann']))->toBe('<p>Ann</p>');
});

it('discards whatever a resolved span held', function () {
    expect(renderTags('<p><span data-type="mergeTag" data-id="name"><img src="x" onerror="alert(1)">Label</span></p>', ['name' => 'Ann']))
        ->toBe('<p>Ann</p>');
});

it('accepts numbers, Stringables and null', function () {
    expect(renderTags('<p>'.tag('a').'|'.tag('b').'|'.tag('c').'|'.tag('d').'</p>', [
        'a' => 3,
        'b' => 2.5,
        'c' => str('Ann'),
        'd' => null,
    ]))->toBe('<p>3|2.5|Ann|</p>');
});

it('keeps multibyte text intact through the resolution pass', function () {
    expect(renderTags('<p>Café ✓ '.tag('name').' — 東京</p>', ['name' => 'Zoë']))->toBe('<p>Café ✓ Zoë — 東京</p>');
});

it('leaves content with no tags byte-for-byte to the sanitizer', function () {
    $html = '<p>Plain <strong>text</strong></p>';

    expect(renderTags($html, ['name' => 'Ann']))->toBe((new RichContentRenderer)->render($html));
});

// ---------------------------------------------------------------------------
// The display door
// ---------------------------------------------------------------------------

it('resolves tags against the record on a TextEntry and a TextColumn alike', function () {
    $record = ['name' => 'Ann'];
    $value = '<p>Dear '.tag('name').', '.tag('lazy').'</p>';

    $entry = TextEntry::make('body')->html()->mergeTags(fn ($record): array => [
        'name' => $record['name'],
        'lazy' => fn ($record): string => strtoupper($record['name']),
    ]);

    expect($entry->serializeCell($value, $record))->toBe(['html' => '<p>Dear Ann, ANN</p>'])
        ->and(TextColumn::make('body')->html()->mergeTags(['name' => fn ($record) => $record['name'], 'lazy' => 'x'])->serializeCell($value, $record))
        ->toBe(['html' => '<p>Dear Ann, x</p>']);
});

it('refuses mergeTags() or getFileAttachmentUrlUsing() without html(), where they would do nothing', function (Closure $serialize) {
    $serialize();
})->with([
    'mergeTags on an entry' => [fn () => Envelope::make(TextEntry::make('body')->mergeTags(['name' => 'Ann']))->toArray()],
    'the attachment URL on a column' => [fn () => TextColumn::make('body')->getFileAttachmentUrlUsing(fn (): string => '/x')->toArray()],
])->throws(InvalidArgumentException::class, 'need html()');

// ---------------------------------------------------------------------------
// Private attachments
// ---------------------------------------------------------------------------

function signedTestUrls(string $disk): void
{
    Storage::fake($disk);
    Storage::disk($disk)->buildTemporaryUrlsUsing(fn (string $path): string => "https://signed.test/{$path}?sig=1");
}

it('re-signs an id this application issued, and leaves anything else with the src it was stored with', function () {
    signedTestUrls('local');
    $id = FileAttachmentId::encode('local', 'rich/a.png', 'private');

    $html = (new RichContentRenderer)->render(
        '<p><img src="https://expired.test/a.png" data-id="'.$id.'" alt="a"></p>'
        .'<p><img src="https://kept.test/b.png" data-id="rich/b.png" alt="raw path"></p>'
        .'<p><img src="https://kept.test/c.png" data-id="'.Crypt::encryptString('{"d":"local","p":"rich/c.png","v":"private"}').'" alt="no purpose"></p>',
    );

    expect(imageSources($html))->toBe([
        'https://signed.test/rich/a.png?sig=1',
        'https://kept.test/b.png',
        'https://kept.test/c.png',
    ]);
});

it('gives a public attachment its disk URL', function () {
    Storage::fake('public');
    $id = FileAttachmentId::encode('public', 'rich/a.png', 'public');

    expect(imageSources((new RichContentRenderer)->render('<img src="/old.png" data-id="'.$id.'" alt="a">')))
        ->toBe([Storage::disk('public')->url('rich/a.png')]);
});

it('decodes only a well-formed id of its own purpose', function () {
    expect(FileAttachmentId::decode(FileAttachmentId::encode('local', 'x.png', 'private')))
        ->toBe(['disk' => 'local', 'path' => 'x.png', 'visibility' => 'private'])
        ->and(FileAttachmentId::decode('rich/x.png'))->toBeNull()
        ->and(FileAttachmentId::decode(Crypt::encryptString('not json')))->toBeNull()
        ->and(FileAttachmentId::decode(Crypt::encryptString('{"o":"oriel-rich-attachment","d":"local","p":"x","v":"world"}')))->toBeNull();
});

it('hands a verified path to the display door callback with the record, and drops the src on null', function () {
    $id = FileAttachmentId::encode('local', 'rich/7/a.png', 'private');
    $record = ['id' => 7];
    $seen = [];

    $entry = TextEntry::make('body')->html()->getFileAttachmentUrlUsing(function (string $file, $record) use (&$seen): ?string {
        $seen[] = [$file, $record['id']];

        return str_starts_with($file, "rich/{$record['id']}/") ? "https://cdn.test/{$file}" : null;
    });

    expect(imageSources($entry->serializeCell('<img src="/x.png" data-id="'.$id.'" alt="a">', $record)['html']))
        ->toBe(['https://cdn.test/rich/7/a.png'])
        ->and(imageSources($entry->serializeCell('<img src="/x.png" data-id="'.$id.'" alt="a">', ['id' => 8])['html']))
        ->toBe([null])
        ->and($seen)->toBe([['rich/7/a.png', 7], ['rich/7/a.png', 8]]);
});

it('re-signs the editor default, unsanitized, so the edit surface shows the stored document', function () {
    signedTestUrls('local');
    $id = FileAttachmentId::encode('local', 'rich/a.png', 'private');
    $stored = '<p><img src="https://expired.test/a.png" data-id="'.$id.'" alt="a"></p><script>kept for the editor</script>';

    $default = mergeTagProps(RichEditor::make('body')->default($stored))['default'];

    expect(imageSources($default))->toBe(['https://signed.test/rich/a.png?sig=1'])
        ->and($default)->toContain('<script>kept for the editor</script>');
});

it('stores an attachment by its content with the sniffed type, and answers a URL and a decodable id', function () {
    signedTestUrls('local');
    // A real upload, not UploadedFile::fake(), whose type is read off the name rather than the bytes.
    $path = tempnam(sys_get_temp_dir(), 'oriel');
    file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $png = new UploadedFile($path, 'shot.html', null, null, true);

    $answer = RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->fileAttachmentsDisk('local')
        ->fileAttachmentsDirectory('rich')
        ->fileAttachmentsVisibility('private')
        ->saveUploadedFileAttachment($png);

    $attachment = FileAttachmentId::decode($answer['id']);

    expect($attachment['disk'])->toBe('local')
        ->and($attachment['visibility'])->toBe('private')
        // Named by what the bytes are, never by the reader's `.html`.
        ->and($attachment['path'])->toStartWith('rich/')->toEndWith('.png')
        ->and(Storage::disk('local')->exists($attachment['path']))->toBeTrue()
        ->and($answer['url'])->toBe("https://signed.test/{$attachment['path']}?sig=1");
});

it('moves a public attachment off the private local disk, as v5 does', function () {
    config(['filesystems.default' => 'local']);

    expect(RichEditor::make('body')->getFileAttachmentsDiskName())->toBe('public')
        ->and(RichEditor::make('body')->fileAttachmentsVisibility('private')->getFileAttachmentsDiskName())->toBe('local')
        ->and(fn () => RichEditor::make('body')->fileAttachmentsVisibility('world')->getFileAttachmentsVisibility())
        ->toThrow(InvalidArgumentException::class, 'must be "public" or "private"');
});

// ---------------------------------------------------------------------------
// The adversarial review's findings, each first reproduced red
// ---------------------------------------------------------------------------

it('resolves only within the sanitizer own input cap, so deep nesting cannot cost a parse', function () {
    $deep = '<p>data-id</p>'.str_repeat('<div>', 100000).'x'.str_repeat('</div>', 100000);

    $started = hrtime(true);
    (new RichContentRenderer)->mergeTags(['a' => 'b'])->render($deep);
    mergeTagProps(RichEditor::make('body')->default($deep));

    expect((hrtime(true) - $started) / 1e6)->toBeLessThan(1500);
});

it('never blanks a document by cutting a character in half at the cap', function (int $length) {
    $html = tag('n').'<p>'.str_repeat('é', 9973).'</p>';

    expect(strlen($html))->toBeLessThan(20000)
        ->and(renderTags($html, ['n' => str_repeat('a', $length)]))->not->toBe('');
})->with([51, 52, 53]);

it('renders an Htmlable value once however often its tag appears', function () {
    $renders = 0;
    $value = new class($renders) implements Htmlable
    {
        public function __construct(private int &$renders) {}

        public function toHtml(): string
        {
            $this->renders++;

            return '<em>x</em>';
        }
    };

    expect(renderTags('<p>'.tag('v').tag('v').tag('v').'</p>', ['v' => $value]))->toBe('<p><em>x</em><em>x</em><em>x</em></p>')
        ->and($renders)->toBe(1);
});

it('does not decode an id made with the application key directly, only with its purpose key', function () {
    $plain = Crypt::encryptString(json_encode(['o' => 'oriel-rich-attachment', 'd' => 'local', 'p' => 'x.png', 'v' => 'private']));

    expect(FileAttachmentId::decode($plain))->toBeNull();
});

it('decodes a payload under its own key only when the payload is one of ours', function (array $payload, bool $decodes) {
    $key = app('encrypter')->getKey();
    $derived = substr(hash_hmac('sha256', 'oriel-rich-attachment', $key, true), 0, strlen($key));
    $id = (new Encrypter($derived, config('app.cipher')))->encryptString(json_encode($payload));

    expect(FileAttachmentId::decode($id))->toBe($decodes ? ['disk' => 'local', 'path' => 'x.png', 'visibility' => 'private'] : null);
})->with([
    'the positive control' => [['o' => 'oriel-rich-attachment', 'd' => 'local', 'p' => 'x.png', 'v' => 'private'], true],
    'another purpose' => [['o' => 'oriel-something-else', 'd' => 'local', 'p' => 'x.png', 'v' => 'private'], false],
    'no purpose' => [['d' => 'local', 'p' => 'x.png', 'v' => 'private'], false],
    'a visibility we never issue' => [['o' => 'oriel-rich-attachment', 'd' => 'local', 'p' => 'x.png', 'v' => 'shared'], false],
    'a path that is not a string' => [['o' => 'oriel-rich-attachment', 'd' => 'local', 'p' => ['x.png'], 'v' => 'private'], false],
]);

it('decodes an id issued under a previous application key', function () {
    $id = FileAttachmentId::encode('local', 'x.png', 'private');
    $old = config('app.key');

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
    app()->forgetInstance('encrypter');

    expect(FileAttachmentId::decode($id))->toBe(['disk' => 'local', 'path' => 'x.png', 'visibility' => 'private']);
});

it('keeps the stored src, and reports, when an issued id can no longer be signed', function () {
    Exceptions::fake();
    $html = '<p><img src="/kept.png" data-id="'.FileAttachmentId::encode('nosuchdisk', 'a.png', 'private').'" alt="a"></p>';

    expect(imageSources((new RichContentRenderer)->render($html)))->toBe(['/kept.png'])
        ->and(imageSources(mergeTagProps(RichEditor::make('body')->default($html))['default']))->toBe(['/kept.png']);

    Exceptions::assertReported(InvalidArgumentException::class);
});

it('validates what it saves, so an unvalidated page cannot be stored as an attachment', function () {
    signedTestUrls('local');
    $path = tempnam(sys_get_temp_dir(), 'oriel');
    file_put_contents($path, '<!doctype html><html><body><script>alert(1)</script></body></html>');

    RichEditor::make('body')
        ->fileAttachmentsUsing('/attach')
        ->fileAttachmentsVisibility('private')
        ->saveUploadedFileAttachment(new UploadedFile($path, 'cat.png', null, null, true));
})->throws(ValidationException::class);

it('keeps a text value whole across a NUL', function () {
    expect(renderTags('<p>'.tag('a').'</p>', ['a' => "a\0b"]))->toBe("<p>a\u{FFFD}b</p>");
});

it('evaluates neither a nested tag nor a map with no tag to resolve', function () {
    $calls = 0;
    $count = function () use (&$calls): string {
        $calls++;

        return 'x';
    };

    renderTags('<p><span data-type="mergeTag" data-id="outer"><span data-type="mergeTag" data-id="inner"></span></span></p>', ['outer' => 'A', 'inner' => $count]);

    $entry = TextEntry::make('body')->html()->mergeTags(function () use (&$calls): array {
        $calls++;

        return [];
    });
    $entry->serializeCell('<p>plain</p>', []);

    expect($calls)->toBe(0);
});

it('renders a boolean as PHP casts it, and reports rather than throws on a value it cannot render', function () {
    Exceptions::fake();

    expect(renderTags('<p>'.tag('t').'|'.tag('f').'|'.tag('a').'</p>', ['t' => true, 'f' => false, 'a' => ['x']]))->toBe('<p>1||</p>');

    Exceptions::assertReported(fn (InvalidArgumentException $e): bool => str_contains($e->getMessage(), 'Merge tag [a]'));
});

it('reports a value closure that throws and renders that tag as nothing, leaving the page and the other tags whole', function () {
    Exceptions::fake();

    $boom = fn (): string => throw new RuntimeException('no owner on this record');

    expect(renderTags('<p>'.tag('a').'|'.tag('b').'</p>', ['a' => $boom, 'b' => 'kept']))->toBe('<p>|kept</p>');

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'no owner on this record');
});

it('stops expanding tags once the output is past the cut, so a large value is not copied per tag', function (Htmlable|string $value, string $expected) {
    $html = '<p>'.str_repeat(tag('big'), 420).'</p>';
    $renderer = (new RichContentRenderer)->mergeTags(['big' => $value]);

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    $out = $renderer->render($html);
    $grown = memory_get_peak_usage() - $before;

    // 420 copies of 1 MB is roughly 400 MB; one copy and the budget's stop is a few MB.
    expect($grown)->toBeLessThan(30 * 1024 * 1024)
        ->and($out)->toBe($expected);
})->with([
    'a text value' => [fn () => str_repeat('a', 1_000_000), '<p>'.str_repeat('a', 19_997).'</p>'],
    'an html value' => [fn () => new HtmlString('<b>'.str_repeat('a', 1_000_000).'</b>'), '<p><b>'.str_repeat('a', 19_994).'</b></p>'],
]);

it('still resolves every tag when the values are small', function () {
    expect(renderTags('<p>'.str_repeat(tag('a').'|', 420).'</p>', ['a' => 'x']))->toBe('<p>'.str_repeat('x|', 420).'</p>');
});

it('drops srcset and source, which the toolbar never writes and the media belt never checked', function () {
    $html = (new RichContentRenderer)->render('<img src="https://ok.test/a.png" srcset="data:image/png;base64,AAAA 1x" alt="a"><picture><source srcset="data:image/png;base64,AAAA"><img src="https://ok.test/b.png" alt="b"></picture>');

    expect($html)->not->toContain('srcset')->not->toContain('<source')->not->toContain('data:')
        ->and(imageSources($html))->toBe(['https://ok.test/a.png', 'https://ok.test/b.png']);
});
