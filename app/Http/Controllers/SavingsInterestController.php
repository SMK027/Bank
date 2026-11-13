<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\SavingsInterestRepository;
use App\Repositories\SavingsRateRepository;
use App\Repositories\TransactionRepository;

class SavingsInterestController extends Controller
{
    private SavingsInterestRepository $interestModel;
    private SavingsRateRepository     $rateModel;
    private AccountRepository         $accountModel;
    private TransactionRepository     $transactionModel;
    private NotificationRepository    $notifModel;
    private GuardianshipRepository    $guardianshipModel;

    public function __construct()
    {
        $this->interestModel    = new SavingsInterestRepository();
        $this->rateModel        = new SavingsRateRepository();
        $this->accountModel     = new AccountRepository();
        $this->transactionModel = new TransactionRepository();
        $this->notifModel       = new NotificationRepository();
        $this->guardianshipModel = new GuardianshipRepository();
    }

    // ── Liste des intérêts en attente ────────────────────────────────────────

    public function index()
    {
        $userId  = $this->getCurrentUserId();
        $pending = $this->interestModel->getPendingForUser($userId);

        return $this->render('accounts/interests', [
            'title'   => 'Mes intérêts d\'épargne',
            'pending' => $pending,
        ]);
    }

    // ── Formulaire de confirmation ────────────────────────────────────────────

    public function confirmForm(string $id)
    {
        $userId   = $this->getCurrentUserId();
        $interest = $this->interestModel->find((int) $id);

        if (!$this->checkAccess($interest, $userId)) {
            return;
        }

        $account  = $this->accountModel->find((int) $interest['account_id']);
        $balance  = $this->accountModel->getBalance((int) $interest['account_id']);
        $cap      = $this->resolveCap($account);
        // Le taux de référence est celui enregistré dans l'intérêt (taux du compte au moment du calcul)
        $rate     = (float) $interest['rate'];
        $isDebit  = (float) $interest['calculated_amount'] < 0;
        $maxNow   = $isDebit ? 0.0 : SavingsInterestRepository::computeMaxAmount($balance, $rate, $cap);

        return $this->render('accounts/interest_confirm', [
            'title'    => 'Confirmer les intérêts ' . (int) $interest['year'],
            'interest' => $interest,
            'account'  => $account,
            'balance'  => $balance,
            'maxNow'   => $maxNow,
            'isDebit'  => $isDebit,
        ]);
    }

    // ── Traitement de la confirmation ─────────────────────────────────────────

    public function confirm(string $id)
    {
        $userId   = $this->getCurrentUserId();
        $interest = $this->interestModel->find((int) $id);

        if (!$this->checkAccess($interest, $userId)) {
            return;
        }

        $data     = $this->getPostData(['choice', 'custom_amount']);
        $account  = $this->accountModel->find((int) $interest['account_id']);
        $balance  = $this->accountModel->getBalance((int) $interest['account_id']);
        $cap      = $this->resolveCap($account);
        $isDebit  = (float) $interest['calculated_amount'] < 0;
        $maxNow   = $isDebit ? 0.0 : SavingsInterestRepository::computeMaxAmount($balance, (float) $interest['rate'], $cap);

        // ── Déterminer le montant à verser / débiter ──────────────────────────
        if ($data['choice'] === 'yes') {
            // "Oui" : montant calculé, borné au max pour les crédits
            $amount = $isDebit
                ? round((float) $interest['calculated_amount'], 2)              // négatif
                : round(min((float) $interest['calculated_amount'], $maxNow), 2); // positif
        } else {
            // "Non" : montant saisi manuellement (toujours positif côté formulaire)
            // Pour un débit : on le stocke négatif
            $raw    = round(abs((float) $data['custom_amount']), 2);
            $amount = $isDebit ? -$raw : $raw;
        }

        // ── Validations ────────────────────────────────────────────────────────
        if ($amount === 0.0) {
            $this->setFlash('danger', 'Le montant est nul.');
            $this->redirect('/interests/' . $id . '/confirm');
            return;
        }

        if (!$isDebit && $amount > $maxNow + 0.01) {
            $this->setFlash('danger', sprintf(
                'Le montant saisi (%s %s) dépasse le maximum théorique autorisé (%s %s) calculé d\'après votre solde actuel et le taux configuré.',
                number_format($amount, 2, ',', ' '),
                $account['currency'],
                number_format($maxNow, 2, ',', ' '),
                $account['currency']
            ));
            $this->redirect('/interests/' . $id . '/confirm');
            return;
        }

        // ── Créer la transaction de versement / prélèvement ───────────────────
        $txId = $this->transactionModel->addTransaction(
            (int) $interest['account_id'],
            $isDebit ? 'expense' : 'income',
            abs($amount),
            'Épargne',
            sprintf(
                'Intérêts %d — taux : %s %%',
                (int) $interest['year'],
                number_format((float) $interest['rate'] * 100, 2, ',', ' ')
            ),
            $userId
        );

        // ── Marquer comme confirmé ─────────────────────────────────────────────
        $this->interestModel->update((int) $id, [
            'status'           => SavingsInterestRepository::STATUS_CONFIRMED,
            'confirmed_amount' => $amount,
            'transaction_id'   => $txId,
            'confirmed_at'     => date('Y-m-d H:i:s'),
        ]);

        // ── Audit ──────────────────────────────────────────────────────────────
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_INTEREST_CONFIRM, [
            'interest_id' => (int) $id,
            'year'        => (int) $interest['year'],
            'amount'      => $amount,
            'choice'      => $data['choice'] === 'yes' ? 'calculated' : 'custom',
        ], targetAccountId: (int) $interest['account_id']);

        $this->setFlash('success', $isDebit
            ? sprintf(
                'Frais d\'intérêts %d de %s %s débités sur le compte « %s ».',
                (int) $interest['year'],
                number_format(abs($amount), 2, ',', ' '),
                $account['currency'],
                $account['name']
            )
            : sprintf(
                'Intérêts %d de %s %s versés sur le compte « %s ».',
                (int) $interest['year'],
                number_format($amount, 2, ',', ' '),
                $account['currency'],
                $account['name']
            )
        );
        $this->redirect('/accounts/' . $interest['account_id']);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Vérifie que l'intérêt existe, est pending et appartient à l'utilisateur.
     * Redirige et retourne false si l'accès est refusé.
     */
    private function checkAccess(?array $interest, int $userId): bool
    {
        if (!$interest) {
            $this->setFlash('danger', 'Intérêts introuvables.');
            $this->redirect('/interests');
            return false;
        }
        if ($interest['status'] !== SavingsInterestRepository::STATUS_PENDING) {
            $this->setFlash('info', 'Ces intérêts ont déjà été traités.');
            $this->redirect('/interests');
            return false;
        }
        $account = $this->accountModel->find((int) $interest['account_id']);
        if (!$account || (int) $account['user_id'] !== $userId) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/interests');
            return false;
        }
        return true;
    }

    /** Retourne le plafond (float) du compte si pertinent, null sinon. Les comptes internes sont exemptés. */
    private function resolveCap(?array $account): ?float
    {
        if ($account && AccountRepository::typeHasCap($account['type'] ?? '') && (float) ($account['cap'] ?? 0) > 0 && !AccountRepository::isInternal($account)) {
            return (float) $account['cap'];
        }
        return null;
    }
}
