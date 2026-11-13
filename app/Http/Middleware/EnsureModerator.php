<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Controller;
use App\Repositories\SupervisorRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve l'accès aux modérateurs.
 *
 * Pendant une prise de main sur le compte d'un utilisateur, toute opération
 * de modération non-GET exige en plus une authentification superviseur.
 */
class EnsureModerator
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! is_moderator()) {
            session()->put('flash', ['type' => 'danger', 'message' => 'Accès non autorisé.']);

            return redirect('/');
        }

        if (! is_account_control_active() || $request->isMethod('GET') || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $key = Controller::ACCOUNT_CONTROL_STEPUP_KEY;
        if (SupervisorRepository::hasBypass($key)) {
            SupervisorRepository::consumeBypass($key);

            return $next($request);
        }

        if ($request->ajax() || str_contains((string) $request->header('Accept'), 'application/json')) {
            return response()->json([
                'success'    => false,
                'step_up'    => true,
                'message'    => 'Authentification superviseur requise pour cette opération de modération.',
                'bypass_url' => Controller::bypassUrl($key, $request->getRequestUri()),
            ], 403, [], JSON_UNESCAPED_UNICODE);
        }

        session()->put('flash', ['type' => 'warning', 'message' => 'Authentification superviseur requise pour valider cette opération de modération.']);

        return redirect(Controller::supervisorBypassUrl($key, ttl: 900));
    }
}
