<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

/**
 * The render time half of the Precognition middleware check: a gating wizard, a steps() action and
 * a live() field each validate through Precognition at the url their form or action posts to, so
 * a route of this application without HandlePrecognitiveRequests is refused before a reader's Next
 * or blur can run its handler as a submission.
 */

/** @param  list<Component>  $content */
function precognitionPage(array $content): Page
{
    return new class($content) extends Page
    {
        /** @param  list<Component>  $components */
        public function __construct(private readonly array $components) {}

        protected function content(): array
        {
            return $this->components;
        }
    };
}

/** @return list<Step> */
function precognitionSteps(): array
{
    return [
        Step::make('Name it')->schema([TextInput::make('name')->required()]),
        Step::make('Choose a plan')->schema([TextInput::make('plan')]),
    ];
}

function precognitionWizardForm(string $url = '/projects'): Form
{
    return Form::make($url)->schema([Wizard::make(precognitionSteps())]);
}

/** @return array<string, mixed> */
function renderPrecognitionPage(Page $page): array
{
    return invokePage($page, inertiaRequest('/page'))['props'];
}

const PRECOGNITION_ADVICE = 'and that route does not run HandlePrecognitiveRequests, so it would run its handler as an ordinary submission. Add ->middleware(HandlePrecognitiveRequests::class) to the route, or ->withoutMiddleware(HandlePrecognitiveRequests::class) when its controller answers Precognition itself.';

it('refuses a gating wizard whose form posts to a route without the middleware', function (): void {
    Route::post('/projects', fn () => 'stored');

    expect(fn () => renderPrecognitionPage(precognitionPage([precognitionWizardForm()])))
        ->toThrow(LogicException::class, 'The wizard in the form validates through Precognition at POST /projects, '.PRECOGNITION_ADVICE);
});

it('renders the wizard once its route runs the middleware, however the route reaches it', function (Closure $route): void {
    $route();

    $props = renderPrecognitionPage(precognitionPage([precognitionWizardForm()]));

    expect($props['envelope']['schema']['children'][0]['children'][0]['type'])->toBe('wizard');
})->with([
    'on the route' => fn () => Route::post('/projects', fn () => 'stored')->middleware(HandlePrecognitiveRequests::class),
    'by its alias' => fn () => Route::post('/projects', fn () => 'stored')->middleware('precognitive'),
    'through a group' => function (): void {
        app(Router::class)->middlewareGroup('writes', [HandlePrecognitiveRequests::class]);
        Route::post('/projects', fn () => 'stored')->middleware('writes');
    },
    'in the global stack' => function (): void {
        app(Kernel::class)->pushMiddleware(HandlePrecognitiveRequests::class);
        Route::post('/projects', fn () => 'stored');
    },
    'excluded, answering Precognition itself' => fn () => Route::post('/projects', fn () => 'stored')->withoutMiddleware(HandlePrecognitiveRequests::class),
]);

it('lets a skippable wizard, which validates nothing on advance, post to a route without the middleware', function (): void {
    Route::post('/projects', fn () => 'stored');

    $form = Form::make('/projects')->schema([Wizard::make(precognitionSteps())->skippable()]);
    $props = renderPrecognitionPage(precognitionPage([$form]));

    expect($props['envelope']['schema']['children'][0]['children'][0]['props']['skippable'])->toBeTrue();
});

it('refuses a steps() action whose url lacks the middleware, and renders it with the middleware', function (): void {
    $action = fn (): Action => Action::make('Start the setup')->action('/setup')->steps(precognitionSteps());

    Route::post('/setup', fn () => 'done');

    expect(fn () => renderPrecognitionPage(precognitionPage([$action()])))
        ->toThrow(LogicException::class, 'The wizard in the action "Start the setup" validates through Precognition at POST /setup, '.PRECOGNITION_ADVICE);

    Route::post('/setup-protected', fn () => 'done')->middleware(HandlePrecognitiveRequests::class);

    $props = renderPrecognitionPage(precognitionPage([$action()->action('/setup-protected')]));

    expect($props['envelope']['schema']['children'][0]['props']['action'])->toBe('/setup-protected');
});

it('finds a steps() action a table keeps in its props', function (): void {
    Route::post('/invite', fn () => 'invited');

    $table = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([])
        ->toolbarActions([Action::make('Invite')->action('/invite')->steps(precognitionSteps())]);

    expect(fn () => renderPrecognitionPage(precognitionPage([$table])))
        ->toThrow(LogicException::class, 'The wizard in the action "Invite" validates through Precognition at POST /invite, ');
});

it('refuses a live() field whose form writes to a route without the middleware, by method', function (): void {
    Route::put('/contacts/1', fn () => 'updated');

    $form = Form::make('/contacts/1')->method('put')->schema([TextInput::make('email')->live(onBlur: true)]);

    expect(fn () => renderPrecognitionPage(precognitionPage([$form])))
        ->toThrow(LogicException::class, 'The live() field "email" in the form validates through Precognition at PUT /contacts/1, ');
});

it('leaves a live() field alone on a form that reads, posts to another host, or posts where no route answers', function (string $method, string $url): void {
    Route::get('/contacts', fn () => 'listed');
    Route::post('/contacts', fn () => 'stored');

    $form = Form::make($url)->method($method)->schema([TextInput::make('email')->live(onBlur: true)]);
    $props = renderPrecognitionPage(precognitionPage([$form]));

    expect($props['envelope']['schema']['children'][0]['children'][0]['props']['live'])->toBeTrue();
})->with([
    'a GET form' => ['get', '/contacts'],
    'another host' => ['post', 'https://elsewhere.example/contacts'],
    'no route' => ['post', '/unrouted'],
]);

it('refuses a live() form inside a region', function (): void {
    Route::post('/contact', fn () => 'sent');

    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('contact')];
        }

        protected function regions(): array
        {
            return ['contact' => fn (): array => [Form::make('/contact')->schema([TextInput::make('email')->live()])]];
        }
    };

    expect(fn () => renderPrecognitionPage($page))
        ->toThrow(LogicException::class, 'The live() field "email" in the form validates through Precognition at POST /contact, ');
});
