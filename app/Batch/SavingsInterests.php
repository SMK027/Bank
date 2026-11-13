<?php

namespace App\Batch;

use App\Repositories\AccountRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\SavingsInterestRepository;
use App\Repositories\SavingsRateRepository;
use App\Repositories\TransactionRepository;

/**
 * Script cron : calcul des intérêts annuels sur les comptes éligibles.
 * Planification recommandée : 0 0 1 1 * (1er janvier à minuit)
 *
 * Le taux utilisé est celui défini par l'utilisateur sur son compte (interest_rate).
 * Le taux de modération sert uniquement de plafond lors de la saisie.
 *
 * Usage : php artisan bank:process-interests
 */
class SavingsInterests extends BatchProcess
{
    protected function process(array $argv): int
    {
        $accountModel      = new AccountRepository();
        $interestModel     = new SavingsInterestRepository();
        $txModel           = new TransactionRepository();
        $notifModel        = new NotificationRepository();
        $guardianshipModel = new GuardianshipRepository();
        $rateModel         = new SavingsRateRepository();

        // Année dont on calcule les intérêts.
        // Par défaut : l'année qui vient de se terminer (comportement cron).
        // On peut surcharger via --year=YYYY en ligne de commande.
        $year = (int) date('Y') - 1;
        foreach ($argv as $arg) {
            if (preg_match('/^--year=(\d{4})$/', $arg, $m)) {
                $year = (int) $m[1];
            }
        }

        // Récupérer tous les comptes éligibles aux intérêts
        $eligibleTypes = AccountRepository::getInterestEligibleTypes();
        $savings       = [];
        foreach ($eligibleTypes as $accountType) {
            foreach ($accountModel->findBy(['type' => $accountType]) as $acc) {
                $savings[] = $acc;
            }
        }

        $this->log(sprintf("[%s] Calcul des intérêts %d — %d compte(s) éligible(s) trouvé(s).\n",
            date('Y-m-d H:i:s'), $year, count($savings)));

        $processed = 0;
        $skipped   = 0;
        $errors    = 0;

        foreach ($savings as $account) {
            $accountId   = (int) $account['id'];
            $accountType = $account['type'];

            // Taux propre au compte — si non défini ou nul, on ignore ce compte
            $accountRate = isset($account['interest_rate']) && $account['interest_rate'] !== null
                ? (float) $account['interest_rate']
                : null;

            if ($accountRate === null || $accountRate === 0.0) {
                $this->log(sprintf("[%s] Compte #%d (%s) : aucun taux d'intérêt défini, ignoré.\n",
                    date('Y-m-d H:i:s'), $accountId, $account['name']));
                $skipped++;
                continue;
            }

            if ($interestModel->existsForAccountYear($accountId, $year)) {
                if (AccountRepository::isInternal($account)) {
                    // Comptes internes : on supprime l'éventuelle entrée pending et on recalcule
                    $interestModel->deletePendingForAccount($accountId, $year);
                    // Si une entrée confirmée existe toujours, on passe quand même
                    if ($interestModel->existsForAccountYear($accountId, $year)) {
                        $this->log(sprintf("[%s] Compte interne #%d (%s) : intérêts %d déjà confirmés, nouveau calcul créé en plus.\n",
                            date('Y-m-d H:i:s'), $accountId, $account['name'], $year));
                    }
                } else {
                    $this->log(sprintf("[%s] Compte #%d (%s) : intérêts %d déjà enregistrés, ignoré.\n",
                        date('Y-m-d H:i:s'), $accountId, $account['name'], $year));
                    $skipped++;
                    continue;
                }
            }

            try {
                // Calcul au prorata temporis (TWAB) avec le taux propre au compte
                // Comptes internes : segments vides pour ne pas plafonner au taux de modération
                $rateSegments     = AccountRepository::isInternal($account)
                    ? []
                    : $rateModel->getRateSegmentsForYear($accountType, $year);
                $calculatedAmount = SavingsInterestRepository::calculateProrata($accountId, $year, $accountRate, $txModel, $rateSegments);

                // Solde au moment du calcul (avant versement)
                $balanceBefore = $accountModel->getBalance($accountId);

                // Maximum théorique (borné par le plafond si présent, sauf pour les comptes internes)
                $cap = AccountRepository::typeHasCap($accountType) && ($account['cap'] ?? 0) > 0 && !AccountRepository::isInternal($account)
                    ? (float) $account['cap']
                    : null;
                $maxAmount = SavingsInterestRepository::computeMaxAmount($balanceBefore, $accountRate, $cap);

                // On ne dépasse pas le maximum théorique
                $calculatedAmount = min($calculatedAmount, $maxAmount);

                if ($calculatedAmount === 0.0) {
                    $this->log(sprintf("[%s] Compte #%d (%s) : montant calculé nul (solde : %s), ignoré.\n",
                        date('Y-m-d H:i:s'), $accountId, $account['name'],
                        number_format($balanceBefore, 2, ',', ' ')));
                    $skipped++;
                    continue;
                }

                // Créer l'entrée en attente de confirmation utilisateur
                $interestModel->create([
                    'account_id'        => $accountId,
                    'account_type'      => $accountType,
                    'year'              => $year,
                    'rate'              => $accountRate,
                    'calculated_amount' => $calculatedAmount,
                    'max_amount'        => $maxAmount,
                    'status'            => SavingsInterestRepository::STATUS_PENDING,
                ]);

                // Notifier le propriétaire (et ses tuteurs légaux si mineur)
                $userId = (int) $account['user_id'];
                $title  = sprintf('Intérêts %d — %s', $year, $account['name']);
                $body   = sprintf(
                    'Vos intérêts pour %d sur le compte « %s » ont été calculés : %s %s (taux : %s %%). '
                    . 'Rendez-vous dans « Mes intérêts » pour les confirmer.',
                    $year,
                    $account['name'],
                    number_format($calculatedAmount, 2, ',', ' '),
                    $account['currency'],
                    number_format($accountRate * 100, 2, ',', ' ')
                );
                $link = '/interests';

                $notifModel->notify($userId, 'interest_pending', $title, $body, $link);
                foreach ($guardianshipModel->getGuardiansOf($userId) as $g) {
                    $notifModel->notify((int) $g['guardian_user_id'], 'interest_pending', $title, $body, $link);
                }

                $this->log(sprintf("[%s] Compte #%d (%s) : %s %s intérêts %d (taux %s %%) en attente.\n",
                    date('Y-m-d H:i:s'),
                    $accountId,
                    $account['name'],
                    number_format($calculatedAmount, 2, ',', ' '),
                    $account['currency'],
                    $year,
                    number_format($accountRate * 100, 2, ',', ' ')
                ));
                $processed++;

            } catch (\Throwable $e) {
                $this->log(sprintf("[%s] ERREUR compte #%d (%s) : %s\n",
                    date('Y-m-d H:i:s'), $accountId, $account['name'], $e->getMessage()));
                $errors++;
            }
        }

        $this->log(sprintf(
            "\n[%s] Terminé — %d traité(s), %d ignoré(s), %d erreur(s).\n",
            date('Y-m-d H:i:s'),
            $processed,
            $skipped,
            $errors
        ));

        return 0;
    }
}
