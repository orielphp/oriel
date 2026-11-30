<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Matching\ValidatorInterface;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Text;

/** Counts the routes a request to one of a page's own endpoints is matched against. */
final class EpCountingValidator implements ValidatorInterface
{
    /** @var array<string, int> by endpoint segment */
    public static array $asked = [];

    public function matches(LaravelRoute $route, Request $request): bool
    {
        foreach ([Page::CALL_SEGMENT, Page::OPTIONS_SEGMENT] as $segment) {
            if (str_contains($request->getPathInfo(), '/'.$segment.'/')) {
                self::$asked[$segment] = (self::$asked[$segment] ?? 0) + 1;
            }
        }

        return true;
    }
}

final class EpPlainPage extends Page
{
    protected function content(): array
    {
        return [Text::make('Nothing to call')];
    }
}

final class EpCallingPage extends Page
{
    protected function content(): array
    {
        return [Action::make('Ping')->key('ping')->action(static function (): void {})];
    }
}

beforeEach(function (): void {
    LaravelRoute::getValidators();
    array_unshift(LaravelRoute::$validators, new EpCountingValidator);
    EpCountingValidator::$asked = [];

    // Routes enough that a probe walking them shows in the count.
    foreach (range(1, 20) as $i) {
        Route::post("ep-filler-$i", static fn (): string => 'ok');
        Route::get("ep-filler-$i", static fn (): string => 'ok');
    }

    Route::get('ep-plain', EpPlainPage::class);
    Page::route('ep-calling', EpCallingPage::class);
});

afterEach(function (): void {
    LaravelRoute::$validators = array_values(array_filter(LaravelRoute::$validators, static fn (ValidatorInterface $validator): bool => ! $validator instanceof EpCountingValidator));
});

// Each page's GET asked the route table whether its call and options endpoints are routed to it, by matching a probe request against every route: twice over every route where nothing answers.
it('matches no route for a page none of whose endpoints are routed to it', function (): void {
    $this->get('/ep-plain', ['X-Inertia' => 'true'])->assertOk();

    expect(EpCountingValidator::$asked)->toBe([]);
});

it('still finds the call route of a page routed with its endpoints', function (): void {
    $action = $this->get('/ep-calling', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.0.props.action');

    expect($action)->toBe('/ep-calling/'.Page::CALL_SEGMENT.'/ping')
        ->and(EpCountingValidator::$asked[Page::CALL_SEGMENT] ?? 0)->toBeGreaterThan(0);
});

it('finds the call route under route:cache, whose collection indexes actions by route name', function (): void {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $route->prepareForSerialization();
    }

    app('router')->setCompiledRoutes(unserialize(serialize(Route::getRoutes()->compile())));

    $action = $this->get('/ep-calling', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.0.props.action');

    expect(Route::getRoutes())->toBeInstanceOf(CompiledRouteCollection::class)
        ->and($action)->toBe('/ep-calling/'.Page::CALL_SEGMENT.'/ping');
});
