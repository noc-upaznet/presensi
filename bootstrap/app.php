<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Http\RedirectResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            // 'tokenauth' => \App\Http\Middleware\TokenAuth::class,
            'password.expired' => \App\Http\Middleware\CheckPasswordExpired::class,
            'session.expired' => \App\Http\Middleware\expiredSession::class,
            'check.payroll' => \App\Http\Middleware\PermissionPage::class,
            'check.data-karyawan' => \App\Http\Middleware\PermissionPage::class,
            'check.manage-jadwal' => \App\Http\Middleware\PermissionPage::class,
            'check.manage-user' => \App\Http\Middleware\PermissionPage::class,
            'check.dashboard-view' => \App\Http\Middleware\PermissionPage::class,
            'check.kasbon-view' => \App\Http\Middleware\PermissionPage::class,
            'api.token' => \App\Http\Middleware\ApiTokenAuth::class,
            'mcp.token' => \App\Http\Middleware\VerifyMcpToken::class,
        ]);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // $exceptions->renderable(function (TokenMismatchException $e, $request) {
        //     return response()->view('errors.419', [], 419);
        // });
    })->create();
