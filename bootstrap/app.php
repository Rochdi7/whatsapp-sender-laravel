<?php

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
        // All campaign-control endpoints accept JSON POSTs from the Blade UI.
        // The app is local-only (drives WhatsApp Desktop on this machine) so
        // CSRF adds friction without benefit. Exclude the campaign routes.
        $middleware->validateCsrfTokens(except: [
            'start', 'pause', 'resume', 'stop',
            'resume-campaign', 'delete-campaign',
            'debug/test-send',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
