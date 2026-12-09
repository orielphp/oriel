<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\CustomColumn;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Image;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Testing\SchemaAssertions;
use PHPUnit\Framework\AssertionFailedError;

function sttPage(): Stack
{
    return Stack::make()->schema([
        Heading::make('Orders overview'),
        Text::make('Everything shipped this week.'),
        Badge::make('Priority'),
        Callout::make('Delay expected')->description('Carriers are slow.'),
        Stat::make('Open orders', 42)->description('3 more than yesterday')->url('/orders?status=open'),
        Section::make('Shipping')->description('Where it goes')->schema([
            Form::make()->schema([
                TextInput::make('email')->label('Contact email')->helperText('Used for receipts.'),
                TextInput::make('token')->label('Secret label')->hiddenLabel(),
            ]),
        ]),
        Tabs::make('Order views')->tabs([Tab::make('History')->badge(5)->schema([Text::make('Past orders')])]),
        Action::make('Reorder')->url('/orders/reorder')->badge('New'),
        Infolist::make()->record(['ref' => 'ORD-9'])->schema([TextEntry::make('ref')->label('Reference')]),
        Icon::make('inbox'),
        Image::make('/img/logo.png', 'Company logo'),
    ]);
}

function sttTable(array $rows = [['_key' => '1', 'name' => 'Kettle', 'sku' => 'K-1', 'color' => '#ff0000']]): Table
{
    return Table::make('products')
        ->records($rows)
        ->columns([
            TextColumn::make('name')->label('Product name'),
            TextColumn::make('sku')->label('SKU code')->toggleable(isToggledHiddenByDefault: true),
            ColorColumn::make('color')->label('Swatch'),
        ])
        ->emptyStateHeading('Nothing to ship')
        ->emptyStateDescription('Add a product first.')
        ->recordActions([Action::make('Inspect')->url('/inspect')])
        ->headerActions([Action::make('Import products')->url('/import')]);
}

it('sees the text a reader reads across the drawn tree', function (): void {
    SchemaAssertions::assertSchemaSeeText(sttPage(), [
        'Orders overview', 'Everything shipped this week.', 'Priority', 'Delay expected', 'Carriers are slow.',
        'Open orders', '42', '3 more than yesterday', 'Shipping', 'Where it goes', 'Contact email', 'Used for receipts.',
        'History', '5', 'Past orders', 'Reorder', 'New', 'Reference', 'ORD-9',
    ]);
    SchemaAssertions::assertSchemaSeeText(sttPage(), 'Orders overview');
});

it('reads a table: header, text cells, actions, and the empty state only while it has no row', function (): void {
    SchemaAssertions::assertSchemaSeeText(sttTable(), ['Product name', 'Kettle', 'Inspect', 'Import products']);
    SchemaAssertions::assertSchemaDontSeeText(sttTable(), ['Nothing to ship', 'Add a product first.']);

    SchemaAssertions::assertSchemaSeeText(sttTable([]), ['Nothing to ship', 'Add a product first.', 'Import products']);
    SchemaAssertions::assertSchemaDontSeeText(sttTable([]), ['Inspect', 'Kettle']);
});

it('reads an empty state heading, its description and its footer action', function (): void {
    SchemaAssertions::assertSchemaSeeText(EmptyState::make('No invoices yet')->description('Invoices appear once an order ships.')->footer([Action::make('Create an invoice')]), ['No invoices yet', 'Invoices appear once an order ships.', 'Create an invoice']);
});

it('does not see a hidden component, a hidden label or a hidden column', function (): void {
    $page = Stack::make()->schema([
        Heading::make('Visible heading'),
        Heading::make('Concealed heading')->hidden(),
        Section::make('Concealed section')->visible(false)->schema([Text::make('Concealed child')]),
        TextInput::make('code')->label('Silent label')->hiddenLabel(),
        TextInput::make('city')->label('City'),
        Action::make('Hidden action')->icon('trash')->iconButton(),
        sttTable(),
    ]);

    SchemaAssertions::assertSchemaSeeText($page, ['Visible heading', 'City']);
    SchemaAssertions::assertSchemaDontSeeText($page, ['Concealed heading', 'Concealed section', 'Concealed child', 'Silent label', 'Hidden action', 'SKU code', 'K-1']);
});

it('does not see a wizard step label when the header is hidden, and sees it otherwise', function (): void {
    $steps = static fn (): array => [Step::make('Upload')->schema([Text::make('Pick a file.')])];

    SchemaAssertions::assertSchemaSeeText(Wizard::make($steps()), ['Upload', 'Pick a file.']);
    SchemaAssertions::assertSchemaDontSeeText(Wizard::make($steps())->hiddenHeader(), 'Upload');
    SchemaAssertions::assertSchemaSeeText(Wizard::make($steps())->hiddenHeader(), 'Pick a file.');
});

it('does not see a machine value: a url, a class name, an icon name, a key, an image source', function (): void {
    $page = Stack::make()->schema([
        Action::make('Open')->url('/orders/reorder')->icon('inbox')->extraAttributes(['class' => 'btn-wide']),
        Stat::make('Total', 1)->url('/stat-url')->icon('circle-alert'),
        Icon::make('trash'),
        Image::make('/img/logo.png', 'Company logo'),
        Section::make('Block')->key('block-key')->schema([Text::make('Inside')]),
        sttTable(),
    ]);

    SchemaAssertions::assertSchemaSeeText($page, ['Open', 'Total', 'Inside']);
    SchemaAssertions::assertSchemaDontSeeText($page, ['/orders/reorder', '/stat-url', 'btn-wide', 'inbox', 'circle-alert', 'trash', 'logo.png', 'Company logo', 'block-key', '#ff0000', 'color', 'sku']);
});

it('sees text in order, from where the last one ended', function (): void {
    SchemaAssertions::assertSchemaSeeTextInOrder(sttPage(), ['Orders overview', 'Priority', 'Open orders', 'Reorder']);

    expect(fn () => SchemaAssertions::assertSchemaSeeTextInOrder(sttPage(), ['Open orders', 'Priority']))
        ->toThrow(AssertionFailedError::class, 'in this order, which stops at [Priority]');
});

it('fails naming the text it was asked for and what it shows', function (): void {
    expect(fn () => SchemaAssertions::assertSchemaSeeText(sttPage(), ['Orders overview', 'Absent']))
        ->toThrow(AssertionFailedError::class, 'shows the text [Absent]. It shows: Orders overview')
        ->and(fn () => SchemaAssertions::assertSchemaDontSeeText(sttPage(), 'Reorder'))
        ->toThrow(AssertionFailedError::class, 'does not show the text [Reorder]');
});

it('lists the drawn text piece by piece', function (): void {
    expect(SchemaAssertions::schemaText(Stack::make()->schema([Heading::make('One'), Text::make('Two')])))->toBe(['One', 'Two']);
});

it('reads an html cell as its text without the tags', function (): void {
    $table = Table::make('notes')->records([['_key' => '1', 'body' => '<p>Dispatch <b>today</b> &amp; tomorrow</p>']])->columns([TextColumn::make('body')->html()]);

    SchemaAssertions::assertSchemaSeeText($table, 'Dispatch today & tomorrow');
    SchemaAssertions::assertSchemaDontSeeText($table, '<b>');
});

it('reads a column placeholder where the cell is empty', function (): void {
    $table = Table::make('notes')->records([['_key' => '1', 'body' => null]])->columns([TextColumn::make('body')->placeholder('No notes.')]);

    SchemaAssertions::assertSchemaSeeText($table, 'No notes.');
});

it('does not see a bulk action, drawn only once rows are selected, and sees the other toolbar actions', function (): void {
    $table = Table::make('notes')
        ->records([['_key' => '1', 'body' => 'Hello']])
        ->columns([TextColumn::make('body')])
        ->toolbarActions([BulkAction::make('Archive selected')->action('/notes/archive'), Action::make('Export notes')->url('/notes/export')]);

    SchemaAssertions::assertSchemaSeeText($table, 'Export notes');
    SchemaAssertions::assertSchemaDontSeeText($table, 'Archive selected');
});

it('does not see column labels of a columns layout table, which draws no header row, and sees them otherwise', function (): void {
    $records = [['_key' => '1', 'title' => 'Slate']];

    SchemaAssertions::assertSchemaDontSeeText(Table::make('a')->records($records)->columns([Split::make([TextColumn::make('title')->label('Product title')])]), 'Product title');
    SchemaAssertions::assertSchemaSeeText(Table::make('b')->records($records)->columns([TextColumn::make('title')->label('Product title')]), 'Product title');
});

it('treats an application component as opaque: a Custom node and a CustomColumn cell contribute no props as text', function (): void {
    $page = Stack::make()->schema([
        Custom::make('acme:stat-card')->prop('amount', 'Hidden amount')->prop('unit', 'Hidden unit'),
        Table::make('orders')
            ->records([['_key' => 'a1', 'reference' => 'ORD-1', 'progress' => 'Hidden cell']])
            ->columns([TextColumn::make('reference'), CustomColumn::make('progress')->component('acme:progress-bar')]),
    ]);

    SchemaAssertions::assertSchemaSeeText($page, 'ORD-1');
    SchemaAssertions::assertSchemaDontSeeText($page, ['Hidden amount', 'Hidden unit', 'Hidden cell']);
});
