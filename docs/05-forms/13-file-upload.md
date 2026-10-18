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

Five things, and each one is a decision you are making even if you do not write it down.

**What the token is, and what it is not.** A token is signed (so it cannot be forged or edited), field-bound (so one minted for `avatar` will not claim into `attachments`), and TTL'd while it is pending (so it stops being claimable). It is **not** owner-bound: nothing inside it names the user it was issued to, so whoever holds a leaked token can claim it within its TTL, into a field of the same name, on any form they can reach. Keep tokens where you keep any other capability string (out of logs, out of URLs, off shared screens), and put real authorization on the route that consumes the submit, not only on the route that mints the token.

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

Call `disk()` and the field does the rest. When the form is filled from a record, Oriel mints a **retained** token for the stored path and sends a descriptor beside it, so the edit page draws the filename (a link under `openable()`) and a thumbnail with no extra request at all. If the reader leaves the field alone, that token comes back, `claim()` returns the same path, and no bytes move.

If your file lives somewhere `disk()` cannot describe, build the descriptors yourself and hand them over with `files()`.

### A file on a private disk

A private disk has no permanent URL to hand out, so tell the field which kind to build:

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('contract')
    ->uploadUrl(fn (): string => route('projects.upload', absolute: false))
    ->disk('s3')
    ->visibility('private')
```

The descriptor then carries a signed temporary URL instead of a permanent one, which is what lets a private file render a link and a thumbnail at all. Without it a private-disk descriptor arrived with no URL and the preview was a public-disk feature by accident.

`visibility()` is a display concern, exactly like `disk()`. It does not set anything's visibility: your claim handler writes the file and decides where it lands, so this tells Oriel what the disk will answer to, not what to make it become.

The temporary URL expires (`uploads.preview_ttl` minutes, defaulting to `uploads.ttl`) while the retained token deliberately does not. The token is the record's value and must still submit after a long lunch; a preview link is display only, so a stale one is a broken image rather than a broken form. If a disk cannot mint a temporary URL at all, the descriptor simply arrives without one and the row renders as a filename.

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

A save pressed while a file is still being cropped or uploaded waits for it, so the token the form carries is the new file's and not the empty value it had a moment before.

An upload that the endpoint rejects says so beside that file and leaves the rest of the field working — it is not a form validation error, so it never lands in the error bag. An expired session or a rate limit says what it is instead, through the same shared messages every other Oriel request uses.

`acceptedFileTypes()`, `maxSize()` and `maxFiles()` also refuse a file in the browser before spending a request. That is a courtesy, not the enforcement. The endpoint is the enforcement.

### Thumbnails

An image row draws a thumbnail. There is no flag for it: the decision is the descriptor's `mime`, which the disk already knows, so there is nothing for an author to set and nothing to drift out of sync.

Where the thumbnail comes from depends on which kind of file it is. A file just picked in the page previews from its own bytes, so the image is up before the upload has finished and the network is asked for nothing. A file the record already held previews from the URL its descriptor arrived with, which is the stored-value guarantee holding: no request asks the server for something it already said. An image whose disk could mint no URL renders as a filename, same as any other file.

The thumbnail is decorative. The filename beside it is the row's accessible name already, so the image carries an empty `alt` rather than making a screen reader announce the same file twice.

## The panel

`panelLayout()` takes `integrated`, `compact`, `circle`, `compact circle` or `grid`, with `compact` the default. `panelAspectRatio()` and `itemPanelAspectRatio()` take a ratio written `1:1` or `1/1` (the item one also takes a number), `imagePreviewHeight()` takes a CSS length such as `120px` or `8rem`, and `placeholder()` replaces the drop zone's main line. A length or ratio in any other shape is refused when the field serializes, because the value lands in a style attribute.

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('photos')
    ->uploadUrl(fn (): string => route('projects.upload', absolute: false))
    ->multiple()
    ->reorderable()
    ->openable()
    ->downloadable()
    ->panelLayout('grid')
    ->itemPanelAspectRatio('1:1')
    ->imagePreviewHeight('120px')
    ->maxParallelUploads(2)
    ->appendFiles()
```

`previewable()`, `deletable()` and `pasteable()` default to on and are switched off with `false`. `openable()` and `downloadable()` add a link to each file, and a file that is active content (an SVG or an HTML page) never gets the open link, because a public disk would serve it inline from your origin. `reorderable()` adds move up and move down controls, and `appendFiles()` puts files chosen later after the earlier ones, where without it new files lead the list, as in v5. Both are refused on a single file field. `maxParallelUploads()` caps how many uploads run at once.

## Avatars and image rules

`avatar()` is a bundle: an image field that crops to a square, resizes to 500 by 500 without upscaling, and draws as a circle.

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('avatar')
    ->uploadUrl(fn (): string => route('profile.avatar', absolute: false))
    ->avatar()
```

The pieces are available on their own. `imageAspectRatio()` takes one ratio or a list. `automaticallyCropImagesToAspectRatio()` crops to the first one and is refused when there is none. `automaticallyResizeImagesMode()` takes `cover`, `contain` or `force`, and `automaticallyResizeImagesToWidth()` and `automaticallyResizeImagesToHeight()` take whole numbers (numeric strings too). `automaticallyUpscaleImagesWhenResizing()` and `orientImagesFromExif()` default to on. All of this runs in the browser before the upload, so the endpoint still validates what it receives.

## The image editor

`imageEditor()` adds an Edit button to each image. It opens a dialog that crops, rotates, flips and zooms the image, then uploads the result as a new file through the same endpoint, so the file is validated again like any other.

```php
use Oriel\Oriel\Schema\Components\Fields\FileUpload;

FileUpload::make('banner')
    ->uploadUrl(fn (): string => route('profile.banner', absolute: false))
    ->imageAspectRatio('16:9')
    ->automaticallyOpenImageEditorForAspectRatio()
    ->automaticallyResizeImagesMode('contain')
    ->automaticallyResizeImagesToWidth(1280)
    ->orientImagesFromExif(false)
    ->editableSvgs(false)
```

`circleCropper()` draws a circular crop guide, `imageEditorMode()` takes 1, 2 or 3 (the cropper's view modes), `imageEditorEmptyFillColor()` takes a hex, `rgb()`, `hsl()` or named colour, and `imageEditorAspectRatioOptions()` lists the ratios the dialog offers, with `null` meaning no fixed ratio. The dialog offers a choice only when two or more ratios end up on the list, counting the automatic crop ratio.

`automaticallyOpenImageEditorForAspectRatio()` opens the dialog as soon as a picked image does not fit, and implies `imageEditor()`. It needs a single file field with exactly one `imageAspectRatio()`, and the field refuses to serialize otherwise.

The dialog's viewport follows v5: the resize target (scaled to the dialog's 360 pixel width) first, then the crop ratio, then `imageEditorViewportWidth()` and `imageEditorViewportHeight()`. Editing an SVG saves a PNG, so `confirmSvgEditing()` asks first and `editableSvgs(false)` turns SVG editing off.

## Not carried

Direct-to-cloud uploads and chunked uploads for very large files are absent. The endpoint is yours, so a large file strategy is yours too. Several v5 setters exist only to throw, so a port from Filament fails where it is written:

- `directory()`, `storeFiles()`, `storeFileNamesIn()`, `preserveFilenames()`, `moveFiles()`, `fetchFileInformation()` and `preventFilePathTampering()`, because the token binds the path and your claim handler decides where and under what name a file is stored.
- `saveUploadedFileUsing()`, `getUploadedFileNameForStorageUsing()`, `getUploadedFileUsing()`, `getOpenableFileUrlUsing()`, `getDownloadableFileUrlUsing()`, `reorderUploadedFilesUsing()`, `deleteUploadedFileUsing()` and `mimeTypeMap()`, because each is a Livewire round trip or FilePond type detection Oriel has no counterpart of.
- `loadingIndicatorPosition()`, `removeUploadedFileButtonPosition()`, `uploadButtonPosition()` and `uploadProgressIndicatorPosition()`, because FilePond's layout engine places those and Oriel's panel is its own flow.

The reasoning for the rest is in [ADR-0042](../adr/0042-file-upload.md) and [ADR-0127](../adr/0127-the-file-upload-whole.md).

## Where this differs from Filament

Filament's `FileUpload` runs on Livewire, which owns an upload endpoint and keeps a live server-side component between requests. Several of its conveniences come from exactly that and cannot be reproduced by a framework with neither: rules declared on the field enforced at upload time, and `storeFiles(false)` handing your save step a live temporary-file object.

**Removing never deletes.** This is a permanent contract, not a gap waiting to be closed. Taking a file out of the field drops its token from form state and nothing else. An unclaimed temporary file is the sweep's business, and a file the record still points at belongs to the record until a submit says otherwise — so a reader who removes a file and then abandons the page has changed nothing.

That is why `deleteUploadedFileUsing()` has no Oriel equivalent and is not planned. In v5 that hook exists because Livewire owns the field's lifecycle: it knows a removal happened, server-side, between requests, and can act on it there. Oriel has no such moment. Your application owns the record and owns the storage, so deleting the old file is one line in the same handler that writes the new path — which is where the decision belongs, since only your code knows whether the old file is shared, versioned, or legally required to stay.

Oriel goes past v5 in one place: cleanup. Livewire sweeps stale local temporary files as a side effect of the next successful upload and ships no scheduled command for the local disk, so an application whose uploads go quiet keeps its garbage. `oriel:prune-uploads` does not depend on traffic.

Design rationale: [ADR-0042 File upload](../adr/0042-file-upload.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Select](04-select.md), [Resources](../resources/overview.mdx).
