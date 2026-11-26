<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasDescription;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

// ADR-0156: an enum class as the options, label, colour, icon and description source.

enum EnoStatus: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case New = 'new';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): ?string
    {
        return match ($this) {
            self::New => 'info',
            self::Shipped => 'success',
            self::Cancelled => null,
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::New => 'clock',
            self::Shipped => 'check',
            self::Cancelled => 'circle-x',
        };
    }

    public function getDescription(): ?string
    {
        return $this === self::New ? 'Not yet packed' : null;
    }
}

enum EnoPlain: string
{
    case Draft = 'draft';
    case Live = 'live';
}

enum EnoPriority: int implements HasLabel
{
    case Low = 1;
    case High = 2;

    public function getLabel(): string
    {
        return $this->name.' priority';
    }
}

enum EnoLevel: int
{
    case Off = 0;
    case On = 1;
}

enum EnoSize
{
    case Small;
    case Large;
}

class EnoOrder extends Model
{
    protected $table = 'eno_orders';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['status' => EnoStatus::class, 'priority' => EnoPriority::class];
    }
}

class EnoOrderRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return EnoOrderResource::requestForm();
    }
}

class EnoOrderResource extends Resource
{
    protected static ?string $model = EnoOrder::class;

    protected static ?string $updateRequest = EnoOrderRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('status')->options(EnoStatus::class)->searchable()->required(),
            ToggleButtons::make('priority')->options(EnoPriority::class)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(EnoOrder::query())->columns([
            TextColumn::make('status')->badge(),
            TextColumn::make('priority'),
        ])->filters([SelectFilter::make('status')->options(EnoStatus::class)]);
    }
}

/** @param  array<string, mixed>  $data */
function enoPasses(Field $field, array $data): bool
{
    $name = (string) $field->toNode()['props']['name'];

    return Validator::make($data, [
        $name => $field->getValidationRules(),
        $name.'.*' => $field->getNestedRecursiveValidationRules(),
    ])->passes();
}

dataset('enum option fields', [
    'select' => fn (): Field => Select::make('status'),
    'radio' => fn (): Field => Radio::make('status'),
    'checkbox list' => fn (): Field => CheckboxList::make('status'),
    'toggle buttons' => fn (): Field => ToggleButtons::make('status'),
]);

it('lists an enum\'s cases as options, keyed by value and labelled by HasLabel', function (Field $field): void {
    expect($field->options(EnoStatus::class)->toNode()['props']['options'])->toBe([
        ['value' => 'new', 'label' => 'New'],
        ['value' => 'shipped', 'label' => 'Shipped'],
        ['value' => 'cancelled', 'label' => 'Cancelled'],
    ]);
})->with('enum option fields');

it('labels a case by its name without HasLabel and keys a pure enum by name, as v5 does', function (Field $field): void {
    expect((clone $field)->options(EnoPlain::class)->toNode()['props']['options'])->toBe([
        ['value' => 'draft', 'label' => 'Draft'],
        ['value' => 'live', 'label' => 'Live'],
    ])->and($field->options(EnoSize::class)->toNode()['props']['options'])->toBe([
        ['value' => 'Small', 'label' => 'Small'],
        ['value' => 'Large', 'label' => 'Large'],
    ]);
})->with('enum option fields');

it('keeps an int-backed value an integer on the wire', function (): void {
    expect(Select::make('priority')->options(EnoPriority::class)->toNode()['props']['options'])->toBe([
        ['value' => 1, 'label' => 'Low priority'],
        ['value' => 2, 'label' => 'High priority'],
    ]);
});

it('keys an int-backed enum whose values start at 0 by its values, not its names', function (): void {
    $pairs = [['value' => 0, 'label' => 'Off'], ['value' => 1, 'label' => 'On']];

    expect(ToggleButtons::make('level')->options(EnoLevel::class)->toNode()['props']['options'])->toBe($pairs)
        ->and(SelectColumn::make('level')->options(EnoLevel::class)->toArray()['options'])->toBe($pairs)
        ->and(enoPasses(Select::make('level')->options(EnoLevel::class), ['level' => 0]))->toBeTrue()
        ->and(enoPasses(Select::make('level')->options(EnoLevel::class), ['level' => 'Off']))->toBeFalse();
});

it('refuses a string that is not an enum class when it serializes', function (Field $field): void {
    expect(fn () => $field->options('App\\Missing')->toNode())->toThrow(InvalidArgumentException::class, '"App\\Missing" is not an enum')
        ->and(fn () => SelectFilter::make('status')->options('App\\Missing')->toArray())->toThrow(InvalidArgumentException::class, 'is not an enum')
        ->and(fn () => SelectColumn::make('status')->options('App\\Missing')->toArray())->toThrow(InvalidArgumentException::class, 'is not an enum');
})->with('enum option fields');

it('takes the options from enum() alone, and lets declared options win over it', function (): void {
    expect(Select::make('status')->enum(EnoPlain::class)->toNode()['props']['options'])->toHaveCount(2)
        ->and(Select::make('status')->options(['a' => 'A'])->enum(EnoPlain::class)->toNode()['props']['options'])->toBe([['value' => 'a', 'label' => 'A']]);
});

it('takes an enum class a closure returns', function (): void {
    expect(Radio::make('status')->options(fn (): string => EnoPlain::class)->toNode()['props']['options'][1])->toBe(['value' => 'live', 'label' => 'Live']);
});

it('refuses a value that is not a case and accepts one that is', function (Field $field): void {
    $field->options(EnoStatus::class);
    $multiple = $field instanceof CheckboxList;

    expect(enoPasses($field, ['status' => $multiple ? ['shipped', 'lost'] : 'lost']))->toBeFalse()
        ->and(enoPasses($field, ['status' => $multiple ? ['shipped', 'new'] : 'shipped']))->toBeTrue();
})->with('enum option fields');

it('accepts an int-backed case submitted as a string and refuses a number that is not a case', function (): void {
    $field = Select::make('priority')->options(EnoPriority::class);

    expect(enoPasses($field, ['priority' => '2']))->toBeTrue()
        ->and(enoPasses($field, ['priority' => '3']))->toBeFalse();
});

it('fills unset ToggleButtons colours and icons from the enum, a null colour left out', function (): void {
    $props = ToggleButtons::make('status')->options(EnoStatus::class)->toNode()['props'];

    expect($props['colors'])->toBe(['new' => 'info', 'shipped' => 'success'])
        ->and($props['icons'])->toBe(['new' => 'clock', 'shipped' => 'check', 'cancelled' => 'circle-x']);
});

it('keeps declared ToggleButtons maps over the enum\'s, and adds none for an enum without the contract', function (): void {
    $declared = ToggleButtons::make('status')->options(EnoStatus::class)->colors(['new' => 'danger'])->icons(['new' => 'x'])->toNode()['props'];
    $plain = ToggleButtons::make('status')->options(EnoPlain::class)->toNode()['props'];

    expect($declared['colors'])->toBe(['new' => 'danger'])
        ->and($declared['icons'])->toBe(['new' => 'x'])
        ->and($plain)->not->toHaveKeys(['colors', 'icons'])
        ->and(ToggleButtons::make('status')->options(EnoStatus::class)->toNode()['props'])->toHaveKeys(['colors', 'icons']);
});

it('fills unset Radio and CheckboxList descriptions from the enum, keeping declared ones', function (): void {
    expect(Radio::make('status')->options(EnoStatus::class)->toNode()['props']['descriptions'])->toBe(['new' => 'Not yet packed'])
        ->and((array) CheckboxList::make('status')->options(EnoStatus::class)->toNode()['props']['descriptions'])->toBe(['new' => 'Not yet packed'])
        ->and(Radio::make('status')->options(EnoStatus::class)->descriptions(['shipped' => 'Gone'])->toNode()['props']['descriptions'])->toBe(['shipped' => 'Gone'])
        ->and(Radio::make('status')->options(EnoPlain::class)->toNode()['props'])->not->toHaveKey('descriptions');
});

it('serves a searchable enum select from its embedded options, with no options route', function (): void {
    $select = EnoOrderResource::requestForm()->toNode()['children'][0]['props'];

    expect($select['options'])->toHaveCount(3)
        ->and($select)->not->toHaveKey('optionsUrl');
});

it('lists enum options on a SelectFilter and applies a case, ignoring a value that is not one', function (): void {
    Schema::create('eno_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('status');
        $table->unsignedTinyInteger('priority');
    });
    EnoOrder::create(['status' => EnoStatus::New, 'priority' => EnoPriority::Low]);
    EnoOrder::create(['status' => EnoStatus::Shipped, 'priority' => EnoPriority::High]);

    $table = Table::make('orders')->query(EnoOrder::query())->columns([TextColumn::make('status')])
        ->filters([SelectFilter::make('status')->options(EnoStatus::class), SelectFilter::make('priority')->options(EnoPriority::class)]);

    app()->instance('request', Request::create('/orders'));
    $filters = $table->toNode()['props']['filters'];

    expect($filters[0]['options'])->toBe([
        ['value' => 'new', 'label' => 'New'],
        ['value' => 'shipped', 'label' => 'Shipped'],
        ['value' => 'cancelled', 'label' => 'Cancelled'],
    ])
        ->and($filters[1]['options'][1])->toBe(['value' => '2', 'label' => 'High priority'])
        ->and($table->matchingKeys(Request::create('/orders?filter[status][value]=shipped')))->toHaveCount(1)
        ->and($table->matchingKeys(Request::create('/orders?filter[priority][value]=1')))->toHaveCount(1)
        ->and($table->matchingKeys(Request::create('/orders?filter[status][value]=lost')))->toHaveCount(2);

    Schema::dropIfExists('eno_orders');
});

it('lists enum options on a SelectColumn, draws a cast case as its value, and refuses a value that is not a case', function (): void {
    $table = Table::make('orders')
        ->columns([SelectColumn::make('status')->options(EnoStatus::class)->updateStateUsing('/cell')])
        ->records([['_key' => '1', 'status' => EnoStatus::Shipped]]);
    $column = SelectColumn::make('status')->options(EnoStatus::class);

    expect($column->toArray()['options'][0])->toBe(['value' => 'new', 'label' => 'New'])
        ->and($column->serializeCell(EnoStatus::Shipped))->toBe(['value' => 'shipped'])
        ->and($table->validateEdit('status', 'cancelled', ['_key' => '1', 'status' => EnoStatus::Shipped]))->toBe('cancelled')
        ->and(fn () => $table->validateEdit('status', 'lost', ['_key' => '1', 'status' => EnoStatus::Shipped]))->toThrow(ValidationException::class);
});

it('draws a case through TextColumn as its label, with its colour and icon when none is set', function (): void {
    expect(TextColumn::make('status')->badge()->serializeCell(EnoStatus::Shipped))->toBe(['value' => 'Shipped', 'color' => 'success', 'icon' => 'check'])
        ->and(TextColumn::make('status')->serializeCell(EnoStatus::Cancelled))->toBe(['value' => 'Cancelled', 'icon' => 'circle-x']);
});

it('keeps a declared colour and icon over the enum\'s, and falls back when a closure answers null, as v5 does', function (): void {
    expect(TextColumn::make('status')->color('gray')->icon('star')->serializeCell(EnoStatus::Shipped))->toBe('Shipped')
        ->and(TextColumn::make('status')->color(fn (): ?string => null)->icon(fn (): string => 'star')->serializeCell(EnoStatus::Shipped))->toBe(['value' => 'Shipped', 'color' => 'success', 'icon' => 'star']);
});

it('hands formatStateUsing the case and draws a case it returns as its label, colour and icon still read from the raw case as in v5', function (): void {
    $seen = null;
    $column = TextColumn::make('status')->formatStateUsing(function (mixed $state) use (&$seen): EnoStatus {
        $seen = $state;

        return EnoStatus::New;
    });

    expect($column->serializeCell(EnoStatus::Shipped))->toBe(['value' => 'New', 'color' => 'success', 'icon' => 'check'])
        ->and($seen)->toBe(EnoStatus::Shipped);
});

it('draws a case without the contracts as its value, and a pure case as its name', function (): void {
    expect(TextColumn::make('status')->serializeCell(EnoPlain::Live))->toBe('live')
        ->and(TextColumn::make('size')->serializeCell(EnoSize::Large))->toBe('Large');
});

it('hands an IconColumn closure the case and labels the icon by the case\'s label', function (): void {
    $column = IconColumn::make('status')->icon(fn (mixed $state): string => $state === EnoStatus::Shipped ? 'truck' : 'clock')->color(fn (mixed $state): ?string => $state instanceof EnoStatus ? 'success' : null);

    expect($column->serializeCell(EnoStatus::Shipped))->toBe(['icon' => 'truck', 'color' => 'success', 'label' => 'Shipped']);
});

it('seeds a TextInputColumn with the backing value, never the label', function (): void {
    expect(TextInputColumn::make('status')->serializeCell(EnoStatus::Shipped))->toBe(['value' => 'shipped']);
});

it('draws a case through TextEntry exactly as through TextColumn', function (): void {
    $entry = Infolist::make()->record(['status' => EnoStatus::New])->schema([TextEntry::make('status')->badge()])->toNode()['children'][0]['props'];

    expect($entry['value'])->toBe(['value' => 'New', 'color' => 'info', 'icon' => 'clock']);
});

describe('an enum-cast attribute through a Resource', function (): void {
    beforeEach(function (): void {
        Schema::create('eno_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->unsignedTinyInteger('priority');
        });

        EnoOrderResource::routes();
    });

    afterEach(fn () => Schema::dropIfExists('eno_orders'));

    it('fills the form with the backing value and saves a submitted case back through the cast', function (): void {
        $order = EnoOrder::create(['status' => EnoStatus::New, 'priority' => EnoPriority::Low]);

        $form = $this->get("/eno-orders/{$order->id}/edit", ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.1');
        $fields = collect($form['children'])->keyBy('props.name');

        expect($fields['status']['props']['value'] ?? $fields['status']['props']['default'] ?? null)->toBe('new')
            ->and($fields['priority']['props']['value'] ?? $fields['priority']['props']['default'] ?? null)->toBe(1);

        $this->put("/eno-orders/{$order->id}", ['status' => 'shipped', 'priority' => '2'])->assertSessionHasNoErrors();

        expect($order->fresh()?->status)->toBe(EnoStatus::Shipped)
            ->and($order->fresh()?->priority)->toBe(EnoPriority::High);
    });

    it('refuses a submitted value that is not a case and leaves the record as it was', function (): void {
        $order = EnoOrder::create(['status' => EnoStatus::New, 'priority' => EnoPriority::Low]);

        $this->put("/eno-orders/{$order->id}", ['status' => 'lost', 'priority' => '3'])->assertSessionHasErrors(['status', 'priority']);

        expect($order->fresh()?->status)->toBe(EnoStatus::New);
    });

    it('draws the cast case in the list table as its label, colour and icon', function (): void {
        EnoOrder::create(['status' => EnoStatus::Shipped, 'priority' => EnoPriority::High]);

        $row = $this->get('/eno-orders', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.1.props.rows.0');

        expect($row['status'])->toBe(['value' => 'Shipped', 'color' => 'success', 'icon' => 'check'])
            ->and($row['priority'])->toBe('High priority');
    });

    it('filters the list by a case through the enum SelectFilter', function (): void {
        EnoOrder::create(['status' => EnoStatus::New, 'priority' => EnoPriority::Low]);
        EnoOrder::create(['status' => EnoStatus::Shipped, 'priority' => EnoPriority::High]);

        $table = $this->get('/eno-orders?filter[status][value]=shipped', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.1.props');

        expect($table['filters'][0]['options'][1])->toBe(['value' => 'shipped', 'label' => 'Shipped'])
            ->and(array_column($table['rows'], 'status'))->toBe([['value' => 'Shipped', 'color' => 'success', 'icon' => 'check']]);
    });
});
