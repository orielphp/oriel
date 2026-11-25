<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/** No $title override: exercises the class-basename headline fallback. */
class PageTestUsersPage extends Page
{
    protected function content(): array
    {
        return [];
    }
}

/** A name that merely ends in the letters: the suffix is the word, not the letters. */
class PageTestHomepage extends Page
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

it('reproduces the basic-page fixture byte-structurally through the full Page -> envelope() -> Envelope::toArray() path', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [
                Section::make('Oriel link check')
                    ->schema([
                        Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                        Text::make('Renderer (@orielphp/vue3): 0.0.0')->key('renderer-version'),
                        Badge::make('Rendered by @orielphp/vue3'),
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

it('falls back to a Str::headline of the class basename without its Page suffix when $title is unset', function (): void {
    expect((new PageTestUsersPage)->getTitle())->toBe('Page Test Users');
});

it('strips only a trailing capital-P Page, so Homepage keeps its name', function (): void {
    expect((new PageTestHomepage)->getTitle())->toBe('Page Test Homepage');
});

it('refuses extraProps() that would replace the envelope or the title, which the page spreads last', function (string $prop): void {
    $page = new class($prop) extends Page
    {
        public function __construct(private readonly string $prop) {}

        protected function content(): array
        {
            return [];
        }

        protected function extraProps(): array
        {
            return [$this->prop => 'replaced'];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))
        ->toThrow(RuntimeException::class, 'declares the reserved "'.$prop.'" prop');
})->with(['envelope', 'title', 'regions', 'actionScope', 'formScope']);

it('refuses every page-level reserved name the wire protocol page lists, so the list and the refusal cannot drift', function (): void {
    $markdown = (string) file_get_contents(__DIR__.'/../docs/advanced/wire-protocol.mdx');
    preg_match_all('/^\| `([^`]+)` \| page prop \|/m', $markdown, $listed);

    $refused = [];

    foreach ($listed[1] as $prop) {
        $page = new class($prop) extends Page
        {
            public function __construct(private readonly string $prop) {}

            protected function content(): array
            {
                return [];
            }

            protected function extraProps(): array
            {
                return [$this->prop => 1];
            }
        };

        try {
            invokePage($page, inertiaRequest());
        } catch (RuntimeException $exception) {
            $refused[] = $prop;
        }
    }

    // POSITIVE CONTROL: the list is not empty, and an unreserved name is accepted.
    expect($listed[1])->toBe(['envelope', 'title', 'regions', 'actionScope', 'formScope', 'orielNavigation', 'orielBreadcrumbs'])
        ->and($refused)->toBe($listed[1]);
});
