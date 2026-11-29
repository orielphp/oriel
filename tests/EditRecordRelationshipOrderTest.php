<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's EditRecord::save() saves the form's relationships inside getState()'s afterValidate step,
 * after beforeSave and before mutateFormDataBeforeSave() and handleRecordUpdate()
 * (filament/src/Resources/Pages/EditRecord.php, schemas/src/Concerns/HasState.php getState()).
 */

class EroPost extends Model
{
    protected $table = 'ero_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<EroMeta, $this> */
    public function meta(): HasOne
    {
        return $this->hasOne(EroMeta::class, 'post_id');
    }
}

class EroMeta extends Model
{
    protected $table = 'ero_metas';

    protected $guarded = [];

    public $timestamps = false;
}

final class EroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required'], 'meta' => ['array'], 'meta.note' => ['nullable']];
    }
}

class EroPostResource extends Resource
{
    protected static ?string $model = EroPost::class;

    protected static ?string $slug = 'ero-posts';

    protected static ?string $storeRequest = EroRequest::class;

    protected static ?string $updateRequest = EroRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title'),
            Section::make('Meta')->relationship('meta')->schema([TextInput::make('note')]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(EroPost::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EroEdit::class];
    }
}

class EroEdit extends EditRecord
{
    /** @var list<string> */
    public static array $log = [];

    private function note(): string
    {
        return (string) EroMeta::query()->value('note');
    }

    protected function beforeSave(): void
    {
        self::$log[] = 'beforeSave:'.$this->note();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        self::$log[] = 'mutate:'.$this->note();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        self::$log[] = 'update:'.$this->note();

        return parent::handleRecordUpdate($record, $data);
    }

    protected function afterSave(): void
    {
        self::$log[] = 'afterSave:'.$this->note();
    }
}

beforeEach(function (): void {
    Schema::create('ero_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('ero_metas', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('note')->nullable();
    });
    EroEdit::$log = [];
    EroPostResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('ero_metas');
    Schema::dropIfExists('ero_posts');
});

it('saves the relationships after beforeSave and before the mutator and the update, as v5 does', function (): void {
    $post = EroPost::create(['title' => 'Old']);
    $post->meta()->create(['note' => 'old']);

    $this->from('/back')->put(route('ero-posts.update', ['record' => $post]), ['title' => 'New', 'meta' => ['note' => 'new']])->assertSessionHasNoErrors();

    expect(EroEdit::$log)->toBe(['beforeSave:old', 'mutate:new', 'update:new', 'afterSave:new'])
        ->and($post->fresh()?->getAttribute('title'))->toBe('New');
});
