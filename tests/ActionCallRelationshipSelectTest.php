<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A relationship() select in a closure action's modal validates on the page's call route against
 * the table's model, as it does when the table draws it (ADR-0170).
 */

class AcrOwner extends Model
{
    protected $table = 'acr_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class AcrItem extends Model
{
    protected $table = 'acr_items';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<AcrOwner, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(AcrOwner::class, 'owner_id');
    }
}

class AcrPage extends Page
{
    protected function content(): array
    {
        $owner = static fn (): Select => Select::make('owner_id')->relationship('owner', 'name')->required();

        return [Table::make('items')->query(AcrItem::query())->columns([TextColumn::make('name')])
            ->recordActions([
                Action::make('Assign')->key('assign')->schema([$owner()])
                    ->action(static fn (AcrItem $record, array $data) => $record->update($data)),
            ])
            ->toolbarActions([
                BulkAction::make('Assign')->key('assign')->schema([$owner()])
                    ->action(static fn (EloquentCollection $records, array $data) => $records->each->update($data)),
            ])];
    }
}

beforeEach(function (): void {
    Schema::create('acr_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('acr_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('owner_id')->nullable();
    });
    AcrOwner::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Grace']]);
    AcrItem::insert([['id' => 1, 'name' => 'One', 'owner_id' => 1], ['id' => 2, 'name' => 'Two', 'owner_id' => 1]]);
    Page::route('acr', AcrPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('acr_items');
    Schema::dropIfExists('acr_owners');
});

it('validates a row action\'s relationship select against the table\'s model and runs the closure', function (): void {
    $this->post('/acr/'.Page::CALL_SEGMENT.'/assign/1', ['owner_id' => 9])->assertSessionHasErrors('owner_id');
    $this->post('/acr/'.Page::CALL_SEGMENT.'/assign/1', ['owner_id' => 2])->assertRedirect();

    expect(AcrItem::query()->pluck('owner_id', 'id')->all())->toBe([1 => 2, 2 => 1]);
});

it('validates a bulk action\'s relationship select against the table\'s model and runs the closure', function (): void {
    $this->post('/acr/'.Page::CALL_SEGMENT.'/assign?bulk=1', ['mode' => 'all', 'owner_id' => 9])->assertSessionHasErrors('owner_id');
    $this->post('/acr/'.Page::CALL_SEGMENT.'/assign?bulk=1', ['mode' => 'all', 'owner_id' => 2])->assertRedirect();

    expect(AcrItem::query()->pluck('owner_id', 'id')->all())->toBe([1 => 2, 2 => 2]);
});
