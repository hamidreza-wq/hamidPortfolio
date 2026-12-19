<?php

use App\Http\Middleware\EnforceAdminIdleTimeout;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\RecordPageView;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Alerts;
use App\Services\Seo\SeoRedirects;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'admin.permission' => EnsureAdminPermission::class,
            'admin.idle' => EnforceAdminIdleTimeout::class,
            'record.pageview' => RecordPageView::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Redirects from SEO > Redirects. Only an address that would otherwise be
        // "not found" is redirected, so a rule can never hide a live page.
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            return SeoRedirects::respond($request);
        });
        // Tell administrators about unexpected server errors and failed scheduled tasks. Only the
        // error type and place are shown; the message stays in the server log. Repeats are grouped
        // for an hour.
        $exceptions->report(function (Throwable $exception): void {
            app(Alerts::class)->siteError($exception);
        });
    })->create();
