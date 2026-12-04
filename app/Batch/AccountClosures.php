<?php

namespace App\Batch;

use App\Repositories\AccountAccessRepository;
use Illuminate\Support\Facades\DB;
use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DirectDebitRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\LoanRepository;
use App\Repositories\MandateRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\RecurringTransferRepository;
use App\Repositories\TransactionRepository;

/**
 * Script CLI : clôture des comptes désactivés en fin de mois.
 *
 * Un compte est éligible à la suppression définitive si :
 *   disabled_at IS NOT NULL
 *   ET disabled_at < premier jour du mois courant
 *   (c'est-à-dire que le mois de désactivation est révolu.)
 *
 * Pour chaque compte éligible :
 *   1. Annuler les mandats actifs (émetteur OU destinataire).
 *   2. Annuler les virements récurrents actifs (émetteur OU destinataire).
 *   3. Annuler les prélèvements planifiés restants (to_account = compte).
 *   4. Supprimer les transactions du compte.
 *   5. Supprimer les accès partagés du compte.
 *   6. Supprimer le compte.
 *   7. Journaliser dans AuditLog.
 *
 * Usage manuel : php artisan bank:process-account-closures
 * Forçage     : php artisan bank:process-account-closures --force
 *               (clôture immédiate de TOUS les comptes désactivés, sans attendre la fin du mois)
 * Cron : 0 2 * * * (quotidien à 02h00 — efficace à partir du 1er du mois suivant)
 *
 * Ce script peut aussi être inclus depuis un contrôleur en définissant
 * la variable $forceClose = true avant l'inclusion pour forcer la clôture.
 */
class AccountClosures extends BatchProcess
{
    protected function process(array $argv): int
    {
        // Forçage : option --force (commande) ou appel depuis la modération.
        $forceClose = in_array('--force', $argv, true);

        $accountModel           = new AccountRepository();
        $transactionModel       = new TransactionRepository();
        $accessModel            = new AccountAccessRepository();
        $directDebitModel       = new DirectDebitRepository();
        $mandateModel           = new MandateRepository();
        $recurringTransferModel = new RecurringTransferRepository();
        $notifModel             = new NotificationRepository();
        $guardianshipModel      = new GuardianshipRepository();
        $loanModel              = new LoanRepository();

        $closed = 0;
        $errors = 0;

        /* ── 0. Résiliations programmées échues : désactivation du compte ──────
         * Le compte rejoint ensuite le circuit normal (suppression au 1er du mois
         * suivant). Si la désactivation est bloquée (solde négatif, débits différés
         * en attente), la programmation est conservée et retentée au prochain passage.
         */
        foreach ($accountModel->getDueScheduledDisables() as $sched) {
            $sid     = (int) $sched['id'];
            $blocked = $accountModel->disableBlockedReason($sid);
            if ($blocked !== null) {
                $this->log(sprintf("[%s] Résiliation programmée du compte #%d reportée : %s.\n", date('Y-m-d H:i:s'), $sid, $blocked));
                // Prévenir une seule fois, le jour prévu (le traitement passe chaque jour).
                if ($sched['scheduled_disable_at'] === date('Y-m-d')) $notifModel->notify(
                    (int) $sched['user_id'],
                    'account_disable_blocked',
                    'Résiliation programmée en attente',
                    sprintf('La résiliation programmée de votre compte « %s » ne peut pas encore être effectuée : %s. Elle sera retentée automatiquement.', $sched['name'], $blocked),
                    '/accounts/' . $sid
                );
                continue;
            }
            $accountModel->disableAccount($sid);
            AuditLogRepository::log(null, AuditLogRepository::ACTION_ACCOUNT_DISABLE, [
                'name'      => $sched['name'],
                'scheduled' => $sched['scheduled_disable_at'],
            ], targetUserId: (int) $sched['user_id'], targetAccountId: $sid);
            $notifModel->notify(
                (int) $sched['user_id'],
                'account_disabled',
                'Compte « ' . $sched['name'] . ' » désactivé',
                'La résiliation programmée de votre compte a pris effet : il sera définitivement supprimé au 1er du mois prochain.',
                '/accounts/' . $sid
            );
            $this->log(sprintf("[%s] Compte #%d désactivé (résiliation programmée au %s).\n", date('Y-m-d H:i:s'), $sid, $sched['scheduled_disable_at']));
        }

        // Détection du mode forçage :
        //   - appel depuis la modération : run(['--force'])
        //   - commande      : php artisan bank:process-account-closures --force
        $force = $forceClose;

        $accounts = $accountModel->getEligibleForClosure($force);

        if ($force) {
            $this->log(sprintf("[%s] Mode FORÇAGE activé : clôture immédiate des comptes désactivés.\n", date('Y-m-d H:i:s')));
        }

        if (empty($accounts)) {
            $this->log(sprintf("[%s] Aucun compte à clôturer.\n", date('Y-m-d H:i:s')));
            return $this->finish(0);
        }

        foreach ($accounts as $account) {
            $accountId = (int) $account['id'];
            $userId    = (int) $account['user_id'];
            $name      = $account['name'] ?? ('Compte #' . $accountId);

            $this->log(sprintf(
                "[%s] Clôture du compte #%d « %s » (désactivé le %s)…\n",
                date('Y-m-d H:i:s'), $accountId, $name, $account['disabled_at']
            ));

            try {
                /* ── 1. Annuler les mandats actifs liés à ce compte ────────────────── */
                $allMandates = $mandateModel->findAll();
                foreach ($allMandates as $m) {
                    if (($m['status'] ?? '') !== MandateRepository::STATUS_ACTIVE) continue;
                    if ((int) $m['emitter_account_id'] !== $accountId
                        && (int) $m['recipient_account_id'] !== $accountId) {
                        continue;
                    }
                    $mandateModel->revoke((int) $m['id']);
                    $this->log(sprintf("  → Mandat #%d (%s) révoqué.\n", (int) $m['id'], $m['number'] ?? '?'));
                }

                /* ── 2. Supprimer tous les virements récurrents liés à ce compte ───── */
                foreach ($recurringTransferModel->getByAccount($accountId) as $rt) {
                    $recurringTransferModel->delete((int) $rt['id']);
                    $this->log(sprintf("  → Virement récurrent #%d supprimé.\n", (int) $rt['id']));
                }

                /* ── 3. Annuler les prélèvements planifiés restants (to_account) ───── */
                $pendingDebits = $directDebitModel->findBy(
                    ['to_account_id' => $accountId, 'status' => DirectDebitRepository::STATUS_SCHEDULED]
                );
                foreach ($pendingDebits as $dd) {
                    $directDebitModel->markCancelled((int) $dd['id']);
                    $this->log(sprintf("  → Prélèvement planifié #%d annulé.\n", (int) $dd['id']));
                }

                /* ── 4. Supprimer les transactions du compte ─────────────────────── */
                $transactions = $transactionModel->getByAccount($accountId);
                foreach ($transactions as $t) {
                    $transactionModel->delete((int) $t['id']);
                }
                $this->log(sprintf("  → %d transaction(s) supprimée(s).\n", count($transactions)));

                /* ── 5. Supprimer les accès partagés ─────────────────────────────── */
                $accesses = $accessModel->getAccessesForAccount($accountId);
                foreach ($accesses as $a) {
                    $accessModel->delete((int) $a['id']);
                }

                /* ── 5bis. Détecter les crédits actifs qui vont devenir orphelins ─
                 * Grâce à la contrainte ON DELETE SET NULL sur loans.account_id, le
                 * crédit est conservé. On notifie le contractant et les modérateurs
                 * pour que ces derniers puissent réaffecter un autre compte de
                 * prélèvement avant la prochaine échéance.
                 */
                $loansToOrphan = $loanModel->findBy(['account_id' => $accountId]);
                $activeOrphanedIds = [];
                foreach ($loansToOrphan as $l) {
                    if (in_array($l['status'] ?? '', [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_PENDING], true)) {
                        $activeOrphanedIds[] = (int) $l['id'];
                    }
                }
                if (!empty($activeOrphanedIds)) {
                    $this->log(sprintf("  → %d crédit(s) actif(s) conservé(s) — compte de prélèvement à réaffecter par la modération : #%s\n",
                        count($activeOrphanedIds),
                        implode(', #', $activeOrphanedIds)
                    ));
                }

                /* ── 6. Supprimer le compte ─────────────────────────────────────── */
                $accountModel->delete($accountId);

                // Les clés étrangères nettoient les références (paiements, intérêts,
                // prélèvements…) ; les liens des notifications sont du texte.
                DB::update(
                    "UPDATE notifications SET link = NULL WHERE link = ? OR link LIKE ? OR link LIKE ? OR link LIKE ?",
                    ["/accounts/{$accountId}", "/accounts/{$accountId}/%", "/accounts/{$accountId}?%", "/accounts/{$accountId}#%"]
                );

                /* ── 7. Journaliser ─────────────────────────────────────────────── */
                AuditLogRepository::log(
                    0,
                    AuditLogRepository::ACTION_ACCOUNT_CLOSE,
                    [
                        'name'        => $name,
                        'disabled_at' => $account['disabled_at'],
                        'closed_at'   => date('Y-m-d H:i:s'),
                    ],
                    targetAccountId: $accountId
                );

                // Notifier le propriétaire (si le compte utilisateur existe encore)
                $notifModel->notify(
                    $userId,
                    'account_closed',
                    'Compte « ' . $name . ' » supprimé',
                    'Votre compte bancaire a été définitivement supprimé conformément à votre demande de résiliation du ' . date('d/m/Y', strtotime($account['disabled_at'])) . '.'
                );
                // Notifier également les tuteurs légaux éventuels
                foreach ($guardianshipModel->getGuardiansOf($userId) as $g) {
                    $notifModel->notify(
                        (int) $g['guardian_user_id'],
                        'account_closed',
                        'Compte « ' . $name . ' » supprimé',
                        'Le compte bancaire dont vous étiez responsable légal a été définitivement supprimé.'
                    );
                }

                // Notifier l'utilisateur et les modérateurs si des crédits sont devenus orphelins
                if (!empty($activeOrphanedIds)) {
                    $loanList = '#' . implode(', #', $activeOrphanedIds);
                    $notifModel->notify(
                        $userId,
                        'loan_account_orphaned',
                        'Compte de prélèvement à réaffecter pour vos crédits',
                        'La suppression du compte « ' . $name . ' » a laissé '
                        . count($activeOrphanedIds) . ' crédit(s) actif(s) sans compte de prélèvement ('
                        . $loanList . '). La modération vous contactera pour réaffecter ces prélèvements '
                        . 'à un autre de vos comptes.',
                        '/loans'
                    );
                    $notifModel->notifyModerators(
                        'loan_account_orphaned',
                        'Crédit(s) à réaffecter suite à la clôture d\'un compte',
                        'Le compte « ' . $name . ' » (utilisateur #' . $userId . ') a été supprimé. '
                        . count($activeOrphanedIds) . ' crédit(s) actif(s) doivent être réaffectés à un autre compte du contractant : '
                        . $loanList . '.',
                        '/moderation/loans'
                    );
                    AuditLogRepository::log(
                        0,
                        AuditLogRepository::ACTION_ACCOUNT_CLOSE,
                        [
                            'name'              => $name,
                            'event'             => 'loans_orphaned',
                            'orphaned_loan_ids' => $activeOrphanedIds,
                        ],
                        targetAccountId: $accountId,
                        targetUserId: $userId
                    );
                }

                $closed++;
                $this->log(sprintf("[%s] Compte #%d « %s » clôturé avec succès.\n", date('Y-m-d H:i:s'), $accountId, $name));
            } catch (\Throwable $e) {
                $errors++;
                $this->log(sprintf(
                    "[%s] ERREUR lors de la clôture du compte #%d : %s\n",
                    date('Y-m-d H:i:s'), $accountId, $e->getMessage()
                ));
            }
        }

        $this->log(sprintf(
            "\n[%s] Résumé : %d compte(s) clôturé(s), %d erreur(s).\n",
            date('Y-m-d H:i:s'), $closed, $errors
        ));

        // Variables exposées pour les appelants (inclusion depuis un contrôleur)
        $result = ['closed' => $closed, 'errors' => $errors, 'forced' => $force];

        $this->result = $result;

        return 0;
    }
}
