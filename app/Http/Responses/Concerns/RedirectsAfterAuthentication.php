<?php

namespace App\Http\Responses\Concerns;

trait RedirectsAfterAuthentication
{
    /**
     * Resolve the path to redirect to after authentication.
     */
    protected function redirectPath(string $redirect): string
    {
        return $redirect;
    }
}
