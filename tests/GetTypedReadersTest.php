<?php

declare(strict_types=1);

use Carbon\CarbonInterface;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Support\FormState;

enum GetTypedReadersStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}

enum GetTypedReadersPriority: int
{
    case Low = 1;
    case High = 2;
}

/** @param  array<string, mixed>  $state */
function typedGet(array $state, string $prefix = ''): Get
{
    return new Get(FormState::make($state), $prefix);
}

it('reads a value as a string, an integer, a float or a boolean, casting as v5 does', function () {
    $get = typedGet(['quantity' => '3', 'price' => '9.5', 'active' => '1', 'code' => 42]);

    expect($get->string('code'))->toBe('42')
        ->and($get->integer('quantity'))->toBe(3)
        ->and($get->float('price'))->toBe(9.5)
        ->and($get->boolean('active'))->toBeTrue()
        ->and($get->integer('missing'))->toBe(0)
        ->and($get->string('missing'))->toBe('')
        ->and($get->float('missing'))->toBe(0.0)
        ->and($get->boolean('missing'))->toBeFalse();
});

it('reads a blank value as null when asked to be nullable, and a filled one as cast', function () {
    $get = typedGet(['empty' => '', 'quantity' => '0', 'spaces' => '  ']);

    expect($get->string('empty', isNullable: true))->toBeNull()
        ->and($get->string('spaces', isNullable: true))->toBeNull()
        ->and($get->integer('empty', isNullable: true))->toBeNull()
        ->and($get->float('missing', isNullable: true))->toBeNull()
        ->and($get->boolean('missing', isNullable: true))->toBeNull()
        ->and($get->date('missing', isNullable: true))->toBeNull()
        ->and($get->enum('missing', GetTypedReadersStatus::class, isNullable: true))->toBeNull()
        // '0' is filled to Laravel's blank(), so it is read, not nulled.
        ->and($get->integer('quantity', isNullable: true))->toBe(0);
});

it('reads an array, an empty one for a missing value and null for a non array when nullable', function () {
    $get = typedGet(['tags' => ['a', 'b'], 'name' => 'Ada']);

    expect($get->array('tags'))->toBe(['a', 'b'])
        ->and($get->array('missing'))->toBe([])
        ->and($get->array('name'))->toBe(['Ada'])
        ->and($get->array('name', isNullable: true))->toBeNull()
        ->and($get->array('tags', isNullable: true))->toBe(['a', 'b']);
});

it('reads a date as Carbon', function () {
    $date = typedGet(['starts' => '2026-11-28 10:30:00'])->date('starts');

    expect($date)->toBeInstanceOf(CarbonInterface::class)
        ->and($date->toDateTimeString())->toBe('2026-11-28 10:30:00');
});

it('reads an enum from its backing value, either backing type, and passes an enum through', function () {
    $get = typedGet(['status' => 'published', 'priority' => '2', 'unknown' => 'archived', 'case' => GetTypedReadersStatus::Draft]);

    expect($get->enum('status', GetTypedReadersStatus::class))->toBe(GetTypedReadersStatus::Published)
        ->and($get->enum('priority', GetTypedReadersPriority::class))->toBe(GetTypedReadersPriority::High)
        ->and($get->enum('unknown', GetTypedReadersStatus::class))->toBeNull()
        ->and($get->enum('case', GetTypedReadersStatus::class))->toBe(GetTypedReadersStatus::Draft);
});

it('tells filled from blank as Laravel does', function () {
    $get = typedGet(['name' => 'Ada', 'empty' => '', 'zero' => '0']);

    expect($get->filled('name'))->toBeTrue()
        ->and($get->filled('zero'))->toBeTrue()
        ->and($get->filled('empty'))->toBeFalse()
        ->and($get->blank('empty'))->toBeTrue()
        ->and($get->blank('missing'))->toBeTrue()
        ->and($get->blank('name'))->toBeFalse();
});

it('resolves a typed read relative to the row, and absolute when asked', function () {
    $get = typedGet(['mode' => 'top', 'lines.0.hours' => '7'], 'lines.0');

    expect($get->integer('hours'))->toBe(7)
        ->and($get->string('mode', isAbsolute: true))->toBe('top')
        ->and($get->string('/mode'))->toBe('top');
});
