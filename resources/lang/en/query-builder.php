<?php

declare(strict_types=1);

/*
 * ADR-0054. The query builder's chrome and its operator vocabulary.
 *
 * Every operator carries two labels, one per direction, because the inverse is
 * an option of the same select rather than a separate control. The wording is
 * Filament v5's (packages/query-builder/resources/lang/en/query-builder.php,
 * v5.7.6), including the readings that surprise: "Is minimum" inverts to "Is
 * less than", not to "Is not minimum".
 */

return [
    'label' => 'Query builder',

    'add_rule' => 'Add rule',
    'add_group' => 'Add rule group',
    'remove_rule' => 'Remove rule :position',
    'remove_group' => 'Remove group :position',
    'constraint_picker' => 'Choose an attribute',
    'operator_label' => 'Condition',
    'empty' => 'No rules yet.',
    'and' => 'And',
    'or' => 'Or',
    'group' => 'Rule group',
    'rule' => 'Rule :position',
    'max_rules_reached' => 'This query builder allows at most :count rules.',

    'is_filled' => [
        'label' => 'Is filled',
        'inverse_label' => 'Is blank',
    ],

    'text' => [
        'contains' => ['label' => 'Contains', 'inverse_label' => 'Does not contain'],
        'starts_with' => ['label' => 'Starts with', 'inverse_label' => 'Does not start with'],
        'ends_with' => ['label' => 'Ends with', 'inverse_label' => 'Does not end with'],
        'equals' => ['label' => 'Equals', 'inverse_label' => 'Does not equal'],
    ],

    'number' => [
        'is_min' => ['label' => 'Is minimum', 'inverse_label' => 'Is less than'],
        'is_max' => ['label' => 'Is maximum', 'inverse_label' => 'Is greater than'],
        'equals' => ['label' => 'Equals', 'inverse_label' => 'Does not equal'],
    ],

    'boolean' => [
        'is_true' => ['label' => 'Is true', 'inverse_label' => 'Is false'],
    ],

    'date' => [
        'is_after' => ['label' => 'Is after', 'inverse_label' => 'Is not after'],
        'is_before' => ['label' => 'Is before', 'inverse_label' => 'Is not before'],
        'is_date' => ['label' => 'Is date', 'inverse_label' => 'Is not date'],
        'is_month' => ['label' => 'Is month', 'inverse_label' => 'Is not month'],
        'is_year' => ['label' => 'Is year', 'inverse_label' => 'Is not year'],
    ],

    'select' => [
        'is' => ['label' => 'Is', 'inverse_label' => 'Is not'],
    ],
];
