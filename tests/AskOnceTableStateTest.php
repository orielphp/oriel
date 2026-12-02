<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Filters\Filter;

/*
 * Bundle 4, C2-05: the table's state and its filters are resolved once for a request, however many
 * callers a render has.
 */
class AosRow extends Model
{
    protected $table = 'aos_rows';

    protected $guarded = [];

    public $timestamps = false;
}

final class AosCounts
{
    public static int $labelled = 0;
}

class AosPage extends Page
{
    protected function table(): Table
    {
        return Table::make('rows')
            ->query(AosRow::query())
            ->columns([TextColumn::make('name')])
            ->filters([
                Filter::make('range')
                    ->schema([TextInput::make('from')->label(static function (): string {
                        AosCounts::$labelled++;

                        return 'From';
                    })])
                    ->query(static fn ($query, array $data) => $query->where('id', '>=', (int) ($data['from'] ?? 0))),
            ]);
    }

    protected function content(): array
    {
        return [$this->table()];
    }
}

class AosViewPage extends AosPage
{
    protected function content(): array
    {
        return [$this->table()->savedViews([SavedView::make('from-four', 'From four')->default()->parameters(['filter' => ['range' => ['from' => '4']]])])];
    }
}

beforeEach(function (): void {
    AosCounts::$labelled = 0;

    Schema::create('aos_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    AosRow::insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Row '.$id], range(1, 10)));

    Page::route('aos', AosPage::class);
    Page::route('aos-views', AosViewPage::class);
});

afterEach(fn () => Schema::dropIfExists('aos_rows'));

it('resolves the filters of a render once, however many readers the render has (C2-05)', function (): void {
    $table = $this->get('/aos?filter[range][from]=4', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props');

    // The positive control: the filter's value reached the query.
    expect(array_column($table['rows'], '_key'))->toBe(['4', '5', '6', '7', '8', '9', '10']);

    // Two node builds of the filter's schema, the control's and the state's parse (a node build
    // reads a label twice). It was three builds, one per reader of the filters.
    expect(AosCounts::$labelled)->toBeLessThanOrEqual(4);
});

it('expands a default saved view that carries filters once for a render (C2-05)', function (): void {
    $table = $this->get('/aos-views', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props');

    // The positive control: the view's filter reached the query.
    expect(array_column($table['rows'], '_key'))->toBe(['4', '5', '6', '7', '8', '9', '10']);

    // The view's own expansion parsed the schema, and the control and the query reused it.
    expect(AosCounts::$labelled)->toBeLessThanOrEqual(4);
});
