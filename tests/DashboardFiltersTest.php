<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersForm;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Envelope;

/*
 * v5's dashboard filters form (ADR-0161 member 1): `filters[...]` in the URL, kept in the session,
 * read by the page as `$this->filters`, drawn as a live GET form.
 */

const DASH_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

class DashFiltersPage extends Page
{
    use HasFiltersForm;

    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            DatePicker::make('startDate')->label('Start date'),
            Select::make('statuses')->label('Status')->options(['new' => 'New', 'paid' => 'Paid'])->multiple(),
            Select::make('tag')->label('Tag')->searchable()->getSearchResultsUsing(fn (): array => ['read' => json_encode($this->filters, JSON_THROW_ON_ERROR)]),
        ]);
    }

    protected function content(): array
    {
        return [
            $this->getFiltersForm(),
            Stat::make('Read', json_encode($this->filters, JSON_THROW_ON_ERROR)),
        ];
    }
}

class DashUnpersistedPage extends DashFiltersPage
{
    #[Override]
    public function persistsFiltersInSession(): bool
    {
        return false;
    }
}

/** @return array{form: array<string, mixed>, read: mixed} */
function dashVisit(mixed $test, string $url): array
{
    $content = $test->get($url, DASH_INERTIA)->assertOk()->json('props.envelope.schema.children');

    return ['form' => $content[0], 'read' => json_decode($content[1]['props']['value'], true)];
}

class DashColumnsPage extends DashFiltersPage
{
    /** @var list<mixed> */
    public static array $saved = [];

    protected function content(): array
    {
        return [
            Table::make('members')->columns([TextColumn::make('name'), TextColumn::make('plan')->toggleable()])->reorderableColumns()->records([['_key' => '1', 'name' => 'Ada', 'plan' => 'Pro']])
                ->persistColumnsUsing(fn (): null => null, function (): void {
                    self::$saved[] = $this->filters;
                }),
        ];
    }
}

beforeEach(function (): void {
    Page::route('dash', DashFiltersPage::class);
    Page::route('dash-unpersisted', DashUnpersistedPage::class);
});

it('reads filters[...] from the URL into $this->filters, typed back from the query string literals', function (): void {
    expect(dashVisit($this, '/dash?filters[startDate]=2026-01-01&filters[statuses][]=new&filters[flag]=true&filters[none]=null&sort=name')['read'])
        ->toBe(['startDate' => '2026-01-01', 'statuses' => ['new'], 'flag' => true, 'none' => null])
        // The positive control's pair: no filters reads null.
        ->and(dashVisit($this, '/dash-unpersisted')['read'])->toBeNull();
});

it('draws the filters form as a live GET form under filters, filled from them, to the page with the rest of its query', function (): void {
    $form = dashVisit($this, '/dash?filters[startDate]=2026-01-01&filters[statuses][]=paid&sort=name')['form'];

    expect($form['props'])->toMatchArray(['method' => 'get', 'live' => true, 'statePath' => 'filters', 'action' => 'http://localhost/dash?sort=name'])
        ->and($form['children'][0]['props']['default'])->toBe('2026-01-01')
        ->and($form['children'][1]['props']['default'])->toBe(['paid']);
});

it('keeps the filters in the session for a visit whose URL carries none, unless the page opts out', function (): void {
    dashVisit($this, '/dash?filters[startDate]=2026-02-02');

    expect(dashVisit($this, '/dash')['read'])->toBe(['startDate' => '2026-02-02'])
        // The URL wins over the session.
        ->and(dashVisit($this, '/dash?filters[startDate]=2026-03-03')['read'])->toBe(['startDate' => '2026-03-03'])
        ->and(dashVisit($this, '/dash')['read'])->toBe(['startDate' => '2026-03-03']);

    dashVisit($this, '/dash-unpersisted?filters[startDate]=2026-02-02');

    expect(dashVisit($this, '/dash-unpersisted')['read'])->toBeNull();
});

it('refuses live() and statePath() on a form that is not a GET form', function (string $setter): void {
    $form = Form::make('/save')->{$setter}(...($setter === 'live' ? [] : ['filters']));

    expect(fn () => Envelope::make($form)->toArray())->toThrow(LogicException::class, 'only with method(\'get\')');
})->with(['live', 'statePath']);

it('refuses a filter value its field cannot hold, and keeps the session\'s filters rather than that value', function (): void {
    dashVisit($this, '/dash?filters[statuses][]=paid');

    $this->get('/dash?filters[statuses]=paid', DASH_INERTIA)->assertSessionHasErrors('statuses');

    expect(dashVisit($this, '/dash')['read'])->toBe(['statuses' => ['paid']]);
});

it('reads the filters on the page\'s options route, as on its visit', function (): void {
    dashVisit($this, '/dash?filters[startDate]=2026-04-04');

    expect($this->getJson('/dash/'.Page::OPTIONS_SEGMENT.'/tag?search=r')->assertOk()->json('0.label'))->toBe('{"startDate":"2026-04-04"}');
});

it('reads the filters on the page\'s columns route, as on its visit', function (): void {
    Page::route('dash-columns', DashColumnsPage::class);
    DashColumnsPage::$saved = [];

    $this->get('/dash-columns?filters[startDate]=2026-04-04', DASH_INERTIA)->assertOk();
    $this->postJson('/dash-columns/'.Page::COLUMNS_SEGMENT.'/members', ['columns' => ['order' => ['plan', 'name'], 'hidden' => []]])->assertNoContent();

    expect(DashColumnsPage::$saved)->toBe([['startDate' => '2026-04-04']]);
});

it('takes live() under v5\'s signature, refusing the onBlur and debounce a form cannot honour rather than reading them as the condition', function (): void {
    $get = fn (): Form => Form::make('/dash')->method('get');

    expect(fn () => $get()->live(true))->toThrow(InvalidArgumentException::class, 'onBlur')
        ->and(fn () => $get()->live(debounce: 500))->toThrow(InvalidArgumentException::class, 'debounce')
        ->and(Envelope::make($get()->live(condition: fn (): bool => false))->toArray()['schema']['props'])->not->toHaveKey('live')
        ->and(Envelope::make(Form::make('/save')->live(condition: false))->toArray()['schema']['props'])->not->toHaveKey('live')
        ->and(Envelope::make($get()->live())->toArray()['schema']['props'])->toHaveKey('live', true);
});

it('keeps a filter the reader cleared, which the form sends as an empty value since a query string cannot carry an empty list', function (): void {
    dashVisit($this, '/dash?filters[statuses][]=paid');

    $cleared = dashVisit($this, '/dash?filters[statuses]=');

    expect($cleared['read'])->toBe(['statuses' => null])
        ->and($cleared['form']['children'][1]['props'])->not->toHaveKey('default')
        // Kept for the next visit whose URL carries none, as v5's updatedFilters() keeps it.
        ->and(dashVisit($this, '/dash')['read'])->toBe(['statuses' => null]);
});
