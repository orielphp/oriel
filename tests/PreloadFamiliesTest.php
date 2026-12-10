<?php

declare(strict_types=1);

use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\View;
use Oriel\Oriel\Http\PreloadFamilies;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Wizard;

class PfTablePage extends Page
{
    protected function content(): array
    {
        return [Table::make('rows')->records([['_key' => '1', 'title' => 'A']])->columns([TextColumn::make('title')])];
    }
}

class PfFormPage extends Page
{
    protected function content(): array
    {
        return [Form::make('/save')->schema([TextInput::make('name')])];
    }
}

class PfBothPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('rows')->records([['_key' => '1', 'title' => 'A']])->columns([TextColumn::make('title')]),
            Form::make('/save')->schema([TextInput::make('name')]),
        ];
    }
}

class PfNeitherPage extends Page
{
    protected function content(): array
    {
        return [Heading::make('Hello')];
    }
}

/** @param array<string, array<string, mixed>> $manifest */
function pfBoot(array $manifest, bool $vite = true): string
{
    $root = sys_get_temp_dir().'/oriel-pf-'.bin2hex(random_bytes(4));
    mkdir($root.'/views', recursive: true);
    mkdir($root.'/public/build', recursive: true);
    file_put_contents($root.'/views/app.blade.php', '<html><head>'.($vite ? "@vite(['resources/js/app.ts'])" : '').'</head><body><div id="app" data-page="{{ json_encode($page) }}"></div></body></html>');
    View::addLocation($root.'/views');
    app()->usePublicPath($root.'/public');

    if ($manifest !== []) {
        file_put_contents($root.'/public/build/manifest.json', json_encode($manifest));
    }

    Page::route('pf-table', PfTablePage::class);
    Page::route('pf-form', PfFormPage::class);
    Page::route('pf-both', PfBothPage::class);
    Page::route('pf-neither', PfNeitherPage::class);

    return $root;
}

/** The renderer built from a sibling folder (table) and installed in node_modules (form). */
function pfManifest(): array
{
    return [
        'resources/js/app.ts' => ['file' => 'assets/app.js', 'src' => 'resources/js/app.ts', 'isEntry' => true, 'imports' => ['_vendor.js']],
        '_vendor.js' => ['file' => 'assets/vendor.js'],
        '_shared.js' => ['file' => 'assets/shared.js', 'imports' => ['_vendor.js']],
        '../oriel-vue3/dist/families/table.js' => ['file' => 'assets/table.js', 'src' => '../oriel-vue3/dist/families/table.js', 'isDynamicEntry' => true, 'imports' => ['_vendor.js', '_shared.js']],
        'node_modules/@orielphp/vue3/dist/families/form.js' => ['file' => 'assets/form.js', 'src' => 'node_modules/@orielphp/vue3/dist/families/form.js', 'isDynamicEntry' => true, 'imports' => ['_vendor.js', '_shared.js']],
    ];
}

/** @return list<string> the modulepreload hrefs of the page, in order */
function pfPreloads(string $html): array
{
    preg_match_all('/<link rel="modulepreload"[^>]* href="([^"]+)"/', $html, $found);

    return array_map(fn (string $href): string => basename($href), $found[1]);
}

/** What the renderer reads at start: the families the first tree carries, space separated, or null. */
function pfFamilies(string $html): ?string
{
    return preg_match('/<meta name="oriel-families" content="([^"]*)">/', $html, $found) ? $found[1] : null;
}

afterEach(function (): void {
    foreach (glob(sys_get_temp_dir().'/oriel-pf-*') ?: [] as $dir) {
        exec('rm -rf '.escapeshellarg($dir));
    }
});

it('tells the browser to fetch the table family and what it imports beside the entry', function (): void {
    pfBoot(pfManifest());

    // The entry's own imports are the root view's; the family adds its chunk and what only it reaches.
    $html = $this->get('/pf-table')->assertOk()->getContent();

    expect(pfPreloads($html))->toBe(['app.js', 'vendor.js', 'table.js', 'shared.js'])->and(pfFamilies($html))->toBe('table');
});

it('tells the browser to fetch the form family', function (): void {
    pfBoot(pfManifest());

    $html = $this->get('/pf-form')->getContent();

    expect(pfPreloads($html))->toBe(['app.js', 'vendor.js', 'form.js', 'shared.js'])->and(pfFamilies($html))->toBe('form');
});

it('names both families once and the chunk they share once', function (): void {
    pfBoot(pfManifest());

    $html = $this->get('/pf-both')->getContent();

    expect(pfPreloads($html))->toBe(['app.js', 'vendor.js', 'table.js', 'shared.js', 'form.js'])->and(pfFamilies($html))->toBe('table form');
});

it('emits nothing for a tree with neither family', function (): void {
    pfBoot(pfManifest());

    $html = $this->get('/pf-neither')->getContent();

    expect(pfPreloads($html))->toBe(['app.js', 'vendor.js'])->and(pfFamilies($html))->toBeNull();
});

it('emits nothing on an Inertia visit', function (): void {
    pfBoot(pfManifest());

    $body = $this->get('/pf-table', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->getContent();

    expect($body)->not->toContain('modulepreload')->and($body)->toStartWith('{');
});

it('emits nothing while the dev server runs', function (): void {
    $root = pfBoot(pfManifest());
    file_put_contents($root.'/public/hot', 'http://localhost:5173');

    $html = $this->get('/pf-table')->assertOk()->getContent();

    expect(pfPreloads($html))->toBe([])->and(pfFamilies($html))->toBeNull();
});

it('emits nothing and does not throw without a manifest', function (): void {
    pfBoot([], vite: false);

    expect(pfPreloads($this->get('/pf-table')->assertOk()->getContent()))->toBe([]);
});

it('emits nothing for a family the manifest has no entry for', function (): void {
    $manifest = pfManifest();
    unset($manifest['../oriel-vue3/dist/families/table.js']);
    pfBoot($manifest);

    expect(pfPreloads($this->get('/pf-both')->getContent()))->toBe(['app.js', 'vendor.js', 'form.js', 'shared.js']);
});

it('derives each family from the component classes', function (): void {
    // The renderer loads these fields in chunks of their own (ADR-0175 D2), so they are not the form family's.
    $ownChunk = [RichEditor::class, DatePicker::class, DateTimePicker::class, TimePicker::class, ColorPicker::class, RuleBuilder::class];
    $types = ['table' => [], 'form' => []];

    foreach (glob(dirname(__DIR__).'/src/Schema/Components/{,*/,*/*/}*.php', GLOB_BRACE) ?: [] as $file) {
        $class = 'Oriel\\Oriel'.str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(dirname(__DIR__).'/src')));
        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || $reflection->isInterface() || ! $reflection->isSubclassOf(Component::class)) {
            continue;
        }

        $family = match (true) {
            $reflection->isSubclassOf(Table::class) || $class === Table::class => 'table',
            in_array($class, [Form::class, Wizard::class, FusedGroup::class], true),
            $reflection->isSubclassOf(Field::class) && ! array_intersect([$class, ...class_parents($class)], $ownChunk),
            str_starts_with($class, 'Oriel\\Oriel\\Schema\\Components\\Repeater\\RepeaterItem'),
            $class === 'Oriel\\Oriel\\Schema\\Components\\Builder\\Block' => 'form',
            default => null,
        };

        if ($family !== null) {
            $types[$family][] = $reflection->getMethod('type')->invoke($reflection->newInstanceWithoutConstructor());
        }
    }

    expect(array_values(array_unique($types['table'])))->toBe(PreloadFamilies::TABLE)
        ->and(array_values(array_unique($types['form'])))->toEqualCanonicalizing(PreloadFamilies::FORM);
});

it('keeps the view the response was made from, which the test helpers read', function (): void {
    pfBoot(pfManifest());

    $response = $this->get('/pf-table')->assertOk();

    expect($response->getContent())->toContain('table.js')->and($response->original)->toBeInstanceOf(Illuminate\Contracts\View\View::class);
});

it('answers the untouched page, and reports once, when a Vite internal throws', function (): void {
    Exceptions::fake();
    pfBoot(pfManifest(), vite: false);
    app()->instance(Vite::class, new class extends Vite
    {
        protected function manifest($buildDirectory)
        {
            throw new RuntimeException('the manifest reader moved');
        }
    });

    expect(pfPreloads($this->get('/pf-table')->assertOk()->getContent()))->toBe([]);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(RuntimeException::class);
});

it('answers the untouched page when the Vite members it binds into are missing', function (): void {
    Exceptions::fake();
    pfBoot(pfManifest(), vite: false);
    // What a framework release that renamed the protected members would leave: only the public check survives.
    app()->instance(Vite::class, new class
    {
        public function isRunningHot(): bool
        {
            return false;
        }
    });

    expect(pfPreloads($this->get('/pf-table')->assertOk()->getContent()))->toBe([]);
    Exceptions::assertReportedCount(1);
});
