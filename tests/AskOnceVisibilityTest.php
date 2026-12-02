<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;

/*
 * Bundle 4, C2-03 and C2-05: a column's or a filter's visible() closure, and the table's state,
 * are answered once for a request however many rows and callers read them.
 */
class AovRow extends Model
{
    protected $table = 'aov_rows';

    protected $guarded = [];

    public $timestamps = false;
}

final class AovCounts
{
    /** @var array<string, int> closure runs by name */
    public static array $ran = [];

    public static function visible(string $name): Closure
    {
        return static function () use ($name): bool {
            self::$ran[$name] = (self::$ran[$name] ?? 0) + 1;

            return true;
        };
    }
}

class AovPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('rows')
                ->query(AovRow::query())
                ->defaultPaginationPageOption(25)
                ->columns([
                    TextColumn::make('name')->visible(AovCounts::visible('name')),
                    TextColumn::make('code')->hidden(static function (): bool {
                        AovCounts::$ran['code'] = (AovCounts::$ran['code'] ?? 0) + 1;

                        return false;
                    }),
                ])
                ->filters([Filter::make('active')->visible(AovCounts::visible('active'))->query(static fn ($query) => $query)]),
        ];
    }
}

beforeEach(function (): void {
    AovCounts::$ran = [];

    Schema::create('aov_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });

    AovRow::insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Row '.$id, 'code' => 'c'.$id], range(1, 25)));

    Page::route('aov', AovPage::class);
});

afterEach(fn () => Schema::dropIfExists('aov_rows'));

it('runs a column\'s and a filter\'s visibility closure once for a request, not once per row and read (C2-03)', function (): void {
    $table = $this->get('/aov', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props');

    // The positive control: both columns draw, 25 rows, and the filter is on the wire.
    expect(array_column($table['columns'], 'key'))->toBe(['name', 'code'])
        ->and($table['rows'])->toHaveCount(25)
        ->and(count($table['filters']))->toBe(1);

    expect(AovCounts::$ran)->toBe(['name' => 1, 'code' => 1, 'active' => 1]);
});

it('asks again once the condition is replaced or the reader changes, so a kept answer is never stale', function (): void {
    $column = TextColumn::make('name')->hidden(static fn (): bool => auth()->check());

    expect($column->isHidden())->toBeFalse();

    $this->actingAs(new User);

    expect($column->isHidden())->toBeTrue();

    $column->hidden(false);

    expect($column->isHidden())->toBeFalse();

    $filter = Filter::make('f')->visible(static fn (): bool => auth()->check());

    expect($filter->isVisible())->toBeTrue();

    auth()->logout();

    expect($filter->isVisible())->toBeFalse();
});
