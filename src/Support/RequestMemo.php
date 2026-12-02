<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use WeakMap;

/**
 * One answer for a request and a reader. A builder can outlive the request that built it (a test, a
 * worker), so the answer is keyed by the Request object and held only while that request lives, and
 * it is served to the same signed in user only: a request that changes user mid way asks again.
 * An `$input` the answer was computed from is part of the key too, compared strictly, so one slot
 * serves a repeated ask and a changed input asks again. `forget()` drops it when what it was
 * computed from changes.
 *
 * @internal
 */
final class RequestMemo
{
    /** @var WeakMap<Request, array{0: Authenticatable|null, 1: mixed, 2: mixed}> */
    private WeakMap $answers;

    public function __construct()
    {
        $this->answers = new WeakMap;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(Closure $compute, mixed $input = null, ?Request $request = null): mixed
    {
        $request ??= request();
        $user = auth()->user();
        $held = $this->answers[$request] ?? null;

        if ($held === null || $held[0] !== $user || $held[1] !== $input) {
            $held = [$user, $input, $compute()];
            $this->answers[$request] = $held;
        }

        /** @var T */
        return $held[2];
    }

    /**
     * What a per record answer was computed from: the record, and for a model its attributes as
     * they stand, so a model changed between two asks in one request is asked again.
     *
     * @return array{0: mixed, 1: array<string, mixed>|null}
     */
    public static function subject(mixed $record): array
    {
        return [$record, $record instanceof Model ? $record->getAttributes() : null];
    }

    public function forget(): void
    {
        $this->answers = new WeakMap;
    }
}
