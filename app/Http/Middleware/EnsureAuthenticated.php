<?php

namespace App\Http\Middleware;

use App\Repositories\UserRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige une session authentifiée et applique en temps réel les suspensions
 * et bannissements (statut relu en base au plus toutes les 60 s).
 */
class EnsureAuthenticated
{
    private const STATUS_TTL = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            if ($request->ajax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                return response()->json(['success' => false, 'message' => 'Authentification requise.'], 401);
            }
            session()->put('flash', ['type' => 'danger', 'message' => 'Vous devez être connecté.']);

            return redirect('/login');
        }

        if ($response = $this->enforceStatus($request)) {
            return $response;
        }

        // Date de naissance obligatoire pour les comptes créés avant son introduction.
        if (session('birth_date_missing') && ! $request->is('profile/birth-date', 'logout')) {
            return redirect('/profile/birth-date');
        }

        return $next($request);
    }

    private function enforceStatus(Request $request): ?Response
    {
        $now = time();
        if ($now - (int) session('status_checked_at', 0) < self::STATUS_TTL) {
            return null;
        }
        session()->put('status_checked_at', $now);

        $users = new UserRepository();
        $user  = $users->find((int) Auth::id());
        if (! $user) {
            return null;
        }

        $status = $user['status'] ?? 'active';

        // Levée automatique d'une suspension expirée.
        if ($status === 'suspended' && ! empty($user['suspended_until']) && strtotime($user['suspended_until']) < $now) {
            $users->activate((int) $user['id']);
            $status = 'active';
        }

        $message = match ($status) {
            'suspended' => 'Votre compte a été suspendu'
                .(! empty($user['suspended_until'])
                    ? ' jusqu\'au '.(\DateTime::createFromFormat('Y-m-d H:i:s', $user['suspended_until'])?->format('d/m/Y') ?? $user['suspended_until'])
                    : '')
                .'.',
            'banned' => 'Votre compte a été banni de la plateforme.',
            default  => null,
        };

        if ($message === null) {
            return null;
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        session()->put('flash', ['type' => 'danger', 'message' => $message]);

        return redirect('/login');
    }
}
