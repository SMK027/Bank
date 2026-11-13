<?php

use App\Http\Middleware\EnsureAuthenticated;
use App\Http\Middleware\EnsureModerator;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as BaseValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // L'application est servie derrière Traefik / nginx.
        $middleware->trustProxies(at: '*');

        $middleware->append(SecurityHeaders::class);

        // Les contrôleurs historiques traitent eux-mêmes les champs (trim,
        // chaînes vides) : on conserve les valeurs telles que soumises.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $middleware->web(replace: [BaseValidateCsrfToken::class => ValidateCsrfToken::class]);

        $middleware->alias([
            'bank.auth' => EnsureAuthenticated::class,
            'moderator' => EnsureModerator::class,
        ]);

        // Les redirections « invité » / « connecté » de Laravel ne sont pas
        // utilisées : EnsureAuthenticated gère ce cas avec un message flash.
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Jeton CSRF invalide ou expiré : retour au formulaire avec un message.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Token de sécurité invalide.'], 403);
            }
            session()->put('flash', ['type' => 'danger', 'message' => 'Token de sécurité invalide. Veuillez réessayer.']);

            return redirect()->back();
        });
    })->create();
