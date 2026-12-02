<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The resource's own row routes honour what the row draws (ADR-0163 part 3), as the manager routes
 * do (ADR-0162): a forged destroy, restore or force delete for a record whose action is drawn
 * hidden or disabled for it, on the list table and on the record page's header alike, is refused.
 */

class RdwNote extends Model
{
    use SoftDeletes;

    protected $table = 'rdw_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class RdwRequest extends FormRequest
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

class RdwNoteResource extends Resource
{
    protected static ?string $model = RdwNote::class;

    protected static ?string $slug = 'rdw-notes';

    protected static ?string $updateRequest = RdwRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(RdwNote::query()->withTrashed())->columns([TextColumn::make('title')])->recordActions([
            static::deleteAction()->disabled(fn (RdwNote $record): bool => in_array($record->title, ['Pinned', 'Locked'], true)),
            static::restoreAction()->hidden(fn (RdwNote $record): bool => ! $record->trashed() || $record->title === 'Archived'),
            static::forceDeleteAction()->hidden(fn (RdwNote $record): bool => ! $record->trashed() || $record->title === 'Archived'),
        ]);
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
        return ['index' => RdwListNotes::class, 'edit' => RdwEditNote::class];
    }
}

class RdwListNotes extends ListRecords {}

class RdwEditNote extends EditRecord
{
    // The header draws a delete the list table would refuse: either set may allow the write.
    protected function getHeaderActions(): array
    {
        return [RdwNoteResource::deleteAction()->hidden(fn (RdwNote $record): bool => $record->title !== 'Pinned' && $record->title !== 'Open')];
    }
}

beforeEach(function (): void {
    Schema::create('rdw_notes', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->softDeletes();
    });

    RdwNote::insert([
        ['id' => 1, 'title' => 'Open', 'deleted_at' => null],
        ['id' => 2, 'title' => 'Pinned', 'deleted_at' => null],
        ['id' => 3, 'title' => 'Archived', 'deleted_at' => now()],
        ['id' => 4, 'title' => 'Binned', 'deleted_at' => now()],
        ['id' => 5, 'title' => 'Locked', 'deleted_at' => null],
    ]);

    RdwNoteResource::routes();
});

it('refuses a destroy that neither the list row nor the record header draws enabled, and runs one they do', function (): void {
    $this->delete('/rdw-notes/5')->assertForbidden();
    $this->delete('/rdw-notes/1')->assertRedirect();

    expect(RdwNote::find(5))->not->toBeNull()
        ->and(RdwNote::find(1))->toBeNull();
});

it('allows a destroy the record header draws though the list row draws it disabled', function (): void {
    $this->delete('/rdw-notes/2')->assertRedirect();

    expect(RdwNote::withTrashed()->find(2)?->trashed())->toBeTrue();
});

it('refuses a restore and a force delete for a record whose action is drawn hidden, and runs them where drawn', function (): void {
    $this->put('/rdw-notes/3/restore')->assertForbidden();
    $this->delete('/rdw-notes/3/force')->assertForbidden();
    $this->put('/rdw-notes/4/restore')->assertRedirect();

    expect(RdwNote::withTrashed()->find(3)?->trashed())->toBeTrue()
        ->and(RdwNote::find(4))->not->toBeNull();
});

class RdwConcreteNoteResource extends RdwNoteResource
{
    protected static ?string $slug = 'rdw-concrete-notes';

    public static function getPages(): array
    {
        return ['index' => RdwListNotes::class, 'edit' => RdwConcreteEditNote::class];
    }
}

class RdwConcreteEditNote extends EditRecord
{
    // The header's delete names its record's own url, as a record page builds it from getRecord().
    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [RdwConcreteNoteResource::deleteAction()->action(RdwConcreteNoteResource::routeUrl('destroy', ['record' => $record]))->hidden($record->getAttribute('title') === 'Locked')];
    }
}

it('allows a destroy the record header draws at the record\'s own url though the list row draws it disabled', function (): void {
    RdwConcreteNoteResource::routes();

    $this->delete('/rdw-concrete-notes/5')->assertForbidden();
    $this->delete('/rdw-concrete-notes/2')->assertRedirect();

    expect(RdwNote::withTrashed()->find(2)?->trashed())->toBeTrue()
        ->and(RdwNote::find(5))->not->toBeNull();
});

class RdwToldNoteResource extends RdwNoteResource
{
    protected static ?string $slug = 'rdw-told-notes';

    public static function table(Table $table): Table
    {
        return $table->query(RdwNote::query())->columns([TextColumn::make('title')])->recordActions([
            static::deleteAction()->authorize(fn (RdwNote $record): bool => $record->title !== 'Locked')->authorizationMessage('Locked notes stay')->authorizationNotification(),
        ]);
    }
}

it('refuses a destroy whose row action is refused for the record under authorizationNotification(), and runs one it allows', function (): void {
    RdwToldNoteResource::routes();

    // The record page's header does not draw a delete for this record, so the row alone decides.
    $this->delete('/rdw-told-notes/5')->assertForbidden();
    $this->delete('/rdw-told-notes/1')->assertRedirect();

    expect(RdwNote::find(5))->not->toBeNull()
        ->and(RdwNote::find(1))->toBeNull();
});
