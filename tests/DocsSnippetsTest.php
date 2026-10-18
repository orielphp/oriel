<?php

declare(strict_types=1);

use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Configurations\BaseSavedConfiguration;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Filters\BaseFilter;
use Oriel\Oriel\Schema\QueryBuilder\Constraint;
use PHPUnit\Framework\ExpectationFailedException;

/**
 * Runs the ```php examples in the user docs (docs/, excluding adr/) against the real builders, so
 * a docs change that drifts from the API fails the green bar. The executable counterpart to
 * DocsGuardTest, which only checks that named classes resolve.
 *
 * A non-parity snippet is both constructed AND serialized the way the renderer would receive it
 * (builtOutput(), the same helper the parity path uses), because most refusals fire at
 * toArray()/jsonSerialize()/resolveProps() time rather than at construction. A serialization
 * refusal caused by missing context the standalone snippet cannot supply (no record, no model, no
 * reactive page) is named in docSnippetSkips() with its reason; anything else that throws is an
 * unlisted failure, and the suite reports it as a docs (or core) defect from now on.
 *
 * App-integration fragments (controllers, form requests, route registrations) cannot run alone, so
 * they are skipped and left to DocsGuardTest. A `route(...)` call is neutralised to a literal
 * path, so the suite exercises the builder, not Laravel's router. A block opts into fixture parity
 * with an `<!-- oriel:parity <path> -->` marker on the line before its fence, and is then asserted
 * equal to that fixture.
 */

/**
 * Every non-parity, non-documented-throws snippet whose captured build throws when serialized,
 * keyed by a hash of its OWN trimmed code (snippetIdentity()) rather than its line number: an
 * unrelated edit elsewhere on the page shifts line numbers constantly, and keying on the snippet's
 * own text means a doc edit that changes the snippet itself earns a new key, so the old reason is
 * caught as an orphan (see the ledger-honesty test below) instead of silently misapplied to
 * different code. The trailing comment names the page:line at the time this was written, for a
 * human reading the ledger; it plays no role in the check.
 *
 * The value is a reason-class KEY, not free prose: docSnippetSkipExpectations() maps each one to
 * the exact exception class and a message fragment, so a listed snippet must still throw the
 * refusal its class names, not merely throw something. Reason classes in use here, each one a
 * standalone fragment missing context that lives elsewhere on the same page (a form's model(), an
 * Infolist's record(), a resource's own schema, a Page's reactive wiring):
 * - missing-context:model-not-found — the snippet names an illustrative class
 *   (`App\Models\Project`) that is never defined in a standalone run.
 * - missing-context:model-relationship — a relationship field/select shown without the
 *   `Form::model()` call that lives on the surrounding form.
 * - missing-context:optionsUrl — a searchable relationship select shown without `optionsUrl()`,
 *   `preload()`, or a resource-owned schema.
 * - missing-context:reactive-form — a `$get`/`$set`/`live()` closure shown outside a `Page` or
 *   `Form::reactive()`.
 * - missing-context:table-no-columns / :table-no-datasource — a table fragment demonstrating one
 *   option, with the columns or the query/records() the rest of the page already showed omitted.
 * - missing-context:page — a nested action reading `$parentAction`/`$mountedActions` (directly, or
 *   through `mountUsing()`), populated only by its page's re-evaluation.
 * - missing-context:constraint-unbound — a QueryBuilder relationship constraint shown standalone,
 *   bound to a model only once the QueryBuilder is attached to a table with a real model.
 *
 * missing-context:record (a standalone Infolist entry) is NOT a reason class here: every case of
 * it is rescued instead by rescueMissingRecordFailure() below, because `Infolist::make()->
 * record([])` is a real, honest, context-free container, not a fabricated domain object.
 *
 * @return array<string, string>
 */
function docSnippetSkips(): array
{
    return [
        '05-forms/04-select.md#9edc7255c1' => 'missing-context:model-not-found', // 05-forms/04-select.md:279
        '05-forms/04-select.md#52c3b7dc6b' => 'missing-context:model-relationship', // 05-forms/04-select.md:300
        '05-forms/04-select.md#aa7ac2ffde' => 'missing-context:model-relationship', // 05-forms/04-select.md:322
        '05-forms/04-select.md#3488bf7008' => 'missing-context:optionsUrl', // 05-forms/04-select.md:334
        '05-forms/04-select.md#ce81e5f167' => 'missing-context:optionsUrl', // 05-forms/04-select.md:349
        '05-forms/04-select.md#ab2362bca1' => 'missing-context:optionsUrl', // 05-forms/04-select.md:374
        '05-forms/04-select.md#b26e08d34d' => 'missing-context:optionsUrl', // 05-forms/04-select.md:386
        '05-forms/04-select.md#f63c385292' => 'missing-context:model-relationship', // 05-forms/04-select.md:440
        '05-forms/04-select.md#3509970a3c' => 'missing-context:model-relationship', // 05-forms/04-select.md:519
        '05-forms/04-select.md#37d9931023' => 'missing-context:model-relationship', // 05-forms/04-select.md:576
        '05-forms/04-select.md#951fd689c2' => 'missing-context:model-relationship', // 05-forms/04-select.md:593
        '05-forms/04-select.md#d55fe6d5bb' => 'missing-context:model-relationship', // 05-forms/04-select.md:639
        '05-forms/04-select.md#88fa564dc4' => 'missing-context:model-relationship', // 05-forms/04-select.md:655
        '05-forms/04-select.md#7c76d2058b' => 'missing-context:model-relationship', // 05-forms/04-select.md:673
        '05-forms/04-select.md#6f5d82cf81' => 'missing-context:model-relationship', // 05-forms/04-select.md:693
        '05-forms/04-select.md#02a9f01925' => 'missing-context:model-relationship', // 05-forms/04-select.md:709
        'forms/select.mdx#8da638ac7e' => 'missing-context:model-relationship', // forms/select.mdx:241
        'forms/select.mdx#07c1398135' => 'missing-context:model-not-found', // forms/select.mdx:252
        'forms/select.mdx#5e70febe9f' => 'missing-context:model-relationship', // forms/select.mdx:266
        'forms/select.mdx#3488bf7008' => 'missing-context:optionsUrl', // forms/select.mdx:279
        'forms/select.mdx#9fe4de76fb' => 'missing-context:model-relationship', // forms/select.mdx:294
        'forms/select.mdx#4bb2e0acd5' => 'missing-context:optionsUrl', // forms/select.mdx:309
        'forms/select.mdx#4dbf2d7dc3' => 'missing-context:optionsUrl', // forms/select.mdx:319
        'forms/select.mdx#52c3b7dc6b' => 'missing-context:model-relationship', // forms/select.mdx:336
        'forms/select.mdx#a3fa80da2e' => 'missing-context:model-relationship', // forms/select.mdx:455
        'forms/select.mdx#b396884a5a' => 'missing-context:model-relationship', // forms/select.mdx:506
        'forms/select.mdx#20031a13d1' => 'missing-context:model-relationship', // forms/select.mdx:523
        '05-forms/10-checkbox-list.md#c5eedb7501' => 'missing-context:model-relationship', // 05-forms/10-checkbox-list.md:80
        '05-forms/16-reactivity.md#e2799342c8' => 'missing-context:reactive-form', // 05-forms/16-reactivity.md:9
        '05-forms/29-morph-to-select.md#3a05529ba7' => 'missing-context:reactive-form', // 05-forms/29-morph-to-select.md:46
        '05-forms/29-morph-to-select.md#59f85e05c1' => 'missing-context:reactive-form', // 05-forms/29-morph-to-select.md:83
        '05-forms/29-morph-to-select.md#1ed1e7d05c' => 'missing-context:reactive-form', // 05-forms/29-morph-to-select.md:146
        '05-forms/29-morph-to-select.md#d25bea46ae' => 'missing-context:reactive-form', // 05-forms/29-morph-to-select.md:165
        '07-notifications.md#5573dbf2b7' => 'missing-context:table-no-datasource', // 07-notifications.md:325
        '10-tables/01-getting-started.md#0b36371dac' => 'missing-context:table-no-columns', // 10-tables/01-getting-started.md:444
        '10-tables/02-columns.md#4c0aea03aa' => 'missing-context:model-relationship', // 10-tables/02-columns.md:687
        '10-tables/02-columns.md#1b1a9f73f0' => 'missing-context:model-relationship', // 10-tables/02-columns.md:702
        '10-tables/03-searching-and-filtering.md#80bef339de' => 'missing-context:table-no-datasource', // 10-tables/03-searching-and-filtering.md:115
        '10-tables/03-searching-and-filtering.md#aa013fced4' => 'missing-context:table-no-datasource', // 10-tables/03-searching-and-filtering.md:128
        '10-tables/03-searching-and-filtering.md#92782d3ec2' => 'missing-context:table-no-datasource', // 10-tables/03-searching-and-filtering.md:141
        '10-tables/04-row-actions.md#169f89137b' => 'missing-context:table-no-columns', // 10-tables/04-row-actions.md:66
        '10-tables/05-bulk-actions.md#1f5c44246a' => 'missing-context:table-no-datasource', // 10-tables/05-bulk-actions.md:281
        '10-tables/05-bulk-actions.md#96b574cb9d' => 'missing-context:table-no-datasource', // 10-tables/05-bulk-actions.md:304
        '10-tables/05-bulk-actions.md#d2430ea701' => 'missing-context:table-no-datasource', // 10-tables/05-bulk-actions.md:331
        '10-tables/05-bulk-actions.md#42bcc7033e' => 'missing-context:table-no-datasource', // 10-tables/05-bulk-actions.md:345
        '10-tables/06-column-manager.md#51fdc5b448' => 'missing-context:table-no-datasource', // 10-tables/06-column-manager.md:31
        '10-tables/06-column-manager.md#611b18623b' => 'missing-context:table-no-datasource', // 10-tables/06-column-manager.md:74
        '10-tables/06-column-manager.md#29c88d259e' => 'missing-context:table-no-datasource', // 10-tables/06-column-manager.md:92
        '10-tables/06-column-manager.md#1c9040dce8' => 'missing-context:table-no-datasource', // 10-tables/06-column-manager.md:112
        '10-tables/07-summaries.md#67b269763c' => 'missing-context:table-no-datasource', // 10-tables/07-summaries.md:34
        '10-tables/10-record-reordering.md#dca5fa2c7c' => 'missing-context:table-no-columns', // 10-tables/10-record-reordering.md:112
        '10-tables/10-record-reordering.md#7af4303bf5' => 'missing-context:table-no-columns', // 10-tables/10-record-reordering.md:146
        '10-tables/11-grouping.md#0d4609fff3' => 'missing-context:table-no-columns', // 10-tables/11-grouping.md:72
        '10-tables/11-grouping.md#020b87f4d7' => 'missing-context:table-no-columns', // 10-tables/11-grouping.md:123
        '10-tables/11-grouping.md#989716eea3' => 'missing-context:table-no-columns', // 10-tables/11-grouping.md:142
        '10-tables/12-saved-views.md#efa02db2a7' => 'missing-context:table-no-datasource', // 10-tables/12-saved-views.md:11
        '10-tables/12-saved-views.md#52cc2bfe9e' => 'missing-context:table-no-columns', // 10-tables/12-saved-views.md:89
        '10-tables/12-saved-views.md#b19baaccc5' => 'missing-context:table-no-columns', // 10-tables/12-saved-views.md:128
        '10-tables/13-soft-deletes.md#2e0ce46b35' => 'missing-context:table-no-datasource', // 10-tables/13-soft-deletes.md:11
        '10-tables/13-soft-deletes.md#4f73b091b1' => 'missing-context:table-no-datasource', // 10-tables/13-soft-deletes.md:41
        '10-tables/13-soft-deletes.md#c7c3d9baee' => 'missing-context:table-no-datasource', // 10-tables/13-soft-deletes.md:120
        '14-modals-and-effects.md#e7b0e00ae8' => 'missing-context:reactive-form', // 14-modals-and-effects.md:30
        '14-modals-and-effects.md#c20bb6bcac' => 'missing-context:page', // 14-modals-and-effects.md:483
        '14-modals-and-effects.md#3fc0aa5052' => 'missing-context:page', // 14-modals-and-effects.md:542 (ADR-0114 mountUsing(), a confirmation beside the form since its amendment)
        '16-resources.md#79b520256d' => 'missing-context:table-no-columns', // 16-resources.md:171
        '16-resources.md#088abc9cb4' => 'missing-context:table-no-columns', // 16-resources.md:221
        '18-relation-managers.md#49277600a9' => 'missing-context:table-no-datasource', // 18-relation-managers.md:186
        '10-tables/03-searching-and-filtering.md#76fcd6a5d4' => 'missing-context:optionsUrl', // 10-tables/03-searching-and-filtering.md:468
        '10-tables/03-searching-and-filtering.md#5c6c5bcbfa' => 'missing-context:optionsUrl', // 10-tables/03-searching-and-filtering.md:478
        '10-tables/09-query-builder.md#eb8801b9f8' => 'missing-context:constraint-unbound', // 10-tables/09-query-builder.md:207
        '10-tables/09-query-builder.md#afe44b1ea7' => 'missing-context:constraint-unbound', // 10-tables/09-query-builder.md:232
    ];
}

/**
 * The exception each docSnippetSkips() reason class stands for: a skipped snippet must throw
 * exactly this, not merely throw something, or a real defect hiding behind a stale-looking reason
 * would pass silently. `contains` is checked with str_contains() against one or more fragments
 * (any one matching is enough), always a fragment actually observed from the real exception, never
 * guessed prose.
 *
 * @return array<string, array{class: class-string<Throwable>, contains: string|list<string>}>
 */
function docSnippetSkipExpectations(): array
{
    return [
        'missing-context:model-not-found' => ['class' => Error::class, 'contains' => 'not found'],
        'missing-context:model-relationship' => ['class' => InvalidArgumentException::class, 'contains' => 'model context for relationship'],
        'missing-context:optionsUrl' => ['class' => InvalidArgumentException::class, 'contains' => 'does not preload'],
        'missing-context:reactive-form' => ['class' => LogicException::class, 'contains' => 'needs a reactive form'],
        'missing-context:table-no-columns' => ['class' => InvalidArgumentException::class, 'contains' => 'requires at least one column'],
        'missing-context:table-no-datasource' => ['class' => InvalidArgumentException::class, 'contains' => 'needs a data source'],
        'missing-context:page' => ['class' => LogicException::class, 'contains' => [
            'reads $parentAction or $mountedActions',
            'declares mountUsing(), which runs on a mount pass',
        ]],
        'missing-context:constraint-unbound' => ['class' => LogicException::class, 'contains' => 'before it was bound to a model'],
    ];
}

/**
 * Every non-parity, non-documented-throws snippet that declares an Oriel builder (`::make(` is
 * present in its code) yet whose statements capture nothing at all to serialize, keyed the same
 * way as docSnippetSkips(). A snippet with no `::make(` at all (a config array, a rules array, a
 * bare closure) needs no entry: there is no builder call it could have missed capturing.
 *
 * Reason classes:
 * - no-component:config-object — the builder has no toArray()/toNode()/jsonSerialize() of its own
 *   (DeferredRegion, Table\Group, MorphToSelect\Type, Imports\ImportColumn); a parent reads its
 *   getters directly and assembles the wire fragment itself, so there is nothing here to serialize
 *   independently, at any capture depth.
 * - no-component:test-assertions — the snippet builds a schema only to hand its serialized node to
 *   SchemaAssertions, so what it assigns is an array rather than a builder.
 * - no-component:deferred-registration — the snippet only registers a closure
 *   (Table::configureUsing()) for Oriel to invoke later against instances that do not exist yet;
 *   nothing is built by running the snippet itself.
 *
 * @return array<string, string>
 */
function docSnippetNoComponentReasons(): array
{
    return [
        '05-forms/29-morph-to-select.md#25daac8916' => 'no-component:config-object', // 05-forms/29-morph-to-select.md:64 (Type)
        '10-tables/01-getting-started.md#30ab47d365' => 'no-component:deferred-registration', // 10-tables/01-getting-started.md:499 (Table::configureUsing)
        '10-tables/11-grouping.md#fb01c5cc0d' => 'no-component:config-object', // 10-tables/11-grouping.md:51 (Group)
        '10-tables/11-grouping.md#ee7108ff62' => 'no-component:config-object', // 10-tables/11-grouping.md:91 (Group)
        '10-tables/11-grouping.md#ed52be364f' => 'no-component:config-object', // 10-tables/11-grouping.md:107 (Group)
        '21-deferred-regions.md#2726b6221a' => 'no-component:config-object', // 21-deferred-regions.md:18 (DeferredRegion)
        '21-deferred-regions.md#b4e079a5e6' => 'no-component:config-object', // 21-deferred-regions.md:37 (DeferredRegion)
        '24-imports.md#c158305d1c' => 'no-component:config-object', // 24-imports.md:46 (ImportColumn)
        '25-testing-schemas.md#c18dfa2ca7' => 'no-component:test-assertions', // 25-testing-schemas.md:9 (toNode)
        '25-testing-schemas.md#4198973e63' => 'no-component:test-assertions', // 25-testing-schemas.md:35 (toNode)
    ];
}

/**
 * A standalone Infolist entry throws for lack of a record; retrying it (and any sibling captured
 * from the same snippet) inside a bare `Infolist::make()->record([])` answers honestly whether the
 * entry itself is fine once given ANY record at all, without fabricating a domain model for a
 * docs example. Only retried for this one exception shape: an entry failing for its own reason
 * still surfaces as itself, and a rescue that also fails surfaces the rescue's own exception.
 */
const MISSING_RECORD_FRAGMENT = 'has no record to resolve against';

/**
 * @param  list<Component|Envelope|Column|BaseFilter|Constraint|Notification|BaseSavedConfiguration>  $components
 */
function rescueMissingRecordFailure(array $components, Throwable $original): ?Throwable
{
    if (! str_contains($original->getMessage(), MISSING_RECORD_FRAGMENT)) {
        return $original;
    }

    try {
        json_encode(Infolist::make()->record([])->schema($components)->toNode(), JSON_THROW_ON_ERROR);

        return null;
    } catch (Throwable $e) {
        return $e;
    }
}

/**
 * The text after `// Throws:` on a snippet's own marker line, the docs' way of showing a refusal
 * on purpose. Handled with a real assertion (below), never by skipping.
 */
function documentedThrowsMarker(string $code): ?string
{
    foreach (explode("\n", $code) as $line) {
        $trimmed = trim($line);

        if (str_starts_with($trimmed, '// Throws:')) {
            return trim(substr($trimmed, strlen('// Throws:')));
        }
    }

    return null;
}

/**
 * @return array{class: class-string<Throwable>, contains: string}
 */
function documentedThrowsExpectations(): array
{
    return [
        'the drag handle would have nowhere to be drawn.' => [
            'class' => InvalidArgumentException::class,
            'contains' => 'unreachable',
        ],
    ];
}

/**
 * The floor beneath the count of non-parity, non-skipped, non-documented-throws snippets that
 * serialize cleanly. A drop below this measured floor means the capture or the serialization step
 * silently stopped exercising snippets it used to cover.
 */
const DOC_SNIPPET_SERIALIZED_FLOOR = 514;

/**
 * Tokens that mark a block as an app-integration fragment (a controller method,
 * a form request, a route registration, or a live Eloquent query) rather than a
 * standalone builder example. None appear in a plain builder chain: an Oriel
 * builder is entered through ::make(), never ::query().
 *
 * @return list<string>
 */
function snippetSkipTokens(): array
{
    // Each token is a construct no standalone builder chain contains: a namespace, a class, or a
    // bare method or property fragment of any visibility (a page's content() shown without its
    // class, a resource's $globalSearchResultsLimit); a route registration; a migration
    // (`Schema::`, whose Blueprint closure would resolve against the page's own imports and
    // throw); or a live Eloquent query (`::query(`, `::pluck(`).
    return ['namespace ', 'class ', 'public function', 'protected function', 'public static function', 'protected static ', 'private static ', 'Route::', 'Inertia::', 'Schema::', 'redirect(', '$request', '::query(', '::pluck('];
}

function isExecutableSnippet(string $code): bool
{
    foreach (snippetSkipTokens() as $token) {
        if (str_contains($code, $token)) {
            return false;
        }
    }

    return true;
}

/**
 * The fixture path a block opts into parity with, read from an
 * `<!-- oriel:parity <path> -->` marker on the nearest non-blank line above the
 * fence, or null when there is none.
 *
 * @param  list<string>  $lines
 */
function snippetParityMarker(array $lines, int $fenceIndex): ?string
{
    for ($i = $fenceIndex - 1; $i >= 0; $i--) {
        $line = trim($lines[$i]);

        if ($line === '') {
            continue;
        }

        return preg_match('/<!--\s*oriel:parity\s+(\S+)\s*-->/', $line, $matches) === 1 ? $matches[1] : null;
    }

    return null;
}

/**
 * A snippet's identity, stable across an unrelated line shift elsewhere on the same page: the
 * page it lives on, plus a short hash of its own trimmed code. A doc edit that changes the
 * snippet's own text earns a new identity on purpose (see docSnippetSkips()).
 */
function snippetIdentity(string $page, string $code): string
{
    return $page.'#'.substr(sha1(trim($code)), 0, 10);
}

/**
 * Every ```php block in the docs and on the site (a site block may carry a file title), with its
 * source location, identity, and optional parity marker.
 *
 * @return list<array{name: string, identity: string, code: string, parity: ?string}>
 */
function docPhpSnippets(): array
{
    $snippets = [];

    foreach ([...docPages(), ...sitePages()] as $page) {
        $lines = explode("\n", file_get_contents(docsPath($page)));
        $inBlock = false;
        $buffer = [];
        $startLine = 0;
        $parity = null;

        foreach ($lines as $index => $line) {
            if (! $inBlock && preg_match('/^```php( .+)?$/', $line) === 1) {
                $inBlock = true;
                $buffer = [];
                $startLine = $index + 1;
                $parity = snippetParityMarker($lines, $index);

                continue;
            }

            if ($inBlock && $line === '```') {
                $inBlock = false;
                $code = implode("\n", $buffer);
                $snippets[] = [
                    'name' => sprintf('%s:%d', $page, $startLine),
                    'identity' => snippetIdentity($page, $code),
                    'code' => $code,
                    'parity' => $parity,
                ];

                continue;
            }

            if ($inBlock) {
                $buffer[] = $line;
            }
        }
    }

    return $snippets;
}

/**
 * A `route(...)` call becomes a literal path so the snippet tests the builder,
 * not Laravel's router. The doc calls never nest parentheses.
 */
function neutralizeRoutes(string $code): string
{
    return preg_replace('/route\([^()]*\)/', "'/stub'", $code);
}

/**
 * A runnable file that returns the built component or envelope so the caller can
 * assert fixture parity. The leading `$var =` assignment and trailing semicolon,
 * when present, are stripped so the featured expression is what gets returned.
 */
function paritySnippetFile(string $code): string
{
    $useLines = [];
    $exprLines = [];

    foreach (explode("\n", $code) as $line) {
        if (str_starts_with(ltrim($line), 'use ') && str_ends_with(rtrim($line), ';')) {
            $useLines[] = trim($line);

            continue;
        }

        $exprLines[] = $line;
    }

    $expression = trim(implode("\n", $exprLines));
    $expression = preg_replace('/^\$[a-zA-Z_]\w*\s*=\s*/', '', $expression);
    $expression = rtrim(rtrim($expression), ';');

    return "<?php\n\n".implode("\n", $useLines)."\n\nreturn (".$expression.");\n";
}

/**
 * Splits a statement list into its top-level (bracket-depth-0) statements, each keeping its
 * trailing `;` when the source had one. A comment or blank line has no depth-0 `;` of its own, so
 * it rides along with the statement that follows it.
 *
 * @return list<string>
 */
function splitTopLevelStatements(string $body): array
{
    $tokens = token_get_all("<?php\n".$body);
    array_shift($tokens); // the synthetic <?php this function added

    $depth = 0;
    $statements = [];
    $current = '';

    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $current .= $text;

        if ($text === '(' || $text === '[' || $text === '{') {
            $depth++;
        } elseif ($text === ')' || $text === ']' || $text === '}') {
            $depth--;
        } elseif ($text === ';' && $depth === 0) {
            $statements[] = $current;
            $current = '';
        }
    }

    if (trim($current) !== '') {
        $statements[] = $current;
    }

    return array_values(array_filter($statements, static fn (string $s): bool => trim($s) !== ''));
}

/**
 * True for a statement capture cannot safely wrap as `$__oriel_capture[] = (...)` because it is a
 * keyword-led statement rather than an expression. The docs' only real case is a bare
 * `return [...]` (a config or lang file example, never a builder); the rest of the list guards a
 * hypothetical future one so a transform bug never masquerades as a docs defect.
 */
function isUnwrappableStatement(string $statement): bool
{
    $code = preg_replace('#^(\h*//[^\n]*\n|\h*\n)+#', '', ltrim($statement, "\n")) ?? $statement;

    return preg_match('/^(return|if|foreach|for|while|switch|do|try|unset|echo|global|throw)\b/', ltrim($code)) === 1;
}

/**
 * Every top-level statement runs as authored; an expression statement (an assignment or a bare
 * chain) additionally has its value appended to $__oriel_capture, in source order, so a later
 * bare-statement mutation on an already-captured object (components mutate in place) is captured
 * too, through the same object reference.
 *
 * A chain ending `->send()` (Notification, Effect) is a special case: send(): void queues the
 * built value and returns nothing, so the chain's own value is unusable. The pre-send value is
 * captured instead, into a variable local to this one statement, and send() is still called on it
 * immediately after, so the snippet keeps doing exactly what it was written to do.
 *
 * @param  list<string>  $statements
 */
function wrapStatementsForCapture(array $statements): string
{
    $wrapped = [];
    $sendCounter = 0;

    foreach ($statements as $statement) {
        if (isUnwrappableStatement($statement)) {
            $wrapped[] = $statement;

            continue;
        }

        $expression = rtrim(rtrim($statement), ';');

        if (preg_match('/^(.*)->send\(\)$/s', $expression, $matches) === 1) {
            $sendCounter++;
            $var = '$__oriel_send_'.$sendCounter;
            $wrapped[] = $var.' = ('.$matches[1].');';
            $wrapped[] = '$__oriel_capture[] = '.$var.';';
            $wrapped[] = $var.'->send();';

            continue;
        }

        $wrapped[] = '$__oriel_capture[] = ('.$expression.');';
    }

    return implode("\n", $wrapped);
}

/**
 * A runnable file that captures every value an executable snippet's statements produce. Mirrors
 * the parity path's use/body split and neutralizeRoutes()'s route stubbing.
 */
function captureSnippetFile(string $code): string
{
    $useLines = [];
    $bodyLines = [];

    foreach (explode("\n", $code) as $line) {
        if (str_starts_with(ltrim($line), 'use ') && str_ends_with(rtrim($line), ';')) {
            $useLines[] = trim($line);

            continue;
        }

        $bodyLines[] = $line;
    }

    $body = rtrim(neutralizeRoutes(implode("\n", $bodyLines)));

    if ($body === '') {
        return "<?php\n\nreturn [];\n";
    }

    if (! str_ends_with($body, ';')) {
        $body .= ';';
    }

    $wrapped = wrapStatementsForCapture(splitTopLevelStatements($body));

    return "<?php\n\n\$__oriel_capture = [];\n\n".implode("\n", $useLines)."\n\n".$wrapped."\n\nreturn \$__oriel_capture;\n";
}

/**
 * A serializable builder this file knows how to turn into a wire array. Component and Envelope
 * (builtOutput()'s pair, from tests/Pest.php) are one family; a Column, a table-layout Column
 * (Layout\Split, Layout\Stack, Layout\Grid, Layout\Panel — a same-named but unrelated `Component`
 * class in the `Columns\Layout` namespace), a ColumnGroup, a BaseFilter (Filter, SelectFilter, TernaryFilter,
 * QueryBuilder), a QueryBuilder Constraint, a Notification and a saved configuration (SavedView,
 * via BaseSavedConfiguration) are siblings the docs also build standalone, each with its own
 * toArray() and none extending the base Component.
 */
function isCapturableBuilder(mixed $value): bool
{
    return $value instanceof Component
        || $value instanceof Envelope
        || $value instanceof Column
        || $value instanceof ColumnGroup
        || $value instanceof LayoutComponent
        || $value instanceof BaseFilter
        || $value instanceof Constraint
        || $value instanceof Notification
        || $value instanceof BaseSavedConfiguration;
}

/**
 * The wire array for any capturable builder, widening builtOutput() to the sibling hierarchies
 * above.
 */
function snippetBuilderOutput(mixed $value): array
{
    return $value instanceof Component || $value instanceof Envelope
        ? builtOutput($value)
        : $value->toArray();
}

/**
 * Every capturable builder inside $value: a bare statement can evaluate to a builder directly, or
 * to an array holding one or more of them (a list of columns, a map of named filters), at any depth.
 *
 * @return list<Component|Envelope|Column|BaseFilter|Constraint|Notification|BaseSavedConfiguration>
 */
function flattenCapturedBuilders(mixed $value): array
{
    if (is_array($value)) {
        return array_merge([], ...array_map(flattenCapturedBuilders(...), array_values($value)));
    }

    return isCapturableBuilder($value) ? [$value] : [];
}

/**
 * The capturable builder values a snippet's statements produced, deduplicated by object identity:
 * a mutating setter called as its own bare statement (`$form->model(...);`) re-captures the same
 * object its earlier assignment already captured, and a statement whose value is an array of
 * builders (or an array of arrays of them) is unpacked rather than dropped.
 *
 * @return list<Component|Envelope|Column|BaseFilter|Constraint|Notification|BaseSavedConfiguration>
 */
function capturedComponents(string $code): array
{
    $file = tempnam(sys_get_temp_dir(), 'oriel_capture_');

    try {
        file_put_contents($file, captureSnippetFile($code));
        $raw = require $file;
    } finally {
        @unlink($file);
    }

    $unique = [];

    foreach (flattenCapturedBuilders($raw) as $builder) {
        $unique[spl_object_id($builder)] ??= $builder;
    }

    return array_values($unique);
}

/**
 * The first throwable raised serializing any of the given builders the way the renderer would
 * receive them, or null when every one serializes cleanly.
 *
 * @param  list<Component|Envelope|Column|BaseFilter|Constraint|Notification|BaseSavedConfiguration>  $components
 */
function firstSerializationFailure(array $components): ?Throwable
{
    foreach ($components as $component) {
        try {
            json_encode(snippetBuilderOutput($component), JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return $e;
        }
    }

    return null;
}

/**
 * The one assertion body every non-synthetic dataset row and every synthetic positive control
 * (below) runs through, so a control that proves this function catches a planted defect proves it
 * for the real dataset too, not for a copy of its logic.
 */
function assertDocSnippetSerializes(string $name, string $identity, string $code, ?string $parity): void
{
    if ($parity !== null) {
        $file = tempnam(sys_get_temp_dir(), 'oriel_snippet_');

        try {
            file_put_contents($file, paritySnippetFile($code));
            $built = require $file;

            expect($built instanceof Component || $built instanceof Envelope)
                ->toBeTrue("The parity snippet {$name} must build a component or an envelope.");

            // Round-trip through json_decode so both sides are stdClass and
            // canonicalize() sorts object keys on each, matching the fixture parity
            // guard: parity is structural, insensitive to object key order.
            $actual = json_decode(json_encode(builtOutput($built), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

            expect(canonicalJson($actual))
                ->toBe(canonicalJson(decodeJsonFile(fixturesPath($parity))), "Snippet {$name} drifted from {$parity}.");
        } finally {
            @unlink($file);
        }

        return;
    }

    $marker = documentedThrowsMarker($code);

    if ($marker !== null) {
        $expectation = documentedThrowsExpectations()[$marker] ?? null;

        expect($expectation)->not->toBeNull(
            "Documented-throws snippet {$name} carries marker \"{$marker}\" with no matching entry in documentedThrowsExpectations()."
        );

        $components = capturedComponents($code);

        expect($components)->not->toBeEmpty("Documented-throws snippet {$name} built no component to serialize.");

        $thrown = firstSerializationFailure($components);

        // The exact class: an instanceof check would accept any subclass a different guard throws.
        expect($thrown === null ? null : $thrown::class)->toBe($expectation['class'])
            ->and($thrown?->getMessage())->toContain($expectation['contains']);

        return;
    }

    $components = capturedComponents($code);

    if ($components === []) {
        $noComponentReason = docSnippetNoComponentReasons()[$identity] ?? null;

        if (str_contains($code, '::make(')) {
            expect($noComponentReason)->not->toBeNull(
                "Docs snippet {$name} declares a builder (::make() present) but captured nothing to serialize. ".
                'List it in docSnippetNoComponentReasons() with a reason, or fix the capture.'
            );
        } else {
            expect(true)->toBeTrue(); // no builder call in this snippet either; nothing to check
        }

        return;
    }

    $noComponentReason = docSnippetNoComponentReasons()[$identity] ?? null;

    expect($noComponentReason)->toBeNull(
        "Docs snippet {$name} is listed in docSnippetNoComponentReasons() ({$noComponentReason}) but now captures a component. Remove the stale entry."
    );

    $thrown = firstSerializationFailure($components);

    if ($thrown !== null) {
        $thrown = rescueMissingRecordFailure($components, $thrown);
    }

    $skipReason = docSnippetSkips()[$identity] ?? null;

    if ($skipReason !== null) {
        expect($thrown)->not->toBeNull(
            "Docs snippet {$name} is listed in docSnippetSkips() ({$skipReason}) but now serializes cleanly. Remove the stale entry."
        );

        $expectation = docSnippetSkipExpectations()[$skipReason] ?? null;

        expect($expectation)->not->toBeNull(
            "Reason class {$skipReason} (from docSnippetSkips(), snippet {$name}) has no entry in docSnippetSkipExpectations()."
        );

        expect($thrown === null ? null : $thrown::class)->toBe($expectation['class']);

        $fragments = (array) $expectation['contains'];
        $matched = array_any($fragments, static fn (string $fragment): bool => str_contains($thrown->getMessage(), $fragment));

        expect($matched)->toBeTrue(sprintf(
            'Docs snippet %s is listed under %s, which expects a message containing one of [%s], but it threw: %s',
            $name,
            $skipReason,
            implode(', ', $fragments),
            $thrown->getMessage(),
        ));

        return;
    }

    if ($thrown !== null) {
        throw new RuntimeException(sprintf(
            'Docs snippet %s failed to serialize (%s): %s. Fix the snippet or the builder, or add it to docSnippetSkips() with a reason.',
            $name,
            $thrown::class,
            $thrown->getMessage(),
        ), previous: $thrown);
    }

    expect(true)->toBeTrue();
}

it('executes and serializes every builder example in the docs', function (string $name, string $identity, string $code, ?string $parity): void {
    assertDocSnippetSerializes($name, $identity, $code, $parity);
})->with('doc snippets');

it('keeps the docs-snippet skip ledger honest', function (): void {
    $identities = [];

    foreach (docPhpSnippets() as $snippet) {
        if (! isExecutableSnippet($snippet['code']) || $snippet['parity'] !== null) {
            continue;
        }

        if (documentedThrowsMarker($snippet['code']) !== null) {
            continue;
        }

        $identities[$snippet['identity']] = true;
    }

    $skipOrphans = array_values(array_diff(array_keys(docSnippetSkips()), array_keys($identities)));
    $noComponentOrphans = array_values(array_diff(array_keys(docSnippetNoComponentReasons()), array_keys($identities)));

    expect($skipOrphans)->toBe([], 'docSnippetSkips() names snippets that no longer exist: '.implode(', ', $skipOrphans))
        ->and($noComponentOrphans)->toBe([], 'docSnippetNoComponentReasons() names snippets that no longer exist: '.implode(', ', $noComponentOrphans));
});

it('finds builder snippets to run, including a fixture-parity one', function (): void {
    $snippets = docPhpSnippets();
    $executable = array_filter($snippets, static fn (array $snippet): bool => isExecutableSnippet($snippet['code']));
    $parity = array_filter($snippets, static fn (array $snippet): bool => $snippet['parity'] !== null);

    $skips = docSnippetSkips();
    $noComponentReasons = docSnippetNoComponentReasons();
    $serialized = 0;

    foreach ($executable as $snippet) {
        if ($snippet['parity'] !== null || documentedThrowsMarker($snippet['code']) !== null) {
            continue;
        }

        if (isset($skips[$snippet['identity']]) || isset($noComponentReasons[$snippet['identity']])) {
            continue;
        }

        $components = capturedComponents($snippet['code']);

        if ($components === []) {
            continue;
        }

        $thrown = firstSerializationFailure($components);

        if ($thrown !== null) {
            $thrown = rescueMissingRecordFailure($components, $thrown);
        }

        if ($thrown === null) {
            $serialized++;
        }
    }

    expect($executable)->not->toBeEmpty()
        ->and($parity)->not->toBeEmpty()
        ->and($serialized)->toBeGreaterThanOrEqual(DOC_SNIPPET_SERIALIZED_FLOOR);
});

it('reports a synthetic throwing snippet through the same path the dataset uses', function (): void {
    $code = <<<'PHP'
        use Oriel\Oriel\Schema\Components\Fields\Repeater;
        use Oriel\Oriel\Schema\Components\Fields\TextInput;

        Repeater::make('synthetic')->schema([TextInput::make('label')])->itemHeaders(false)->reorderable();
        PHP;

    // Not in docSnippetSkips() and carries no `// Throws:` marker, so this exercises the ordinary
    // unlisted-failure path exactly as an undetected docs regression would.
    expect(fn () => assertDocSnippetSerializes('synthetic:throws', 'synthetic#throws-control', $code, null))
        ->toThrow(RuntimeException::class, 'failed to serialize');
});

it('captures every component out of an array a snippet returns', function (): void {
    $code = <<<'PHP'
        use Oriel\Oriel\Schema\Components\Fields\TextInput;

        [TextInput::make('a'), TextInput::make('b')];
        PHP;

    $components = capturedComponents($code);

    expect($components)->toHaveCount(2);

    foreach ($components as $component) {
        expect($component)->toBeInstanceOf(TextInput::class);
    }

    expect(firstSerializationFailure($components))->toBeNull();

    // The same snippet through the real assertion path must pass outright: two captured fields,
    // neither listed anywhere, both serializing cleanly.
    assertDocSnippetSerializes('synthetic:array-of-components', 'synthetic#array-control', $code, null);
});

it('refuses a synthetic ::make( snippet that captures nothing', function (): void {
    $code = <<<'PHP'
        use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

        Type::make('App\\Models\\Whatever')->label('Nothing');
        PHP;

    expect(capturedComponents($code))->toBe([]);

    // Not in docSnippetNoComponentReasons(), so a capture-miss (or, as here, a builder that
    // genuinely has no independent wire form) must still be named rather than pass in silence.
    // Caught by hand rather than through toThrow(): the refusal here is a failed Pest expectation
    // (expect()->not->toBeNull()), and Pest truncates a long custom message down to a short
    // head...tail form, which swallows a substring check aimed at the middle of the sentence.
    $caught = null;

    try {
        assertDocSnippetSerializes('synthetic:no-component', 'synthetic#no-component-control', $code, null);
    } catch (Throwable $e) {
        $caught = $e;
    }

    expect($caught)->not->toBeNull();
    expect($caught)->toBeInstanceOf(ExpectationFailedException::class);
});

dataset('doc snippets', function (): array {
    $cases = [];

    foreach (docPhpSnippets() as $snippet) {
        if (! isExecutableSnippet($snippet['code'])) {
            continue;
        }

        $cases[$snippet['name']] = [$snippet['name'], $snippet['identity'], $snippet['code'], $snippet['parity']];
    }

    return $cases;
});
