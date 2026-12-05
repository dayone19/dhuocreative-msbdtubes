<?php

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

    //setelah logout gabisa masuk halaman setelan login
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'prevent.back' => \App\Http\Middleware\PreventBackHistory::class,
            'db.role' => \App\Http\Middleware\SetDatabaseConnection::class,
        ]);
    })
    
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })

    ->create();