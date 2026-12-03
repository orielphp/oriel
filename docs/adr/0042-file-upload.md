# ADR-0042: File upload

Status: accepted

Date: 2026-07-27

## Context

Bundle 5 of the second election, and the one row the parity report has always annotated with the same sentence: "binary transport the JSON node protocol does not carry." It was the first bundle where the wire protocol itself might have had to move, so every schema and fixture consequence was enumerated before anything was elected.

It turned out the protocol does not move at all, and the reason is worth stating first because it reframes the whole record. `protocol/oriel-protocol.schema.json` describes a node's `props` as an open object with a non-empty floor and says nothing whatsoever about what a field's value may be. There is no `state` key and no `value` key at the protocol level. A field whose value is a string is therefore not a new kind of thing, and the question was never "can the protocol carry this" but "does a file have to be in the payload at all".

Every claim below about Laravel, Inertia, Precognition, and Livewire was read from the installed packages on this date (laravel/framework v13.19.0, `@inertiajs/core` and `@inertiajs/vue3` 3.6.1, laravel-precognition 2.0.0) or from current Filament 5.x source, rather than inherited from the roadmap's annotation.

The decisions were taken at a protocol v3 checkpoint: Round 1 the transport (U1, U2), Round 2 the field (U3, U4), Round 3 delivery (U5, U6).

## The measured alternative

Option (b) at U1 was to let the form submit go multipart. It was rejected on measurements, not on taste, and they are recorded here because "it would have complicated things" is not a reason anyone can check:

- Inertia converts the **whole payload** to FormData the moment a `File` appears anywhere in it (`transformUrlAndData`, whose `hasFiles` recurses through nested objects). It is not opt-in per field.
- In that encoding an **empty array or empty object appends nothing**, so the key is absent from the request entirely. TagsInput, CheckboxList, KeyValue and a multiple Select all rely on being present with an empty shape. `false` becomes the string `"0"` and `null` becomes `""`.
- **PUT and PATCH stop working**, because PHP populates no `$_FILES` for them. `Form::method('put')` exists and is used.
- **Precognition strips files by default** (`parseData` → `forgetFiles`), so a `live()` field would validate against a payload with no file in it; `validateFiles()` opts in and then re-uploads the entire file on every blur.

Four load-bearing guarantees, one of them silent. A token keeps all four intact, which is why option (a) won without needing an argument about elegance.

A third option surfaced during research and is recorded because it looks attractive and is not: Laravel 13 ships `Storage::temporaryUploadUrl()` and a signed `PUT storage/{path}` route (`Illuminate\Filesystem\ReceiveFile`) that would let the browser send bytes straight past the application. It writes `$request->getContent()` after checking the signature and **validates nothing** — no type, no size. It cannot satisfy the pre-storage guarantee U2 establishes, so it is named and refused rather than left as a tempting footnote.

## Decision

### U1: a separate transport, and the field's value is a token

An application-owned `POST` endpoint receives the file, stores it, and returns a descriptor whose `value` is a signed token. The field's state is that string. The form submit stays the JSON POST it has always been, and **the wire protocol does not learn about bytes**.

No protocol schema change, and no fixture change beyond the two new node fixtures this record adds. Every pre-existing fixture is byte-identical.

### U2: the application owns the route; Oriel owns the token

The field carries an `uploadUrl` the author supplies, exactly as `Select::optionsUrl()` (ADR-0031 D1) and `updateStateUsing()` (ADR-0033 D2) already work. Oriel registers no route, and a `FileUpload` with no `uploadUrl` is refused at serialization rather than rendered inert — a read-only upload field has no meaning, which is where this diverges from the editable-column posture that treats a missing endpoint as read-only.

The security contract, in four lines:

- **Authorization** is the route's, declared by the application in middleware. Holding an upload URL grants nothing.
- **Validation runs before storage.** The endpoint validates type and size and rejects with a 422 before a byte is written. This is pinned by test, and the pin is not the status code — it is that the temporary store is still empty afterwards.
- **The file lands in the Oriel temporary store**, a configured disk and directory (`config('oriel.uploads')`), not in its final home. Nothing there is reachable from a record until a submit claims it.
- **An unclaimed file is swept** by `oriel:prune-uploads`, which the host schedules.

### U3: what the token is, and what the FormRequest validates

Oriel owns the token FORMAT. That is the one thing it owns about an upload, and it owns it because the alternative has a hole an author cannot see: if the submitted value is a bare storage path, then "this file exists on the disk" is the only claim a rule can check, and that is not the claim that matters. A forged path pointing at another tenant's file passes `exists`. A signed token makes the checkable claim the right one — *this reader was handed this value, for this field*.

The token is an encrypted payload (Laravel's encrypter, so authenticity comes from its MAC and a tampered token fails to decrypt rather than decrypting to something an attacker chose). It has two kinds:

- **pending** — a file in the temporary store. Claiming it MOVES the file to its final home.
- **retained** — a file the record already holds, minted while rendering an edit form. Claiming it returns the path unchanged, so an unchanged submit writes no bytes.

Two kinds, one rule, one claim call. That is what lets an edit form and a create form validate identically.

Both kinds are **bound to their field**, with a trailing array index stripped so `attachments.2` binds against `attachments`. A token minted for `brief_path` cannot be replayed into `attachments`.

**The author's rules, concretely**, because this is the part an author gets wrong:

```php
// The upload endpoint validates the FILE, before storing it.
$request->validate([
    'file' => ['required', 'file', 'mimes:pdf,png,jpg', 'max:2048'],
]);

// The FORM validates the TOKEN. By now the file is long since on disk and
// checked; what a submit has to prove is that this token was issued to this
// reader for this field.
public function rules(): array
{
    return [
        'brief_path' => ['nullable', new SignedUpload],
        'attachments' => ['array', 'max:3'],
        'attachments.*' => [new SignedUpload],
    ];
}
```

Writing `file` or `mimes` on the form's own key is the mistake: the submitted value is a string, so every file rule fails, and an author who "fixes" that by deleting the rule has left the field accepting any string at all.

The rule deliberately **passes on an empty value**. Presence is `required`'s question, exactly as it is for every other field (ADR-0005). Making the rule implicit was tried and reverted within the session: Laravel's `isNotNullIfMarkedAsNullable()` short-circuits for an implicit rule, so `nullable` stops applying and an optional upload fails on every submit that leaves it empty.

**Precognition is a non-question, and that is a consequence of U1 rather than a coincidence.** The field's state is a string, so no file is ever in a precognitive payload, `forgetFiles` has nothing to strip, and `validateFiles()` is irrelevant. `live()` behaves exactly as it does on a TextInput. On a `multiple()` field, ADR-0041's rule-key regex means a blur validates the parent array rules only and never `attachments.*` — ADR-0027 S2 unchanged, and now for a third field shape.

**An upload rejected mid-form is not a form validation error.** It never touches the error bag. A 422 from the endpoint shows its message beside the file that failed, leaving the rest of the field usable; every other status speaks the ADR-0035 Part B language, so an expired session says so instead of blaming the file.

### U4: the client, and the stored value

`files`, a sibling prop carrying `[{value, name, size?, mime?, url?}]` for the current value(s) only, is the ADR-0031 D5 `selectedOptions` shape applied to files. The value stays the token; the descriptor carries what it takes to draw it. The upload endpoint returns the same shape, so a just-uploaded file and a record's stored file render through one path.

**The zero-fetch guarantee is the client's, stated precisely.** An edit page makes no request to render its files. The server does stat each file once while serializing (existence, size, MIME), which is the same information v5's `fetchFileInformation()` gathers and, at its default of `true`, gathers the same way. The difference is where the cost lands and how many round trips the browser pays: here, none.

Elected: progress, cancel, remove, and drag-and-drop over an always-reachable real `<input type="file">`. Progress and cancel are free — Inertia's own client is XHR-based, exposes `onUploadProgress`, and aborts on a signal. **Remove drops the token from form state and sends nothing**; deleting bytes is the prune command's business, and a retained file still belongs to the record until the submit says otherwise.

The keyboard path is not optional and is pinned: the input is `sr-only`, never `display:none`, never `tabindex="-1"`. Drag and drop is the accelerator.

Offered and **not** elected: an image thumbnail preview. Refused outright: image editing, and for a reason stronger than scope — v5's editor round-trips bytes through the endpoint Livewire owns, and editing client-side rewrites bytes *after* the server validated and stored them, which breaks the guarantee U2 exists to make.

### U5: cleanup, the temporary store, and the demo

`oriel:prune-uploads` ships with the package and the host schedules it. Oriel routes nothing and still ships this, and the two are consistent rather than in tension: the routing doctrine is about who owns an HTTP surface, and a command owns none. It reads a format and a location Oriel defined, which makes it the only party that can tell an expired temporary from a file someone meant to keep.

**This is the one place the record goes past Filament v5 rather than beside it.** Livewire's local-disk cleanup runs inside `_finishUpload()`, as a side effect of the next successful upload, deleting temporaries older than a day; there is no scheduled command for the local disk at all (the one Livewire ships configures an S3 lifecycle rule). An application whose uploads go quiet keeps its garbage for as long as the quiet lasts. A command the host schedules has no such dependency on traffic.

The temporary store is conventioned and configurable (`disk`, `directory` defaulting to `oriel-tmp`, `ttl`), read by both the mint helper and the command so the two cannot disagree about where files are or when one is dead. This mirrors Livewire's `temporary_file_upload` block, which is the shape that turned out to be right for exactly this reason.

Fixtures: `fixtures/nodes/file-upload.json` and `file-upload-multiple.json`. A token-valued field is entirely fixture-expressible, because a token is a string in `props`. What is NOT expressible is the upload endpoint's RESPONSE, which travels outside any envelope — the same class as ADR-0039's region payloads, and `fixtures/README.md` is extended to say so rather than a second artifact kind being invented.

### U6: what is deferred, and what v5 can do that Oriel cannot

Deferred, each with its blocker:

- **Image editor** — needs a server surface to round-trip edited bytes through, and editing after validation breaks the pre-storage guarantee.
- **Thumbnail previews** — offered at the checkpoint and not elected. No blocker; it is a small additive follow-up.
- **Direct-to-cloud / S3 presigned uploads** — a presigned PUT has no place to run validation before the write, which is the whole of U2's second line. Laravel's own `ReceiveFile` demonstrates the hazard.
- **Chunked uploads for large files** — needs endpoint-side assembly and a chunk store, which is endpoint work the application owns; Oriel would have to own a route to own this.
- **Reorderable multiple uploads** — no blocker; ADR-0025's accessible reorder pattern applies directly when someone wants it.
- **`openable()` / `downloadable()` / `previewable()` / `panelLayout()`** — presentation breadth on a field that currently renders one honest list.

**What Oriel's model cannot do that v5's can, and why.** Applying rule 10 to the headline row of this bundle: v5 owns an upload endpoint (Livewire's signed `livewire.upload-file`, throttled and rule-validated before storage) *and* a live server-side component instance holding `TemporaryUploadedFile`s across requests. Oriel owns neither. So:

- **Per-field rules enforced at upload time**, from the field's own declaration. v5 merges the field's `acceptedFileTypes`/`maxSize` into the controller's validator. Here the application's endpoint declares them, because the endpoint is the application's; the field's copies narrow the picker and refuse locally, and are honestly not the enforcement.
- **Previewing an unsaved upload through a server route** — v5 has `livewire.preview-file`. Oriel's descriptor carries a URL when the disk can produce one, and nothing when it cannot.
- **Reordering unsaved files, and `appendFiles()`** — both mutate a list that lives on a persistent component. Oriel's equivalent list is client-side until submit.
- **`storeFiles(false)`** — hands the form's save step a live `TemporaryUploadedFile`. There is no live anything here; the analogue is claiming a token, which is a path, not a file object.

Every one of these sits on a seam v5 owns and Oriel does not, which is precisely what rule 10 predicts and the reason none of them is annotated as sugar.

## Consequences

- The first Oriel field whose empty shape depends on another prop rather than on its type alone (`multiple()` decides between `""` and `[]`), which the registry's `fieldDefault` resolver now reads.
- The non-visit seam gains a fourth caller and its **first that sends bytes**, with no exception and no allowlist change. The assumption going in was the opposite; Inertia's client passes FormData through untouched, exposes upload progress, and aborts on a signal, so the upload inherits the same XSRF header and the same Part B classification as everything else.
- The application gains one genuinely new obligation: an upload route. The docs carry a complete example so it can be written from the page alone.
- The parity row moves off `missing` for the first time since the report existed.

## Rejected

- A multipart form submit (U1 b): measured above, four broken guarantees, one of them silent.
- Both transports, author's choice (U1 c): the failure modes of the multipart path are not opt-in, because one file field flips the encoding for every other field in the same form.
- A package-shipped upload route (U2 b): an upload endpoint is the least affordable place to break the routing doctrine, and Oriel would have to own authorization and cleanup for an application it cannot see.
- A bare storage path as the value (U3): `exists` is not the claim that matters.
- An object-valued field state (U4a): the FormRequest would validate a nested shape rather than a string, and the client could rewrite the name and URL it submits back.
- Fetching file information on mount (U4a), which is what v5 does: a round trip per edit page that the wire can avoid.
- An opportunistic sweep on the next upload (U5a), which is what v5 does: cleanup that only happens when traffic happens.
- Laravel's signed direct-PUT upload route: validates nothing before writing.

## Amendment (2026-07-27): thumbnails, private-disk previews, and the token's threat model stated

Three follow-ups from the shipping session, plus one refinement filed rather than built.

**Thumbnails, driven off `mime` alone.** An image row draws a thumbnail, and there is no `previewable()` flag beside it. The decision is the descriptor's `mime`, which the disk already knows, so a flag would be a second source of truth for one fact, and the two would drift the first time an author set one and not the other. The source of the preview differs by kind, and that difference is the interesting part: a file picked in this page previews from its own bytes through an object URL, so the thumbnail is up before the upload has even finished and the network is asked for nothing at all; a file the record already held previews from the URL its descriptor arrived with, which is the U4a zero-fetch guarantee holding rather than being weakened. An `<img>` fetching image bytes is not a metadata round trip, and the test that proves the guarantee asserts the ABSENCE OF THE REQUEST rather than the presence of the element, per rule 9. The row owns its object URL and revokes it on removal and on unmount, because an object URL pins its blob until it is handed back.

**`visibility()`, as `disk()`'s sibling.** A private disk has no permanent URL to give, so a private-disk descriptor previously arrived with no URL at all, which quietly made the preview a public-disk-only feature by accident rather than by decision. `visibility('private')` makes the descriptor carry a signed temporary URL instead. Like `disk()`, it is a DISPLAY concern and sets nothing: the application's claim handler writes the file and therefore decides where and how it lands, so this states what the disk will answer to, not what to make it become. It is v5's own name. A temporary URL expires (`uploads.preview_ttl`, defaulting to `uploads.ttl`) where a retained token deliberately does not, and the asymmetry is right: the token is the record's value and must still submit after a long lunch, while a preview link is display only, so a stale one is a broken image rather than a broken form. A disk that cannot mint a temporary URL yields a descriptor with no URL and a row that renders as a filename, rather than an exception during a render. Testing that degradation needed a real disk configuration, because `Storage::fake` enables `serve` and therefore DOES provide temporary URLs, so a fake would have made the fallback unreachable and the test vacuous.

**The token's threat model, stated where the contract is taught.** A token is signed, field-bound, and TTL'd while pending. It is **not owner-bound**: nothing in the payload names the user it was issued to, so a leaked token is claimable by whoever holds it within its TTL, into a field of the same name. This was true on the day the field shipped and was simply unstated; it is now the first item of the security contract in the field's own page rather than an inference an author could fail to draw.

**Filed refinement: owner-binding.** Binding a token to the authenticated user at mint time (an `'u'` claim compared at `verify()`) would close the replay window above. It is not built here because it is a real design decision rather than an extra claim: a guest form has no user to bind to, and refusing to mint for a guest would break every public upload; a token minted before login and submitted after it would legitimately change owner mid-flight; and a queued or impersonated claim runs under a different identity than the mint did. Each of those needs an elected answer, and a binding that silently exempts the cases it cannot express is worse than a stated absence, because it reads as a guarantee. Filed as its own row with those three cases named, so the session that takes it does not rediscover them.

**Also corrected here:** `deleteUploadedFileUsing()` is now its own `rejected` parity row rather than an omission inside the FileUpload row's prose, and "removing never deletes" is stated as a permanent contract in the field's page. v5 owns that seam only because Livewire owns the field's lifecycle and can observe a removal server-side between requests. Oriel has no such moment, and the application owns both the record and the storage, so deleting a superseded file belongs in the same handler that writes the new path, which is also the only code that knows whether the old file is shared, versioned, or required to stay (rule 10).

## References

Verified from the installed packages on 2026-07-27:

- `@inertiajs/core` 3.6.1: `hasFiles`/`isFile` (`files.ts`), `objectToFormData`/`append` (the boolean, null and empty-container encodings), `transformUrlAndData` (the unconditional conversion), and the XHR client's `onUploadProgress`, `signal` handling, and `isRawRequestBody` FormData passthrough.
- `laravel-precognition` 2.0.0: `parseData`/`forgetFiles`, `validateFiles()`/`withoutFileValidation()` and their `false` default, `resolveStatusHandler`'s six-status map, `resolveContentType`.
- `@inertiajs/vue3` 3.6.1: `withPrecognition`, and `validate()` returning the form rather than the promise.
- laravel/framework v13.19.0: `ValidatesAttributes::isValidFileInstance()` (`instanceof Symfony ... File`, so `file`, `image`, `mimes`, `mimetypes`, `max` and `dimensions` all validate against a STORED file; only `extensions` needs an `UploadedFile`, since it reads `getClientOriginalExtension()`), `InvokableValidationRule::make()` reading `$invokable->implicit`, `Validator::isNotNullIfMarkedAsNullable()`, `FilesystemServiceProvider::serveFiles()` with `ServeFile` and `ReceiveFile`, `LocalFilesystemAdapter::temporaryUrl()`/`temporaryUploadUrl()`.

Filament 5.x, verified from source and docs on 2026-07-27: `BaseFileUpload::saveUploadedFile(TemporaryUploadedFile $file)`, `hydrateFiles()`/`getUploadedFile()` and the `fetchFileInformation()` default of `true`, the private-visibility `temporaryUrl()` with a `Storage::url()` fallback, `disk`/`directory`/`visibility`/`multiple`/`maxFiles`/`minFiles`/`acceptedFileTypes`/`maxSize`/`image`/`imageEditor`. Recorded correction to inherited naming: `imageCropAspectRatio()`, `imageResizeMode()` and `imageResizeTargetWidth()/Height()` are DEPRECATED aliases in v5, forwarding to `imageAspectRatio()`, `automaticallyResizeImagesMode()` and `automaticallyResizeImagesToWidth()/Height()`.

Livewire v3: `FileUploadController::handle()` (`abort_unless(request()->hasValidSignature(), 401)`), `FileUploadConfiguration` (`rules()` defaulting to `['required','file','max:12288']`, `middleware()` to `throttle:60,1`, `directory()` to `livewire-tmp`), `WithFileUploads::_finishUpload()` and its day-old opportunistic sweep, which skips S3.

Builds on ADR-0002 (canonical minimisation, and the open `props` object that made this additive), ADR-0005 (the FormRequest as the sole validation authority), ADR-0027 D1/S2 (the compound state contract and parent-level Precognition scoping), ADR-0031 D1/D5 (the app-owned endpoint contract and the edit-value guarantee this mirrors), ADR-0033 D2 (the security doctrine: the server validates against its own whitelist, never the client's), ADR-0035 Part B (the failure classification, extended to a fourth caller), and ADR-0041 (the rule-key regex that explains the `multiple()` live behaviour).

## Amended by ADR-0145 (2026-10-19)

A single FileUpload derives a `SignedUpload` rule under composition and a multiple one derives `array`, `min:`, `max:` and `SignedUpload` under `{name}.*`; `validateUpload(Request)` checks a request against the declaration.

## Amendment (2026-12-02, round 24): a retained token names its record

U3 says a token is "this reader was handed this value, for this field". The payload carried the field and an expiry and nothing else, so a retained token minted on record A's edit form passed `SignedUpload` and `Upload::claim()` when posted into record B's field of the same name, and B then stored A's path (code review C5-05, T1-02). On a private disk that gives B's viewers A's file, and an application that deletes a replaced file deletes A's. v5 has no such token: a record's stored paths sit in its Livewire snapshot, whose checksum ties them to the mounted component.

A form that fills a `FileUpload` from a record (`Form::fill()` after `record()`, as a resource's edit page does) now mints its retained tokens with the record's morph class and key (payload key `o`), and `Upload::retain()` takes the record as an optional last argument. `Upload::claim($token, $field, $disk, $directory, $record)` takes the record the caller writes as an optional fifth argument and refuses a retained token whose `o` differs. A token minted with no record (a create form, `files()`, or a field inside a repeater or a relationship container, whose fill goes through the item schema and not the form) names none and is claimed for any record, as before, and so is a claim that passes no record: the token cannot know where it was posted, so the check is the caller's, and a handler that saves onto a record passes it. The U3 premise is corrected to "this reader was handed this value, for this field, and for this record when the form had one". Not owner-bound to a user, as the 2026-07-27 amendment states. Falsifier: `tests/FileUploadTest.php` ("refuses to claim a retained token for a record other than the one that minted it", with a claim that names no record as its positive control).

## Amendment (2026-12-02, round 26): the claim fails closed

The round 24 amendment left the check to the caller: a retained token that named a record was refused only when `Upload::claim()` was passed a different record, so a handler that forgot the fifth argument claimed a token carried over from another record's form as before. The maintainer's decision D9 closes that. `Upload::claim()` now throws for a retained token that names a record when it is passed none. BREAKING, and the one line an author changes is the claim: `Upload::claim($token, $field, $disk, $directory, $record)`. A token that names no record stays unbound and is claimed for any record or none: a create form's, one minted by hand with `Upload::retain()`, and one inside a repeater that is not a relationship (its items are rows of an attribute, not records). The two fill paths that do have the related record at hand now name it: a `FileUpload` inside a relationship container (`fillFromRelationship()` of a `Section`, `Fieldset`, `Grid`, `Flex` or `FusedGroup` with `relationship()`) and inside an item of a relationship repeater, whose item is its own record (ADR-0106 amendment). A modal form's `fillForm()` data is not a record's attributes, so an upload there still names none (filed as a gap). Core's own code never claims (`rg "::claim("` over `src/` finds only the definition), so the migration is in applications and in the docs snippet, which now claims in `handleRecordUpdate()`, the hook that receives the record. Falsifier: `tests/FileUploadTest.php` ("refuses to claim a retained token for a record other than the one that minted it, or for none", with the create form's token as its positive control, and one test each for the container and the repeater item).

## Amendment (2026-12-02, round 27): an action's modal names its record too, and Upload::isRetained()

The round 26 amendment left one place where a retained token is minted with the record at hand and names none: a `FileUpload` in the modal of an action. A row action's modal is drawn once for every row and filled on the round trip that names the row (`Action::fillFieldsFrom()`), by a `fillForm()` closure that reads the record or by `EditAction`'s default fill, and that fill minted an unbound token, so a token from one row's modal could still be claimed for another row. The field now names the action's record, as a relationship container's and a relationship repeater item's do, so the claim refuses it for any other record and, since D9, for none. Where no record exists the token stays unbound: a create modal, a bulk action's modal and a builder block's field (which is a row of an attribute, not a record). A header action on a record page is not covered: its `fillForm()` data rides the node as the literal `prefill`, which carries the stored path and mints no token for any field (the open gap in the round 27 return).

`Upload::isRetained(string $token, string $field): bool` answers the one question an application's claim handler asked by inspecting the payload for a missing expiry key: whether the token is an authentic retained one for that field (a file the record already holds, never expiring, moving no bytes when claimed), and false for a pending token, a forged one and another field's.

BREAKING: a claim in a row action's modal handler that passed no record now throws for a token minted in that modal, and the one line that changes is the claim, `Upload::claim($token, $field, $disk, $directory, $record)` with the row the action runs on. Falsifier: `tests/ActionModalUploadClaimTest.php`.

## Amendment (2026-12-03, round 28): a header action's fillForm() names its record too

The round 27 amendment left a header action on a record page open: its `fillForm()` data rode the node as the literal `prefill`, a stored path no token covers, so its upload field's token named no record. Decision D9's last gap is closed. `Action::prefillChrome()` now fills an upload field of a modal whose action has a record (`Action::record()`, which the header band lends a record page's own) through `fillModalField()`, the helper `fillFieldsFrom()` uses for a row, so the field's default is a retained token that names the record, and the field leaves the literal `prefill`. A claim for another record, or for none, throws (the claim rule of rounds 24 and 26). A `fillForm()` on an action with no record stays as it was, the stored path riding the node and unbound, as a create modal's does. The wire changes only for an upload field in such a modal: its value moves from `modal.prefill` to the field's `default`, the shape a row's modal already answers. BREAKING: a claim in a header action's modal handler must pass the record. Falsifier: `tests/ActionModalUploadClaimTest.php` ("names the record in the retained token of an upload in a header action's modal filled by fillForm()" and "leaves the fill of an action with no record as it was").
