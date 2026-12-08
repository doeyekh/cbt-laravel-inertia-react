<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureGuruAccessIsLimited;
use App\Http\Middleware\EnsureStudentIsAuthenticated;
use App\Http\Middleware\EnsureUserCanAccessLeger;
use App\Http\Middleware\EnsureUserCanAccessMonitoring;
use App\Http\Middleware\EnsureUserCanAccessReports;
use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Http\Middleware\EnsureUserIsSchoolAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'auth' => Authenticate::class,
            'administrator' => EnsureUserIsAdministrator::class,
            'school-admin' => EnsureUserIsSchoolAdmin::class,
            'student.auth' => EnsureStudentIsAuthenticated::class,
            'guru.access' => EnsureGuruAccessIsLimited::class,
            'monitoring.access' => EnsureUserCanAccessMonitoring::class,
            'reports' => EnsureUserCanAccessReports::class,
            'leger' => EnsureUserCanAccessLeger::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
