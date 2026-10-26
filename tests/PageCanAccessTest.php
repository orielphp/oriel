<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's Page::canAccess(), asked on the page's GET and on both endpoints Page::route() registers. A
 * re-evaluation re-renders the page's content over POST, so a host whose authorizer reads the HTTP
 * verb (POST as create) would otherwise authorize a read as a write.
 */

final class CaReader
{
    /** @var list<string> */
    public static array $abilities = [];
}

class CaLedgerPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('ledger')
                ->columns([TextColumn::make('line')])
                ->records([['_key' => '1', 'line' => 'Secret ledger line']]),
            Form::make()->key('lookup')->action('/ca/lookup')->schema([
                Select::make('account')->live()->searchable()->getSearchResultsUsing(fn (): array => ['a' => 'Secret account']),
            ]),
        ];
    }
}

final class CaGuardedLedgerPage extends CaLedgerPage
{
    public static function canAccess(): bool
    {
        return in_array('view', CaReader::$abilities, true);
    }
}

beforeEach(function (): void {
    CaReader::$abilities = [];

    // The trial consumer's VerbAuthorizer: the verb names the ability, GET view and POST create.
    Route::aliasMiddleware('verb-authorizer', function (Request $request, Closure $next): mixed {
        $ability = $request->isMethod('GET') ? 'view' : 'create';
        abort_unless(in_array($ability, CaReader::$abilities, true), 403);

        return $next($request);
    });

    Page::route('ca-open', CaLedgerPage::class)->middleware('verb-authorizer');
    Page::route('ca-guarded', CaGuardedLedgerPage::class)->middleware('verb-authorizer');
});

function caReevaluate(mixed $test, string $uri): mixed
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'form' => 'lookup']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
    ]);
}

it('refuses a reader who may create but not view on the re-render, as on the page', function (): void {
    CaReader::$abilities = ['create'];

    $this->get('/ca-guarded')->assertForbidden();
    caReevaluate($this, '/ca-guarded')->assertForbidden();
    $this->getJson('/ca-guarded/'.Page::OPTIONS_SEGMENT.'/account?search=Sec')->assertForbidden();
    $this->postJson('/ca-guarded/'.Page::COLUMNS_SEGMENT.'/ledger', ['columns' => ['order' => [], 'hidden' => []]])->assertForbidden();
});

it('lets a reader who may view and create re-render and search', function (): void {
    CaReader::$abilities = ['view', 'create'];

    $this->get('/ca-guarded', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->assertSee('Secret ledger line');
    caReevaluate($this, '/ca-guarded')->assertOk();
    $this->getJson('/ca-guarded/'.Page::OPTIONS_SEGMENT.'/account?search=Sec')->assertOk()->assertSee('Secret account');
});

it('lets every reader through by default, leaving the host middleware to decide', function (): void {
    CaReader::$abilities = ['create'];

    $this->get('/ca-open')->assertForbidden();
    caReevaluate($this, '/ca-open')->assertOk()->assertSee('Secret ledger line');
});

it('registers the page under a route group that prefixes a namespace to string actions', function (): void {
    CaReader::$abilities = ['view', 'create'];

    Route::group(['namespace' => 'App\\Http\\Controllers'], function (): void {
        Page::route('ca-namespaced', CaLedgerPage::class)->middleware('verb-authorizer');
    });

    $this->get('/ca-namespaced', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->assertSee('Secret ledger line');
    caReevaluate($this, '/ca-namespaced')->assertOk();
});
