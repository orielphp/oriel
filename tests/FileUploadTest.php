<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;
use Oriel\Oriel\Uploads\Rules\SignedUpload;
use Oriel\Oriel\Uploads\Upload;
use Oriel\Oriel\Uploads\UploadDescriptor;

/**
 * The field's wire shape and the token, which is the whole of what Oriel owns about an upload. The
 * application owns the route; these tests own the format and the guarantees that hang off it.
 */
beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config()->set('oriel.uploads', ['disk' => 'local', 'directory' => 'oriel-tmp', 'ttl' => 60]);
});

function uploadField(string $name = 'avatar'): FileUpload
{
    return FileUpload::make($name)->uploadUrl('/upload');
}

/** Backdates a temporary upload's file so the sweep sees it as stale. */
function ageTemporaryUpload(UploadDescriptor $descriptor, int $seconds): void
{
    $path = Storage::disk('local')->allFiles('oriel-tmp');
    $match = array_values(array_filter(
        $path,
        static fn (string $file): bool => str_ends_with($file, pathinfo($descriptor->name, PATHINFO_EXTENSION)),
    ));

    touch(Storage::disk('local')->path($match[0]), time() - $seconds);
}

describe('the wire shape', function (): void {
    it('carries the endpoint and nothing it was not asked for', function (): void {
        $props = uploadField()->label('Avatar')->toNode()['props'];

        expect($props['uploadUrl'])->toBe('/upload')
            ->and($props)->not->toHaveKey('multiple')
            ->and($props)->not->toHaveKey('image')
            ->and($props)->not->toHaveKey('acceptedFileTypes')
            ->and($props)->not->toHaveKey('files')
            ->and($props)->not->toHaveKey('default');
    });

    it('omits every default-valued flag, so a plain field stays small', function (): void {
        $props = uploadField()->multiple(false)->image(false)->acceptedFileTypes([])->toNode()['props'];

        expect($props)->not->toHaveKey('multiple')
            ->and($props)->not->toHaveKey('image')
            ->and($props)->not->toHaveKey('acceptedFileTypes');
    });

    it('emits the multiple flag and its bounds together', function (): void {
        $props = uploadField('attachments')->multiple()->maxFiles(3)->minFiles(1)->toNode()['props'];

        expect($props['multiple'])->toBeTrue()
            ->and($props['maxFiles'])->toBe(3)
            ->and($props['minFiles'])->toBe(1);
    });

    it('carries no validation rules, because the FormRequest owns them (ADR-0005)', function (): void {
        $props = uploadField()->maxSize(2048)->acceptedFileTypes(['image/png'])->toNode()['props'];

        // maxSize and acceptedFileTypes are the picker's affordance and the
        // client's pre-flight refusal. Nothing here is the enforcement, and no
        // key named `rules` exists to suggest otherwise.
        expect($props)->not->toHaveKey('rules')
            ->and($props['maxSize'])->toBe(2048);
    });
});

describe('construction guards', function (): void {
    it('refuses a field with no endpoint, rather than rendering an inert drop zone', function (): void {
        expect(fn (): array => FileUpload::make('avatar')->toNode())
            ->toThrow(InvalidArgumentException::class, 'requires uploadUrl()');
    });

    it('refuses maxFiles on a single-file field', function (): void {
        expect(fn (): array => uploadField()->maxFiles(3)->toNode())
            ->toThrow(InvalidArgumentException::class, 'applies to a multiple() upload');
    });

    it('refuses minFiles on a single-file field', function (): void {
        expect(fn (): array => uploadField()->minFiles(1)->toNode())
            ->toThrow(InvalidArgumentException::class, 'applies to a multiple() upload');
    });
});

describe('the stored-value contract (U4a)', function (): void {
    it('turns a record path into a retained token plus a descriptor', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');

        $field = uploadField()->disk('public');
        Form::make('/profile')->schema([$field])->fill(['avatar' => 'avatars/face.png']);

        $props = $field->toNode()['props'];

        expect($props['default'])->toBeString()
            ->and($props['files'])->toHaveCount(1)
            ->and($props['files'][0]['name'])->toBe('face.png')
            ->and($props['files'][0]['value'])->toBe($props['default'])
            ->and($props['files'][0]['size'])->toBe(5);
    });

    it('renders every stored file of a multiple field as its own descriptor', function (): void {
        Storage::disk('public')->put('docs/a.pdf', 'a');
        Storage::disk('public')->put('docs/b.pdf', 'bb');

        $field = uploadField('attachments')->multiple()->disk('public');
        Form::make('/p')->schema([$field])->fill(['attachments' => ['docs/a.pdf', 'docs/b.pdf']]);

        $props = $field->toNode()['props'];

        expect($props['default'])->toHaveCount(2)
            ->and($props['files'])->toHaveCount(2)
            ->and(array_column($props['files'], 'name'))->toBe(['a.pdf', 'b.pdf']);
    });

    it('ignores a fill it cannot resolve rather than guessing a disk', function (): void {
        $field = uploadField();
        Form::make('/profile')->schema([$field])->fill(['avatar' => 'avatars/face.png']);

        expect($field->toNode()['props'])->not->toHaveKey('files');
    });

    it('emits no descriptor for an empty record value', function (): void {
        $field = uploadField()->disk('public');
        Form::make('/profile')->schema([$field])->fill(['avatar' => null]);

        expect($field->toNode()['props'])->not->toHaveKey('files');
    });
});

describe('the token', function (): void {
    it('binds to the field it was minted for', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        expect(Upload::verify($descriptor->value, 'avatar'))->not->toBeNull()
            ->and(Upload::verify($descriptor->value, 'attachments'))->toBeNull();
    });

    it('keeps an import\'s token out of every other field, and every other field\'s out of the import', function (): void {
        $import = Upload::receive(UploadedFile::fake()->create('rows.csv'), 'oriel-import:App\\Importers\\Members');
        $plain = Upload::receive(UploadedFile::fake()->create('rows.csv'), 'avatar');

        expect(Upload::verify($import->value, 'oriel-import:App\\Importers\\Members'))->not->toBeNull()
            ->and(Upload::verify($import->value, 'avatar'))->toBeNull()
            ->and(Upload::verify($plain->value, 'oriel-import:App\\Importers\\Members'))->toBeNull();
    });

    it('binds to the field rather than to a position inside it', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->create('a.pdf'), 'attachments');

        // A multiple() field validates under a dotted attribute, and a token
        // must survive being checked at any index without being replayable into
        // a different field.
        expect(Upload::verify($descriptor->value, 'attachments.0'))->not->toBeNull()
            ->and(Upload::verify($descriptor->value, 'attachments.7'))->not->toBeNull()
            ->and(Upload::verify($descriptor->value, 'avatar.0'))->toBeNull();
    });

    it('refuses a ciphertext the application made for anything else, even one shaped like a token', function (): void {
        // Laravel's encrypted casts store Crypt::encryptString(json_encode(...)), so a value a
        // reader could get the application to encrypt for them must not pass as a token.
        $lookalike = Crypt::encryptString((string) json_encode(['k' => 'p', 'd' => 'local', 'p' => 'private/plan.txt', 'n' => 'plan.txt', 'f' => 'avatar']));
        $issued = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        expect(Upload::verify($lookalike, 'avatar'))->toBeNull()
            ->and(Upload::verify($issued->value, 'avatar'))->not->toBeNull();
    });

    it('refuses a tampered token', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        expect(Upload::verify($descriptor->value.'x', 'avatar'))->toBeNull()
            ->and(Upload::verify('not-a-token', 'avatar'))->toBeNull();
    });

    it('refuses a bare storage path, which is the whole reason it is signed', function (): void {
        Storage::disk('local')->put('oriel-tmp/someone-elses.png', 'bytes');

        expect(Upload::verify('oriel-tmp/someone-elses.png', 'avatar'))->toBeNull();
    });

    it('expires a pending token with its file', function (): void {
        config()->set('oriel.uploads.ttl', 1);
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        expect(Upload::verify($descriptor->value, 'avatar'))->not->toBeNull();

        $this->travel(2)->minutes();

        expect(Upload::verify($descriptor->value, 'avatar'))->toBeNull();
    });

    it('does not expire a retained token, because the file is the record value', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        $descriptor = Upload::retain('public', 'avatars/face.png', 'avatar');

        $this->travel(10)->days();

        expect(Upload::verify($descriptor->value, 'avatar'))->not->toBeNull();
    });
});

describe('claiming', function (): void {
    it('moves a pending file out of the temporary store', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');
        $before = Storage::disk('local')->allFiles('oriel-tmp');

        $path = Upload::claim($descriptor->value, 'avatar', 'local', 'avatars');

        expect($path)->toStartWith('avatars/')
            ->and(Storage::disk('local')->exists($path))->toBeTrue()
            ->and(Storage::disk('local')->allFiles('oriel-tmp'))->not->toBe($before)
            ->and(Storage::disk('local')->allFiles('oriel-tmp'))->toBeEmpty();
    });

    it('drops the original filename on the way to disk', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->create('../../etc/passwd.png'), 'avatar');

        $path = Upload::claim($descriptor->value, 'avatar', 'local', 'avatars');

        expect($path)->toStartWith('avatars/')
            ->and($path)->toEndWith('.png')
            ->and($path)->not->toContain('passwd')
            ->and($path)->not->toContain('..');
    });

    it('names the stored file by what its content is, never by the extension the reader sent', function (string $sent): void {
        // A real upload, since UploadedFile::fake() reads its type off the name. A PNG with markup
        // appended sniffs as image/png, so a `mimetypes:image/png` rule passes it; stored as
        // `.html` on a public disk it would be served as a page from the application's own origin.
        $path = tempnam(sys_get_temp_dir(), 'oriel');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==').'<script>window.__xss=1</script>');
        $file = new UploadedFile($path, $sent, null, null, true);

        expect(Validator::make(['f' => $file], ['f' => ['file', 'mimetypes:image/png']])->passes())->toBeTrue();

        $stored = Upload::claim(Upload::receive($file, 'avatar')->value, 'avatar', 'public', 'avatars');

        expect($stored)->toStartWith('avatars/')->toEndWith('.png');
    })->with([
        'sent as .html' => ['avatar.html'],
        'sent as .svg' => ['avatar.svg'],
        'sent as .png, the control' => ['avatar.png'],
    ]);

    it('returns a retained path untouched, so an unchanged submit writes nothing', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        $descriptor = Upload::retain('public', 'avatars/face.png', 'avatar');

        expect(Upload::claim($descriptor->value, 'avatar', 'public', 'avatars'))->toBe('avatars/face.png')
            ->and(Storage::disk('public')->get('avatars/face.png'))->toBe('bytes');
    });

    it('refuses to claim a retained token for a record other than the one that minted it, or for none', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        $owner = (new FixtureProject)->forceFill(['id' => 1]);
        $field = uploadField()->disk('public');
        Form::make('/profile')->record($owner)->schema([$field])->fill(['avatar' => 'avatars/face.png']);
        $token = $field->toNode()['props']['default'];

        expect(Upload::claim($token, 'avatar', 'public', 'avatars', $owner))->toBe('avatars/face.png')
            ->and(fn (): string => Upload::claim($token, 'avatar', 'public', 'avatars', (new FixtureProject)->forceFill(['id' => 2])))->toThrow(InvalidArgumentException::class)
            ->and(fn (): string => Upload::claim($token, 'avatar', 'public', 'avatars', (new FixtureTask)->forceFill(['id' => 1])))->toThrow(InvalidArgumentException::class)
            // D9: a claim that passes no record fails closed for a token that names one.
            ->and(fn (): string => Upload::claim($token, 'avatar', 'public', 'avatars'))->toThrow(InvalidArgumentException::class, 'names a record');
    });

    it('lets a token minted with no record be claimed for any record or none, as a create form\'s is', function (): void {
        $descriptor = Upload::retain('public', 'avatars/face.png', 'avatar');

        expect(Upload::claim($descriptor->value, 'avatar', 'public', 'avatars', (new FixtureProject)->forceFill(['id' => 2])))->toBe('avatars/face.png')
            ->and(Upload::claim($descriptor->value, 'avatar', 'public', 'avatars'))->toBe('avatars/face.png');
    });

    it('names the related record in the token of an upload inside a relationship repeater item', function (): void {
        $first = (new FixtureTask)->forceFill(['id' => 11, 'file' => 'docs/a.pdf']);
        $second = (new FixtureTask)->forceFill(['id' => 12, 'file' => 'docs/b.pdf']);
        $form = Form::make('/p')->record((new FixtureProject)->forceFill(['id' => 1]))->schema([
            Repeater::make('tasks')->relationship('tasks')->schema([uploadField('file')->disk('public')])->fillFromRelationship([$first, $second]),
        ]);

        $tokens = array_map(static fn (array $item): string => $item['children'][0]['props']['default'], $form->toNode()['children'][0]['children']);

        expect(Upload::claim($tokens[0], 'tasks.0.file', 'public', 'docs', $first))->toBe('docs/a.pdf')
            ->and(fn (): string => Upload::claim($tokens[0], 'tasks.0.file', 'public', 'docs', $second))->toThrow(InvalidArgumentException::class)
            ->and(fn (): string => Upload::claim($tokens[1], 'tasks.1.file', 'public', 'docs'))->toThrow(InvalidArgumentException::class, 'names a record');
    });

    it('names the related record in the token of an upload inside a relationship container', function (): void {
        $profile = (new FixtureTask)->forceFill(['id' => 21, 'file' => 'docs/a.pdf']);
        $section = Section::make('Profile')->relationship('profile')->schema([uploadField('file')->disk('public')])->fillFromRelationship($profile);
        $token = $section->toNode()['children'][0]['props']['default'];

        expect(Upload::claim($token, 'profile.file', 'public', 'docs', $profile))->toBe('docs/a.pdf')
            ->and(fn (): string => Upload::claim($token, 'profile.file', 'public', 'docs'))->toThrow(InvalidArgumentException::class, 'names a record')
            ->and(fn (): string => Upload::claim($token, 'profile.file', 'public', 'docs', (new FixtureTask)->forceFill(['id' => 22])))->toThrow(InvalidArgumentException::class);
    });

    it('refuses to claim a token bound to another field', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        expect(fn (): string => Upload::claim($descriptor->value, 'attachments', 'local', 'files'))
            ->toThrow(InvalidArgumentException::class);
    });

    it('refuses to claim a swept file', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');
        Storage::disk('local')->deleteDirectory('oriel-tmp');

        expect(fn (): string => Upload::claim($descriptor->value, 'avatar', 'local', 'avatars'))
            ->toThrow(InvalidArgumentException::class, 'no longer in the temporary store');
    });
});

describe('the SignedUpload rule', function (): void {
    it('passes a token the endpoint minted', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');

        $validator = Validator::make(['avatar' => $descriptor->value], ['avatar' => [new SignedUpload]]);

        expect($validator->passes())->toBeTrue();
    });

    it('fails a forged path and a non-string alike', function (): void {
        foreach (['avatars/other.png', 42, ['a']] as $value) {
            $validator = Validator::make(['avatar' => $value], ['avatar' => [new SignedUpload]]);

            expect($validator->fails())->toBeTrue();
        }
    });

    it('leaves an empty field to required, so an optional upload can stay empty', function (): void {
        // Presence is required's question. This rule only claims that a value it does see was
        // handed to this reader for this field.
        foreach ([null, ''] as $value) {
            expect(Validator::make(['avatar' => $value], ['avatar' => ['nullable', new SignedUpload]])->passes())->toBeTrue();
        }

        expect(Validator::make(['avatar' => ''], ['avatar' => ['required', new SignedUpload]])->fails())->toBeTrue();
    });

    it('validates each member of a multiple field under its dotted key', function (): void {
        $first = Upload::receive(UploadedFile::fake()->create('a.pdf'), 'attachments');

        $validator = Validator::make(
            ['attachments' => [$first->value, 'forged/path.pdf']],
            ['attachments.*' => [new SignedUpload]],
        );

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->keys())->toBe(['attachments.1']);
    });
});

describe('pruning', function (): void {
    it('deletes an unclaimed upload past its TTL and keeps a fresh one', function (): void {
        config()->set('oriel.uploads.ttl', 60);
        $stale = Upload::receive(UploadedFile::fake()->image('stale.png'), 'avatar');
        Upload::receive(UploadedFile::fake()->image('fresh.png'), 'avatar');

        // The sweep reads the FILE's modified time, and travelling Carbon does
        // not move a real file's mtime, so the age has to be real. That is the
        // behaviour under test rather than a workaround: prune answers to the
        // filesystem, which is the only clock a swept file carries.
        ageTemporaryUpload($stale, 2 * 3600);

        expect(Storage::disk('local')->allFiles('oriel-tmp'))->toHaveCount(2)
            ->and(Upload::prune())->toBe(1)
            ->and(Storage::disk('local')->allFiles('oriel-tmp'))->toHaveCount(1);
    });

    it('never reaches a claimed file, because claiming moved it out', function (): void {
        $descriptor = Upload::receive(UploadedFile::fake()->image('face.png'), 'avatar');
        $path = Upload::claim($descriptor->value, 'avatar', 'local', 'avatars');
        touch(Storage::disk('local')->path($path), time() - 86400);

        expect(Upload::prune())->toBe(0)
            ->and(Storage::disk('local')->exists($path))->toBeTrue();
    });

    it('is a no-op when the store was never created', function (): void {
        expect(Upload::prune())->toBe(0);
    });

    it('reports what it deleted through the command', function (): void {
        ageTemporaryUpload(Upload::receive(UploadedFile::fake()->image('stale.png'), 'avatar'), 2 * 3600);

        $this->artisan('oriel:prune-uploads')
            ->expectsOutputToContain('Deleted 1 unclaimed upload.')
            ->assertSuccessful();
    });
});

describe('a private disk renders through a temporary URL (ADR-0042 amendment)', function (): void {
    it('carries a permanent URL for a public disk, as it always did', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');

        $descriptor = Upload::retain('public', 'avatars/face.png', 'avatar');

        expect($descriptor->url)->toBeString()
            ->and($descriptor->url)->not->toContain('signed');
    });

    it('asks the disk for a temporary URL when the field declares it private', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        Storage::disk('public')->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiry): string => 'https://signed.test/'.$path.'?e='.$expiry->getTimestamp(),
        );

        $descriptor = Upload::retain('public', 'avatars/face.png', 'avatar', 'private');

        expect($descriptor->url)->toStartWith('https://signed.test/avatars/face.png?e=');
    });

    it('leaves the URL out when a private disk cannot mint one, rather than failing the render', function (): void {
        // A local disk with serve disabled is exactly the disk whose temporaryUrl()
        // throws. Storage::fake enables serve, so the degradation has to be tested
        // against a real disk configuration or it is never reached at all.
        config()->set('filesystems.disks.vault', [
            'driver' => 'local',
            'root' => storage_path('framework/testing/vault'),
            'serve' => false,
        ]);

        Storage::disk('vault')->put('avatars/face.png', 'bytes');

        $descriptor = Upload::retain('vault', 'avatars/face.png', 'avatar', 'private');

        expect($descriptor->url)->toBeNull()
            ->and($descriptor->name)->toBe('face.png')
            ->and($descriptor->size)->toBe(5);

        Storage::disk('vault')->deleteDirectory('avatars');
    });

    it('threads the field visibility into the descriptor a fill mints', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        Storage::disk('public')->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiry): string => 'https://signed.test/'.$path,
        );

        $field = uploadField()->disk('public')->visibility('private');
        Form::make('/profile')->schema([$field])->fill(['avatar' => 'avatars/face.png']);

        expect($field->toNode()['props']['files'][0]['url'])->toBe('https://signed.test/avatars/face.png');
    });

    it('omits the default visibility from the wire and emits the declared one', function (): void {
        expect(uploadField()->disk('public')->toNode()['props'])->not->toHaveKey('visibility')
            ->and(uploadField()->disk('public')->visibility('public')->toNode()['props'])->not->toHaveKey('visibility')
            ->and(uploadField()->disk('public')->visibility('private')->toNode()['props']['visibility'])->toBe('private');
    });

    it('refuses a visibility that is neither public nor private', function (): void {
        expect(fn (): FileUpload => uploadField()->visibility('unlisted'))
            ->toThrow(InvalidArgumentException::class, 'visibility() accepts');
    });

    it('carries the stored mime so the renderer can decide it has an image with no extra flag', function (): void {
        Storage::disk('public')->put('avatars/face.png', 'bytes');
        Storage::disk('public')->put('docs/notes.txt', 'bytes');

        $field = uploadField('attachments')->multiple()->disk('public');
        Form::make('/p')->schema([$field])->fill(['attachments' => ['avatars/face.png', 'docs/notes.txt']]);

        expect(array_column($field->toNode()['props']['files'], 'mime'))
            ->toBe(['image/png', 'text/plain']);
    });
});

it('shapes the files() default by multiple() whatever order the two are called in', function (): void {
    Storage::disk('public')->put('docs/a.pdf', 'a');
    Storage::disk('public')->put('docs/b.pdf', 'b');
    $files = fn (): array => [Upload::retain('public', 'docs/a.pdf', 'docs'), Upload::retain('public', 'docs/b.pdf', 'docs')];

    $after = uploadField('docs')->files($files())->multiple()->toNode()['props']['default'];
    $before = uploadField('docs')->multiple()->files($files())->toNode()['props']['default'];
    $single = uploadField('docs')->files($files())->toNode()['props']['default'];

    expect($after)->toBeArray()->toHaveCount(2)
        ->and($before)->toBeArray()->toHaveCount(2)
        ->and($single)->toBeString();
});

it('declares in the published config every uploads key Upload reads', function (): void {
    preg_match_all("/self::config\\('([a-z_]+)'/", (string) file_get_contents(dirname(__DIR__).'/src/Uploads/Upload.php'), $read);
    $declared = array_keys((require dirname(__DIR__).'/config/oriel.php')['uploads']);

    expect($read[1])->toContain('ttl', 'preview_ttl')
        ->and(array_values(array_diff(array_unique($read[1]), $declared)))->toBe([]);
});
