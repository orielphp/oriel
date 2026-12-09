<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

class FooterSeat extends Model
{
    protected $table = 'footer_seats';

    protected $guarded = [];

    public $timestamps = false;
}

final class ColumnFooterLog
{
    /** @var list<string> */
    public static array $log = [];
}

class ColumnFooterPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('plans')
                ->columns([
                    TextColumn::make('feature')->footer([Text::make('Whole plan')]),
                    CheckboxColumn::make('plan_pro')->label('Pro')->alignCenter()->footer([
                        Action::make('Enable all')->key('enable-all')->action(static function (): void {
                            ColumnFooterLog::$log[] = 'enable-all';
                        }),
                    ]),
                    CheckboxColumn::make('plan_team')->hidden()->footer([
                        Action::make('Enable team')->key('enable-team')->action(static function (): void {
                            ColumnFooterLog::$log[] = 'enable-team';
                        }),
                    ]),
                ])
                ->records(fn (): array => [['_key' => '1', 'feature' => 'Exports', 'plan_pro' => true, 'plan_team' => true]]),
        ];
    }
}

function footerMatrix(array $columns): Table
{
    return Table::make('plans')->columns($columns)->records(fn (): array => [['_key' => '1', 'feature' => 'Exports', 'seats' => 3]]);
}

beforeEach(function (): void {
    ColumnFooterLog::$log = [];
    Schema::create('footer_seats', function (Blueprint $table): void {
        $table->id();
        $table->integer('seats');
    });
    FooterSeat::insert([['seats' => 3], ['seats' => 4]]);
    Page::route('column-footer', ColumnFooterPage::class);
});

afterEach(fn () => Schema::dropIfExists('footer_seats'));

it('sends a column\'s footer nodes on that column only, and nothing when no column has one', function (): void {
    $columns = footerMatrix([
        TextColumn::make('feature')->footer([Text::make('Whole plan')]),
        TextColumn::make('seats'),
    ])->toNode()['props']['columns'];

    expect($columns[0]['footer'])->toBe([['type' => 'text', 'props' => ['content' => 'Whole plan']]])
        ->and($columns[1])->not->toHaveKey('footer');

    $plain = footerMatrix([TextColumn::make('feature'), TextColumn::make('seats')])->toNode();

    expect(json_encode($plain))->not->toContain('footer');
});

it('drops a footer whose nodes are all hidden, and the footer of a hidden column', function (): void {
    $columns = footerMatrix([
        TextColumn::make('feature')->footer([Text::make('Whole plan')->hidden()]),
        TextColumn::make('seats')->hidden()->footer([Text::make('Seats')]),
    ])->toNode()['props']['columns'];

    expect($columns)->toHaveCount(1)->and($columns[0])->not->toHaveKey('footer');
});

it('puts a footer in the walks a region is in, for the columns drawn only', function (): void {
    $shown = Action::make('Enable all')->key('enable-all')->action('/enable');
    $hidden = Action::make('Enable team')->key('enable-team')->action('/team');

    $table = footerMatrix([
        TextColumn::make('feature')->footer([$shown]),
        TextColumn::make('seats')->hidden()->footer([$hidden]),
    ]);

    expect($table->actionSearchChildren())->toContain($shown)->not->toContain($hidden)
        ->and($table->contentRegionComponents())->toContain($shown)->not->toContain($hidden);
});

it('runs a footer action through the call route, with no row key, and 404s the footer of a hidden column', function (): void {
    $envelope = $this->get('/column-footer', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    expect(nodeWithKey($envelope, 'enable-all')['props']['action'])->toBe('/column-footer/'.Page::CALL_SEGMENT.'/enable-all');

    $this->from('/column-footer')->post('/column-footer/'.Page::CALL_SEGMENT.'/enable-all')->assertRedirect('/column-footer');

    expect(ColumnFooterLog::$log)->toBe(['enable-all']);

    $this->post('/column-footer/'.Page::CALL_SEGMENT.'/enable-team')->assertNotFound();

    expect(ColumnFooterLog::$log)->toBe(['enable-all']);
});

it('leaves the summary rows as they are', function (): void {
    $summaries = static fn (array $footer): array => Table::make('seats')
        ->query(FooterSeat::query())
        ->columns([TextColumn::make('seats')->summarize(Sum::make())->footer($footer)])
        ->toNode()['props']['summaries'];

    expect($summaries([Text::make('Seats')]))->toBe($summaries([]))->and($summaries([])[0]['values']['seats'])->toBe('7');
});

it('refuses a footer beside layout columns, and a bulk action in one', function (): void {
    expect(fn () => footerMatrix([Stack::make([TextColumn::make('feature')->footer([Text::make('x')])])]))
        ->toThrow(InvalidArgumentException::class, 'carries a footer()');

    expect(fn () => TextColumn::make('feature')->footer([BulkAction::make('Archive')->action('/archive')]))
        ->toThrow(InvalidArgumentException::class, 'cannot go in the footer');

    expect(fn () => TextColumn::make('feature')->footer([ActionGroup::make([BulkAction::make('Archive')->action('/archive')])]))
        ->toThrow(InvalidArgumentException::class);
});

it('holds a footer component as a region holds one, so a disabled container above the table reaches it', function (): void {
    $seats = TextColumn::make('seats');

    $table = footerMatrix([TextColumn::make('feature')->footer([TextInput::make('before')]), $seats])
        ->footer([TextInput::make('region')]);

    // Declared after columns(), the other order; and the table reaches its container last.
    $seats->footer([TextInput::make('after')]);

    $section = Section::make('Locked')->disabled()->schema([$table])->toNode()['children'][0]['props'];

    expect($section['columns'][0]['footer'][0]['props']['disabled'])->toBeTrue()
        ->and($section['columns'][1]['footer'][0]['props']['disabled'])->toBeTrue()
        ->and($table->contentRegionComponents()[0]->isDisabled())->toBeTrue();
});
