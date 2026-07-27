# File upload

A `FileUpload` field takes a file from the reader and gives your record a storage path. It is the one field where your application has to supply something beyond a rule: an upload route. This page has everything you need to write that route, its validation, and its cleanup.

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('brief_path')
    ->label('Brief')
    ->uploadUrl(fn (): string => route('projects.upload', absolute: false))
    ->acceptedFileTypes(['application/pdf', 'image/png'])
    ->maxSize(2048)
    ->disk('public')
```

## How a file actually travels

The form submit stays JSON. It always has, and adding files did not change it.

When the reader chooses a file, the field posts that one file to the endpoint you named in `uploadUrl()`. The endpoint validates it, stores it in a temporary location, and answers with a **token**. The token is the field's value. When the form is submitted, that token travels as an ordinary string alongside every other field, and your handler exchanges it for a final storage path.

The alternative, letting the form itself go multipart, was measured and rejected. Inertia converts the entire payload to FormData as soon as any file appears in it, and in that encoding an empty array or object disappears from the request completely, `false` becomes `"0"`, `null` becomes `""`, and PUT and PATCH stop working because PHP populates no `$_FILES` for them. Live validation breaks too: Precognition strips files from its requests by default, and turning that off re-uploads the whole file on every blur. Keeping the submit JSON keeps all of that working.

One consequence is worth stating plainly, because it is good news: `live()` on an upload field behaves exactly as it does on a text input. The value is a string, so nothing unusual happens.

## Writing the endpoint

This is the complete thing. Nothing is elided.

```php
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Uploads\Upload;

class ProjectUploadController extends Controller
{
    private const FIELDS = [
        'brief_path' => ['mimes:pdf,png,jpg', 'max:2048'],
        'attachments' => ['mimes:pdf,png,jpg,txt', 'max:5120'],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        // Resolve the field against your own whitelist first, so the rules below
        // are chosen by the server and never looked up with a key the request
        // supplied.
        $field = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(self::FIELDS))],
        ])['field'];

        // Validate BEFORE storing. This ordering is the guarantee.
        $request->validate([
            'file' => ['required', 'file', ...self::FIELDS[$field]],
        ]);

        return response()->json(
            Upload::receive($request->file('file'), $field)->toArray(),
        );
    }
}
```

The route is yours, and so is what guards it:

```php
Route::post('projects/upload', ProjectUploadController::class)
    ->middleware(['auth', 'throttle:30,1'])
    ->name('projects.upload');
```

The field posts `file` and `field`. It expects back the descriptor `Upload::receive()` produces: `{value, name, size?, mime?}`, where `value` is the token.

## The security contract

Four things, and each one is a decision you are making even if you do not write it down.

**Authorization is the route's.** Holding an upload URL grants nothing. Put your policy middleware on the route, the same way you would for any endpoint that writes.

**Validation runs before storage.** The endpoint above validates and then stores. Reverse those two lines and a rejected file is on your disk before you reject it.

**The file lands in the temporary store, not its final home.** Configure it in `config/oriel.php`:

```php
// config/oriel.php
return [
    'uploads' => [
        'disk' => null,        // null falls back to filesystems.default
        'directory' => 'oriel-tmp',
        'ttl' => 60,           // minutes
    ],
];
```

Point `disk` at a non-public disk unless you want an unclaimed upload to be world-readable for its whole TTL.

**Unclaimed files are swept.** Schedule the command:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('oriel:prune-uploads')->hourly();
```

## Validating the form

Two places validate, and they check different things. This is the part that trips people up.

The endpoint validates the **file**. The FormRequest validates the **token**:

```php
use Oriel\Oriel\Uploads\Rules\SignedUpload;

public function rules(): array
{
    return [
        'brief_path' => ['nullable', new SignedUpload],
        'attachments' => ['array', 'max:3'],
        'attachments.*' => [new SignedUpload],
    ];
}
```

Do not write `file` or `mimes` on the form's key. The submitted value is a string, so those rules fail on every submit — and deleting them to make the failure stop leaves the field accepting any string at all, which is exactly the hole `SignedUpload` closes.

`SignedUpload` checks that the value is a token your server issued, that it has not expired, and that it was issued **for this field**. A path someone typed does not pass, and neither does a real token minted for a different field. An empty value passes: whether the upload may be left empty is `required`'s question, as it is everywhere else.

## Claiming the file

Claiming turns a token into the path your record stores. Do it wherever you handle the submit — on a Resource, the mutate hooks are the natural home:

```php
use Oriel\Oriel\Uploads\Upload;

public static function mutateFormDataBeforeSave(array $data): array
{
    $data['brief_path'] = $data['brief_path']
        ? Upload::claim($data['brief_path'], 'brief_path', 'public', 'project-briefs')
        : null;

    return $data;
}
```

`claim()` moves the file out of the temporary store, so the sweep can no longer touch it, and returns the path. Store that path on your model.

## Editing a record that already has a file

Call `disk()` and the field does the rest. When the form is filled from a record, Oriel mints a **retained** token for the stored path and sends a descriptor beside it, so the edit page draws the filename and a link with no extra request at all. If the reader leaves the field alone, that token comes back, `claim()` returns the same path, and no bytes move.

If your file lives somewhere `disk()` cannot describe, build the descriptors yourself and hand them over with `files()`.

## Several files

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('attachments')
    ->uploadUrl(fn (): string => route('projects.upload', absolute: false))
    ->multiple()
    ->maxFiles(3)
    ->maxSize(5120)
    ->disk('public')
```

The value becomes an array of tokens and the field follows the compound-field contract: errors keyed `attachments.1` surface under the field, and `live()` validates the array's own rules rather than each item's, because Precognition scopes a check to the key it was asked about. `maxFiles()` and `minFiles()` are refused on a single-file field, which accepts exactly one by construction.

## What the reader sees

Choosing a file starts an upload immediately, with a progress bar and a cancel control. Removing a file drops it from the form; it does not ask the server to delete anything, because an unclaimed file is the sweep's business and a file the record still points at should not vanish before the submit says so.

Files can be dropped onto the field, and the file input is always there in the tab order underneath: drag and drop is the accelerator, and the input is the control.

An upload that the endpoint rejects says so beside that file and leaves the rest of the field working — it is not a form validation error, so it never lands in the error bag. An expired session or a rate limit says what it is instead, through the same shared messages every other Oriel request uses.

`acceptedFileTypes()`, `maxSize()` and `maxFiles()` also refuse a file in the browser before spending a request. That is a courtesy, not the enforcement. The endpoint is the enforcement.

## Not shipped yet

The image editor, thumbnail previews, direct-to-cloud uploads, chunked uploads for very large files, and reordering a multiple field are all absent. The reasoning, including which of them are blocked rather than merely unbuilt, is in [ADR-0042](../adr/0042-file-upload.md).

## Where this differs from Filament

Filament's `FileUpload` runs on Livewire, which owns an upload endpoint and keeps a live server-side component between requests. Several of its conveniences come from exactly that and cannot be reproduced by a framework with neither: rules declared on the field enforced at upload time, previewing an unsaved file through a server route, reordering files that have not been saved, and `storeFiles(false)` handing your save step a live temporary-file object.

Oriel goes past v5 in one place: cleanup. Livewire sweeps stale local temporary files as a side effect of the next successful upload and ships no scheduled command for the local disk, so an application whose uploads go quiet keeps its garbage. `oriel:prune-uploads` does not depend on traffic.

Design rationale: [ADR-0042 File upload](../adr/0042-file-upload.md).

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md), [Select](04-select.md), [Resources](../16-resources.md).
