<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureAccountActive::class,
            'role' => EnsureRole::class,
            'subscription' => \App\Http\Middleware\EnforceSubscription::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // V11-F93: Laravel keeps rendering 403/404/422/… through resources/views/errors/*.blade.php
        // (HTML) and as JSON for API/AJAX requests (expectsJson) — no change to auth or validation.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'new_password', 'new_password_confirmation', 'code', 'owner_password', 'owner_password_confirmation']);

        // 419 (expired session / CSRF): CSRF stays fully enforced. For an ordinary form post we send the
        // user back to the same page with a clear message and their non-secret inputs restored, instead
        // of a dead end. JSON requests keep Laravel's JSON 419 response.
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            // Callbacks may receive the original TokenMismatchException or its converted 419 HttpException.
            $is419 = $e instanceof \Illuminate\Session\TokenMismatchException
                || ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() === 419);
            if (!$is419 || $request->expectsJson() || $request->isMethod('GET')) return null;
            $previous = (string) $request->headers->get('referer', '');
            // A relative referer ("/form") is same-origin by definition; "//host" is not relative.
            if (str_starts_with($previous, '/') && !str_starts_with($previous, '//')) $previous = $request->getSchemeAndHttpHost().$previous;
            $sameHost = $previous !== '' && parse_url($previous, PHP_URL_HOST) === $request->getHost();
            if (!$sameHost || rtrim($previous, '/') === rtrim($request->fullUrl(), '/')) return null;
            $safe = collect($request->except(['_token', '_method', 'current_password', 'password', 'password_confirmation', 'new_password',
                'new_password_confirmation', 'code', 'owner_password', 'owner_password_confirmation', 'idempotency_key']))
                ->reject(fn ($v) => $v instanceof \Illuminate\Http\UploadedFile)->all();
            return redirect()->to($previous)->withInput($safe)
                ->withErrors(['_session' => 'انتهت صلاحية الصفحة لحمايتك. راجع البيانات (أُعيدت تعبئتها) ثم أعد الإرسال، وسجّل الدخول إن طُلب منك.']);
        });
    })->create();
