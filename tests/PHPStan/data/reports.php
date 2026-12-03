<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\PHPStan\Data;

use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Filters\Filter;

TextInput::make('a')->visible(fn ($gett): bool => true);
TextInput::make('a')->label(fn (?string $operaton): string => 'x');
TextInput::make('a')->label(fn (mixed $stat): string => 'x');
TextInput::make('a')->visible(condition: fn ($gett): bool => true);
Action::make('a')->visible(fn ($recrod) => true);
TextColumn::make('a')->label(fn ($recrod): string => 'x');
Filter::make('a')->label(fn ($foo): string => 'x');
Count::make()->label(fn ($record): string => 'x');
ColumnGroup::make(fn ($typo): string => 'x', []);
Select::make('a')->options(fn (?string $serach): array => []);
Action::make('a')->visible(fn (string $record): bool => true);
TextInput::make('a')->visible(fn (Get $set): bool => true);
TextInput::make('a')->visible(fn (int $operation): bool => true);
Section::make('a')->secondary(fn (Get $get): string => 'no');
TextInput::make('a')->disabled(fn () => 'no');
TextInput::make('a')->label(fn (): int => 5);
Select::make('a')->searchDebounce(fn (): string => 'slow');
TextInput::make('a')->visible(fn (self $typo): bool => true);
TextInput::make('a')->visible(fn (parent $typo): bool => true);
Section::make('a')->disabled(fn (): string => 'no');
TextInput::make('a')->integer(fn (): string => 'no');
