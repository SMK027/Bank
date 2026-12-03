<?php

namespace App\Batch;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DeferredDebitRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\TransactionRepository;

/**
 * Script CLI : exécution des débits différés échus (fin de période).
 *
 * Pour chaque débit différé dont period_end_date <= aujourd'hui :
 *   - Annulation si le compte est introuvable, gelé ou désactivé.
 *   - Rejet pour solde insuffisant si le type de compte n'autorise pas le découvert.
 *   - Sinon, création d'une transaction de dépense et marquage comme exécuté.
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
        $accountModel       = new AccountRepository();
        $transactionModel   = new TransactionRepository();
        $deferredDebitModel = new DeferredDebitRepository();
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

        $dueDeferredDebits = $deferredDebitModel->getDue();

        // Regrouper par compte + date de fin de période pour n'envoyer qu'une notification de synthèse
        $ddGroups = [];
        foreach ($dueDeferredDebits as $dd) {
            $groupKey              = $dd['account_id'] . '_' . $dd['period_end_date'];
            $ddGroups[$groupKey][] = $dd;
        }

        foreach ($ddGroups as $groupDebits) {
            $ddAccountId   = (int) $groupDebits[0]['account_id'];
            $periodEndDate = $groupDebits[0]['period_end_date'];
            $ddAccount     = $accountModel->find($ddAccountId);

            $groupSuccess = 0;
            $groupFails   = [];

            // Compte introuvable → annulation de tous les débits du groupe, sans notification
            if (!$ddAccount) {
                foreach ($groupDebits as $dd) {
                    $ddId = (int) $dd['id'];
                    $this->log(sprintf("[%s] ERREUR débit différé #%d : compte #%d introuvable.\n",
                        date('Y-m-d H:i:s'), $ddId, $ddAccountId));
                    $deferredDebitModel->cancel($ddId);
                    $errors++;
                }
                continue;
            }

            foreach ($groupDebits as $dd) {
                $ddId       = (int) $dd['id'];
                $ddUserId   = (int) $dd['user_id'];
                $ddAmount   = (float) $dd['amount'];
                $ddCategory = $dd['category'];
                $ddComment  = $dd['comment'] ?? '';
                $ddIsCredit = DeferredDebitRepository::isCredit($dd);

                // Compte gelé → annulation (les avoirs, entrants, restent crédités)
                if (!$ddIsCredit && $accountModel->isFrozen($ddAccountId)) {
                    $this->log(sprintf("[%s] ERREUR débit différé #%d : compte #%d gelé.\n",
                        date('Y-m-d H:i:s'), $ddId, $ddAccountId));
                    $deferredDebitModel->cancel($ddId);
                    AuditLogRepository::log(null, 'deferred_debit.cancel', ['deferred_debit_id' => $ddId, 'reason' => 'frozen'], targetAccountId: $ddAccountId);
                    $groupFails[] = ['reason' => 'frozen', 'amount' => $ddAmount, 'category' => $ddCategory];
                    $errors++;
                    continue;
                }

                // Compte désactivé → annulation
                if (!empty($ddAccount['disabled_at'])) {
                    $this->log(sprintf("[%s] ERREUR débit différé #%d : compte #%d désactivé.\n",
                        date('Y-m-d H:i:s'), $ddId, $ddAccountId));
                    $deferredDebitModel->cancel($ddId);
                    AuditLogRepository::log(null, 'deferred_debit.cancel', ['deferred_debit_id' => $ddId, 'reason' => 'disabled'], targetAccountId: $ddAccountId);
                    $groupFails[] = ['reason' => 'disabled', 'amount' => $ddAmount, 'category' => $ddCategory];
                    $errors++;
                    continue;
                }

                // Rejet si le type de compte n'autorise pas le découvert et solde insuffisant
                $ddType = $ddAccount['type'] ?? 'standard';
                if (!$ddIsCredit && !AccountRepository::typeAllowsOverdraft($ddType)) {
                    $currentBalance = $accountModel->getBalance($ddAccountId);
                    if ($currentBalance - $ddAmount < 0) {
                        $this->log(sprintf(
                            "[%s] REJET débit différé #%d : compte #%d (type '%s') solde insuffisant (%.2f < %.2f).\n",
                            date('Y-m-d H:i:s'), $ddId, $ddAccountId, $ddType, $currentBalance, $ddAmount
                        ));
                        $deferredDebitModel->cancel($ddId);
                        AuditLogRepository::log(null, 'deferred_debit.reject', ['deferred_debit_id' => $ddId, 'amount' => $ddAmount, 'reason' => 'insufficient_balance'], targetAccountId: $ddAccountId);
                        $groupFails[] = ['reason' => 'insufficient_balance', 'amount' => $ddAmount, 'category' => $ddCategory];
                        $errors++;
                        continue;
                    }
                }

                // Créer la transaction : dépense (achat, frais) ou entrée (avoir)
                $ddPrefix = match ($dd['kind'] ?? DeferredDebitRepository::KIND_PURCHASE) {
                    DeferredDebitRepository::KIND_FEE    => 'Frais bancaires (débit différé)',
                    DeferredDebitRepository::KIND_REFUND => 'Avoir (débit différé)',
                    default                              => 'Débit différé',
                };
                $commentFull   = $ddPrefix . ' — ' . $ddCategory . ($ddComment !== '' ? ' — ' . $ddComment : '');
                $balanceBefore = $accountModel->getBalance($ddAccountId);
                $txId = $transactionModel->addTransaction(
                    $ddAccountId,
                    $ddIsCredit ? 'income' : 'expense',
                    $ddAmount,
                    $ddCategory,
                    $commentFull,
                    $ddUserId
                );

                if ($txId) {
                    $deferredDebitModel->markExecuted($ddId, $txId);
                    AuditLogRepository::log(null, 'deferred_debit.exec', ['deferred_debit_id' => $ddId, 'amount' => $ddAmount, 'tx_id' => $txId], targetAccountId: $ddAccountId);

                    // Seuil d'alerte (notification individuelle maintenue car critique)
                    if (!$ddIsCredit && \App\Repositories\AccountRepository::crossedAlertThreshold($ddAccount, $balanceBefore, $balanceBefore - $ddAmount)) {
                        $notifyWithGuardians(
                            (int) $ddAccount['user_id'], $ddAccountId, 'balance_alert',
                            'Seuil d\'alerte atteint — ' . ($ddAccount['name'] ?? ''),
                            sprintf(
                                'Le solde de votre compte « %s » est passé sous le seuil d\'alerte de %s %s. Solde actuel : %s %s.',
                                $ddAccount['name'] ?? '',
                                number_format((float) $ddAccount['balance_alert_threshold'], 2, ',', ' '),
                                $ddAccount['currency'] ?? '',
                                number_format($balanceBefore - $ddAmount, 2, ',', ' '),
                                $ddAccount['currency'] ?? ''
                            )
                        );
                    }

                    $groupSuccess++;
                    $executed++;
                    $this->log(sprintf(
                        "[%s] Débit différé #%d exécuté : compte #%d — %.2f — %s\n",
                        date('Y-m-d H:i:s'), $ddId, $ddAccountId, $ddAmount, $ddCategory
                    ));
                } else {
                    $deferredDebitModel->cancel($ddId);
                    AuditLogRepository::log(null, 'deferred_debit.fail', ['deferred_debit_id' => $ddId, 'amount' => $ddAmount, 'reason' => 'tx_creation_failed'], targetAccountId: $ddAccountId);
                    $groupFails[] = ['reason' => 'tx_creation_failed', 'amount' => $ddAmount, 'category' => $ddCategory];
                    $errors++;
                    $this->log(sprintf("[%s] ERREUR débit différé #%d : création transaction échouée.\n",
                        date('Y-m-d H:i:s'), $ddId));
                }
            }

            // Notification de synthèse unique par compte + période
            $accountName   = $ddAccount['name'] ?? 'Compte #' . $ddAccountId;
            $periodDisplay = date('d/m/Y', strtotime($periodEndDate));
            $totalCount    = count($groupDebits);
            $failCount     = count($groupFails);

            $bodyLines = [
                sprintf('Fin de période du %s pour le compte « %s » :', $periodDisplay, $accountName),
                sprintf('• %d opération(s) exécutée(s) avec succès sur %d.', $groupSuccess, $totalCount),
            ];

            if ($failCount > 0) {
                $bodyLines[] = sprintf('• %d opération(s) en échec :', $failCount);
                foreach ($groupFails as $f) {
                    $reasonLabel = match ($f['reason']) {
                        'frozen'               => 'compte gelé',
                        'disabled'             => 'compte désactivé',
                        'insufficient_balance' => 'solde insuffisant',
                        default                => 'erreur technique',
                    };
                    $bodyLines[] = sprintf('  – %s € (%s) : %s.',
                        fmt_number((float) ($f['amount'])), $f['category'], $reasonLabel);
                }
            }

            $notifyWithGuardians(
                (int) $ddAccount['user_id'], $ddAccountId, 'deferred_debit_period_end',
                sprintf('Clôture de période — débits différés du %s', $periodDisplay),
                implode("\n", $bodyLines)
            );
        }

        $this->log(sprintf(
            "[%s] Débits différés : %d exécuté(s), %d erreur(s).\n",
            date('Y-m-d H:i:s'), $executed, $errors
        ));

        $result = ['executed' => $executed, 'errors' => $errors];

        $this->result = $result;

        return 0;
    }
}
