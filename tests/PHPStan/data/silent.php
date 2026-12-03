<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\PHPStan\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Filters\Filter;

final class Row extends Model {}

/** @var mixed $unknown */
$unknown = null;
$held = fn ($gett): bool => true;

// Any order, any subset, no parameters.
TextInput::make('a')->visible(fn (Set $set, Get $get): bool => true);
TextInput::make('a')->visible(fn (): bool => true);
TextInput::make('a')->visible(fn ($get) => $get('x') === 'y');
TextInput::make('a')->visible(fn (?string $operation, ?string $context, ?string $model): bool => true);

// A narrower model, the array a records() table passes, and nothing declared.
Action::make('a')->visible(fn (Row $record): bool => true);
Action::make('a')->visible(fn (?Row $record): bool => true);
Action::make('a')->visible(fn (array $record): bool => true);
Action::make('a')->visible(fn (Model|array|null $record): bool => true);
Action::make('a')->visible(fn (mixed $record): bool => true);

// The evaluator resolves these by type or from the container, or takes the default.
TextInput::make('a')->visible(fn (Request $request): bool => true);
TextInput::make('a')->visible(fn (?Request $anything): bool => true);
TextInput::make('a')->visible(fn (?Request $anything): bool => true);
TextInput::make('a')->visible(fn (Get $anything, Set $other): bool => true);
TextInput::make('a')->visible(fn (Get ...$get): bool => true);
TextInput::make('a')->visible(fn ($typo = 5): bool => true);
TextInput::make('a')->visible(fn (?string $typo = null): bool => true);

// Not a literal, or a receiver the rule cannot know.
TextInput::make('a')->visible($held);
TextInput::make('a')->visible(strlen(...));
$unknown->visible(fn ($gett): bool => true);
$unknown->make('a')->visible(fn ($gett): bool => true);

// Each family's extras.
Action::make('a')->visible(fn (array $arguments, $records, array $data, Action $action, int $count): bool => true);
TextColumn::make('a')->label(fn ($state, $record, TextColumn $column, string $direction): string => 'x');
Filter::make('a')->label(fn ($data, $query, $state, $filter): string => 'x');
Count::make()->label(fn ($query, $records, string $attribute, $summarizer): string => 'x');
Select::make('a')->options(fn (?string $search, $value, array $values, array $data, Select $select): array => []);
Table::make('a')->emptyStateHeading(fn ($search, $filters, int $recordsPerPage, $activeTab): string => 'x');

// What the closure returns.
TextInput::make('a')->visible(fn (): ?bool => null);
TextInput::make('a')->visible(fn (): bool => true);
TextInput::make('a')->label(fn (): ?string => null);
TextInput::make('a')->label(function (): void {});
TextInput::make('a')->label(fn () => 'x'.'y');
TextInput::make('a')->label(fn (mixed $state) => $state);
// A bool option is cast where it is read, so any answer is fine there (visible, hidden, a table column's flags).
TextInput::make('a')->visible(fn (): string => 'x');
TextInput::make('a')->visible(fn (Get $get) => $get('status'));
TextInput::make('a')->hidden(fn (): int => 1);
Action::make('a')->visible(fn (Row $record) => $record->getAttribute('status'));
TextColumn::make('a')->hidden(fn (): string => 'x');
Select::make('a')->options(fn (): string => 'wide, so the rule says nothing');
Action::make('a')->action(fn (): Notification => Notification::make());
Table::make('a')->filtersApplyAction(fn ($default): string => 'Apply '.$default);

// A pure callback is not judged: some are called with positional arguments.
TextInput::make('a')->afterStateUpdated(fn ($whatever) => null);
Table::make('a')->recordLabelUsing(fn ($whatever): string => 'x');
