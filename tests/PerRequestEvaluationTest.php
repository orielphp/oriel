<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * An author hook that reads the database runs once per request, however many passes of the page
 * ask for what it answers: a relationship select's options and a relationship filter's options
 * each cost one query on a first paint.
 */
class PreBrand extends Model
{
    protected $table = 'pre_brands';

    protected $guarded = [];

    public $timestamps = false;
}

class PreProduct extends Model
{
    protected $table = 'pre_products';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<PreBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(PreBrand::class, 'pre_brand_id');
    }
}

class PreProductsPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/products')->model(PreProduct::class)->schema([
                Select::make('pre_brand_id')->relationship('brand', 'name')->preload(),
            ]),
            Table::make('products')->query(PreProduct::query())->columns([TextColumn::make('name')])->filters([
                SelectFilter::make('brand')->relationship('brand', 'name')->preload(),
            ]),
        ];
    }
}

class PreProductRequest extends FormRequest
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

class PreProductResource extends Resource
{
    protected static ?string $model = PreProduct::class;

    protected static ?string $storeRequest = PreProductRequest::class;

    protected static ?string $updateRequest = PreProductRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('pre_brand_id')->relationship('brand', 'name')->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(PreProduct::query())->columns([TextColumn::make('name')])->filters([
            SelectFilter::make('brand')->relationship('brand', 'name')->preload(),
        ]);
    }
}

/** @return list<string> */
function preBrandReads(Closure $request): array
{
    $reads = [];

    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        if (str_contains($query->sql, 'from "pre_brands"')) {
            $reads[] = $query->sql;
        }
    });

    $request();

    return $reads;
}

beforeEach(function (): void {
    Schema::create('pre_brands', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pre_products', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('pre_brand_id')->nullable();
    });
    PreBrand::query()->insert([['name' => 'Acme'], ['name' => 'Zenith']]);
    PreProduct::query()->insert([['name' => 'Lamp', 'pre_brand_id' => 1]]);
});

afterEach(function (): void {
    Schema::dropIfExists('pre_products');
    Schema::dropIfExists('pre_brands');
});

it('reads a relationship select\'s and a relationship filter\'s options once each on a first paint', function (): void {
    $reads = [];

    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        if (str_contains($query->sql, 'from "pre_brands"')) {
            $reads[] = $query->sql;
        }
    });

    invokePage(new PreProductsPage, inertiaRequest('/products'));

    expect($reads)->toHaveCount(2);
});

it('reads a resource list\'s relationship filter options once per request', function (): void {
    PreProductResource::routes('pre-products');

    expect(preBrandReads(fn () => test()->get('/pre-products', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()))->toHaveCount(1);
});

it('reads a resource edit page\'s relationship select options once per request', function (): void {
    PreProductResource::routes('pre-products');

    expect(preBrandReads(fn () => test()->get('/pre-products/1/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()))->toHaveCount(1);
});
