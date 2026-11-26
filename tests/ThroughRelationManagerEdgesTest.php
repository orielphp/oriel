<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The through manager (ADR-0162 member 1) on the shapes its first test file leaves out: custom keys on both hops, soft deletes on the intermediate and the record, timestamps on both tables, and a constrained relation.
 */
class TeCustomer extends Model
{
    protected $table = 'te_customers';

    protected $guarded = [];

    /** @return HasManyThrough<TePayment, TeOrder, $this> */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(TePayment::class, TeOrder::class, 'customer_code', 'order_number', 'code', 'number');
    }

    /** @return HasManyThrough<TePayment, TeOrder, $this> */
    public function pPayments(): HasManyThrough
    {
        return $this->hasManyThrough(TePayment::class, TeOrder::class, 'customer_code', 'order_number', 'code', 'number')->where('reference', 'like', 'P-%');
    }
}

class TeOrder extends Model
{
    use SoftDeletes;

    protected $table = 'te_orders';

    protected $guarded = [];
}

class TePayment extends Model
{
    use SoftDeletes;

    protected $table = 'te_payments';

    protected $guarded = [];

    /** @return BelongsTo<TeOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(TeOrder::class, 'order_number', 'number');
    }
}

class TePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['order_number' => ['sometimes', 'string'], 'reference' => ['required', 'string']];
    }
}

class TeCustomerResource extends Resource
{
    protected static ?string $model = TeCustomer::class;

    protected static ?string $slug = 'te-customers';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(TeCustomer::query())->columns([TextColumn::make('name')]);
    }
}

class TePaymentsManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $storeRequest = TePaymentRequest::class;

    protected static ?string $updateRequest = TePaymentRequest::class;

    public static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('order.number')->searchable()->sortable(), TextColumn::make('reference')->searchable(), TextColumn::make('created_at')->sortable()])->defaultSort('created_at', 'desc');
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('order_number'), TextInput::make('reference')]);
    }
}

class TePPaymentsManager extends TePaymentsManager
{
    protected static string $relationship = 'pPayments';
}

beforeEach(function (): void {
    Schema::create('te_customers', function (Blueprint $table): void {
        $table->id();
        $table->string('code');
        $table->string('name');
        $table->timestamps();
    });
    Schema::create('te_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('customer_code');
        $table->string('number');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('te_payments', function (Blueprint $table): void {
        $table->id();
        $table->string('order_number');
        $table->string('reference');
        $table->timestamps();
        $table->softDeletes();
    });

    TeCustomer::insert([['id' => 1, 'code' => 'C1', 'name' => 'Ours'], ['id' => 2, 'code' => 'C2', 'name' => 'Theirs']]);
    TeOrder::insert([['id' => 1, 'customer_code' => 'C1', 'number' => 'OR-1'], ['id' => 2, 'customer_code' => 'C2', 'number' => 'OR-2'], ['id' => 3, 'customer_code' => 'C1', 'number' => 'OR-3']]);
    TePayment::insert([['id' => 101, 'order_number' => 'OR-1', 'reference' => 'P-ours'], ['id' => 102, 'order_number' => 'OR-2', 'reference' => 'P-theirs'], ['id' => 103, 'order_number' => 'OR-3', 'reference' => 'P-trashed-order']]);
    TeOrder::find(3)->delete();

    Route::get('/te-customers/{record}/edit', fn (): string => '')->name('te-customers.edit');
    TePaymentsManager::routes(TeCustomerResource::class);
    TePPaymentsManager::routes(TeCustomerResource::class);
});

it('reads a through table with timestamps on both tables, a default sort and a relation search, free of ambiguous columns', function (): void {
    app()->instance('request', new Request(['payments' => ['search' => 'OR']]));
    $rows = TePaymentsManager::getTable(TeCustomer::find(1))->toNode()['props']['rows'];
    expect(array_column($rows, '_key'))->toBe(['101']);
    app()->instance('request', new Request(['payments' => ['sort' => 'order.number']]));
    expect(array_column(TePaymentsManager::getTable(TeCustomer::find(1))->toNode()['props']['rows'], '_key'))->toBe(['101']);
});

it('creates over custom keys through an owner\'s intermediate, and refuses a foreign or trashed intermediate', function (): void {
    $this->post('/te-customers/1/payments', ['order_number' => 'OR-1', 'reference' => 'P-new'])->assertSessionHasNoErrors();
    expect(TePayment::where('reference', 'P-new')->exists())->toBeTrue();
    $this->post('/te-customers/1/payments', ['order_number' => 'OR-2', 'reference' => 'P-x'])->assertSessionHasErrors('order_number');
    $this->post('/te-customers/1/payments', ['order_number' => 'OR-3', 'reference' => 'P-y'])->assertSessionHasErrors('order_number');
    expect(TePayment::whereIn('reference', ['P-x', 'P-y'])->exists())->toBeFalse();
});

it('answers a row under a trashed intermediate or another owner as missing on every row route', function (): void {
    $this->put('/te-customers/1/payments/103', ['reference' => 'x'])->assertNotFound();
    $this->delete('/te-customers/1/payments/103')->assertNotFound();
    $this->get('/te-customers/1/payments/103')->assertNotFound();
    $this->put('/te-customers/1/payments/102', ['reference' => 'x'])->assertNotFound();
    $this->get('/te-customers/1/payments/102')->assertNotFound();
});

it('restores and force deletes only the owner\'s trashed rows', function (): void {
    TePayment::find(101)->delete();
    TePayment::find(102)->delete();
    $this->put('/te-customers/1/payments/102/restore')->assertNotFound();
    $this->delete('/te-customers/1/payments/102/force')->assertNotFound();
    $this->put('/te-customers/1/payments/bulk-restore', ['mode' => 'explicit', 'records' => ['101', '102'], 'payments' => ['filters' => ['trashed' => 'with']]]);
    expect(TePayment::withTrashed()->find(102)->trashed())->toBeTrue();
    $this->put('/te-customers/1/payments/101/restore')->assertRedirect();
    expect(TePayment::find(101))->not->toBeNull();
});

it('bulk deletes only the owner\'s rows over custom keys', function (): void {
    $this->post('/te-customers/1/payments/bulk-destroy', ['mode' => 'explicit', 'records' => ['101', '102']])->assertRedirect();
    expect(TePayment::pluck('id')->all())->toBe([102, 103]);
});

it('refuses a create that a constrained through relation would not reach', function (): void {
    $this->post('/te-customers/1/p-payments', ['order_number' => 'OR-1', 'reference' => 'X-new'])->assertSessionHasErrors();
    expect(TePayment::where('reference', 'X-new')->exists())->toBeFalse();
});

it('bulk deletes every matching owner row in all mode, keeping the deselected one', function (): void {
    TePayment::insert(['id' => 104, 'order_number' => 'OR-1', 'reference' => 'P-ours-2']);
    $this->post('/te-customers/1/payments/bulk-destroy', ['mode' => 'all', 'deselected' => ['104']])->assertRedirect();
    expect(TePayment::orderBy('id')->pluck('id')->all())->toBe([102, 103, 104]);
});

it('answers the options route for another owner\'s row as missing', function (): void {
    $this->get('/te-customers/1/payments/options/order_number?row=102')->assertNotFound();
});
