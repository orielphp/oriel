<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Support\Collection;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/*
 * ADR-0017 amendment: the evaluator's order is v5's (EvaluatesClosures.php:43-103). A held value
 * answers a class-typed parameter only as v5's typed injections do: by its own class, the record
 * also as a Model, a query or a collection by its base. An interface or a parent class the record
 * also satisfies is asked of the container, as in v5, so `Authenticatable $user` is the signed-in
 * user rather than a row that happens to be one.
 */

final class EvoUser extends AuthUser
{
    protected $table = 'evo_users';

    protected $guarded = [];
}

abstract class EvoBase extends Model {}

final class EvoChild extends EvoBase
{
    protected $guarded = [];
}

interface EvoLabelled {}

final class EvoLabelledRow extends Model implements EvoLabelled
{
    protected $guarded = [];
}

final class EvoLabeller implements EvoLabelled {}

/** @extends Builder<EvoChild> */
final class EvoBuilder extends Builder {}

/** Evaluates one closure as a field's default, the field drawn against the record. */
function evoDefault(?Model $record, Closure $default): mixed
{
    return Form::make()->action('/evo')->record($record)->schema([TextInput::make('x')->default($default)])->toNode()['children'][0]['props']['default'] ?? null;
}

it('asks the container for an interface the record also implements, as v5 does', function (): void {
    $row = new EvoUser(['name' => 'Row']);
    $viewer = new EvoUser(['name' => 'Viewer']);
    $this->actingAs($viewer);

    expect(evoDefault($row, fn (Authenticatable $user): string => (string) $user->getAttribute('name')))->toBe('Viewer');
});

it('hands a custom interface to the container, not to the record that implements it', function (): void {
    app()->bind(EvoLabelled::class, EvoLabeller::class);

    expect(evoDefault(new EvoLabelledRow, fn (EvoLabelled $labelled): string => $labelled::class))->toBe(EvoLabeller::class);
});

it('still hands the record to Model and to its own class, the cases v5 keeps', function (): void {
    $row = new EvoChild(['name' => 'Apollo']);

    expect(evoDefault($row, fn (Model $row): string => (string) $row->getAttribute('name')))->toBe('Apollo')
        ->and(evoDefault($row, fn (EvoChild $child): string => (string) $child->getAttribute('name')))->toBe('Apollo');
});

it('hands a parent class of the record nothing, rather than the record', function (): void {
    $row = new EvoChild(['name' => 'Apollo']);

    expect(evoDefault($row, fn (?EvoBase $base = null): string => $base === null ? 'none' : 'record'))->toBe('none');
});

it('never builds a fresh model the container has no binding for', function (): void {
    expect(evoDefault(null, fn (?EvoChild $child = null): string => $child === null ? 'none' : 'fresh'))->toBe('none');
});

it('falls to the default for the abstract Model base when the bag holds no record', function (): void {
    expect(evoDefault(null, fn (?Model $row = null): string => $row === null ? 'none' : 'fresh'))->toBe('none');
});

it('refuses a non-nullable model it cannot supply, naming the parameter', function (): void {
    expect(fn () => evoDefault(new EvoChild, fn (EvoBase $base): string => 'x'))->toThrow(InvalidArgumentException::class, '$base');
});

it('hands the evaluating component to a type it satisfies, as v5\'s self step does', function (): void {
    $field = TextInput::make('x');
    $seen = null;
    Form::make()->schema([$field->default(function (Field $input) use (&$seen): string {
        $seen = $input;

        return 'x';
    })])->toNode();

    expect($seen)->toBe($field);
});

it('keeps the named injections and the typed utilities', function (): void {
    expect(evoDefault(new EvoChild(['name' => 'Apollo']), fn (Get $read, ?Model $record): string => $read::class.'|'.$record?->getAttribute('name')))->toBe(Get::class.'|Apollo');
});

it('hands a query and a collection to their base types, as v5\'s typed injections do', function (): void {
    $query = new EvoBuilder(EvoChild::query()->getQuery());
    $records = new EloquentCollection([new EvoChild]);
    $evaluator = new class
    {
        use EvaluatesClosures;

        public function run(Closure $closure, array $named): mixed
        {
            return $this->evaluate($closure, $named);
        }
    };

    expect($evaluator->run(fn (Builder $q): bool => $q === $query, ['query' => $query]))->toBeTrue()
        ->and($evaluator->run(fn (Collection $rows): bool => $rows === $records, ['records' => $records]))->toBeTrue();
});

it('hands a mount the signed-in user for Authenticatable, and the record by name', function (): void {
    $row = new EvoUser(['name' => 'Row']);
    $this->actingAs(new EvoUser(['name' => 'Viewer']));
    $seen = [];

    Action::make('Audit')->key('audit')->action('/audit')->record($row)->schema([TextInput::make('note')])
        ->mountUsing(function (Authenticatable $user, ?Model $record, ?MountedAction $parentAction) use (&$seen): void {
            $seen = [$user->getAttribute('name'), $record?->getAttribute('name')];
        })
        ->mountErrors([]);

    expect($seen)->toBe(['Viewer', 'Row']);
});
