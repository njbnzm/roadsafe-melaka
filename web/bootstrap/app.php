<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use App\Support\Databases;
use App\Support\HubException;
use Illuminate\Database\QueryException;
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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->web(append: [EnsureActiveAccount::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->homeRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A member's database being offline is the most likely failure in this project,
        // so say which one instead of showing a generic 500 page.
        $exceptions->render(function (QueryException $e, Request $request) {
            if (! Databases::isConnectionError($e)) {
                return null;
            }

            return response()->view('errors.database', [
                'database' => Databases::label($e->getConnectionName()),
            ], 503);
        });
        // A laptop database reached through the Hub API did not answer.
        $exceptions->render(function (HubException $e, Request $request) {
            report($e);

            return response()->view('errors.database', ['database' => Databases::label($e->source)], 503);
        });
    })->create();
