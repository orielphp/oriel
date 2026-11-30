<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

/**
 * v5's records() table hands each row action its array row as `$record`
 * (`tables/src/Table/Concerns/HasRecords.php`, the array record of a custom data table).
 */
it('hands a records() table\'s row closures the array row as $record', function (): void {
    $table = Table::make('trees')
        ->records([['_key' => 'a', 'name' => 'Alder', 'locked' => true], ['_key' => 'b', 'name' => 'Birch', 'locked' => false]])
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Open')->key('open')
                ->hidden(fn (array $record): bool => $record['locked'])
                ->label(fn (array $record): string => 'Open '.$record['name']),
        ]);

    $rows = $table->toNode()['props']['rows'];

    expect($rows[0]['_hiddenActions'] ?? [])->toBe(['open'])
        ->and($rows[1])->not->toHaveKey('_hiddenActions')
        ->and($rows[1]['_actionProps']['open']['label'])->toBe('Open Birch');
});

final class RecordsRowLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

class RecordsRowPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('trees')
                ->records(fn (): array => [['_key' => 'a', 'name' => 'Alder', 'locked' => true], ['_key' => 'b', 'name' => 'Birch', 'locked' => false]])
                ->columns([TextColumn::make('name')])
                ->recordActions([
                    Action::make('Fell')->key('fell')
                        ->hidden(fn (array $record): bool => $record['locked'])
                        ->action(static function (array $record): void {
                            RecordsRowLog::$log[] = $record['name'];
                        }),
                ]),
        ];
    }
}

it('runs a records() table\'s row closure on the call route with the array row as $record', function (): void {
    RecordsRowLog::$log = [];
    Route::middleware('web')->group(fn () => Page::route('records-rows', RecordsRowPage::class));

    $this->post('/records-rows/'.Page::CALL_SEGMENT.'/fell/b')->assertRedirect();
    // The row hides the action, and a key no row carries is no row.
    $this->post('/records-rows/'.Page::CALL_SEGMENT.'/fell/a')->assertNotFound();
    $this->post('/records-rows/'.Page::CALL_SEGMENT.'/fell/z')->assertNotFound();

    expect(RecordsRowLog::$log)->toBe(['Birch']);
});
