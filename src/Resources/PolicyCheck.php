<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use ReflectionMethod;

/**
 * v5's default for a resource action: the model's policy answers the ability when it declares that
 * method. With no policy, or a policy without the method, nothing is asked beyond what v5 still
 * asks there, a `Gate::before()` callback that refuses.
 */
final class PolicyCheck
{
    /**
     * @param  Model|class-string<Model>  $subject  the record, or the model class for an ability with no record
     */
    public static function authorize(string $ability, Model|string $subject): void
    {
        $policy = Gate::getPolicyFor($subject);

        if (is_object($policy) && method_exists($policy, $ability)) {
            Gate::inspect($ability, [$subject])->authorize();

            return;
        }

        self::authorizeBeforeCallbacks($ability, $subject);
    }

    /**
     * @param  Model|class-string<Model>  $subject
     */
    public static function allows(string $ability, Model|string $subject): bool
    {
        try {
            self::authorize($ability, $subject);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }

    /**
     * Laravel exposes no public way to ask only the before callbacks, and v5 reads the protected
     * method too. A guard test pins that it still exists.
     *
     * @param  Model|class-string<Model>  $subject
     */
    private static function authorizeBeforeCallbacks(string $ability, Model|string $subject): void
    {
        $user = auth()->user();
        $gate = Gate::forUser($user);

        $result = (new ReflectionMethod($gate, 'callBeforeCallbacks'))->invoke($gate, $user, $ability, [$subject]);

        match (true) {
            $result === false => throw new AuthorizationException,
            $result instanceof Response => $result->authorize(),
            default => null,
        };
    }
}
