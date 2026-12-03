<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // global middleware
        $middleware->append(\Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode::class);
        $middleware->append(\App\Http\Middleware\TrustProxies::class);

        // groups
        $middleware->appendToGroup('web', [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
        $middleware->appendToGroup('api', [
            'throttle:60,1',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        // aliases
        $middleware->alias(['auth' => \Illuminate\Auth\Middleware\Authenticate::class]);
        $middleware->alias(['auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class]);
        $middleware->alias(['bindings' => \Illuminate\Routing\Middleware\SubstituteBindings::class]);
        $middleware->alias(['can' => \Illuminate\Auth\Middleware\Authorize::class]);
        $middleware->alias(['guest' => \App\Http\Middleware\RedirectIfAuthenticated::class]);
        $middleware->alias(['throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class]);
        $middleware->alias(['admin.only' => \App\Http\Middleware\AdminOnly::class]);

    })
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('cronmon:checkjobs')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('cronmon:truncatepings')->weekly();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (\Throwable $e){
            app('sneaker')->captureException($e);
        });
    })->create();
