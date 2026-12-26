<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

class CheckWebSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        // Bind the password check only to the identity stored in the web session.
        $user = $request->user();
        $guard = $this->auth->guard('web');

        if (! $user || ! $request->hasSession()
            || (string) $request->session()->get($guard->getName()) !== (string) $user->getAuthIdentifier()) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
