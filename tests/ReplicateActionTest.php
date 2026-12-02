<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's ReplicateAction copies the record itself (ADR-0082 amendment of 2026-11-29, on ADR-0170):
 * excludeAttributes(), mutateRecordDataUsing(), beforeReplicaSaved(), afterReplicaSaved(), a form
 * filled from the record, successRedirectUrl() with the replica and the success notification.
 */

class RplOrder extends Model
{
    protected $table = 'rpl_orders';

    protected $fillable = ['number', 'total'];

    public $timestamps = false;
}

final class RplLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

class RplPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('orders')->query(RplOrder::query())->columns([TextColumn::make('number')])->recordActions([
                ReplicateAction::make()
                    ->excludeAttributes(['number'])
                    ->mutateRecordDataUsing(static fn (array $data): array => [...$data, 'total' => $data['total'].'.00'])
                    ->beforeReplicaSaved(static function (Model $replica, RplOrder $record): void {
                        RplLog::$log[] = ['before', $replica->exists, $record->getKey(), $replica->getAttribute('number')];
                        $replica->setAttribute('number', 'COPY-'.$record->getAttribute('total'));
                    })
                    ->afterReplicaSaved(static function (Model $replica): void {
                        RplLog::$log[] = ['after', $replica->exists];
                    })
                    ->successRedirectUrl(static fn (Model $replica): string => '/rpl/orders/'.$replica->getKey()),
                ReplicateAction::make()->key('replicate-form')
                    ->excludeAttributes(['number'])
                    ->schema([TextInput::make('number')->required(), TextInput::make('total')]),
            ]),
        ];
    }
}

/** @return array<string, mixed>|null */
function rplFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rplFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    RplLog::$log = [];

    Schema::create('rpl_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('number')->unique();
        $table->string('total');
    });

    RplOrder::insert([['id' => 1, 'number' => 'ORD-1', 'total' => '25']]);

    Page::route('rpl', RplPage::class);
    Notification::flashed();
});

it('copies the record itself with the excluded attributes left out and the mutated data, around its hooks', function (): void {
    $this->post('/rpl/'.Page::CALL_SEGMENT.'/replicate/1')->assertRedirect('/rpl/orders/2');

    expect(RplOrder::query()->find(2)?->only(['number', 'total']))->toBe(['number' => 'COPY-25', 'total' => '25.00'])
        ->and(RplLog::$log)->toBe([['before', false, 1, null], ['after', true]])
        ->and(array_column(Notification::flashed(), 'title'))->toBe(['Replicated']);
});

it('fills its form from the record without the excluded attributes, and saves the validated data on the copy', function (): void {
    $envelope = $this->get('/rpl', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $node = rplFind($envelope, 'replicate-form');

    expect($node['props']['action'])->toBe('/rpl/'.Page::CALL_SEGMENT.'/replicate-form/{key}')
        ->and($node['props']['record'])->toBe('{key}');

    // The row's modal is drawn on the round trip naming the row, its fields filled from the record.
    $scope = $this->post('/rpl/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'replicate-form', 'record' => '1']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(array_column(array_column($scope['children'], 'props'), 'default', 'name'))->toBe(['total' => '25']);

    $this->post('/rpl/'.Page::CALL_SEGMENT.'/replicate-form/1', ['number' => ''])->assertSessionHasErrors('number');
    expect(RplOrder::query()->count())->toBe(1);

    $this->post('/rpl/'.Page::CALL_SEGMENT.'/replicate-form/1', ['number' => 'ORD-2', 'total' => '30'])->assertRedirect();

    expect(RplOrder::query()->find(2)?->only(['number', 'total']))->toBe(['number' => 'ORD-2', 'total' => '30']);
});

it('keeps posting to an application\'s route when given one', function (): void {
    $node = ReplicateAction::make()->action('/orders/{key}/replicate')->toNode();

    expect($node['props']['action'])->toBe('/orders/{key}/replicate');
});

// v5's ReplicateAction heads its modal "Replicate :label" with getRecordTitle() and submits with "Replicate" (ReplicateAction.php setUp).
it('heads its modal with the record title and submits with Replicate, as v5 does', function (): void {
    Page::route('rpl-titled', RplTitledPage::class);

    $rows = $this->get('/rpl-titled', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props.rows');

    expect($rows[0]['_actionProps']['replicate']['modal']['heading'] ?? null)->toBe('Replicate ORD-1')
        ->and(json_decode((string) json_encode(ReplicateAction::make()->action('/r/{key}')->requiresConfirmation()->toNode()), true)['props']['modal']['submitLabel'] ?? null)->toBe('Replicate');
});

class RplTitledPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('orders')->query(RplOrder::query())->recordTitleAttribute('number')->columns([TextColumn::make('number')])
                ->recordActions([ReplicateAction::make()->requiresConfirmation()]),
        ];
    }
}

it('lets url() replace the preset\'s own copy, as every other preset allows', function (): void {
    $action = ReplicateAction::make()->url('/orders/{key}/copy');

    expect($action->toNode()['props']['url'] ?? null)->toBe('/orders/{key}/copy');
});
