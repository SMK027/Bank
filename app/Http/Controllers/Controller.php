<?php

namespace App\Http\Controllers;

use App\Repositories\FeatureFlagRepository;
use App\Repositories\SupervisorRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;

/**
 * Contrôleur de base.
 *
 * L'authentification, le statut du compte et le rôle modérateur sont vérifiés
 * par les middlewares déclarés dans routes/web.php. Ce contrôleur fournit les
 * interruptions de flux (redirection, JSON) utilisables depuis n'importe quelle
 * méthode, et les contrôles contextuels : feature flags et validation
 * superviseur.
 */
abstract class Controller
{
    public const ACCOUNT_CONTROL_SESSION_KEY = 'moderator_account_control';

    public const ACCOUNT_CONTROL_STEPUP_KEY = 'moderation.account_control_stepup';

    /**
     * Rend une vue Blade ('accounts/show' ou 'accounts.show').
     */
    protected function render(string $view, array $data = []): View
    {
        return view(str_replace('/', '.', $view), $data);
    }

    /**
     * Interrompt la requête en rendant une vue (depuis une méthode utilitaire).
     */
    protected function abortWithView(string $view, array $data = [], int $status = 200): never
    {
        throw new HttpResponseException(response($this->render($view, $data), $status));
    }

    /**
     * Interrompt la requête par une redirection.
     */
    protected function redirect(string $url): never
    {
        throw new HttpResponseException(redirect($url));
    }

    /**
     * Interrompt la requête par une réponse JSON.
     */
    protected function json(array $data, int $status = 200): never
    {
        throw new HttpResponseException(
            response()->json($data, $status, [], JSON_UNESCAPED_UNICODE)
        );
    }

    protected function jsonResponse(array $data, int $status = 200): never
    {
        $this->json($data, $status);
    }

    /**
     * Message flash affiché une seule fois, à la prochaine page rendue
     * (y compris la page de la requête courante).
     */
    protected function setFlash(string $type, string $message): void
    {
        session()->put('flash', ['type' => $type, 'message' => $message]);
    }

    protected function isAjax(): bool
    {
        return request()->ajax() || str_contains((string) request()->header('Accept'), 'application/json');
    }

    protected function isModerator(): bool
    {
        return Auth::user()?->global_role === 'moderator';
    }

    /**
     * Identité réellement authentifiée (le modérateur pendant une prise de main).
     */
    protected function getAuthenticatedUserId(): ?int
    {
        $id = Auth::id();

        return $id !== null ? (int) $id : null;
    }

    /**
     * Utilisateur « effectif » : l'utilisateur ciblé pendant une prise de main,
     * hors espace modération.
     */
    protected function getCurrentUserId(): ?int
    {
        return current_user_id();
    }

    protected function getAccountControlContext(): ?array
    {
        $ctx = session(self::ACCOUNT_CONTROL_SESSION_KEY);
        if (! is_array($ctx)) {
            return null;
        }

        foreach (['moderator_user_id', 'target_user_id', 'target_username', 'started_at'] as $key) {
            if (! array_key_exists($key, $ctx)) {
                session()->forget(self::ACCOUNT_CONTROL_SESSION_KEY);

                return null;
            }
        }

        return $ctx;
    }

    protected function isAccountControlActive(): bool
    {
        return $this->getAccountControlContext() !== null;
    }

    /**
     * Données POST nettoyées (trim) pour les clés demandées.
     */
    protected function getPostData(array $keys): array
    {
        $data = [];
        foreach ($keys as $key) {
            $value      = request()->post($key, '');
            $data[$key] = is_string($value) ? trim($value) : ($value ?? '');
        }

        return $data;
    }

    /**
     * Exige qu'une fonctionnalité soit activée.
     *
     * Les modérateurs ne sont jamais bloqués. Un bypass superviseur actif
     * autorise l'accès : conservé à l'affichage (GET), consommé à l'action.
     */
    protected function requireFeature(string $key): void
    {
        if (FeatureFlagRepository::isEnabled($key) || $this->isModerator()) {
            return;
        }

        if (SupervisorRepository::hasBypass($key)) {
            if (! request()->isMethod('GET')) {
                SupervisorRepository::consumeBypass($key);
            }

            return;
        }

        $flag  = FeatureFlagRepository::get($key);
        $label = $flag['label'] ?? $key;

        if ($this->isAjax()) {
            $this->jsonResponse([
                'success'     => false,
                'feature_off' => true,
                'feature_key' => $key,
                'message'     => 'Fonctionnalité « '.$label.' » temporairement indisponible.',
                'bypass_url'  => $this->bypassUrl($key, request()->getRequestUri()),
            ], 503);
        }

        $this->redirect($this->supervisorBypassUrl($key, ttl: 300));
    }

    /**
     * Exige une authentification superviseur ponctuelle pour l'action courante.
     * Le bypass est consommé sur la requête non-GET suivante.
     */
    protected function requireSupervisorValidation(string $key): void
    {
        if (SupervisorRepository::hasBypass($key)) {
            if (! request()->isMethod('GET')) {
                SupervisorRepository::consumeBypass($key);
            }

            return;
        }

        if ($this->isAjax()) {
            $this->jsonResponse([
                'success'    => false,
                'step_up'    => true,
                'message'    => 'Authentification superviseur requise.',
                'bypass_url' => $this->bypassUrl($key, request()->getRequestUri()),
            ], 403);
        }

        $this->setFlash('warning', 'Authentification superviseur requise pour poursuivre.');
        $this->redirect($this->supervisorBypassUrl($key, ttl: 900));
    }

    /**
     * URL d'authentification superviseur pour la requête courante.
     *
     * Pour un POST, les données du formulaire sont conservées en session
     * (durée $ttl) et rejouées automatiquement après authentification.
     */
    public static function supervisorBypassUrl(string $key, int $ttl = 900): string
    {
        $request = request();

        if ($request->isMethod('POST')) {
            $token = bin2hex(random_bytes(16));
            session()->put('bypass_pending_'.$token, [
                'feature'    => $key,
                'action'     => $request->getRequestUri(),
                'data'       => $request->post(),
                'expires_at' => time() + $ttl,
            ]);

            return self::bypassUrl($key, '/supervisor/bypass/replay?pending='.urlencode($token));
        }

        return self::bypassUrl($key, $request->getRequestUri());
    }

    public static function bypassUrl(string $key, string $redirect): string
    {
        return '/supervisor/bypass?feature='.urlencode($key).'&redirect='.urlencode($redirect);
    }
}
