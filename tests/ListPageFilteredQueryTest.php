<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's HasRecords::getFilteredTableQuery() on a list page, what a header widget reads
 * (InteractsWithPageTable): the page's own table, searched and filtered by the request. The table is
 * built once per request however many stats ask, and by the page's own content as well.
 */
class LfqItem extends Model
{
    protected $table = 'lfq_items';

    protected $guarded = [];

    public $timestamps = false;
}

class LfqResource extends Resource
{
    public static int $tableBuilds = 0;

    protected static ?string $model = LfqItem::class;

    protected static ?string $slug = 'lfq-items';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        self::$tableBuilds++;

        return $table->query(LfqItem::query())->columns([TextColumn::make('name')->searchable()]);
    }

    public static function getPages(): array
    {
        return ['index' => LfqList::class];
    }
}

class LfqList extends ListRecords
{
    protected static ?string $resource = LfqResource::class;

    /** @return array<Component> */
    protected function getHeaderWidgets(): array
    {
        return [
            Stat::make('Matching', fn (): int => $this->getFilteredTableQuery()?->count() ?? -1)->lazyLoaded(false),
            Stat::make('Ada', fn (): int => $this->getFilteredTableQuery()?->where('name', 'Ada')->count() ?? -1)->lazyLoaded(false),
            Stat::make('Matching again', fn (): int => $this->getFilteredTableQuery()?->count() ?? -1)->lazyLoaded(false),
        ];
    }
}

beforeEach(function (): void {
    Schema::create('lfq_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    LfqItem::insert([['name' => 'Ada'], ['name' => 'Adam'], ['name' => 'Grace']]);
    LfqResource::$tableBuilds = 0;
    LfqResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('lfq_items');
});

/** @return list<string> the stat values, in order */
function lfqStats(string $url): array
{
    $json = json_encode(test()->get($url, ['X-Inertia' => 'true'])->assertOk()->json('props.envelope'), JSON_THROW_ON_ERROR);
    preg_match_all('/"value":"?(\d+)"?/', $json, $matches);

    return $matches[1];
}

it('answers a header stat from the page\'s own filtered table query, searched by the request', function (): void {
    expect(lfqStats('/lfq-items'))->toBe(['3', '1', '3'])
        ->and(lfqStats('/lfq-items?search=Ad'))->toBe(['2', '1', '2']);
});

it('builds the resource table once per request however many stats ask for its query', function (): void {
    lfqStats('/lfq-items');

    expect(LfqResource::$tableBuilds)->toBe(1);
});
