<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Text;

/** No $title override: exercises the class-basename headline fallback. */
class PageTestUsersPage extends Page
{
    protected function content(): array
    {
        return [];
    }
}

/** An explicit $title: exercises the override path. */
class PageTestTitledPage extends Page
{
    protected static ?string $title = 'Custom Title';

    protected function content(): array
    {
        return [];
    }
}

/**
 * Invokes a Page with a manufactured request carrying the X-Inertia header,
 * bypassing the router entirely, and decodes the resulting JSON page payload
 * ('component', 'props', 'url', ...). This is the response Inertia sends on
 * every real visit; the header only steers it away from the full HTML/root
 * view branch, which needs no view in this test app.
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

function inertiaRequest(string $uri = '/', array $query = []): Request
{
    return Request::create($uri, 'GET', $query, server: ['HTTP_X_INERTIA' => 'true']);
}

it('reproduces the basic-page fixture byte-structurally through the full Page -> envelope() -> Envelope::toArray() path', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [
                Card::make()
                    ->header([
                        Heading::make('Oriel link check')->level(1),
                    ])
                    ->schema([
                        Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                        Text::make('Renderer (@oriel/vue3): 0.0.0')->key('renderer-version'),
                        Badge::make('Rendered by @oriel/vue3'),
                    ]),
            ];
        }
    };

    $expected = decodeJsonFile(fixturesPath('pages/basic-page.json'));
    $actual = json_decode(json_encode(builtOutput($page->envelope()), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

    expect(canonicalJson($actual))->toBe(canonicalJson($expected));
});

it('wraps content() in an implicit gap-6 root stack', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Text::make('hello')];
        }
    };

    $node = $page->envelope()->toArray()['schema'];

    expect($node['type'])->toBe('stack')
        ->and($node['props'])->toBe(['gap' => 6]);
});

it('merges extraProps() into the Inertia response alongside envelope and title', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        protected function extraProps(): array
        {
            return ['breadcrumbs' => ['Home', 'Users']];
        }
    };

    $body = invokePage($page, inertiaRequest());

    expect($body['props'])->toHaveKeys(['envelope', 'title', 'breadcrumbs'])
        ->and($body['props']['breadcrumbs'])->toBe(['Home', 'Users']);
});

it('lets content() read a query parameter through the request() accessor', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            $flag = $this->request()->query('flag');

            return [Text::make($flag === 'on' ? 'Flag is on' : 'Flag is off')];
        }
    };

    $on = invokePage($page, inertiaRequest(query: ['flag' => 'on']));
    $off = invokePage($page, inertiaRequest(query: ['flag' => 'off']));

    expect($on['props']['envelope']['schema']['children'][0]['props']['content'])->toBe('Flag is on')
        ->and($off['props']['envelope']['schema']['children'][0]['props']['content'])->toBe('Flag is off');
});

it('throws a clear error when request() is read before the page has been invoked', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        public function readRequestEarly(): Request
        {
            return $this->request();
        }
    };

    expect(fn () => $page->readRequestEarly())->toThrow(RuntimeException::class);
});

it('renders the config-resolved Inertia component name by default', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }
    };

    $body = invokePage($page, inertiaRequest());

    expect($body['component'])->toBe('OrielPage');
});

it('honors a config override of oriel.inertia.page_component', function (): void {
    config()->set('oriel.inertia.page_component', 'CustomPage');

    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }
    };

    $body = invokePage($page, inertiaRequest());

    expect($body['component'])->toBe('CustomPage');
});

it('returns the explicit static $title when set', function (): void {
    expect((new PageTestTitledPage)->getTitle())->toBe('Custom Title');
});

it('falls back to a Str::headline of the class basename when $title is unset', function (): void {
    expect((new PageTestUsersPage)->getTitle())->toBe('Page Test Users Page');
});
