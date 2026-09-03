<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Illuminate\Foundation\Http\FormRequest;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;

/**
 * A FormRequest that composes its form's declared rules (ADR-0073): extend it,
 * name the form in schema(), and put the request's own word in ownRules(),
 * ownAttributes() and ownMessages(). It is the trait `ComposesSchemaValidation`
 * with the base class already chosen, for a request that has no other parent to
 * keep; a request that does keeps its parent and uses the trait directly.
 */
abstract class SchemaFormRequest extends FormRequest
{
    use ComposesSchemaValidation;
}
