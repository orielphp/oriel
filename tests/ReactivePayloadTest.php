<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\ReactivePayload;

function rpFrom(mixed $body): ?ReactivePayload
{
    return ReactivePayload::fromRequest(Request::create('/', 'POST', $body === null ? [] : [Page::REACTIVE_KEY => $body]));
}

it('reads no payload from a request without one, or with one that is not an array', function (mixed $body): void {
    expect(rpFrom($body))->toBeNull();
})->with([null, 'x', '']);

it('narrows each member once, keeping a malformed form apart from an absent one', function (): void {
    $payload = rpFrom([
        'state' => ['name' => 'Ada'],
        'updated' => 'name',
        Page::REACTIVE_ACTION_KEY => 'edit',
        Page::REACTIVE_FORM_KEY => '',
        Page::REACTIVE_RECORD_KEY => '7',
        Page::REACTIVE_MOUNTING_KEY => true,
        Page::REACTIVE_OPENING_KEY => ['a', 3, 'b'],
        Page::REACTIVE_OUTER_RECORDS_KEY => ['1', '2'],
        Page::REACTIVE_CALL_KEY => ['action' => 'clear', 'field' => 'items', 'item' => '2'],
    ]);

    expect($payload->state)->toBe(['name' => 'Ada'])
        ->and($payload->updated)->toBe('name')
        ->and($payload->action)->toBe('edit')
        ->and($payload->namesAction)->toBeTrue()
        ->and($payload->form)->toBe('')
        ->and($payload->formMalformed)->toBeFalse()
        ->and($payload->record)->toBe('7')
        ->and($payload->mounting)->toBeTrue()
        ->and($payload->opening)->toBe(['a', 'b'])
        ->and($payload->namesOuterRecords)->toBeTrue()
        ->and($payload->outerRecordsJson)->toBe('["1","2"]')
        ->and([$payload->callAction, $payload->callField, $payload->callItem])->toBe(['clear', 'items', 2])
        ->and(rpFrom([Page::REACTIVE_FORM_KEY => ['x']])->formMalformed)->toBeTrue()
        ->and(rpFrom([])->formMalformed)->toBeFalse();
});

it('reads a negative, fractional, non numeric or non scalar call item as none', function (mixed $item): void {
    expect(rpFrom([Page::REACTIVE_CALL_KEY => ['action' => 'a', 'item' => $item]])->callItem)->toBeNull();
})->with([-1, '-1', 1.5, [['1']], null, 'x']);

it('reads a state that is not an array as absent, and an empty action as none named', function (): void {
    $payload = rpFrom(['state' => 'x', Page::REACTIVE_ACTION_KEY => '']);

    expect($payload->state)->toBeNull()
        ->and($payload->action)->toBeNull()
        ->and($payload->namesAction)->toBeTrue();
});

it('parses the body once for every step of one request', function (): void {
    $request = Request::create('/', 'POST', [Page::REACTIVE_KEY => ['state' => ['name' => 'Ada']]]);
    $first = ReactivePayload::fromRequest($request);

    expect($first)->not->toBeNull()
        ->and(ReactivePayload::fromRequest($request))->toBe($first);
});
