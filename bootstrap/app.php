<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware) {
        if (getenv('RENDER') === 'true') {
            $middleware->trustProxies(at: '*', headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO);
        }
        $middleware->encryptCookies(except: ['dw_language']);
        $middleware->web(append: [
            \App\Http\Middleware\CheckWebSession::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->redirectGuestsTo('/');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions()
    ->create();
