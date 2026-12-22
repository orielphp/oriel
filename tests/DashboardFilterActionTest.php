<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersAction;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersForm;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\FilterAction;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Testing\CallsActions;

uses(CallsActions::class);

/*
 * v5's dashboard FilterAction: the same filters in a header modal. Apply visits the page with
 * `filters[...]` in the URL (a GET), as the live filters form does, and cancel changes nothing.
 */

class FilterActionPage extends Page
{
    use HasFiltersAction;
    use InteractsWithHeader;

    protected function getHeaderActions(): array
    {
        return [
            FilterAction::make()->schema([
                DatePicker::make('startDate')->required(),
                Select::make('statuses')->options(['new' => 'New', 'paid' => 'Paid'])->multiple(),
                Toggle::make('flag'),
            ]),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([Stat::make('Read', json_encode($this->filters, JSON_THROW_ON_ERROR))]);
    }
}

class FilterActionUnpersistedPage extends FilterActionPage
{
    #[Override]
    public function persistsFiltersInSession(): bool
    {
        return false;
    }
}

class FilterActionWithoutTraitPage extends Page
{
    use HasFiltersForm;
    use InteractsWithHeader;

    protected function getHeaderActions(): array
    {
        return [FilterAction::make()->schema([DatePicker::make('startDate')])];
    }

    protected function content(): array
    {
        return $this->withHeader([]);
    }
}

/** @return array<string, mixed> The drawn filter action. */
function filterActionNode(mixed $test, string $url): array
{
    $json = json_encode($test->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema'), JSON_THROW_ON_ERROR);
    $found = null;
    $walk = function (array $node) use (&$walk, &$found): void {
        if (($node['key'] ?? null) === 'filter') {
            $found = $node;
        }

        foreach ([...($node['children'] ?? []), ...array_merge(...array_values($node['slots'] ?? [[]]))] as $child) {
            $walk($child);
        }
    };
    $walk(json_decode($json, true));

    return $found ?? [];
}

/** What the page read as its filters, from its Stat. */
function filtersRead(mixed $test, string $url): mixed
{
    $json = json_encode($test->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope.schema'), JSON_THROW_ON_ERROR);
    preg_match('/"type":"stat".*?"value":"((?:[^"\\\\]|\\\\.)*)"/', $json, $m);

    return json_decode(stripslashes($m[1]), true);
}

beforeEach(function (): void {
    Page::route('fa', FilterActionPage::class);
    Page::route('fa-unpersisted', FilterActionUnpersistedPage::class);
    Page::route('fa-notrait', FilterActionWithoutTraitPage::class);
});

it('draws a Filters header action whose modal form holds the declared fields, filled from the current filters', function (): void {
    $node = filterActionNode($this, '/fa?filters[startDate]=2026-01-01&filters[statuses][]=paid');

    expect($node['props']['label'])->toBe('Filters')
        ->and($node['props']['icon'])->toBe('funnel')
        ->and($node['props']['modal']['prefill'])->toBe(['startDate' => '2026-01-01', 'statuses' => ['paid']])
        // Positive control: no filters, nothing prefilled.
        ->and(filterActionNode($this, '/fa-unpersisted')['props']['modal']['prefill'] ?? [])->toBeEmpty();
});

it('applies as a GET visit with filters[...] in the URL, keeping the rest of the query and the session', function (): void {
    $response = $this->callAction('/fa?sort=name', 'filter', ['startDate' => '2026-05-05', 'statuses' => ['paid', 'new']]);

    $response->assertRedirect('http://localhost/fa?'.http_build_query(['sort' => 'name', 'filters' => ['startDate' => '2026-05-05', 'statuses' => ['paid', 'new']]]));

    expect(filtersRead($this, '/fa'))->toBe(['startDate' => '2026-05-05', 'statuses' => ['paid', 'new']]);
});

it('keeps the filters out of the session on a page that opts out, and validates before applying', function (): void {
    $this->callAction('/fa-unpersisted', 'filter', ['startDate' => '2026-05-05'])->assertRedirect();

    expect(filtersRead($this, '/fa-unpersisted'))->toBeNull();

    $this->callAction('/fa', 'filter', ['statuses' => ['new']])->assertSessionHasErrors('startDate');
    expect(session()->has((new FilterActionPage)->getFiltersSessionKey()))->toBeFalse();
});

it('types a literal back so it survives the query string, and clears the filters on an empty apply', function (): void {
    $this->callAction('/fa', 'filter', ['startDate' => '2026-05-05', 'statuses' => []])->assertRedirect('http://localhost/fa?filters%5BstartDate%5D=2026-05-05');
});

it('refuses a page without HasFiltersAction rather than dropping the filters', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->callAction('/fa-notrait', 'filter', ['startDate' => '2026-05-05']))->toThrow(LogicException::class, 'HasFiltersAction');
});

it('replaces filters[...] already in the URL, and types a boolean as the literal HasFilters reads back', function (): void {
    $this->callAction('/fa?filters[old]=x', 'filter', ['startDate' => '2026-05-05', 'flag' => true])
        ->assertRedirect('http://localhost/fa?'.http_build_query(['filters' => ['startDate' => '2026-05-05', 'flag' => 'true']]));

    expect(filtersRead($this, '/fa'))->toBe(['startDate' => '2026-05-05', 'flag' => true]);
});
