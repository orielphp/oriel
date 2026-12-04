<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Results\OptionResult;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Decision D34, the route no page class owns: a select's create-option POST writes a related row
 * from the page that draws the form, so it asks that page's canAccess() too. An edit asks the edit
 * page, a create the create page, and the list page's own modals count as hosts of either, any
 * allowing host being enough, as for a manager's writes.
 */
class CpaTeam extends Model
{
    protected $table = 'cpa_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class CpaUser extends Model
{
    protected $table = 'cpa_users';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<CpaTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(CpaTeam::class, 'team_id');
    }
}

class CpaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
    }
}

final class CpaAccess
{
    /** @var array<string, bool> */
    public static array $open = ['index' => true, 'create' => true, 'edit' => true];
}

class CpaListUsers extends ListRecords
{
    public static function canAccess(): bool
    {
        return CpaAccess::$open['index'];
    }
}

class CpaCreateUser extends CreateRecord
{
    public static function canAccess(): bool
    {
        return CpaAccess::$open['create'];
    }
}

class CpaEditUser extends EditRecord
{
    public static function canAccess(): bool
    {
        return CpaAccess::$open['edit'];
    }
}

class CpaUserResource extends Resource
{
    protected static ?string $model = CpaUser::class;

    protected static ?string $slug = 'cpa-users';

    protected static ?string $storeRequest = CpaRequest::class;

    protected static ?string $updateRequest = CpaRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('team_id')->relationship('team', 'name')->createOptionForm([TextInput::make('name')->required()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(CpaUser::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => CpaListUsers::class, 'create' => CpaCreateUser::class, 'edit' => CpaEditUser::class];
    }
}

beforeEach(function (): void {
    Schema::create('cpa_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cpa_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('team_id')->nullable();
    });
    CpaUser::insert([['id' => 1, 'name' => 'ada']]);
    CpaAccess::$open = ['index' => true, 'create' => true, 'edit' => true];
    CpaUserResource::routes();
});

afterEach(function (): void {
    CpaAccess::$open = ['index' => true, 'create' => true, 'edit' => true];
    Schema::dropIfExists('cpa_users');
    Schema::dropIfExists('cpa_teams');
});

function cpaCreateOption(string $url): TestResponse
{
    return test()->post($url, ['name' => 'Platform', OptionResult::TOKEN_KEY => 'tok-abcdef12']);
}

it('answers 403 and creates no row when the pages that host a create refuse canAccess()', function (): void {
    CpaAccess::$open = ['index' => false, 'create' => false, 'edit' => true];

    cpaCreateOption('/cpa-users/options/team_id')->assertForbidden();

    expect(CpaTeam::query()->count())->toBe(0);
});

it('answers 403 and creates no row when the edit page refuses canAccess()', function (): void {
    CpaAccess::$open = ['index' => false, 'create' => true, 'edit' => false];

    cpaCreateOption('/cpa-users/options/team_id/1')->assertForbidden();
    cpaCreateOption('/cpa-users/options/team_id/999')->assertForbidden();

    expect(CpaTeam::query()->count())->toBe(0);
});

it('still creates when a hosting page allows, the positive control', function (): void {
    CpaAccess::$open = ['index' => false, 'create' => true, 'edit' => false];
    cpaCreateOption('/cpa-users/options/team_id')->assertRedirect();

    CpaAccess::$open = ['index' => false, 'create' => false, 'edit' => true];
    cpaCreateOption('/cpa-users/options/team_id/1')->assertRedirect();

    CpaAccess::$open = ['index' => true, 'create' => false, 'edit' => false];
    cpaCreateOption('/cpa-users/options/team_id')->assertRedirect();

    expect(CpaTeam::query()->count())->toBe(3);
});
