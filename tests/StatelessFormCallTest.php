<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * A page form action and an item action post their form's state (ADR-0172). A crafted call that
 * posts none, or posts it malformed, reads an empty state as the reactive endpoint reads one
 * (Page::reactivePayloadScopes()), never a 500 from a closure asking for `$get`.
 */
final class SfcLog
{
    /** @var list<mixed> */
    public static array $ran = [];
}

class SfcPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/sfc/save')->key('sfc')->schema([
                Section::make('Head')->headerActions([
                    Action::make('Echo')->key('echo')->action(static function (Get $get): void {
                        SfcLog::$ran[] = $get('name');
                    }),
                ])->schema([
                    TextInput::make('name'),
                    Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
                        Action::make('Ping')->key('ping')->action(static function (Get $get): void {
                            SfcLog::$ran[] = $get('name');
                        }),
                    ]),
                ]),
            ]),
        ];
    }
}

beforeEach(function (): void {
    SfcLog::$ran = [];
    Page::route('sfc', SfcPage::class);
});

it('runs both actions with their posted state', function (): void {
    $state = ['name' => 'Ada', 'members' => [['email' => 'ada@example.com']]];

    $this->post('/sfc/'.Page::CALL_SEGMENT.'/echo', [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'sfc', 'state' => $state]])->assertRedirect();
    $this->post('/sfc/'.Page::CALL_SEGMENT.'/ping?item=1', [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'sfc', 'state' => $state, Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => 0]]])->assertRedirect();

    expect(SfcLog::$ran)->toBe(['Ada', 'Ada']);
});

it('runs a page form action called without its state against an empty state', function (array $body): void {
    $this->post('/sfc/'.Page::CALL_SEGMENT.'/echo', $body)->assertRedirect();

    expect(SfcLog::$ran)->toBe([null]);
})->with([
    'no payload' => [[]],
    'payload without state' => [[Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'sfc']]],
    'state not an array' => [[Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'sfc', 'state' => 'x']]],
    'another form\'s state' => [[Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'other', 'state' => ['name' => 'Eve']]]],
    // An empty name is a name no form answers to, not "no name": it reaches no state, as another form's does.
    'a form named empty' => [[Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => '', 'state' => ['name' => 'Eve']]]],
]);

it('answers 404 to an item action called without its state, as for an item its state does not hold', function (string $key, string $query, array $body): void {
    $this->post('/sfc/'.Page::CALL_SEGMENT.'/'.$key.$query, $body)->assertNotFound();

    expect(SfcLog::$ran)->toBe([]);
})->with([
    'item action, no payload' => ['ping', '?item=1', []],
    'item action, form named empty' => ['ping', '?item=1', [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => '', 'state' => ['members' => [['email' => 'a@b.c']]], Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => 0]]]],
    'item action, payload without state' => ['ping', '?item=1', [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'sfc', Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => 0]]]],
]);
