<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Illuminate\Foundation\Http\FormRequest;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;

/**
 * ComposesSchemaValidation with the base class already chosen, for a request with no other parent
 * to keep.
 */
abstract class SchemaFormRequest extends FormRequest
{
    use ComposesSchemaValidation;
}
