<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Testing\SchemaAssertions;
use PHPUnit\Framework\AssertionFailedError;

class SarOrdersPage extends Page
{
    protected function content(): array
    {
        return [
            Heading::make('Orders overview')->key('title'),
            Table::make('orders')
                ->records([['_key' => '1', 'reference' => 'ORD-1'], ['_key' => '2', 'reference' => 'ORD-2']])
                ->columns([TextColumn::make('reference')]),
        ];
    }
}

beforeEach(function (): void {
    // A full page load renders the app's root view, which testbench does not ship.
    $this->sarViews = sys_get_temp_dir().'/oriel-sar-'.bin2hex(random_bytes(4));
    mkdir($this->sarViews);
    file_put_contents($this->sarViews.'/app.blade.php', '<div id="app" data-page="{{ json_encode($page) }}"></div>');
    View::addLocation($this->sarViews);

    Page::route('sar-orders', SarOrdersPage::class);
    Route::get('/sar-plain', fn (): string => 'not a page');
});

afterEach(function (): void {
    unlink($this->sarViews.'/app.blade.php');
    rmdir($this->sarViews);
});

dataset('sarVisits', [
    'an X-Inertia visit' => [['X-Inertia' => 'true', 'X-Inertia-Version' => '1']],
    'a full page load' => [[]],
]);

it('reads every helper off the response of an Oriel page', function (array $headers): void {
    $response = $this->get('/sar-orders', $headers)->assertOk();

    SchemaAssertions::assertSchemaComponentExists($response, 'title');
    SchemaAssertions::assertSchemaComponentDoesNotExist($response, 'users');
    expect(SchemaAssertions::schemaComponentsOfType($response, 'table'))->toHaveCount(1);

    SchemaAssertions::assertCanSeeTableRecords($response, ['1', '2']);
    SchemaAssertions::assertCanNotSeeTableRecords($response, ['3']);
    SchemaAssertions::assertCountTableRecords($response, 2);
    SchemaAssertions::assertTableColumnExists($response, 'reference');
    SchemaAssertions::assertTableColumnDoesNotExist($response, 'name');
    SchemaAssertions::assertTableColumnStateSet($response, 'reference', 'ORD-2', '2');
    SchemaAssertions::assertTableColumnStateNotSet($response, 'reference', 'ORD-1', '2');

    SchemaAssertions::assertSchemaSeeText($response, ['Orders overview', 'ORD-1']);
    SchemaAssertions::assertSchemaDontSeeText($response, 'ORD-3');
    SchemaAssertions::assertSchemaSeeTextInOrder($response, ['Orders overview', 'ORD-1', 'ORD-2']);
})->with('sarVisits');

it('fails clearly on a response that is not an Oriel page', function (): void {
    $plain = $this->get('/sar-plain')->assertOk();

    expect(fn () => SchemaAssertions::assertSchemaSeeText($plain, 'x'))
        ->toThrow(AssertionFailedError::class, 'the response is an Oriel page')
        ->and(fn () => SchemaAssertions::assertCountTableRecords($plain, 0))
        ->toThrow(AssertionFailedError::class, 'the response is an Oriel page');
});

it('fails clearly on a partial reload that does not ask for the envelope', function (): void {
    $response = $this->get('/sar-orders', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => 'title'])->assertOk();

    expect(fn () => SchemaAssertions::assertSchemaComponentExists($response, 'title'))
        ->toThrow(AssertionFailedError::class, 'the response is an Oriel page');
});
