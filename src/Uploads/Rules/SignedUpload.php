<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Oriel\Oriel\Uploads\Upload;

/**
 * The rule an application puts on a FileUpload field's key in its own FormRequest. The application
 * still owns validation and writes this beside its other rules; the field does not declare it and
 * the wire does not carry it.
 *
 * An upload has two validation sites checking different things. The application's upload endpoint
 * validates the file (`file`, `mimes`, `max`, `dimensions`) before storing a byte. The form
 * request validates the token, with this rule: by submit time the file is stored and checked, and
 * the submit must prove this reader was given this token for this field.
 *
 * Writing `file` or `mimes` on the form's own key is the mistake to avoid: the submitted value is
 * a string, so every file rule fails, and dropping the rule to "fix" that leaves the field
 * accepting any string.
 */
final readonly class SignedUpload implements ValidationRule
{
    /**
     * @param  string|null  $binding  what the endpoint bound the token to, when not the field's own
     *                                name (an import action binds its own key)
     */
    public function __construct(private ?string $binding = null) {}

    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // An empty field is not an invalid one: whether an upload may be empty is `required`'s
        // question, as for every field. This rule claims only that a value, if present, was handed
        // to the reader for this field. It is not implicit: Laravel's
        // isNotNullIfMarkedAsNullable() short-circuits for an implicit rule, so `nullable` would
        // stop applying and an optional upload would fail on every empty submit.
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('oriel::validation.upload_invalid')->translate([
                'attribute' => $attribute,
            ]);

            return;
        }

        if (Upload::verify($value, $this->binding ?? $attribute) === null) {
            $fail('oriel::validation.upload_invalid')->translate([
                'attribute' => $attribute,
            ]);
        }
    }
}
