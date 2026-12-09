<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Testing\SchemaAssertions;
use PHPUnit\Framework\AssertionFailedError;

class SarRegionsPage extends Page
{
    protected function content(): array
    {
        return [
            Heading::make('Dashboard')->key('title'),
            Section::make('Tasks')->schema([Region::make('tasks')]),
            Region::make('summary'),
            Region::make('later'),
        ];
    }

    protected function regions(): array
    {
        return [
            'tasks' => fn (): array => [
                Table::make('tasks-table')
                    ->queryStringIdentifier('tasks')
                    ->records([['_key' => 't1', 'title' => 'Write the ADR']])
                    ->columns([TextColumn::make('title')]),
            ],
            'summary' => fn (): array => [Text::make('Three tasks open')->key('summary-text')],
            'later' => DeferredRegion::make(fn (): array => [Text::make('Loaded later')]),
        ];
    }
}

beforeEach(function (): void {
    $this->sarViews = sys_get_temp_dir().'/oriel-sarr-'.bin2hex(random_bytes(4));
    mkdir($this->sarViews);
    file_put_contents($this->sarViews.'/app.blade.php', '<div id="app" data-page="{{ json_encode($page) }}"></div>');
    View::addLocation($this->sarViews);

    Page::route('sar-regions', SarRegionsPage::class);
});

afterEach(function (): void {
    unlink($this->sarViews.'/app.blade.php');
    rmdir($this->sarViews);
});

function sarPartial(string ...$only): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => implode(',', $only)];
}

dataset('sarRegionVisits', [
    'an X-Inertia visit' => [['X-Inertia' => 'true', 'X-Inertia-Version' => '1']],
    'a full page load' => [[]],
]);

it('reads the regions a full response carries with the envelope', function (array $headers): void {
    $response = $this->get('/sar-regions', $headers)->assertOk();

    SchemaAssertions::assertSchemaSeeText($response, ['Dashboard', 'Write the ADR', 'Three tasks open']);
    SchemaAssertions::assertSchemaSeeTextInOrder($response, ['Dashboard', 'Write the ADR', 'Three tasks open']);
    SchemaAssertions::assertCountTableRecords($response, 1);
    SchemaAssertions::assertCanSeeTableRecords($response, ['t1']);
    SchemaAssertions::assertTableColumnStateSet($response, 'title', 'Write the ADR', 't1');
    SchemaAssertions::assertSchemaComponentExists($response, 'summary-text');
    expect(SchemaAssertions::schemaComponentsOfType($response, 'table'))->toHaveCount(1)
        ->and(SchemaAssertions::schemaComponentNames($response))->toContain('summary-text');
})->with('sarRegionVisits');

it('does not see text of a region the response does not carry', function (): void {
    $response = $this->get('/sar-regions', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    // The deferred region is advertised, not sent.
    SchemaAssertions::assertSchemaDontSeeText($response, 'Loaded later');
    SchemaAssertions::assertSchemaDontSeeText($response, 'Not on this page');
});

it('reads a partial reload that carries only regions', function (): void {
    $response = $this->get('/sar-regions', sarPartial('regions.tasks', 'regions.later'))->assertOk();

    SchemaAssertions::assertSchemaSeeText($response, ['Write the ADR', 'Loaded later']);
    SchemaAssertions::assertCountTableRecords($response, 1);
    SchemaAssertions::assertTableColumnExists($response, 'title');

    // Falsifier: the region it did not ask for, and the envelope it did not ask for, are not seen.
    SchemaAssertions::assertSchemaDontSeeText($response, ['Three tasks open', 'Dashboard']);
    SchemaAssertions::assertSchemaComponentDoesNotExist($response, 'summary-text');
});

it('scopes an assertion to one region by passing the region', function (): void {
    $response = $this->get('/sar-regions', sarPartial('regions.summary', 'regions.later', 'envelope'))->assertOk();

    $summary = SchemaAssertions::schemaComponent($response, 'summary');

    SchemaAssertions::assertSchemaSeeText($summary, 'Three tasks open');
    SchemaAssertions::assertSchemaDontSeeText($summary, 'Loaded later');
    SchemaAssertions::assertSchemaSeeText(SchemaAssertions::schemaComponent($response, 'later'), 'Loaded later');
});

it('fails on a partial reload that carries neither envelope nor regions', function (): void {
    $response = $this->get('/sar-regions', sarPartial('title'))->assertOk();

    expect(fn () => SchemaAssertions::assertSchemaSeeText($response, 'x'))
        ->toThrow(AssertionFailedError::class, 'the response is an Oriel page');
});

it('keeps a region that has no placeholder in the carried envelope', function (): void {
    // Page refuses a declared region it never places, so the response is built by hand.
    $response = TestResponse::fromBaseResponse(response()->json(['props' => [
        'envelope' => ['schema' => ['type' => 'heading', 'props' => ['content' => 'Only content']]],
        'regions' => ['orphan' => [['type' => 'text', 'props' => ['content' => 'Drawn nowhere yet']]], '_oriel' => true],
    ]], 200, ['X-Inertia' => 'true']));

    SchemaAssertions::assertSchemaSeeTextInOrder($response, ['Only content', 'Drawn nowhere yet']);
    SchemaAssertions::assertSchemaSeeText(SchemaAssertions::schemaComponent($response, 'orphan'), 'Drawn nowhere yet');
});
