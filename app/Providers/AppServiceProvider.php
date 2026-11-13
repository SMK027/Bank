<?php

namespace App\Providers;

use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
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
        $this->relaxWarningsInProduction();

        // Les dates sont écrites en heure locale (Europe/Paris) par PHP, mais le
        // serveur MariaDB peut être en UTC : NOW(), CURDATE() et les valeurs par
        // défaut des colonnes divergeaient alors d'une à deux heures. On aligne
        // la session SQL sur le décalage courant de PHP (heure d'été comprise).
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if (in_array($event->connection->getDriverName(), ['mysql', 'mariadb'], true)) {
                $event->connection->statement('SET time_zone = ?', [(new \DateTimeImmutable())->format('P')]);
            }
        });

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

    /**
     * Laravel transforme tout avertissement PHP (clé de tableau absente…) en
     * exception. L'application historique tolérait ces avertissements : en
     * production, ils sont journalisés sans interrompre la requête. En local et
     * en test, le comportement strict de Laravel est conservé pour les repérer.
     */
    private function relaxWarningsInProduction(): void
    {
        if (! $this->app->isProduction()) {
            return;
        }

        $laravelHandler = set_error_handler(null);

        set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use ($laravelHandler) {
            if (in_array($level, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE], true)) {
                if (error_reporting() & $level) {
                    Log::warning($message, ['file' => $file, 'line' => $line]);
                }

                return true;
            }

            return $laravelHandler ? $laravelHandler($level, $message, $file, $line) : false;
        });
    }
}
