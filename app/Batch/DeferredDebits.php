<?php

namespace App\Batch;

use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;

/**
 * Script CLI : exécution des débits différés échus (fin de période).
 *
 * Les débits différés dont period_end_date <= aujourd'hui sont regroupés par
 * couple (compte, période) et imputés en une seule opération de relevé
 * (montant net), voir App\Services\DeferredDebitSettlement.
 *
 * Une notification de synthèse unique est envoyée par couple (compte, période).
 *
 * Usage manuel : php artisan bank:process-deferred-debits
 *
 * Ce script peut aussi être inclus depuis un contrôleur ; il expose à la fin
 * un tableau associatif `$result = ['executed' => int, 'errors' => int]`.
 *
 * Remarque : la même logique est exécutée par le CRON principal
 * (database/process_scheduled.php, section 5) toutes les minutes. Ce script
 * dédié permet à la modération de forcer le traitement manuellement, et
 * peut aussi être planifié indépendamment si besoin.
 */
class DeferredDebits extends BatchProcess
{
    protected function process(array $argv): int
    {
        $notifModel         = new NotificationRepository();
        $guardianshipModel  = new GuardianshipRepository();

        /**
         * Notifie le propriétaire d'un compte ET ses éventuels responsables légaux.
         */
        $notifyWithGuardians = function (
            int $userId,
            int $accountId,
            string $type,
            string $title,
            string $body
        ) use ($notifModel, $guardianshipModel): void {
            $link = '/accounts/' . $accountId;
            $notifModel->notify($userId, $type, $title, $body, $link);
            foreach ($guardianshipModel->getGuardiansOf($userId) as $g) {
                $notifModel->notify((int) $g['guardian_user_id'], $type, $title, $body, $link);
            }
        };

        $executed = 0;
        $errors   = 0;

        $settlement = (new \App\Services\DeferredDebitSettlement(
            $notifyWithGuardians,
            fn (string $message) => $this->log($message)
        ))->settleDue();
        $executed += $settlement['executed'];
        $errors   += $settlement['errors'];

        $this->log(sprintf(
            "[%s] Débits différés : %d exécuté(s), %d erreur(s).\n",
            date('Y-m-d H:i:s'), $executed, $errors
        ));

        $result = ['executed' => $executed, 'errors' => $errors];

        $this->result = $result;

        return 0;
    }
}
