<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ADR-0170's refusal at depth: a closure action of a table drawn two levels down (a row's modal
 * holding a table whose row's modal holds another) is not routed, since the call url names only
 * the innermost row and neither owner above it can be checked. Its call answers 404 and runs no
 * hook. The same action in the page's own table runs its hooks and
 * closure, the positive control.
 */

class AcnProject extends Model
{
    protected $table = 'acn_projects';

    protected $guarded = [];

    public $timestamps = false;
}

class AcnTask extends Model
{
    protected $table = 'acn_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class AcnNote extends Model
{
    protected $table = 'acn_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class AcnPage extends Page
{
    /** @var list<string> */
    public static array $log = [];

    public static function closeAction(): Action
    {
        return Action::make('Close')->key('close')
            ->before(function (AcnNote $record): void {
                self::$log[] = 'before '.$record->getKey();
            })
            ->after(function (AcnNote $record): void {
                self::$log[] = 'after '.$record->getKey();
            })
            ->action(function (AcnNote $record): void {
                self::$log[] = 'run '.$record->getKey();
            });
    }

    public static function nested(): Table
    {
        return Table::make('projects')->query(AcnProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')->key('open')->modalContent([
                Table::make('tasks')->query(AcnTask::query())->columns([TextColumn::make('title')])->recordActions([
                    Action::make('Notes')->key('notes')->modalContent([
                        Table::make('notes')->query(AcnNote::query())->columns([TextColumn::make('body')])->recordActions([self::closeAction()]),
                    ]),
                ]),
            ]),
        ]);
    }

    protected function content(): array
    {
        return request()->query('flat') === '1'
            ? [Table::make('notes')->query(AcnNote::query())->columns([TextColumn::make('body')])->recordActions([self::closeAction()])]
            : [self::nested()];
    }
}

beforeEach(function (): void {
    AcnPage::$log = [];

    Schema::create('acn_projects', fn (Blueprint $table) => [$table->id(), $table->string('name')]);
    Schema::create('acn_tasks', fn (Blueprint $table) => [$table->id(), $table->string('title')]);
    Schema::create('acn_notes', fn (Blueprint $table) => [$table->id(), $table->string('body')]);

    AcnProject::insert([['name' => 'Apollo']]);
    AcnTask::insert([['title' => 'Launch']]);
    AcnNote::insert([['body' => 'Fuel']]);

    Page::route('acn', AcnPage::class);
});

it('refuses a closure action two tables down: its call answers 404 and runs no hook, as the outer rows cannot be named', function (): void {
    $this->post('/acn/'.Page::CALL_SEGMENT.'/close/1?flat=1')->assertRedirect();

    expect(AcnPage::$log)->toBe(['before 1', 'run 1', 'after 1']);

    AcnPage::$log = [];

    $this->post('/acn/'.Page::CALL_SEGMENT.'/close/1')->assertNotFound();

    expect(AcnPage::$log)->toBe([]);
});
