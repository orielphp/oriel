<?php

declare(strict_types=1);

return [
    // The SignedUpload rule's message. Deliberately says nothing about WHY the
    // token failed: forged, expired, and bound-to-another-field are the same
    // sentence to the reader, and distinguishing them out loud would tell a
    // prober which of the three they had managed.
    'upload_invalid' => 'The :attribute upload is no longer valid. Upload the file again.',

    // A stepped slider's value that noUiSlider cannot land on: steps are counted from the minimum,
    // not from zero.
    'slider_step' => 'The :attribute field must be :min plus a whole number of steps of :step.',

    'slider_min_difference' => 'The :attribute handles must be at least :min apart.',
    'slider_max_difference' => 'The :attribute handles must be at most :max apart.',

    // A builder block's own maxItems(), counted across the builder.
    'builder_block_max' => 'The :attribute field must not have more than :max :block blocks.',

    // distinct() on a boolean field in a repeater item, v5's two sentences.
    'distinct' => [
        'must_be_selected' => 'At least one :attribute field must be selected.',
        'only_one_must_be_selected' => 'Only one :attribute field must be selected.',
    ],
];
