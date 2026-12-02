<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Filters\Filter;

/*
 * Bundle 4, integrator check: one builder object read by two requests in one process (a worker, a
 * test) or by two readers, or for two records, never gets the answer of the other.
 */
class AcrRow extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}

function acrUser(int $id): User
{
    $user = new User;
    $user->id = $id;

    return $user;
}

function acrNewRequest(string $query = ''): void
{
    app()->instance('request', Request::create('/x'.$query));
}

it('answers a Gate ask for the reader and the record of THIS ask, on one action across requests', function (): void {
    Gate::define('acr-edit', static fn (User $user, AcrRow $row): bool => $user->id === $row->owner);

    $mine = new AcrRow(['owner' => 1]);
    $other = new AcrRow(['owner' => 2]);
    $action = Action::make('Edit')->authorize('acr-edit');

    $this->actingAs(acrUser(1));
    expect($action->record($mine)->isAuthorized())->toBeTrue()
        ->and($action->record($other)->isAuthorized())->toBeFalse()
        ->and($action->record($mine)->isAuthorized())->toBeTrue();

    // Same request, another reader.
    $this->actingAs(acrUser(2));
    expect($action->record($mine)->isAuthorized())->toBeFalse()
        ->and($action->record($other)->isAuthorized())->toBeTrue();

    // Another request, the same reader, the policy now reading something else: asked again.
    $flag = true;
    Gate::define('acr-flag', static function () use (&$flag): bool {
        return $flag;
    });
    $gated = Action::make('Flag')->authorize('acr-flag');
    expect($gated->record($mine)->isAuthorized())->toBeTrue();
    $flag = false;
    acrNewRequest();
    expect($gated->record($mine)->isAuthorized())->toBeFalse();
});

it('does not hand a column, a filter or a row action the answer of an earlier request', function (): void {
    $column = TextColumn::make('name')->hidden(static fn (): bool => request()->has('hide'));
    $filter = Filter::make('f')->visible(static fn (): bool => request()->has('show'));
    $row = new AcrRow(['id' => 1]);
    $action = Action::make('A')->key('a')->visible(static fn (AcrRow $record): bool => request()->has('show'))->askedPerRow();
    $asRow = static fn (): bool => $action->isVisibleForRecord($row);

    acrNewRequest();
    expect($column->isHidden())->toBeFalse()->and($filter->isVisible())->toBeFalse()->and($asRow())->toBeFalse();
    acrNewRequest('?hide=1&show=1');
    expect($column->isHidden())->toBeTrue()->and($filter->isVisible())->toBeTrue()->and($asRow())->toBeTrue();

    acrNewRequest();
    expect($column->isHidden())->toBeFalse()->and($filter->isVisible())->toBeFalse()->and($asRow())->toBeFalse();
});
