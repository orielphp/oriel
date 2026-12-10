<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * Tells the browser which renderer family chunk a page's first tree needs (ADR-0175 amendment,
 * 2026-12-11). The renderer loads the table and the form family on demand, and without this it
 * requests a chunk only after the application's entry script has run. The first HTML response
 * already holds the tree, so the chunk and the chunks it statically imports are announced as
 * `modulepreload` links in the head, beside the entry's own. Nothing is added on an Inertia visit,
 * under the Vite dev server, without a manifest, or for a family the manifest has no module for.
 *
 * The chunks come from the application's Vite manifest through Laravel's own tag builder, so the
 * URL is the one the dynamic import resolves to (same asset path, no query), and the nonce,
 * integrity and crossorigin settings are the application's.
 */
final class PreloadFamilies
{
    /** Node types of the table family (`src/families/table.ts` in the renderer); `PreloadFamiliesTest` derives them from the component classes. */
    public const array TABLE = ['table'];

    /** Node types of the form family (`src/families/form.ts`), the six fields with chunks of their own excluded. */
    public const array FORM = [
        'form', 'text-input', 'textarea', 'markdown-editor', 'select', 'checkbox', 'toggle', 'currency', 'phone', 'hidden', 'radio',
        'toggle-buttons', 'checkbox-list', 'file-upload', 'tags-input', 'slider', 'key-value', 'repeater', 'repeater-item', 'builder',
        'builder-item', 'wizard', 'fused-group',
    ];

    /** Each family's module in the renderer's published `dist`, which a manifest key ends with whether the renderer is linked or installed. */
    private const array MODULES = [
        'table' => '/dist/families/table.js',
        'form' => '/dist/families/form.js',
    ];

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        // An optimisation never takes a page down: whatever fails here, including a Vite member a
        // framework release renamed, answers the response as it was, reported once.
        try {
            if (! $request->headers->has(Header::INERTIA) && $response instanceof Response) {
                $this->announce($response);
            }
        } catch (Throwable $e) {
            try {
                report($e);
            } catch (Throwable) {
                // A logger that cannot be built rethrows; the page still answers.
            }
        }

        return $response;
    }

    /** Inserts the tags last, so a failure before it leaves the response untouched. */
    private function announce(Response $response): void
    {
        $vite = app(Vite::class);
        $view = $response->getOriginalContent();
        $props = $view instanceof View ? ($view->getData()['page']['props'] ?? null) : null;
        $html = $response->getContent();
        $head = is_string($html) ? stripos($html, '</head>') : false;

        if ($vite->isRunningHot() || ! is_array($props) || $head === false) {
            return;
        }

        $trees = [$props['envelope'] ?? null, $props['regions'] ?? null];
        $modules = array_filter(
            self::MODULES,
            static fn (string $module, string $family): bool => array_any($trees, static fn (mixed $tree): bool => self::carries($tree, $family === 'table' ? self::TABLE : self::FORM)),
            ARRAY_FILTER_USE_BOTH,
        );
        $tags = $modules === [] ? '' : self::tags($vite, array_values($modules));

        if ($tags !== '') {
            // `setContent` would replace the original view, which the test helpers read.
            $original = $response->original;
            $response->setContent(substr_replace($html, $tags, $head, 0));
            $response->original = $original;
        }
    }

    /** @param list<string> $types */
    private static function carries(mixed $node, array $types): bool
    {
        return is_array($node) && (in_array($node['type'] ?? null, $types, true) || array_any($node, static fn (mixed $child): bool => self::carries($child, $types)));
    }

    /**
     * A chunk's static imports, depth first, each once; an import the manifest lacks is listed, not descended into.
     *
     * @param  array<array<mixed>>  $manifest
     * @param  array<mixed>  $chunk
     * @param  array<true>  $seen
     * @return list<string>
     */
    private static function imports(array $manifest, array $chunk, array &$seen = []): array
    {
        $imports = [];

        foreach (array_filter((array) ($chunk['imports'] ?? []), is_string(...)) as $import) {
            if (isset($seen[$import])) {
                continue;
            }

            $seen[$import] = true;
            $imports[] = $import;

            if (isset($manifest[$import])) {
                $imports = [...$imports, ...self::imports($manifest, $manifest[$import], $seen)];
            }
        }

        return $imports;
    }

    /**
     * The preload tags of the modules' chunks and their static imports, less what the page already
     * announces. Run in Laravel's Vite so its manifest reader and tag builder are the ones the
     * entry's own tags came from.
     *
     * @param  list<string>  $modules
     */
    private static function tags(Vite $vite, array $modules): string
    {
        // Laravel 12's Vite has no import resolver (resolveImports is Laravel 13 only), so the walk is ours.
        $imports = self::imports(...);

        return Closure::bind(function (array $modules) use ($imports): string {
            try {
                // A malformed manifest reads as null, and an entry that is not an array is skipped.
                $manifest = array_filter((array) $this->manifest($this->buildDirectory), is_array(...));
            } catch (ViteManifestNotFoundException) {
                return '';
            }

            $tags = '';

            foreach ($modules as $module) {
                $key = array_find_key($manifest, static fn (array $chunk, string|int $name): bool => str_ends_with((string) $name, $module));

                foreach ($key === null ? [] : [(string) $key, ...$imports($manifest, $manifest[$key])] as $name) {
                    $file = $manifest[$name]['file'] ?? null;

                    if (! is_string($file)) {
                        continue;
                    }

                    $url = $this->assetPath("{$this->buildDirectory}/{$file}");

                    if (! isset($this->preloadedAssets[$url])) {
                        $tags .= $this->makePreloadTagForChunk($name, $url, $manifest[$name], $manifest)."\n";
                    }
                }
            }

            return $tags;
        }, $vite, Vite::class)($modules);
    }
}
