<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The one answer to a write that navigates nowhere (a cell edit, a reorder), as the response the
 * reader's request receives. An inline `oriel` bag carries the toast and effects because no Inertia
 * response exists for the session flash to ride (ADR-0033 amendment of 2026-12-02).
 *
 * @internal
 */
final class WriteResponse
{
    /**
     * @param  array<string, mixed>  $body
     * @param  list<Notification|Effect>  $with
     */
    public static function accepted(array $body, array $with): JsonResponse
    {
        $body = [...$body, ...self::bag($with)];

        return response()->json($body === [] ? new stdClass : $body);
    }

    public static function invalid(ValidationException $exception, string $title, string $fallbackBody): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'errors' => $exception->errors(),
            ...self::bag([Notification::make()->title($title)->body($exception->validator->errors()->first() ?: $fallbackBody)->danger()]),
        ], 422);
    }

    /**
     * A refusal answers the status it asks for, as Laravel's handler reads it (Response::denyWithStatus(),
     * denyAsNotFound()), else 403, with the toast. A 404 is thrown so the handler answers it as it
     * answers a record that is not there (the model's own message when one is at hand), and no toast
     * tells the two apart.
     */
    public static function forbidden(AuthorizationException $exception, mixed $record = null): JsonResponse
    {
        $status = $exception->status() ?? 403;

        if ($status === 404) {
            /** @var int|string $key */
            $key = $record instanceof Model ? $record->getKey() : '';

            throw $record instanceof Model ? (new ModelNotFoundException)->setModel($record::class, $key) : new NotFoundHttpException;
        }

        $body = $exception->getMessage() ?: __('oriel::tables.write_forbidden_body');

        return response()->json([
            'message' => $body,
            ...self::bag([Notification::make()->title(__('oriel::tables.write_forbidden_title'))->body($body)->danger()]),
        ], $status >= 400 ? $status : 403);
    }

    /**
     * @param  list<Notification|Effect>  $with
     * @return array{}|array{oriel: array<string, list<array<string, mixed>>>}
     */
    private static function bag(array $with): array
    {
        $bag = [];

        foreach ($with as $item) {
            $bag[$item instanceof Notification ? 'notifications' : 'effects'][] = $item->toArray();
        }

        return $bag === [] ? [] : ['oriel' => $bag];
    }
}
