<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/** v5's ViewAction: a read only modal showing the row's record, no submit and a Close control (ADR-0160). */
final class VwComment extends Model
{
    protected $table = 'vw_comments';

    public $timestamps = false;

    protected $guarded = [];
}

class VwPage extends Page
{
    protected function content(): array
    {
        return [Table::make('comments')->query(VwComment::query())->columns([TextColumn::make('title')])->recordActions([
            ViewAction::make()->schema([TextEntry::make('title'), TextEntry::make('body')]),
        ])];
    }
}

class VwClosurePage extends Page
{
    protected function content(): array
    {
        return [Table::make('comments')->query(VwComment::query())->columns([TextColumn::make('title')])->recordActions([
            ViewAction::make()->schema(fn (Infolist $schema, VwComment $record): Infolist => $schema->components([
                TextEntry::make('body')->label('Body of '.$record->getAttribute('title')),
            ])),
        ])];
    }
}

beforeEach(function (): void {
    Schema::create('vw_comments', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('body');
    });
    Page::route('vw', VwPage::class);
    Page::route('vw-closure', VwClosurePage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('vw_comments');
});

/** @return array<string, mixed>|null */
function vwFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = vwFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

it('draws a gray View row action whose modal is withheld until it names its row, with no submit and a Close control', function (): void {
    VwComment::create(['title' => 'First', 'body' => 'Hello']);

    $view = vwFind($this->get('/vw', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), 'view');

    expect($view['props'])->toMatchArray(['label' => 'View', 'color' => 'gray', 'record' => '{key}', 'formless' => true, 'opensAfterMount' => true])
        ->and((array) $view['props']['modal'])->toMatchArray(['submitAction' => false, 'cancelLabel' => 'Close'])
        ->and($view)->not->toHaveKey('slots');
});

it('answers the mount pass with the row\'s record drawn read only', function (): void {
    VwComment::create(['title' => 'First', 'body' => 'Hello']);
    $second = VwComment::create(['title' => 'Second', 'body' => 'World']);

    $scope = $this->post('/vw/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_RECORD_KEY => (string) $second->getKey(), Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    $json = (string) json_encode($scope);

    expect($json)->toContain('"Second"')->toContain('"World"')
        ->and($json)->not->toContain('"First"');
});

it('draws a schema closure\'s entries against the row named, as v5\'s getSchema() asks it when mounted', function (): void {
    VwComment::create(['title' => 'First', 'body' => 'Hello']);
    $second = VwComment::create(['title' => 'Second', 'body' => 'World']);

    expect(vwFind($this->get('/vw-closure', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), 'view')['props']['record'] ?? null)->toBe('{key}');

    $scope = $this->post('/vw-closure/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_RECORD_KEY => (string) $second->getKey(), Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    $json = (string) json_encode($scope);

    expect($json)->toContain('Body of Second')->toContain('"World"')
        ->and($json)->not->toContain('First');
});
