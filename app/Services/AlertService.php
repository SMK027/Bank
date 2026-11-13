<?php

namespace App\Services;

use App\Mail\AlertMail;
use App\Repositories\NotificationRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Alertes configurables : notification dans l'application et/ou e-mail,
 * selon les préférences de l'utilisateur (table alert_settings).
 *
 * L'envoi a lieu après validation de la transaction SQL en cours : une
 * opération annulée ne déclenche pas d'alerte, et un échec d'envoi d'e-mail
 * n'interrompt jamais l'opération bancaire.
 */
class AlertService
{
    /** Alertes disponibles et réglages par défaut. */
    public const ALERTS = [
        'low_balance' => [
            'label'       => 'Solde sous le seuil d\'alerte',
            'description' => 'Le seuil se règle sur chaque compte (Modifier le compte).',
            'in_app'      => true, 'email' => false, 'threshold' => false, 'in_app_locked' => true,
        ],
        'large_expense' => [
            'label'       => 'Dépense importante',
            'description' => 'Toute dépense supérieure ou égale au montant choisi.',
            'in_app'      => true, 'email' => false, 'threshold' => true,
        ],
        'transfer_received' => [
            'label'       => 'Virement reçu',
            'description' => 'Un virement d\'une autre personne arrive sur l\'un de vos comptes.',
            'in_app'      => true, 'email' => false, 'threshold' => false,
        ],
        'loan_due' => [
            'label'       => 'Échéance de crédit proche',
            'description' => 'Rappel 3 jours avant le prélèvement d\'une mensualité.',
            'in_app'      => true, 'email' => false, 'threshold' => false,
        ],
    ];

    /** @return array<string, array{in_app: bool, email: bool, threshold: float|null}> */
    public static function settingsFor(int $userId): array
    {
        $rows = DB::table('alert_settings')->where('user_id', $userId)->get()->keyBy('alert_key');
        $out  = [];
        foreach (self::ALERTS as $key => $def) {
            $row = $rows[$key] ?? null;
            $out[$key] = [
                'in_app'    => !empty($def['in_app_locked']) ? true : ($row ? (bool) $row->in_app : $def['in_app']),
                'email'     => $row ? (bool) $row->email : $def['email'],
                'threshold' => $row && $row->threshold !== null ? (float) $row->threshold : null,
            ];
        }
        return $out;
    }

    public static function save(int $userId, array $settings): void
    {
        foreach (self::ALERTS as $key => $def) {
            $s = $settings[$key] ?? [];
            $threshold = $def['threshold'] && is_numeric($s['threshold'] ?? null) && (float) $s['threshold'] > 0
                ? round((float) $s['threshold'], 2) : null;
            DB::table('alert_settings')->updateOrInsert(
                ['user_id' => $userId, 'alert_key' => $key],
                [
                    'in_app'    => !empty($def['in_app_locked']) || !empty($s['in_app']),
                    'email'     => !empty($s['email']),
                    'threshold' => $threshold,
                ]
            );
        }
    }

    /**
     * Déclenche une alerte pour un utilisateur selon ses préférences.
     *
     * @param  bool  $notifyInApp  false si la notification interne est déjà
     *                             créée ailleurs (ex. alerte de solde historique)
     */
    public static function send(int $userId, string $key, string $title, string $body, ?string $link = null, bool $notifyInApp = true): void
    {
        DB::afterCommit(function () use ($userId, $key, $title, $body, $link, $notifyInApp) {
            $prefs = self::settingsFor($userId)[$key] ?? null;
            if (!$prefs) {
                return;
            }
            if ($notifyInApp && $prefs['in_app']) {
                (new NotificationRepository())->notify($userId, 'alert_' . $key, $title, $body, $link);
            }
            if ($prefs['email']) {
                $user = (new UserRepository())->find($userId);
                if (!empty($user['email'])) {
                    try {
                        $url = $link ? rtrim((string) config('app.url'), '/') . $link : null;
                        Mail::to($user['email'], $user['username'])->send(new AlertMail($user['username'], $title, $body, $url));
                    } catch (\Throwable $e) {
                        Log::warning('Alerte e-mail non envoyée', ['user_id' => $userId, 'alert' => $key, 'error' => $e->getMessage()]);
                    }
                }
            }
        });
    }

    /**
     * Point d'entrée appelé après l'enregistrement d'une opération exécutée.
     */
    public static function afterTransaction(array $account, string $type, float $amount, string $category, string $comment, int $actorId, ?string $scheduledAt): void
    {
        if ($scheduledAt !== null && strtotime($scheduledAt) > time()) {
            return; // opération programmée : pas encore exécutée
        }
        $ownerId  = (int) $account['user_id'];
        $currency = (string) $account['currency'];
        $fmt      = fn (float $v) => number_format($v, 2, ',', ' ') . ' ' . $currency;
        $link     = '/accounts/' . (int) $account['id'];

        if ($type === 'expense') {
            $threshold = self::settingsFor($ownerId)['large_expense']['threshold'];
            if ($threshold !== null && $amount >= $threshold) {
                self::send($ownerId, 'large_expense', 'Dépense importante : ' . $fmt($amount),
                    sprintf('Une dépense de %s (%s%s) a été enregistrée sur le compte « %s ».',
                        $fmt($amount), $category, $comment !== '' ? ' — ' . $comment : '', $account['name']), $link);
            }
        } elseif ($type === 'income' && $category === 'Virement' && $actorId !== 0 && $actorId !== $ownerId) {
            $sender = (new UserRepository())->find($actorId);
            self::send($ownerId, 'transfer_received', 'Virement reçu : ' . $fmt($amount),
                sprintf('%s vous a viré %s sur le compte « %s »%s.', $sender['username'] ?? 'Un utilisateur',
                    $fmt($amount), $account['name'], $comment !== '' ? ' (' . $comment . ')' : ''), $link);
        }
    }
}
