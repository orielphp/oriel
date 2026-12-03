<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Uploads\Upload;

/*
 * Decision D9's last gap (ADR-0042 amendment, round 27): a FileUpload in a row action's modal,
 * filled from the row by fillForm() or EditAction's default, names that row in its retained token,
 * so a token minted in one row's modal cannot be claimed for another.
 */
final class AmuDoc extends Model
{
    protected $table = 'amu_docs';

    public $timestamps = false;

    protected $guarded = [];
}

class AmuPage extends Page
{
    protected function content(): array
    {
        $field = static fn (): array => [FileUpload::make('file')->disk('public')->uploadUrl('/amu/upload')];

        return [
            Actions::make([
                Action::make('Header replace')->key('header-replace')->action('/amu/header')->record(AmuDoc::query()->find(2))->fillForm(['file' => 'docs/b.pdf'])->schema($field()),
                Action::make('Header create')->key('header-create')->action('/amu/header-create')->fillForm(['file' => 'docs/c.pdf'])->schema($field()),
            ]),
            Table::make('docs')->query(AmuDoc::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Replace')->key('replace')->action('/amu/{key}/file')->fillForm(static fn (AmuDoc $record): array => ['file' => $record->getAttribute('file')])->schema($field()),
                EditAction::make()->key('edit')->action('/amu/{key}/edit')->schema($field()),
            ]),
        ];
    }
}

beforeEach(function (): void {
    Storage::fake('public');
    Schema::create('amu_docs', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('file');
    });
    AmuDoc::create(['name' => 'A', 'file' => 'docs/a.pdf']);
    AmuDoc::create(['name' => 'B', 'file' => 'docs/b.pdf']);
    Page::route('amu', AmuPage::class);
});

/** The retained token a row's modal draws for its file field, from the mount pass naming the row. */
function amuToken(string $action, int $row): string
{
    $answer = test()->post('/amu/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, Page::REACTIVE_RECORD_KEY => (string) $row]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    return $answer['children'][0]['props']['default'];
}

it('names the row in the retained token of an upload in its row action\'s modal, so another row cannot claim it', function (string $action): void {
    $token = amuToken($action, 2);

    expect(Upload::claim($token, 'file', 'public', 'docs', AmuDoc::query()->findOrFail(2)))->toBe('docs/b.pdf')
        ->and(fn (): string => Upload::claim($token, 'file', 'public', 'docs', AmuDoc::query()->findOrFail(1)))->toThrow(InvalidArgumentException::class, 'another record')
        ->and(fn (): string => Upload::claim($token, 'file', 'public', 'docs'))->toThrow(InvalidArgumentException::class, 'names a record');
})->with(['fillForm() with the record' => 'replace', 'EditAction\'s default fill' => 'edit']);

it('answers Upload::isRetained() for a retained token only, not a pending one, a forged one or another field\'s', function (): void {
    Storage::disk('public')->put('docs/a.pdf', 'a');
    $retained = Upload::retain('public', 'docs/a.pdf', 'file')->value;
    $pending = Upload::receive(UploadedFile::fake()->image('face.png'), 'file')->value;

    expect(Upload::isRetained($retained, 'file'))->toBeTrue()
        ->and(Upload::isRetained($pending, 'file'))->toBeFalse()
        ->and(Upload::isRetained($retained, 'other'))->toBeFalse()
        ->and(Upload::isRetained('forged', 'file'))->toBeFalse();
});

/** The header action's node, as the page sends it. */
function amuHeaderNode(string $key): array
{
    $schema = test()->get('/amu', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema');
    $found = null;
    $walk = function (array $node) use (&$walk, &$found, $key): void {
        if (($node['key'] ?? null) === $key) {
            $found = $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            $walk($child);
        }
    };
    $walk($schema);

    return $found ?? throw new RuntimeException('No action '.$key);
}

it('names the record in the retained token of an upload in a header action\'s modal filled by fillForm(), so another record cannot claim it', function (): void {
    $node = amuHeaderNode('header-replace');
    $token = $node['children'][0]['props']['default'];

    expect($node['props']['modal'] ?? [])->not->toHaveKey('prefill')
        ->and($token)->toBeString()
        ->and(Upload::claim($token, 'file', 'public', 'docs', AmuDoc::query()->findOrFail(2)))->toBe('docs/b.pdf')
        ->and(fn (): string => Upload::claim($token, 'file', 'public', 'docs', AmuDoc::query()->findOrFail(1)))->toThrow(InvalidArgumentException::class, 'another record')
        ->and(fn (): string => Upload::claim($token, 'file', 'public', 'docs'))->toThrow(InvalidArgumentException::class, 'names a record');
});

it('leaves the fill of an action with no record as it was, the stored path riding the node unbound', function (): void {
    $node = amuHeaderNode('header-create');

    expect($node['props']['modal']['prefill'])->toBe(['file' => 'docs/c.pdf']);
});
