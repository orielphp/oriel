<?php

declare(strict_types=1);

namespace Oriel\Oriel\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\Fields\Builder as BuilderField;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Entries\Entry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn as EntryTableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Filters\BaseFilter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * The names a closure passed to a builder may take, per receiver family, with the type each one
 * carries. The runtime resolves them in `EvaluatesClosures::evaluate()`; this is the static
 * mirror the PHPStan rule checks against, tied to the runtime by `ClosureBagsTest`.
 *
 * A family's set is the union of the names any of its setters can receive. A subclass takes its
 * own extras and those of every family it belongs to. A type is a `|` list of `mixed`, `null`,
 * `int`, `float`, `bool`, `string`, `array`, `object` or a class name.
 *
 * @internal
 */
final class ClosureBags
{
    /** What every {@see Component} resolves, from `Component::evaluationBag()` and `ReactiveContext::namedBag()`. */
    public const array BASE = [
        'get' => Get::class,
        'set' => Set::class,
        'operation' => 'string|null',
        'context' => 'string|null',
        'record' => Model::class.'|array|null',
        'model' => 'string|null',
        'parentAction' => MountedAction::class.'|null',
        'mountedActions' => 'array',
        'component' => Component::class,
        'parentRepeaterItemIndex' => 'int',
        'state' => 'mixed',
        'rawState' => 'mixed',
    ];

    /**
     * Receiver root class => the names it adds to its family. A class matches every root it is,
     * or extends. Roots that are not a {@see Component} carry the whole set of their bag.
     */
    public const array EXTRAS = [
        Action::class => [
            'action' => 'object',
            'arguments' => 'array',
            'records' => 'mixed',
            'data' => 'array',
            'page' => 'object',
            'schema' => 'object',
            'form' => 'object',
            'infolist' => 'object',
            'count' => 'int',
            'total' => 'int',
            'failureCount' => 'int',
            'totalCount' => 'int',
            'isAll' => 'bool',
            'response' => 'mixed',
            'notification' => 'object',
            'schemaComponent' => 'object',
            'schemaComponentState' => 'mixed',
            'schemaState' => 'mixed',
            'successCount' => 'int',
            'seconds' => 'int',
            'minutes' => 'int',
            'replica' => 'object',
            'query' => 'object',
            'options' => 'array',
            'export' => 'object',
        ],
        Table::class => [
            'action' => 'object',
            'trigger' => 'mixed',
            'isReordering' => 'bool',
            'keys' => 'array',
            'query' => 'object',
            'columns' => 'mixed',
            'viewer' => 'object|null',
            'request' => 'object',
            'column' => 'object|null',
            'isResolvingRecord' => 'bool',
            'configuration' => 'mixed',
            'records' => 'mixed',
            'deselectedKeys' => 'array',
            'deselectedRecords' => 'mixed',
            'isTrackingDeselectedKeys' => 'bool',
            'isTrackingDeselectedRecords' => 'bool',
            'columnSearches' => 'array',
            'filters' => 'mixed',
            'page' => 'mixed',
            'recordsPerPage' => 'mixed',
            'search' => 'mixed',
            'sort' => 'mixed',
            'sortColumn' => 'mixed',
            'sortDirection' => 'mixed',
            'activeTab' => 'mixed',
        ],
        Form::class => [
            'viewer' => 'object|null',
            'request' => 'object',
            'configuration' => 'mixed',
        ],
        Field::class => [
            'old' => 'mixed',
            'rule' => 'mixed',
            'query' => 'object',
        ],
        Repeater::class => ['index' => 'int', 'action' => 'object'],
        BuilderField::class => ['action' => 'object'],
        RichEditor::class => ['file' => 'string'],
        Select::class => [
            'data' => 'array',
            'value' => 'mixed',
            'search' => 'string|null',
            'values' => 'mixed',
            'select' => 'object',
            'label' => 'mixed',
        ],
        MorphToSelect::class => [
            'search' => 'string|null',
            'value' => 'mixed',
            'query' => 'object',
            'select' => 'object',
            'toggleButtons' => 'object',
        ],
        ModalTableSelect::class => ['action' => 'object', 'values' => 'mixed', 'value' => 'mixed'],
        CheckboxList::class => ['value' => 'mixed', 'label' => 'mixed'],
        Radio::class => ['value' => 'mixed', 'label' => 'mixed'],
        ToggleButtons::class => ['value' => 'mixed', 'label' => 'mixed'],
        Actions::class => ['data' => 'array'],
        Fieldset::class => ['data' => 'array'],
        Flex::class => ['data' => 'array'],
        FusedGroup::class => ['data' => 'array'],
        Grid::class => ['data' => 'array'],
        Section::class => ['data' => 'array'],
        Tab::class => ['query' => 'object', 'badge' => 'mixed'],
        Wizard::class => ['action' => 'object'],
        Infolist::class => ['schema' => 'object', 'infolist' => 'object'],
        Stat::class => ['stat' => 'object', 'record' => 'mixed'],
        Entry::class => ['entry' => 'object', 'record' => 'mixed', 'file' => 'string', 'index' => 'int'],
    ];

    /**
     * Receiver root class => its complete bag, for the builders that are not a {@see Component}
     * and resolve nothing of {@see BASE}.
     */
    public const array STANDALONE = [
        Column::class => [
            'column' => 'object',
            'state' => 'mixed',
            'record' => 'mixed',
            'direction' => 'string',
            'file' => 'string',
            'index' => 'int',
            'query' => 'object',
            'search' => 'string',
        ],
        SelectColumn::class => [
            'value' => 'mixed',
            'label' => 'mixed',
            'query' => 'object',
            'search' => 'string|null',
        ],
        ColumnGroup::class => ['group' => 'object'],
        LayoutComponent::class => [],
        BaseFilter::class => [
            'data' => 'array',
            'state' => 'mixed',
            'filter' => 'object',
            'query' => 'object',
        ],
        SelectFilter::class => [
            'search' => 'string|null',
            'value' => 'mixed',
        ],
        Summarizer::class => [
            'query' => 'object',
            'records' => 'mixed',
            'attribute' => 'string',
            'summarizer' => 'object',
        ],
        ImportColumn::class => [
            'column' => 'object',
            'importer' => 'object|null',
            'record' => 'mixed',
            'data' => 'array',
            'originalData' => 'array',
            'options' => 'array',
            'state' => 'mixed',
            'originalState' => 'mixed',
        ],
        ExportColumn::class => [
            'record' => 'mixed',
            'column' => 'object',
            'exporter' => 'object|null',
            'options' => 'array',
            'state' => 'mixed',
        ],
        Group::class => ['record' => 'mixed', 'key' => 'mixed', 'title' => 'mixed'],
        RepeaterTableColumn::class => [],
        EntryTableColumn::class => [],
    ];

    /**
     * Setters whose closure the builder calls with positional arguments, or in a way the rule
     * cannot follow: it checks nothing there. Every callback setter of a builder is in exactly one of
     * this list and {@see CALLED_BY_NAME} (`ClosureBagsTest` fails otherwise). Receiver root class
     * => method names.
     */
    public const array POSITIONAL = [
        Action::class => ['defaultAuthorizationUsing', 'defaultIndividualRecordAuthorizationUsing', 'pageDefaults', 'process', 'using'],
        ActionGroup::class => ['eachAction'],
        BaseFilter::class => ['configureUsing', 'makeWith'],
        Column::class => ['cellState', 'configureUsing'],
        ColumnGroup::class => ['configureUsing'],
        Component::class => ['configureUsing', 'walk', 'walkComponents'],
        Entry::class => ['cellState'],
        Field::class => ['resolveItemStateUsing'],
        LayoutComponent::class => ['configureUsing'],
        ModalTableSelect::class => ['tableSelect'],
        Summarizer::class => ['configureUsing'],
        Table::class => ['columnManagerTriggerAction', 'exportUrlUsing', 'filtersApplyAction', 'filtersRemoveAllAction', 'filtersResetAction', 'filtersTriggerAction', 'importUrlUsing', 'modifyUngroupedRecordActionsUsing', 'recordLabelUsing', 'reorderPivot'],
    ];

    /**
     * The callback setters (a parameter typed `Closure` or `?Closure`, nothing else) whose closure
     * ends in `EvaluatesClosures::evaluate()` with a fixed bag, so a parameter name must be one the
     * family injects and its declared type must hold the injected value. The return is never
     * checked: these callbacks answer anything or nothing. Where the call site passes names of its
     * own (`old`, `query`, the action hooks' `$named`), the family's set holds them, which
     * `ClosureBagsTest` ties. Receiver root class => method names.
     */
    public const array CALLED_BY_NAME = [
        ExportColumn::class => ['formatStateUsing'],
        ImportColumn::class => ['castStateUsing', 'fillRecordUsing', 'saveRelationshipsUsing'],
        Column::class => ['afterStateUpdated', 'beforeStateUpdated', 'formatStateUsing', 'searchable', 'sortable'],
        SelectColumn::class => ['getOptionLabelFromRecordUsing', 'getOptionLabelUsing', 'optionsRelationship'],
        Summarizer::class => ['using'],
        TextColumn::class => ['getFileAttachmentUrlUsing'],
        Component::class => ['mutateRelationshipDataBeforeCreateUsing', 'mutateRelationshipDataBeforeFillUsing', 'mutateRelationshipDataBeforeSaveUsing'],
        Action::class => ['after', 'afterFormFilled', 'afterFormValidated', 'before', 'beforeFormFilled', 'beforeFormValidated', 'hiddenForRecord', 'modifyQueryUsing', 'mountUsing', 'visibleForRecord'],
        CreateAction::class => ['relationship'],
        CheckboxList::class => ['getOptionDescriptionFromRecordUsing'],
        Field::class => ['addAction', 'afterStateUpdated', 'cloneAction', 'deleteAction', 'exists', 'getOptionLabelFromRecordUsing', 'getOptionLabelUsing', 'getOptionLabelsUsing', 'relationship', 'scopedExists', 'scopedUnique', 'unique'],
        ModalTableSelect::class => ['getSelectedRecordUsing', 'selectAction'],
        MorphToSelect::class => ['modifyKeySelectUsing', 'modifyTypeSelectUsing'],
        RichEditor::class => ['getFileAttachmentUrlUsing'],
        Select::class => ['createOptionUsing', 'getSearchResultsUsing', 'modifyWhenResolvedUsing', 'optionsUrlQueryUsing'],
        Form::class => ['authorizeSaveUsing', 'respondToSave'],
        ReplicateAction::class => ['afterReplicaSaved', 'beforeReplicaSaved', 'mutateRecordDataUsing'],
        Table::class => ['authorizeSavedViewsUsing', 'checkIfRecordIsSelectableUsing', 'modifyQueryUsing', 'persistColumnsUsing', 'reorderRecordsTriggerAction', 'resolveSelectedRecordsUsing', 'respondToEdit', 'respondToReorder', 'searchUsing'],
        Group::class => ['getDescriptionFromRecordUsing', 'getKeyFromRecordUsing', 'getTitleFromRecordUsing'],
        Tab::class => ['modifyQueryUsing', 'query'],
        Wizard::class => ['nextAction', 'previousAction'],
        Entry::class => ['formatStateUsing'],
        TextEntry::class => ['getFileAttachmentUrlUsing'],
        BaseFilter::class => ['indicateUsing', 'query'],
        SelectFilter::class => ['getOptionLabelUsing', 'getSearchResultsUsing', 'relationship'],
        TernaryFilter::class => ['queries'],
    ];

    /**
     * Setters whose non-closure alternative means something else than what the closure returns
     * (`Action::action()` takes a key or a closure that does the work): the rule checks no return
     * there. Receiver root class => method names.
     */
    public const array UNTYPED_RESULT = [
        Action::class => ['action'],
    ];

    /**
     * Bool setters whose answer is NOT cast where it is read, so the return check stays: a strict
     * `=== true` or `is_bool()` on the answer, or a setter that hands its parameter on to one that
     * puts it on the wire as given. (A setter that passes the parameter to `prop()` itself is found
     * by the rule, not listed.) Receiver root class => method names. `ClosureBagsTest` ties it.
     */
    public const array UNCAST_BOOL = [
        Component::class => ['disabled'],
        Field::class => ['rule', 'rules', 'nestedRecursiveRule', 'nestedRecursiveRules', 'accepted', 'declined', 'distinct', 'fixIndistinctState', 'dehydrated', 'uniqueValidationIgnoresRecordByDefault'],
        TextInput::class => ['numeric', 'integer', 'email', 'url', 'tel', 'password'],
        ModalTableSelect::class => ['multiple'],
        MorphToSelect::class => ['required', 'searchable', 'typeSelectToggleButtons'],
        RichEditor::class => ['disableAllToolbarButtons', 'fileAttachments'],
        MarkdownEditor::class => ['disableAllToolbarButtons', 'fileAttachments'],
        Table::class => ['selectable'],
        BuilderField::class => ['blockHeaders', 'truncateBlockLabel'],
        Repeater::class => ['itemHeaders', 'truncateItemLabel'],
    ];

    /**
     * Whether a method is listed for a class, in one of the lists above.
     *
     * @param  array<class-string, list<string>>  $list
     * @param  callable(string, string): bool  $is
     */
    public static function lists(array $list, string $class, string $method, callable $is): bool
    {
        foreach ($list as $root => $methods) {
            if ($is($class, $root) && in_array($method, $methods, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The name => type bag of a class, or null when the class is none of the builders.
     *
     * @param  callable(string, string): bool  $is  whether the first is, or extends, the second
     * @return array<string, string>|null
     */
    public static function forClass(string $class, callable $is): ?array
    {
        foreach (self::STANDALONE as $root => $bag) {
            if ($is($class, $root)) {
                return self::standalone($class, $is, $bag);
            }
        }

        if (! $is($class, Component::class)) {
            return null;
        }

        $names = self::BASE;

        foreach (self::EXTRAS as $root => $extras) {
            if ($is($class, $root)) {
                $names = [...$names, ...$extras];
            }
        }

        return $names;
    }

    /**
     * @param  callable(string, string): bool  $is
     * @param  array<string, string>  $bag
     * @return array<string, string>
     */
    private static function standalone(string $class, callable $is, array $bag): array
    {
        $names = [];

        foreach (self::STANDALONE as $root => $rootBag) {
            if ($is($class, $root)) {
                $names = [...$names, ...$rootBag];
            }
        }

        return [...$bag, ...$names];
    }
}
