<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\ColorColumn;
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
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\EmptyState;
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
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Icon as IconPrime;
use Oriel\Oriel\Schema\Components\Image as ImagePrime;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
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
use Oriel\Oriel\Schema\Enums\HeaderActionsPosition;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;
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
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;
use Phiki\Grammar\Grammar;

/**
 * The concrete application field behind `nodes/custom-field.json`.
 *
 * It lives here rather than in `src/` because ADR-0079 D1 ships no one-off
 * holder for fields the way ADR-0077 ships `Custom` for display nodes: a field
 * type that appears once still needs a registered Vue component, which is the
 * expensive half, so the subclass is the only authoring surface and a fixture
 * needs a subclass to be written by.
 */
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
 * ADR-0080: the soft-delete cluster's whole wire footprint in one tree. The
 * three row presets and the trashed filter are ordinary nodes, so the only NEW
 * thing here is the fifth reserved row key: the live row hides the two
 * trash-only actions and the trashed row hides delete, which is the per-record
 * variation an action node cannot carry because it is serialized once.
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

/**
 * One builder per fixture, keyed by path relative to fixtures/.
 * The coverage guard below fails when a fixture has no entry here.
 *
 * @return array<string, Closure(): (Component|Envelope)>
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
        // ADR-0085's five landing points, pinned across three fixtures. The
        // action carries three of them at once (trigger, modal window, modal
        // overlay) because they are three separate bags on ONE component and a
        // fixture that carried one could not show that they do not merge.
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
        // ADR-0050 D3/D3a/D3b: both nesting readings in one tree, plus a second
        // submenu level, since depth is now unbounded. The submenu carries only
        // its label and the flattened block carries only the explicit false.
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
        // ADR-0040 M2: content, form, and content footer in one modal, in the
        // order v5's own action-modal blade renders them.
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
        // ADR-0040 M1 and M3: an extra footer action beside submit and cancel,
        // the two dismissal opt-outs, and the parent-stack close together.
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
        // ADR-0040 M1: the same modal contract rendered as an edge panel.
        'nodes/action-slide-over.json' => fn (): Component => Action::make('Edit settings')
            ->action('/settings')
            ->slideOver()
            ->modalHeading('Settings')
            ->schema([
                TextInput::make('name')->label('Display name'),
            ]),
        'nodes/badge.json' => fn (): Component => Badge::make('Rendered by @oriel/vue3'),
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
        // ADR-0049: the shared HasDateTuners half reused as-is, plus the two
        // time tuners that carry no equivalent on DatePicker.
        'nodes/date-time-picker.json' => fn (): Component => DateTimePicker::make('appointment')
            ->label('Appointment')
            ->placeholder('Select a date and time')
            ->native(false)
            ->minDate('2026-01-01')
            ->maxDate('2026-12-31')
            ->displayFormat('d/m/Y H:i')
            ->seconds(false)
            ->minutesStep(15)
            // ADR-0066: the separator is this field's free storage axis, so the
            // fixture carries the DIVERGENT choice. The derived format emits no
            // prop at all, which the bare-field tests cover instead.
            ->format('Y-m-d\TH:i'),
        // ADR-0049: the time-only leaf, carrying none of DatePicker's date
        // tuners (no native flag, no min/max date, no display format, no
        // caption layout).
        'nodes/time-picker.json' => fn (): Component => TimePicker::make('slot')
            ->label('Time slot')
            ->placeholder('Select a time')
            ->minutesStep(15)
            ->seconds(false)
            // ADR-0066: the one legal disagreement between the unit shown and the
            // unit stored — edit to the minute, store the :00 a TIME column wants.
            ->format('H:i:s'),
        // ADR-0049: format() sugar, non-default so the prop actually reaches
        // the wire (hex is the omitted default).
        'nodes/color-picker.json' => fn (): Component => ColorPicker::make('brand_color')
            ->label('Brand color')
            ->rgba()
            ->default('rgba(15, 23, 42, 0.9)'),
        // ADR-0049: no rendered control, so the node carries its name and the
        // value it exists to carry, which is the whole of a Hidden.
        'nodes/hidden.json' => fn (): Component => Hidden::make('token')->default('csrf-abc123'),
        'nodes/radio.json' => fn (): Component => Radio::make('plan')
            ->label('Plan')
            ->options(['free' => 'Free', 'pro' => 'Pro'])
            ->descriptions(['pro' => 'For power users'])
            ->inline()
            ->default('free'),
        // ADR-0091. The colours, icons and tooltips ride BESIDE the options as
        // parallel maps keyed by option value, which is v5's own shape and the
        // reason the shared normaliser is untouched.
        // ADR-0092. A fieldset over two selects, which is v5's own shape: the
        // builder adds no node type at all, so the wire here is two shipped
        // ones and the renderer never learns the word "morph".
        'nodes/morph-to-select.json' => fn (): Component => Form::make('/tasks')
            ->reactive('/tasks/_oriel/reactive')
            ->schema([
                // The enclosing reactive form is not decoration: the type
                // selector is live() and the key selector's options are a
                // closure over it, so this field only means anything inside
                // one. Serializing it outside a reactive form throws by name.
                MorphToSelect::make('assignable')
                    ->label('Assigned to')
                    ->types([
                        MorphToSelectType::make(FixtureProject::class)->label('Project'),
                        MorphToSelectType::make(FixtureTask::class)->label('Task'),
                    ]),
            ]),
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
        'nodes/checkbox-list.json' => fn (): Component => CheckboxList::make('interests')
            ->label('Interests')
            ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
            ->columns(2)
            ->default(['news']),
        'nodes/tags-input.json' => fn (): Component => TagsInput::make('skills')
            ->label('Skills')
            ->placeholder('Add a skill')
            ->suggestions(['PHP', 'Vue', 'Laravel']),
        // ADR-0089: the five tags members together, so the wire shape of the
        // key-name list is pinned beside the three presentation props.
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

        // ADR-0060, the field tuner breadth. Six additive fixtures, one per
        // tuned surface; every pre-ADR-0060 fixture stays byte identical.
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
        // ADR-0043. Two fixtures rather than one, because the wire branches in
        // two independent places: the translations bag gains a key per opted-in
        // control, and prefixing a field nested inside a layout component is a
        // different fact from prefixing a flat one. A third fixture for a
        // FileUpload inside an item would add nothing a fixture can hold, since
        // its value is an encrypted token that differs on every serialization.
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
        // ADR-0096. The between-item pickers, and the ONE fixture fact worth
        // pinning: the affordance gates its own word, so a builder without it
        // carries no `add_between` string at all.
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
        // ADR-0063 V2. The picker levers: a breakpoint-keyed column count and
        // the width DERIVED from its largest count (3 to 2xl, v5's own table),
        // both riding the wire only when declared.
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
        'nodes/builder-unknown-type.json' => function (): Component {
            $field = OrielBuilder::make('content')
                ->label('Page content')
                ->blocks([Block::make('heading')->schema([TextInput::make('text')->label('Text')])]);

            // The stored value outlived the schema: `marquee` is a type this
            // Builder no longer declares (BD5). The server names it and keeps its
            // data rather than filtering it out of the render the way v5 does,
            // which is why this case is describable as a fixture at all.
            Form::make('/p')->schema([$field])->fill([
                'content' => [
                    ['type' => 'heading', 'data' => ['text' => 'Still a heading']],
                    ['type' => 'marquee', 'data' => ['speed' => 'fast', 'text' => 'Scrolling news from a plugin nobody installs any more']],
                ],
            ]);

            return $field;
        },
        // ADR-0048: a reactive form. It pins the ONE new wire prop this record adds
        // (`reactive`, the re-evaluation endpoint) beside a live field carrying each
        // of v5's three trigger modifiers, and a conditional field whose condition
        // resolves TRUE for the state seeded here, so the fixture holds the revealed
        // shape rather than an empty one.
        //
        // What no fixture can hold is `reactiveWrites`, which appears only on a
        // response that ran an afterStateUpdated hook, and the hidden branch, which
        // is by definition absent. Both are pinned by unit tests instead, per the
        // precedent fixtures/README records for the region payload.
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
        // ADR-0102. The page's endpoint on an action whose modal re-evaluates:
        // the `reactive` prop is the whole wire addition, and the conditional
        // field is shown in its REVEALED state from its literal default, as the
        // form fixture above shows its own. `reactiveWrites` cannot appear here,
        // for the reason that fixture records.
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
        // ADR-0068. ONE additive fixture for the non-navigating save, carrying
        // all three of the new wire shapes at once because they only mean
        // anything together: the form's `save` endpoint pair, a field trigger in
        // both of its forms (`savesOnChange` alone, and with `savesOnBlur`), and
        // an action trigger (`savesForm`) with no url of its own, which is the
        // shape a reader most needs to see spelled out. The action sits in a
        // Section footer rather than beside the submit, because that is where a
        // per-section save belongs and it proves the trigger is found by a
        // subtree walk rather than by position.
        //
        // What no fixture can hold is either half of the SERVER side: the
        // authorization closure is never serialized (it is a decision, not a
        // prop) and the boundary's refusals are exceptions rather than nodes.
        // Both are pinned by unit tests instead, the same split ADR-0048 records
        // for `reactiveWrites` and ADR-0035 N6 for a non-node payload.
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
        // ADR-0054 slice 2 grows this fixture rather than forking a second one:
        // the NODE shape did not branch, only its vocabulary. Three additions,
        // all pre-flagged at the checkpoint (D6) — the relationship family, a
        // relationship-qualified number constraint (so the `aggregate` setting
        // is describable at all, since `budget` is a plain column and never
        // grows one), and the relative/offset date operators.
        //
        // The relationship constraint here is deliberately NOT selectable():
        // a picker resolves its options from the related table at
        // serialization, and this suite has no schema. Its wire shape is
        // pinned in tests/QueryBuilderTest.php against a real table.
        // ADR-0075, record-to-record navigation. TWO fixtures, because the wire
        // genuinely branches on the reader's position rather than on a setting:
        // a record with a neighbour either side carries both urls, and one at an
        // edge OMITS that side's url, which is what tells the renderer to draw
        // the control disabled. The third branch, a record that has left the set
        // (labels plus a bare `stale` marker), is pinned in
        // tests/RecordNavigationTest.php rather than here, because it is a state
        // no author can declare — it only exists relative to a set.
        //
        // A records() table is request blind and single page (ADR-0011 D2), so
        // both fixtures serialize deterministically with no schema.
        'nodes/record-navigation.json' => fn (): Component => RecordNavigation::make()
            ->table(navigableCrewTable())
            ->record('2')
            ->url('/crew/{key}'),
        'nodes/record-navigation-edge.json' => fn (): Component => RecordNavigation::make()
            ->table(navigableCrewTable())
            ->record('1')
            ->url('/crew/{key}'),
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
        'nodes/repeater.json' => function (): Component {
            $field = Repeater::make('items')
                ->label('Line items')
                ->schema([TextInput::make('title')->label('Title'), TextInput::make('qty')->label('Quantity')]);

            Form::make('/p')->schema([$field])->fill([
                'items' => [['title' => 'Discovery workshop', 'qty' => '2'], ['title' => 'Design sprint', 'qty' => '1']],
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
        // ADR-0067 D1. The identity is the fixture's whole point: each EXPANDED
        // item carries the key of the record it stands for, the TEMPLATE carries
        // none (every row built from it is new, so absence is the create
        // marker), and `relationship()`/`orderColumn()` themselves stay off the
        // wire entirely — they describe a persistence step the client has no
        // part in, and the per-item key is the whole client-visible contract.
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
        // ADR-0064 D1. The bare-path shape is the fixture's whole point: the
        // one field simple() repeats is named `attendees.0` (the template's
        // `attendees.*`) with NO trailing segment, so the node name is the
        // rule key an author writes and the flat list is the submitted body.
        'nodes/repeater-simple.json' => function (): Component {
            $field = Repeater::make('attendees')
                ->label('Attendees')
                ->simple(TextInput::make('email')->label('Email address'));

            Form::make('/p')->schema([$field])->fill([
                'attendees' => ['ada@example.com', 'grace@example.com'],
            ]);

            return $field;
        },
        // ADR-0064 D2. The children and template are byte-identical to what
        // the stacked rendering would build (the ADR-0049 read-only twin's own
        // pin): table() adds tableColumns and its two chrome keys and nothing
        // else, which is what submit-neutrality looks like on the wire.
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
        // ADR-0059. Three tiles in a Grid, which IS the stats overview: v5's
        // StatsOverviewWidget is a Section with a computed column count and
        // contained(false), so the grouping has no node of its own here.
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
        // ADR-0086: the three stateless primes. Each is its own node type
        // rather than a stateless mode of the record-bound entry beside it.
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
        // ADR-0086: the standalone Text's residue. `iconColor` is absent on
        // purpose — v5's own Text has no `HasIconColor`.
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
        // ADR-0086: the empty-state prime, the chrome's second consumer. Its
        // whole trait set is a subset of Section's, so it is a node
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
        // ADR-0086: the callout, the first consumer of the container chrome.
        // A named status resolves into three separate wire facts server-side,
        // exactly where v5 resolves them.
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
        // A status outside v5's four still renders: it colours the surface and
        // resolves neither a default icon nor an announcement, which is v5's
        // own behaviour rather than a tolerance Oriel added.
        'nodes/callout-custom-status.json' => fn (): Component => Callout::make('Check the delivery window')
            ->status('error'),
        // ADR-0086: the container chrome, every member on one node. The
        // after-header slot is written by headerActions(), which is v5's other
        // name for afterHeader() rather than a second region.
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
        // ADR-0032 T1: the elected full Tabs surface. The tab keys are derived
        // from the labels, so none is declared here.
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
        // ADR-0041 W1/W2: the gated wizard, inside the form whose FormRequest is
        // the authority its step gate consults. Step keys derive from the labels.
        // The tags input is here so the name.* half of the validate-only scoping
        // has a compound field to bite on.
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
        // ADR-0041 W3: a wizard OUTSIDE a form, legal by checkpoint verdict. No
        // enclosing form means nothing to validate, and skippable() says the same
        // thing from the other direction, so this is a read-only stepper.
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
        // ADR-0090: the strip suppressed. The panel's accessible name moves to
        // its own label on the client, which is a renderer concern; on the wire
        // this is one flag.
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
        // ADR-0094: the checkbox column beside the toggle it is otherwise
        // identical to, both carrying a name so the pair posts natively.
        'nodes/table-editable-boolean-pair.json' => fn (): Component => Table::make('tasks')
            ->columns([
                TextColumn::make('title')->label('Title'),
                CheckboxColumn::make('done')->label('Done')->updateStateUsing('/tasks/cell', 'patch')->name('done'),
                ToggleColumn::make('archived')->label('Archived')->updateStateUsing('/tasks/cell', 'patch')->name('archived'),
            ])
            ->records([['_key' => '1', 'title' => 'Ship it', 'done' => false, 'archived' => true]]),
        // ADR-0094: the filters chrome family. Both replaced labels ride the
        // translations block in place and only the moved icon and the flag get
        // keys of their own, which is what this fixture exists to pin.
        'nodes/table-filters-chrome.json' => fn (): Component => Table::make('members')
            ->columns([TextColumn::make('name')->label('Name')])
            ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
            ->filters([SelectFilter::make('status')->label('Status')->options(['open' => 'Open', 'done' => 'Done'])])
            ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger->label('Narrow this down')->icon('funnel'))
            ->filtersApplyAction(fn (string $default): string => 'Save filters to table')
            ->filtersRemoveAllAction(fn (string $default): string => 'Start over')
            ->hiddenFilterIndicators(),
        // ADR-0094: both block-heading flags off together, which is the pair
        // whose nesting matters — v5 puts the number inside the label element,
        // so labels-off would take the number with it anyway.
        'nodes/builder-block-headings.json' => fn (): Component => OrielBuilder::make('content')
            ->label('Content')
            ->blockLabels(false)
            ->blockNumbers(false)
            ->blocks([
                Block::make('heading')->label('Heading')->schema([TextInput::make('text')->label('Text')]),
            ]),
        // ADR-0094: one step's word hidden while its name stays. The wire is a
        // single flag; what it costs is a renderer class swap, not a name change.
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
        // ADR-0094: the type half drawn as a segmented control. Only the first
        // child changes type; the key select and the fieldset around it do not.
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
        // ADR-0041 S1: steps() as the whole modal body. Exactly one wizard node
        // is the schema, which is what lets the renderer infer that the body owns
        // the footer.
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
        // ADR-0088: the calendar tuners, on the field that carries the trait.
        // firstDayOfWeek 7 is v5's Sunday, which the renderer renumbers to
        // reka's 0 — the wire keeps v5's vocabulary.
        'nodes/calendar-tuners.json' => fn (): Component => DatePicker::make('starts_on')
            ->label('Starts on')
            ->native(false)
            ->closeOnDateSelection()
            ->defaultFocusedDate('2026-03-04')
            ->disabledDates(['2026-03-05', '2026-03-06'])
            ->weekStartsOnSunday()
            ->locale('de-DE'),
        // ADR-0087: the wizard's own two words, beside the modal's own submit
        // label so the precedence the renderer applies has something to beat.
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
        // ADR-0032 F1/F2: a flex row with an opted-out child, and columnOrder
        // proving it works in a flex context where columnSpan would not.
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
        // ADR-0076: the amount is a decimal string in MAJOR units and the ISO
        // 4217 code is author configuration, never a second submitted value.
        // The symbol, separators and fraction digits stay off the wire because
        // the client derives all four from the code via Intl.NumberFormat.
        // ADR-0077: the component hatch's canonical serialization. Oriel owns
        // this fixture even though applications own their types, because the
        // holder is Oriel's class and its output shape is the contract the
        // authoring docs promise. Nothing here is special to the hatch: it is
        // the ordinary {type, props, children} node, which is the point.
        'nodes/custom.json' => fn (): Component => Custom::make('acme:stat-card')
            ->prop('label', 'Revenue')
            ->prop('value', '$1,240')
            ->prop('trend', ['direction' => 'up', 'percentage' => 12])
            ->schema([Text::make('Compared with last month')]),
        // ADR-0079: the FIELD half of the same hatch, and the shape chosen is
        // the object-valued leaf rather than a scalar one, because the scalar
        // case is indistinguishable from a core field's node and would pin
        // nothing this file does not already pin. One name, a structured
        // value, and the core field props beside it: that is the whole
        // contract the authoring docs promise an application.
        'nodes/custom-field.json' => fn (): Component => ParityAuthoredAddress::make('address')
            ->label('Postal address')
            ->helperText('We only use this for delivery.')
            ->default([
                'street' => '1 Main Street',
                'city' => 'Colombo',
                'postcode' => '00100',
                'country' => 'LK',
            ]),
        'nodes/currency.json' => fn (): Component => Currency::make('amount')
            ->label('Amount')
            ->currency('NZD')
            ->locale('en-NZ')
            ->default('1234.50'),
        // ADR-0076: the picker's rows ride the node because no browser API can
        // produce a dial code — Intl has no phone member and
        // Intl.supportedValuesOf('region') throws.
        'nodes/phone.json' => fn (): Component => Phone::make('phone')
            ->label('Phone')
            ->defaultCountry('NZ')
            ->countries(['NZ', 'AU', 'GB']),
        // ADR-0076: `Country::make()` returns a configured Select, so this
        // fixture's type is `select` and NOT a node of its own. The curated
        // three keep the fixture readable; the 249-entry default list and its
        // localized labels are pinned in CountryCurrencyPhoneTest instead.
        'nodes/country.json' => fn (): Component => Country::make('country')
            ->label('Country')
            ->placeholder('Select a country')
            ->options(Countries::only(['NZ', 'AU', 'GB'], 'en'))
            ->searchable(),
        'nodes/select.json' => fn (): Component => Select::make('country')
            ->label('Country')
            ->placeholder('Select a country')
            ->options(['us' => 'United States', 'gb' => 'United Kingdom', 'de' => 'Germany']),
        // ADR-0031 D4: multiple() is array state and a combobox with chips, so
        // the chrome bag (including the per-chip remove template) rides along.
        'nodes/select-multiple.json' => fn (): Component => Select::make('roles')
            ->label('Roles')
            ->placeholder('Pick roles')
            ->options(['admin' => 'Admin', 'editor' => 'Editor', 'viewer' => 'Viewer'])
            ->multiple()
            ->default(['editor']),
        // ADR-0031 D1/D5: the async options contract and the edit-value
        // guarantee. The static options show while the query is empty, the
        // optionsUrl serves typed searches, and the current value's pair rides
        // selectedOptions because it is absent from the options.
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
        // ADR-0046: the create-option form rides the named `create-option` slot
        // since ADR-0053 D2b moved it off the node's children, and its chrome
        // rides one createOption object. The scoped result prop the flow returns
        // is not a node, so no fixture carries it (the ADR-0035 N6 precedent).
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
        // ADR-0093: the SECOND submit, and the fixture that proves the gate. The
        // sibling above is single-valued and carries no `createAnotherLabel`,
        // which is the additivity check as well as the port: v5 gates the
        // affordance to multiple() because a single select REPLACES rather than
        // appends, so a second create there would silently discard the first.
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
        // ADR-0053 D2: the edit half, and the reason the two forms are symmetric.
        // Both slots are declared here because a select that can create AND edit is
        // the shape the pair was designed for, and the fixture is what proves the
        // two chrome objects and the two slots coexist without either shadowing the
        // other. It also pins the {key} placeholder reaching the wire UNSUBSTITUTED:
        // the client puts the selected value in, so a server-side substitution would
        // be a different feature.
        // ADR-0053 D1: the first fixture whose CONTENT depends on a third-party
        // library version, because the highlighting happens on the server and the
        // markup is what reaches the wire. A phiki upgrade that changes its output
        // legitimately updates this file, which is a conscious edit rather than the
        // forbidden kind (adjusting a fixture so code passes): the code changed
        // under it. The snippet is deliberately one line so the diff stays readable.
        'nodes/code-entry.json' => fn (): Component => Infolist::make()
            ->record(['snippet' => 'echo 1;'])
            ->schema([
                CodeEntry::make('snippet')->label('Snippet')->grammar(Grammar::Php)->copyable(),
            ]),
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
        // ADR-0047: an attach action introduces NO new node type. It is the
        // shipped modal-form action (ADR-0018 D2) whose schema is the record
        // select plus the author's pivot fields, pointed at the attach route, so
        // the fixture pins the COMPOSED shape rather than a new type (the
        // ADR-0046 select-create-option precedent). Built here from the
        // primitives rather than through RelationManager::attachAction(), which
        // needs a parent model and a registered route: the claim under test is
        // the wire shape, and the factory that produces it is unit-tested
        // against these very props in RelationManagerTest.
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
        // ADR-0099: the two withheld shapes, one fixture each, which is the whole
        // of the wire change. withhold() stands in for Page's request-aware pass,
        // which is the only thing that calls it in a real response. The table
        // keeps its chrome and request state and carries no rows or pagination;
        // the section keeps its header and slots and carries no children.
        // ADR-0100 D4: the two modes that skip the count. The cursor one is
        // mid-set, so it pins both cursors on the page key.
        'nodes/table-pagination-simple.json' => fn (): Component => paginationModeTable(PaginationMode::Simple),
        'nodes/table-pagination-cursor.json' => fn (): Component => paginationModeTable(
            PaginationMode::Cursor,
            ['page' => (new Cursor(['fixture_projects.id' => 2], true))->encode()],
        ),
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
        // ADR-0103: a layout withheld inside a page form is the ADR-0099 shape
        // unchanged; the form around it carries nothing new.
        // ADR-0104: a container bound to a relation names the fields inside
        // under it, which is all it puts on the wire.
        'nodes/section-relationship.json' => fn (): Component => Form::make('/members/1')
            ->method('put')
            ->submitLabel('Save member')
            ->schema([
                TextInput::make('name')->label('Name'),
                Section::make('Team')
                    ->relationship('team')
                    ->schema([TextInput::make('name')->label('Team name')]),
            ]),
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
        // ADR-0024 amendment: columns without label() derive their header from
        // the key server-side (the exact Filament v5 column transform), so the
        // wire always carries a label.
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
        'nodes/text-column-tuners.json' => fn (): Component => displayTunersTable(),
        'nodes/text-entry-tuners.json' => fn (): Component => displayTunersInfolist(),
        'nodes/image-stacked.json' => fn (): Component => stackedAvatarsTable(),
        'nodes/repeatable-entry-grid.json' => fn (): Component => repeatableGridInfolist(),
        'nodes/infolist.json' => fn (): Component => scalarEntriesInfolist(),
        'nodes/infolist-structured.json' => fn (): Component => structuredEntriesInfolist(),
        'pages/view-record.json' => fn (): Envelope => viewRecordPage(),
        'nodes/table-summaries.json' => fn (): Component => summarizedProjectsTable(),
        'nodes/table-layout-columns.json' => fn (): Component => layoutColumnsInboxTable(),
        'nodes/table-filter-searchable.json' => fn (): Component => searchableFilterMembersTable(),
        'nodes/table-grouped-actions.json' => fn (): Component => groupedActionsMembersTable(),
        'nodes/table-record-url.json' => fn (): Component => recordUrlMembersTable(),
        // ADR-0071's row chrome. One fixture for the table-level row decisions
        // rather than one per method, because they are read together on the
        // same <tr> and a reader comparing them wants them side by side.
        'nodes/table-row-chrome.json' => fn (): Component => rowChromeMembersTable(),
        // ADR-0082, the per-column chrome. Its own fixture rather than keys
        // added to the row-chrome table above, for that fixture's own stated
        // reason: what this pins is a COLUMN-level set, and folding it in would
        // have made one fixture answer two unrelated questions. It carries all
        // five members at once because they share a serialization site and the
        // thing worth pinning is their key ORDER beside the display keys.
        'nodes/table-column-chrome.json' => fn (): Component => columnChromeMembersTable(),
        // ADR-0082, the table-level chrome. Its own fixture for the same reason
        // the column one has its own: what it pins is the SEARCH object gaining
        // two keys and the empty state gaining an icon and real Action nodes,
        // and no shipped fixture carries either shape.
        'nodes/table-search-chrome.json' => fn (): Component => searchChromeMembersTable(),
        // ADR-0082, the actions half: the trigger's own chrome and the group's
        // dropdown geometry, on one group so the two halves are pinned in the
        // relationship an author writes them in.
        'nodes/action-chrome.json' => fn (): Component => chromedActionGroup(),
        // ADR-0082's modal chrome tail, all seven on one action. Its own fixture
        // because what it pins is the SHAPE of the modal chrome block, which no
        // shipped fixture carries past the three ADR-0040 flags.
        'nodes/action-modal-chrome.json' => fn (): Component => chromeTailAction(),
        // ADR-0071 amendment: `paginated(false)`. Separate from the row chrome
        // above because what it pins is a set of absences on a table that still
        // carries selection, and folding it in would have made the row-chrome
        // fixture answer two unrelated questions.
        'nodes/table-unpaginated.json' => fn (): Component => unpaginatedMembersTable(),
        'nodes/table-editable.json' => fn (): Component => editableTasksTable(),
        // ADR-0061 V1. Its own fixture rather than a wider table-editable.json,
        // on that record's own reasoning: the two features are independent and a
        // focused fixture fails more legibly. What it pins is the split — a
        // per-row source rides the CELLS while the column carries only the
        // marker, and under the lazy mode the cell carries just the pair for the
        // value it holds — plus the empty per-row list, which is a legal state
        // here and a refusal for a table-wide array.
        'nodes/table-editable-async.json' => fn (): Component => perRecordOptionsTasksTable(),
        'nodes/table-editable-searchable.json' => fn (): Component => searchableOptionsTasksTable(),
        'nodes/table-reorder.json' => fn (): Component => reorderableChaptersTable(),
        'nodes/table-reorder-trigger.json' => fn (): Component => reorderTriggerChaptersTable(),
        'nodes/table-record-actions-position.json' => fn (): Component => actionsPositionMembersTable(),
        'nodes/table-record-actions-alignment.json' => fn (): Component => actionsAlignmentMembersTable(),
        'nodes/table-selection-cap.json' => fn (): Component => cappedSelectionMembersTable(),
        'nodes/table-cell-links.json' => fn (): Component => cellLinksDocsTable(),
        'nodes/table-bulk-actions.json' => fn (): Component => bulkActionsMembersTable(),
        'nodes/table-soft-delete.json' => fn (): Component => softDeleteMembersTable(),
        // ADR-0050: a bulk form modal that prefills from the selection. The wire
        // carries no new prop for it: modal.prefill is the ADR-0018 A4 marker
        // unchanged, and what makes it selection-aware is that the node is a
        // bulk-action, so the client appends the selection envelope to the GET.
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
        // ADR-0081. The hint family and three of the ten extra-content
        // positions on one field, because what the fixture has to hold is that
        // the two are DIFFERENT channels: the hint is props (no Icon node
        // exists to compose, so the preset is not a node list here as it is in
        // v5) while the positions are ordinary named slots carrying whole
        // nodes. A fixture naming only one of the two would let the other drift.
        'nodes/field-extra-content.json' => fn (): Component => TextInput::make('vat_number')
            ->label('VAT number')
            ->helperText('Leave blank if you are not VAT registered.')
            ->hint('Optional')
            ->hintIcon('circle-question-mark', 'We use this on invoices only.')
            ->aboveLabel([Text::make('Billing')])
            ->afterLabel([Badge::make('EU only')])
            ->belowContent([Text::make('Format: two letters followed by up to twelve digits.')]),
        // ADR-0105. The slider's options travel as data, each under its setter's
        // name; the canonical one carries only what v5's setUp() adds (required).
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
        // ADR-0056. The preview is an ENDPOINT rather than a wire prop, so unlike
        // CodeEntry no fixture here carries generated markup: what travels is the
        // URL the renderer posts to. The rendered HTML's safety is pinned by the
        // hostile matrix in MarkdownEditorTest and at the playground's two outer
        // layers, which is where that markup actually exists.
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
        // ADR-0057. The default toolbar carries `table`, which is v5's default too,
        // so even the minimal fixture ships the eleven floating cell-operation
        // labels: the floating toolbar exists whenever a table can.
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
        // ADR-0057 D5, and this fixture is itself a security assertion rather than
        // only a shape: the record's body carries a <script> and the fixture does
        // not, because html() sanitizes at serialization. A fixture that started
        // passing with the script present would be the regression.
        'nodes/text-entry-html.json' => fn (): Component => Infolist::make()
            ->record(['body' => '<h2 class="oriel-align-center">Kickoff</h2><p>Ship <strong>early</strong>.</p><script>alert(1)</script>'])
            ->schema([
                TextEntry::make('body')->label('Body')->html(),
            ]),
        'nodes/textarea.json' => fn (): Component => Textarea::make('message')
            ->label('Message')
            ->helperText('A few sentences is plenty.')
            ->rows(6)
            ->required(),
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
                            Text::make('Renderer (@oriel/vue3): 0.0.0')->key('renderer-version'),
                            Badge::make('Rendered by @oriel/vue3'),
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
        // ADR-0032: tabs nesting a grid, order and start on its children, a flex
        // row in the second tab, the URL persistence opt-in, and the section's
        // persisted collapse with both new named regions.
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
                    // The PARENT table declares no identity, so its node carries
                    // no queryStringIdentifier and it reads and writes the bare
                    // spatie keys exactly as every table shipped before ADR-0037.
                    // Its absence here IS the additivity proof.
                    parentProjectsTable(),
                    Section::make('Tasks')->schema([
                        // The NESTED table declares one, so it namespaces its
                        // whole state under `tasks[...]` and cannot collide with
                        // the table above (ADR-0037 T1).
                        nestedTasksTable(),
                    ]),
                ]),
        ),
        // ADR-0039: the region PLACEHOLDER in situ. What this fixture can pin is
        // the node a page serializes where a region's content belongs; what it
        // cannot pin is that content, which travels in the sibling `regions`
        // prop and is therefore outside every envelope (see fixtures/README.md).
        // The declared name is passed to Envelope::make() exactly as Page does,
        // so the placement guard runs here too: drop 'tasks' from that list and
        // this fixture stops building.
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

        // ADR-0070: the deferred region's wire contract, which is the elected
        // protocol touch and the reason this fixture exists at all. The
        // PROTOCOL SCHEMA does not move for it: `props` is an open object with
        // no per-type enumeration, so the contract lives here rather than in
        // `protocol/oriel-protocol.schema.json`.
        //
        // Three placeholders, one per state of the three-valued marker, so the
        // canonical minimisation is pinned by the same artifact as the two
        // positive cases: `load`, `visible`, and an eager region that carries
        // nothing at all.
        //
        // The `deferred` marker is DERIVED rather than authored, which is why
        // the trigger map is passed to Envelope::make() the way Page passes it:
        // drop an entry from that map and the matching placeholder loses its
        // marker, and drop the whole map and the skeleton guard refuses the
        // build outright.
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

        // ADR-0059. The composition finding made concrete: a dashboard is an
        // ADR-0021 Page holding an ADR-0028 Grid, and nothing here is a widget
        // container, because there is no such node. The polling half cannot
        // appear in a page fixture at all, since a poll is refused outside a
        // region and region payloads are a sibling prop rather than envelope
        // content (ADR-0039 R6); the region placeholder is what a fixture can
        // pin, and the interval itself is pinned on the chart node fixture.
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

/**
 * The unnamespaced half of the nested-tables fixture: an ordinary table that
 * never calls queryStringIdentifier(). Records-based, because a fixture pins the
 * WIRE and must serialize without a request (ADR-0011 D2); the request-reading
 * half of namespacing is unit-tested in TableIdentityTest.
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
 * Shared by the node and page table fixtures: a records-based members table
 * that needs no request, so it serializes deterministically.
 */
/**
 * ADR-0034 C1: the colour swatch column. `hex` carries a per-record alt() and
 * copyable(), `accent` neither, so the fixture pins both the named and the
 * default-named swatch plus the clipboard chrome gate.
 *
 * The accent values are chosen, not arbitrary: #ffffff is invisible on a light
 * table and #0a0a0a is invisible in dark unless the renderer draws its ring, so
 * this fixture is also the one the visual review reads.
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
 * Shared by the two ADR-0075 record-navigation fixtures: a records() crew table
 * whose three rows carry explicit `_key`s, so the ordered set is the author's
 * own document order and every position in it is stated rather than derived
 * from array offsets.
 */
function navigableCrewTable(): Table
{
    return Table::make('crew')
        ->columns([
            TextColumn::make('name')->label('Name'),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
            ['_key' => '3', 'name' => 'Katherine'],
        ]);
}

/**
 * ADR-0034: the footer summary region. A records() table is request blind
 * (ADR-0011 D2) and single page, so exactly one summary row is emitted, the
 * total, which is also why the S1 invariant is trivially satisfied here: the
 * rows are unfiltered, so the footer is too.
 *
 * The three columns cover the whole S4a cell vocabulary in one fixture. `name`
 * carries no summarizer because it is first and its footer cell renders the
 * heading (the S4b guard). `budget` carries one unlabelled summarizer, so its
 * cell is a bare scalar. `score` carries two labelled ones, so its cell is the
 * stacked {label, value} list.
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
 * ADR-0034 L1/L2: columns-layout mode, the second table rendering mode.
 *
 * One fixture carries the whole container contract deliberately, because the
 * contract IS the composition: a Split that reflows at a breakpoint, a Stack
 * nested inside it with its own rhythm and alignment, a sibling Stack opting out
 * of grow() so the timestamp block stays its natural width, a Grid, and a
 * collapsible Panel. Splitting these across fixtures would have tested five
 * containers and not one tree.
 *
 * It also pins the interplays that are easy to regress and invisible in a
 * flat fixture: a dot-path key resolving inside a container, a decorated
 * (structured) cell inside a container, and a recordUrl whose anchor has to
 * DESCEND past the image to the first eligible text child.
 */
function layoutColumnsInboxTable(): Table
{
    return Table::make('layout-inbox')
        // The closure form, which is the one that resolves per row. A static
        // recordUrl('/inbox/{key}') would emit the literal placeholder, because
        // unlike Column::url() the row url is never substituted client side.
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
 * ADR-0030: the filters-breadth shapes a deterministic records() fixture can
 * express: a base filter with toggle(), a ternary on a nullable column, and a
 * multiple select with a default. A relationship filter resolves its options
 * from a live model, so it cannot appear in a fixture and is covered by unit
 * tests and the playground. The records path never consults the request, so
 * the base filter's query closure is declared but never evaluated here.
 */
/**
 * ADR-0051 D1: a filter carrying real schema. The from/to range is built from the
 * ordinary ADR-0028 layout vocabulary, which is the decision the fixture pins:
 * a filter form is a form, not a parallel mini-vocabulary.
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
                ])
                ->query(fn (Builder $query) => $query),
            TernaryFilter::make('verified')->attribute('email_verified_at')->nullable(),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'registered' => 'Jan 10, 2026'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'registered' => 'Mar 20, 2026'],
        ]);
}

/**
 * ADR-0051 D2: the three placement controls on one table. `before-content` is the
 * layout that makes a width mean something, so it is the one that carries all
 * three at once.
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
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace'],
        ]);
}

/**
 * ADR-0051 D3: the per-column search flags. Three columns, three readings: global
 * only (what shipped before this record), individual AND global, and individual
 * only, which is the one that must NOT conjure a global search input.
 */
function parityColumnSearchTable(): Table
{
    return Table::make('column-searched')
        ->columns([
            TextColumn::make('name')->label('Name')->searchable(),
            TextColumn::make('email')->label('Email')->searchable(isIndividual: true),
            TextColumn::make('reference')->label('Reference')->searchable(isIndividual: true, isGlobal: false),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'reference' => 'REF-1'],
        ]);
}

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
                ->query(fn (Builder $query) => $query->where('created_at', '>=', '2026-01-01'))
                ->toggle(),
            TernaryFilter::make('verified')->attribute('email_verified_at')->nullable(),
            SelectFilter::make('role')
                ->options(['owner' => 'Owner', 'admin' => 'Admin', 'member' => 'Member'])
                ->multiple()
                ->default(['admin']),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
        ]);
}

// ADR-0031 D7: a searchable() filter renders the popover combobox over its
// declared options, and an optionsUrl filter has no complete whitelist by
// design (its declared options are empty). Both gate the filter combobox
// chrome into the table's translations bag.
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
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
        ]);
}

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
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member'],
        ]);
}

/**
 * The v2 interactive counterpart of membersTable(): the same records with the
 * search, filter, and row-action surface (ADR-0012) layered on. It stays
 * records-based so it needs no request and serializes deterministically. Search
 * carries only its enabled flag, since a records source never reads a request.
 */
/**
 * ADR-0069: the saved views surface. A records() table, so the fixture stays
 * deterministic and free of an HTTP context (ADR-0011 D2), which also means it
 * shows the PICKER's shape rather than an applied view: `items`, the two
 * endpoints, and the D3 column payload on the one view that opts into it.
 *
 * The stored parameters are deliberately absent from the wire. They never leave
 * the server, because a view is applied as `?view=<key>` and expanded there.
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

function interactiveMembersTable(): Table
{
    // ADR-0024 D7: the interactive members table also exercises column display
    // breadth. role is a badge with a per-record color map, subscribed is a
    // boolean IconColumn, avatar is an ImageColumn with per-record alt, and
    // email carries a limit(). The name and email cells stay scalar (limit is
    // column wide), so only the decorated and non text columns emit structured
    // cells (ADR-0024 D2). It also exercises the table-level reorder amendment
    // (ADR-0025): reorderableColumns() opts the whole table in and avatar is
    // fixed(), so avatar pins to the logical start edge and every other column
    // joins the contiguous reorderable region.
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
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner', 'subscribed' => true, 'avatar' => $avatar],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin', 'subscribed' => true, 'avatar' => $avatar],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member', 'subscribed' => false, 'avatar' => $avatar],
        ]);
}

/**
 * The grouped counterpart of interactiveMembersTable() (ADR-0015): the same
 * table with an inline View action beside an action group that collects a plain
 * action and a "Danger zone" section, proving recordActions mixes actions and
 * groups and that the {key} placeholder is substituted through a group.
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
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'Owner'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'Admin'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'Member'],
        ]);
}

/**
 * ADR-0017's honesty proof: a closure-built tree reproduces a byte frozen
 * fixture exactly, the same as any static tree. recordUrl() is a Closure
 * reading the row's own array to build a per-row url, formatStateUsing()
 * uppercases the role at serialization, and openRecordUrlInNewTab() is a
 * table level Closure with no $record. Nothing here is visible on the wire
 * except the values these closures resolved to, plus the reserved `_url`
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
 * ADR-0071's table chrome. `striped()` is a table-level flag resolved once with
 * no record, so it rides `props` like any other; what it pins is the CANONICAL
 * MINIMISATION, since the renderer owns which rows the stripe lands on and the
 * wire says only that striping is on. `extremePaginationLinks()` rides the
 * pagination block beside the rest of the bar's description, and it is pinned on
 * a records() table on purpose: a static source is always ONE page, so the flag
 * is present while the controls it names can never draw, which is the "one
 * pagination shape across both sources" property stated as a fixture.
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
 * ADR-0082's modal chrome tail. Every member at its NON-default at once, which
 * is the only arrangement that pins all seven: each is omitted at its default
 * by construction, so a fixture that set any of them to the shipped behaviour
 * would pin an absence indistinguishable from never having called the setter.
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
 * ADR-0082's action chrome. The group carries the geometry and the trigger's
 * tooltip; its children carry the trigger chrome, including the preset whose
 * whole content is a localized label and a key.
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
        ->dropdownOffset(12)
        ->buttonGroup();
}

/**
 * ADR-0082's table-level chrome: the search box's own placeholder and timing,
 * and an empty state with an icon and an action. The placeholder is the member
 * worth pinning, because it carries NO key of its own: it replaces the
 * localized `search` string inside the translations bag, which is what the
 * fixture shows and a prop-shaped port would not.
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
        ->records([]);
}

/**
 * ADR-0082's per-column chrome, all five members on one table: a verbatim CSS
 * width, the heading's own wrap and tooltip, the click opt-out, and the cross
 * axis. The click opt-out rides a column that ALSO declares a url, which is the
 * combination worth pinning: v5 keeps the url and renders it unclickable rather
 * than refusing the pair, and the eligible-column answer moves with it.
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

/**
 * ADR-0071 D2's `paginated(false)`, with selection beside it, because the two
 * together are the interplay cell that had to be CORRECTED rather than merely
 * pinned: the renderer reads the matching total off the pagination block, so a
 * selectable table with no block is exactly where a wrong answer surfaces.
 *
 * The feature here is a set of ABSENCES, which is why it earns a fixture and not
 * only a unit assertion: no `pagination` block, and none of the six strings that
 * describe a bar. The selection strings stay, because selection is still on.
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
 * The ADR-0055 D4/D6 record-reordering fixture: the two calls that make a table
 * reorderable, and nothing else. `reorderable()` names the sequence column and
 * `reorderUsing()` names the app-owned endpoint, and only the endpoint reaches
 * the wire, because the column is a server concern the client has no use for.
 *
 * A records() source, like every fixture here. That is legal by design: the
 * ADR-0055 boundary validates an array claim exactly as it validates a query one
 * (the ADR-0022 D2 precedent), and only applyReorder() refuses an array source,
 * because only the WRITE needs a column.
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
 * ADR-0071's `maxSelectableRecords()` (built by that record's amendment): the
 * cap and the string that explains it, which is the one place this member
 * deliberately exceeds v5.
 *
 * Both keys are conditional on the cap, so a fixture is what pins that they
 * arrive TOGETHER. A cap with no message would be the disabled control v5 ships
 * and this project refuses; a message with no cap would be a string nothing can
 * interpolate.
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
 * ADR-0071's `RecordActionsPosition` (built by that record's amendment), pinned
 * at `before-cells`, which is the case that moves the most: the actions cell
 * becomes the row's FIRST cell, ahead of the selection checkbox.
 *
 * Selection and a summarized column ride along deliberately. The position has to
 * be answered in the header row, the body row and the footer row, and the footer
 * is where a leading and a trailing spacer sit on opposite edges — a fixture
 * carrying only a body row would leave two of the three edges unpinned.
 */
/**
 * The alignment setter (ninth election verdict 7), which v5 exposes separately
 * from the position rather than deriving from it.
 *
 * Its OWN fixture rather than a key added to the position one, because the
 * default is derived FROM the position: a table that moves its actions to the
 * leading edge already gets `start` and would emit no key, so widening that
 * fixture would have shown nothing. This one keeps v5's trailing position and
 * asks for `center`, which no default produces.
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
 * ADR-0071 D2's `reorderRecordsTriggerAction()` (built by that record's
 * amendment): the toggle's own chrome, per state.
 *
 * Its own fixture rather than a widening of `table-reorder.json`, and the reason
 * is the frozen file itself: the two icon keys are emitted ONLY when an author
 * changed one, so folding this in would have taught the reader the opposite of
 * what the wire does. What it pins is the split — a replaced LABEL lands in the
 * `translations` block, where that string already lived, and a replaced ICON
 * rides the reorder block, which had no icon key at all before.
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
 * The ADR-0033 editable-columns fixture: one table carrying all three editable
 * types plus the two negative cases that pin the D2 security posture on the
 * wire. `locked` is editable but disabled, and `archived` is a ToggleColumn
 * that was never given an endpoint, so it emits no `editable` block at all and
 * renders read-only. A column of an editable type is not, by itself, writable.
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
 * The ADR-0061 V1 per-row options fixture, in three columns that are
 * deliberately different from each other.
 *
 * `status` is per-row and EAGER: the allowed transitions from the value the row
 * currently holds, so row 1 may become active and row 2 may become done and
 * neither may become the other. Its list rides each cell and the column carries
 * only `optionsPerRecord`, which is the same split ADR-0033 L1 drew for a
 * Closure url.
 *
 * `owner_id` is per-row and LAZY: the column carries `optionsUrl` with `{key}`
 * and each cell carries nothing but the pair for the value it holds, resolved
 * through `getOptionLabelUsing()` so one label costs one lookup rather than the
 * whole source.
 *
 * `escalation` pins the state a table-wide list cannot reach: row 2 offers
 * NOTHING, which is legal per-row and is what the two new chrome strings name.
 * `title` stays a plain TextColumn, so it keeps carrying the row identity that
 * names every editable control (ADR-0033 C1).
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
                // ADR-0061 D5, past v5: the cell can mint a new option. The fields
                // ride the createOption object because a Column has no slots, and
                // the url may carry {key} like every other column url, so a create
                // can be scoped to the row it happened in.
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

/**
 * The ADR-0033 cell links and actions fixture. `title` carries a static cell
 * url and so gives up the row anchor; `summary` is the next eligible column and
 * is where the renderer moves the recordUrl link to; `owner` carries a per
 * record url, which emits only the `urlPerRecord` marker at column level and
 * the resolved url on each cell (row 2 resolves to null and simply omits it);
 * `archive` turns its cell into the trigger for a full confirmed Action.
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
 * The bulk actions counterpart (ADR-0019): the members table with a toolbar that
 * mixes a plain "New member" modal-form action, always visible in the right
 * slot, with a "Deactivate selected" bulk action that posts the selected keys.
 * The bulk action pulls the selection chrome (the count template, clear, and the
 * checkbox aria labels) into the translations bag. It stays records-based so it
 * serializes deterministically.
 */
/**
 * The ADR-0040 selection fixture: a table whose checkbox column exists because
 * it asked for one rather than because a bulk action forced it (S1), whose
 * dispatch path is a PLAIN toolbar action carrying the selection envelope (S1),
 * whose owner row refuses selection (S2), and which declines the cross-page
 * offer (T2).
 *
 * Records-based so the rows, and therefore the reserved `_selectable: false` on
 * exactly one of them, are deterministic. `selectable` reaches the wire here
 * precisely because there is no bulk action to infer it from, which is the
 * whole point of the row this fixture pins.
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
 * ADR-0058. A static source, so the grouping is declared rather than selected and
 * the descriptors describe the array exactly as handed over. Exercises the whole
 * wire shape in one node: the selector's options, the ACTIVE group with both
 * collapse flags, and the three descriptor shapes (plain, described, and the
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
 * ADR-0097 D3: a per-group summary row rides its group's descriptor as
 * `summary`, the footer row's own shape. The static source is one page, so
 * every group ends here and every descriptor carries one; the blank group is
 * summarized like any other.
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

/** ADR-0098: one summary row per group and no record, pagination or sort. */
function groupsOnlyMembersTable(): Table
{
    return groupSummariesMembersTable()
        ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
        ->groupsOnly();
}

/** ADR-0098: the group checkbox is the only selection control. */
function selectGroupsOnlyMembersTable(): Table
{
    return groupedMembersTable()
        ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
        ->selectGroupsOnly();
}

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
 * ADR-0044 H1: the header region, with both action shapes it accepts (a plain
 * Action and an ActionGroup) and the non-default position, so the fixture
 * carries every key the region can emit.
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
 * ADR-0026 D4 as executed: the survivors of a submitted selection riding the
 * table's own node. Key 9 was submitted and no longer exists, so the prop
 * carries two keys where three were posted.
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

/**
 * ADR-0036 amendment 2026-07-29: a repeatable rendered as table rows, one
 * TableColumn per child entry, paired by position.
 */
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
 * ADR-0036 E5: the four scalar entry types, their decorations, and the
 * placeholder path, inside the container that provides the record.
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
 * ADR-0036 E5: the two structured entries. The repeatable is expanded SERVER
 * side into one resolved group per item, which is the shape that keeps the
 * no-leak property true: no raw item state rides the wire.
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
 * ADR-0100 D4: a table paging in a mode that skips the count, built over a
 * real query because a query is the only source either mode can page (a
 * records() table refuses one). The table is created here, in the builder,
 * because this suite otherwise runs with no schema at all.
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

/**
 * ADR-0036 E4: the view page envelope as the shipped ViewRecord composes it,
 * the header row then the infolist, with an entry carrying a columnSpan inside
 * a Grid to pin the E1 claim that an entry is an ordinary Component and needs
 * no layout plumbing of its own. ADR-0100 D1 moved the Edit action beside the
 * heading, v5's header row, and reconciled this fixture with the page's real
 * output, which had carried a Flex where the fixture showed a bare action.
 */
function viewRecordPage(): Envelope
{
    return Envelope::make(
        Stack::make()->gap(6)->schema([
            Flex::make([
                Heading::make('View project')->level(1),
                Flex::make([Action::make('Edit')->url('/projects/1/edit')])->grow(false),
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
 * ADR-0049: the text-column tail, every static tuner the shared HasTextDisplay
 * concern adds, in one table.
 *
 * `name` pins weight/size plus the clipboard chrome. `email` pins an icon
 * BESIDE text with its own independent iconColor. `summary` pins words(), the
 * renderer-side word truncation whose full value stays on the wire. `budget`
 * pins money() at its serialization locus (the wire carries only the formatted
 * string, ADR-0049 D2). `created_at` pins since(): the cell is STRUCTURED,
 * carrying v5's Carbon wording as its value AND the ISO instant the renderer
 * repaints from (ADR-0049 D1). `due_date` pins the inverse pairing, an absolute
 * value under a relative tooltip.
 *
 * Time is frozen because since() is relative by definition; Laravel's TestCase
 * teardown clears it, so it cannot leak into a sibling test.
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
 * ADR-0049: the same tuners on an ENTRY, which is the extraction's contract made
 * visible. Every key here is produced by the same HasTextDisplay code the table
 * fixture above exercises, so a fork would show as a diff in exactly one of the
 * two files.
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
 * ADR-0049 D5: the stacked image column. `avatars` pins the whole stacked
 * vocabulary at its DEFAULTS made explicit on the wire (overlap 2, ring 2), plus
 * the server-side limit and the overflow count it computes. `logo` stays a
 * single unstacked image, which is the positive control: it proves the stacked
 * keys are absent because the column is not stacked, not because they broke.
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
 * ADR-0049 D8: the repeatable entry's item layout. `contained` is TRUE by
 * default now, matching v5, so it is omitted from the wire and only the explicit
 * opt-out crosses; `grid` is omitted at one column. This fixture pins the
 * two-column contained default, and the entry below it pins the opt-out, so the
 * suppression assertion has its positive control in the same file.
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
