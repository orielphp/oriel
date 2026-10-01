<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * v5's default for a resource action: the model's policy answers the ability when it declares that
 * method, and nothing is asked when there is no policy or the policy lacks the method.
 */
final class PolicyCheck
{
    /**
     * @param  Model|class-string<Model>  $subject  the record, or the model class for an ability with no record
     */
    public static function authorize(string $ability, Model|string $subject): void
    {
        $policy = Gate::getPolicyFor($subject);

        if (! is_object($policy) || ! method_exists($policy, $ability)) {
            return;
        }

        Gate::inspect($ability, [$subject])->authorize();
    }
}
