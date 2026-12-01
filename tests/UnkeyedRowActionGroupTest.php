<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's ActionGroup needs no key or label; once a page's default authorization reaches its members,
 * an unkeyed, unlabelled row group varies by record and is keyed by its position instead.
 */
class UragThing extends Model
{
    protected $table = 'urag_things';

    protected $guarded = [];

    public $timestamps = false;
}

final class UragState
{
    public static bool $allows = true;

    /** @var list<string> */
    public static array $ran = [];
}

class UragPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('things')->query(UragThing::query())
                ->columns([TextColumn::make('name')])
                ->recordActions([
                    Action::make('Ping')->action(static function (): void {
                        UragState::$ran[] = 'ping';
                    }),
                    ActionGroup::make([
                        Action::make('Archive')->action(static function (): void {
                            UragState::$ran[] = 'archive';
                        }),
                        ActionGroup::make([Action::make('Purge')->action(static fn () => null)])->dropdown(false),
                    ]),
                    ActionGroup::make([Action::make('Copy')])->label('More'),
                ]),
        ];
    }

    public function getDefaultActionAuthorizationResponse(Action $action): ?AuthResponse
    {
        return UragState::$allows ? AuthResponse::allow() : AuthResponse::deny('No');
    }
}

beforeEach(function (): void {
    UragState::$allows = true;
    UragState::$ran = [];

    Schema::create('urag_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    UragThing::insert([['id' => 1, 'name' => 'Apollo']]);

    Page::route('urag', UragPage::class);
});

afterEach(fn () => Schema::dropIfExists('urag_things'));

function uragDraw(): string
{
    return (string) json_encode(test()->get('/urag', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));
}

it('draws an unkeyed, unlabelled row group keyed by its position, leaving a labelled group\'s derived key', function (bool $allows): void {
    UragState::$allows = $allows;

    expect(uragDraw())->toContain('"key":"action-group-1"')
        ->toContain('"key":"action-group-1-1"')
        ->toContain('"key":"more"');
})->with(['allowing' => true, 'denying' => false]);

it('names the positional key in a row\'s hidden actions when the default refuses every member', function (): void {
    UragState::$allows = false;

    expect(uragDraw())->toContain('"_hiddenActions":["ping","action-group-1","more"]');
});

it('runs a member of the unkeyed group under an allowing default and refuses it under a denying one', function (): void {
    $this->post('/urag/'.Page::CALL_SEGMENT.'/archive/1')->assertRedirect();
    expect(UragState::$ran)->toBe(['archive']);

    UragState::$allows = false;
    $this->post('/urag/'.Page::CALL_SEGMENT.'/archive/1')->assertForbidden();
    expect(UragState::$ran)->toBe(['archive']);
});
