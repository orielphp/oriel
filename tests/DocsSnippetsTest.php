<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;

/**
 * Runs the ```php examples in the user docs (docs/, excluding adr/) against the
 * real builders, so a docs change that drifts from the API fails the green bar
 * rather than shipping a broken snippet. This is the executable counterpart to
 * DocsGuardTest, which only checks that the classes a block names resolve.
 *
 * App-integration fragments (controllers, form requests, route registrations)
 * are illustrative and cannot run on their own, so they are skipped here and
 * left to DocsGuardTest. A `route(...)` call is neutralised to a literal path,
 * so the suite exercises the builder, not Laravel's router. A block opts into
 * fixture parity with an `<!-- oriel:parity <path> -->` marker on the line
 * before its fence, and is then asserted equal to that fixture.
 */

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
    // 'protected function' joined the list in the ADR-0039 session: a bare
    // method fragment (a page's content() or regions() shown without its class)
    // is an app-integration fragment exactly as a public one is, and the list
    // had only ever seen the public form.
    // 'protected static ' joined in the ADR-0052 session, on exactly the
    // reasoning above: a bare PROPERTY fragment (a resource's
    // $globalSearchResultsLimit shown without its class) is an app-integration
    // fragment for the same reason a bare method is, and the list had only ever
    // seen the method forms.
    // 'Schema::' joined in the ADR-0055 V3 session, on exactly the reasoning
    // above: a MIGRATION fragment (the sequence column a reorderable table needs)
    // is an app-integration fragment in the same way a route registration is. It
    // is also the first fragment that would have executed and thrown rather than
    // simply not building anything, because a Blueprint closure resolves against
    // the docs page's own imports rather than the harness's.
    // 'private static ' joined in the ADR-0080 session, on exactly the
    // reasoning above and closing a gap the list had carried since it was
    // written: a bare method fragment is an app-integration fragment whatever
    // its visibility, and the list held the public and protected forms while a
    // private one parsed as a syntax error rather than as a skip.
    // '::pluck(' joined in the ADR-0092 session, on exactly the reasoning
    // '::query(' is there for: it is a LIVE ELOQUENT QUERY, and a morph-to
    // select's per-type option list is the first docs example to reach for one
    // directly rather than through a query builder chain.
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
 * Every ```php block in the docs, with its source location and optional parity
 * marker.
 *
 * @return list<array{name: string, code: string, parity: ?string}>
 */
function docPhpSnippets(): array
{
    $snippets = [];

    foreach (docPages() as $page) {
        $lines = explode("\n", file_get_contents(docsPath($page)));
        $inBlock = false;
        $buffer = [];
        $startLine = 0;
        $parity = null;

        foreach ($lines as $index => $line) {
            if (! $inBlock && $line === '```php') {
                $inBlock = true;
                $buffer = [];
                $startLine = $index + 1;
                $parity = snippetParityMarker($lines, $index);

                continue;
            }

            if ($inBlock && $line === '```') {
                $inBlock = false;
                $snippets[] = [
                    'name' => sprintf('%s:%d', $page, $startLine),
                    'code' => implode("\n", $buffer),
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
 * A runnable file that constructs the builder chain as a statement. A parse or
 * API error surfaces as a Throwable when the file is required.
 */
function executableSnippetFile(string $code): string
{
    $body = rtrim(neutralizeRoutes($code));

    if (! str_ends_with($body, ';')) {
        $body .= ';';
    }

    return "<?php\n\n".$body."\n";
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

it('executes every builder example in the docs', function (string $name, string $code, ?string $parity): void {
    $file = tempnam(sys_get_temp_dir(), 'oriel_snippet_');

    try {
        if ($parity === null) {
            file_put_contents($file, executableSnippetFile($code));
            require $file;

            expect(true)->toBeTrue(); // reaching here means the snippet ran without error

            return;
        }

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
})->with('doc snippets');

it('finds builder snippets to run, including a fixture-parity one', function (): void {
    $snippets = docPhpSnippets();
    $executable = array_filter($snippets, static fn (array $snippet): bool => isExecutableSnippet($snippet['code']));
    $parity = array_filter($snippets, static fn (array $snippet): bool => $snippet['parity'] !== null);

    expect($executable)->not->toBeEmpty()
        ->and($parity)->not->toBeEmpty();
});

dataset('doc snippets', function (): array {
    $cases = [];

    foreach (docPhpSnippets() as $snippet) {
        if (! isExecutableSnippet($snippet['code'])) {
            continue;
        }

        $cases[$snippet['name']] = [$snippet['name'], $snippet['code'], $snippet['parity']];
    }

    return $cases;
});
