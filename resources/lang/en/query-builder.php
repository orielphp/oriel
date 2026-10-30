<?php

declare(strict_types=1);

/*
 * The query builder's chrome and its operator vocabulary.
 *
 * Every operator carries two labels, one per direction, because the inverse is an option of the
 * same select rather than a separate control. The wording is v5's, including the readings that
 * surprise: "Is minimum" inverts to "Is less than", not to "Is not minimum".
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
    /*
     * A rule whose required setting is still blank never reaches the wire, because the boundary
     * refuses a tree whose settings are not exactly the declared set. The reader is told, since
     * dropping the rule silently would be the client-side twin of the widening the boundary exists
     * to refuse.
     *
     * Interpolated rather than pluralised, matching `tables.selected_count` (":count selected")
     * and `resources.bulk_deleted` ("Deleted :count records"): the count is only known on the
     * client, and no locale-aware plural engine ships there, so a `trans_choice` string would
     * arrive as an unresolved "{1} ...|[2,*] ..." literal.
     */
    'incomplete_rules' => ':count incomplete rules are not applied.',
    'incomplete_rule' => 'Incomplete',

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

        /*
         * The four aggregate labels, word for word from v5, plus `any`, which v5 reaches by leaving
         * its select blank and never labels. Naming it matters: blank silently changes the question
         * from "the sum satisfies this" to "at least one related row satisfies this".
         */
        'aggregates' => [
            'any' => 'Any one of',
            'sum' => 'Sum',
            'avg' => 'Average',
            'max' => 'Max',
            'min' => 'Min',
        ],
    ],

    /*
     * The relationship family. v5's own wording, including the readings that surprise: "Has
     * minimum" inverts to "Has less than", and `equals` reads simply "Has" / "Does not have".
     *
     * The picker carries four labels rather than two because the wording differs by cardinality as
     * well as by direction: a to-one relation reads "Is" / "Is not" and a to-many reads "Contains"
     * / "Does not contain". One flag picks the pair here.
     */
    'relationship' => [
        'has_min' => ['label' => 'Has minimum', 'inverse_label' => 'Has less than'],
        'has_max' => ['label' => 'Has maximum', 'inverse_label' => 'Has more than'],
        'equals' => ['label' => 'Has', 'inverse_label' => 'Does not have'],
        'is_empty' => ['label' => 'Is empty', 'inverse_label' => 'Is not empty'],
        'is_related_to' => ['label' => 'Is', 'inverse_label' => 'Is not'],
        'contains' => ['label' => 'Contains', 'inverse_label' => 'Does not contain'],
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

        /*
         * Oriel's own labels, chosen to read beside the absolute pair: "(preset)" for a NAMED
         * window (`past_month`, `today`, ...), "(custom)" for the tense/value/unit group v5 calls
         * "Custom".
         */
        'is_after_relative' => ['label' => 'Is after (preset)', 'inverse_label' => 'Is not after (preset)'],
        'is_after_offset' => ['label' => 'Is after (custom)', 'inverse_label' => 'Is not after (custom)'],
        'is_before_relative' => ['label' => 'Is before (preset)', 'inverse_label' => 'Is not before (preset)'],
        'is_before_offset' => ['label' => 'Is before (custom)', 'inverse_label' => 'Is not before (custom)'],

        // Verbatim from v5.
        'units' => [
            'second' => 'Seconds',
            'minute' => 'Minutes',
            'hour' => 'Hours',
            'day' => 'Days',
            'week' => 'Weeks',
            'month' => 'Months',
            'quarter' => 'Quarters',
            'year' => 'Years',
        ],

        // Verbatim from v5, minus `custom` (covered by isAfterOffset/isBeforeOffset).
        'presets' => [
            'past_decade' => 'Past decade',
            'past_5_years' => 'Past 5 years',
            'past_2_years' => 'Past 2 years',
            'past_year' => 'Past year',
            'past_6_months' => 'Past 6 months',
            'past_quarter' => 'Past quarter',
            'past_month' => 'Past month',
            'past_2_weeks' => 'Past 2 weeks',
            'past_week' => 'Past week',
            'past_hour' => 'Past hour',
            'past_minute' => 'Past minute',
            'this_decade' => 'This decade',
            'this_year' => 'This year',
            'this_quarter' => 'This quarter',
            'this_month' => 'This month',
            'today' => 'Today',
            'this_hour' => 'This hour',
            'this_minute' => 'This minute',
            'next_minute' => 'Next minute',
            'next_hour' => 'Next hour',
            'next_week' => 'Next week',
            'next_2_weeks' => 'Next 2 weeks',
            'next_month' => 'Next month',
            'next_quarter' => 'Next quarter',
            'next_6_months' => 'Next 6 months',
            'next_year' => 'Next year',
            'next_2_years' => 'Next 2 years',
            'next_5_years' => 'Next 5 years',
            'next_decade' => 'Next decade',
        ],

        // Verbatim from v5.
        'tenses' => [
            'past' => 'Past',
            'future' => 'Future',
        ],
    ],

    'select' => [
        'is' => ['label' => 'Is', 'inverse_label' => 'Is not'],
    ],
];
