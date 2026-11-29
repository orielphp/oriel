<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/** v5's redirect after an action Oriel calls (`Filament\Actions\Concerns\CanRedirect`, ADR-0170). */
trait CanRedirect
{
    private string|Closure|null $successRedirectUrl = null;

    private string|Closure|null $failureRedirectUrl = null;

    public function successRedirectUrl(string|Closure|null $url): static
    {
        $this->successRedirectUrl = $url;

        return $this;
    }

    public function failureRedirectUrl(string|Closure|null $url): static
    {
        $this->failureRedirectUrl = $url;

        return $this;
    }

    /**
     * @internal
     *
     * @param  array<string, mixed>  $named
     */
    public function resolveSuccessRedirectUrl(array $named = []): ?string
    {
        $url = $this->evaluate($this->successRedirectUrl, $named);

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @internal
     *
     * @param  array<string, mixed>  $named
     */
    public function resolveFailureRedirectUrl(array $named = []): ?string
    {
        $url = $this->evaluate($this->failureRedirectUrl, $named);

        return is_string($url) && $url !== '' ? $url : null;
    }
}
