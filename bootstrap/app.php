<?php

use App\Http\Middleware\EnsureClubContext;
use App\Http\Middleware\EnsureClubModule;
use App\Http\Middleware\EnsureClubUsagePeriod;
use App\Http\Middleware\EnsureFamilyAccess;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordClubActivityTrail;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Coolify / reverse proxy terminates TLS; without this, asset URLs stay http:// → blank page.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureFamilyAccess::class,
            EnsureClubUsagePeriod::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'club' => EnsureClubContext::class,
            'club.module' => EnsureClubModule::class,
            'club.activity' => RecordClubActivityTrail::class,
            'platform' => EnsurePlatformAdmin::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
