<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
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
 * A relation manager over HasManyThrough and HasOneThrough (ADR-0162 member 1), v5's demo case: a
 * customer's payments reached through their orders. v5 creates over a through relation with a
 * plain save (CreateAction's through branch) and edits and deletes through the relation's query;
 * Oriel adds the check v5 leaves to the order Select's in-rule, that a written payment is still
 * reachable through the owner.
 */
class TrCustomer extends Model
{
    protected $table = 'tr_customers';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<TrOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(TrOrder::class, 'customer_id');
    }

    /** @return HasManyThrough<TrPayment, TrOrder, $this> */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(TrPayment::class, TrOrder::class, 'customer_id', 'order_id');
    }

    /** @return HasOneThrough<TrPayment, TrOrder, $this> */
    public function firstPayment(): HasOneThrough
    {
        return $this->hasOneThrough(TrPayment::class, TrOrder::class, 'customer_id', 'order_id');
    }
}

class TrOrder extends Model
{
    protected $table = 'tr_orders';

    protected $guarded = [];

    public $timestamps = false;
}

class TrPayment extends Model
{
    protected $table = 'tr_payments';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<TrOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(TrOrder::class, 'order_id');
    }
}

class TrPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['order_id' => ['sometimes', 'integer'], 'reference' => ['required', 'string']];
    }
}

class TrCustomerResource extends Resource
{
    protected static ?string $model = TrCustomer::class;

    protected static ?string $slug = 'tr-customers';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(TrCustomer::query())->columns([TextColumn::make('name')]);
    }
}

class TrPaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $storeRequest = TrPaymentRequest::class;

    protected static ?string $updateRequest = TrPaymentRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('reference')->searchable()->sortable(), TextColumn::make('order.number')->sortable()]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('order_id'), TextInput::make('reference')]);
    }
}

class TrFirstPaymentRelationManager extends RelationManager
{
    protected static string $relationship = 'firstPayment';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('reference')]);
    }
}

beforeEach(function (): void {
    Schema::create('tr_customers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('tr_orders', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('customer_id');
        $table->string('number');
    });
    Schema::create('tr_payments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('order_id');
        $table->string('reference');
    });

    TrCustomer::insert([['id' => 1, 'name' => 'Ours'], ['id' => 2, 'name' => 'Theirs']]);
    TrOrder::insert([['id' => 1, 'customer_id' => 1, 'number' => 'OR-1'], ['id' => 2, 'customer_id' => 2, 'number' => 'OR-2']]);
    // Payment keys that never equal an order key, so a row keyed by the joined order's id shows.
    TrPayment::insert([['id' => 101, 'order_id' => 1, 'reference' => 'P-ours'], ['id' => 102, 'order_id' => 2, 'reference' => 'P-theirs']]);

    Route::get('/tr-customers/{record}/edit', fn (): string => '')->name('tr-customers.edit');
    TrPaymentsRelationManager::routes(TrCustomerResource::class);
});

it('lists only the owner\'s records reached through the intermediate model, keyed by their own key', function (): void {
    app()->instance('request', new Request);

    $rows = TrPaymentsRelationManager::getTable(TrCustomer::find(1))->toNode()['props']['rows'];

    expect(array_column($rows, '_key'))->toBe(['101'])
        ->and($rows[0]['reference'] ?? $rows[0]['cells']['reference'] ?? null)->not->toBeNull();
});

it('sorts and searches a through table on its own and a related column without an ambiguous column', function (): void {
    app()->instance('request', new Request(['payments' => ['sort' => '-order.number', 'search' => 'ours']]));

    expect(array_column(TrPaymentsRelationManager::getTable(TrCustomer::find(1))->toNode()['props']['rows'], '_key'))->toBe(['101']);

    app()->instance('request', new Request(['payments' => ['sort' => 'reference']]));

    expect(array_column(TrPaymentsRelationManager::getTable(TrCustomer::find(1))->toNode()['props']['rows'], '_key'))->toBe(['101']);
});

it('creates through the relation when the intermediate key is the owner\'s, and refuses one outside the owner\'s set', function (): void {
    $this->post('/tr-customers/1/payments', ['order_id' => 1, 'reference' => 'P-new'])->assertRedirect()->assertSessionHasNoErrors();

    expect(TrPayment::where('reference', 'P-new')->value('order_id'))->toBe(1);

    $this->post('/tr-customers/1/payments', ['order_id' => 2, 'reference' => 'P-forged'])->assertSessionHasErrors('order_id');

    expect(TrPayment::where('reference', 'P-forged')->exists())->toBeFalse();
});

it('refuses an update that moves the record out of the owner\'s reach, and leaves it as it was', function (): void {
    TrOrder::insert(['id' => 3, 'customer_id' => 1, 'number' => 'OR-3']);

    $this->put('/tr-customers/1/payments/101', ['order_id' => 3, 'reference' => 'Moved within'])->assertRedirect()->assertSessionHasNoErrors();

    expect(TrPayment::find(101)->order_id)->toBe(3);

    $this->put('/tr-customers/1/payments/101', ['order_id' => 2, 'reference' => 'Moved away'])->assertSessionHasErrors('order_id');

    expect(TrPayment::find(101)->only('order_id', 'reference'))->toBe(['order_id' => 3, 'reference' => 'Moved within']);
});

it('edits and deletes only the owner\'s records, answering another owner\'s key as missing', function (): void {
    $this->put('/tr-customers/1/payments/102', ['reference' => 'Forged'])->assertNotFound();
    $this->delete('/tr-customers/1/payments/102')->assertNotFound();
    $this->post('/tr-customers/1/payments/bulk-destroy', ['mode' => 'explicit', 'records' => ['102']])->assertRedirect();

    expect(TrPayment::find(102)?->reference)->toBe('P-theirs');

    $this->delete('/tr-customers/1/payments/101')->assertRedirect();

    expect(TrPayment::find(101))->toBeNull();
});

it('binds neither the attach nor the associate family on a through manager, and its factories name why', function (): void {
    Route::getRoutes()->refreshNameLookups();
    $names = array_keys(Route::getRoutes()->getRoutesByName());

    expect($names)->toContain('tr-customers.payments.store')
        ->and($names)->not->toContain('tr-customers.payments.associate')
        ->and($names)->not->toContain('tr-customers.payments.attach')
        ->and(fn () => TrPaymentsRelationManager::attachAction(TrCustomerResource::class, TrCustomer::find(1)))->toThrow(InvalidArgumentException::class, 'a HasManyThrough')
        ->and(fn () => TrPaymentsRelationManager::associateAction(TrCustomerResource::class, TrCustomer::find(1)))->toThrow(InvalidArgumentException::class, 'a HasManyThrough');
});

it('reads a HasOneThrough manager\'s one row', function (): void {
    app()->instance('request', new Request);

    expect(array_column(TrFirstPaymentRelationManager::getTable(TrCustomer::find(2))->toNode()['props']['rows'], '_key'))->toBe(['102']);
});

it('bulk deletes the owner\'s selected records through the relation', function (): void {
    TrPayment::insert(['id' => 103, 'order_id' => 1, 'reference' => 'P-ours-2']);

    $this->post('/tr-customers/1/payments/bulk-destroy', ['mode' => 'explicit', 'records' => ['101', '102', '103']])->assertRedirect();

    expect(TrPayment::pluck('id')->all())->toBe([102]);
});
