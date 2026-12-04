<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\LoanRepository;
use App\Repositories\LoanInstallmentRepository;
use App\Repositories\LoanSimulationRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\UserRepository;

/**
 * Gestion des crédits côté modération.
 *
 * Routes :
 *   GET  /moderation/loans                                      → liste
 *   GET  /moderation/loans/create                               → formulaire d'octroi
 *   POST /moderation/loans                                      → enregistrer l'octroi
 *   GET  /moderation/loans/{id}                                 → détail + échéancier
 *   POST /moderation/loans/{id}/rate                            → modifier le taux
 *   POST /moderation/loans/{id}/installments                    → ajouter une échéance
 *   POST /moderation/loans/{id}/installments/{iid}/cancel       → annuler une échéance
 *   POST /moderation/loans/{id}/installments/{iid}/refund       → rembourser une mensualité
 *   POST /moderation/loans/{id}/cancel                          → annuler le crédit
 *   POST /moderation/loans/{id}/delete                          → supprimer définitivement le crédit
 *   POST /moderation/loans/process-installments                 → exécution manuelle du cron
 */
class ModerationLoanController extends Controller
{
    private LoanRepository            $loanModel;
    private LoanInstallmentRepository $installmentModel;
    private AccountRepository         $accountModel;
    private TransactionRepository     $transactionModel;
    private NotificationRepository    $notifModel;
    private UserRepository            $userModel;

    public function __construct()
    {
        $this->loanModel        = new LoanRepository();
        $this->installmentModel = new LoanInstallmentRepository();
        $this->accountModel     = new AccountRepository();
        $this->transactionModel = new TransactionRepository();
        $this->notifModel       = new NotificationRepository();
        $this->userModel        = new UserRepository();
    }

    // ── Liste ────────────────────────────────────────────────────────────────

    public function index()
    {

        $loans = $this->loanModel->getAllEnriched();

        return $this->render('moderation/loans/index', [
            'title'  => 'Crédits — Modération',
            'loans'  => $loans,
            'types'  => LoanSimulationRepository::getTypes(),
            'statusLabels' => LoanRepository::STATUS_LABELS,
            'statusBadge'  => LoanRepository::STATUS_BADGE,
            'csrfToken'    => csrf_token(),
        ]);
    }

    // ── Formulaire d'octroi ───────────────────────────────────────────────────

    public function createForm()
    {

        $preAccountId = (request()->query('account_id') !== null) ? (int) request()->query('account_id') : null;
        $account      = $preAccountId ? $this->accountModel->find($preAccountId) : null;

        return $this->render('moderation/loans/create', [
            'title'     => 'Octroyer un crédit',
            'types'     => LoanSimulationRepository::getTypes(),
            'account'   => $account,
            'csrfToken' => csrf_token(),
        ]);
    }

    // ── Enregistrement ────────────────────────────────────────────────────────

    public function create()
    {

        $modId = $this->getCurrentUserId();
        $data  = $this->getPostData(['account_id', 'loan_type', 'amount', 'annual_rate', 'notes', 'disburse_funds']);

        $accountId  = (int) $data['account_id'];
        $account    = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation/loans/create');
            return;
        }

        $types     = LoanSimulationRepository::getTypes();
        $loanType  = $data['loan_type'];
        if (!isset($types[$loanType])) {
            $this->setFlash('danger', 'Type de crédit invalide.');
            $this->redirect('/moderation/loans/create');
            return;
        }

        $amount        = parse_amount($data['amount']) ?? 0.0;
        $rate          = (float) str_replace(',', '.', $data['annual_rate']);
        $notes         = trim($data['notes']);
        $disburseFunds = !empty($data['disburse_funds']);

        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être positif.');
            $this->redirect('/moderation/loans/create');
            return;
        }

        if ($rate < 0 || $rate > 100) {
            $this->setFlash('danger', 'Le taux annuel doit être compris entre 0 et 100 %.');
            $this->redirect('/moderation/loans/create');
            return;
        }

        if (!empty($account['disabled_at']) || !empty($account['frozen'])) {
            $this->setFlash('danger', sprintf(
                'Impossible d\'octroyer un crédit sur « %s » : le compte est %s.',
                $account['name'],
                !empty($account['disabled_at']) ? 'en cours de résiliation' : 'gelé'
            ));
            $this->redirect('/moderation/loans/create');
            return;
        }

        $ownerId = (int) $account['user_id'];
        $loanId  = $this->loanModel->grant(
            $accountId,
            $ownerId,
            $loanType,
            $amount,
            $rate,
            $modId,
            $notes ?: null,
            $disburseFunds
        );

        // Notification à l'utilisateur
        $typeLabel = LoanSimulationRepository::typeQualifier($loanType);
        $this->notifModel->notify(
            $ownerId,
            'loan_offered',
            'Offre de crédit reçue',
            sprintf(
                'Un crédit %s de %s € à %s %% vous a été proposé sur votre compte « %s ». Montant total dû : %s € (dont %s € d\'intérêts). Veuillez l\'accepter ou le refuser.',
                $typeLabel,
                number_format($amount, 2, ',', ' '),
                number_format($rate, 2, ',', ' '),
                $account['name'],
                number_format(round($amount * (1 + $rate / 100), 2), 2, ',', ' '),
                number_format(round($amount * $rate / 100, 2), 2, ',', ' ')
            ),
            '/loans/' . $loanId
        );

        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_GRANT, [
            'loan_id'   => $loanId,
            'type'      => $loanType,
            'amount'    => $amount,
            'rate'      => $rate,
            'account'   => $account['name'],
        ], targetAccountId: $accountId);

        $this->setFlash('success', 'Crédit octroyé avec succès. L\'utilisateur doit maintenant l\'accepter.');
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Détail ────────────────────────────────────────────────────────────────

    public function show(string $id)
    {

        $loan = $this->loanModel->getEnriched((int) $id);
        if (!$loan) {
            $this->setFlash('danger', 'Crédit introuvable.');
            $this->redirect('/moderation/loans');
            return;
        }

        $installments        = $this->installmentModel->getByLoan((int) $id);
        $totalScheduled      = $this->loanModel->getTotalScheduledInstallments((int) $id);
        $schedulable         = $this->loanModel->getSchedulablePrincipal((int) $id);
        $due                 = $this->loanModel->getDueSummary($loan, $installments);
        $remaining           = $due['remaining'];
        $remainingInterest   = $due['remaining_interest'];

        $scheduledPrincipal  = round((float) $loan['amount'] - $schedulable, 2);
        $totalInterest       = max(0.0, round($totalScheduled - $scheduledPrincipal, 2));
        $rate                = round((float) $loan['annual_rate'] / 100.0, 8);

        // Si le crédit est orphelin (compte de prélèvement supprimé), récupérer
        // les autres comptes actifs du contractant pour permettre la réaffectation.
        $reassignableAccounts = [];
        if (empty($loan['account_id'])
            && in_array($loan['status'], [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_PENDING], true)
        ) {
            $reassignableAccounts = array_values(array_filter(
                $this->accountModel->getByUser((int) $loan['user_id']),
                fn ($a) => empty($a['disabled_at'])
            ));
        }

        return $this->render('moderation/loans/show', [
            'title'          => 'Crédit #' . $id . ' — ' . $loan['owner_username'],
            'loan'           => $loan,
            'installments'   => $installments,
            'totalScheduled' => $totalScheduled,
            'totalInterest'     => $totalInterest,
            'remaining'         => $remaining,
            'remainingInterest' => $remainingInterest,
            'totalDue'          => $due['total_due'],
            'totalDueInterest'  => $due['total_interest'],
            'schedulable'    => $schedulable,
            'rate'           => $rate,
            'types'          => LoanSimulationRepository::getTypes(),
            'statusLabels'   => LoanRepository::STATUS_LABELS,
            'statusBadge'    => LoanRepository::STATUS_BADGE,
            'iLabels'        => LoanInstallmentRepository::STATUS_LABELS,
            'iBadge'         => LoanInstallmentRepository::STATUS_BADGE,
            'reassignableAccounts' => $reassignableAccounts,
            'linkedTxCount'  => count($this->loanModel->getLinkedTransactionIds((int) $id)),
            'csrfToken'      => csrf_token(),
        ]);
    }

    // ── Modifier le taux ──────────────────────────────────────────────────────

    public function updateRate(string $id)
    {

        $loanId = (int) $id;
        $loan   = $this->loanModel->find($loanId);

        if (!$loan || $loan['status'] === LoanRepository::STATUS_CLOSED || $loan['status'] === LoanRepository::STATUS_REJECTED) {
            $this->setFlash('danger', 'Impossible de modifier ce crédit.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $rate = (float) str_replace(',', '.', request()->post('annual_rate') ?? '');
        if ($rate < 0 || $rate > 100) {
            $this->setFlash('danger', 'Taux invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $this->loanModel->updateRate($loanId, $rate);

        // Recalcul des intérêts (flat rate) sur toutes les mensualités en attente
        $recalcCount  = $this->installmentModel->recalculateInterestForPending($loanId, $rate);

        $modId = $this->getCurrentUserId();
        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_RATE_UPDATE, [
            'loan_id'          => $loanId,
            'new_rate'         => $rate,
            'installments_recalculated' => $recalcCount,
        ], targetAccountId: (int) $loan['account_id']);

        $this->setFlash('success', sprintf(
            'Taux mis à jour (%s %%)%s.',
            number_format($rate, 2, ',', ' '),
            $recalcCount > 0 ? sprintf(' — %d mensualité(s) recalculée(s)', $recalcCount) : ''
        ));
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Ajouter une échéance ──────────────────────────────────────────────────

    public function addInstallment(string $id)
    {

        $loanId = (int) $id;
        $loan   = $this->loanModel->find($loanId);

        if (!$loan || !in_array($loan['status'], [LoanRepository::STATUS_PENDING, LoanRepository::STATUS_ACTIVE], true)) {
            $this->setFlash('danger', 'Impossible d\'ajouter une échéance à ce crédit.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $data    = $this->getPostData(['due_date', 'amount']);
        $dueDate = trim($data['due_date']);
        $amount  = parse_amount($data['amount']) ?? 0.0;

        if (!$dueDate || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            $this->setFlash('danger', 'Date d\'échéance invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant de l\'échéance doit être positif.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        // Décomposition capital / intérêts (flat rate annuel)
        $schedulablePrincipal = $this->loanModel->getSchedulablePrincipal($loanId);
        if ($schedulablePrincipal <= 0) {
            $this->setFlash('danger', 'Tout le capital du crédit est déjà planifié.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $rate      = (float) $loan['annual_rate'] / 100.0;
        $principal = round($amount / (1 + $rate), 2);
        $interest  = round($amount - $principal, 2);

        if ($principal <= 0) {
            $this->setFlash('danger', 'Montant invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($principal > $schedulablePrincipal + 0.005) {
            $this->setFlash('danger', sprintf(
                'La part capital (%s €) dépasse le capital restant à planifier (%s €).',
                number_format($principal, 2, ',', ' '),
                number_format($schedulablePrincipal, 2, ',', ' ')
            ));
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $this->installmentModel->addInstallment($loanId, $dueDate, $principal, $interest);

        $this->setFlash('success', sprintf(
            'Échéance ajoutée : %s € (%s € capital + %s € intérêts).',
            number_format($amount, 2, ',', ' '),
            number_format($principal, 2, ',', ' '),
            number_format($interest, 2, ',', ' ')
        ));
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Suppression définitive ───────────────────────────────────────────────

    /**
     * Supprime définitivement un crédit (quel que soit son statut) et ses échéances.
     * Le modérateur confirme en saisissant le numéro du crédit et choisit de supprimer
     * ou non les opérations bancaires liées.
     */
    public function deleteLoan(string $id)
    {
        $loanId = (int) $id;
        $loan   = $this->loanModel->find($loanId);
        if (!$loan) {
            $this->setFlash('danger', 'Crédit introuvable.');
            $this->redirect('/moderation/loans');
            return;
        }

        $data = $this->getPostData(['confirm_id', 'delete_transactions']);
        if ($data['confirm_id'] !== (string) $loanId) {
            $this->setFlash('danger', 'Suppression non confirmée : le numéro saisi ne correspond pas au crédit.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $deleteTx     = $data['delete_transactions'] === '1';
        $installments = $this->installmentModel->getByLoan($loanId);
        $deletedTx    = $this->loanModel->purge($loanId, $deleteTx);

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_LOAN_DELETED, [
            'loan_id'              => $loanId,
            'user_id'              => (int) $loan['user_id'],
            'loan_type'            => $loan['loan_type'],
            'status'               => $loan['status'],
            'amount'               => (float) $loan['amount'],
            'amount_repaid'        => (float) $loan['amount_repaid'],
            'annual_rate'          => (float) $loan['annual_rate'],
            'installments_deleted' => count($installments),
            'transactions_deleted' => $deletedTx,
        ], targetAccountId: (int) $loan['account_id']);

        $this->setFlash('success', sprintf(
            'Crédit #%d supprimé définitivement avec ses %d échéance(s). %s',
            $loanId,
            count($installments),
            $deleteTx
                ? sprintf('%d opération(s) bancaire(s) liée(s) supprimée(s).', $deletedTx)
                : 'Les opérations bancaires liées ont été conservées.'
        ));
        $this->redirect('/moderation/loans');
    }

    // ── Création d'échéances en série ────────────────────────────────────────

    /**
     * Crée une série d'échéances de même montant à partir d'une date, d'une fréquence
     * et d'un nombre (vide = jusqu'à épuisement du capital restant à planifier).
     */
    public function bulkInstallments(string $id)
    {
        $loanId = (int) $id;
        $data   = $this->getPostData(['start_date', 'frequency', 'amount', 'count']);

        $this->createSeries(
            $loanId,
            trim((string) $data['start_date']),
            (string) $data['frequency'],
            parse_amount($data['amount']) ?? 0.0,
            trim((string) $data['count']),
            null
        );
    }

    /**
     * Duplique une échéance existante : les copies reprennent son montant (hors pénalité)
     * et suivent sa date selon la fréquence choisie.
     */
    public function duplicateInstallment(string $id, string $iid)
    {
        $loanId      = (int) $id;
        $installment = $this->installmentModel->find((int) $iid);
        if (!$installment || (int) $installment['loan_id'] !== $loanId) {
            $this->setFlash('danger', 'Échéance introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $data      = $this->getPostData(['frequency', 'count']);
        $frequency = (string) $data['frequency'];
        if (!isset(LoanInstallmentRepository::FREQUENCIES[$frequency])) {
            $this->setFlash('danger', 'Fréquence invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $this->createSeries(
            $loanId,
            LoanInstallmentRepository::nthDate(substr((string) $installment['due_date'], 0, 10), $frequency, 1),
            $frequency,
            round((float) $installment['principal'] + (float) $installment['interest'], 2),
            trim((string) $data['count']),
            (int) $installment['id']
        );
    }

    private function createSeries(int $loanId, string $startDate, string $frequency, float $amount, string $countRaw, ?int $sourceId): void
    {
        $back = '/moderation/loans/' . $loanId;
        $loan = $this->loanModel->find($loanId);
        if (!$loan || !in_array($loan['status'], [LoanRepository::STATUS_PENDING, LoanRepository::STATUS_ACTIVE], true)) {
            $this->setFlash('danger', 'Impossible d\'ajouter des échéances à ce crédit.');
            $this->redirect($back);
            return;
        }

        $fail = function (string $msg) use ($back) {
            $this->setFlash('danger', $msg);
            $this->redirect($back);
        };

        if (!isset(LoanInstallmentRepository::FREQUENCIES[$frequency])) {
            $fail('Fréquence invalide.');
            return;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
        if (!$d || $d->format('Y-m-d') !== $startDate) {
            $fail('Date de première échéance invalide.');
            return;
        }
        if ($startDate < date('Y-m-d')) {
            $fail('La première échéance ne peut pas être dans le passé.');
            return;
        }
        if ($amount <= 0) {
            $fail('Le montant de l\'échéance doit être positif.');
            return;
        }
        $count = null;
        if ($countRaw !== '') {
            if (!ctype_digit($countRaw) || (int) $countRaw < 1 || (int) $countRaw > LoanInstallmentRepository::MAX_SERIES) {
                $fail(sprintf('Le nombre d\'échéances doit être compris entre 1 et %d.', LoanInstallmentRepository::MAX_SERIES));
                return;
            }
            $count = (int) $countRaw;
        }

        $schedulable = $this->loanModel->getSchedulablePrincipal($loanId);
        if ($schedulable <= 0) {
            $fail('Tout le capital du crédit est déjà planifié.');
            return;
        }

        $plan = LoanInstallmentRepository::planSeries(
            $startDate, $frequency, $amount, $count, (float) $loan['annual_rate'], $schedulable
        );
        if ($plan === null) {
            $fail(sprintf(
                'Cette série dépasse le capital restant à planifier (%s €). Réduisez le nombre ou laissez-le vide pour s\'arrêter au capital restant.',
                number_format($schedulable, 2, ',', ' ')
            ));
            return;
        }

        $ids   = $this->installmentModel->addSeries($loanId, $plan);
        $total = array_sum(array_map(fn ($r) => $r['principal'] + $r['interest'], $plan));

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_LOAN_INSTALLMENTS_CREATED, [
            'loan_id'               => $loanId,
            'source_installment_id' => $sourceId,
            'frequency'             => $frequency,
            'amount'                => $amount,
            'count'                 => count($ids),
            'first_due_date'        => $plan[0]['due_date'],
            'last_due_date'         => end($plan)['due_date'],
            'installment_ids'       => $ids,
        ], targetAccountId: (int) $loan['account_id']);

        $this->setFlash('success', sprintf(
            '%d échéance(s) créée(s) du %s au %s, pour un total de %s €.',
            count($ids),
            date('d/m/Y', strtotime($plan[0]['due_date'])),
            date('d/m/Y', strtotime(end($plan)['due_date'])),
            number_format($total, 2, ',', ' ')
        ));
        $this->redirect($back);
    }

    // ── Replanifier une mensualité échouée ───────────────────────────────────

    public function rescheduleInstallment(string $id, string $iid)
    {

        $modId         = $this->getCurrentUserId();
        $loanId        = (int) $id;
        $installmentId = (int) $iid;

        $installment = $this->installmentModel->find($installmentId);
        if (!$installment || (int) $installment['loan_id'] !== $loanId) {
            $this->setFlash('danger', 'Échéance introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if (!in_array($installment['status'], [LoanInstallmentRepository::STATUS_FAILED, LoanInstallmentRepository::STATUS_PENDING], true)) {
            $this->setFlash('danger', 'Seules les mensualités en attente ou échouées peuvent être replanifiées.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $loan = $this->loanModel->find($loanId);
        if (!$loan || !in_array($loan['status'], [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_PENDING], true)) {
            $this->setFlash('danger', 'Crédit introuvable ou dans un état qui ne permet pas cette opération.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $data    = $this->getPostData(['new_due_date', 'penalty']);
        $newDate = trim($data['new_due_date']);
        $penalty = max(0.0, round((float) str_replace(',', '.', $data['penalty'] ?? '0'), 2));

        if (!$newDate || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            $this->setFlash('danger', 'Date d\'échéance invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($newDate < date('Y-m-d')) {
            $this->setFlash('danger', 'La nouvelle date d\'échéance ne peut pas être dans le passé.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $success = $this->installmentModel->reschedule($installmentId, $newDate, $penalty);
        if (!$success) {
            $this->setFlash('danger', 'Impossible de replanifier cette mensualité.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $typeLabel = LoanSimulationRepository::typeQualifier((string) $loan['loan_type']);

        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_INSTALLMENT_RESCHEDULED, [
            'installment_id' => $installmentId,
            'loan_id'        => $loanId,
            'new_due_date'   => $newDate,
            'penalty'        => $penalty,
            'new_amount'     => round((float) $installment['principal'] + (float) $installment['interest'] + $penalty, 2),
        ], targetAccountId: (int) $loan['account_id']);

        $notifBody = sprintf(
            'La mensualité du %s (crédit %s #%d) a été replanifiée au %s.',
            date('d/m/Y', strtotime($installment['due_date'])),
            $typeLabel,
            $loanId,
            date('d/m/Y', strtotime($newDate))
        );
        if ($penalty > 0) {
            $notifBody .= sprintf(
                ' Une pénalité de retard de %s € a été ajoutée.',
                number_format($penalty, 2, ',', ' ')
            );
        }
        $this->notifModel->notify(
            (int) $loan['user_id'],
            'loan_installment_due',
            'Mensualité replanifiée',
            $notifBody,
            '/loans/' . $loanId
        );

        $this->setFlash('success', sprintf(
            'Mensualité replanifiée au %s.%s',
            date('d/m/Y', strtotime($newDate)),
            $penalty > 0 ? sprintf(' Pénalité de %s € ajoutée.', number_format($penalty, 2, ',', ' ')) : ''
        ));
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Modifier la pénalité d'une échéance ──────────────────────────────────

    public function updatePenalty(string $id, string $iid)
    {

        $modId         = $this->getCurrentUserId();
        $loanId        = (int) $id;
        $installmentId = (int) $iid;

        $installment = $this->installmentModel->find($installmentId);
        if (!$installment || (int) $installment['loan_id'] !== $loanId) {
            $this->setFlash('danger', 'Échéance introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($installment['status'] !== LoanInstallmentRepository::STATUS_PENDING) {
            $this->setFlash('danger', 'La pénalité ne peut être modifiée que sur une échéance en attente.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $loan = $this->loanModel->find($loanId);
        if (!$loan || !in_array($loan['status'], [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_PENDING], true)) {
            $this->setFlash('danger', 'Crédit introuvable ou dans un état invalide.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $data       = $this->getPostData(['penalty']);
        $penalty    = max(0.0, round((float) str_replace(',', '.', $data['penalty'] ?? '0'), 2));
        $oldPenalty = round((float) ($installment['penalty'] ?? 0), 2);

        $success = $this->installmentModel->updatePenalty($installmentId, $penalty);
        if (!$success) {
            $this->setFlash('danger', 'Impossible de modifier la pénalité.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_INSTALLMENT_PENALTY_UPDATED, [
            'installment_id' => $installmentId,
            'old_penalty'    => $oldPenalty,
            'new_penalty'    => $penalty,
            'new_amount'     => round((float) $installment['principal'] + (float) $installment['interest'] + $penalty, 2),
        ], targetAccountId: (int) $loan['account_id']);

        $ownerId   = (int) ($loan['user_id'] ?? 0);
        $typeLabel = LoanSimulationRepository::typeQualifier((string) $loan['loan_type']);
        if ($ownerId) {
            $msg = $penalty > 0
                ? sprintf(
                    'La pénalité de retard de votre mensualité du %s (crédit %s #%d) a été modifiée à %s €.',
                    date('d/m/Y', strtotime($installment['due_date'])),
                    $typeLabel, $loanId,
                    number_format($penalty, 2, ',', ' ')
                )
                : sprintf(
                    'La pénalité de retard de votre mensualité du %s (crédit %s #%d) a été supprimée.',
                    date('d/m/Y', strtotime($installment['due_date'])),
                    $typeLabel, $loanId
                );
            $this->notifModel->notify($ownerId, 'loan_penalty_updated', 'Pénalité de retard modifiée', $msg, '/loans/' . $loanId);
        }

        $this->setFlash('success', $penalty > 0
            ? sprintf('Pénalité mise à jour : %s €.', number_format($penalty, 2, ',', ' '))
            : 'Pénalité supprimée.'
        );
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Annuler une échéance ─────────────────────────────────────────────────

    public function cancelInstallment(string $id, string $iid)
    {

        $loanId        = (int) $id;
        $installmentId = (int) $iid;

        $installment = $this->installmentModel->find($installmentId);
        if (!$installment || (int) $installment['loan_id'] !== $loanId) {
            $this->setFlash('danger', 'Échéance introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($installment['status'] !== LoanInstallmentRepository::STATUS_PENDING) {
            $this->setFlash('danger', 'Seules les échéances en attente peuvent être annulées.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $this->installmentModel->cancel($installmentId);
        $this->setFlash('success', 'Échéance annulée.');
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Annulation d'un crédit par la modération ─────────────────────────────

    /**
     * Réaffecte un crédit orphelin (account_id NULL) à un autre compte du
     * contractant. Utilisé après suppression du compte de prélèvement initial.
     */
    public function reassign(string $id)
    {

        $modId  = $this->getCurrentUserId();
        $loanId = (int) $id;
        $loan   = $this->loanModel->find($loanId);

        if (!$loan) {
            $this->setFlash('danger', 'Crédit introuvable.');
            $this->redirect('/moderation/loans');
            return;
        }

        if (!empty($loan['account_id'])) {
            $this->setFlash('danger', 'Ce crédit est déjà rattaché à un compte. La réaffectation est réservée aux crédits dont le compte de prélèvement a été supprimé.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if (!in_array($loan['status'], [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_PENDING], true)) {
            $this->setFlash('danger', 'Seuls les crédits actifs ou en attente d\'acceptation peuvent être réaffectés.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $newAccountId = (int) (request()->post('new_account_id') ?? 0);
        if ($newAccountId <= 0) {
            $this->setFlash('danger', 'Veuillez sélectionner un compte de prélèvement.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $newAccount = $this->accountModel->find($newAccountId);
        if (!$newAccount) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        // Le compte doit appartenir au contractant et être actif
        if ((int) $newAccount['user_id'] !== (int) $loan['user_id']) {
            $this->setFlash('danger', 'Le compte sélectionné n\'appartient pas au contractant du crédit.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if (!empty($newAccount['disabled_at'])) {
            $this->setFlash('danger', 'Le compte sélectionné est en cours de résiliation. Choisissez un compte actif.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $this->loanModel->reassignAccount($loanId, $newAccountId);

        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_REASSIGNED, [
            'loan_id'         => $loanId,
            'new_account_id'  => $newAccountId,
            'new_account'     => $newAccount['name'] ?? '?',
        ], targetAccountId: $newAccountId, targetUserId: (int) $loan['user_id']);

        $typeLabel = LoanSimulationRepository::typeQualifier((string) $loan['loan_type']);
        $this->notifModel->notify(
            (int) $loan['user_id'],
            'loan_account_reassigned',
            'Compte de prélèvement réaffecté',
            sprintf(
                'Votre crédit %s #%d est désormais prélevé sur le compte « %s ».',
                $typeLabel,
                $loanId,
                $newAccount['name'] ?? ''
            ),
            '/loans/' . $loanId
        );

        $this->setFlash('success', sprintf(
            'Crédit #%d réaffecté au compte « %s ».',
            $loanId,
            $newAccount['name'] ?? ''
        ));
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Annulation d'un crédit par la modération ─────────────────────────────
    public function cancelLoan(string $id)
    {

        $modId  = $this->getCurrentUserId();
        $loanId = (int) $id;
        $loan   = $this->loanModel->find($loanId);

        if (!$loan || in_array($loan['status'], [LoanRepository::STATUS_CANCELLED, LoanRepository::STATUS_CLOSED, LoanRepository::STATUS_REJECTED], true)) {
            $this->setFlash('danger', 'Ce crédit ne peut pas être annulé.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $accountId = (int) $loan['account_id'];
        $userId    = (int) $loan['user_id'];
        $amount    = (float) $loan['amount'];
        $typeLabel = LoanSimulationRepository::typeQualifier((string) $loan['loan_type']);

        // ── 1. Si les fonds ont été versés lors de l'acceptation, les récupérer ──
        $debitTxId = null;
        if (!empty($loan['disburse_funds']) && !empty($loan['credit_tx_id'])) {
            $debitTxId = $this->transactionModel->addTransaction(
                $accountId,
                'expense',
                $amount,
                'Autre',
                sprintf('Annulation crédit %s #%d — récupération des fonds', $typeLabel, $loanId),
                $modId
            );
        }

        // ── 2. Rembourser chaque mensualité déjà payée ───────────────────────
        $paidInstallments = $this->installmentModel->getPaidByLoan($loanId);
        $refundTotal = 0.0;
        foreach ($paidInstallments as $inst) {
            $instAmount = (float) $inst['amount'];
            $refundTxId = $this->transactionModel->addTransaction(
                $accountId,
                'income',
                $instAmount,
                'Autre',
                sprintf('Remboursement mensualité #%d — annulation crédit #%d', (int) $inst['id'], $loanId),
                $modId
            );
            $this->installmentModel->markRefunded((int) $inst['id'], $refundTxId);
            $this->loanModel->decrementRepaid($loanId, $instAmount);
            $refundTotal += $instAmount;
        }

        // ── 3. Annuler les mensualités encore en attente ─────────────────────
        $pendingInstallments = $this->installmentModel->findBy(['loan_id' => $loanId, 'status' => LoanInstallmentRepository::STATUS_PENDING]);
        foreach ($pendingInstallments as $inst) {
            $this->installmentModel->cancel((int) $inst['id']);
        }

        // ── 4. Marquer le crédit comme annulé ────────────────────────────────
        $this->loanModel->cancel($loanId, $debitTxId);

        // ── 5. Recalcul de sécurité : amount_repaid depuis les mensualités ──
        //      (filet de sécurité contre tout décalage numérique ou appel partiel)
        $this->loanModel->recalculateAmountRepaid($loanId);

        // ── 5. Audit + notification ──────────────────────────────────────────
        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_CANCELLED, [
            'loan_id'          => $loanId,
            'amount'           => $amount,
            'debit_recovery'   => $debitTxId !== null,
            'refund_total'     => $refundTotal,
            'installments_refunded' => count($paidInstallments),
        ], targetAccountId: $accountId);

        $notifBody = sprintf(
            'Votre crédit %s #%d a été annulé par la modération.',
            $typeLabel,
            $loanId
        );
        if ($debitTxId !== null) {
            $notifBody .= sprintf(' Un débit de %s € a été effectué pour récupérer les fonds versés.', number_format($amount, 2, ',', ' '));
        }
        if ($refundTotal > 0) {
            $notifBody .= sprintf(' %s € de mensualités ont été remboursés.', number_format($refundTotal, 2, ',', ' '));
        }
        $this->notifModel->notify($userId, 'loan_closed', 'Crédit annulé', $notifBody, '/loans');

        $this->setFlash('warning', sprintf(
            'Crédit #%d annulé.%s%s',
            $loanId,
            $debitTxId !== null ? sprintf(' Débit de %s € effectué.', number_format($amount, 2, ',', ' ')) : '',
            $refundTotal > 0 ? sprintf(' %s € remboursés (%d mensualité(s)).', number_format($refundTotal, 2, ',', ' '), count($paidInstallments)) : ''
        ));
        $this->redirect('/moderation/loans');
    }

    // ── Remboursement d'une mensualité ────────────────────────────────────────

    public function refundInstallment(string $id, string $iid)
    {

        $modId         = $this->getCurrentUserId();
        $loanId        = (int) $id;
        $installmentId = (int) $iid;

        $installment = $this->installmentModel->find($installmentId);
        if (!$installment || (int) $installment['loan_id'] !== $loanId) {
            $this->setFlash('danger', 'Échéance introuvable.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        if ($installment['status'] !== LoanInstallmentRepository::STATUS_PAID) {
            $this->setFlash('danger', 'Seules les mensualités payées peuvent être remboursées.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $loan = $this->loanModel->find($loanId);
        if (!$loan || !in_array($loan['status'], [LoanRepository::STATUS_ACTIVE, LoanRepository::STATUS_CLOSED], true)) {
            $this->setFlash('danger', 'Crédit introuvable ou dans un état qui ne permet pas le remboursement.');
            $this->redirect('/moderation/loans/' . $loanId);
            return;
        }

        $accountId  = (int) $loan['account_id'];
        $userId     = (int) $loan['user_id'];
        $amount     = (float) $installment['amount'];
        $typeLabel  = LoanSimulationRepository::typeQualifier((string) $loan['loan_type']);

        $refundTxId = $this->transactionModel->addTransaction(
            $accountId,
            'income',
            $amount,
            'Autre',
            sprintf('Remboursement mensualité #%d — crédit %s #%d', $installmentId, $typeLabel, $loanId),
            $modId
        );

        $this->installmentModel->markRefunded($installmentId, $refundTxId);
        $this->loanModel->decrementRepaid($loanId, $amount);
        $reopened = $this->loanModel->reopenIfNeeded($loanId);

        AuditLogRepository::log($modId, AuditLogRepository::ACTION_LOAN_INSTALLMENT_REFUNDED, [
            'installment_id' => $installmentId,
            'loan_id'        => $loanId,
            'amount'         => $amount,
            'refund_tx_id'   => $refundTxId,
            'loan_reopened'  => $reopened,
        ], targetAccountId: $accountId);

        $this->notifModel->notify(
            $userId,
            'loan_installment_due',
            'Mensualité remboursée',
            sprintf(
                'La mensualité de %s € du %s (crédit %s #%d) vous a été remboursée par la modération.',
                number_format($amount, 2, ',', ' '),
                date('d/m/Y', strtotime($installment['due_date'])),
                $typeLabel,
                $loanId
            ),
            '/loans/' . $loanId
        );

        $this->setFlash('success', sprintf(
            'Mensualité de %s € remboursée.%s',
            number_format($amount, 2, ',', ' '),
            $reopened ? ' Le crédit a été réouvert (mensualités restantes à payer).' : ''
        ));
        $this->redirect('/moderation/loans/' . $loanId);
    }

    // ── Exécution manuelle des mensualités ───────────────────────────────────

    public function processInstallments()
    {

        $guardianshipModel = new GuardianshipRepository();

        $notifyWithGuardians = function (
            int    $userId,
            string $type,
            string $title,
            string $body
        ) use ($guardianshipModel): void {
            $link = '/loans';
            $this->notifModel->notify($userId, $type, $title, $body, $link);
            foreach ($guardianshipModel->getGuardiansOf($userId) as $g) {
                $this->notifModel->notify((int) $g['guardian_user_id'], $type, $title, $body, $link);
            }
        };

        $dueInstallments = $this->installmentModel->getDue();

        if (empty($dueInstallments)) {
            $this->setFlash('info', 'Aucune mensualité échue à traiter.');
            $this->redirect('/moderation/loans');
            return;
        }

        $executed = 0;
        $failed   = 0;

        foreach ($dueInstallments as $inst) {
            $installmentId = (int) $inst['id'];
            $loanId        = (int) $inst['loan_id'];
            $accountId     = (int) $inst['account_id'];
            $userId        = (int) $inst['user_id'];
            $amount        = (float) $inst['amount'];
            $dueDate       = $inst['due_date'];
            $currency      = $inst['currency'] ?? 'EUR';
            $accountName   = $inst['account_name'] ?? ('Compte #' . $accountId);

            $account = $this->accountModel->find($accountId);
            if (!$account) {
                $this->installmentModel->markFailed($installmentId);
                $failed++;
                continue;
            }

            if ($this->accountModel->isFrozen($accountId) || $this->accountModel->isDisabled($accountId)) {
                $isFrozen = $this->accountModel->isFrozen($accountId);
                $reason   = $isFrozen ? 'gelé' : 'en résiliation';
                $this->installmentModel->markFailed($installmentId);
                AuditLogRepository::log(null, AuditLogRepository::ACTION_LOAN_INSTALLMENT_FAILED, [
                    'installment_id' => $installmentId,
                    'loan_id'        => $loanId,
                    'reason'         => 'compte_' . ($isFrozen ? 'gelé' : 'résiliation'),
                ], targetAccountId: $accountId);
                $notifyWithGuardians($userId,
                    'loan_installment_failed',
                    'Mensualité de crédit échouée',
                    sprintf(
                        'Le prélèvement de %s %s du %s (crédit #%d) a échoué : votre compte « %s » est actuellement %s.',
                        number_format($amount, 2, ',', ' '),
                        $currency,
                        date('d/m/Y', strtotime($dueDate)),
                        $loanId,
                        $accountName,
                        $reason
                    )
                );
                $failed++;
                continue;
            }

            $balance   = $this->accountModel->getBalance($accountId);
            $overdraft = (float) ($account['overdraft'] ?? 0.0);
            if ($balance + $overdraft < $amount) {
                $this->installmentModel->markFailed($installmentId);
                AuditLogRepository::log(null, AuditLogRepository::ACTION_LOAN_INSTALLMENT_FAILED, [
                    'installment_id' => $installmentId,
                    'loan_id'        => $loanId,
                    'balance'        => $balance,
                    'required'       => $amount,
                ], targetAccountId: $accountId);
                $notifyWithGuardians($userId,
                    'loan_installment_failed',
                    'Mensualité de crédit échouée — solde insuffisant',
                    sprintf(
                        'Le prélèvement de %s %s du %s (crédit #%d) a échoué faute de provision sur le compte « %s ».',
                        number_format($amount, 2, ',', ' '),
                        $currency,
                        date('d/m/Y', strtotime($dueDate)),
                        $loanId,
                        $accountName
                    )
                );
                $failed++;
                continue;
            }

            try {
                $txId = $this->transactionModel->addTransaction(
                    $accountId,
                    'expense',
                    $amount,
                    'Autre',
                    sprintf('Remboursement crédit #%d — échéance du %s', $loanId, date('d/m/Y', strtotime($dueDate))),
                    $userId
                );

                $this->installmentModel->markPaid($installmentId, $txId);
                $closed = $this->loanModel->recordRepayment($loanId, $amount);

                AuditLogRepository::log(null, AuditLogRepository::ACTION_LOAN_INSTALLMENT_PAID, [
                    'installment_id' => $installmentId,
                    'loan_id'        => $loanId,
                    'amount'         => $amount,
                    'tx_id'          => $txId,
                ], targetAccountId: $accountId);

                $notifyWithGuardians($userId,
                    'loan_installment_due',
                    'Mensualité de crédit prélevée',
                    sprintf(
                        'Un montant de %s %s a été prélevé sur votre compte « %s » au titre du crédit #%d.',
                        number_format($amount, 2, ',', ' '),
                        $currency,
                        $accountName,
                        $loanId
                    )
                );

                if ($closed) {
                    AuditLogRepository::log(null, AuditLogRepository::ACTION_LOAN_CLOSED, [
                        'loan_id' => $loanId,
                    ], targetAccountId: $accountId);
                    $notifyWithGuardians($userId,
                        'loan_closed',
                        'Crédit soldé !',
                        sprintf('Félicitations ! Votre crédit #%d sur le compte « %s » est entièrement remboursé.', $loanId, $accountName)
                    );
                }

                $executed++;

            } catch (\Throwable) {
                try { $this->installmentModel->markFailed($installmentId); } catch (\Throwable) {}
                $failed++;
            }
        }

        $msg = sprintf('%d mensualité(s) traitée(s)', $executed);
        if ($failed > 0) {
            $msg .= sprintf(', %d échec(s)', $failed);
            $this->setFlash('warning', $msg . '.');
        } else {
            $this->setFlash('success', $msg . '.');
        }
        $this->redirect('/moderation/loans');
    }
}
