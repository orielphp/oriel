<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Oriel\Oriel\Uploads\Upload;

/**
 * The rule an application puts on a FileUpload field's key in its own
 * FormRequest (ADR-0042 U3).
 *
 * ADR-0005 is unchanged by this and worth restating, because a rule shipped in
 * the package looks at first glance like the schema-declared validation ADR-0005
 * refused: the application still owns validation, and this rule still lives in
 * the application's FormRequest, written by the author beside every other rule.
 * What it is not is a rule the FIELD declares and the wire carries.
 *
 * There are two validation sites for an upload and they check different things,
 * which is the part an author gets wrong:
 *
 * - The application's UPLOAD ENDPOINT validates the FILE — `file`, `mimes`,
 *   `max`, `dimensions` — and it does so BEFORE storing a byte.
 * - The application's FORM REQUEST validates the TOKEN, with this rule. By the
 *   time a form submits, the file is long since stored and checked; what the
 *   submit has to prove is that this reader was given this token for this field.
 *
 * Writing `file` or `mimes` on the form's own key instead is the mistake this
 * docblock exists to prevent: the submitted value is a string, so every file
 * rule fails, and an author who "fixes" that by dropping the rule entirely has
 * left the field accepting any string at all.
 */
final class SignedUpload implements ValidationRule
{
    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // An empty field is not an invalid one. Whether an upload may be left
        // empty is `required`'s question, exactly as it is for every other
        // field (ADR-0005), and answering it here would make an optional upload
        // impossible to leave alone. This rule's only claim is narrower: IF
        // there is a value, the reader was handed it for this field.
        //
        // Making the rule implicit was tried and reverted. Laravel's
        // isNotNullIfMarkedAsNullable() short-circuits for an implicit rule, so
        // `nullable` stops applying and an optional upload fails on every submit
        // that leaves it empty.
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('oriel::validation.upload_invalid')->translate([
                'attribute' => $attribute,
            ]);

            return;
        }

        if (Upload::verify($value, $attribute) === null) {
            $fail('oriel::validation.upload_invalid')->translate([
                'attribute' => $attribute,
            ]);
        }
    }
}
