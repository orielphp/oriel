<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Testing\SchemaAssertions as Assert;
use Oriel\Oriel\Testing\TestAction;
use PHPUnit\Framework\AssertionFailedError;

/*
 * v5's assertActionExists() family over the drawn tree (ADR-0176 amendment). An action that is
 * not visible is left out of the node, so Visible is Exists and Hidden is DoesNotExist for a page
 * or a table action. A row differs: its actions are drawn for the table and hidden or disabled
 * per row, so TestAction::table($record) asks the row.
 */

class AaaPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Publish')->key('publish')->action(static fn (): null => null),
            Action::make('Secret')->key('secret')->hidden()->action(static fn (): null => null),
            Action::make('Archive')->key('archive')->disabled()->action(static fn (): null => null),
            Table::make('trees')
                ->records([['_key' => 'a', 'name' => 'Alder', 'locked' => true], ['_key' => 'b', 'name' => 'Birch', 'locked' => false]])
                ->columns([TextColumn::make('name')])
                ->headerActions([Action::make('Import')->key('import')->action(static fn (): null => null)])
                ->recordActions([
                    Action::make('Fell')->key('fell')->hidden(fn (array $record): bool => $record['locked'])->action(static fn (): null => null),
                    Action::make('Lock')->key('lock')->disabled(fn (array $record): bool => $record['locked'])->action(static fn (): null => null),
                ])
                ->toolbarActions([BulkAction::make('Fell all')->key('fell-all')->action(static fn (): null => null)]),
        ];
    }
}

function aaaPage(): mixed
{
    Route::middleware('web')->group(fn () => Page::route('aaa', AaaPage::class));

    return test()->get('/aaa', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
}

function aaaFails(Closure $assertion): void
{
    expect($assertion)->toThrow(AssertionFailedError::class);
}

it('finds a page action, a table action and a bulk action by key', function (): void {
    $page = aaaPage();

    Assert::assertActionExists($page, 'publish');
    Assert::assertActionExists($page, TestAction::make('import')->table());
    Assert::assertActionExists($page, TestAction::make('fell')->table());
    Assert::assertActionExists($page, TestAction::make('fell-all')->bulk());
    Assert::assertActionDoesNotExist($page, 'nothing');
    Assert::assertActionDoesNotExist($page, 'secret');
    aaaFails(fn () => Assert::assertActionExists($page, 'secret'));
    aaaFails(fn () => Assert::assertActionDoesNotExist($page, 'publish'));
});

it('treats a page action\'s Visible as Exists and Hidden as DoesNotExist', function (): void {
    $page = aaaPage();

    Assert::assertActionVisible($page, 'publish');
    Assert::assertActionHidden($page, 'secret');
    aaaFails(fn () => Assert::assertActionVisible($page, 'secret'));
    aaaFails(fn () => Assert::assertActionHidden($page, 'publish'));
});

it('reads enabled and disabled from the drawn action', function (): void {
    $page = aaaPage();

    Assert::assertActionEnabled($page, 'publish');
    Assert::assertActionDisabled($page, 'archive');
    aaaFails(fn () => Assert::assertActionEnabled($page, 'archive'));
    aaaFails(fn () => Assert::assertActionDisabled($page, 'publish'));
    aaaFails(fn () => Assert::assertActionDisabled($page, 'secret'));
});

it('asks a row for an action the table hides or disables per row', function (): void {
    $page = aaaPage();

    Assert::assertActionVisible($page, TestAction::make('fell')->table('b'));
    Assert::assertActionHidden($page, TestAction::make('fell')->table('a'));
    Assert::assertActionExists($page, TestAction::make('fell')->table('a'));
    Assert::assertActionEnabled($page, TestAction::make('lock')->table('b'));
    Assert::assertActionDisabled($page, TestAction::make('lock')->table('a'));
    aaaFails(fn () => Assert::assertActionVisible($page, TestAction::make('fell')->table('a')));
    aaaFails(fn () => Assert::assertActionDisabled($page, TestAction::make('lock')->table('b')));
});

it('reads a component or a node too', function (): void {
    $action = Action::make('Plain')->key('plain')->url('/plain');

    Assert::assertActionExists($action, 'plain');
    Assert::assertActionExists($action->toNode(), 'plain');
    Assert::assertActionDoesNotExist($action, 'other');
});
