<?php

declare(strict_types=1);

use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use Oriel\Oriel\Page;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

const ORIEL_PROTOCOL_SCHEMA_PATH = __DIR__.'/../protocol/oriel-protocol.schema.json';
const ORIEL_PROTOCOL_SCHEMA_ID = 'https://raw.githubusercontent.com/orielphp/oriel/main/protocol/oriel-protocol.schema.json';

/**
 * The chrome every form node carries, spelled once so the tests that assert a form's whole props
 * array say what they are about. It is unconditional because the form cannot know at serialization
 * time whether the next response will carry an error key no field answers for.
 *
 * @return array{translations: array{orphanErrors: string}}
 */
function formChrome(): array
{
    return ['translations' => ['orphanErrors' => 'This form could not be saved, and the problem below is not shown beside any field on this page.']];
}

function protocolValidator(): Validator
{
    $validator = new Validator;
    $validator->resolver()->registerFile(ORIEL_PROTOCOL_SCHEMA_ID, ORIEL_PROTOCOL_SCHEMA_PATH);

    return $validator;
}

function fixturesPath(string $relative = ''): string
{
    $base = __DIR__.'/../fixtures';

    return $relative === '' ? $base : $base.'/'.$relative;
}

/**
 * Every fixture file under fixtures/, recursively, as paths relative to
 * fixtures/ (e.g. "nodes/badge.json").
 *
 * @return list<string>
 */
function fixtureFiles(): array
{
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(fixturesPath(), FilesystemIterator::SKIP_DOTS)),
        '/\.json$/',
    );

    $relative = array_map(
        static fn (SplFileInfo $file): string => substr($file->getPathname(), strlen(fixturesPath()) + 1),
        iterator_to_array($files, preserve_keys: false),
    );

    sort($relative);

    return $relative;
}

/**
 * Every documentation site page (the Mintlify `.mdx` files) as a path relative to docs/.
 *
 * @return list<string>
 */
function sitePages(): array
{
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(docsPath(), FilesystemIterator::SKIP_DOTS)),
        '/\.mdx$/',
    );

    $pages = [];

    foreach ($files as $file) {
        $relative = str_replace(docsPath().'/', '', $file->getPathname());

        if (! str_starts_with($relative, 'node_modules/')) {
            $pages[] = $relative;
        }
    }

    sort($pages);

    return $pages;
}

function decodeJsonFile(string $path): mixed
{
    return json_decode(file_get_contents($path), flags: JSON_THROW_ON_ERROR);
}

function docsPath(string $relative = ''): string
{
    $base = __DIR__.'/../docs';

    return $relative === '' ? $base : $base.'/'.$relative;
}

/**
 * Every user documentation page as a path relative to docs/, excluding the
 * normative adr/ tree and the index itself.
 *
 * @return list<string>
 */
function docPages(): array
{
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(docsPath(), FilesystemIterator::SKIP_DOTS)),
        '/\.md$/',
    );

    $pages = [];

    foreach ($files as $file) {
        $relative = str_replace(docsPath().'/', '', $file->getPathname());

        if (str_starts_with($relative, 'adr/') || $relative === 'README.md') {
            continue;
        }

        $pages[] = $relative;
    }

    sort($pages);

    return $pages;
}

function validationErrors(ValidationResult $result): string
{
    if ($result->isValid()) {
        return '';
    }

    return json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT);
}

/**
 * @return array<string, mixed>
 */
/** @param  Component|Envelope|array<string, mixed>  $built  an array is a node serialized for a notification */
function builtOutput(Component|Envelope|array $built): array
{
    return match (true) {
        $built instanceof Envelope => $built->toArray(),
        $built instanceof Component => $built->toNode(),
        default => $built,
    };
}

/**
 * Parity is structural equality of parsed JSON: object key order is not significant, but array
 * (children) order, value types, and the JSON object-vs-array distinction are. Decoding to
 * stdClass and sorting object keys recursively makes the canonical re-encodings compare exactly
 * that.
 */
function canonicalize(mixed $value): mixed
{
    if (is_array($value)) {
        return array_map(canonicalize(...), $value);
    }

    if ($value instanceof stdClass) {
        $properties = get_object_vars($value);
        ksort($properties);

        return (object) array_map(canonicalize(...), $properties);
    }

    return $value;
}

function canonicalJson(mixed $decoded): string
{
    return json_encode(
        canonicalize($decoded),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );
}

/**
 * Invokes a Page with a manufactured request carrying the X-Inertia header,
 * bypassing the router entirely, and decodes the resulting JSON page payload
 * ('component', 'props', 'url', ...). This is the response Inertia sends on
 * every real visit; the header only steers it away from the full HTML/root
 * view branch, which needs no view in this test app.
 *
 * Lives here rather than in PageTest.php because Pest loads test files
 * independently: a second file using the helper found it undefined under the
 * parallel runner while passing under a filter that happened to load both.
 *
 * @return array<string, mixed>
 */
function invokePage(Page $page, Request $request): array
{
    $response = $page($request);

    return json_decode(
        $response->toResponse($request)->getContent(),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );
}

/**
 * @param  array<string, mixed>  $query
 */
function inertiaRequest(string $uri = '/', array $query = []): Request
{
    return Request::create($uri, 'GET', $query, server: ['HTTP_X_INERTIA' => 'true']);
}

/**
 * A partial-reload request. The component header must match the component being rendered or
 * inertia-laravel treats the request as a full visit and ignores the scoping entirely
 * (PropsResolver sets isPartial by comparing the two), which would make a laziness assertion pass
 * for free.
 *
 * Lives here for the reason invokePage() does: Pest loads test files independently, so a copy in
 * each file is a redeclare under the parallel runner and a single copy in one file is undefined in
 * the other.
 *
 * @param  list<string>  $only
 * @param  array<string, mixed>  $query
 */
function regionPartialRequest(array $only, array $query = [], string $component = 'OrielPage', string $uri = '/'): Request
{
    return Request::create($uri, 'GET', $query, server: [
        'HTTP_X_INERTIA' => 'true',
        'HTTP_X_INERTIA_PARTIAL_DATA' => implode(',', $only),
        'HTTP_X_INERTIA_PARTIAL_COMPONENT' => $component,
    ]);
}

/**
 * A records() closure's one page of rows. A records() array sends no Rows per page select and no
 * sortable header, so a test of either feeds the table through a closure, which reads the request
 * (ADR-0011 amendment, round 27).
 *
 * @param  list<array<string, mixed>>  $rows
 * @return Closure(int|string|null): LengthAwarePaginator<int, array<string, mixed>>
 */
function onePage(array $rows): Closure
{
    return static fn (int|string|null $perPage): LengthAwarePaginator => new LengthAwarePaginator($rows, count($rows), is_int($perPage) ? $perPage : 10, 1);
}

/**
 * Makes the framework's CSRF middleware really run in a test, which it skips under the test runner
 * (Laravel 13's PreventRequestForgery, Laravel 12's ValidateCsrfToken), so a test can show a write
 * answers 419 without a token. It proves the endpoint's requirement; the renderer's compliance
 * stays live.
 */
function enforceCsrf(): void
{
    $middleware = class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : ValidateCsrfToken::class;

    app()->bind($middleware, fn ($app) => $middleware === PreventRequestForgery::class
        ? new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        }
        : new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
}

/** @return array<string, mixed>|null */
function nodeWithKey(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = nodeWithKey($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function nodeOfTypeAnywhere(array $tree, string $type): ?array
{
    if (($tree['type'] ?? null) === $type) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = nodeOfTypeAnywhere($value, $type)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed>|null */
function firstTableNode(array $tree): ?array
{
    if (($tree['type'] ?? null) === 'table') {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = firstTableNode($value)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return list<string> */
function routeNamesStartingWith(string $prefix): array
{
    Route::getRoutes()->refreshNameLookups();

    return collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): string => (string) $route->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, $prefix))
        ->values()
        ->all();
}

/** @return list<array<string, mixed>> The serialized rows of a table. */
function tableRows(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props']['rows'];
}

/**
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function wireNames(array $node): array
{
    $names = [];

    array_walk_recursive($node, function (mixed $value, string|int $key) use (&$names): void {
        if ($key === 'name' && is_string($value)) {
            $names[] = $value;
        }
    });

    return $names;
}

/** @param  array<string, mixed>  $data */
function fieldPasses(Field $field, array $data): bool
{
    $name = (string) $field->toNode()['props']['name'];

    return Illuminate\Support\Facades\Validator::make($data, [
        $name => $field->getValidationRules(),
        $name.'.*' => $field->getNestedRecursiveValidationRules(),
    ])->passes();
}

function formPasses(Form $form, array $data): bool
{
    return Illuminate\Support\Facades\Validator::make($data, $form->getValidationRules(Request::create('/', 'POST', $data)))->passes();
}

/**
 * The five drivers Oriel asserts SQL for, each as a real grammar with no connection behind it.
 *
 * @return array<string, Grammar>
 */
function sqlGrammars(): array
{
    $grammars = [];

    foreach (['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        $grammars[$driver] = DB::build(['driver' => $driver, 'database' => 'compilation'])->getQueryGrammar();
    }

    return $grammars;
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function mountPassScope(mixed $test, string $uri, array $payload): ?array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/** @return array<string, mixed> The decoded Inertia page payload. */
function inertiaPage(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return json_decode($response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, mixed>|null The first node of $type, depth-first. */
function firstChildNodeOfType(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    foreach ($node['children'] ?? [] as $child) {
        $found = firstChildNodeOfType($child, $type);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function tableProps(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props'];
}

function oneRowMembersTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']]);
}

/**
 * @return array<string, mixed>
 */
function tablePropsForQuery(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/rows'.($query === '' ? '' : '?'.$query)));

    return $table->toNode()['props'];
}

/** @return array<string, mixed> */
function typedTableProps(Table $table): array
{
    /** @var array<string, mixed> $props */
    $props = $table->toNode()['props'];

    return $props;
}

function richEditorProps(RichEditor $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

function renderedRichContent(string $stored): string
{
    return (new RichContentRenderer)->render($stored);
}

/** @return array<string, mixed> */
function actionProps(Action|ActionGroup $component): array
{
    return $component->toNode()['props'] ?? [];
}

function jsonTableProps(Table $table): array
{
    return json_decode((string) json_encode($table->toNode()['props']), true);
}
