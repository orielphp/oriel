<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\RichContent\TextColor;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\CustomColumn;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\Layout\Grid as LayoutGrid;
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack as LayoutStack;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\AccountWidget;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\Fields\Builder as OrielBuilder;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Country;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\CustomField;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type as MorphToSelectType;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\Behavior;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\PipsMode;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Icon as IconPrime;
use Oriel\Oriel\Schema\Components\Image as ImagePrime;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\SubNavigation;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Configurations\FiltersTrigger;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Oriel\Oriel\Schema\Entries\ColorEntry;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\KeyValueEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\FontFamily;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\GridDirection;
use Oriel\Oriel\Schema\Enums\HeaderActionsPosition;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;
use Oriel\Oriel\Schema\Enums\TableRegion;
use Oriel\Oriel\Schema\Enums\TextSize;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;
use Oriel\Oriel\Schema\Support\Countries;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureProjectsTable;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;
use Phiki\Grammar\Grammar;

const SUB_NAVIGATION_ITEMS = [
    ['label' => 'View', 'url' => '/posts/1', 'icon' => 'eye'],
    ['label' => 'Edit', 'url' => '/posts/1/edit', 'icon' => 'square-pen', 'active' => true],
    ['label' => 'Comments', 'url' => '/posts/1/comments', 'icon' => 'layers'],
];

/**
 * The concrete application field behind `nodes/custom-field.json`. Not in `src/` because no
 * one-off holder exists for fields the way `Custom` does for display nodes: a field type that
 * appears once still needs a registered Vue component, so the subclass is the only authoring
 * surface.
 */
final class ParityMember extends Model {}

final class ParityMemberExporter extends Exporter
{
    protected static ?string $model = ParityMember::class;

    public static function getColumns(): array
    {
        return [ExportColumn::make('name'), ExportColumn::make('team.name')->enabledByDefault(false)];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Done.';
    }
}

final class ParityMemberImporter extends Importer
{
    protected static ?string $model = ParityMember::class;

    public static function getColumns(): array
    {
        return [ImportColumn::make('name')->requiredMapping(), ImportColumn::make('email')];
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'Done.';
    }
}

final class ParityAuthoredAddress extends CustomField
{
    /**
     * @param  array<string, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    protected function nodeType(): string
    {
        return 'acme:address';
    }
}

/**
 * The soft-delete cluster's whole wire footprint in one tree. The reserved row key carries the
 * per-record variation an action node serialized once cannot: the live row hides the two
 * trash-only actions and the trashed row hides delete.
 */
function softDeleteMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner', 'deleted_at' => null],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Editor', 'deleted_at' => '2026-09-01 09:30:00'],
        ])
        ->filters([TrashedFilter::make()])
        ->recordActions([
            RestoreAction::make()->action('/members/{key}/restore'),
            ForceDeleteAction::make()->action('/members/{key}/force'),
            DeleteAction::make()->action('/members/{key}'),
        ])
        ->toolbarActions([
            RestoreBulkAction::make()->action('/members/bulk-restore'),
        ])
        ->selectable();
}

/** A row action whose url() closure reads the record, resolved per row onto `_actionUrls`. */
function recordUrlMethodsTable(): Table
{
    return Table::make('methods')
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([
            ['_key' => '1', 'name' => 'Card', 'slug' => 'card-x1'],
            ['_key' => '2', 'name' => 'Invoice', 'slug' => 'invoice-y2'],
        ])
        ->recordActions([
            Action::make('Edit')->url(static fn (array $record): string => '/payment-methods/'.$record['slug'].'/edit'),
            Action::make('View')->url('/payment-methods/{key}'),
        ]);
}

/**
 * One builder per fixture, keyed by path relative to fixtures/.
 * The coverage guard below fails when a fixture has no entry here.
 *
 * @return array<string, Closure(): (Component|Envelope|array<string, mixed>)>
 */
function fixtureBuilders(): array
{
    return [
        'nodes/action.json' => fn (): Component => Action::make('Send test notification')
            ->action('/oriel-actions/notify'),
        'nodes/action-confirm.json' => fn (): Component => Action::make('Reset demo data')
            ->action('/oriel-actions/reset')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Reset demo data?')
            ->modalDescription('This permanently clears the demo records and cannot be undone.')
            ->modalSubmitActionLabel('Reset')
            ->modalCancelActionLabel('Keep data'),
        // Three landing points at once on the action (trigger, modal window, modal overlay):
        // they are separate bags on one component, and a fixture carrying one could not show
        // that they do not merge.
        'nodes/extra-attributes-action.json' => fn (): Component => Action::make('Archive project')
            ->action('/oriel-actions/archive')
            ->requiresConfirmation()
            ->modalHeading('Archive this project?')
            ->extraAttributes(['data-testid' => 'archive-trigger'])
            ->extraAttributes(['data-analytics-id' => 'project.archive'], merge: true)
            ->extraModalWindowAttributes(['data-testid' => 'archive-window'])
            ->extraModalOverlayAttributes(fn (): array => ['data-testid' => 'archive-overlay']),
        'nodes/extra-attributes-field.json' => fn (): Component => TextInput::make('reference')
            ->label('Reference')
            ->extraFieldWrapperAttributes([
                'data-testid' => 'reference-wrapper',
                'data-column' => 'reference',
            ]),
        'nodes/extra-attributes-entry.json' => fn (): Infolist => Infolist::make()
            ->record(['reference' => 'PRJ-1042'])
            ->schema([
                TextEntry::make('reference')
                    ->label('Reference')
                    ->extraEntryWrapperAttributes(['data-testid' => 'reference-entry']),
            ]),
        'nodes/action-link.json' => fn (): Component => Action::make('View the docs')
            ->url('/docs')
            ->openUrlInNewTab(),
        'nodes/action-modal.json' => fn (): Component => Action::make('Edit')
            ->action('/oriel-users/{key}')
            ->method('put')
            ->modalHeading('Edit user')
            ->modalWidth(Width::Large)
            ->prefill()
            ->schema([
                TextInput::make('name')->label('Name')->required(),
                Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
            ]),
        'nodes/action-group.json' => fn (): Component => ActionGroup::make([
            Action::make('Send reminder')->action('/oriel-users/remind'),
            ActionGroup::make([
                Action::make('Deactivate')
                    ->action('/oriel-users/deactivate')
                    ->color('danger')
                    ->requiresConfirmation(),
            ])->label('Danger zone'),
        ]),
        // Both nesting readings in one tree, plus a second submenu level, since depth is
        // unbounded. The submenu carries only its label and the flattened block only the explicit
        // false.
        'nodes/action-group-flat.json' => fn (): Component => ActionGroup::make([
            Action::make('Send reminder')->action('/oriel-users/remind'),
            ActionGroup::make([
                Action::make('Export CSV')->action('/oriel-users/export'),
                ActionGroup::make([
                    Action::make('Deactivate')
                        ->action('/oriel-users/deactivate')
                        ->color('danger')
                        ->requiresConfirmation(),
                ])->label('Danger zone'),
            ])->label('More'),
            ActionGroup::make([
                Action::make('Archive')->action('/oriel-users/archive'),
            ])->dropdown(false),
        ]),
        // Content, form and content footer in one modal, in v5's render order.
        'nodes/action-modal-content.json' => fn (): Component => Action::make('Edit user')
            ->action('/oriel-users/7')
            ->method('put')
            ->modalHeading('Edit user')
            ->modalContent([
                Text::make('Changing an email address signs the user out of every device.'),
            ])
            ->schema([
                TextInput::make('email')->label('Email')->required(),
            ])
            ->modalContentFooter([
                Text::make('Last edited 3 days ago.'),
            ]),
        'nodes/action-modal-footer-actions.json' => fn (): Component => Action::make('Publish')
            ->action('/posts/publish')
            ->modalHeading('Publish post')
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            ->cancelParentActions()
            ->extraModalFooterActions([
                Action::make('Save draft')->action('/posts/draft')->color('gray'),
            ])
            ->schema([
                Textarea::make('note')->label('Release note'),
            ]),
        'nodes/action-slide-over.json' => fn (): Component => Action::make('Edit settings')
            ->action('/settings')
            ->slideOver()
            ->modalHeading('Settings')
            ->schema([
                TextInput::make('name')->label('Display name'),
            ]),
        'nodes/badge.json' => fn (): Component => Badge::make('Rendered by @orielphp/vue3'),
        'nodes/badge-color.json' => fn (): Component => Badge::make('Overdue')->color('danger'),
        'nodes/checkbox.json' => fn (): Component => Checkbox::make('subscribe')
            ->label('Subscribe to the newsletter')
            ->default(),
        'nodes/date-picker.json' => fn (): Component => DatePicker::make('birthday')
            ->label('Birthday')
            ->placeholder('Select a date')
            ->native(false)
            ->minDate('1900-01-01')
            ->maxDate('2025-12-31')
            ->displayFormat('d/m/Y'),
        'nodes/date-time-picker.json' => fn (): Component => DateTimePicker::make('appointment')
            ->label('Appointment')
            ->placeholder('Select a date and time')
            ->native(false)
            ->minDate('2026-01-01')
            ->maxDate('2026-12-31')
            ->displayFormat('d/m/Y H:i')
            ->seconds(false)
            ->minutesStep(15)
            // The separator is this field's free storage axis, so the fixture carries the
            // divergent choice; the derived format emits no prop, which the bare-field tests
            // cover.
            ->format('Y-m-d\TH:i'),
        'nodes/time-picker.json' => fn (): Component => TimePicker::make('slot')
            ->label('Time slot')
            ->placeholder('Select a time')
            ->minutesStep(15)
            ->seconds(false)
            // The one legal disagreement between the unit shown and the unit stored: edit to the
            // minute, store the :00 a TIME column wants.
            ->format('H:i:s'),
        // format() sugar, non-default so the prop reaches the wire (hex is the omitted default).
        'nodes/color-picker.json' => fn (): Component => ColorPicker::make('brand_color')
            ->label('Brand color')
            ->rgba()
            ->default('rgba(15, 23, 42, 0.9)'),
        // No rendered control, so the node carries its name and the value it exists to carry, the
        // whole of a Hidden.
        'nodes/hidden.json' => fn (): Component => Hidden::make('token')->default('csrf-abc123'),
        'nodes/radio.json' => fn (): Component => Radio::make('plan')
            ->label('Plan')
            ->options(['free' => 'Free', 'pro' => 'Pro'])
            ->descriptions(['pro' => 'For power users'])
            ->inline()
            ->default('free'),
        // A fieldset over two selects, v5's own shape: the picker adds no node type, so the wire
        // is two ordinary ones and the renderer never learns the word "morph".
        'nodes/morph-to-select.json' => fn (): Component => Form::make('/tasks')
            ->reactive('/tasks/_oriel/reactive')
            ->schema([
                // The enclosing reactive form is not decoration: the type selector is live()
                // and the key selector's options are a closure over it. Serializing it outside
                // a reactive form throws by name.
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    ->types([
                        MorphToSelectType::make(FixtureProject::class)->label('Project'),
                        MorphToSelectType::make(FixtureTask::class)->label('Task'),
                    ]),
            ]),
        // The colours, icons and tooltips ride beside the options as parallel maps keyed by
        // option value, v5's own shape, which leaves the shared normaliser untouched.
        'nodes/toggle-buttons.json' => fn (): Component => ToggleButtons::make('status')
            ->label('Status')
            ->options(['draft' => 'Draft', 'reviewing' => 'In review', 'published' => 'Published'])
            ->colors(['reviewing' => 'warning', 'published' => 'success'])
            ->icons(['published' => 'circle-check'])
            ->tooltips(['reviewing' => 'Someone is reading it now.'])
            ->grouped()
            ->default('draft'),
        'nodes/toggle-buttons-multiple.json' => fn (): Component => ToggleButtons::make('channels')
            ->label('Notify me on')
            ->options(['email' => 'Email', 'sms' => 'SMS', 'push' => 'Push'])
            ->multiple()
            ->columns(3)
            ->default(['email']),
        // The three layout members together; each travels only off its default.
        'nodes/toggle-buttons-sizing.json' => fn (): Component => ToggleButtons::make('priority')
            ->label('Priority')
            ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'])
            ->columns(2)
            ->gridDirection(GridDirection::Row)
            ->fullWidth()
            ->size('lg'),
        'nodes/checkbox-list.json' => fn (): Component => CheckboxList::make('interests')
            ->label('Interests')
            ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
            ->columns(2)
            ->default(['news']),
        'nodes/tags-input.json' => fn (): Component => TagsInput::make('skills')
            ->label('Skills')
            ->placeholder('Add a skill')
            ->suggestions(['PHP', 'Vue', 'Laravel']),
        // The five tags members together, so the key-name list's wire shape is pinned beside the
        // three presentation props.
        'nodes/tags-breadth.json' => fn (): Component => TagsInput::make('labels')
            ->label('Labels')
            ->splitKeys([',', ' '])
            ->tagPrefix('#')
            ->tagSuffix('!')
            ->color('success')
            ->reorderable(),
        'nodes/key-value.json' => fn (): Component => KeyValue::make('metadata')
            ->label('Metadata')
            ->keyLabel('Property')
            ->valueLabel('Detail')
            ->addActionLabel('Add property')
            ->reorderable()
            ->default(['role' => 'admin']),

        'nodes/text-input-affixes.json' => fn (): Component => TextInput::make('budget')
            ->label('Budget')
            ->prefix('$')
            ->suffix('USD')
            ->prefixIcon('hash')
            ->prefixIconColor('info')
            ->maxLength(12)
            ->minLength(2)
            ->inputMode('decimal')
            ->step('0.01'),
        'nodes/textarea-autosize.json' => fn (): Component => Textarea::make('summary')
            ->label('Summary')
            ->rows(3)
            ->autosize()
            ->maxLength(500),
        'nodes/checkbox-inline.json' => fn (): Component => Checkbox::make('terms')
            ->label('I have read the unusually long terms of service and accept every one of them')
            ->inline(false),
        'nodes/toggle-icons.json' => fn (): Component => Toggle::make('published')
            ->label('Published')
            ->onIcon('check')
            ->offIcon('circle-x')
            ->onColor('success')
            ->offColor('danger'),
        'nodes/checkbox-list-searchable.json' => fn (): Component => CheckboxList::make('interests')
            ->label('Interests')
            ->options(['php' => 'PHP', 'vue' => 'Vue', 'rust' => 'Rust'])
            ->columns(2)
            ->searchable()
            ->bulkToggleable(),
        'nodes/key-value-locked.json' => fn (): Component => KeyValue::make('limits')
            ->label('Limits')
            ->keyLabel('Setting')
            ->valueLabel('Value')
            ->editableKeys(false)
            ->addable(false)
            ->deletable(false),
        // Two fixtures, because the wire branches in two independent places: the translations bag
        // gains a key per opted-in control, and prefixing a field nested inside a layout component
        // differs from prefixing a flat one. A FileUpload inside an item would add nothing a
        // fixture can hold, since its value is an encrypted token that differs per serialization.
        'nodes/builder.json' => function (): Component {
            $field = OrielBuilder::make('content')
                ->label('Page content')
                ->blocks([
                    Block::make('heading')->schema([TextInput::make('text')->label('Text')]),
                    Block::make('paragraph')->schema([Textarea::make('body')->label('Body')]),
                ]);

            Form::make('/p')->schema([$field])->fill([
                'content' => [
                    ['type' => 'heading', 'data' => ['text' => 'Welcome aboard']],
                    ['type' => 'paragraph', 'data' => ['body' => 'Everything you need is on this page.']],
                ],
            ]);

            return $field;
        },
        // The between-item pickers. The affordance gates its own word, so a builder without it
        // carries no `add_between` string.
        // The picker's search: the flag, a debounce and the two words, the prompt replaced and the
        // empty-result message left at its default. No block rows, so only the templates travel.
        'nodes/builder-search.json' => fn (): Component => OrielBuilder::make('sections')
            ->label('Landing sections')
            ->blocks([
                Block::make('hero')->label('Hero banner')->schema([TextInput::make('headline')->label('Headline')]),
                Block::make('pull-quote')->label('Pull quote')->schema([Textarea::make('quote')->label('Quote')]),
            ])
            ->searchable()
            ->searchPrompt('Find a block')
            ->searchDebounce(250),
        'nodes/builder-add-between.json' => function (): Component {
            $field = OrielBuilder::make('sections')
                ->label('Landing sections')
                ->blocks([
                    Block::make('hero')
                        ->label('Hero banner')
                        ->schema([TextInput::make('headline')->label('Headline')]),
                    Block::make('pull-quote')
                        ->label('Pull quote')
                        ->schema([Textarea::make('quote')->label('Quote')]),
                ])
                ->addBetweenAction();

            Form::make('/p')->schema([$field])->fill([
                'sections' => [
                    ['type' => 'hero', 'data' => ['headline' => 'Ship server-driven UI']],
                    ['type' => 'pull-quote', 'data' => ['quote' => 'It reads like the framework it mirrors.']],
                ],
            ]);

            return $field;
        },
        'nodes/builder-chrome.json' => function (): Component {
            $field = OrielBuilder::make('sections')
                ->label('Landing sections')
                ->blocks([
                    Block::make('hero')
                        ->label('Hero banner')
                        ->icon('image')
                        ->maxItems(1)
                        ->columns(2)
                        ->schema([
                            TextInput::make('headline')->label('Headline'),
                            TextInput::make('subhead')->label('Subhead'),
                        ]),
                    Block::make('pull-quote')
                        ->icon('quote')
                        ->schema([
                            Textarea::make('quote')->label('Quote'),
                            Select::make('tone')->label('Tone')->options(['warm' => 'Warm', 'plain' => 'Plain']),
                        ]),
                ])
                ->reorderable()
                ->collapsible()
                ->cloneable()
                ->minItems(1)
                ->maxItems(5);

            Form::make('/p')->schema([$field])->fill([
                'sections' => [
                    ['type' => 'hero', 'data' => ['headline' => 'Ship server-driven UI', 'subhead' => 'One schema, two runtimes']],
                    ['type' => 'pull-quote', 'data' => ['quote' => 'It reads like the framework it mirrors.', 'tone' => 'warm']],
                ],
            ]);

            return $field;
        },
        // The picker levers: a breakpoint-keyed column count and the width derived from its
        // largest count (3 to 2xl, v5's own table), both riding the wire only when declared.
        'nodes/builder-picker.json' => fn (): Component => OrielBuilder::make('sections')
            ->label('Landing sections')
            ->blocks([
                Block::make('hero')
                    ->label('Hero banner')
                    ->icon('image')
                    ->schema([TextInput::make('headline')->label('Headline')]),
                Block::make('pull-quote')
                    ->icon('quote')
                    ->schema([Textarea::make('quote')->label('Quote')]),
            ])
            ->blockPickerColumns(['default' => 2, 'lg' => 3]),
        // blockIcons() beside a builder that cannot add: the picker's chrome leaves the wire whole
        // (no add label, no picker word) while the header's icon flag and the button pair ride it.
        'nodes/builder-flags.json' => function (): Component {
            $field = OrielBuilder::make('sections')
                ->label('Landing sections')
                ->blocks([
                    // Two of the renderer's built-in icons, since the header resolves its icon on
                    // render where the picker resolves its own only when opened.
                    Block::make('hero')->label('Hero banner')->icon('type')->schema([TextInput::make('headline')->label('Headline')]),
                    Block::make('pull-quote')->icon('hash')->schema([Textarea::make('quote')->label('Quote')]),
                ])
                ->blockIcons()
                ->reorderableWithButtons()
                ->addable(false)
                ->deletable(false);

            Form::make('/p')->schema([$field])->fill([
                'sections' => [
                    ['type' => 'hero', 'data' => ['headline' => 'Ship server-driven UI']],
                    ['type' => 'pull-quote', 'data' => ['quote' => 'It reads like the framework it mirrors.']],
                ],
            ]);

            return $field;
        },
        'nodes/builder-unknown-type.json' => function (): Component {
            $field = OrielBuilder::make('content')
                ->label('Page content')
                ->blocks([Block::make('heading')->schema([TextInput::make('text')->label('Text')])]);

            // The stored value outlived the schema: `marquee` is a type this Builder no longer
            // declares. The server names it and keeps its data rather than filtering it out as v5
            // does, which is why this case is describable as a fixture at all.
            Form::make('/p')->schema([$field])->fill([
                'content' => [
                    ['type' => 'heading', 'data' => ['text' => 'Still a heading']],
                    ['type' => 'marquee', 'data' => ['speed' => 'fast', 'text' => 'Scrolling news from a plugin nobody installs any more']],
                ],
            ]);

            return $field;
        },
        // A reactive form: the `reactive` prop (the re-evaluation endpoint) beside a live field
        // carrying each of v5's three trigger modifiers, and a conditional field whose condition
        // resolves true for the seeded state, so the fixture holds the revealed shape.
        //
        // No fixture can hold `reactiveWrites`, which appears only on a response that ran an
        // afterStateUpdated hook, or the hidden branch, which is absent by definition. Both are
        // pinned by unit tests, as fixtures/README records for the region payload.
        'nodes/form-reactive.json' => function (): Component {
            return Form::make('/accounts')
                ->reactive('/accounts/_oriel/reactive')
                ->schema([
                    Select::make('type')
                        ->label('Account type')
                        ->options(['individual' => 'Individual', 'company' => 'Company'])
                        ->default('company')
                        ->live(),
                    TextInput::make('company_name')
                        ->label('Company name')
                        ->visible(fn (Get $get): bool => $get('type') === 'company'),
                    TextInput::make('notes')->label('Notes')->live(onBlur: true),
                    TextInput::make('slug')->label('Slug')->live(debounce: 500),
                ]);
        },
        // The page's endpoint on an action whose modal re-evaluates: the `reactive` prop is the
        // whole wire addition, and the conditional field is shown revealed from its literal
        // default, as the form fixture above shows its own. `reactiveWrites` cannot appear here,
        // for that fixture's reason.
        'nodes/action-modal-reactive.json' => fn (): Component => Action::make('Estimate delivery')
            ->key('estimate')
            ->action('/orders/estimate')
            ->schema([
                Select::make('method')
                    ->label('Delivery method')
                    ->options(['standard' => 'Standard', 'express' => 'Express'])
                    ->default('express')
                    ->live(),
                TextInput::make('fee')
                    ->label('Express fee')
                    ->visible(fn (Get $get): bool => $get('method') === 'express'),
            ])
            ->reactive('/orders/_oriel/reactive'),
        // A nested modal whose field reads its parent: `readsParent` is the wire addition, so
        // the renderer re-evaluates it as it opens, carrying the chain. The page's first paint
        // has no parent, so the default falls back to its literal.
        'nodes/action-modal-reads-parent.json' => fn (): Component => Action::make('Generate reference')
            ->key('generate-reference')
            ->action('/invoices/reference')
            ->schema([
                TextInput::make('prefix')
                    ->label('Prefix')
                    ->default(fn (?MountedAction $parentAction): string => strtoupper(substr((string) ($parentAction?->getRawData()['title'] ?? 'INV'), 0, 3))),
            ])
            ->reactive('/invoices/_oriel/reactive'),
        // A nested action whose mountUsing() judges its parent opens only on its mount pass's
        // answer.
        'nodes/action-modal-opens-after-mount.json' => fn (): Component => Action::make('Assign owner')
            ->key('assign-owner')
            ->action('/invoices/assign')
            ->mountUsing(function (?MountedAction $parentAction): void {
                $parentAction?->getValidatedData();
            })
            ->schema([
                TextInput::make('owner')->label('Owner'),
            ])
            ->reactive('/invoices/_oriel/reactive'),
        // A confirmation or a content modal mounts too: the same flag and endpoint, and no form
        // to seed.
        // A repeater's item action running its closure on the page's call route, posting its form's state (ADR-0172).
        'nodes/action-posts-state.json' => fn (): Component => Action::make('Send email')
            ->key('send-email')
            ->action(static function (): void {})
            ->routeCallTo('/teams/_oriel/call/send-email?item=1', true),
        'nodes/action-confirm-opens-after-mount.json' => fn (): Component => Action::make('Archive plan')
            ->key('archive-plan')
            ->action('/plans/archive')
            ->requiresConfirmation()
            ->mountUsing(function (?MountedAction $parentAction): void {
                $parentAction?->getValidatedData();
            })
            ->reactive('/plans/_oriel/reactive'),
        // Refused under authorizationNotification() for this reader: nothing of the modal, its fill
        // included, and a click that asks the mount pass, which answers v5's toast.
        'nodes/action-modal-refused-at-mount.json' => fn (): Component => Action::make('Rename plan')
            ->key('rename-plan')
            ->action('/plans/rename')
            ->authorize(fn (): Response => Response::deny('Admins only'))
            ->authorizationNotification()
            ->modalHeading('Rename the secret plan')
            ->fillForm(['name' => 'Secret plan'])
            ->schema([TextInput::make('name')])
            ->reactive('/plans/_oriel/reactive'),
        'nodes/action-confirm-refused-at-mount.json' => fn (): Component => Action::make('Purge plan')
            ->key('purge-plan')
            ->action('/plans/purge')
            ->requiresConfirmation()
            ->modalDescription('Purges the secret plan.')
            ->authorize(fn (): Response => Response::deny('Admins only'))
            ->authorizationNotification()
            ->reactive('/plans/_oriel/reactive'),
        'nodes/action-modal-content-opens-after-mount.json' => fn (): Component => Action::make('Preview plan')
            ->key('preview-plan')
            ->modalContent([Text::make('What the plan will look like.')])
            ->mountUsing(function (?MountedAction $parentAction): void {
                $parentAction?->getValidatedData();
            })
            ->reactive('/plans/_oriel/reactive'),
        // v5's arguments: the node carries them sealed to its key, an HMAC under the app key,
        // which the renderer posts back on the action's own request. The key is fixed here so
        // the seal is too.
        'nodes/action-arguments.json' => function (): Component {
            config()->set('app.key', 'base64:'.base64_encode(str_repeat('o', 32)));
            app()->forgetInstance('encrypter');

            return Action::make('Delete post')->key('delete-post')->action('/posts/delete')->requiresConfirmation()->arguments(['post' => 7]);
        },
        // v5's second submit: its own arguments merged over its parent's and sealed to the parent,
        // whose handler reads them; `keepsModalOpen` is the create-another half.
        'nodes/action-modal-submit-action.json' => function (): Component {
            config()->set('app.key', 'base64:'.base64_encode(str_repeat('o', 32)));
            app()->forgetInstance('encrypter');

            $create = Action::make('New task')->key('new-task')->action('/tasks')->arguments(['source' => 'toolbar'])->schema([TextInput::make('title')]);

            return $create->extraModalFooterActions([$create->makeModalSubmitAction('createAnother', arguments: ['another' => true])->keepOpen()]);
        },
        // A content modal with no form in a table row's modal whose mount reads the row:
        // withheld whole, its content drawn on its mount pass, `record` naming the row there
        // and `formless` telling it from a withheld form, which carries a record and no fields
        // too.
        'nodes/action-modal-content-names-row.json' => fn (): Component => Action::make('Peek')
            ->key('peek')
            ->modalContent([Text::make('What the row holds.')])
            ->mountUsing(fn (?Model $record): null => null)
            ->placeholderScope(PlaceholderScope::Row)
            ->reactive('/projects/_oriel/reactive'),
        // v5's export modal: a ticked box and a label per column, the label required while ticked.
        // `carriesTableState` is the wire addition, so the submit reads the reader's search and
        // sort; the page's endpoint is on it because the fields read state.
        'nodes/export-action.json' => fn (): Component => ExportAction::make()
            ->exporter(ParityMemberExporter::class)
            ->action('/members/export/export')
            ->reactive('/members/_oriel/reactive'),
        // v5's import modal before a file: the upload with its own route and the example link. The
        // mapper is drawn once the upload's round trip names a file, so it cannot appear here.
        'nodes/import-action.json' => fn (): Component => ImportAction::make()
            ->importer(ParityMemberImporter::class)
            ->action('/members/import/import')
            ->reactive('/members/_oriel/reactive'),
        // A table drawn in a table row's modal names that outer row as its own `record`, the
        // placeholder the outer row's substitution already fills, and the renderer hands it to
        // each of its rows' actions that names its row.
        'nodes/action-modal-table-names-row.json' => fn (): Component => rowModalTableFixture(),
        // A row action whose modal reads $record: the table serializes it once for every row, so
        // its fields are withheld and `record` carries the row placeholder the renderer fills.
        'nodes/action-modal-record.json' => fn (): Component => Action::make('Rename')
            ->key('rename')
            ->action('/projects/{key}/rename')
            ->schema([
                TextInput::make('name')->default(fn (?Model $record): mixed => $record?->getAttribute('name')),
            ])
            ->placeholderScope(PlaceholderScope::Row)
            ->reactive('/projects/_oriel/reactive'),
        // A table's row action sharing its key with a page action: its round trips name it apart, as v5 resolves a table's actions apart.
        'nodes/action-reactive-key.json' => fn (): Component => Action::make('Rename')
            ->key('rename')
            ->action('/projects/{key}/rename')
            ->schema([
                TextInput::make('name')->default(fn (?Model $record): mixed => $record?->getAttribute('name')),
            ])
            ->placeholderScope(PlaceholderScope::Row)
            ->reactive('/projects/_oriel/reactive')
            ->reactiveName('table:rename'),
        // One fixture for the non-navigating save, carrying all three wire shapes because they
        // only mean something together: the form's `save` endpoint pair, a field trigger in both
        // forms (`savesOnChange` alone, and with `savesOnBlur`), and an action trigger
        // (`savesForm`) with no url of its own. The action sits in a Section footer, where a
        // per-section save belongs, which proves the trigger is found by a subtree walk rather
        // than by position.
        //
        // No fixture can hold the server side: the authorization closure is never serialized, and
        // the boundary's refusals are exceptions rather than nodes. Both are pinned by unit tests.
        'nodes/form-save.json' => function (): Component {
            return Form::make('/workspace-settings/1')
                ->saveUsing('/workspace-settings/1/save', 'patch')
                ->authorizeSaveUsing(fn (): bool => true)
                ->schema([
                    Toggle::make('notifications_enabled')
                        ->label('Email notifications')
                        ->savesOnChange(),
                    Section::make()
                        ->heading('Access')
                        ->schema([
                            Select::make('visibility')
                                ->label('Visibility')
                                ->options(['private' => 'Private', 'team' => 'Team']),
                            TextInput::make('seat_limit')->label('Seat limit')->savesOnChange(onBlur: true),
                        ])
                        ->footer([
                            Action::make('Save access')->savesForm()->button(),
                        ]),
                ]);
        },
        // The relationship family, a relationship-qualified number constraint (so the
        // `aggregate` setting is describable, since `budget` is a plain column), and the
        // relative/offset date operators. The relationship constraint is not selectable(): a
        // picker resolves its options from the related table at serialization and this suite
        // has no schema, so its wire shape is pinned in tests/QueryBuilderTest.php.
        'nodes/rule-builder.json' => function (): Component {
            $builder = RuleBuilder::make('rules')
                ->constraints([
                    TextConstraint::make('name'),
                    NumberConstraint::make('budget')->integer()->nullable(),
                    NumberConstraint::make('task_estimate')->attribute('tasks.estimate')->integer(),
                    BooleanConstraint::make('is_featured'),
                    DateConstraint::make('due_date')->nullable(),
                    SelectConstraint::make('status')->options(['planned' => 'Planned', 'active' => 'Active']),
                    RelationshipConstraint::make('tasks')->multiple(),
                ])
                ->maxRules(10)
                ->maxNestingDepth(2)
                ->constraintPickerColumns(2);

            $builder->bindModel(new FixtureProject);

            return $builder;
        },
        // The field frame on a rule builder: label, helper text, the required marker, the hint
        // family and the wrapper bag, which a renderer draws around the editor like any field's.
        'nodes/rule-builder-frame.json' => fn (): Component => RuleBuilder::make('rules')
            ->label('Rules')
            ->helperText('Every rule must hold.')
            ->hint('Optional')
            ->hintIcon('circle-question-mark', 'Narrows the list.')
            ->required()
            ->extraFieldWrapperAttributes(['data-probe' => 'rules'])
            ->constraints([TextConstraint::make('name')]),
        // The item-container flags off together: a fixed list moved with the buttons alone, so the
        // wire carries the four flags and the button pair's two words, and neither the add label,
        // the grip's word nor the remove word.
        'nodes/repeater-flags.json' => function (): Component {
            $field = Repeater::make('roster')
                ->label('Roster')
                ->schema([TextInput::make('name')->label('Name')])
                ->reorderableWithButtons()
                ->reorderableWithDragAndDrop(false)
                ->addable(false)
                ->deletable(false);

            Form::make('/p')->schema([$field])->fill(['roster' => [['name' => 'Ada'], ['name' => 'Grace']]]);

            return $field;
        },
        'nodes/repeater-live-items.json' => fn (): Component => Repeater::make('items')->label('Line items')->schema([TextInput::make('title')->label('Title')])->afterStateUpdated(fn () => null),
        'nodes/repeater.json' => function (): Component {
            $field = Repeater::make('items')
                ->label('Line items')
                ->schema([TextInput::make('title')->label('Title'), TextInput::make('qty')->label('Quantity')]);

            Form::make('/p')->schema([$field])->fill([
                'items' => [['title' => 'Discovery workshop', 'qty' => '2'], ['title' => 'Design sprint', 'qty' => '1']],
            ]);

            return $field;
        },
        // v5's extraItemActions(): declared once and drawn in every item, beside the item's rows.
        'nodes/repeater-item-actions.json' => function (): Component {
            $field = Repeater::make('members')
                ->label('Members')
                ->schema([TextInput::make('email')->label('Email address')->email()])
                ->extraItemActions([
                    Action::make('Send invite')->key('send-invite')->action('/members/invite')->color('gray'),
                    Action::make('Remove access')->key('remove-access')->action('/members/revoke')->color('danger')->requiresConfirmation(),
                ]);

            Form::make('/p')->schema([$field])->fill([
                'members' => [['email' => 'ada@example.test'], ['email' => 'grace@example.test']],
            ]);

            return $field;
        },
        'nodes/builder-item-actions.json' => function (): Component {
            $field = OrielBuilder::make('content')
                ->label('Content')
                ->blocks([Block::make('note')->label('Note')->schema([TextInput::make('text')->label('Text')])])
                ->extraItemActions([Action::make('Pin block')->key('pin-block')->action('/content/pin')->color('gray')]);

            Form::make('/p')->schema([$field])->fill([
                'content' => [['type' => 'note', 'data' => ['text' => 'Welcome']]],
            ]);

            return $field;
        },
        'nodes/repeater-chrome.json' => function (): Component {
            $field = Repeater::make('steps')
                ->label('Checklist steps')
                ->schema([
                    Grid::make()->columns(2)->schema([
                        TextInput::make('label')->label('Step'),
                        Select::make('owner')->label('Owner')->options(['ana' => 'Ana', 'bo' => 'Bo']),
                    ]),
                ])
                ->itemLabel(fn (array $state): string => is_string($state['label'] ?? null) ? $state['label'] : 'New step')
                ->reorderable()
                ->collapsible()
                ->cloneable()
                ->minItems(1)
                ->maxItems(6);

            Form::make('/p')->schema([$field])->fill([
                'steps' => [['label' => 'Kick-off', 'owner' => 'ana'], ['label' => 'Handover', 'owner' => 'bo']],
            ]);

            return $field;
        },
        // The identity is the point: each expanded item carries the key of its record, the
        // template carries none (absence is the create marker), and
        // `relationship()`/`orderColumn()` stay off the wire, since they describe a persistence
        // step the client has no part in.
        'nodes/repeater-relationship.json' => function (): Component {
            return Repeater::make('tasks')
                ->label('Tasks')
                ->schema([TextInput::make('title')->label('Title')])
                ->relationship('tasks')
                ->orderColumn('position')
                ->reorderable()
                ->fillFromRelationship([
                    new FixtureTask(['id' => 7, 'title' => 'Draft the brief', 'position' => 10]),
                    new FixtureTask(['id' => 12, 'title' => 'Book the room', 'position' => 20]),
                ]);
        },
        // The bare-path shape is the point: simple()'s one field is named `attendees.0` (the
        // template's `attendees.*`) with no trailing segment, so the node name is the rule key an
        // author writes and the flat list is the submitted body.
        'nodes/repeater-simple.json' => function (): Component {
            $field = Repeater::make('attendees')
                ->label('Attendees')
                ->simple(TextInput::make('email')->label('Email address'));

            Form::make('/p')->schema([$field])->fill([
                'attendees' => ['ada@example.com', 'grace@example.com'],
            ]);

            return $field;
        },
        // The children and template are byte-identical to what the stacked rendering builds:
        // table() adds tableColumns and its two chrome keys and nothing else, which is what
        // submit-neutrality looks like on the wire.
        'nodes/repeater-table.json' => function (): Component {
            $field = Repeater::make('lines')
                ->label('Budget lines')
                ->schema([
                    TextInput::make('item')->label('Item')->required(),
                    TextInput::make('amount')->label('Amount'),
                ])
                ->table([
                    RepeaterTableColumn::make('Item'),
                    RepeaterTableColumn::make('Amount')->alignment('end')->width('8rem'),
                ])
                ->reorderable();

            Form::make('/p')->schema([$field])->fill([
                'lines' => [['item' => 'Venue', 'amount' => '1200'], ['item' => 'Catering', 'amount' => '800']],
            ]);

            return $field;
        },
        'nodes/file-upload.json' => fn (): Component => FileUpload::make('avatar')
            ->label('Avatar')
            ->helperText('PNG or JPEG, up to 2 MB.')
            ->uploadUrl('/oriel-profile/avatar')
            ->image()
            ->acceptedFileTypes(['image/png', 'image/jpeg'])
            ->maxSize(2048),
        'nodes/file-upload-multiple.json' => fn (): Component => FileUpload::make('attachments')
            ->label('Attachments')
            ->uploadUrl('/oriel-projects/attachments')
            ->multiple()
            ->maxFiles(3)
            ->maxSize(5120),
        'nodes/file-upload-panel.json' => fn (): Component => fileUploadPanelForm(),
        'nodes/file-upload-editor.json' => fn (): Component => fileUploadEditorForm(),
        'nodes/form.json' => fn (): Component => Form::make('/newsletter')
            ->id('newsletter')
            ->submitLabel('Subscribe')
            ->schema([
                TextInput::make('email')->label('Email')->required(),
                Checkbox::make('terms')->label('I accept the terms'),
            ]),
        'nodes/heading.json' => fn (): Component => Heading::make('Oriel link check')->level(1),
        'nodes/grid.json' => fn (): Component => Grid::make(['md' => 2, 'xl' => 4])
            ->schema([
                Text::make('Spans two columns from lg up')->columnSpan(2),
                Text::make('Spans per breakpoint')->columnSpan(['md' => 2, 'xl' => 3]),
                Text::make('Full width everywhere')->columnSpanFull(),
            ]),
        // Three tiles in a Grid, which is the stats overview: v5's StatsOverviewWidget is a
        // Section with a computed column count and contained(false), so the grouping has no node
        // of its own here.
        'nodes/stat.json' => fn (): Component => Grid::make(3)
            ->schema([
                Stat::make('Open projects', 42)
                    ->description('7% more than last month')
                    ->descriptionIcon('trending-up')
                    ->descriptionColor('success')
                    ->chart([31, 34, 33, 38, 39, 42])
                    ->chartColor('success')
                    ->color('success')
                    ->url('/projects?status=active'),
                Stat::make('Overdue tasks', 6)
                    ->description('Down from 11')
                    ->descriptionIcon('trending-down', IconPosition::Before)
                    ->color('danger')
                    ->icon('circle-alert')
                    ->iconColor('danger'),
                Stat::make('Budget committed', '$184,500'),
            ]),
        'nodes/chart.json' => fn (): Component => Chart::make('Projects created')
            ->chartType('line')
            ->labels(['March', 'April', 'May', 'June', 'July', 'August'])
            ->dataset('Created', [4, 9, 7, 12, 11, 15], 'primary')
            ->dataset('Archived', [1, 2, 2, 3, 5, 4], 'gray')
            ->description('The last six months.')
            ->maxHeight('14rem')
            ->pollingInterval('30s'),
        'nodes/section.json' => fn (): Component => Section::make('Rate limiting')
            ->description('Prevent abuse by limiting the number of requests per period')
            ->collapsed()
            ->schema([
                Text::make('Requests are limited to 60 per minute.'),
            ]),
        // The three stateless primes, each its own node type rather than a stateless mode of the
        // record-bound entry beside it.
        'nodes/icon-prime.json' => fn (): Component => IconPrime::make('info')
            ->color('info')
            ->size(IconSize::Large)
            ->label('Information'),
        'nodes/image-prime.json' => fn (): Component => ImagePrime::make('/img/receipt.png', 'A scanned receipt')
            ->imageSize(64)
            ->alignment(Alignment::Center),
        'nodes/unordered-list.json' => fn (): Component => UnorderedList::make([
            Text::make('Ships on Tuesday'),
            Text::make('Arrives on Thursday'),
        ])->size(TextSize::Small),
        // The standalone Text's residue. `iconColor` is absent on purpose: v5's own Text has no
        // `HasIconColor`.
        'nodes/text-tuners.json' => fn (): Component => Text::make('ORD-4821')
            ->color('danger')
            ->weight(FontWeight::Bold)
            ->size(TextSize::Large)
            ->fontFamily(FontFamily::Mono)
            ->icon('info')
            ->iconPosition(IconPosition::After)
            ->iconSize(IconSize::Small)
            ->tooltip('The order reference')
            ->copyMessage('Reference copied'),
        // The empty-state prime. Its trait set is a subset of Section's, so it is a node
        // declaration and a component rather than new machinery.
        'nodes/empty-state.json' => fn (): Component => EmptyState::make('No invoices yet')
            ->description('Invoices appear here once an order ships.')
            ->icon('inbox')
            ->iconColor('info')
            ->footer([
                Action::make('Create an invoice'),
            ]),
        'nodes/empty-state-compact.json' => fn (): Component => EmptyState::make('No invoices yet')
            ->compact()
            ->contained(false),
        // The callout. A named status resolves into three separate wire facts server-side, where
        // v5 resolves them.
        'nodes/callout.json' => fn (): Component => Callout::make('Check the delivery window')
            ->description('This order ships outside the usual window.')
            ->warning(),
        'nodes/callout-regions.json' => fn (): Component => Callout::make('Check the delivery window')
            ->info()
            ->actions([
                Action::make('Reschedule'),
            ])
            ->controlActions([
                Action::make('Dismiss'),
            ]),
        // The container chrome, every member on one node. The after-header slot is written by
        // headerActions(), v5's other name for afterHeader() rather than a second region.
        'nodes/section-chrome.json' => fn (): Component => Section::make('Delivery')
            ->description('Where the order is going')
            ->icon('info')
            ->iconColor('info')
            ->iconSize('lg')
            ->compact()
            ->secondary()
            ->divided()
            ->headerActions([
                Action::make('Edit'),
            ])
            ->schema([
                Text::make('Ships on Tuesday.'),
                Text::make('Arrives on Thursday.'),
            ]),
        // contained() is the one chrome member whose default is TRUE, so the
        // informative call is the false one and it rides its own fixture.
        'nodes/sub-navigation.json' => fn (): Component => SubNavigation::make(SUB_NAVIGATION_ITEMS)->schema([Text::make("The page's content.")]),
        'nodes/sub-navigation-top.json' => fn (): Component => SubNavigation::make(SUB_NAVIGATION_ITEMS, SubNavigationPosition::Top)->schema([Text::make("The page's content.")]),
        'nodes/sub-navigation-end.json' => fn (): Component => SubNavigation::make(SUB_NAVIGATION_ITEMS, SubNavigationPosition::End)->schema([Text::make("The page's content.")]),
        'nodes/section-uncontained.json' => fn (): Component => Section::make('Delivery')
            ->contained(false)
            ->schema([
                Text::make('Ships on Tuesday.'),
            ]),
        'nodes/fieldset.json' => fn (): Component => Fieldset::make('Address')
            ->columns(3)
            ->schema([
                TextInput::make('street')->label('Street')->columnSpan(2),
                TextInput::make('city')->label('City'),
            ]),
        // A fused group: the members stay ordinary fields, the group adds its label, its grid and
        // the required mark its members imply.
        'nodes/fused-group.json' => fn (): Component => FusedGroup::make([
            TextInput::make('city')->label('City')->placeholder('City')->required()->columnSpan(2),
            Select::make('country')->label('Country')->placeholder('Country')->options(['lk' => 'Sri Lanka', 'in' => 'India']),
        ])
            ->label('Location')
            ->columns(3),
        'nodes/fused-group-chrome.json' => fn (): Component => FusedGroup::make([
            DatePicker::make('from')->label('From'),
            DatePicker::make('to')->label('To'),
        ])
            ->label('Stay')
            ->inlineLabel()
            ->columns(['md' => 2])
            ->afterLabel([Text::make('Nights are counted from the first date.')])
            ->belowErrorMessage([Text::make('Dates are inclusive.')])
            ->extraFieldWrapperAttributes(['data-probe' => 'stay']),
        // The full Tabs surface. The tab keys are derived from the labels, so none is declared
        // here.
        'nodes/tabs.json' => fn (): Component => Tabs::make('Account settings')
            ->activeTab(2)
            ->contained(false)
            ->tabs([
                Tab::make('Profile')
                    ->icon('circle-check')
                    ->schema([
                        Text::make('Your name and how we contact you.'),
                    ]),
                Tab::make('Notifications')
                    ->columns(1)
                    ->badge(3)
                    ->badgeColor('warning')
                    ->badgeIcon('circle-alert')
                    ->schema([
                        Toggle::make('weekly_digest')->label('Weekly digest'),
                    ]),
                Tab::make('Danger zone')
                    ->icon('circle-x')
                    ->iconPosition('after')
                    ->schema([
                        Text::make('Deleting your account cannot be undone.'),
                    ]),
            ]),
        // The gated wizard, inside the form whose FormRequest its step gate consults. Step keys
        // derive from the labels. The tags input gives the name.* half of the validate-only
        // scoping a compound field to bite on.
        'nodes/wizard.json' => fn (): Component => Form::make()
            ->action('/projects')
            ->submitLabel('Create project')
            ->schema([
                Wizard::make()
                    ->label('Create a project')
                    ->startOnStep(2)
                    ->persistStepInQueryString()
                    ->nextAction(fn (Action $action): Action => $action->label('Continue'))
                    ->steps([
                        Step::make('Details')
                            ->description('Name the project and say what it is for.')
                            ->icon('circle-check')
                            ->completedIcon('check')
                            ->schema([
                                TextInput::make('name')->label('Name')->required(),
                                Textarea::make('summary')->label('Summary'),
                            ]),
                        Step::make('People')
                            ->columns(1)
                            ->schema([
                                TagsInput::make('invites')->label('Invite by email'),
                            ]),
                        Step::make('Review')
                            ->description('Check everything before creating the project.')
                            ->schema([
                                Checkbox::make('confirmed')->label('Everything looks right'),
                            ]),
                    ]),
            ]),
        // A wizard outside a form: nothing to validate, and skippable() says the same from the
        // other direction, so this is a read-only stepper.
        'nodes/wizard-stepper.json' => fn (): Component => Wizard::make([
            Step::make('Sign up')
                ->icon('circle-check')
                ->schema([
                    Text::make('Your account is ready.'),
                ]),
            Step::make('Invite your team')
                ->description('Nobody else has joined yet.')
                ->schema([
                    Text::make('Send an invitation from the members page.'),
                ]),
        ])
            ->label('Onboarding progress')
            ->skippable()
            ->previousAction(fn (Action $action): Action => $action->label('Go back')->color('gray')),
        // The strip suppressed. The panel's accessible name moves to its own label on the client;
        // on the wire this is one flag.
        'nodes/wizard-hidden-header.json' => fn (): Component => Wizard::make([
            Step::make('Upload')
                ->schema([
                    Text::make('Choose the file to read.'),
                ]),
            Step::make('Map the columns')
                ->schema([
                    Text::make('Then say which column is which.'),
                ]),
        ])
            ->label('Import the records')
            ->hiddenHeader(),
        // The checkbox column beside the toggle it otherwise matches, both carrying a name so the
        // pair posts natively.
        'nodes/table-editable-boolean-pair.json' => fn (): Component => Table::make('tasks')
            ->columns([
                TextColumn::make('title')->label('Title'),
                CheckboxColumn::make('done')->label('Done')->updateStateUsing('/tasks/cell', 'patch')->name('done'),
                ToggleColumn::make('archived')->label('Archived')->updateStateUsing('/tasks/cell', 'patch')->name('archived'),
            ])
            ->records([['_key' => '1', 'title' => 'Ship it', 'done' => false, 'archived' => true]]),
        // The filters chrome family. Both replaced labels ride the translations block in place,
        // and only the moved icon and the flag get keys of their own.
        'nodes/table-filters-chrome.json' => fn (): Component => Table::make('members')
            ->columns([TextColumn::make('name')->label('Name')])
            ->records(parityPage([['_key' => '1', 'name' => 'Ada Lovelace']]))
            ->filters([SelectFilter::make('status')->label('Status')->options(['open' => 'Open', 'done' => 'Done'])])
            ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger->label('Narrow this down')->icon('funnel'))
            ->filtersApplyAction(fn (string $default): string => 'Save filters to table')
            ->filtersRemoveAllAction(fn (string $default): string => 'Start over')
            ->hiddenFilterIndicators(),
        // Both block-heading flags off together, the pair whose nesting matters: v5 puts the
        // number inside the label element, so labels-off would take the number with it.
        'nodes/builder-block-headings.json' => fn (): Component => OrielBuilder::make('content')
            ->label('Content')
            ->blockLabels(false)
            ->blockNumbers(false)
            ->blocks([
                Block::make('heading')->label('Heading')->schema([TextInput::make('text')->label('Text')]),
            ]),
        // One step's word hidden while its name stays: a single flag on the wire, and a renderer
        // class swap rather than a name change.
        'nodes/wizard-hidden-label.json' => fn (): Component => Wizard::make([
            Step::make('Upload')
                ->icon('circle-check')
                ->hiddenLabel()
                ->schema([
                    Text::make('Choose the file to read.'),
                ]),
            Step::make('Map the columns')
                ->schema([
                    Text::make('Then say which column is which.'),
                ]),
        ])
            ->label('Import the records'),
        // The type half drawn as a segmented control. Only the first child changes type; the key
        // select and the fieldset do not.
        'nodes/morph-to-select-toggle-buttons.json' => fn (): Component => Form::make('/tasks')
            ->reactive('/tasks/_oriel/reactive')
            ->schema([
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    ->typeSelectToggleButtons()
                    ->types([
                        MorphToSelectType::make(FixtureProject::class)->label('Project'),
                        MorphToSelectType::make(FixtureTask::class)->label('Task'),
                    ]),
            ]),
        // A type that reads its model, chosen, on a searchable picker: the key select carries the
        // options route with the type as `type` on its url and no embedded records. The url is set
        // by hand here because no resource injects one outside a resource.
        'nodes/morph-to-select-async.json' => fn (): Component => Form::make('/tasks')
            ->reactive('/tasks/_oriel/reactive')
            ->schema([
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    ->searchable()
                    ->modifyKeySelectUsing(fn (Select $select): Select => $select->optionsUrl('/tasks/options/assignable_id'))
                    ->types([
                        MorphToSelectType::make(FixtureProject::class)->alias('project')->label('Project')->titleAttribute('name'),
                        MorphToSelectType::make(FixtureTask::class)->alias('task')->label('Task')->options([7 => 'Ship it']),
                    ]),
            ])
            ->state(FormState::make(['assignable_type' => 'project'])),
        // steps() as the whole modal body. Exactly one wizard node is the schema, which lets the
        // renderer infer that the body owns the footer.
        'nodes/action-steps.json' => fn (): Component => Action::make('Start the setup')
            ->action('/oriel-actions/setup')
            ->modalHeading('Set up a project')
            ->modalWidth(Width::Large)
            ->steps([
                Step::make('Name it')
                    ->description('One line is enough.')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                    ]),
                Step::make('Choose a plan')
                    ->schema([
                        Radio::make('plan')->label('Plan')->options(['free' => 'Free', 'team' => 'Team']),
                    ]),
            ]),
        // The calendar tuners, on the field that carries the trait. firstDayOfWeek 7 is v5's
        // Sunday, which the renderer renumbers to reka's 0; the wire keeps v5's vocabulary.
        'nodes/calendar-tuners.json' => fn (): Component => DatePicker::make('starts_on')
            ->label('Starts on')
            ->native(false)
            ->closeOnDateSelection()
            ->defaultFocusedDate('2026-03-04')
            ->disabledDates(['2026-03-05', '2026-03-06'])
            ->weekStartsOnSunday()
            ->locale('de-DE'),
        // The wizard's own two words, beside the modal's submit label, so the precedence the
        // renderer applies has something to beat.
        'nodes/wizard-labels.json' => fn (): Component => Action::make('Set up a project')
            ->action('/projects')
            ->modalHeading('Set up a project')
            ->modalSubmitActionLabel('Finish setup')
            ->schema([
                Wizard::make()
                    ->submitLabel('Create it')
                    ->cancelLabel('Not now')
                    ->steps([
                        Step::make('Details')
                            ->schema([TextInput::make('name')->label('Name')]),
                        Step::make('Plan')
                            ->schema([TextInput::make('seats')->label('Seats')]),
                    ]),
            ]),
        // A flex row with an opted-out child, and columnOrder working in a flex context where
        // columnSpan would not.
        'nodes/flex.json' => fn (): Component => Flex::make([
            Section::make('Billing address')
                ->schema([
                    Text::make('Where invoices are sent.'),
                ]),
            Section::make('Plan')
                ->grow(false)
                ->columnOrder('first')
                ->schema([
                    Badge::make('Pro'),
                ]),
        ])
            ->from('md')
            ->align('between')
            ->verticalAlignment('center'),
        // The component hatch's canonical serialization. Oriel owns this fixture although
        // applications own their types, because the holder is Oriel's class and its output
        // shape is the contract the docs promise. Nothing here is special to the hatch: it is
        // the ordinary {type, props, children} node.
        'nodes/custom.json' => fn (): Component => Custom::make('acme:stat-card')
            ->prop('label', 'Revenue')
            ->prop('value', '$1,240')
            ->prop('trend', ['direction' => 'up', 'percentage' => 12])
            ->schema([Text::make('Compared with last month')]),
        // The field half of the hatch, as an object-valued leaf rather than a scalar one: a scalar
        // case is indistinguishable from a core field's node and would pin nothing new. One name,
        // a structured value, and the core field props beside it is the whole contract.
        'nodes/custom-field.json' => fn (): Component => ParityAuthoredAddress::make('address')
            ->label('Postal address')
            ->helperText('We only use this for delivery.')
            ->default([
                'street' => '1 Main Street',
                'city' => 'Colombo',
                'postcode' => '00100',
                'country' => 'LK',
            ]),
        // The amount is a decimal string in major units, and the ISO 4217 code is author
        // configuration, never a second submitted value. The symbol, separators and fraction
        // digits stay off the wire because the client derives them from the code through
        // Intl.NumberFormat.
        'nodes/currency.json' => fn (): Component => Currency::make('amount')
            ->label('Amount')
            ->currency('NZD')
            ->locale('en-NZ')
            ->default('1234.50'),
        // The picker's rows ride the node because no browser API produces a dial code: Intl has no
        // phone member and Intl.supportedValuesOf('region') throws.
        'nodes/phone.json' => fn (): Component => Phone::make('phone')
            ->label('Phone')
            ->defaultCountry('NZ')
            ->countries(['NZ', 'AU', 'GB']),
        // `Country::make()` returns a configured Select, so this fixture's type is `select`, not a
        // node of its own. The curated three keep the fixture readable; the 249-entry default list
        // and its localized labels are pinned in CountryCurrencyPhoneTest.
        'nodes/country.json' => fn (): Component => Country::make('country')
            ->label('Country')
            ->placeholder('Select a country')
            ->options(Countries::only(['NZ', 'AU', 'GB'], 'en'))
            ->searchable(),
        'nodes/select.json' => fn (): Component => Select::make('country')
            ->label('Country')
            ->placeholder('Select a country')
            ->options(['us' => 'United States', 'gb' => 'United Kingdom', 'de' => 'Germany']),
        // multiple() is array state and a combobox with chips, so the chrome bag (including the
        // per-chip remove template) rides along.
        'nodes/select-multiple.json' => fn (): Component => Select::make('roles')
            ->label('Roles')
            ->placeholder('Pick roles')
            ->options(['admin' => 'Admin', 'editor' => 'Editor', 'viewer' => 'Viewer'])
            ->multiple()
            ->default(['editor']),
        // The async options contract and the edit-value guarantee: the static options show while
        // the query is empty, the optionsUrl serves typed searches, and the current value's pair
        // rides selectedOptions because it is absent from the options.
        'nodes/select-searchable.json' => fn (): Component => Select::make('owner')
            ->label('Owner')
            ->placeholder('Search people')
            ->options([
                ['value' => 1, 'label' => 'Ada Lovelace'],
                ['value' => 2, 'label' => 'Grace Hopper'],
            ])
            ->default(7)
            ->searchable()
            ->optionsUrl('/oriel-projects/options/owner')
            ->getOptionLabelUsing(fn (int $value): string => 'Amara Okafor'),
        // The picker as a page first serves it, its table withheld until the modal opens, and
        // filled with its table loaded, each row carrying the label a pick writes back.
        'nodes/select-modal-table.json' => fn (): Component => modalTableSelectFixture(filled: false),
        'nodes/select-modal-table-filled.json' => fn (): Component => modalTableSelectFixture(filled: true),
        'nodes/select-modal-table-multiple.json' => fn (): Component => modalTableSelectMultipleFixture(),
        // A BelongsToMany's records as the options, ordered by title, each described from its
        // record, flowing across rows rather than v5's default down columns.
        'nodes/checkbox-list-relationship.json' => fn (): Component => checkboxListRelationshipFixture(),
        // The create-option form rides the named `create-option` slot, and its chrome rides one
        // createOption object. The scoped result prop the flow returns is not a node, so no
        // fixture carries it.
        'nodes/select-create-option.json' => fn (): Component => Select::make('team_id')
            ->label('Team')
            ->options([
                ['value' => 1, 'label' => 'Platform'],
                ['value' => 2, 'label' => 'Design'],
            ])
            ->searchable()
            ->createOptionForm([
                TextInput::make('name')->label('Name')->required(),
            ])
            ->createOptionUrl('/oriel-teams')
            ->createOptionModalHeading('New team'),
        // The second submit, and the fixture that proves the gate. The sibling above is
        // single-valued and carries no `createAnotherLabel`: v5 gates the affordance to multiple()
        // because a single select replaces rather than appends, so a second create would discard
        // the first.
        'nodes/select-create-another.json' => fn (): Component => Select::make('skill_ids')
            ->label('Skills')
            ->options([
                ['value' => 1, 'label' => 'PHP'],
                ['value' => 2, 'label' => 'Vue'],
            ])
            ->multiple()
            ->createOptionForm([
                TextInput::make('name')->label('Name')->required(),
            ])
            ->createOptionUrl('/oriel-skills')
            ->createOptionModalHeading('New skill'),
        // The first fixture whose content depends on a third-party library version, because
        // highlighting happens on the server and the markup is what reaches the wire. A phiki
        // upgrade that changes its output legitimately updates this file (the code changed under
        // it). The snippet is one line so the diff stays readable.
        'nodes/code-entry.json' => fn (): Component => Infolist::make()
            ->record(['snippet' => 'echo 1;'])
            ->schema([
                CodeEntry::make('snippet')->label('Snippet')->grammar(Grammar::Php)->copyable(),
            ]),
        // The edit half, and why the two forms are symmetric: a select that can create and
        // edit is the shape the pair was designed for, and this proves the two chrome objects
        // and slots coexist. It also pins the {key} placeholder reaching the wire
        // unsubstituted: the client puts the selected value in.
        'nodes/select-edit-option.json' => fn (): Component => Select::make('team_id')
            ->label('Team')
            ->options([
                ['value' => 1, 'label' => 'Platform'],
                ['value' => 2, 'label' => 'Design'],
            ])
            ->default(1)
            ->createOptionForm([
                TextInput::make('name')->label('Name')->required(),
            ])
            ->createOptionUrl('/oriel-teams')
            ->createOptionModalHeading('New team')
            ->editOptionForm([
                TextInput::make('name')->label('Name')->required(),
            ])
            ->editOptionUrl('/oriel-teams/{key}')
            ->editOptionModalHeading('Rename team'),
        // An attach action introduces no node type: it is the ordinary modal-form action whose
        // schema is the record select plus the author's pivot fields, pointed at the attach route,
        // so the fixture pins the composed shape. Built from the primitives rather than
        // RelationManager::attachAction(), which needs a parent model and a route; that factory is
        // unit-tested against these props in RelationManagerTest.
        'nodes/attach-action.json' => fn (): Component => Action::make('Attach')
            ->action('/oriel-projects/1/collaborators/attach')
            ->modalHeading('Attach collaborator')
            ->modalSubmitActionLabel('Attach')
            ->schema([
                Select::make('recordId')
                    ->label('Record')
                    ->searchable()
                    ->optionsUrl('/oriel-projects/1/collaborators/attachable'),
                Select::make('role')->label('Role')->options([
                    ['value' => 'editor', 'label' => 'Editor'],
                    ['value' => 'viewer', 'label' => 'Viewer'],
                ]),
            ]),
        'nodes/table.json' => fn (): Component => membersTable(),
        // v5's ?tableAction=&tableActionRecord=: the row the address names, with the action to open (ADR-0168).
        'nodes/table-mounted-record-action.json' => fn (): Component => mountedRecordActionTable(),
        // The two modes that skip the count. The cursor one is mid-set, so it pins both cursors on
        // the page key.
        'nodes/table-pagination-simple.json' => fn (): Component => paginationModeTable(PaginationMode::Simple),
        'nodes/table-pagination-cursor.json' => fn (): Component => paginationModeTable(
            PaginationMode::Cursor,
            ['page' => (new Cursor(['fixture_projects.id' => 2], true))->encode()],
        ),
        // The two withheld shapes, one fixture each, which is the whole wire change.
        // withhold() stands in for Page's request-aware pass. The table keeps its chrome and
        // request state and carries no rows or pagination; the section keeps its header and
        // slots and carries no children.
        'nodes/table-withheld.json' => fn (): Component => Table::make('orders')
            ->columns([
                TextColumn::make('reference')->label('Reference')->sortable()->searchable(),
                TextColumn::make('status')->label('Status'),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(['open' => 'Open', 'shipped' => 'Shipped'])])
            ->defaultSort('reference')
            ->query(FixtureProject::query())
            ->deferLoading()
            ->withhold(),
        'nodes/section-withheld.json' => fn (): Component => Section::make('Activity')
            ->key('activity')
            ->description('The last thirty days')
            ->headerActions([Action::make('Export')->url('/activity/export')])
            ->schema([Text::make('Arrives with the follow-up')])
            ->deferLoading()
            ->withhold(),
        // A wizard step withheld is the withheld section again: its label, icon and key stay for
        // the strip and it carries no children.
        'nodes/wizard-step-withheld.json' => fn (): Component => Wizard::make([
            Step::make('Account')->schema([TextInput::make('email')->label('Email')]),
            Step::make('Billing')
                ->description('Card and VAT')
                ->icon('circle-check')
                ->schema([TextInput::make('card')->label('Card')])
                ->deferLoading()
                ->withhold(),
        ]),
        // A container bound to a relation names the fields inside under it, which is all it puts
        // on the wire.
        'nodes/section-relationship.json' => fn (): Component => Form::make('/members/1')
            ->method('put')
            ->submitLabel('Save member')
            ->schema([
                TextInput::make('name')->label('Name'),
                Section::make('Team')
                    ->relationship('team')
                    ->schema([TextInput::make('name')->label('Team name')]),
            ]),
        // A layout withheld inside a page form is the withheld section unchanged; the form
        // around it carries nothing new.
        'nodes/form-withheld-section.json' => fn (): Component => Form::make('/projects/1')
            ->method('put')
            ->submitLabel('Save project')
            ->schema([
                TextInput::make('name')->label('Project name'),
                Section::make('Budget')
                    ->key('budget')
                    ->description('Loaded when this section scrolls into view.')
                    ->schema([TextInput::make('budget')->label('Budget')])
                    ->deferLoading()
                    ->withhold(),
            ]),
        // Columns without label() derive their header from the key server-side (v5's own column
        // transform), so the wire always carries a label.
        'nodes/table-derived-labels.json' => fn (): Component => Table::make('audit-log')
            ->columns([
                TextColumn::make('email_verified_at'),
                TextColumn::make('createdAt'),
                TextColumn::make('is-admin'),
            ])
            ->records([
                ['_key' => '1', 'email_verified_at' => 'Jul 1, 2026', 'createdAt' => 'Jul 1, 2026', 'is-admin' => 'Yes'],
            ]),
        'nodes/table-interactive.json' => fn (): Component => interactiveMembersTable(),
        'nodes/table-saved-views.json' => fn (): Component => savedViewsMembersTable(),
        'nodes/table-filters.json' => fn (): Component => filteredMembersTable(),
        'nodes/table-filter-schema.json' => fn (): Component => parityFilterSchemaTable(),
        'nodes/table-filters-placement.json' => fn (): Component => parityPlacedFiltersTable(),
        'nodes/table-column-search.json' => fn (): Component => parityColumnSearchTable(),
        'nodes/color-column.json' => fn (): Component => paletteTable(),
        'nodes/custom-column.json' => fn (): Component => parityCustomColumnTable(),
        // v5's minValue() and maxValue(): the input's min and max, the rules staying server side (ADR-0164).
        'nodes/text-input-bounds.json' => fn (): Component => TextInput::make('quantity')->integer()->minValue(1)->maxValue(99),
        // v5's plain pattern mask (ADR-0164).
        'nodes/text-input-mask.json' => fn (): Component => TextInput::make('phone')->mask('(999) 999-9999'),
        // v5's revealable() password and AccountWidget (ADR-0171).
        'nodes/text-input-revealable.json' => fn (): Component => TextInput::make('password')->password()->revealable(),
        'nodes/account-widget.json' => function (): Component {
            test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Dan Harrin']));

            return AccountWidget::make()->logoutUrl('/logout');
        },
        // v5's autocomplete() and autofocus() (ADR-0171 amendment), and the account widget's avatar url.
        'nodes/text-input-autocomplete.json' => fn (): Component => TextInput::make('password')->password()->autocomplete('current-password')->autofocus(),
        // v5's autocapitalize() (forms/src/Components/Concerns/CanBeAutocapitalized.php).
        'nodes/text-input-autocapitalize.json' => fn (): Component => TextInput::make('name')->autocapitalize('words'),
        'nodes/account-widget-avatar.json' => function (): Component {
            test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Dan Harrin']));

            return AccountWidget::make()->logoutUrl('/logout')->avatarUrl('data:image/png;base64,iVBORw0KGgo=');
        },
        // A select's own placeholder and v5's selectablePlaceholder(false) (ADR-0164).
        'nodes/select-placeholder.json' => fn (): Component => Select::make('status')->options(['draft' => 'Draft', 'live' => 'Live'])->placeholder('Pick a status')->selectablePlaceholder(false),
        // v5's column placeholder: on the column, the blank cell left blank (ADR-0164).
        'nodes/text-column-placeholder.json' => fn (): Component => Table::make('posts')->columns([TextColumn::make('title'), TextColumn::make('notes')->placeholder('No notes.')])->records([['_key' => '1', 'title' => 'Draft', 'notes' => null], ['_key' => '2', 'title' => 'Zero', 'notes' => '0']]),
        // v5's prose() on a plain text entry (ADR-0164).
        'nodes/text-entry-prose.json' => fn (): Component => Infolist::make()->record(['bio' => 'Ada Lovelace wrote the first published algorithm for a machine.'])->schema([TextEntry::make('bio')->prose()]),
        // v5's limitList(): the cut count in "and :count more" for a list that cannot expand, and the toggle's two labels for one that can (R2-04).
        'nodes/text-entry-limit-list.json' => fn (): Component => Infolist::make()->record(['tags' => ['a', 'b', 'c', 'd', 'e']])->schema([TextEntry::make('tags')->bulleted()->limitList(2), TextEntry::make('tags')->bulleted()->limitList(2)->expandableLimitedList()]),
        // v5's per breakpoint columns() on a CheckboxList, Grid's vocabulary (ADR-0164).
        'nodes/checkbox-list-responsive.json' => fn (): Component => CheckboxList::make('channels')->options(['email' => 'Email', 'sms' => 'SMS', 'push' => 'Push', 'post' => 'Post'])->columns(['default' => 1, 'sm' => 2, 'lg' => 4]),
        // A table in a page's widget band draws as a card beside the band's stat and chart cards.
        'nodes/table-widget.json' => fn (): Component => Table::make('flagged')->heading('Flagged orders')->columns([TextColumn::make('number')])->records([['_key' => '1', 'number' => 'OR-1']])->drawnAsWidget(),
        'nodes/text-column-tuners.json' => fn (): Component => displayTunersTable(),
        'nodes/text-entry-tuners.json' => fn (): Component => displayTunersInfolist(),
        'nodes/image-stacked.json' => fn (): Component => stackedAvatarsTable(),
        'nodes/repeatable-entry-grid.json' => fn (): Component => repeatableGridInfolist(),
        'nodes/infolist.json' => fn (): Component => scalarEntriesInfolist(),
        'nodes/infolist-structured.json' => fn (): Component => structuredEntriesInfolist(),
        'pages/view-record.json' => fn (): Envelope => viewRecordPage(),
        'nodes/table-summaries.json' => fn (): Component => summarizedProjectsTable(),
        'nodes/table-layout-columns.json' => fn (): Component => layoutColumnsInboxTable(),
        // The responsive table: the two breakpoint keys on columns and containers, the stacking
        // flag and the grid map. Two fixtures because they answer two questions, which columns the
        // screen draws and how the records are arranged.
        'nodes/table-responsive.json' => fn (): Component => responsiveMembersTable(),
        'nodes/table-content-grid.json' => fn (): Component => responsiveCardsTable(),
        'nodes/table-column-groups.json' => fn (): Component => columnGroupsOrdersTable(),
        'nodes/table-column-bags.json' => fn (): Component => columnBagsTable(),
        'nodes/table-image-bags.json' => fn (): Component => imageBagsTable(),
        // v5's square(): a set height becomes the width too.
        'nodes/table-image-square.json' => fn (): Component => Table::make('brands')
            ->columns([ImageColumn::make('logo')->label('Logo')->square()->imageHeight(48)])
            ->records([['_key' => '1', 'logo' => '/a/logo.png']]),
        // An action group's trigger bag: the root group's button and a nested group's submenu
        // trigger, each its own, with the actions inside carrying none. The calendar trigger's bag,
        // beside the wrapper bag it must not merge with.
        'nodes/date-picker-trigger-bag.json' => fn (): Component => DatePicker::make('due')
            ->label('Due')
            ->native(false)
            ->extraTriggerAttributes(['data-testid' => 'open-calendar'])
            ->extraFieldWrapperAttributes(['data-testid' => 'due-wrapper']),
        'nodes/date-time-picker-trigger-bag.json' => fn (): Component => DateTimePicker::make('start')
            ->label('Start')
            ->native(false)
            ->extraTriggerAttributes(['data-testid' => 'open-calendar']),
        // The five regions as named slots, each holding ordinary nodes.
        'nodes/table-regions.json' => fn (): Component => Table::make('regions')
            ->columns([TextColumn::make('name')->label('Member')])
            ->toolbarStart([Badge::make('Season 2026')])
            ->toolbarEnd([
                Action::make('Export')->url('/members/export')->outlined(),
                Action::make('Broadcast')->url('/members/broadcast'),
            ])
            ->aboveContent([Text::make('Showing members of the current season.')])
            ->belowContent([Text::make('Totals exclude archived members.')])
            ->footer([Text::make('Synced nightly.')])
            ->records([['_key' => '1', 'name' => 'Ada Lovelace']]),
        // Filters placed in the table's own regions, beside one left in the dropdown: each travels
        // with its region's slot name, and all three share the table's state.
        'nodes/table-filter-regions.json' => fn (): Component => Table::make('placed-filters')
            ->columns([TextColumn::make('name')->label('Member')])
            ->filters([
                SelectFilter::make('state')->label('State')->options(['open' => 'Open', 'closed' => 'Closed'])->placement(TableRegion::ToolbarStart),
                TernaryFilter::make('verified')->label('Verified')->placement('above-content'),
                SelectFilter::make('plan')->label('Plan')->options(['free' => 'Free', 'pro' => 'Pro']),
            ])
            ->records(parityPage([['_key' => '1', 'name' => 'Ada Lovelace']])),
        // Column state kept by the host: the page's endpoint and the stored state the load closure
        // answered, bounded on the way out, so the unknown key is dropped.
        'nodes/table-column-persistence.json' => fn (): Component => Table::make('persisted-columns')
            ->columns([
                TextColumn::make('name')->label('Member'),
                TextColumn::make('email')->label('Email')->toggleable(),
                TextColumn::make('plan')->label('Plan')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->persistColumnsUsing(
                fn (): array => ['order' => ['email', 'name', 'plan', 'retired'], 'hidden' => ['email']],
                fn (): null => null,
            )
            ->columnPersistenceUrl('/members/_oriel/columns/persisted-columns')
            ->records([['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'plan' => 'Pro']]),
        // Saved views drawn as shortcuts beside the picker: the flag rides the view, the bar's name
        // rides the translations, and a view without it is the picker's alone.
        'nodes/table-saved-view-shortcuts.json' => fn (): Component => Table::make('shortcut-views')
            ->columns([TextColumn::make('name')->label('Member'), TextColumn::make('plan')->label('Plan')->toggleable()])
            ->savedViews([
                SavedView::make('pro', 'Pro members')->parameters(['filter' => ['plan' => ['value' => 'pro']]])->shortcut(),
                SavedView::make('compact', 'Compact')->columns(['name', 'plan'], ['plan'])->shortcut(),
                SavedView::make('everyone', 'Everyone'),
            ])
            ->records([['_key' => '1', 'name' => 'Ada Lovelace', 'plan' => 'Pro']]),
        // List tabs (ADR-0157): the strip in declaration order, the default (first) tab active, an
        // eager badge with its colour, a lazy one marked in its place, and the endpoint it is
        // asked at. A records() closure, which receives the active tab, keeps the fixture free of
        // a database.
        'nodes/table-tabs.json' => fn (): Component => Table::make('orders')
            ->columns([TextColumn::make('number')->label('Order')])
            ->tabs([
                null => Tab::make('All')->badge(3),
                'new' => Tab::make()->icon('circle-check')->badge(2)->badgeColor('info'),
                'cancelled' => Tab::make()->badge(fn (): int => 1)->badgeColor('danger')->lazyLoadedBadge(),
            ])
            ->tabBadgesUrl('/orders/_oriel/tab-badges/orders')
            ->records(fn (): array => [['_key' => '1', 'number' => 'N1']]),
        // The table's own three bags, each on its own element.
        'nodes/table-chrome-bags.json' => fn (): Component => Table::make('chrome-bags')
            ->columns([TextColumn::make('name')->label('Member')->searchable()])
            ->extraAttributes(['data-testid' => 'members-table', 'class' => 'members-table'])
            ->extraToolbarAttributes(['data-testid' => 'members-toolbar'])
            ->extraPaginationAttributes(['data-testid' => 'members-pagination'])
            ->records(parityPage([['_key' => '1', 'name' => 'Ada Lovelace']])),
        // The row anchor's bag is table level, so rows carry only their own reserved keys.
        'nodes/table-record-link-bag.json' => fn (): Component => Table::make('record-link-bag')
            ->columns([TextColumn::make('name')->label('Member'), TextColumn::make('plan')->label('Plan')])
            ->recordUrl('/members/{key}')
            ->extraRecordLinkAttributes(['data-testid' => 'open-record'])
            ->extraRecordLinkAttributes(['data-analytics-id' => 'members.open'], merge: true)
            ->records([
                ['_key' => '1', 'name' => 'Ada Lovelace', 'plan' => 'Pro'],
                ['_key' => '2', 'name' => 'Grace Hopper', 'plan' => 'Free'],
            ]),
        // The control's own bag on every field type v5 gives it, each beside a wrapper bag where
        // the two must stay on separate elements.
        'nodes/field-input-bags.json' => fn (): Component => Stack::make()->schema([
            TextInput::make('title')->label('Title')->extraInputAttributes(['data-testid' => 'title-control'])->extraFieldWrapperAttributes(['data-testid' => 'title-wrapper']),
            Textarea::make('notes')->label('Notes')->extraInputAttributes(['data-testid' => 'notes-control']),
            Checkbox::make('terms')->label('Terms')->extraInputAttributes(['data-testid' => 'terms-control']),
            ColorPicker::make('brand')->label('Brand')->extraInputAttributes(['data-testid' => 'brand-control']),
            DatePicker::make('due')->label('Due')->extraInputAttributes(['data-testid' => 'due-control']),
            DateTimePicker::make('start')->label('Start')->extraInputAttributes(['data-testid' => 'start-control']),
            TimePicker::make('at')->label('At')->extraInputAttributes(['data-testid' => 'at-control'])->extraInputAttributes(['data-analytics-id' => 'form.at'], merge: true),
            Radio::make('plan')->label('Plan')->options(['free' => 'Free', 'pro' => 'Pro'])->extraInputAttributes(['data-testid' => 'plan-option']),
            CheckboxList::make('tags')->label('Tags')->options(['a' => 'A', 'b' => 'B'])->extraInputAttributes(['data-testid' => 'tags-option']),
            ToggleButtons::make('size')->label('Size')->options(['s' => 'S', 'm' => 'M'])->extraInputAttributes(['data-testid' => 'size-option']),
            Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member'])->extraInputAttributes(['data-testid' => 'role-control']),
            TagsInput::make('labels')->label('Labels')->extraInputAttributes(['data-testid' => 'labels-control']),
            FileUpload::make('attachment')->label('Attachment')->uploadUrl('/uploads')->extraInputAttributes(['data-testid' => 'attachment-control']),
        ]),
        // The editable columns' control bag, beside the cell bag on the td around it.
        'nodes/table-editable-bags.json' => fn (): Component => Table::make('editable-bags')
            ->columns([
                TextColumn::make('title')->label('Title'),
                TextInputColumn::make('estimate')->label('Estimate')->updateStateUsing('/tasks/cell')->extraInputAttributes(['data-testid' => 'estimate-control'])->extraCellAttributes(['data-testid' => 'estimate-cell']),
                CheckboxColumn::make('done')->label('Done')->updateStateUsing('/tasks/cell')->extraInputAttributes(['data-testid' => 'done-control']),
                SelectColumn::make('status')->label('Status')->updateStateUsing('/tasks/cell')->options(['todo' => 'To do', 'doing' => 'Doing'])->extraInputAttributes(['data-testid' => 'status-control']),
            ])
            ->records([
                ['_key' => '1', 'title' => 'Ship the wire', 'estimate' => '3', 'done' => true, 'status' => 'doing'],
            ]),
        'nodes/action-group-bags.json' => fn (): Component => ActionGroup::make([
            ActionGroup::make([
                Action::make('Archive')->action('/oriel-actions/archive'),
            ])->label('More')->extraAttributes(['data-testid' => 'submenu-trigger']),
            Action::make('Duplicate')->action('/oriel-actions/duplicate'),
        ])->label('Manage')->extraAttributes(['data-testid' => 'menu-trigger'])->extraAttributes(['data-analytics-id' => 'project.menu'], merge: true),
        'nodes/infolist-image-bags.json' => fn (): Component => imageBagsInfolist(),
        'nodes/table-filter-searchable.json' => fn (): Component => searchableFilterMembersTable(),
        'nodes/table-grouped-actions.json' => fn (): Component => groupedActionsMembersTable(),
        'nodes/table-record-url.json' => fn (): Component => recordUrlMembersTable(),
        // The row chrome: one fixture for the table-level row decisions, because they are read
        // together on the same <tr>.
        'nodes/table-row-chrome.json' => fn (): Component => rowChromeMembersTable(),
        // The per-column chrome, in its own fixture because it is a column-level set and folding
        // it into the row chrome would make one fixture answer two questions. All five members
        // share a serialization site, and their key order beside the display keys is what is
        // pinned.
        'nodes/table-column-chrome.json' => fn (): Component => columnChromeMembersTable(),
        'nodes/table-row-header.json' => fn (): Component => rowHeaderMembersTable(),
        // The table-level chrome: the search object gaining two keys and the empty state gaining
        // an icon and real Action nodes, shapes no other fixture carries.
        'nodes/table-search-chrome.json' => fn (): Component => searchChromeMembersTable(),
        // The trigger's own chrome and the group's dropdown geometry, on one group, pinned in the
        // relationship an author writes them in.
        'nodes/action-chrome.json' => fn (): Component => chromedActionGroup(),
        // buttonGroup(): the group as an inline segmented run, with no trigger chrome of its own.
        'nodes/action-button-group.json' => fn (): Component => buttonGroupActionGroup(),
        // A field's own actions in its prefix, suffix and after-label slots (ADR-0060 amendments).
        'nodes/text-input-affix-actions.json' => fn (): Component => TextInput::make('sku')
            ->prefixAction(Action::make('Scan')->url('/scanner'))
            ->suffixAction(Action::make('Copy')->url('/copy'))
            ->hintAction(Action::make('Help')->url('/help/sku')),
        // An explicit primary on a menu item, which a grouped item draws where v5's gray default would not.
        'nodes/action-group-primary-item.json' => fn (): Component => ActionGroup::make([
            Action::make('Feature')->action('/feature')->color('primary'),
            Action::make('Archive')->action('/archive'),
        ]),
        // A notification's action that fires a browser event and posts to its same origin url (ADR-0169 amendments 3 and 5).
        'nodes/notification-action-event-post.json' => fn (): array => Action::make('Retry')->dispatch('export-retried', ['id' => 7])->url('/exports/7/retry')->postToUrl()->toNotificationNode(),
        // The modal chrome, all seven members on one action: the shape of the modal chrome block,
        // which no other fixture carries past the three presentation flags.
        'nodes/action-modal-chrome.json' => fn (): Component => chromeTailAction(),
        // `paginated(false)`: a set of absences on a table that still carries selection, kept
        // apart from the row chrome so each fixture answers one question.
        'nodes/table-unpaginated.json' => fn (): Component => unpaginatedMembersTable(),
        'nodes/table-editable.json' => fn (): Component => editableTasksTable(),
        // Per-row options in their own fixture, since the features are independent and a focused
        // fixture fails more legibly. It pins the split: a per-row source rides the cells while
        // the column carries only the marker, and under the lazy mode a cell carries just the pair
        // for its value. Plus the empty per-row list, legal here and refused for a table-wide
        // array.
        'nodes/table-editable-async.json' => fn (): Component => perRecordOptionsTasksTable(),
        'nodes/table-editable-searchable.json' => fn (): Component => searchableOptionsTasksTable(),
        // The SelectColumn tail's wire, kept apart from the searchable fixture: a disabled option
        // flagged on its pair (per row, since the condition is a Closure), the native control,
        // the dropdown side, an opted-out wrap, a declared cap and the four message strings.
        'nodes/table-editable-select-tail.json' => fn (): Component => selectTailTasksTable(),
        'nodes/table-reorder.json' => fn (): Component => reorderableChaptersTable(),
        'nodes/table-reorder-trigger.json' => fn (): Component => reorderTriggerChaptersTable(),
        'nodes/table-record-actions-position.json' => fn (): Component => actionsPositionMembersTable(),
        'nodes/table-record-actions-alignment.json' => fn (): Component => actionsAlignmentMembersTable(),
        'nodes/table-selection-cap.json' => fn (): Component => cappedSelectionMembersTable(),
        'nodes/table-cell-links.json' => fn (): Component => cellLinksDocsTable(),
        'nodes/table-bulk-actions.json' => fn (): Component => bulkActionsMembersTable(),
        'nodes/table-soft-delete.json' => fn (): Component => softDeleteMembersTable(),
        'nodes/table-record-action-record-url.json' => fn (): Component => recordUrlMethodsTable(),
        // A bulk form modal that prefills from the selection. No new prop: modal.prefill is the
        // ordinary marker, and what makes it selection-aware is that the node is a bulk-action, so
        // the client appends the selection envelope to the GET.
        'nodes/table-bulk-prefill.json' => fn (): Component => Table::make('members')
            ->columns([
                TextColumn::make('name')->label('Name'),
                TextColumn::make('role')->label('Role'),
            ])
            ->toolbarActions([
                BulkAction::make('Change role')
                    ->action('/members/change-role')
                    ->modalHeading('Change role')
                    ->modalDescription('Change the role of the :count selected members.')
                    ->prefill('/members/change-role/prefill')
                    ->schema([
                        Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
                    ]),
            ])
            ->records([
                ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner'],
                ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Admin'],
            ]),
        'nodes/table-header.json' => fn (): Component => headerRegionMembersTable(),
        'nodes/table-reconciled-selection.json' => fn (): Component => reconciledSelectionMembersTable(),
        'nodes/repeatable-entry-table.json' => fn (): Component => tableRepeatableInfolist(),
        'nodes/table-record-groups.json' => fn (): Component => groupedMembersTable(),
        'nodes/table-group-summaries.json' => fn (): Component => groupSummariesMembersTable(),
        'nodes/table-groups-only.json' => fn (): Component => groupsOnlyMembersTable(),
        'nodes/table-select-groups-only.json' => fn (): Component => selectGroupsOnlyMembersTable(),
        'nodes/table-selection.json' => fn (): Component => selectionMembersTable(),
        'nodes/text-color.json' => fn (): Component => Text::make('Last updated just now')->color('gray'),
        'nodes/text-input.json' => fn (): Component => TextInput::make('email')
            ->label('Email address')
            ->placeholder('you@example.com')
            ->helperText('We never share your email.')
            ->required(),
        // The hint family and three of the ten extra-content positions on one field, because the
        // two are different channels: the hint is props (no Icon node exists to compose, so the
        // preset is not a node list as in v5) while the positions are named slots carrying whole
        // nodes. A fixture naming one would let the other drift.
        'nodes/field-extra-content.json' => fn (): Component => TextInput::make('vat_number')
            ->label('VAT number')
            ->helperText('Leave blank if you are not VAT registered.')
            ->hint('Optional')
            ->hintIcon('circle-question-mark', 'We use this on invoices only.')
            ->aboveLabel([Text::make('Billing')])
            ->afterLabel([Badge::make('EU only')])
            ->belowContent([Text::make('Format: two letters followed by up to twelve digits.')]),
        // The slider's options travel as data, each under its setter's name; the canonical one
        // carries only what v5's setUp() adds (required).
        'nodes/slider.json' => fn (): Component => Slider::make('rating')->label('Rating'),
        // A range: two handles, so a name per handle, plus every option family a
        // noUiSlider build reads, so a renderer that drops one is caught here.
        'nodes/slider-range.json' => fn (): Component => Slider::make('price')
            ->label('Price')
            ->range(0, 1000)
            ->step(10)
            ->default([200, 700])
            ->fillTrack([false, true, false])
            ->behavior([Behavior::Tap, Behavior::Drag])
            ->tooltips()
            ->pips(PipsMode::Values, density: 5)
            ->pipsValues([0, 250, 500, 750, 1000])
            ->minDifference(50)
            ->maxDifference(800),
        // The preview is an endpoint rather than a wire prop, so unlike CodeEntry no fixture
        // carries generated markup, only the URL the renderer posts to. The rendered HTML's safety
        // is pinned by the hostile matrix in MarkdownEditorTest and at the playground's layers.
        'nodes/markdown-editor.json' => fn (): Component => MarkdownEditor::make('description')
            ->label('Description')
            ->helperText('Markdown is supported.')
            ->placeholder('Write a few paragraphs…')
            ->minHeight('16rem'),
        'nodes/markdown-editor-preview.json' => fn (): Component => MarkdownEditor::make('body')
            ->label('Body')
            ->toolbarButtons([
                ['bold', 'italic', 'link'],
                ['heading', 'blockquote', 'codeBlock'],
                ['attachFiles'],
            ])
            ->previewUsing('/projects/1/markdown/preview')
            ->fileAttachmentsUsing('/projects/1/markdown/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg'])
            ->fileAttachmentsMaxSize(2048),
        // The default toolbar carries `table`, as v5's does, so even the minimal fixture ships the
        // eleven floating cell-operation labels.
        'nodes/rich-editor.json' => fn (): Component => RichEditor::make('body')
            ->label('Body')
            ->helperText('Formatting is supported.')
            ->placeholder('Write something…'),
        'nodes/rich-editor-attachments.json' => fn (): Component => RichEditor::make('body')
            ->label('Body')
            ->toolbarButtons([
                ['bold', 'italic', 'link'],
                ['h2', 'blockquote', 'codeBlock'],
                ['table', 'attachFiles'],
            ])
            ->fileAttachmentsUsing('/projects/1/rich/attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/png', 'image/jpeg'])
            ->fileAttachmentsMaxSize(2048),
        'nodes/rich-editor-merge-tags.json' => fn (): Component => RichEditor::make('body')
            ->label('Body')
            ->mergeTags(['name' => 'Full name', 'today' => "Today's date"])
            ->activePanel('mergeTags'),
        // The tail's settings together: the tools, a palette with a custom shade pair, custom
        // colours, resizing, alt editing, the sticky settings and an uploading line. A field
        // that merely attaches ships none of it, which nodes/rich-editor-attachments.json pins.
        'nodes/rich-editor-tail.json' => fn (): Component => RichEditor::make('body')
            ->label('Body')
            ->toolbarButtons([
                ['bold', 'link', 'textColor', 'highlight', 'small'],
                ['h2', 'h3', 'h4', 'lead'],
                ['blockquote', 'details', 'grid', 'gridDelete'],
                ['table', 'attachFiles'],
                ['undo', 'redo'],
            ])
            ->textColors([
                'brand' => TextColor::make('Brand', '#0ea5e9', '#38bdf8'),
                'warning' => TextColor::make('Warning', '#f59e0b'),
            ])
            ->customTextColors()
            ->resizableImages()
            ->editableImageAlt()
            ->stickyToolbar()
            ->stickyPanels()
            ->stickyOffset('4rem')
            ->uploadingFileMessage('One moment')
            ->fileAttachmentsUsing('/projects/1/rich/attachments'),
        // A security assertion as well as a shape: the record's body carries a <script> and the
        // fixture does not, because html() sanitizes at serialization. A fixture that passed with
        // the script present would be the regression.
        'nodes/text-entry-html.json' => fn (): Component => Infolist::make()
            ->record(['body' => '<h2 class="oriel-align-center">Kickoff</h2><p>Ship <strong>early</strong>.</p><script>alert(1)</script>'])
            ->schema([
                TextEntry::make('body')->label('Body')->html(),
            ]),
        // The tail's belts at the wire: a colour span arrives with the style the display door wrote
        // from its name (the reader's own style gone), a name the palette lacks arrives bare, a
        // grid outside its twelve tracks and a page-sized image lose the attribute and keep the
        // element, a class on the wrong element is dropped, and the details block arrives whole.
        'nodes/text-entry-html-text-colors.json' => fn (): Component => Infolist::make()
            ->record(['body' => '<p><span class="oriel-color" data-color="brand" style="position:fixed;inset:0">brand</span> <span class="oriel-color" data-color="no-such-name">stray</span></p>'
                .'<div class="oriel-grid" data-cols="99" data-from-breakpoint="md"><div class="oriel-grid-col" data-col-span="1"><p>column</p></div></div>'
                .'<p class="oriel-lead"><img src="https://example.com/a.png" alt="photo" width="100000" height="320"></p>'
                .'<details><summary>More</summary><div data-type="detailsContent"><p>inside</p></div></details>'])
            ->schema([
                TextEntry::make('body')->label('Body')->html()->textColors([
                    'brand' => TextColor::make('Brand', '#0ea5e9', '#38bdf8'),
                ]),
            ]),
        // The trust statement at the wire: a text value arrives escaped, an Htmlable one arrives
        // through both belts (its script gone, its link severed from the opener), and a tag the
        // map does not declare arrives as nothing.
        'nodes/text-entry-html-merge-tags.json' => fn (): Component => Infolist::make()
            ->record(['name' => 'Ann <Lee>', 'body' => '<p>Dear <span data-type="mergeTag" data-id="name"></span>, see <span data-type="mergeTag" data-id="profile"></span>.<span data-type="mergeTag" data-id="undeclared"></span></p>'])
            ->schema([
                TextEntry::make('body')->label('Body')->html()->mergeTags(fn ($record): array => [
                    'name' => $record['name'],
                    'profile' => new HtmlString('<a href="/people/1">profile</a><script>alert(1)</script>'),
                ]),
            ]),
        'nodes/textarea.json' => fn (): Component => Textarea::make('message')
            ->label('Message')
            ->helperText('A few sentences is plenty.')
            ->rows(6)
            ->required(),
        // The cascade at the wire: the section declares it once and every field under it carries
        // `inlineLabel: true`, the toggle and the hinted field included, while the field that opted
        // out carries nothing. The section itself carries nothing either.
        'nodes/inline-label.json' => fn (): Component => Section::make('Account')
            ->inlineLabel()
            ->schema([
                TextInput::make('name')->label('Name')->required(),
                TextInput::make('vat')->label('VAT')->hint('EU only'),
                Toggle::make('newsletter')->label('Newsletter'),
                TextInput::make('stacked')->label('Stacked')->inlineLabel(false),
            ]),
        'nodes/inline-label-entry.json' => fn (): Component => Infolist::make()
            ->inlineLabel()
            ->record(['name' => 'Ada', 'role' => 'Admin'])
            ->schema([
                TextEntry::make('name')->label('Name'),
                TextEntry::make('role')->label('Role')->inlineLabel(false),
            ]),
        'nodes/toggle.json' => fn (): Component => Toggle::make('notifications')
            ->label('Enable notifications')
            ->default(),
        'pages/basic-page.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Section::make('Oriel link check')
                        ->schema([
                            Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                            Text::make('Renderer (@orielphp/vue3): 0.0.0')->key('renderer-version'),
                            Badge::make('Rendered by @orielphp/vue3'),
                        ]),
                ]),
        ),
        'pages/contact-form.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Section::make('Contact us')
                        ->schema([
                            Form::make('/contact')
                                ->submitLabel('Send message')
                                ->schema([
                                    TextInput::make('name')
                                        ->label('Your name')
                                        ->placeholder('Ada Lovelace')
                                        ->required(),
                                    TextInput::make('email')
                                        ->label('Email address')
                                        ->placeholder('ada@example.com')
                                        ->helperText('We will only use this to reply.')
                                        ->required()
                                        ->live(),
                                    Select::make('topic')
                                        ->label('Topic')
                                        ->placeholder('What is this about?')
                                        ->options(['sales' => 'Sales', 'support' => 'Support', 'feedback' => 'Feedback'])
                                        ->required()
                                        ->live(),
                                    Textarea::make('message')
                                        ->label('Message')
                                        ->placeholder('How can we help?')
                                        ->rows(6)
                                        ->required(),
                                    Checkbox::make('subscribe')
                                        ->label('Keep me posted about product news'),
                                ]),
                        ]),
                ]),
        ),
        'pages/profile-form.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Section::make('Your profile')
                        ->schema([
                            Form::make('/profile')
                                ->submitLabel('Save profile')
                                ->schema([
                                    DatePicker::make('birthday')
                                        ->label('Birthday')
                                        ->minDate('1900-01-01')
                                        ->maxDate('2025-12-31')
                                        ->required(),
                                    Radio::make('contact_preference')
                                        ->label('Preferred contact')
                                        ->options(['email' => 'Email', 'phone' => 'Phone', 'none' => 'Do not contact'])
                                        ->default('email')
                                        ->inline(),
                                    CheckboxList::make('interests')
                                        ->label('Interests')
                                        ->options(['news' => 'Product news', 'offers' => 'Offers', 'research' => 'Research invites'])
                                        ->columns(2),
                                    TagsInput::make('skills')
                                        ->label('Skills')
                                        ->placeholder('Add a skill and press Enter')
                                        ->suggestions(['PHP', 'Vue', 'Laravel', 'TypeScript'])
                                        ->live(),
                                    KeyValue::make('metadata')
                                        ->label('Metadata')
                                        ->keyLabel('Property')
                                        ->valueLabel('Detail')
                                        ->reorderable(),
                                ]),
                        ]),
                ]),
        ),
        'pages/actions.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Section::make('Actions')
                        ->schema([
                            Text::make('Each button posts to a route that flashes a notification and redirects back.'),
                            Action::make('Send test notification')->action('/oriel-actions/notify'),
                            Action::make('Reset demo data')
                                ->action('/oriel-actions/reset')
                                ->color('danger')
                                ->requiresConfirmation()
                                ->modalHeading('Reset demo data?')
                                ->modalDescription('This permanently clears the demo records and cannot be undone.')
                                ->modalSubmitActionLabel('Reset')
                                ->modalCancelActionLabel('Keep data'),
                        ]),
                ]),
        ),
        'pages/layout.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Section::make('Layout demo')
                        ->description('A grid with spans and a nested fieldset')
                        ->schema([
                            Grid::make()
                                ->schema([
                                    TextInput::make('first_name')->label('First name'),
                                    TextInput::make('last_name')->label('Last name'),
                                    Fieldset::make('Address')
                                        ->columnSpanFull()
                                        ->schema([
                                            TextInput::make('street')->label('Street'),
                                            TextInput::make('city')->label('City'),
                                        ]),
                                    Text::make('Spans ride any component inside a grid context.')
                                        ->columnSpanFull(),
                                ]),
                        ]),
                ]),
        ),
        // Tabs nesting a grid, order and start on its children, a flex row in the second tab, the
        // URL persistence opt-in, and the section's persisted collapse with both named regions.
        'pages/tabbed-form.json' => fn (): Envelope => Envelope::make(
            Section::make('Team member')
                ->collapsible()
                ->persistCollapsed()
                ->aside([
                    Text::make('Changes apply the next time this member signs in.'),
                ])
                ->footer([
                    Text::make('Last edited by Ada Lovelace.'),
                ])
                ->schema([
                    Form::make('/team/1')
                        ->method('put')
                        ->submitLabel('Save member')
                        ->schema([
                            Tabs::make('Member details')
                                ->persistTabInQueryString()
                                ->tabs([
                                    Tab::make('Identity')
                                        ->schema([
                                            Grid::make(['md' => 12])
                                                ->schema([
                                                    TextInput::make('last_name')
                                                        ->label('Last name')
                                                        ->columnSpan(['md' => 6])
                                                        ->columnOrder(['md' => 2]),
                                                    TextInput::make('first_name')
                                                        ->label('First name')
                                                        ->columnSpan(['md' => 6])
                                                        ->columnOrder(['md' => 1]),
                                                    TextInput::make('nickname')
                                                        ->label('Nickname')
                                                        ->columnSpan(['md' => 4])
                                                        ->columnStart(['md' => 9]),
                                                ]),
                                        ]),
                                    Tab::make('Access')
                                        ->columns(1)
                                        ->schema([
                                            Flex::make([
                                                Select::make('role')
                                                    ->label('Role')
                                                    ->options(['member' => 'Member', 'admin' => 'Admin']),
                                                Toggle::make('active')
                                                    ->label('Active')
                                                    ->grow(false),
                                            ])->from('lg'),
                                        ]),
                                ]),
                        ]),
                ]),
        ),
        'pages/table.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Members')->level(1),
                    membersTable(),
                ]),
        ),
        'pages/table-interactive.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Members')->level(1),
                    interactiveMembersTable(),
                ]),
        ),
        'pages/nested-tables.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Apollo')->level(1),
                    // The parent table declares no identity, so its node carries no
                    // queryStringIdentifier and it reads and writes the bare keys; that absence is
                    // the additivity proof.
                    parentProjectsTable(),
                    Section::make('Tasks')->schema([
                        // The nested table declares one, so it namespaces its state under
                        // `tasks[...]` and cannot collide with the table above.
                        nestedTasksTable(),
                    ]),
                ]),
        ),
        // The region placeholder in situ. The fixture pins the node a page serializes where a
        // region's content belongs; the content itself travels in the sibling `regions` prop,
        // outside every envelope. The declared name goes to Envelope::make() as Page passes it,
        // so the placement guard runs too: drop 'tasks' from that list and this fixture stops
        // building.
        'pages/page-with-region.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Apollo')->level(1),
                    Form::make('/oriel-projects/1')
                        ->method('put')
                        ->submitLabel('Save changes')
                        ->schema([
                            TextInput::make('name')->label('Name')->default('Apollo')->required(),
                        ]),
                    Section::make('Tasks')->schema([
                        Region::make('tasks'),
                    ]),
                ]),
            ['tasks'],
        ),

        // The deferred region's wire contract. The protocol schema does not move for it: `props`
        // is an open object with no per-type enumeration, so the contract lives here.
        //
        // Three placeholders, one per state of the three-valued marker, so the canonical
        // minimisation is pinned beside the two positive cases: `load`, `visible`, and an eager
        // region carrying nothing.
        //
        // The `deferred` marker is derived rather than authored, so the trigger map goes to
        // Envelope::make() as Page passes it: drop an entry and its placeholder loses its marker,
        // drop the map and the skeleton guard refuses the build.
        'pages/page-with-deferred-region.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Dashboard')->level(1),
                    Section::make('Live')->schema([
                        Region::make('live')->skeleton(height: '12rem', lines: 3),
                    ]),
                    Section::make('Below the fold')->schema([
                        Region::make('cards')->skeleton(lines: 2),
                    ]),
                    Section::make('Notes')->schema([
                        Region::make('notes'),
                    ]),
                ]),
            ['live', 'cards', 'notes'],
            ['live' => DeferTrigger::Load, 'cards' => DeferTrigger::Visible],
        ),

        // A page's lazy header widgets (ADR-0163 amendment): each placeholder carries the drawn
        // shape of the widget it stands for, and a height only when the widget declares one. They
        // load when their band comes into view, the band's regions in one request (amendment 10).
        'pages/page-with-lazy-widgets.json' => fn (): Envelope => Envelope::make(
            Grid::make(3)->schema([
                Region::make('widgets-header-0')->placeholderFor(Stat::make('Revenue', 3)->description('Up 3%'))->band('widgets-header'),
                Region::make('widgets-header-1')->placeholderFor(Chart::make('Orders'))->band('widgets-header'),
                Region::make('widgets-header-2')->placeholderFor(Text::make('Recent')->placeholderHeight('20rem'))->band('widgets-header'),
            ]),
            ['widgets-header-0', 'widgets-header-1', 'widgets-header-2'],
            ['widgets-header-0' => DeferTrigger::Visible, 'widgets-header-1' => DeferTrigger::Visible, 'widgets-header-2' => DeferTrigger::Visible],
        ),

        // A lazy band of stats draws one skeleton per stat on the band's own columns, so its
        // placeholder holds the band's box at every breakpoint (ADR-0163 amendment 8).
        'pages/page-with-lazy-widget-band.json' => fn (): Envelope => Envelope::make(
            Grid::make(2)->schema([
                Region::make('widgets-header-0')->columnSpanFull()->placeholderFor(Grid::make(['md' => 2, 'xl' => 4])->columnSpanFull()->schema([
                    Stat::make('Tenure', '4 yrs')->description('120 active'),
                    Stat::make('Turnover', '8%'),
                    Stat::make('Capacity', 12)->chart([1, 2, 3]),
                    Stat::make('Contractors', '9%')->visible(false),
                ]))->band('widgets-header'),
            ]),
            ['widgets-header-0'],
            ['widgets-header-0' => DeferTrigger::Visible],
        ),

        // A dashboard is a Page holding a Grid, with no widget container node. The polling half
        // cannot appear in a page fixture, since a poll is refused outside a region and region
        // payloads are a sibling prop; the region placeholder is what a fixture can pin, and the
        // interval itself is pinned on the chart fixture.
        'pages/dashboard.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Dashboard')->level(1),
                    Grid::make(3)->schema([
                        Stat::make('Open projects', 12)
                            ->description('Across every team')
                            ->descriptionIcon('waypoints'),
                        Stat::make('Tasks done this week', 37)
                            ->chart([2, 5, 4, 9, 6, 8, 3])
                            ->color('success'),
                        Stat::make('Budget committed', '$184,500')
                            ->url('/oriel-projects'),
                    ]),
                    Chart::make('Projects created')
                        ->chartType('bar')
                        ->labels(['May', 'June', 'July', 'August'])
                        ->dataset('Created', [4, 9, 7, 12]),
                    Region::make('live'),
                ]),
            ['live'],
        ),
    ];
}

function fileUploadPanelForm(): Form
{
    return Form::make('/oriel-gallery')->schema([
        FileUpload::make('photos')
            ->label('Photos')
            ->uploadUrl('/oriel-gallery/photos')
            ->multiple()
            ->reorderable()
            ->downloadable()
            ->openable()
            ->panelLayout('grid')
            ->itemPanelAspectRatio('1:1')
            ->imagePreviewHeight('120px')
            ->maxParallelUploads(2)
            ->appendFiles(),
    ]);
}

function fileUploadEditorForm(): Form
{
    return Form::make('/oriel-profile')->schema([
        FileUpload::make('avatar')
            ->label('Avatar')
            ->uploadUrl('/oriel-profile/avatar')
            ->avatar()
            ->imageEditor()
            ->circleCropper()
            ->imageEditorAspectRatioOptions(['1:1', '16:9', null]),
        FileUpload::make('banner')
            ->label('Banner')
            ->uploadUrl('/oriel-profile/banner')
            ->automaticallyOpenImageEditorForAspectRatio()
            ->imageAspectRatio('16:9')
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth(1280)
            ->orientImagesFromExif(false)
            ->editableSvgs(false),
    ]);
}

/**
 * The unnamespaced half of the nested-tables fixture: an ordinary table that never calls
 * queryStringIdentifier(). Records-based, because a fixture pins the wire and must serialize
 * without a request; the request-reading half of namespacing is unit-tested in TableIdentityTest.
 */
function parentProjectsTable(): Table
{
    return Table::make('projects')
        ->columns([
            TextColumn::make('name')->sortable(),
            TextColumn::make('status'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'status' => 'Active'],
            ['_key' => '2', 'name' => 'Zephyr', 'status' => 'Paused'],
        ]);
}

/** The namespaced half: the same shape, plus the identity that separates it. */
function nestedTasksTable(): Table
{
    return Table::make('tasks')
        ->queryStringIdentifier('tasks')
        ->columns([
            TextColumn::make('title')->sortable(),
            TextColumn::make('due_date')->label('Due'),
        ])
        ->records([
            ['_key' => '10', 'title' => 'Draft the brief', 'due_date' => '2026-08-01'],
            ['_key' => '11', 'title' => 'Review the brief', 'due_date' => '2026-08-05'],
        ]);
}

/**
 * The colour swatch column. `hex` carries a per-record alt() and copyable(), `accent`
 * neither, so the fixture pins the named and default-named swatch plus the clipboard chrome
 * gate.
 *
 * The accent values are chosen: #ffffff is invisible on a light table and #0a0a0a in dark
 * unless the renderer draws its ring.
 */
function paletteTable(): Table
{
    return Table::make('palette')
        ->columns([
            TextColumn::make('name')->label('Name'),
            ColorColumn::make('hex')
                ->label('Swatch')
                ->alt(fn (mixed $state, array $record): string => $record['name'].', '.$state)
                ->copyable()
                ->copyMessage('Copied the hex'),
            ColorColumn::make('accent')->label('Accent'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Slate', 'hex' => '#0f172a', 'accent' => '#ffffff'],
            ['_key' => '2', 'name' => 'Amber', 'hex' => '#f59e0b', 'accent' => '#0a0a0a'],
        ]);
}

/**
 * The application-owned column. `done` carries static props, `stock` a per-record closure beside a
 * tooltip, so the fixture pins both prop sources and the cell shape the renderer hands the
 * registered component.
 */
function parityCustomColumnTable(): Table
{
    return Table::make('orders')
        ->columns([
            TextColumn::make('name')->label('Name'),
            CustomColumn::make('done')
                ->label('Done')
                ->component('acme:progress-bar')
                ->props(['max' => 100]),
            CustomColumn::make('stock')
                ->label('Stock')
                ->component('acme:level-dots')
                ->props(fn (mixed $state, array $record): array => ['label' => $record['name'].' stock', 'of' => 5])
                ->tooltip(fn (mixed $state): string => $state.' of 5'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Slate', 'done' => 40, 'stock' => 2],
            ['_key' => '2', 'name' => 'Amber', 'done' => 100, 'stock' => 5],
        ]);
}

/**
 * The footer summary region. A records() table is request-blind and single-page, so one summary
 * row is emitted, the total; the rows are unfiltered, so the footer is too.
 *
 * The three columns cover the whole cell vocabulary. `name` carries no summarizer because it is
 * first and its footer cell renders the heading. `budget` carries one unlabelled summarizer, so
 * its cell is a bare scalar. `score` carries two labelled ones, so its cell is the stacked {label,
 * value} list.
 */
function summarizedProjectsTable(): Table
{
    return Table::make('summarized-projects')
        ->columns([
            TextColumn::make('name')->label('Project'),
            TextColumn::make('budget')->label('Budget')->alignEnd()->summarize(Sum::make()->money('USD')),
            TextColumn::make('score')->label('Score')->summarize([
                Average::make()->label('Avg'),
                Range::make()->label('Range'),
            ]),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => '12000', 'score' => 10],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => '8400', 'score' => 20],
            ['_key' => '3', 'name' => 'Cassini', 'budget' => '3600', 'score' => 30],
        ]);
}

/**
 * Columns-layout mode. One fixture carries the whole container contract because the contract
 * is the composition: a Split that reflows at a breakpoint, a Stack inside it with its own
 * rhythm and alignment, a sibling Stack opting out of grow() so the timestamp block keeps its
 * width, a Grid, and a collapsible Panel.
 *
 * It also pins interplays a flat fixture cannot show: a dot-path key resolving inside a
 * container, a structured cell inside a container, and a recordUrl whose anchor must descend
 * past the image to the first eligible text child.
 */
function layoutColumnsInboxTable(): Table
{
    return Table::make('layout-inbox')
        // The closure form, which resolves per row. A static recordUrl('/inbox/{key}') would emit
        // the literal placeholder, because unlike Column::url() the row url is never substituted
        // client side.
        ->recordUrl(static fn (array $record): string => '/inbox/'.$record['_key'])
        ->columns([
            Split::make([
                ImageColumn::make('avatar')->circular()->alt('Sender avatar')->grow(false),
                LayoutStack::make([
                    TextColumn::make('data.title')->label('Notification'),
                    TextColumn::make('data.body')->label('Detail')->limit(60),
                ])->space(1),
                LayoutStack::make([
                    TextColumn::make('status')->label('Status')->badge()->color('warning'),
                    TextColumn::make('received')->label('Received'),
                ])->alignEnd()->space(2)->grow(false),
            ])->from('md'),
            Panel::make([
                LayoutGrid::make(['default' => 1, 'md' => 2])->schema([
                    TextColumn::make('channel')->label('Channel'),
                    TextColumn::make('reference')->label('Reference'),
                ]),
            ])->collapsed(),
        ])
        ->records([
            [
                '_key' => '1',
                'avatar' => 'https://example.test/avatar-1.png',
                'data' => ['title' => 'Nightly backup finished', 'body' => 'Every volume completed without error.'],
                'status' => 'success',
                'received' => '2 hours ago',
                'channel' => 'database',
                'reference' => 'BKP-1042',
            ],
            [
                '_key' => '2',
                'avatar' => 'https://example.test/avatar-2.png',
                'data' => ['title' => 'Deployment failed', 'body' => 'The release was rolled back automatically.'],
                'status' => 'danger',
                'received' => 'Yesterday',
                'channel' => 'database',
                'reference' => 'DPL-0097',
            ],
        ]);
}

/**
 * The responsive headed table: a compact code that only a phone needs, a name that is always
 * there, and three columns that arrive at sm, md and lg. A column that leaves and one that
 * arrives ride the same two keys, and the table says once that it stacks.
 */
function responsiveMembersTable(): Table
{
    return Table::make('responsive-members')
        ->stackedOnMobile()
        ->recordUrl(static fn (array $record): string => '/members/'.$record['_key'])
        ->columns([
            TextColumn::make('code')->label('Code')->hiddenFrom('md'),
            TextColumn::make('name')->label('Member')->searchable()->sortable(),
            TextColumn::make('plan')->label('Plan')->badge()->visibleFrom('sm'),
            TextColumn::make('joined')->label('Joined')->visibleFrom('md')->hiddenFrom('2xl'),
            TextColumn::make('seats')->label('Seats')->visibleFrom('lg')->summarize(Sum::make()),
        ])
        ->records([
            ['_key' => '1', 'code' => 'AL-01', 'name' => 'Ada Lovelace', 'plan' => 'Pro', 'joined' => '2026-03-02', 'seats' => 4],
            ['_key' => '2', 'code' => 'GH-02', 'name' => 'Grace Hopper', 'plan' => 'Free', 'joined' => '2026-04-19', 'seats' => 1],
        ]);
}

function columnGroupsOrdersTable(): Table
{
    return Table::make('grouped-orders')
        ->columns([
            TextColumn::make('customer')->label('Customer')->searchable(),
            ColumnGroup::make('Amounts', [
                TextColumn::make('net')->label('Net')->sortable()->alignEnd()->summarize(Sum::make()),
                TextColumn::make('tax')->label('Tax')->alignEnd(),
            ])->alignCenter()->extraHeaderAttributes(['data-group' => 'amounts']),
            ColumnGroup::make('Delivery', [
                TextColumn::make('city')->label('City'),
                TextColumn::make('country')->label('Country')->visibleFrom('md'),
            ])->wrapHeader()->visibleFrom('sm'),
        ])
        ->records([
            ['_key' => '1', 'customer' => 'Ada Lovelace', 'net' => 120, 'tax' => 24, 'city' => 'London', 'country' => 'UK'],
            ['_key' => '2', 'customer' => 'Grace Hopper', 'net' => 80, 'tax' => 16, 'city' => 'Arlington', 'country' => 'US'],
        ]);
}

/**
 * A column's own raw bags: the heading cell and the body cell take separate attributes, one column
 * carrying both and a sibling carrying none, so a fixture shows the bags do not leak.
 */
function columnBagsTable(): Table
{
    return Table::make('column-bags')
        ->columns([
            TextColumn::make('name')
                ->label('Name')
                ->extraHeaderAttributes(['data-testid' => 'name-heading'])
                ->extraCellAttributes(['data-testid' => 'name-cell'])
                ->extraCellAttributes(['data-analytics-id' => 'people.name'], merge: true),
            TextColumn::make('plan')->label('Plan'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'plan' => 'Pro'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'plan' => 'Free'],
        ]);
}

/**
 * The image bag on a column and on an entry: one bag on the <img> itself, beside the cell bag and
 * the entry wrapper bag, so a fixture shows the three are separate and carried together.
 */
function imageBagsTable(): Table
{
    return Table::make('image-bags')
        ->columns([
            TextColumn::make('name')->label('Member'),
            ImageColumn::make('avatar')
                ->label('Avatar')
                ->circular()
                ->size(24)
                ->extraImgAttributes(['data-testid' => 'avatar-img', 'loading' => 'lazy'])
                ->extraCellAttributes(['data-testid' => 'avatar-cell']),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'avatar' => '/a/ada.png'],
        ]);
}

function imageBagsInfolist(): Component
{
    return Infolist::make()
        ->record(['avatar' => '/a/ada.png'])
        ->schema([
            ImageEntry::make('avatar')
                ->circular()
                ->extraImgAttributes(['data-testid' => 'avatar-img', 'loading' => 'lazy'])
                ->extraEntryWrapperAttributes(['data-testid' => 'avatar-wrapper']),
        ]);
}

/**
 * The records as a grid of cards: the grid map, and a container the screen takes off, which
 * carries the same two keys a column does.
 */
function responsiveCardsTable(): Table
{
    return Table::make('responsive-cards')
        ->contentGrid(['md' => 2, 'xl' => 3])
        ->columns([
            Split::make([
                TextColumn::make('name')->label('Project')->weight('bold'),
                LayoutStack::make([TextColumn::make('owner')->label('Owner')])->visibleFrom('lg')->grow(false),
            ])->from('md'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'owner' => 'Ada Lovelace'],
            ['_key' => '2', 'name' => 'Gemini', 'owner' => 'Grace Hopper'],
        ]);
}

/**
 * A filter carrying real schema. The from/to range is built from the ordinary layout vocabulary,
 * the decision the fixture pins: a filter form is a form, not a parallel mini-vocabulary.
 */
function parityFilterSchemaTable(): Table
{
    return Table::make('schema-filtered')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('registered')->label('Registered'),
        ])
        ->filters([
            Filter::make('registered')
                ->label('Registered between')
                ->schema([
                    Grid::make()->columns(2)->schema([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('to')->label('To'),
                    ]),
                ]),
            TernaryFilter::make('verified')->attribute('email_verified_at')->nullable(),
        ])
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'registered' => 'Jan 10, 2026'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'registered' => 'Mar 20, 2026'],
        ]));
}

/**
 * The three placement controls on one table. `before-content` is the layout that makes a width
 * mean something, so it carries all three.
 */
function parityPlacedFiltersTable(): Table
{
    return Table::make('placed-filters')
        ->columns([TextColumn::make('name')->label('Name')])
        ->filtersLayout(FiltersLayout::BeforeContent)
        ->filtersFormColumns(['default' => 2, 'lg' => 3])
        ->filtersFormWidth(Width::TwoExtraLarge)
        ->filters([
            SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
        ])
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace'],
        ]));
}

/**
 * The per-column search flags, three readings: global only, individual and global, and individual
 * only, which must not conjure a global search input.
 */
function parityColumnSearchTable(): Table
{
    return Table::make('column-searched')
        ->columns([
            TextColumn::make('name')->label('Name')->searchable(),
            TextColumn::make('email')->label('Email')->searchable(isIndividual: true),
            TextColumn::make('reference')->label('Reference')->searchable(isIndividual: true, isGlobal: false),
        ])
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'reference' => 'REF-1'],
        ]));
}

/**
 * The filter shapes a deterministic records() fixture can express: a base filter with toggle(),
 * a ternary on a nullable column, and a multiple select with a default. A relationship filter
 * resolves its options from a live model, so unit tests and the playground cover it. The records
 * path never consults the request, so the base filter's query closure is never evaluated here.
 */
function filteredMembersTable(): Table
{
    return Table::make('filtered-members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
        ])
        ->filters([
            Filter::make('recent')
                ->label('Recent signups')
                ->toggle(),
            TernaryFilter::make('verified')->attribute('email_verified_at')->nullable(),
            SelectFilter::make('role')
                ->options(['owner' => 'Owner', 'admin' => 'Admin', 'member' => 'Member'])
                ->multiple()
                ->default(['admin']),
        ])
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
        ]));
}

// A searchable() filter renders the popover combobox over its declared options, and an optionsUrl
// filter has no complete whitelist by design (its declared options are empty). Both gate the
// filter combobox chrome into the table's translations bag.
function searchableFilterMembersTable(): Table
{
    return Table::make('searchable-filter-members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
        ])
        ->filters([
            SelectFilter::make('role')
                ->options(['owner' => 'Owner', 'admin' => 'Admin', 'member' => 'Member'])
                ->searchable(),
            SelectFilter::make('team')
                ->searchable()
                ->optionsUrl('/teams/options'),
        ])
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
        ]));
}

/**
 * Shared by the node and page table fixtures: a records-based members table that needs no
 * request, so it serializes deterministically.
 */
function membersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->sortable(),
            TextColumn::make('email')->label('Email'),
            TextColumn::make('role')->label('Role'),
        ])
        ->defaultSort('name')
        ->emptyStateHeading('No members yet')
        ->emptyStateDescription('Members you add will appear here.')
        // A closure, not an array: this fixture shows the controls a records() array does not send, the Rows per page select and the sortable header (ADR-0011 amendment, round 27).
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member'],
        ]));
}

/**
 * The saved views surface. A records() table, so the fixture stays deterministic with no HTTP
 * context, which also means it shows the picker's shape rather than an applied view: `items`, the
 * two endpoints, and the column payload on the one view that opts in.
 *
 * The stored parameters are absent from the wire: a view is applied as `?view=<key>` and expanded
 * on the server.
 */
function savedViewsMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('role')->label('Role')->sortable()->toggleable(),
            TextColumn::make('team')->label('Team')->toggleable(),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Admin', 'team' => 'Core'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Member', 'team' => 'Core'],
        ])
        ->savedViews([
            SavedView::make('admins-first', 'Admins first')
                ->parameters(['sort' => '-role']),
            SavedView::make('core-only', 'Core team only')
                ->shared()
                ->parameters(['search' => 'Core']),
            SavedView::make('my-default', 'My workspace')
                ->default()
                ->parameters(['sort' => 'name'])
                ->columns(['name', 'role', 'team'], ['team']),
        ])
        ->saveViewUsing('/saved-views')
        ->deleteViewUsing('/saved-views/{key}')
        ->authorizeSavedViewsUsing(fn (): bool => true);
}

/**
 * The interactive counterpart of membersTable(): the same records with the search, filter and
 * row-action surface layered on, fed through parityPage() because a records() array sends no
 * search or filter control.
 */
function interactiveMembersTable(): Table
{
    // Column display breadth: role is a badge with a per-record colour map, subscribed a boolean
    // IconColumn, avatar an ImageColumn with per-record alt, and email carries a limit(). The name
    // and email cells stay scalar (limit is column-wide), so only the decorated and non-text
    // columns emit structured cells. reorderableColumns() opts the whole table in and avatar is
    // fixed(), so avatar pins to the start edge and every other column joins the reorderable run.
    $avatar = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    return Table::make('members')
        ->reorderableColumns()
        ->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('email')->label('Email')->searchable()->limit(30),
            TextColumn::make('role')->label('Role')
                ->badge()
                ->color(fn (mixed $state): string => match ($state) {
                    'Owner' => 'success',
                    'Admin' => 'warning',
                    default => 'gray',
                })
                ->toggleable(),
            IconColumn::make('subscribed')->label('Subscribed')->toggleable(isToggledHiddenByDefault: true),
            ImageColumn::make('avatar')->label('Avatar')->circular()->fixed()
                ->alt(fn (array $record): mixed => $record['name']),
        ])
        ->filters([
            SelectFilter::make('role')->options(['owner' => 'Owner', 'admin' => 'Admin', 'member' => 'Member']),
        ])
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            Action::make('Deactivate')
                ->action('/members/{key}/deactivate')
                ->color('danger')
                ->requiresConfirmation(),
        ])
        ->defaultSort('name')
        ->emptyStateHeading('No members yet')
        ->emptyStateDescription('Members you add will appear here.')
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner', 'subscribed' => true, 'avatar' => $avatar],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin', 'subscribed' => true, 'avatar' => $avatar],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member', 'subscribed' => false, 'avatar' => $avatar],
        ]));
}

/**
 * The grouped counterpart of interactiveMembersTable(): an inline View action beside an action
 * group holding a plain action and a "Danger zone" section, proving recordActions mixes actions
 * and groups and that the {key} placeholder is substituted through a group.
 */
function groupedActionsMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('email')->label('Email')->searchable(),
            TextColumn::make('role')->label('Role'),
        ])
        ->filters([
            SelectFilter::make('role')->options(['owner' => 'Owner', 'admin' => 'Admin', 'member' => 'Member']),
        ])
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            ActionGroup::make([
                Action::make('Send reminder')->action('/members/{key}/remind'),
                ActionGroup::make([
                    Action::make('Deactivate')
                        ->action('/members/{key}/deactivate')
                        ->color('danger')
                        ->requiresConfirmation(),
                ])->label('Danger zone'),
            ]),
        ])
        ->defaultSort('name')
        ->emptyStateHeading('No members yet')
        ->emptyStateDescription('Members you add will appear here.')
        ->records(parityPage([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member'],
        ]));
}

/**
 * A closure-built tree reproduces a byte-frozen fixture exactly, as a static tree does.
 * recordUrl() is a Closure reading the row's array to build a per-row url, formatStateUsing()
 * uppercases the role at serialization, and openRecordUrlInNewTab() is a table-level Closure with
 * no $record. Only the values these closures resolved to reach the wire, plus the reserved `_url`
 * row key beside `_key`.
 */
function recordUrlMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role')
                ->formatStateUsing(static fn (string $state): string => strtoupper($state)),
        ])
        ->recordUrl(static fn (array $record): string => '/members/'.$record['_key'])
        ->openRecordUrlInNewTab(static fn (): bool => true)
        ->emptyStateHeading('No members yet')
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
        ]);
}

/**
 * The table chrome. `striped()` is a table-level flag resolved once with no record, so it rides
 * `props`; what it pins is the canonical minimisation, since the renderer owns which rows the
 * stripe lands on. `extremePaginationLinks()` rides the pagination block, pinned on a records()
 * table on purpose: a static source is always one page, so the flag is present while its controls
 * can never draw, the one-pagination-shape-across-sources property as a fixture.
 */
function rowChromeMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
        ])
        ->striped()
        ->extremePaginationLinks()
        ->emptyStateHeading('No members yet')
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'role' => 'Member'],
        ]);
}

/**
 * The modal chrome, every member at its non-default at once, the only arrangement that pins all
 * seven: each is omitted at its default, so a fixture setting any to the shipped behaviour would
 * pin an absence indistinguishable from never calling the setter.
 */
function chromeTailAction(): Action
{
    return Action::make('Edit project')
        ->action('/projects/1')
        ->modalHeading('Edit the project')
        ->stickyModalHeader()
        ->stickyModalFooter()
        ->modalCloseButton(false)
        ->modalAutofocus(false)
        ->modalClickThrough()
        ->modalSubmitAction(false)
        ->modalCancelAction(false)
        ->cancelParentActionsOnClose()
        ->schema([TextInput::make('name')->label('Name')]);
}

/**
 * The action chrome. The group carries the geometry and the trigger's tooltip; its children carry
 * the trigger chrome, including the preset whose whole content is a localized label and a key.
 */
function chromedActionGroup(): ActionGroup
{
    return ActionGroup::make([
        Action::make('Save')
            ->action('/projects/1')
            ->keyBindings('mod+s')
            ->outlined()
            ->badge(3)
            ->badgeColor('danger'),
        ReplicateAction::make()->action('/projects/1/replicate'),
    ])
        ->tooltip('More actions')
        ->dropdownPlacement('top-start')
        ->dropdownWidth(Width::Small)
        ->dropdownMaxHeight('20rem')
        ->dropdownOffset(12);
}

/**
 * buttonGroup(): the actions drawn inline as one segmented run, named by the group's label,
 * with a labelled nested group as its own menu trigger inside the run.
 */
function buttonGroupActionGroup(): ActionGroup
{
    return ActionGroup::make([
        Action::make('Edit')->url('/posts/1/edit'),
        Action::make('Duplicate')->action('/posts/1/duplicate'),
        ActionGroup::make([
            Action::make('Archive')->action('/posts/1/archive'),
        ])->label('More'),
    ])
        ->label('Post actions')
        ->buttonGroup();
}

/**
 * The table-level chrome: the search box's own placeholder and timing, and an empty state with an
 * icon and an action. The placeholder carries no key of its own: it replaces the localized
 * `search` string inside the translations bag, which the fixture shows and a prop-shaped port
 * would not.
 */
function searchChromeMembersTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')->searchable()])
        ->searchPlaceholder('Find a member')
        ->searchDebounce(750)
        ->searchOnBlur()
        ->emptyStateHeading('No members yet')
        ->emptyStateIcon('inbox')
        ->emptyStateActions([Action::make('Invite a member')->url('/members/invite')])
        ->records(parityPage([]));
}

/**
 * The per-column chrome, all five members on one table: a verbatim CSS width, the heading's own
 * wrap and tooltip, the click opt-out, and the cross axis. The click opt-out rides a column that
 * also declares a url: v5 keeps the url and renders it unclickable rather than refusing the pair,
 * and the eligible-column answer moves with it.
 */
function columnChromeMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')
                ->label('Name')
                ->width('12rem')
                ->headerTooltip('The member\'s display name'),
            TextColumn::make('role')
                ->label('Role')
                ->wrapHeader()
                ->verticallyAlignStart(),
            TextColumn::make('profile')
                ->label('Profile')
                ->url('/members/{key}')
                ->disabledClick(),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner', 'profile' => 'ada'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Admin', 'profile' => 'grace'],
        ]);
}

/** The column that names its row, kept in view while the rest scroll sideways. */
function rowHeaderMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->rowHeader()->sticky(),
            TextColumn::make('role')->label('Role'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Admin'],
        ]);
}

/**
 * `paginated(false)` with selection beside it, the interplay where a wrong answer surfaces: a
 * selectable table with no pagination block cannot read its matching total off that block.
 *
 * The feature is a set of absences, which earns it a fixture: no `pagination` block and none of
 * the six strings describing a bar. The selection strings stay, because selection is still on.
 */
function unpaginatedMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
        ])
        ->selectable()
        ->paginated(false)
        ->emptyStateHeading('No members yet')
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'role' => 'Member'],
        ]);
}

/**
 * The record-reordering fixture: the two calls that make a table reorderable, and nothing else.
 * `reorderable()` names the sequence column and `reorderUsing()` the app-owned endpoint, and only
 * the endpoint reaches the wire.
 *
 * A records() source, legal by design: the boundary validates an array claim as it validates a
 * query one, and only applyReorder() refuses an array source, since only the write needs a column.
 */
function reorderableChaptersTable(): Table
{
    return Table::make('chapters')
        ->reorderable('position')
        ->reorderUsing('/chapters/reorder', 'patch')
        ->columns([
            TextColumn::make('title')->label('Title'),
            TextColumn::make('words')->label('Words'),
        ])
        ->records([
            ['_key' => '1', 'title' => 'The wire', 'words' => '1,204'],
            ['_key' => '2', 'title' => 'The renderer', 'words' => '980'],
            ['_key' => '3', 'title' => 'The boundary', 'words' => '1,517'],
        ]);
}

/**
 * `maxSelectableRecords()`: the cap and the string explaining it, where this member exceeds v5.
 * Both keys are conditional on the cap, so a fixture pins that they arrive together: a cap with no
 * message would be v5's unexplained disabled control, and a message with no cap a string nothing
 * can interpolate.
 */
function cappedSelectionMembersTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->selectable()
        ->maxSelectableRecords(2)
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace'],
            ['_key' => '2', 'name' => 'Grace Hopper'],
            ['_key' => '3', 'name' => 'Katherine Johnson'],
        ]);
}

/**
 * The alignment setter, which v5 exposes apart from the position. Its own fixture, because the
 * default is derived from the position: a table moving its actions to the leading edge already
 * gets `start` and emits no key. This one keeps v5's trailing position and asks for `center`,
 * which no default produces.
 */
function actionsAlignmentMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('hours')->label('Hours'),
        ])
        ->recordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->recordActionsAlignment(Alignment::Center)
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'hours' => 12],
            ['_key' => '2', 'name' => 'Grace Hopper', 'hours' => 9],
        ]);
}

/**
 * `RecordActionsPosition` at `before-cells`, the case that moves the most: the actions cell
 * becomes the row's first cell, ahead of the selection checkbox.
 *
 * Selection and a summarized column ride along, because the position is answered in the header,
 * body and footer rows, and the footer is where a leading and a trailing spacer sit on opposite
 * edges; a fixture with only a body row would leave two of the three edges unpinned.
 */
function actionsPositionMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('hours')->label('Hours')->summarize(Sum::make()),
        ])
        ->recordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->recordActionsPosition(RecordActionsPosition::BeforeCells)
        ->selectable()
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'hours' => 12],
            ['_key' => '2', 'name' => 'Grace Hopper', 'hours' => 9],
        ]);
}

/**
 * `reorderRecordsTriggerAction()`: the toggle's own chrome, per state. Its own fixture, because
 * the two icon keys are emitted only when an author changed one, so folding it into
 * `table-reorder.json` would teach the opposite of what the wire does. It pins the split: a
 * replaced label lands in the `translations` block, and a replaced icon rides the reorder block.
 */
function reorderTriggerChaptersTable(): Table
{
    return Table::make('chapters')
        ->reorderable('position')
        ->reorderUsing('/chapters/reorder', 'patch')
        ->reorderRecordsTriggerAction(fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $isReordering
            ? $trigger->label('Save the running order')->icon('circle-check')
            : $trigger->label('Rearrange chapters')->icon('chevrons-up-down'))
        ->columns([
            TextColumn::make('title')->label('Title'),
            TextColumn::make('words')->label('Words'),
        ])
        ->records([
            ['_key' => '1', 'title' => 'The wire', 'words' => '1,204'],
            ['_key' => '2', 'title' => 'The renderer', 'words' => '980'],
        ]);
}

/**
 * The editable-columns fixture: all three editable types plus two negative cases that pin the
 * security posture on the wire. `locked` is editable but disabled, and `archived` is a
 * ToggleColumn never given an endpoint, so it emits no `editable` block and renders read-only. An
 * editable type is not, by itself, writable.
 */
function editableTasksTable(): Table
{
    return Table::make('tasks')
        ->columns([
            TextColumn::make('title')->label('Title'),
            ToggleColumn::make('done')->label('Done')->updateStateUsing('/tasks/cell'),
            SelectColumn::make('status')
                ->label('Status')
                ->updateStateUsing('/tasks/cell')
                ->options(['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'])
                ->placeholder('No status')
                ->selectablePlaceholder(false),
            TextInputColumn::make('estimate')
                ->label('Estimate')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->type('number')
                ->placeholder('Hours'),
            ToggleColumn::make('locked')->label('Locked')->updateStateUsing('/tasks/cell')->disabled(),
            ToggleColumn::make('archived')->label('Archived'),
        ])
        ->records([
            ['_key' => '1', 'title' => 'Ship the wire', 'done' => true, 'status' => 'doing', 'estimate' => '3', 'locked' => false, 'archived' => false],
            ['_key' => '2', 'title' => 'Write the guide', 'done' => false, 'status' => 'todo', 'estimate' => null, 'locked' => true, 'archived' => true],
        ]);
}

/**
 * Per-row options, in three deliberately different columns.
 *
 * `status` is per-row and eager: the transitions allowed from the row's current value, so row 1
 * may become active and row 2 done and neither the other. Its list rides each cell and the column
 * carries only `optionsPerRecord`.
 *
 * `owner_id` is per-row and lazy: the column carries `optionsUrl` with `{key}`, and each cell
 * carries only the pair for its value, resolved through `getOptionLabelUsing()` so one label costs
 * one lookup.
 *
 * `escalation` pins the state a table-wide list cannot reach: row 2 offers nothing, legal per-row,
 * and what the two chrome strings name. `title` stays a plain TextColumn, carrying the row
 * identity that names every editable control.
 */
function perRecordOptionsTasksTable(): Table
{
    $owners = [1 => 'Ada Lovelace', 2 => 'Grace Hopper'];

    return Table::make('tasks')
        ->columns([
            TextColumn::make('title')->label('Title'),
            SelectColumn::make('status')
                ->label('Status')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(fn (mixed $record): array => match ($record['status']) {
                    'todo' => ['todo' => 'To do', 'doing' => 'Doing'],
                    'doing' => ['doing' => 'Doing', 'done' => 'Done'],
                    default => ['done' => 'Done'],
                }),
            SelectColumn::make('owner_id')
                ->label('Owner')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(fn (mixed $record): array => array_map(
                    static fn (int $id): array => ['value' => $id, 'label' => $owners[$id]],
                    array_values(array_filter(array_keys($owners), static fn (int $id): bool => $id !== $record['reviewer_id'])),
                ))
                ->optionsUrl('/tasks/{key}/owner-options')
                ->getOptionLabelUsing(fn (mixed $state): ?string => $owners[$state] ?? null)
                ->placeholder('Unassigned')
                // Past v5: the cell can mint a new option. The fields ride the createOption object
                // because a Column has no slots, and the url may carry {key} like every column
                // url, so a create can be scoped to its row.
                ->createOptionForm([
                    TextInput::make('name')->label('Name')->required(),
                ])
                ->createOptionUrl('/tasks/{key}/owners'),
            SelectColumn::make('escalation')
                ->label('Escalate to')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(fn (mixed $record): array => $record['locked'] ? [] : ['ops' => 'Operations']),
        ])
        ->records([
            ['_key' => '1', 'title' => 'Ship the wire', 'status' => 'todo', 'owner_id' => 1, 'reviewer_id' => 2, 'locked' => false, 'escalation' => null],
            ['_key' => '2', 'title' => 'Write the guide', 'status' => 'doing', 'owner_id' => null, 'reviewer_id' => 1, 'locked' => true, 'escalation' => null],
        ]);
}

/**
 * The searchable editable select (v5's `searchableOptions()`). Both halves of the
 * member ride one table so the fixture pins the difference between them: a
 * table-wide list the combobox filters in the client, and a lazy per-row list
 * whose term goes to the route and comes back narrowed by `Table::editOptions()`.
 *
 * The debounce is deliberately the NON-default on one column and absent on the
 * other, because a default that travelled would be the canonical-minimisation
 * bug this fixture exists to catch.
 */
function searchableOptionsTasksTable(): Table
{
    $owners = [1 => 'Ada Lovelace', 2 => 'Grace Hopper'];

    return Table::make('tasks')
        ->columns([
            TextColumn::make('title')->label('Title'),
            SelectColumn::make('status')
                ->label('Status')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->searchableOptions()
                ->options(['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done']),
            SelectColumn::make('owner_id')
                ->label('Owner')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->searchableOptions()
                ->optionsSearchDebounce(250)
                ->options(fn (mixed $record): array => array_map(
                    static fn (int $id): array => ['value' => $id, 'label' => $owners[$id]],
                    array_keys($owners),
                ))
                ->optionsUrl('/tasks/{key}/owner-options')
                ->getOptionLabelUsing(fn (mixed $state): ?string => $owners[$state] ?? null)
                ->placeholder('Unassigned'),
        ])
        ->records([
            ['_key' => '1', 'title' => 'Ship the wire', 'status' => 'todo', 'owner_id' => 1],
            ['_key' => '2', 'title' => 'Write the guide', 'status' => 'doing', 'owner_id' => null],
        ]);
}

function selectTailTasksTable(): Table
{
    $owners = [1 => 'Ada Lovelace', 2 => 'Grace Hopper'];

    return Table::make('tasks')
        ->columns([
            TextColumn::make('title')->label('Title'),
            SelectColumn::make('status')
                ->label('Status')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'])
                ->disableOptionWhen(fn (string $value, mixed $record): bool => $value === 'done' && $record['blocked']),
            SelectColumn::make('priority')
                ->label('Priority')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(['low' => 'Low', 'high' => 'High'])
                ->native(),
            SelectColumn::make('owner_id')
                ->label('Owner')
                ->updateStateUsing('/tasks/{key}/cell', 'patch')
                ->options(fn (mixed $record): array => $owners)
                ->optionsUrl('/tasks/{key}/owner-options')
                ->getOptionLabelUsing(fn (mixed $state): ?string => $owners[$state] ?? null)
                ->searchableOptions()
                ->position('top')
                ->wrapOptionLabels(false)
                ->optionsLimit(20)
                ->optionsLoadingMessage('Fetching people…')
                ->noOptionsMessage('Nobody to pick')
                ->noOptionsSearchResultsMessage('Nobody matches')
                ->optionsSearchingMessage('Looking…'),
        ])
        ->records([
            ['_key' => '1', 'title' => 'Ship the wire', 'status' => 'todo', 'blocked' => true, 'priority' => 'high', 'owner_id' => 1],
            ['_key' => '2', 'title' => 'Write the guide', 'status' => 'done', 'blocked' => false, 'priority' => 'low', 'owner_id' => null],
        ]);
}

/**
 * The cell links and actions fixture. `title` carries a static cell url and so gives up the row
 * anchor; `summary` is the next eligible column, where the renderer moves the recordUrl link;
 * `owner` carries a per-record url, emitting only the `urlPerRecord` marker at column level and
 * the resolved url per cell (row 2 resolves null and omits it); `archive` turns its cell into the
 * trigger for a full confirmed Action.
 */
function cellLinksDocsTable(): Table
{
    return Table::make('docs')
        ->columns([
            TextColumn::make('title')->label('Title')->url('/docs/{key}', true),
            TextColumn::make('summary')->label('Summary'),
            TextColumn::make('owner')
                ->label('Owner')
                ->url(static fn (array $record): ?string => $record['_key'] === '1' ? '/people/1' : null),
            TextColumn::make('archive')->label('Archive')->action(
                Action::make('Archive this document')
                    ->action('/docs/{key}/archive')
                    ->color('danger')
                    ->requiresConfirmation(),
            ),
        ])
        ->recordUrl(static fn (array $record): string => '/docs/'.$record['_key'])
        ->records([
            ['_key' => '1', 'title' => 'Wire protocol', 'summary' => 'How a node serializes', 'owner' => 'Ada Lovelace', 'archive' => 'Archive'],
            ['_key' => '2', 'title' => 'Theming', 'summary' => 'Tokens and palettes', 'owner' => 'Grace Hopper', 'archive' => 'Archive'],
        ]);
}

/**
 * The selection fixture: a checkbox column that exists because the table asked for one, a plain
 * toolbar action carrying the selection envelope, an owner row that refuses selection, and a
 * declined cross-page offer.
 *
 * Records-based, so the rows, and the reserved `_selectable: false` on exactly one of them, are
 * deterministic. `selectable` reaches the wire because there is no bulk action to infer it from.
 */
function selectionMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('email')->label('Email'),
            TextColumn::make('role')->label('Role'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'member'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'owner'],
            ['_key' => '3', 'name' => 'Alan Turing', 'email' => 'alan@example.com', 'role' => 'member'],
        ])
        ->selectable()
        ->selectCurrentPageOnly()
        ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['role'] !== 'owner')
        ->toolbarActions([
            Action::make('Archive selected')
                ->action('/members/archive')
                ->accessSelectedRecords()
                ->deselectRecordsAfterCompletion(),
        ]);
}

/**
 * A static source, so the grouping is declared rather than selected and the descriptors describe
 * the array as handed over. The whole wire shape in one node: the selector's options, the active
 * group with both collapse flags, and the three descriptor shapes (plain, described, and the
 * blank-value group a null gets).
 */
function groupedMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
            TextColumn::make('team')->label('Team'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner', 'team' => 'Analytical'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner', 'team' => 'Analytical'],
            ['_key' => '3', 'name' => 'Alan Turing', 'role' => 'member', 'team' => 'Bletchley'],
            ['_key' => '4', 'name' => 'Katherine Johnson', 'role' => null, 'team' => 'Langley'],
        ])
        ->groups([
            Group::make('role')
                ->collapsible()
                // Returns null for the blank group, so the same fixture pins both
                // the described descriptor and the one that omits the key.
                ->getDescriptionFromRecordUsing(fn (array $record): ?string => $record['role'] === null
                    ? null
                    : "Everyone whose role is {$record['role']}"),
            Group::make('team'),
        ])
        ->defaultGroup('role')
        ->collapsedGroupsByDefault();
}

/**
 * A per-group summary row rides its group's descriptor as `summary`, the footer row's shape. The
 * static source is one page, so every group ends here and every descriptor carries one; the blank
 * group is summarized like any other.
 */
function groupSummariesMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('role')->label('Role'),
            TextColumn::make('hours')->label('Hours')->summarize([Sum::make(), Range::make()->label('Range')]),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner', 'hours' => 12],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner', 'hours' => 8],
            ['_key' => '3', 'name' => 'Alan Turing', 'role' => 'member', 'hours' => 5],
            ['_key' => '4', 'name' => 'Katherine Johnson', 'role' => null, 'hours' => 3],
        ])
        ->groups([Group::make('role')])
        ->defaultGroup('role');
}

/** One summary row per group and no record, pagination or sort. */
function groupsOnlyMembersTable(): Table
{
    return groupSummariesMembersTable()
        ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
        ->groupsOnly();
}

/** Selection by group: no page checkbox, and a group checkbox on each heading. */
function selectGroupsOnlyMembersTable(): Table
{
    return groupedMembersTable()
        ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
        ->selectGroupsOnly();
}

/**
 * The bulk actions counterpart: a toolbar mixing a plain "New member" modal-form action, always
 * visible, with a "Deactivate selected" bulk action that posts the selected keys and pulls the
 * selection chrome (the count template, clear, and the checkbox aria labels) into the
 * translations bag. Records-based, so it serializes deterministically.
 */
function bulkActionsMembersTable(): Table
{
    return Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name')->sortable(),
            TextColumn::make('email')->label('Email'),
            TextColumn::make('role')->label('Role'),
        ])
        ->toolbarActions([
            Action::make('New member')
                ->action('/members')
                ->modalHeading('New member')
                ->schema([
                    TextInput::make('name')->label('Name')->required(),
                    TextInput::make('email')->label('Email')->required(),
                    Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
                ]),
            BulkAction::make('Deactivate selected')
                ->action('/members/deactivate')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Deactivate selected members?')
                ->modalDescription('This deactivates the :count selected members and cannot be undone.')
                ->modalSubmitActionLabel('Deactivate')
                ->modalCancelActionLabel('Keep active'),
            BulkAction::make('Change role')
                ->action('/members/change-role')
                ->modalHeading('Change role')
                ->modalDescription('Change the role of the :count selected members.')
                ->modalSubmitActionLabel('Change role')
                ->schema([
                    Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
                ]),
        ])
        ->defaultSort('name')
        ->emptyStateHeading('No members yet')
        ->emptyStateDescription('Members you add will appear here.')
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member'],
        ]);
}

/**
 * The header region, with both action shapes it accepts (a plain Action and an ActionGroup) and
 * the non-default position, so the fixture carries every key the region can emit.
 */
function headerRegionMembersTable(): Table
{
    return Table::make('members')
        ->heading('Team members')
        ->description('Everyone with access to this workspace.')
        ->headerActions([
            Action::make('New member')->url('/members/create'),
            ActionGroup::make([
                Action::make('Import')->url('/members/import'),
                Action::make('Export')->url('/members/export'),
            ])->label('More'),
        ], HeaderActionsPosition::Bottom)
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('email')->label('Email'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com'],
        ]);
}

/**
 * The survivors of a submitted selection riding the table's own node. Key 9 was submitted and no
 * longer exists, so the prop carries two keys where three were posted.
 */
function reconciledSelectionMembersTable(): Table
{
    $table = Table::make('members')
        ->columns([
            TextColumn::make('name')->label('Name'),
        ])
        ->toolbarActions([
            BulkAction::make('Deactivate selected')->action('/members/deactivate'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace'],
            ['_key' => '2', 'name' => 'Grace Hopper'],
            ['_key' => '3', 'name' => 'Katherine Johnson'],
        ]);

    $table->reconcileSelection(Request::create('/members/deactivate', 'POST', [
        'mode' => 'explicit',
        'records' => ['1', '9', '3'],
    ]));

    return $table;
}

/** A repeatable rendered as table rows, one TableColumn per child entry, paired by position. */
function tableRepeatableInfolist(): Component
{
    return Infolist::make()
        ->record([
            'milestones' => [
                ['title' => 'Spec', 'owner' => 'Ada'],
                ['title' => 'Build', 'owner' => null],
            ],
        ])
        ->schema([
            RepeatableEntry::make('milestones')
                ->label('Milestones')
                ->table([
                    TableColumn::make('Milestone'),
                    TableColumn::make('Owner')->alignment(Alignment::End)->width('8rem'),
                ])
                ->schema([
                    TextEntry::make('title'),
                    TextEntry::make('owner')->placeholder('Unassigned'),
                ]),
        ]);
}

it('reproduces fixture exactly', function (string $relativePath, Closure $builder) {
    $expected = decodeJsonFile(fixturesPath($relativePath));
    $actual = json_decode(json_encode(builtOutput($builder()), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

    expect(canonicalJson($actual))->toBe(canonicalJson($expected));
})->with('fixture builders');

it('produces output that validates against the protocol schema', function (string $relativePath, Closure $builder) {
    $built = $builder();
    $data = json_decode(json_encode(builtOutput($built), JSON_THROW_ON_ERROR));
    $schemaRef = $built instanceof Envelope
        ? ORIEL_PROTOCOL_SCHEMA_ID
        : ORIEL_PROTOCOL_SCHEMA_ID.'#/$defs/node';

    $result = protocolValidator()->validate($data, $schemaRef);

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('fixture builders');

it('has a parity builder for every fixture', function () {
    $missing = array_diff(fixtureFiles(), array_keys(fixtureBuilders()));

    expect($missing)->toBeEmpty(
        'Fixtures without a parity builder: '.implode(', ', $missing),
    );
});

dataset('fixture builders', function (): array {
    $cases = [];

    foreach (fixtureBuilders() as $relativePath => $builder) {
        $cases[$relativePath] = [$relativePath, $builder];
    }

    return $cases;
});

/**
 * The four scalar entry types, their decorations and the placeholder path, inside the container
 * that provides the record.
 */
function scalarEntriesInfolist(): Component
{
    return Infolist::make()
        ->record([
            'name' => 'Ada Lovelace',
            'status' => 'Active',
            'notes' => null,
            'is_featured' => true,
            'avatar' => '/avatars/ada.png',
            'colour' => '#3b82f6',
        ])
        ->schema([
            TextEntry::make('name'),
            TextEntry::make('status')->badge()->color('success'),
            TextEntry::make('notes')->placeholder('No notes yet'),
            IconEntry::make('is_featured')->label('Featured'),
            ImageEntry::make('avatar')->circular()->size(24),
            ColorEntry::make('colour')->label('Colour'),
        ]);
}

/**
 * The two structured entries. The repeatable is expanded server side into one resolved group per
 * item, which keeps the no-leak property: no raw item state rides the wire.
 */
function structuredEntriesInfolist(): Component
{
    return Infolist::make()
        ->record([
            'meta' => ['Region' => 'EU', 'Tier' => 'Gold'],
            'milestones' => [
                ['title' => 'Spec', 'owner' => 'Ada'],
                ['title' => 'Build', 'owner' => 'Grace'],
            ],
        ])
        ->schema([
            KeyValueEntry::make('meta')->label('Meta')->keyLabel('Field')->valueLabel('Detail'),
            RepeatableEntry::make('milestones')->label('Milestones')->schema([
                TextEntry::make('title'),
                TextEntry::make('owner'),
            ]),
        ]);
}

/**
 * A table paging in a mode that skips the count, over a real query, the only source either mode
 * can page (a records() table refuses one). The table is created here because this suite otherwise
 * runs with no schema.
 *
 * @param  array<string, mixed>  $query
 */
function paginationModeTable(PaginationMode $mode, array $query = []): Table
{
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    FixtureProject::insert(array_map(
        static fn (string $name): array => ['name' => $name],
        ['Ada Lovelace', 'Grace Hopper', 'Hedy Lamarr', 'Katherine Johnson', 'Margaret Hamilton'],
    ));

    app()->instance('request', Request::create('/members', 'GET', $query));

    return Table::make('members')
        ->query(FixtureProject::query())
        ->columns([TextColumn::make('name')->label('Name')])
        ->paginationPageOptions([2, 5])
        ->defaultPaginationPageOption(2)
        ->paginationMode($mode);
}

/** A list whose address names a row's View modal, so the table answers that row. */
function mountedRecordActionTable(): Table
{
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    FixtureProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Gemini']]);

    app()->instance('request', Request::create('/projects', 'GET', ['tableAction' => 'view', 'tableActionRecord' => '2']));

    return Table::make('projects')
        ->query(FixtureProject::query())
        ->columns([TextColumn::make('name')->label('Name')])
        ->recordActions([Action::make('View')->key('view')->modalContent([Text::make('Project details')])]);
}

/**
 * A row action whose modal draws a table of tasks, whose own row action fetches its row. Over a
 * real query, since a records() table refuses a fetcher; no rows, so only the shape is pinned.
 */
function rowModalTableFixture(): Component
{
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    app()->instance('request', Request::create('/projects', 'GET'));

    return Action::make('Tasks')
        ->key('tasks')
        ->modalContent([
            Table::make('tasks')->queryStringIdentifier('tasks')->query(FixtureProject::query())->columns([TextColumn::make('name')->label('Name')])->recordActions([
                Action::make('Rename')
                    ->key('rename')
                    ->action('/tasks/{key}/rename')
                    ->schema([TextInput::make('name')->default(fn (?Model $record): mixed => $record?->getAttribute('name'))])
                    ->reactive('/projects/_oriel/reactive'),
            ]),
        ])
        ->placeholderScope(PlaceholderScope::Row);
}

/**
 * A picker over real projects, since its label and rows come from a query.
 */
function modalTableSelectFixture(bool $filled): Component
{
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    FixtureProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Gemini']]);

    app()->instance('request', Request::create('/tasks/1/edit', 'GET'));

    $picker = ModalTableSelect::make('project_id')
        ->label('Project')
        ->placeholder('No project')
        ->relationship('project', 'name')
        ->tableConfiguration(FixtureProjectsTable::class);

    if ($filled) {
        $picker->badge()->badgeColor('success');
    }

    $form = Form::make('/tasks/1')->schema([$picker])->model(FixtureTask::class);

    if ($filled) {
        $form->fill(['project_id' => 2]);
    } else {
        $picker->getTable()->withhold();
    }

    return $picker;
}

/** The projects the relationship fixtures pick from and describe, and the links they sync. */
function relatedProjectsFixture(): void
{
    Schema::dropIfExists('fixture_project_links');
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('fixture_project_links', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('related_id');
    });

    FixtureProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Gemini'], ['id' => 3, 'name' => 'Mercury']]);

    app()->instance('request', Request::create('/projects/1/edit', 'GET'));
}

function modalTableSelectMultipleFixture(): Component
{
    relatedProjectsFixture();

    $picker = ModalTableSelect::make('related')
        ->label('Related projects')
        ->multiple()
        ->maxItems(2)
        ->relationship(titleAttribute: 'name')
        ->tableConfiguration(FixtureProjectsTable::class);

    Form::make('/projects/1')->schema([$picker])->model(FixtureProject::class)->fill(['related' => [2, 3]]);

    return $picker;
}

function checkboxListRelationshipFixture(): Component
{
    relatedProjectsFixture();

    $list = CheckboxList::make('related')
        ->label('Related projects')
        ->relationship(titleAttribute: 'name')
        ->getOptionDescriptionFromRecordUsing(fn (FixtureProject $record): string => "Project #{$record->getKey()}")
        ->columns(2)
        ->gridDirection(GridDirection::Row);

    Form::make('/projects/1')->schema([$list])->model(FixtureProject::class)->fill(['related' => [2]]);

    return $list;
}

/**
 * The view page envelope as ViewRecord composes it: the header row (the heading beside the Edit
 * action, v5's header row) then the infolist, with an entry carrying a columnSpan inside a Grid,
 * pinning that an entry is an ordinary Component and needs no layout plumbing.
 */
function viewRecordPage(): Envelope
{
    return Envelope::make(
        Stack::make()->gap(6)->schema([
            Flex::make([
                Heading::make('View project')->level(1),
                Actions::make([Action::make('Edit')->url('/projects/1/edit')])->grow(false),
            ])->from('sm'),
            Infolist::make()
                ->record(['name' => 'Wire protocol v2', 'status' => 'Active'])
                ->schema([
                    Grid::make(2)->schema([
                        TextEntry::make('name'),
                        TextEntry::make('status')->badge()->color('success')->columnSpanFull(),
                    ]),
                ]),
        ])
    );
}

/**
 * The text-column tail, every static tuner the shared HasTextDisplay concern adds, in one table.
 *
 * `name` pins weight/size plus the clipboard chrome. `email` pins an icon beside text with its own
 * iconColor. `summary` pins words(), whose full value stays on the wire. `budget` pins money() at
 * its serialization locus (the wire carries only the formatted string). `created_at` pins since():
 * the cell is structured, carrying v5's Carbon wording and the ISO instant the renderer repaints
 * from. `due_date` pins the inverse, an absolute value under a relative tooltip.
 *
 * Time is frozen because since() is relative; Laravel's TestCase teardown clears it.
 */
function displayTunersTable(): Table
{
    Carbon::setTestNow('2026-07-31T12:00:00+00:00');

    return Table::make('display-tuners')
        ->columns([
            TextColumn::make('name')
                ->label('Name')
                ->weight('semibold')
                ->size('lg')
                ->copyable()
                ->copyMessage('Name copied'),
            TextColumn::make('email')
                ->label('Email')
                ->icon('mail')
                ->iconColor('gray')
                ->copyable(),
            TextColumn::make('summary')->label('Summary')->words(3),
            TextColumn::make('budget')->label('Budget')->money('USD')->alignEnd(),
            TextColumn::make('created_at')->label('Created')->since(),
            TextColumn::make('due_date')->label('Due')->date()->sinceTooltip(),
        ])
        ->records([
            [
                '_key' => '1',
                'name' => 'Atlas',
                'email' => 'atlas@example.com',
                'summary' => 'A long running platform migration effort',
                'budget' => 125000,
                'created_at' => '2026-07-31T09:30:00+00:00',
                'due_date' => '2026-09-15T00:00:00+00:00',
            ],
            [
                '_key' => '2',
                'name' => 'Borealis',
                'email' => 'borealis@example.com',
                'summary' => 'Short brief',
                'budget' => 4250.5,
                'created_at' => '2026-07-29T12:00:00+00:00',
                'due_date' => '2026-08-01T00:00:00+00:00',
            ],
        ]);
}

/**
 * The same tuners on an entry: every key comes from the same HasTextDisplay code the table fixture
 * exercises, so a fork would show as a diff in exactly one of the two files.
 */
function displayTunersInfolist(): Infolist
{
    Carbon::setTestNow('2026-07-31T12:00:00+00:00');

    return Infolist::make()
        ->record([
            'name' => 'Atlas',
            'email' => 'atlas@example.com',
            'summary' => 'A long running platform migration effort',
            'budget' => 125000,
            'created_at' => '2026-07-31T09:30:00+00:00',
        ])
        ->schema([
            TextEntry::make('name')->label('Name')->weight('semibold')->size('lg'),
            TextEntry::make('email')->label('Email')->icon('mail')->iconColor('gray')->copyable(),
            TextEntry::make('summary')->label('Summary')->words(3),
            TextEntry::make('budget')->label('Budget')->money('USD'),
            TextEntry::make('created_at')->label('Created')->since(),
        ]);
}

/**
 * The stacked image column. `avatars` pins the stacked vocabulary at its defaults made explicit on
 * the wire (overlap 2, ring 2), plus the server-side limit and the overflow count it computes.
 * `logo` stays a single unstacked image, the positive control that the stacked keys are absent
 * because the column is not stacked.
 */
function stackedAvatarsTable(): Table
{
    return Table::make('stacked-avatars')
        ->columns([
            TextColumn::make('name')->label('Team'),
            ImageColumn::make('avatars')
                ->label('Members')
                ->circular()
                ->size(24)
                ->stacked()
                ->limit(3)
                ->limitedRemainingText()
                ->alt(fn (mixed $state): string => 'Member '.basename((string) $state, '.png')),
            ImageColumn::make('logo')->label('Logo')->size(24),
        ])
        ->records([
            [
                '_key' => '1',
                'name' => 'Platform',
                'avatars' => ['/a/ana.png', '/a/ben.png', '/a/cleo.png', '/a/dev.png', '/a/eli.png'],
                'logo' => '/l/platform.png',
            ],
            [
                '_key' => '2',
                'name' => 'Design',
                'avatars' => ['/a/fay.png', '/a/gil.png'],
                'logo' => '/l/design.png',
            ],
        ]);
}

/**
 * The repeatable entry's item layout. `contained` is true by default, as in v5, so only the
 * explicit opt-out crosses the wire; `grid` is omitted at one column. This fixture pins the
 * two-column contained default and the entry below it the opt-out, so the suppression has its
 * positive control in the same file.
 */
function repeatableGridInfolist(): Infolist
{
    return Infolist::make()
        ->record([
            'checklist' => [
                ['step' => 'Draft', 'owner' => 'Ana'],
                ['step' => 'Review', 'owner' => 'Ben'],
                ['step' => 'Ship', 'owner' => 'Cleo'],
            ],
            'notes' => [
                ['body' => 'Kickoff moved to Monday'],
                ['body' => 'Budget approved'],
            ],
        ])
        ->schema([
            RepeatableEntry::make('checklist')
                ->label('Checklist')
                ->grid(2)
                ->schema([
                    TextEntry::make('step')->label('Step')->weight('medium'),
                    TextEntry::make('owner')->label('Owner'),
                ]),
            RepeatableEntry::make('notes')
                ->label('Notes')
                ->contained(false)
                ->schema([
                    TextEntry::make('body')->label('Note'),
                ]),
        ]);
}

/**
 * A request aware source over fixed rows: a records() array is request blind and draws no search
 * or filter control (ADR-0011 amendment 2026-12-02), so a fixture showing them is fed through a
 * records() closure that returns its one page.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function parityPage(array $rows): Closure
{
    return static fn (int|string|null $recordsPerPage): LengthAwarePaginator => new LengthAwarePaginator($rows, count($rows), is_int($recordsPerPage) ? $recordsPerPage : 10, 1);
}
