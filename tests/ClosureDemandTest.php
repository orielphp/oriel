<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Support\ClosureDemand;

final class ClosureDemandUser extends Model {}

final class ClosureDemandInvokable
{
    public static function named(string $x): void {}
}

function demand(Closure $closure): ClosureDemand
{
    return ClosureDemand::of($closure);
}

describe('recordParameter', function (): void {
    it('matches the name whatever the type', function (): void {
        expect(demand(fn ($record) => 1)->recordParameter())->toBe('record')
            ->and(demand(fn (int $record) => 1)->recordParameter())->toBe('record');
    });

    it('matches a Model type under any name, a subclass and a nullable one', function (): void {
        expect(demand(fn (Model $row) => 1)->recordParameter())->toBe('row')
            ->and(demand(fn (ClosureDemandUser $user) => 1)->recordParameter())->toBe('user')
            ->and(demand(fn (?Model $row) => 1)->recordParameter())->toBe('row');
    });

    it('names the first asking parameter', function (): void {
        expect(demand(fn (string $a, $record, Model $row) => 1)->recordParameter())->toBe('record');
    });

    it('does not match a union, a builtin, a foreign class or no parameters', function (): void {
        expect(demand(fn (Model|string $row) => 1)->recordParameter())->toBeNull()
            ->and(demand(fn (string $row) => 1)->recordParameter())->toBeNull()
            ->and(demand(fn (stdClass $row) => 1)->recordParameter())->toBeNull()
            ->and(demand(fn () => 1)->recordParameter())->toBeNull();
    });

    it('reads a variadic by name, a static closure and a first class callable', function (): void {
        expect(demand(fn (...$record) => 1)->recordParameter())->toBe('record')
            ->and(demand(static fn ($record) => 1)->recordParameter())->toBe('record')
            ->and(demand(static function ($record): void {})->recordParameter())->toBe('record')
            ->and(demand(ClosureDemandInvokable::named(...))->recordParameter())->toBeNull()
            ->and(demand(strlen(...))->recordParameter())->toBeNull();
    });
});

describe('stateParameter', function (): void {
    it('matches state and rawState by name only', function (): void {
        expect(demand(fn ($state) => 1)->stateParameter())->toBe('state')
            ->and(demand(fn ($a, $rawState) => 1)->stateParameter())->toBe('rawState')
            ->and(demand(fn (string $other) => 1)->stateParameter())->toBeNull()
            ->and(demand(fn () => 1)->stateParameter())->toBeNull();
    });
});

describe('asksForGetOrSet', function (): void {
    it('matches get and set by name or type', function (): void {
        expect(demand(fn ($get) => 1)->asksForGetOrSet())->toBeTrue()
            ->and(demand(fn ($set) => 1)->asksForGetOrSet())->toBeTrue()
            ->and(demand(fn (Get $x) => 1)->asksForGetOrSet())->toBeTrue()
            ->and(demand(fn (Set $x) => 1)->asksForGetOrSet())->toBeTrue()
            ->and(demand(fn (?Set $x) => 1)->asksForGetOrSet())->toBeTrue();
    });

    it('does not match a union, other names or no parameters', function (): void {
        expect(demand(fn (Get|Set $x) => 1)->asksForGetOrSet())->toBeFalse()
            ->and(demand(fn ($record, $state) => 1)->asksForGetOrSet())->toBeFalse()
            ->and(demand(fn () => 1)->asksForGetOrSet())->toBeFalse();
    });
});

describe('asksForSet', function (): void {
    it('matches set by name or type but not get', function (): void {
        expect(demand(fn ($set) => 1)->asksForSet())->toBeTrue()
            ->and(demand(fn (Set $x) => 1)->asksForSet())->toBeTrue()
            ->and(demand(fn ($get) => 1)->asksForSet())->toBeFalse()
            ->and(demand(fn (Get $x) => 1)->asksForSet())->toBeFalse()
            ->and(demand(fn (Set|Get $x) => 1)->asksForSet())->toBeFalse();
    });
});

describe('asksForParent', function (): void {
    it('matches the two names and the MountedAction type', function (): void {
        expect(demand(fn ($parentAction) => 1)->asksForParent())->toBeTrue()
            ->and(demand(fn ($mountedActions) => 1)->asksForParent())->toBeTrue()
            ->and(demand(fn (MountedAction $x) => 1)->asksForParent())->toBeTrue()
            ->and(demand(fn (?MountedAction $x) => 1)->asksForParent())->toBeTrue()
            ->and(demand(fn (MountedAction|null|string $x) => 1)->asksForParent())->toBeFalse()
            ->and(demand(fn ($record) => 1)->asksForParent())->toBeFalse()
            ->and(demand(fn () => 1)->asksForParent())->toBeFalse();
    });
});

describe('operationArguments', function (): void {
    it('answers one argument per parameter when each is operation or context, none for none', function (): void {
        expect(demand(fn () => 1)->operationArguments('edit'))->toBe([])
            ->and(demand(fn ($operation) => 1)->operationArguments('edit'))->toBe(['edit'])
            ->and(demand(fn (string $context) => 1)->operationArguments('edit'))->toBe(['edit'])
            ->and(demand(fn ($operation, $context) => 1)->operationArguments('edit'))->toBe(['edit', 'edit']);
    });

    it('is null when any parameter is something else', function (): void {
        expect(demand(fn ($operation, $record) => 1)->operationArguments('edit'))->toBeNull()
            ->and(demand(fn ($get) => 1)->operationArguments('edit'))->toBeNull()
            ->and(demand(fn (...$args) => 1)->operationArguments('edit'))->toBeNull();
    });
});
