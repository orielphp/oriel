<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Csv\Bom;
use League\Csv\CharsetConverter;
use League\Csv\Info;
use League\Csv\Reader;
use League\Csv\Writer;
use LogicException;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Imports\Events\ImportStarted;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Jobs\ImportCompletion;
use Oriel\Oriel\Imports\Jobs\ImportCsv;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Uploads\Upload;
use SplTempFileObject;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * A CSV upload, a select per importer column over the file's headers (started on v5's guesses),
 * and a queued batch of chunk jobs whose refused rows the uploader downloads.
 *
 * It answers three routes under one base url, its action(): the submit, `/upload` for the file and
 * `/example` for the example file. A resource registers all three for its list table; an
 * application page registers them itself and calls the table's import handlers.
 *
 *     ImportAction::make()->importer(ProjectImporter::class)
 */
class ImportAction extends Action
{
    public const string KEY = 'import';

    /** v5's accepted types, the upload's pre-flight filter; the endpoint's own rules decide. */
    private const array ACCEPTED_TYPES = ['text/csv', 'text/x-csv', 'application/csv', 'application/x-csv', 'text/comma-separated-values', 'text/x-comma-separated-values', 'text/plain', 'application/vnd.ms-excel'];

    /**
     * The first one the opening lines are valid in. Windows-1252 precedes its superset ISO-8859-1,
     * which accepts any bytes, so smart quotes read right and Latin-1 text still does. Nothing may
     * follow Windows-1252 but ISO-8859-1: the multibyte GB18030, EUC-JP and the single-byte
     * Windows-1251 also accept Latin text (a German "ö" then "ß" is a valid pair), so they would
     * misread it.
     */
    private const array ENCODINGS = ['UTF-8', 'SJIS-win', 'EUC-KR', 'Windows-1252', 'ISO-8859-1'];

    /** @var class-string<Importer>|null */
    private ?string $importerClass = null;

    /** @var class-string<ImportCsv>|null */
    private ?string $job = null;

    private int|Closure $chunkSize = 100;

    private int|Closure|null $maxRows = null;

    private int|Closure|null $headerOffset = null;

    private string|Closure|null $csvDelimiter = null;

    private string|Closure|null $csvEncoding = null;

    /** @var array<string, mixed>|Closure */
    private array|Closure $importOptions = [];

    /** @var list<string|array<mixed>|Closure> */
    private array $fileValidationRules = [];

    private string|Closure|null $authGuard = null;

    /** The example link above the form, until the author draws content of their own. */
    private bool $drawsExampleLink = true;

    /** @var array<string, array{headers: list<string>, reader: Reader<array<mixed>>}|null> */
    private array $openedFiles = [];

    #[\Override]
    protected static function instantiate(): static
    {
        return parent::instantiate()->key(self::KEY)->color('gray')->groupedIcon('upload');
    }

    /** @param  class-string<Importer>  $importer */
    public function importer(string $importer): static
    {
        if (! is_subclass_of($importer, Importer::class)) {
            throw new InvalidArgumentException(sprintf('%s is not an Importer.', $importer));
        }

        $this->importerClass = $importer;

        return $this->composeImportSchema();
    }

    /** @param  class-string<ImportCsv>|null  $job */
    public function job(?string $job): static
    {
        $this->job = $job;

        return $this;
    }

    public function chunkSize(int|Closure $size): static
    {
        $this->chunkSize = $size;

        return $this;
    }

    public function maxRows(int|Closure|null $rows): static
    {
        $this->maxRows = $rows;

        return $this;
    }

    public function headerOffset(int|Closure|null $offset): static
    {
        $this->headerOffset = $offset;

        return $this;
    }

    public function csvDelimiter(string|Closure|null $delimiter): static
    {
        $this->csvDelimiter = $delimiter;

        return $this;
    }

    /**
     * Names the file's encoding instead of detecting it, for headers and rows alike. A name from
     * mb_list_encodings(), not an alias; null, or a closure answering null, detects.
     */
    public function csvEncoding(string|Closure|null $encoding): static
    {
        if (! $encoding instanceof Closure) {
            self::encodingOf($encoding);
        }

        $this->csvEncoding = $encoding;

        return $this;
    }

    /** @param  array<string, mixed>|Closure  $options */
    public function options(array|Closure $options): static
    {
        $this->importOptions = $options;

        return $this;
    }

    /** @param  string|array<mixed>|Closure  $rules  more rules the uploaded file must pass */
    public function fileRules(string|array|Closure $rules): static
    {
        $this->fileValidationRules[] = $rules;

        return $this;
    }

    public function authGuard(string|Closure|null $authGuard): static
    {
        $this->authGuard = $authGuard;

        return $this;
    }

    /**
     * The route the submit posts to, the upload and example routes beneath it. Called by the table,
     * unless the author named an action().
     */
    public function prepareImport(?string $url): static
    {
        if ($url !== null && ! $this->hasProp('action')) {
            $this->action($url);
        }

        return $this->composeImportSchema();
    }

    #[\Override]
    public function action(string|Closure $url): static
    {
        parent::action($url);

        return $this->composeImportSchema();
    }

    /** @param  array<Component>  $components */
    #[\Override]
    public function modalContent(array $components): static
    {
        $this->drawsExampleLink = false;

        return parent::modalContent($components);
    }

    /** @return class-string<Importer> */
    public function getImporter(): string
    {
        return $this->importerClass ?? throw new LogicException('An import action names no importer(): pass the Importer class it imports with.');
    }

    /**
     * The upload route: validates the file, refuses one whose headers repeat, and parks it in the
     * temporary store under a token bound to this importer, which no other upload field accepts.
     */
    public function receiveUpload(Request $request): JsonResponse
    {
        $request->validate(['file' => $this->getFileValidationRules()]);

        $file = $request->file('file');

        abort_unless($file instanceof UploadedFile, 422);

        $stream = fopen($file->getRealPath(), 'rb');

        if ($stream === false) {
            throw ValidationException::withMessages(['file' => self::chrome('imports.modal.file.rules.unreadable')]);
        }

        $this->assertReadable($this->open($stream), 'file');

        return new JsonResponse(Upload::receive($file, $this->uploadBinding())->toArray());
    }

    /** Each column's example header over its examples. */
    public function downloadExample(): StreamedResponse
    {
        $columns = $this->getImporter()::getColumns();
        $csv = Writer::from(new SplTempFileObject);
        $delimiter = $this->evaluate($this->csvDelimiter);

        if (is_string($delimiter) && $delimiter !== '') {
            $csv->setDelimiter($delimiter);
        }

        $csv->insertOne(array_map(static fn (ImportColumn $column): string => $column->getExampleHeader(), $columns));

        $examples = array_map(static fn (ImportColumn $column): array => $column->getExamples(), $columns);
        $rows = max([0, ...array_map(count(...), $examples)]);

        for ($i = 0; $i < $rows; $i++) {
            $csv->insertOne(array_map(static fn (array $values): string => is_scalar($values[$i] ?? null) ? (string) $values[$i] : '', $examples));
        }

        $name = self::chrome('imports.example_csv.file_name', ['importer' => Str::kebab(class_basename($this->getImporter()))]);

        return response()->streamDownload(static function () use ($csv): void {
            $csv->setOutputBOM(Bom::Utf8);

            echo $csv->toString();
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The submit: validates the modal against the file it names, creates the Import and dispatches
     * the batch of chunk jobs, then the completion job that notifies the uploader.
     */
    public function startImport(Request $request): SymfonyResponse
    {
        // A submit with no mapping came from a modal no page wired, which drew no mapper.
        if (! is_array($request->input('columnMap'))) {
            $this->composeImportSchema(reactive: false);
        }

        $form = Form::make()->schema($this->componentChildren());
        $rules = $form->getValidationRules($request);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): array => Validator::make($request->all(), $request->filterPrecognitiveRules($rules), $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate());
        }

        /** @var array<string, mixed> $data */
        $data = Validator::make($request->all(), $rules, $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate();

        $token = $data['file'] ?? null;
        $payload = is_string($token) ? Upload::verify($token, $this->uploadBinding()) : null;

        if ($payload === null) {
            throw ValidationException::withMessages(['file' => trans('oriel::validation.upload_invalid', ['attribute' => 'file'])]);
        }

        $opened = $this->assertReadable($this->openUpload($payload), 'file');
        $columnMap = $this->columnMapFrom($request, $opened['headers']);

        $records = $opened['reader'];
        $total = $records->count();
        $maxRows = $this->evaluate($this->maxRows);

        if (is_int($maxRows) && $maxRows < $total) {
            Storage::disk($payload['d'])->delete($payload['p']);

            Notification::make()
                ->title(self::chrome('imports.notifications.max_rows.title'))
                ->body(trans_choice('oriel::imports.notifications.max_rows.body', $maxRows, ['count' => Number::format($maxRows)]))
                ->danger()
                ->send();

            return redirect()->back();
        }

        $guard = $this->getAuthGuard();
        $user = auth($guard)->user();

        if (! $user instanceof Model) {
            throw new LogicException('An import belongs to the reader who uploaded it, and this request has no authenticated user. Register the import routes inside the middleware group that authenticates your readers.');
        }

        // Otherwise the import would belong to the users model's record holding the same id.
        $owner = new Import()->user()->getRelated();

        if (! Import::hasPolymorphicUserRelationship() && ! $user instanceof $owner) {
            throw new LogicException(sprintf('This import is made by a %s under the "%s" guard, and an import belongs to the %s model auth.providers.users.model names. For readers of more than one model, call Import::polymorphicUserRelationship().', $user::class, $guard, $owner::class));
        }

        $options = [...$this->getOptions(), ...Arr::except($data, ['file', 'columnMap'])];

        $import = new Import;
        $import->user()->associate($user);
        $import->file_name = $payload['n'];
        $import->file_path = $payload['p'];
        $import->importer = $this->getImporter();
        $import->total_rows = $total;
        $import->save();

        $importer = $import->getImporter($columnMap, $options);
        $job = $this->job ?? ImportCsv::class;
        $queue = $importer->getJobQueue();
        $connection = $importer->getJobConnection();
        $batchName = $importer->getJobBatchName();

        // The user relation stays out of the job payloads.
        $import->unsetRelation('user');

        // Chunk by chunk, so the file's rows are never all held at once beside their payloads.
        $jobs = [];
        $chunk = [];
        $size = $this->getChunkSize();

        foreach ($records->getRecords() as $record) {
            $chunk[] = $record;

            if (count($chunk) === $size) {
                $jobs[] = new $job($import, base64_encode(serialize($chunk)), $columnMap, $options);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $jobs[] = new $job($import, base64_encode(serialize($chunk)), $columnMap, $options);
        }

        event(new ImportStarted($import, $columnMap, $options));

        $completion = new ImportCompletion($import, $columnMap, $options, $guard);

        if ($connection !== null) {
            $completion->onConnection($connection);
        }

        // The completion is an invokable rather than a serialized closure. An empty batch never
        // runs its finally, so a file with no rows completes at once.
        if ($jobs === []) {
            $completion->handle();
        } else {
            Bus::batch($jobs)
                ->allowFailures()
                ->when($queue !== null, static fn (PendingBatch $batch): PendingBatch => $batch->onQueue($queue))
                ->when($connection !== null, static fn (PendingBatch $batch): PendingBatch => $batch->onConnection((string) $connection))
                ->when($batchName !== null, static fn (PendingBatch $batch): PendingBatch => $batch->name((string) $batchName))
                ->finally($completion)
                ->dispatch();
        }

        // The rows ride the job payloads, so the uploaded file is no longer needed.
        Storage::disk($payload['d'])->delete($payload['p']);

        // A synchronous import has already notified its uploader, persistently.
        if ($connection === 'sync' || ($connection === null && config('queue.default') === 'sync')) {
            return redirect()->back();
        }

        Notification::make()
            ->title(self::chrome('imports.notifications.started.title'))
            ->body(trans_choice('oriel::imports.notifications.started.body', $total, ['count' => Number::format($total)]))
            ->success()
            ->send();

        return redirect()->back();
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        $options = $this->evaluate($this->importOptions);

        return is_array($options) ? $options : [];
    }

    /** @return positive-int */
    public function getChunkSize(): int
    {
        $size = $this->evaluate($this->chunkSize);

        return is_int($size) && $size > 0 ? $size : 100;
    }

    public function getAuthGuard(): string
    {
        $guard = $this->evaluate($this->authGuard) ?? config('auth.defaults.guard');

        return is_string($guard) ? $guard : 'web';
    }

    /**
     * A CSV or text file by its name and by its content, no larger than the application's cap, and
     * the author's own.
     *
     * @return list<mixed>
     */
    public function getFileValidationRules(): array
    {
        $cap = config('oriel.imports.max_file_size', 12288);
        $rules = ['required', 'file', 'extensions:csv,txt', 'mimetypes:'.implode(',', self::ACCEPTED_TYPES), 'max:'.(is_int($cap) ? $cap : 12288)];

        foreach ($this->fileValidationRules as $extra) {
            $extra = $this->evaluate($extra);
            $rules = [...$rules, ...(is_string($extra) ? explode('|', $extra) : Arr::wrap($extra))];
        }

        return array_values($rules);
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function resolveProps(): array
    {
        $this->composeUnwiredImportSchema();

        return $this->withImportChrome(parent::resolveProps());
    }

    /**
     * Each column's file header: the mapper's pick when the modal drew one, else the guess, which
     * must find every required column.
     *
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function columnMapFrom(Request $request, array $headers): array
    {
        $posted = $request->input('columnMap');
        $columns = $this->getImporter()::getColumns();

        if (! is_array($posted)) {
            $map = $this->guessColumnMap($headers);
            $missing = array_filter($columns, static fn (ImportColumn $column): bool => $column->isMappingRequired() && ! isset($map[$column->getName()]));

            if ($missing !== []) {
                throw ValidationException::withMessages(['file' => self::chrome('imports.modal.file.rules.missing_columns', [
                    'columns' => implode(', ', array_map(static fn (ImportColumn $column): string => $column->getLabel() ?? Str::headline($column->getName()), $missing)),
                ])]);
            }

            return $map;
        }

        // Each select only offers the file's headers, so validation has refused any other.
        $map = [];

        foreach ($columns as $column) {
            $header = $posted[$column->getName()] ?? null;

            if (is_string($header) && $header !== '') {
                $map[$column->getName()] = $header;
            }
        }

        return $map;
    }

    /**
     * v5's guess: the first header, compared lowercased, among the column's guesses.
     *
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function guessColumnMap(array $headers): array
    {
        $lowercase = [];

        foreach ($headers as $header) {
            $lowercase[Str::lower($header)] ??= $header;
        }

        $map = [];

        foreach ($this->getImporter()::getColumns() as $column) {
            foreach ($column->getGuesses() as $guess) {
                if (isset($lowercase[$guess])) {
                    $map[$column->getName()] = $lowercase[$guess];

                    break;
                }
            }
        }

        return $map;
    }

    /**
     * The file a pending token names, opened once per request. Null for a token this importer did
     * not mint, one that has expired, or a file that has gone.
     *
     * @return array{headers: list<string>, reader: Reader<array<mixed>>}|null
     */
    private function openToken(mixed $token): ?array
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        if (array_key_exists($token, $this->openedFiles)) {
            return $this->openedFiles[$token];
        }

        $payload = Upload::verify($token, $this->uploadBinding());

        return $this->openedFiles[$token] = $payload === null ? null : $this->openUpload($payload);
    }

    /**
     * @param  array{d: string, p: string}  $payload
     * @return array{headers: list<string>, reader: Reader<array<mixed>>}|null
     */
    private function openUpload(array $payload): ?array
    {
        $disk = Storage::disk($payload['d']);
        $stream = $disk->exists($payload['p']) ? $disk->readStream($payload['p']) : null;

        return is_resource($stream) ? $this->open($stream) : null;
    }

    /**
     * Reads a CSV as v5 does: copied to a seekable stream, converted to UTF-8 from the first of
     * v5's encodings the opening lines are valid in, split on the author's delimiter or the
     * likeliest of v5's four, the header on its offset row.
     *
     * @param  resource  $source
     * @return array{headers: list<string>, reader: Reader<array<mixed>>}|null
     */
    private function open($source): ?array
    {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false || stream_copy_to_stream($source, $stream) === false) {
            return null;
        }

        fclose($source);
        rewind($stream);

        $sample = '';

        for ($line = 0; $line < 20 && ($read = fgets($stream)) !== false; $line++) {
            $sample .= $read;
        }

        rewind($stream);

        $encoding = self::encodingOf($this->evaluate($this->csvEncoding)) ?? Arr::first(self::ENCODINGS, static fn (string $encoding): bool => mb_check_encoding($sample, $encoding));

        if (is_string($encoding) && $encoding !== 'UTF-8') {
            CharsetConverter::register();
            stream_filter_append($stream, CharsetConverter::getFiltername($encoding, 'UTF-8'), STREAM_FILTER_READ);
        }

        try {
            $reader = Reader::from($stream);
            $delimiter = $this->evaluate($this->csvDelimiter);

            if (! is_string($delimiter) || $delimiter === '') {
                $stats = Info::getDelimiterStats($reader, [',', ';', '|', "\t"], 10);
                arsort($stats);
                $delimiter = (string) array_key_first($stats);
            }

            $reader->setDelimiter($delimiter);

            $offset = $this->evaluate($this->headerOffset);
            $reader->setHeaderOffset(is_int($offset) ? $offset : 0);

            return ['headers' => array_values($reader->getHeader()), 'reader' => $reader];
        } catch (Throwable) {
            return null;
        }
    }

    private static function encodingOf(mixed $encoding): ?string
    {
        return match (true) {
            $encoding === null => null,
            is_string($encoding) && in_array($encoding, mb_list_encodings(), true) => $encoding,
            default => throw new InvalidArgumentException(sprintf('csvEncoding() takes a name from mb_list_encodings() such as "Windows-1252", %s given.', is_string($encoding) ? '"'.$encoding.'"' : get_debug_type($encoding))),
        };
    }

    /**
     * Refuses a file whose headers repeat, as v5 does, and an unreadable file rather than importing
     * it as nothing.
     *
     * @param  array{headers: list<string>, reader: Reader<array<mixed>>}|null  $opened
     * @return array{headers: list<string>, reader: Reader<array<mixed>>}
     */
    private function assertReadable(?array $opened, string $key): array
    {
        if ($opened === null || $opened['headers'] === []) {
            throw ValidationException::withMessages([$key => self::chrome('imports.modal.file.rules.unreadable')]);
        }

        $duplicates = array_keys(array_filter(array_count_values($opened['headers']), static fn (int $count): bool => $count > 1));

        if ($duplicates !== []) {
            $named = array_values(array_filter($duplicates, filled(...)));

            throw ValidationException::withMessages([$key => trans_choice('oriel::imports.modal.file.rules.duplicate_columns', count($named), ['columns' => implode(', ', $named)])]);
        }

        return $opened;
    }

    /**
     * What an import token is bound to: this action of this importer, so no other upload field's
     * token passes, nor a sibling action's.
     */
    private function uploadBinding(): string
    {
        $url = $this->propValue('action');

        return 'oriel-import:'.$this->getImporter().':'.$this->keyValue().':'.(is_string($url) ? $url : '');
    }

    /**
     * Before serializing: a modal no page wired is drawn without the mapper, and guesses instead.
     */
    private function composeUnwiredImportSchema(): void
    {
        if (! $this->hasProp('reactive')) {
            $this->composeImportSchema(reactive: false);
        }
    }

    /**
     * v5's label, heading, submit label and width, each only where the author set nothing, and the
     * example file's link above the form.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withImportChrome(array $props): array
    {
        if ($this->importerClass === null) {
            return $props;
        }

        $label = Str::of(class_basename($this->importerClass::getModel()))->headline()->plural();

        $props['label'] ??= self::chrome('imports.label', ['label' => (string) $label->lower()]);

        /** @var array<string, mixed> $modal */
        $modal = is_object($props['modal'] ?? null) ? (array) $props['modal'] : [];
        $modal['heading'] ??= self::chrome('imports.modal.heading', ['label' => (string) $label]);
        $modal['submitLabel'] ??= self::chrome('imports.modal.submit');
        $modal['width'] ??= Width::ExtraLarge->value;

        $props['modal'] = (object) $modal;

        return $props;
    }

    /**
     * The modal: the file, then a select per column over its headers once it has any, then the
     * importer's option fields. The upload is live, so the selects are drawn from the file and
     * started on guesses; a modal no page wires draws no selects and the submit guesses.
     */
    private function composeImportSchema(bool $reactive = true): static
    {
        if ($this->importerClass === null) {
            return $this;
        }

        $importer = $this->importerClass;
        $action = $this->propValue('action');
        $base = is_string($action) && $action !== '' ? rtrim($action, '/') : null;

        $file = FileUpload::make('file')
            ->label(self::chrome('imports.modal.file.label'))
            ->hiddenLabel()
            ->acceptedFileTypes(self::ACCEPTED_TYPES)
            ->uploadBinding($this->uploadBinding())
            ->required();

        $cap = config('oriel.imports.max_file_size', 12288);
        $file->maxSize(is_int($cap) ? $cap : 12288);

        if ($base !== null) {
            $file->uploadUrl($base.'/upload');
        }

        $fields = [$file];

        if ($reactive) {
            $file->live()->afterStateUpdated(function (Set $set, mixed $state): void {
                $headers = $this->openToken($state)['headers'] ?? [];

                foreach ($this->guessColumnMap($headers) as $column => $header) {
                    $set("columnMap.{$column}", $header);
                }
            });

            $fields[] = Fieldset::make(self::chrome('imports.modal.columns.label'))
                ->columns(1)
                ->visible(fn (Get $get): bool => $this->openToken($get('file')) !== null)
                ->schema(array_map(fn (ImportColumn $column): Component => $column->getSelect()->options(function (Get $get): array {
                    $headers = $this->openToken($get('file', isAbsolute: true))['headers'] ?? [];

                    return array_combine($headers, $headers);
                }), $importer::getColumns()));
        }

        // In a row, so the link keeps its own width rather than stretching across the modal.
        if ($this->drawsExampleLink && $base !== null) {
            parent::modalContent([Flex::make([Action::make(self::chrome('imports.modal.download_example'))->url($base.'/example')->link()])]);
        }

        return $this->schema([...$fields, ...$importer::getOptionsFormComponents()]);
    }
}
