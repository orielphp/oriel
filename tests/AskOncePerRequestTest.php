<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Bundle 4 of the code review: what a request asks twice, it asks once. Every proof here is a COUNT
 * of the calls the application's own code receives, red at the old count.
 */
class AokRow extends Model
{
    protected $table = 'aok_rows';

    protected $guarded = [];

    public $timestamps = false;
}

final class AokCounts
{
    /** @var list<string> each policy ask, as "ability:key" */
    public static array $asked = [];
}

class AokAuthPage extends Page
{
    protected function content(): array
    {
        $noop = static function (): void {};

        return [
            Table::make('rows')->query(AokRow::query())->columns([TextColumn::make('name')])->defaultPaginationPageOption(25)->recordActions([
                ActionGroup::make([
                    Action::make('One')->key('one')->authorize('aok-update')->authorizationMessage('Not yours')->authorizationTooltip()->action($noop),
                    Action::make('Two')->key('two')->authorize('aok-update')->authorizationMessage('Not yours')->authorizationTooltip()->action($noop),
                    Action::make('Three')->key('three')->authorize('aok-update')->authorizationMessage('Not yours')->authorizationTooltip()->action($noop),
                ]),
            ]),
        ];
    }
}

beforeEach(function (): void {
    AokCounts::$asked = [];

    Schema::create('aok_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    AokRow::insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Row '.$id], range(1, 25)));

    Gate::define('aok-update', static function (?User $user, AokRow $row): bool {
        AokCounts::$asked[] = 'aok-update:'.$row->getKey();

        return $row->getKey() !== 7;
    });

    Page::route('aok', AokAuthPage::class);
});

afterEach(fn () => Schema::dropIfExists('aok_rows'));

it('asks the Gate once per row for each of three grouped actions with an authorization and a tooltip (C3-06, X-10)', function (): void {
    $envelope = $this->actingAs(new User)->get('/aok', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    // Row 7 is drawn refused for all three, as the policy answers: the count changed no answer.
    $props = $envelope['schema']['children'][0]['props']['rows'][6]['_actionProps'] ?? [];

    expect($props)->toBe(array_fill_keys(['one', 'two', 'three'], ['disabled' => true, 'tooltip' => 'Not yours']));

    $perRow = array_count_values(AokCounts::$asked);

    expect(count(AokCounts::$asked))->toBe(75)
        ->and($perRow['aok-update:1'])->toBe(3);
});

it('asks again for a record whose attributes changed since the last ask, so a kept answer is never stale', function (): void {
    Gate::define('aok-draft', static fn (?User $user, AokRow $row): bool => $row->name === 'Draft');

    $row = new AokRow(['name' => 'Draft']);
    $action = Action::make('Publish')->authorize('aok-draft');
    $allowed = static fn (): bool => $action->record($row)->isAuthorized();

    expect($allowed())->toBeTrue();

    $row->name = 'Published';

    expect($allowed())->toBeFalse();
});
