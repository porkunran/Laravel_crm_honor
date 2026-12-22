<?php

use App\Domain\Support\RequestReference;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\EnsureAccountIsReady;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], __DIR__.'/../routes/webhooks.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, EnforceIdleTimeout::class]);
        $middleware->alias(['ready' => EnsureAccountIsReady::class]);
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->context(fn () => ['reference' => app(RequestReference::class)->value()]);

        // A redirect to the sign-in page would throw away a half-filled form, so Livewire
        // gets a plain 401 and the page shows the "Sign in again" banner instead.
        $exceptions->render(fn (AuthenticationException $exception, Request $request) => $request->hasHeader('X-Livewire')
            ? response('', 401)
            : null);

        $exceptions->respond(function (Response $response): Response {
            if ($response->getStatusCode() >= 500) {
                $response->headers->set('X-Error-Reference', app(RequestReference::class)->value());
            }

            return $response;
        });
    })->create();
