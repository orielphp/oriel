<?php

declare(strict_types=1);

return [
    // The SignedUpload rule's message. Deliberately says nothing about WHY the
    // token failed: forged, expired, and bound-to-another-field are the same
    // sentence to the reader, and distinguishing them out loud would tell a
    // prober which of the three they had managed.
    'upload_invalid' => 'The :attribute upload is no longer valid. Upload the file again.',
];
