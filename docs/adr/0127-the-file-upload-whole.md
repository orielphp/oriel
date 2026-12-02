# ADR-0127: The file upload, whole, with the image editor

Status: accepted

Date: 2026-10-02

## Terms used in this record

- **The upload token**: the signed string an application's upload route returns for a stored file, and the only value a `FileUpload` field ever holds (ADR-0042). A pending token names a file in the temporary store; a retained token names a file the record already holds.
- **The endpoint**: the application's own upload route. Oriel registers none. It validates the file, stores it through `Upload::receive()` and answers with a descriptor.
- **A descriptor**: the small object (`value`, `name`, `size`, `mime`, `url`) the endpoint returns and a record's stored files are shown with.
- **The image editor**: a dialog that crops, rotates, flips and zooms an image before it is attached, drawn by cropperjs.
- **The wrapping module**: the one renderer file that imports cropperjs. Nothing else may.
- **Active content**: a file type a browser runs when it is opened as a page, such as `image/svg+xml` and `text/html`.
- **A write setting**: a v5 setter that decides where or under what name a file is stored (`directory()`, `preserveFilenames()`, `storeFiles()` and their kin).

## Context

ADR-0125 elected the file upload to ship whole, "Whole row incl. imageEditor", second in demand order (the consumer's uploader is used by 31 Vue files and its editor resizes images). The parity row was `partial` and its map cell named no residue, so the residue is derived here at a fresh clone of v5.9.0 (222ece3, unchanged since the last verification, so no tag window to inventory).

v5's family is two classes. `packages/forms/src/Components/BaseFileUpload.php` carries the storage and behavior members (`disk`, `directory`, `visibility`, `multiple`, `acceptedFileTypes`, `maxSize`, `minSize`, `maxFiles`, `minFiles`, `deletable`, `downloadable`, `openable`, `reorderable`, `pasteable`, `previewable`, `maxParallelUploads`, `preserveFilenames`, `moveFiles`, `fetchFileInformation`, `storeFiles`, `storeFileNamesIn`, `preventFilePathTampering` and nine `*Using` hooks). `FileUpload.php` (1211 lines) carries the presentation and the editor (`avatar`, `image`, `appendFiles`, `panelLayout`, `panelAspectRatio`, `itemPanelAspectRatio`, `imagePreviewHeight`, four position setters, the crop and resize and EXIF family, and the eleven `imageEditor*` members at `:443-525`). The client is `resources/js/components/file-upload.js` (1166 lines), which runs FilePond with nine plugins and cropperjs (`:2`). Its editor is the dialog the trust story below is about: `initEditor()` builds a `Cropper` with `viewMode`, `autoCropArea: 1`, `wheelZoomRatio: 0.02` and the viewport's aspect ratio (`:736-763`), and `saveEditor()` (`:944-1040`) takes `getCroppedCanvas()`, removes the file from the pond and adds a new `File` named `{name}-v{n}.{ext}` back, an SVG becoming a PNG.

## The trust story, written before the code

An uploaded file is untrusted input at every step, and the image editor is the first place the browser alters a file the server will later hold. Each claim below is a line the build must keep, and each has a test or a measurement named beside it in the verification section.

**T1. The browser never claims bytes. The editor's output is a new upload.** The cropped canvas becomes a new `File` and goes to the same endpoint as any other file, through the same non-visit seam, with the same CSRF header. The server learns of edited bytes only by receiving them there, so the file is validated again by the application's own rules (`mimes`, `max`, `dimensions`), content-sniffed again by `store()`, and capped again, exactly as if the reader had chosen it from disk. The renderer repeats its pre-flight refusal on the edited file as an affordance, never as the check. The original pending token is dropped from form state and its temporary file is `oriel:prune-uploads`'s to sweep; a retained file is untouched until the application's save says otherwise.

**T2. No new route, no new token kind, no new belt to forget.** Editing needs nothing on the server that did not exist, which is the point: the one way bytes enter is the one route the application already guards. A new Oriel-owned route to receive edited bytes would be a second door to the same room. Token binding (field name, expiry, purpose key, the security audit L6 key derivation) is unchanged, and an edited file's token is bound to the field it was uploaded for like any other.

**T3. A name is a label, never a path.** The reader's file name travels in the descriptor for display only; storage names are random with the sniffed extension (`Upload::storageName()`, security audit H1). The editor builds `{stem}-v{n}.{ext}` from the original's name, so it takes the same untrusted string and writes it nowhere that matters: it is a `File` name, which the endpoint reads as `getClientOriginalName()` for the descriptor, and which a download link carries as the `download` attribute. The renderer strips path separators and control characters from any name it hands the browser as a filename, and a test posts `../../x.png`, a name with a newline and a name of 300 characters.

**T4. A link to a stored file is a belt, not a passthrough.** A descriptor's `url` reaches an `href`, an `img` source and a fetch. It is server-written for a stored file, but `files()` accepts an application's own descriptors, so a `javascript:` or `data:` URL must not become a live link. The renderer accepts `http:`, `https:`, `blob:` and a relative path, and nothing else, the same three-scheme discipline the rich editor's links keep (ADR-0057, the 2026-08-17 audit's L1). Opening is a second belt: a file that is active content (`image/svg+xml`, `text/html`, `application/xhtml+xml`, `text/xml`) gets no open link even when `openable()` is set, because a public disk serves it inline from the application's origin and an SVG with a script is then a stored cross-site script. It stays previewable (an `img` never runs script) and downloadable (the `download` attribute saves it rather than rendering it). This is a divergence from v5, which opens whatever it is given.

**T5. Private visibility rides the delivery that already exists.** A private disk's preview, open and download links are the signed temporary URLs `Upload::retain()` already mints (`urlFor()`), expiring on `oriel.uploads.preview_ttl`; ADR-0110's signed attachment delivery is the same posture for rich content and needs no change here. A just-picked file has no server URL at all (it sits in the temporary store), so its preview, open and download come from the reader's own object URL in the same page, and nothing about an unclaimed file is ever addressable by anyone else. Editing a stored image loads its descriptor URL straight into an `img` (the non-visit seam forbids a new network call, and Inertia's http client forces text responses, so a fetch was never on offer); a URL the scheme belt refuses, or an image the browser cannot load, says so beside the file and is not edited, and the failure is never swallowed into a blank canvas.

**T6. An image is decoded by the browser's own decoder and drawn to a canvas, never parsed by Oriel.** cropperjs reads pixels from an `img`; the EXIF, resize and crop work uses `createImageBitmap` and `canvas`. No library of ours parses a file format. An SVG is loaded through an `img` (which does not run its script), drawn to a canvas, and saved as a PNG, which is also what v5 does, so an edited SVG leaves the system as a raster.

**T7. The vendored dependency is bounded.** cropperjs is the sixth standing-rule-2 exception, after EasyMDE, Tiptap, chart.js, vue-currency-input and noUiSlider. It is pinned exactly, an optional peer, external, lazily imported behind one wrapping module that a test walks `src/` to enforce, its stylesheet restated rather than imported, and a host that has not installed it gets a named console error instead of an unhandled rejection. See D1.

**T8. A write setting is refused, because the application owns the claim.** v5 decides a stored file's directory, name and disk inside the component. Oriel's claim handler is the application's own line (`Upload::claim($token, $field, $disk, $directory)`), the only place that knows whether a file is shared, versioned or retained. A setter that sets those things on the wire would be inert, and an inert control is a lie, so each is refused by name at the call.

## Member verdicts

Derived at the clone and decided here, with the line each rests on. BUILD means it ships in this record; REFUSE means it exists and throws by name, so a port from Filament fails where it is written.

| v5 member | Verdict | Ground |
| --- | --- | --- |
| `imageEditor()`, `circleCropper()`, `editableSvgs()`, `confirmSvgEditing()`, `automaticallyOpenImageEditorForAspectRatio()`, `imageEditorViewportWidth()`, `imageEditorViewportHeight()`, `imageEditorMode()`, `imageEditorEmptyFillColor()`, `imageEditorAspectRatioOptions()` | BUILD | `FileUpload.php:443-525`; the deprecated `imageEditorAspectRatios()` alias is not carried |
| `automaticallyCropImagesToAspectRatio()`, `automaticallyResizeImagesMode()`, `automaticallyResizeImagesToHeight()` and `ToWidth()`, `automaticallyUpscaleImagesWhenResizing()`, `orientImagesFromExif()`, `imageAspectRatio()` | BUILD | `:140-258`, `BaseFileUpload.php:1177`; the deprecated `imageCrop*` and `imageResize*` aliases are not carried |
| `avatar()`, `placeholder()`, `imagePreviewHeight()`, `panelLayout()`, `panelAspectRatio()`, `itemPanelAspectRatio()` | BUILD | `:101-232` |
| `previewable()`, `openable()`, `downloadable()`, `reorderable()`, `deletable()`, `pasteable()`, `appendFiles()`, `maxParallelUploads()` | BUILD | `BaseFileUpload.php:274-325`, `:442`, `FileUpload.php:94` |
| `loadingIndicatorPosition()`, `removeUploadedFileButtonPosition()`, `uploadButtonPosition()`, `uploadProgressIndicatorPosition()` | REFUSE | FilePond's layout engine places those four; Oriel's panel is its own flow and has no such coordinates |
| `directory()`, `storeFiles()`, `storeFileNamesIn()`, `preserveFilenames()`, `moveFiles()`, `fetchFileInformation()`, `preventFilePathTampering()` | REFUSE | T8; the token binds the path and the claim handler owns the rest |
| `saveUploadedFileUsing()`, `getUploadedFileNameForStorageUsing()`, `getUploadedFileUsing()`, `getOpenableFileUrlUsing()`, `getDownloadableFileUrlUsing()`, `reorderUploadedFilesUsing()`, `deleteUploadedFileUsing()`, `mimeTypeMap()` | REFUSE | each is a Livewire round trip or FilePond type detection Oriel has no counterpart of; a descriptor carries what they computed |
| direct-to-cloud and chunked uploads | REFUSE | unchanged from ADR-0042: the endpoint is the application's |

## Decisions

**D1. cropperjs 1.6.2 is the sixth vendored exception.** Pinned exactly, an optional peer and devDependency, external in `vite.config.ts`, lazily imported by `OrielImageEditor.vue` alone (a walk-test fails on any other importer), a named console error when the package is missing, its stylesheet restated on tokens under `.oriel-image-editor`, and `check:externals` extended so a bundled cropper source region fails the build. The CLI side-effect sweep found nothing else in the lock moved.

**D2. The panel, the image rules and the editor ship as wire props on the existing `file-upload` node.** No new node, no new route, no new token kind (T2). Server validation lives in `resolveProps`: lengths and ratios are parsed there, so a bad value fails where the author wrote it. Nineteen v5 members are refused by name (T8 and the verdict table).

**D3. The save waits for work in flight.** A form context exposes `trackWork`, a field registers an in-flight pick, crop or upload with it, and the form's send waits until the count is zero. Work is tracked from the pick, not from the request, because a save made while the reader was still cropping used to leave before the upload registered and carried no token.

**D4. Order and links follow v5 where v5 is right.** New files lead a multiple list unless `appendFiles()`; an open link exists only under `openable()`; a stored image is editable from its own URL.

**D5. Divergences from v5, recorded.** Active content gets no open link (T4). A name handed to the browser as a filename is stripped of separators and control characters (T3). An edited SVG leaves as a PNG, as in v5. The four FilePond position setters are refused instead of accepted and ignored.

## Verification

Core: `FileUploadWholeTest` (24) pins every setter, every refusal and every validation; `BuilderParityTest` covers the two new fixtures; `PageTest` pins the 0b refusal of `envelope` and `title`. Renderer: `file-upload-whole.test.ts` (25), `image-editor.test.ts` and `editedFileName.test.ts`. Playground: `GalleryUploadTest` (8 Feature pins on the route and the claim) and `OrielGalleryTest` (12 browser tests, the requests recorded in the page because the harness cannot attach a local file or parse multipart).

Rule 6 was proven live, not by Pest: the real upload route with the real CSRF header (and the 419 control with the token withheld), the claim onto a real disk and the database write-and-restore, with the disk returned to its session-start state.

## Mutation checks

Run against committed work, each hunk reverted by hand or from a file backup, never by a checkout.

| Mutation | Layer | Result |
| --- | --- | --- |
| `Page::extraProps()` refusal of `envelope` and `title` emptied | core | `PageTest` 3 red |
| the queued-upload abort guard in `send()` disabled | renderer | 1 red |
| an edit swaps the original in whether or not the new file settled | renderer | 2 red |
| `maxFiles` counts settled rows only | renderer | 1 red |
| the URL belt admits `javascript:` | renderer | 3 red |
| the gallery's pre-claim presence check removed, and neutered inside its loop | playground Feature | 1 red each |
| `sendWhenArrived` never waits (D3) | renderer rebuilt, playground rebuilt, served | the browser test red, green again after the restore and a rebuild of both |

## Review

An adversarial review of the upload, edit and delivery path ran against the committed work and found nine items. Each is fixed red-first unless noted.

1. A cancelled upload that was still queued was sent anyway (Inertia's client ignores an already-aborted signal). `send()` now returns first.
2. An edit dropped the stored original before the replacement existed, so a refused or rejected edit lost the file at the next save. The original now stays until the new row settles.
3. The edited file skipped the ratio, crop and resize belts (T1 promised them). It now goes through `prepare()`, which also applies `automaticallyUpscaleImagesWhenResizing(false)`.
4. `maxFiles` counted settled rows only, so picks made during an upload overshot. Uploading rows now count.
5. The playground's save claimed field by field, so a refused save had already moved files and the retry was a 500. Every token is now checked before any claim, and `photos.*` is `distinct`.
6. The active-content belt was a denylist that failed open. A missing type, any `+xml`, `xml`, `html` or `svg` type now counts as active.
7. cropperjs fetched and parsed the image itself (`checkOrientation`, `checkCrossOrigin`), against T6 and the non-visit seam. Both are off.
8. A decimal ratio such as `1.5:1` truncated to a square viewport. It is scaled now.
9. The auto-open path does not consult `editableSvgs` and `confirmSvgEditing`, which only matters where `createImageBitmap` decodes an SVG blob. Filed, not fixed. Unicode bidi format characters are now stripped from file names too.

## Consequences

The file upload row is `settled`. Ten of ADR-0125's builds remain for 1.0 (3 S, 2 M, 1 M-L, 4 L). The upload surface and the cropperjs dependency are standing rows in `docs/security-audit.md`.

## Open questions

1. Direct-to-cloud and chunked uploads remain refused (ADR-0042): an application that needs them owns its endpoint.
2. Viewport-hidden and EXIF-orientation edge cases beyond the browser's own decoder are the decoder's, not ours.

## References

ADR-0042 (the upload token), ADR-0057 (link belts), ADR-0110 (private delivery), ADR-0125 (the readiness read), ADR-0126, `docs/security-audit.md`, `docs/26-the-wire-protocol.md`.

## Amendment (2026-10-03): cropperjs is a caret range, and cropperjs 2 is filed

D1 pinned cropperjs exactly at 1.6.2 on no named breakage, which the 2026-10-03 verdict (ADR-0002 amendment) no longer allows. The manifests now say `^1.6.2`, and the missing peer hint reads `cropperjs@^1.6`. cropperjs 2.2.0 is a rewrite to web components. The editor uses v1's imperative API throughout (`zoom`, `zoomTo`, `rotate`, `scaleX`, `scaleY`, `setDragMode`, `setAspectRatio`, `getData`, `setData`, `getCroppedCanvas`, the `crop` event with its `x`, `y`, `width`, `height`, `rotate` detail, and the `viewMode` and `wheelZoomRatio` options). v2 replaces them with `<cropper-canvas>`, `<cropper-image>` and `<cropper-selection>` elements: `rotate` becomes `$rotate` on the image in radians, `getCroppedCanvas` becomes `$toCanvas` on the selection, there is no `getData`/`setData` pair and no `viewMode`. The port rewrites the 456 line editor, its numeric inputs and its tests and needs a walk test, so it is sized M and filed, not built.

## Amendment (2026-11-30): the editor runs on cropperjs 2

The port filed above is built (renderer f0d370d), by the maintainer's decision to take it as its own slice. The peer and dev ranges are `^2.3.1`, and `check:externals` also refuses a bundled `@cropper/*` package. Filament v5 itself still drives cropperjs 1 (`forms/resources/js/components/file-upload.js:2` and `:736-763`), so this is Oriel's own dependency choice; what the reader can do is unchanged, and the mapping below keeps v5's behaviour.

The editor no longer passes options to a `Cropper`: it hands cropperjs 2 a template of its own (`cropper-canvas`, `cropper-image`, `cropper-shade`, a canvas `cropper-handle`, `cropper-selection` with its grid, crosshair, move handle and eight resize handles) and drives the elements. Every cropperjs 1 call maps as follows. `zoom(±0.1)` is `$zoom(±0.1)` on the image, which reads the ratio the same way. `zoomTo(1)` scales the image by the inverse of its transform's scale, so it shows the image's own pixels. `move(x, y)` is `$move(x, y)`. `rotate(±90)` is `$rotate("±90deg")`, negated while the image is flipped, because v2 turns the image in its own axes and cropperjs 1 turned it on screen. `scaleX` and `scaleY` flips are `$scale(-1, 1)` and `$scale(1, -1)`, which flip relative to the current state as v5's buttons do. `setDragMode()` sets the canvas handle's `action` to `move` or `select`, and a double click on the stage toggles it (`toggleDragModeOnDblclick`). `setAspectRatio()` sets the selection's `aspectRatio`. `autoCropArea: 1` is `initial-coverage="1"`, which v2 measures on the image. `wheelZoomRatio: 0.02` is the canvas's `scale-step`. `viewMode` 2 and 3 are the image's `min-fit` (`contain`, `cover`); the crop box kept on the image (view modes 1 to 3) is a `change` listener that refuses a selection leaving the image and pulls the selection back inside a moved, zoomed or turned image. `getData()` and `setData()`, which v2 does not have, are computed from the selection and the image's transform, so the numeric inputs still read and write the image's own pixels and the rotation in degrees. `getCroppedCanvas()` is the selection's `$toCanvas()`, sized to the image's own pixels unless `imageEditorResizeWidth`/`Height` say otherwise (v2 would otherwise draw at the canvas's size), with the empty fill and high quality smoothing applied in `beforeDraw`. The circle crop, the output type and the file name are unchanged.

The elements paint in their shadow roots, so the rules of cropperjs 1's stylesheet restated in `styles/oriel.css` are gone; their colours are handed in as tokens through `theme-color`, and the canvas's background is the muted token. The grid drops v2's default `role="grid"`, which names a grid with no rows. cropperjs 2's own keyboard control (`keyboard`) stays off: it listens on the whole document and its Delete removes the selection. The editor's keyboard path is its buttons and numeric inputs, as before. Two differences remain. cropperjs 1's `responsive` refit on a window resize has no v2 counterpart and is not rebuilt, and the rotation input reads a vertical flip as a half turn with a horizontal flip, where cropperjs 1 kept the two apart. Neither changes the saved image.


## Amendment (2026-12-01): an editor opened only for the ratio crops, BREAKING (default aligned)

v5 keeps two answers apart (`forms/src/Components/FileUpload.php` 5.9.0): `hasImageEditor()` (`:584-591`) is true under `automaticallyOpenImageEditorForAspectRatio()`, while `isImageEditorExplicitlyEnabled()` (`:594-597`) is true only for `imageEditor()`, and the editor's control panel (the position and size inputs, the tool groups, the aspect ratios and Reset, `:1034-1160`) is drawn only under the second, the editor marked `fi-fo-file-upload-editor-crop-only` otherwise (`:1015`). Oriel drew the whole panel for both, which no ADR chose. Core now sends `imageEditorCropOnly: true` when the automatic open is on and `imageEditor()` was not asked for, and the renderer then draws the image with Save and Cancel only. BREAKING: such a field's editor loses its tools, inputs and Reset; call `imageEditor()` beside it to keep them, as in v5. Fixture `nodes/file-upload-editor.json` (its banner field) gains the prop. Tests: core `tests/FileUploadWholeTest.php`, renderer `tests/image-editor.test.ts` and `tests/file-upload-whole.test.ts`, red before the change.

## Amendment (2026-12-02): minSize() has its own refusal string (round 27)

A file under `minSize()` was refused by the renderer with the wrong type message, because the chrome bag had no string for a size floor (the code review's R5-06). `translations` now carries `too_small` ("That file is smaller than :min.", the placeholder filled with the human size of `minSize`) only when the field declares `minSize()`, as `wrong_ratio` rides only with a ratio. Additive for core: no fixture names a `minSize`, so none changed. The renderer reads `too_small` in `RefusalText` and keeps the wrong type message for a file whose type it refuses. Asserted by `tests/FileUploadWholeTest.php`.
