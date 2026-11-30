<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Where a record page sends the reader after an action it calls succeeds with no url of its own,
 * v5's getDefaultActionSuccessRedirectUrl(): a delete or force delete of the page's record goes to
 * the resource's list (InteractsWithRecord.php:161-167), anything else stays, and a related
 * records page's own table stays (ManageRelatedRecords.php:248-255).
 */

class RparNote extends Model
{
    use SoftDeletes;

    protected $table = 'rpar_notes';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RparLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RparLine::class, 'note_id');
    }
}

class RparLine extends Model
{
    protected $table = 'rpar_lines';

    protected $guarded = [];

    public $timestamps = false;
}

class RparRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string']];
    }
}

class RparNoteResource extends Resource
{
    protected static ?string $model = RparNote::class;

    protected static ?string $updateRequest = RparRequest::class;

    protected static ?string $slug = 'rpar-notes';

    public static function table(Table $table): Table
    {
        return $table->query(RparNote::query()->withTrashed())->columns([TextColumn::make('title')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    /** @return list<class-string> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public static function getPages(): array
    {
        return ['index' => RparListNotes::class, 'edit' => RparEditNote::class, 'view' => RparViewNote::class, 'lines' => RparManageLines::class];
    }
}

class RparListNotes extends ListRecords {}

class RparEditNote extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), ForceDeleteAction::make(), RestoreAction::make()];
    }
}

class RparViewNote extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}

class RparManageLines extends ManageRelatedRecords
{
    protected static string $relationship = 'lines';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([DeleteAction::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}

beforeEach(function (): void {
    Schema::create('rpar_notes', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('rpar_lines', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('note_id');
        $table->string('title');
    });

    RparNote::insert([
        ['id' => 1, 'title' => 'Open', 'deleted_at' => null],
        ['id' => 2, 'title' => 'Binned', 'deleted_at' => now()],
    ]);
    RparLine::insert([['id' => 10, 'note_id' => 1, 'title' => 'First line']]);

    RparNoteResource::routes();
});

it('sends a bare delete from the edit page to the list, as v5 does', function (): void {
    $this->from('/rpar-notes/1/edit')->post('/rpar-notes/1/edit/'.Page::CALL_SEGMENT.'/delete')->assertRedirect('/rpar-notes');

    expect(RparNote::query()->find(1))->toBeNull();
});

it('sends a bare force delete from the edit page to the list', function (): void {
    $this->from('/rpar-notes/2/edit')->post('/rpar-notes/2/edit/'.Page::CALL_SEGMENT.'/forceDelete')->assertRedirect('/rpar-notes');

    expect(RparNote::withTrashed()->find(2))->toBeNull();
});

it('keeps the reader on the edit page after a bare restore, which v5 sends nowhere', function (): void {
    $this->from('/rpar-notes/2/edit')->post('/rpar-notes/2/edit/'.Page::CALL_SEGMENT.'/restore')->assertRedirect('/rpar-notes/2/edit');

    expect(RparNote::query()->find(2))->not->toBeNull();
});

it('sends a bare delete from the view page to the list', function (): void {
    $this->from('/rpar-notes/1')->post('/rpar-notes/1/'.Page::CALL_SEGMENT.'/delete')->assertRedirect('/rpar-notes');
});

it('keeps the reader on a related records page after its table deletes a row, and sends the owner\'s delete to the list', function (): void {
    $this->from('/rpar-notes/1/lines')->post('/rpar-notes/1/lines/'.Page::CALL_SEGMENT.'/delete/10?table=1')->assertRedirect('/rpar-notes/1/lines');

    expect(RparLine::query()->find(10))->toBeNull();

    $this->from('/rpar-notes/1/lines')->post('/rpar-notes/1/lines/'.Page::CALL_SEGMENT.'/delete')->assertRedirect('/rpar-notes');
});

it('keeps the reader on the page the resource\'s restore route was posted from, as v5\'s restore sends nowhere', function (): void {
    $this->from('/rpar-notes/2/edit')->put('/rpar-notes/2/restore')->assertRedirect('/rpar-notes/2/edit');

    RparNote::query()->whereKey(2)->firstOrFail()->delete();

    $this->from('/rpar-notes')->put('/rpar-notes/2/restore')->assertRedirect('/rpar-notes');
});
