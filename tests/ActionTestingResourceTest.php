<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Testing\CallsActions;
use Oriel\Oriel\Testing\TestAction;

uses(CallsActions::class);

class AtrPost extends Model
{
    protected $table = 'atr_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<AtrComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(AtrComment::class, 'post_id');
    }
}

final class AtrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'max:20']];
    }
}

final class AtrLog
{
    /** @var list<string> */
    public static array $ran = [];
}

class AtrResource extends Resource
{
    protected static ?string $model = AtrPost::class;

    protected static ?string $slug = 'atr-posts';

    protected static ?string $storeRequest = AtrRequest::class;

    protected static ?string $updateRequest = AtrRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(AtrPost::query())->columns([TextColumn::make('title')])
            ->recordActions([
                EditAction::make()->schema([TextInput::make('title')->required()->maxLength(20)]),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => AtrList::class, 'create' => CreateRecord::class, 'edit' => AtrEdit::class, 'view' => AtrView::class];
    }
}

class AtrList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->schema([TextInput::make('title')->required()->maxLength(20)])];
    }
}

class AtrComment extends Model
{
    protected $table = 'atr_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class AtrCommentsManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $storeRequest = AtrRequest::class;

    protected static ?string $updateRequest = AtrRequest::class;

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return $table->columns([TextColumn::make('body')])
            ->headerActions([Action::make('Sweep')->key('sweep')->action(function (): void {
                AtrLog::$ran[] = 'sweep';
            }), $owned->createAction()])
            ->recordActions([Action::make('Flag')->key('flag')->action(function (AtrComment $record): void {
                AtrLog::$ran[] = 'flag '.$record->body;
            }), $owned->deleteAction()]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body')]);
    }
}

class AtrEdit extends EditRecord
{
    protected function content(): array
    {
        return [...parent::content(), Region::make('comments')];
    }

    protected function regions(): array
    {
        return ['comments' => fn (): array => [AtrCommentsManager::getTable($this->getRecord())]];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('Poke')->key('poke')->action(function (): void {
            AtrLog::$ran[] = 'edit poke';
        })];
    }
}

class AtrView extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [Action::make('Poke')->key('poke')->action(function (): void {
            AtrLog::$ran[] = 'view poke';
        })];
    }
}

beforeEach(function (): void {
    AtrLog::$ran = [];
    Schema::create('atr_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('atr_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });
    AtrComment::insert([['id' => 1, 'post_id' => 1, 'body' => 'Nice'], ['id' => 2, 'post_id' => 2, 'body' => 'Foreign']]);
    AtrCommentsManager::routes(AtrResource::class);
    AtrPost::insert([['id' => 1, 'title' => 'One'], ['id' => 2, 'title' => 'Two'], ['id' => 3, 'title' => 'Three']]);
    AtrResource::routes();
});

it('calls the built-in edit action of a resource row with its modal data, and a validation failure comes back as errors', function (): void {
    $this->callAction('/atr-posts', TestAction::make('edit')->table(1), data: ['title' => 'Uno'])->assertRedirect();
    $this->callAction('/atr-posts', TestAction::make('edit')->table(2), data: ['title' => ''])->assertSessionHasErrors('title');

    expect(AtrPost::query()->orderBy('id')->pluck('title')->all())->toBe(['Uno', 'Two', 'Three']);
});

it('calls the built-in delete action of a resource row, named by its class', function (): void {
    expect(TestAction::make(DeleteAction::class)->key)->toBe('delete')
        ->and(TestAction::make(DeleteBulkAction::class)->key)->toBe('deleteBulk');

    $this->callAction('/atr-posts', TestAction::make(DeleteAction::class)->table(2))->assertRedirect();

    expect(AtrPost::query()->pluck('id')->all())->toBe([1, 3]);
});

it('calls the built-in bulk delete of a resource list', function (): void {
    $this->callAction('/atr-posts', TestAction::make(DeleteBulkAction::class)->bulk([1, 3]))->assertRedirect();

    expect(AtrPost::query()->pluck('id')->all())->toBe([2]);
});

it('calls the create action of a resource list with data', function (): void {
    $this->callAction('/atr-posts', 'create', data: ['title' => 'Four'])->assertRedirect();
    $this->callAction('/atr-posts', 'create', data: ['title' => str_repeat('x', 30)])->assertSessionHasErrors('title');

    expect(AtrPost::query()->pluck('title')->all())->toBe(['One', 'Two', 'Three', 'Four']);
});

it('calls a header action of an edit page and a view page', function (): void {
    $this->callAction('/atr-posts/1/edit', 'poke')->assertRedirect();
    $this->callAction('/atr-posts/1', 'poke')->assertRedirect();

    expect(AtrLog::$ran)->toBe(['edit poke', 'view poke']);
});

it('calls a relation manager\'s own row and header actions in the region that draws them', function (): void {
    $this->callAction('/atr-posts/1/edit', TestAction::make('flag')->table(1)->region('comments'))->assertRedirect();
    $this->callAction('/atr-posts/1/edit', TestAction::make('sweep')->table()->region('comments'))->assertRedirect();

    expect(AtrLog::$ran)->toBe(['flag Nice', 'sweep']);
});

it('answers 404 for a relation manager row its owner does not hold', function (): void {
    $this->callAction('/atr-posts/1/edit', TestAction::make('flag')->table(2)->region('comments'))->assertNotFound();

    expect(AtrLog::$ran)->toBe([]);
});

it('cannot call a relation manager\'s built-in actions: they post to the manager\'s own routes, which a plain request reaches', function (): void {
    $this->callAction('/atr-posts/1/edit', TestAction::make(DeleteAction::class)->table(1)->region('comments'))->assertNotFound();

    expect(AtrComment::query()->pluck('id')->all())->toBe([1, 2]);

    $this->delete('/atr-posts/1/comments/1')->assertRedirect();

    expect(AtrComment::query()->pluck('id')->all())->toBe([2]);
});
