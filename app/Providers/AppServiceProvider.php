<?php

namespace App\Providers;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Message flash : lu (et retiré de la session) au premier rendu d'une
        // page, y compris lorsqu'il a été posé pendant la requête courante.
        // Les gabarits d'e-mail sont exclus pour ne pas le consommer.
        View::composer('*', function ($view) {
            static $flash = false;

            if (str_starts_with($view->name(), 'mail.') || $view->offsetExists('flash')) {
                return;
            }
            if ($flash === false) {
                $flash = session()->pull('flash');
            }
            $view->with('flash', $flash);
        });
    }
}
