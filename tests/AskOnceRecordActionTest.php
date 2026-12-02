<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Bundle 4, C2-08: the default record action asks the row action's visibility once per row.
 */
class AorRow extends Model
{
    protected $table = 'aor_rows';

    protected $guarded = [];

    public $timestamps = false;
}

final class AorCounts
{
    /** @var list<string> */
    public static array $asked = [];
}

class AorPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('rows')->query(AorRow::query())->columns([TextColumn::make('name')])->defaultPaginationPageOption(25)->defaultRecordAction()
                ->recordActions([
                    Action::make('View')->key('view')->visible(static function (AorRow $record): bool {
                        AorCounts::$asked[] = 'visible:'.$record->getKey();

                        return true;
                    })->action(static function (): void {}),
                ]),
        ];
    }
}

beforeEach(function (): void {
    AorCounts::$asked = [];

    Schema::create('aor_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    AorRow::insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Row '.$id], range(1, 25)));

    Page::route('aor', AorPage::class);
});

afterEach(fn () => Schema::dropIfExists('aor_rows'));

it('asks the visibility of the default record action once per row (C2-08)', function (): void {
    $rows = $this->get('/aor', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props.rows');

    // The positive control: the row click still fires the action.
    expect($rows[0]['_recordAction'])->toBe('view')
        ->and(count(AorCounts::$asked))->toBe(25);
});
