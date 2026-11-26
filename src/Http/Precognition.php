<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A live field's validation on a write route, answered as Laravel's HandlePrecognitiveRequests
 * answers it, and never written. Oriel's write routes exclude that middleware: its dispatcher
 * answers success without running a handler, and these handlers resolve their FormRequest inside.
 */
final class Precognition
{
    /** @param  Closure(): mixed  $validate  throws for the asked-for keys, as a FormRequest resolved now does */
    public static function answer(Request $request, Closure $validate): SymfonyResponse
    {
        $request->attributes->set('precognitive', true);
        $headers = ['Precognition' => 'true', 'Vary' => 'Precognition'];

        try {
            $validate();
        } catch (ValidationException $exception) {
            return new JsonResponse(['message' => $exception->getMessage(), 'errors' => $exception->errors()], $exception->status, $headers);
        } catch (HttpException $exception) {
            // A FormRequest that passes a Validate-Only request aborts 204 itself, carrying only
            // Precognition-Success; the client discards an answer without the Precognition header.
            if ($exception->getStatusCode() !== 204) {
                throw $exception;
            }
        }

        return new Response(status: 204, headers: [...$headers, 'Precognition-Success' => 'true']);
    }
}
