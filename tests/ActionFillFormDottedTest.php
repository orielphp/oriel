<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

// fillForm() data is read once per field name, nested or under the dotted key itself, on both
// paths: a header action ships only the filled fields' values flat by name (the renderer seeds by
// flat name, so a field `settings.color` reads `prefill['settings.color']`), and a row action
// fills each field from the same read. The rest of a JSON column never rides the page.

final class AfdItem extends Model
{
    protected $table = 'afd_items';

    public $timestamps = false;

    protected $guarded = [];
}

class AfdPage extends Page
{
    protected function content(): array
    {
        return [Table::make('items')->query(AfdItem::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Style')
                ->key('style')
                ->action('/afd/{key}/style')
                ->fillForm(fn (AfdItem $record): array => ['settings' => ['color' => 'red', 'secret' => 'hidden-value'], 'flat.size' => 'xl'])
                ->schema([TextInput::make('settings.color'), TextInput::make('flat.size')]),
        ])];
    }
}

beforeEach(function (): void {
    Schema::create('afd_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Page::route('afd', AfdPage::class);
});

it('ships a dotted field\'s own value flat by name, and none of the column it sits in', function (): void {
    $action = Action::make('Style')
        ->action('/afd/style')
        ->fillForm(['settings' => ['color' => 'red', 'secret' => 'hidden-value'], 'flat.size' => 'xl', 'other' => 'no'])
        ->schema([TextInput::make('settings.color'), TextInput::make('flat.size')]);

    $node = json_decode((string) json_encode($action->toNode()), true);

    expect($node['props']['modal']['prefill'])->toBe(['settings.color' => 'red', 'flat.size' => 'xl'])
        ->and(json_encode($node))->not->toContain('hidden-value');
});

it('fills a row action\'s dotted field from nested data and from the dotted key alike', function (): void {
    $item = AfdItem::create(['name' => 'Alpha']);

    $answer = $this->post('/afd/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'style', Page::REACTIVE_RECORD_KEY => (string) $item->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(array_column(array_column($answer['children'], 'props'), 'default', 'name'))->toBe(['settings.color' => 'red', 'flat.size' => 'xl'])
        ->and(json_encode($answer))->not->toContain('hidden-value');
});
