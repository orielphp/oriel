<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\PHPStan\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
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
// So is one that reaches the wire (resolveProps() casts it) and one a strict reader used to hold.
Section::make('a')->secondary(fn (Get $get): string => 'no');
Section::make('a')->disabled(fn (): string => 'no');
TextInput::make('a')->disabled(fn () => 'no');
TextInput::make('a')->integer(fn (): string => 'no');
TextInput::make('a')->email(fn () => 'yes');
Table::make('a')->striped(fn (): string => 'yes');
Select::make('a')->options(fn (): string => 'wide, so the rule says nothing');
Action::make('a')->action(fn (): Notification => Notification::make());
Table::make('a')->filtersApplyAction(fn ($default): string => 'Apply '.$default);

// A pure callback the builder calls by position is not judged, whatever its parameters are named.
Table::make('a')->recordLabelUsing(fn ($whatever): string => 'x');
Table::make('a')->filtersTriggerAction(fn ($weird) => $weird);
Table::make('a')->modifyUngroupedRecordActionsUsing(fn ($action) => $action);
TextInput::make('a')->walk(fn ($anything) => null);
Action::make('a')->using(fn ($unknown) => null);
Action::make('a')->pageDefaults(fn ($weird) => 'x', fn ($odd) => 'y');

// One the builder calls by name: every name it injects, in any order and any subset, a class the
// container builds, a default, and a return the rule never judges.
TextInput::make('a')->afterStateUpdated(fn (Get $get, Set $set, $state, $old, ?string $operation) => null);
TextInput::make('a')->afterStateUpdated(fn () => null);
TextInput::make('a')->afterStateUpdated(fn (Request $request, $typo = 5) => null);
TextInput::make('a')->afterStateUpdated(fn (): string => 'anything');
Action::make('a')->after(fn (Row $record, array $arguments, $records, array $data, Action $action, $page) => null);
Action::make('a')->before(fn () => null);
Table::make('a')->modifyQueryUsing(fn ($query, bool $isResolvingRecord) => null);
Table::make('a')->searchUsing(fn ($query, ?string $search) => $query);
TextColumn::make('a')->formatStateUsing(fn ($state, $record, TextColumn $column) => 'x');
TextInputColumn::make('a')->afterStateUpdated(fn ($state, $record) => null);
Filter::make('a')->query(fn ($query, array $data, $state) => $query);
Group::make('a')->getTitleFromRecordUsing(fn ($record, $key) => 'x');
