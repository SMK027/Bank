<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CheckRepository;
use App\Repositories\CheckbookRepository;
use App\Repositories\DeferredDebitRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\OverdraftAuthorizationRepository;
use App\Repositories\PaymentCardRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\UserRepository;

class TransactionController extends Controller
{
    /**
     * Date à partir de laquelle une carte bancaire est obligatoire
     * lors de l'enregistrement d'un débit différé.
     * Correspond à l'introduction de la liaison carte–débit différé (migration 049).
     */
    public const CARD_REQUIRED_SINCE = '2026-05-01 00:00:00';

    private AccountRepository $accountModel;
    private TransactionRepository $transactionModel;
    private UserRepository $userModel;
    private NotificationRepository $notifModel;
    private GuardianshipRepository $guardianshipModel;
    private DeferredDebitRepository $deferredDebitModel;
    private PaymentCardRepository $cardModel;
    private CheckbookRepository $checkbookModel;
    private CheckRepository $checkModel;

    public function __construct()
    {
        $this->accountModel       = new AccountRepository();
        $this->transactionModel   = new TransactionRepository();
        $this->userModel          = new UserRepository();
        $this->notifModel         = new NotificationRepository();
        $this->guardianshipModel  = new GuardianshipRepository();
        $this->deferredDebitModel = new DeferredDebitRepository();
        $this->cardModel          = new PaymentCardRepository();
        $this->checkbookModel     = new CheckbookRepository();
        $this->checkModel         = new CheckRepository();
    }

    public function create(string $accountId)
    {
        $this->requireFeature('transactions.create');

        $accId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $data = $this->getPostData(['type', 'amount', 'category', 'comment', 'scheduled_at', 'card_id', 'checkbook_id', 'check_payee']);

        if (empty($data['type']) || empty($data['amount']) || empty($data['category'])) {
            $this->setFlash('danger', 'Le type, le montant et la catégorie sont requis.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!in_array($data['type'], ['income', 'expense'], true)) {
            $this->setFlash('danger', 'Type de transaction invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!TransactionRepository::isValidCategory($data['category'], $data['type'])) {
            $this->setFlash('danger', 'Catégorie invalide pour ce type d\'opération.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $amount = parse_amount($data['amount']) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être positif.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Traiter la date programmée
        $scheduledAt = null;
        if (!empty($data['scheduled_at'])) {
            $dt = parse_datetime_input($data['scheduled_at']);
            if (!$dt) {
                $this->setFlash('danger', 'La date programmée est invalide (format attendu : jj/mm/aaaa hh:mm).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            if (!$this->isModerator() && $dt->getTimestamp() <= time()) {
                $this->setFlash('danger', 'La date programmée doit être dans le futur.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $scheduledAt = $dt->format('Y-m-d H:i:s');
        }

        // Bloquer les opérations sortantes si le compte est gelé
        if ($data['type'] === 'expense' && $this->accountModel->isFrozen($accId)) {
            $this->setFlash('danger', 'Ce compte est gelé. Les opérations sortantes sont impossibles.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Bloquer toutes les opérations manuelles si le compte est désactivé (hors modérateurs)
        if ($this->accountModel->isDisabled($accId) && !$this->isModerator()) {
            $this->setFlash('danger', 'Ce compte est en cours de résiliation. Aucune opération manuelle n\'est possible.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Vérifier le découvert pour les dépenses (ignoré pour les modérateurs)
        // On utilise le solde futur (incl. opérations programmées) pour le contrôle
        if ($data['type'] === 'expense' && !$this->isModerator()) {
            $account   = $this->accountModel->find($accId);
            $balance   = $this->accountModel->getFutureBalance($accId);
            $overdraft = (float) ($account['overdraft'] ?? 0);
            $accountType = $account['type'] ?? 'standard';

            // Intégrer l'autorisation de dépassement émise par la modération
            $authModel  = new OverdraftAuthorizationRepository();
            $extraLimit = $authModel->getExtraLimitForAccount($accId);
            $overdraft += $extraLimit;
            $hasAuth    = $extraLimit > 0.0;

            $wouldExceed = ($balance - $amount) < -$overdraft;

            if ($wouldExceed) {
                // Bloquer définitivement si le type de compte interdit le découvert
                // et qu'aucune autorisation de modération n'est active
                if (!\App\Repositories\AccountRepository::typeAllowsOverdraft($accountType) && !$hasAuth) {
                    $this->setFlash('danger', 'Opération impossible : ce type de compte (' . (\App\Repositories\AccountRepository::TYPES[$accountType]['label'] ?? $accountType) . ') ne permet pas le solde négatif.');
                    $this->redirect('/accounts/' . $accountId);
                    return;
                }

                // Le dépassement du découvert est réservé à la modération
                // (ce bloc ne s'exécute que pour les utilisateurs).
                $this->setFlash('danger', sprintf(
                    'Découvert dépassé : solde prévu %s %s pour un découvert autorisé de %s %s. Opération refusée.',
                    number_format($balance - $amount, 2, ',', ' '),
                    $account['currency'] ?? '',
                    number_format($overdraft, 2, ',', ' '),
                    $account['currency'] ?? ''
                ));
                $this->redirect('/accounts/' . $accountId);
                return;
            }
        }

        // Vérifier le plafond d'épargne pour les entrées
        if ($data['type'] === 'income') {
            $account = $this->accountModel->find($accId);
            if ($account && AccountRepository::typeHasCap($account['type'] ?? '')) {
                $tCap = (float) ($account['cap'] ?? 0);
                if ($tCap > 0) {
                    $currentBalance = $this->accountModel->getFutureBalance($accId);
                    if ($currentBalance + $amount > $tCap) {
                        $this->setFlash('danger', sprintf(
                            'Opération impossible : ce compte épargne a un plafond de %s %s. Solde actuel : %s %s.',
                            number_format($tCap, 2, ',', ' '),
                            $account['currency'],
                            number_format($currentBalance, 2, ',', ' '),
                            $account['currency']
                        ));
                        $this->redirect('/accounts/' . $accountId);
                        return;
                    }
                }
            }
        }

        // Carte bancaire associée (facultatif, dépenses uniquement)
        $cardId = null;
        if ($data['type'] === 'expense' && !empty($data['card_id'])) {
            $cardId = (int) $data['card_id'];
            $card   = $this->cardModel->find($cardId);
            if (!$card || (int) $card['account_id'] !== $accId) {
                $this->setFlash('danger', 'Carte introuvable ou non associée à ce compte.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            // Vérification du plafond mensuel (sans bypass possible)
            if (isset($card['monthly_limit']) && $card['monthly_limit'] !== null) {
                $limit   = (float) $card['monthly_limit'];
                $already = $this->cardModel->getMonthlyTotal($cardId);
                if ($already + $amount > $limit) {
                    $remaining = max(0.0, $limit - $already);
                    $this->setFlash('danger', sprintf(
                        'Plafond mensuel insuffisant pour la carte %s. Déjà utilisé : %s € / %s €. Montant demandé : %s €. Disponible : %s €.',
                        PaymentCardRepository::mask($card['card_number']),
                        fmt_number((float) $already), fmt_number((float) $limit), fmt_number((float) $amount), fmt_number((float) $remaining)
                    ));
                    $this->redirect('/accounts/' . $accountId);
                    return;
                }
            }
        }

        // Seuil d'alerte : capturer le solde actuel avant l'opération (dépense immédiate uniquement)
        $balanceBefore = ($data['type'] === 'expense' && $scheduledAt === null)
            ? $this->accountModel->getBalance($accId)
            : 0.0;

        // ── Paiement par chèque ──────────────────────────────────────────────
        $checkbookId = ($data['type'] === 'expense' && !empty($data['checkbook_id']))
            ? (int) $data['checkbook_id']
            : null;

        if ($checkbookId !== null) {
            // Valider le chéquier (actif, lié au compte)
            $checkbook = $this->checkbookModel->find($checkbookId);
            if (!$checkbook
                || (int) $checkbook['account_id'] !== $accId
                || $checkbook['status'] !== 'active'
            ) {
                $this->setFlash('danger', 'Chéquier invalide ou en opposition.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }

            // Carte et chèque sont mutuellement exclusifs
            $cardId = null;

            // La transaction est enregistrée en attente (scheduled_at sentinel)
            $scheduledAt = CheckRepository::PENDING_SCHEDULED_AT;

            $payee = mb_substr(trim($data['check_payee'] ?? ''), 0, 150);

            // 1. Créer la transaction en attente (check_id = null pour l'instant — mis à jour après)
            $txId = $this->transactionModel->addTransaction(
                $accId,
                'expense',
                $amount,
                $data['category'],
                $data['comment'],
                $userId,
                $scheduledAt,
                null // card_id
            );

            // 2. Créer le chèque lié à cette transaction
            $checkId = $this->checkModel->emit($checkbookId, $amount, $payee, $txId);

            // 3. Lier le chèque à la transaction
            $this->transactionModel->update($txId, ['check_id' => $checkId]);

            $nextNum = $this->checkModel->find($checkId)['check_number'] ?? '?';
            $this->setFlash('success', sprintf(
                'Dépense enregistrée par chèque n°%s — en attente de confirmation d\'encaissement.',
                $nextNum
            ));
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        // ────────────────────────────────────────────────────────────────────

        $this->transactionModel->addTransaction(
            $accId,
            $data['type'],
            $amount,
            $data['category'],
            $data['comment'],
            $userId,
            $scheduledAt,
            $cardId
        );

        // Vérification du franchissement du seuil d'alerte (dépense immédiate uniquement)
        if ($data['type'] === 'expense' && $scheduledAt === null) {
            $alertAccount = $account ?? $this->accountModel->find($accId);
            if (AccountRepository::crossedAlertThreshold($alertAccount, $balanceBefore, $balanceBefore - $amount)) {
                $this->notifModel->sendBalanceAlert(
                    (int) $alertAccount['user_id'],
                    $alertAccount,
                    $balanceBefore - $amount,
                    $this->guardianshipModel
                );
            }
        }

        $label = $data['type'] === 'income' ? 'Entrée' : 'Dépense';
        $msg   = $scheduledAt
            ? $label . ' programmée pour le ' . date('d/m/Y H:i', strtotime($scheduledAt)) . '.'
            : $label . ' enregistrée avec succès.';
        $this->setFlash('success', $msg);
        $this->redirect('/accounts/' . $accountId);
    }

    public function deleteTransaction(string $accountId, string $transactionId)
    {
        $this->requireFeature('transactions.edit');

        $accId  = (int) $accountId;
        $txId   = (int) $transactionId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $account = $this->accountModel->find($accId);
        if (($account['type'] ?? '') === 'event') {
            $this->setFlash('danger', 'La suppression et la modification des opérations sont désactivées sur les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $transaction = $this->transactionModel->find($txId);
        if (!$transaction || (int) $transaction['account_id'] !== $accId) {
            $this->setFlash('danger', 'Transaction introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Utilisateurs : uniquement les transactions des 7 derniers jours
        if (!$this->isModerator()) {
            $createdAt = strtotime($transaction['created_at'] ?? '');
            if (!$createdAt || (time() - $createdAt) > 7 * 86400) {
                $this->setFlash('danger', 'Cette opération date de plus de 7 jours et ne peut plus être supprimée.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
        }

        if ($this->transactionModel->getProtectedIds([$txId]) !== []) {
            $this->setFlash('danger', 'Cette transaction est liée à un virement ou un prélèvement automatique. Pour l\'annuler, utilisez la gestion dédiée (annulation du virement ou rejet du prélèvement).');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Transactions issues d'un débit différé exécuté :
        // non supprimables par les utilisateurs normaux (traçabilité comptable).
        if (!$this->isModerator() && $this->deferredDebitModel->getExecutedTransactionIds([$txId]) !== []) {
            $this->setFlash('danger', 'Cette opération est liée à un débit différé exécuté et ne peut pas être supprimée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Relevé de débits différés supprimé par la modération : le sort des
        // débits regroupés doit être choisi explicitement (annulation ou remise
        // en attente), avant la suppression qui rompt le lien.
        $linkedDeferred = $this->deferredDebitModel->getByTransactionId($txId);
        $deferredAction = (string) ($this->getPostData(['deferred_action'])['deferred_action'] ?? '');
        if ($linkedDeferred !== [] && !in_array($deferredAction, ['cancel', 'pending'], true)) {
            $this->setFlash('danger', sprintf(
                'Cette opération regroupe %d débit(s) différé(s) : choisissez s\'ils doivent être annulés ou remis en attente.',
                count($linkedDeferred)
            ));
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Opérations issues d'une action de modération (TPE, annulation de
        // virement, annulation/remboursement de crédit, rejet de prélèvement…) :
        // non supprimables afin de garantir la traçabilité comptable.
        if (TransactionRepository::isModerationOnly($transaction)) {
            $this->setFlash('danger', 'Cette opération a été générée par la modération et ne peut pas être supprimée manuellement.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Restituer le quota mensuel carte si la transaction supprimée est
        // une dépense avec carte associée (schedulée ou immédiate).
        if (($transaction['type'] ?? '') === 'expense' && !empty($transaction['card_id'])) {
            $this->cardModel->restoreMonthlySpent(
                (int) $transaction['card_id'],
                (float) $transaction['amount'],
                isCancellation: true
            );
        }

        foreach ($linkedDeferred as $dd) {
            $ddId = (int) $dd['id'];
            if ($deferredAction === 'cancel') {
                $this->deferredDebitModel->update($ddId, [
                    'status'         => DeferredDebitRepository::STATUS_CANCELLED,
                    'transaction_id' => null,
                ]);
            } else {
                $this->deferredDebitModel->update($ddId, [
                    'status'         => DeferredDebitRepository::STATUS_PENDING,
                    'transaction_id' => null,
                    'executed_at'    => null,
                ]);
            }
            AuditLogRepository::log($userId, $deferredAction === 'cancel' ? 'deferred_debit.cancel' : 'deferred_debit.reset', [
                'deferred_debit_id' => $ddId,
                'amount'            => (float) $dd['amount'],
                'reason'            => 'statement_deleted',
                'tx_id'             => $txId,
            ], targetAccountId: $accId);
        }

        $this->transactionModel->delete($txId);
        $this->setFlash('success', match (true) {
            $linkedDeferred === []       => 'Transaction supprimée.',
            $deferredAction === 'cancel' => sprintf('Relevé supprimé : %d débit(s) différé(s) annulé(s).', count($linkedDeferred)),
            default                      => sprintf('Relevé supprimé : %d débit(s) différé(s) remis en attente, ils seront imputés de nouveau au prochain traitement.', count($linkedDeferred)),
        });
        $this->redirect('/accounts/' . $accountId);
    }

    // ── MODIFICATION DE TRANSACTIONS ─────────────────────────────────────────

    /**
     * Modifier les dates d'une transaction exécutée.
     * Utilisateurs : dans les 7 jours. Modérateurs : toutes.
     * Transactions liées (virements/prélèvements) : non modifiables.
     */
    public function editTransaction(string $accountId, string $transactionId)
    {
        $this->requireFeature('transactions.edit');

        $accId = (int) $accountId;
        $txId  = (int) $transactionId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $account = $this->accountModel->find($accId);
        if (($account['type'] ?? '') === 'event') {
            $this->setFlash('danger', 'La suppression et la modification des opérations sont désactivées sur les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $transaction = $this->transactionModel->find($txId);
        if (!$transaction || (int) $transaction['account_id'] !== $accId) {
            $this->setFlash('danger', 'Transaction introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Transactions liées à un virement/prélèvement : non modifiables
        if ($this->transactionModel->getProtectedIds([$txId]) !== []) {
            $this->setFlash('danger', 'Cette transaction est liée à un virement ou un prélèvement et ne peut pas être modifiée directement.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Opérations issues d'une action de modération : non modifiables
        // (TPE, annulation de virement, annulation/remboursement de crédit,
        // rejet de prélèvement…), même par un modérateur.
        if (TransactionRepository::isModerationOnly($transaction)) {
            $this->setFlash('danger', 'Cette opération a été générée par la modération et ne peut pas être modifiée manuellement.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Utilisateurs : uniquement les transactions des 7 derniers jours
        if (!$this->isModerator()) {
            $createdAt = strtotime($transaction['created_at'] ?? '');
            if (!$createdAt || (time() - $createdAt) > 7 * 86400) {
                $this->setFlash('danger', 'Cette opération date de plus de 7 jours et ne peut plus être modifiée.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
        }

        $data = $this->getPostData(['created_at', 'scheduled_at']);
        $updates = [];

        // Date d'enregistrement
        if (!empty($data['created_at'])) {
            $dtCreated = parse_datetime_input($data['created_at']);
            if (!$dtCreated) {
                $this->setFlash('danger', 'Date d\'enregistrement invalide (format : jj/mm/aaaa hh:mm).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $updates['created_at'] = $dtCreated->format('Y-m-d H:i:s');
        }

        // Date d'exécution (si la transaction était programmée)
        if (!empty($data['scheduled_at'])) {
            $dtScheduled = parse_datetime_input($data['scheduled_at']);
            if (!$dtScheduled) {
                $this->setFlash('danger', 'Date d\'exécution invalide (format : jj/mm/aaaa hh:mm).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $updates['scheduled_at'] = $dtScheduled->format('Y-m-d H:i:s');
        }

        if (empty($updates)) {
            $this->setFlash('warning', 'Aucune modification apportée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->transactionModel->update($txId, $updates);
        $this->setFlash('success', 'Dates de l\'opération modifiées.');
        $this->redirect('/accounts/' . $accountId);
    }

    // ── EXCLUSION DU BUDGET ──────────────────────────────────────────────────

    /**
     * Bascule l'inclusion/exclusion d'une transaction dans le calcul des budgets.
     * Accessible à tout utilisateur ayant accès au compte (propriétaire ou accès partagé).
     * Seules les dépenses exécutées peuvent être concernées.
     */
    public function toggleBudgetExclusion(string $accountId, string $transactionId)
    {

        $accId  = (int) $accountId;
        $txId   = (int) $transactionId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $account = $this->accountModel->find($accId);
        if (($account['type'] ?? '') === 'event') {
            $this->setFlash('danger', 'Le système de budget est désactivé sur les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $transaction = $this->transactionModel->find($txId);
        if (!$transaction || (int) $transaction['account_id'] !== $accId) {
            $this->setFlash('danger', 'Transaction introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($transaction['type'] !== 'expense') {
            $this->setFlash('danger', 'Seules les dépenses peuvent être exclues du budget.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Ne pas toggler les transactions encore programmées (non exécutées)
        if (!empty($transaction['scheduled_at']) && strtotime($transaction['scheduled_at']) > time()) {
            $this->setFlash('danger', 'Les opérations programmées ne sont pas encore comptabilisées dans le budget.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $nowExcluded = $this->transactionModel->toggleBudgetExclusion($txId);
        $msg = $nowExcluded
            ? 'Opération exclue du budget mensuel.'
            : 'Opération réintégrée dans le budget mensuel.';
        $this->setFlash('success', $msg);
        $this->redirect('/accounts/' . $accountId);
    }

    // ── DÉBITS DIFFÉRÉS ─────────────────────────────────────────────────────

    public function createDeferredDebit(string $accountId)
    {
        $this->requireFeature('deferred_debits');

        $accId  = (int) $accountId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $account = $this->accountModel->find($accId);
        if (!$account || empty($account['deferred_debit_enabled'])) {
            $this->setFlash('danger', 'Le débit différé n\'est pas activé sur ce compte.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $data = $this->getPostData(['kind', 'amount', 'category', 'comment', 'operation_date', 'period_end_date', 'force_override', 'card_id']);

        // Nature : achat (défaut), frais bancaires (modération) ou avoir
        $kind = (string) ($data['kind'] ?? '') !== '' ? (string) $data['kind'] : DeferredDebitRepository::KIND_PURCHASE;
        if (!DeferredDebitRepository::isValidKind($kind)) {
            $this->setFlash('danger', 'Nature d\'opération invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        if ($kind === DeferredDebitRepository::KIND_FEE && !$this->isModerator()) {
            $this->setFlash('danger', 'Seule la modération peut facturer des frais bancaires.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        $isPurchase = $kind === DeferredDebitRepository::KIND_PURCHASE;
        $isRefund   = $kind === DeferredDebitRepository::KIND_REFUND;

        // Bloquer si compte gelé (opérations sortantes uniquement)
        if (!$isRefund && $this->accountModel->isFrozen($accId)) {
            $this->setFlash('danger', 'Ce compte est gelé. Les opérations sortantes sont impossibles.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Bloquer si compte désactivé (hors modérateurs)
        if ($this->accountModel->isDisabled($accId) && !$this->isModerator()) {
            $this->setFlash('danger', 'Ce compte est en cours de résiliation.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (empty($data['amount']) || empty($data['category'])) {
            $this->setFlash('danger', 'Le montant et la catégorie sont requis.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!array_key_exists($data['category'], DeferredDebitRepository::categoriesForKind($kind))) {
            $this->setFlash('danger', 'Catégorie invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $amount = parse_amount($data['amount']) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être positif.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Vérification des fonds disponibles (solde à venir + découvert autorisé)
        $futureBalance = $this->accountModel->getFutureBalance($accId);
        $overdraft     = (float) ($account['overdraft'] ?? 0);
        $available     = $futureBalance + $overdraft;

        if (!$isRefund && $amount > $available) {
            if (!$this->isModerator() || empty($data['force_override'])) {
                $this->setFlash('danger', sprintf(
                    'Fonds insuffisants. Solde à venir : %s € (+ découvert %s € = %s € disponibles). Montant demandé : %s €.',
                    fmt_number((float) $futureBalance), fmt_number((float) $overdraft), fmt_number((float) $available), fmt_number((float) $amount)
                ));
                $this->redirect('/accounts/' . $accountId);
                return;
            }
        }

        // Vérification du plafond mensuel de la carte sélectionnée (sans bypass possible)
        // (frais et avoirs : carte facultative, sans impact sur le plafond)
        $cardId = !empty($data['card_id']) ? (int) $data['card_id'] : null;
        if ($cardId !== null) {
            $card = $this->cardModel->find($cardId);
            if (!$card || (int) $card['account_id'] !== $accId) {
                $this->setFlash('danger', 'Carte introuvable ou non associée à ce compte.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            if ($isPurchase && isset($card['monthly_limit']) && $card['monthly_limit'] !== null) {
                $limit   = (float) $card['monthly_limit'];
                $already = $this->cardModel->getMonthlyTotal($cardId);
                if ($already + $amount > $limit) {
                    $remaining = max(0.0, $limit - $already);
                    $this->setFlash('danger', sprintf(
                        'Plafond mensuel insuffisant pour la carte %s. Déjà utilisé : %s € / %s €. Montant demandé : %s €. Disponible : %s €.',
                        PaymentCardRepository::mask($card['card_number']),
                        fmt_number((float) $already), fmt_number((float) $limit), fmt_number((float) $amount), fmt_number((float) $remaining)
                    ));
                    $this->redirect('/accounts/' . $accountId);
                    return;
                }
            }
        }

        // Date de l'opération
        $operationDate = null;
        if (!empty($data['operation_date'])) {
            $dtOp = parse_datetime_input($data['operation_date']);
            if (!$dtOp) {
                $this->setFlash('danger', 'La date de l\'opération est invalide (format : jj/mm/aaaa hh:mm).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $operationDate = $dtOp->format('Y-m-d H:i:s');
        } else {
            $operationDate = date('Y-m-d H:i:s');
        }
        // Carte obligatoire pour les opérations datant du seuil d'introduction (migration 049) ou après
        if ($isPurchase && $operationDate >= self::CARD_REQUIRED_SINCE && $cardId === null) {
            $this->setFlash('danger', sprintf(
                'Une carte bancaire est obligatoire pour les opérations datant du %s ou après.',
                date('d/m/Y', strtotime(self::CARD_REQUIRED_SINCE))
            ));
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        // Date de fin de période (obligatoire, doit être dans le futur)
        if (empty($data['period_end_date'])) {
            $this->setFlash('danger', 'La date de fin de période est requise.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        $dtPeriod = parse_datetime_input($data['period_end_date']);
        if (!$dtPeriod) {
            $this->setFlash('danger', 'La date de fin de période est invalide (format : jj/mm/aaaa).');
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        if ($dtPeriod->format('Y-m-d') < date('Y-m-d')) {
            $this->setFlash('danger', 'La date de fin de période doit être aujourd\'hui ou dans le futur.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        // Délai minimum de 5 jours avant la date de fin de période
        $minDelayDays = 5;
        $today = new \DateTime('today');
        $period = new \DateTime($dtPeriod->format('Y-m-d'));
        $daysUntilPeriod = (int) $today->diff($period)->format('%r%a');
        if ($daysUntilPeriod < $minDelayDays) {
            $this->setFlash('danger', sprintf(
                'La date de fin de période doit être au moins %d jours après aujourd\'hui.',
                $minDelayDays
            ));
            $this->redirect('/accounts/' . $accountId);
            return;
        }
        $periodEndDate = $dtPeriod->format('Y-m-d');

        $this->deferredDebitModel->createDeferredDebit(
            $accId,
            $userId,
            $amount,
            $data['category'],
            $data['comment'] ?? '',
            $operationDate,
            $periodEndDate,
            $cardId,
            $kind
        );

        AuditLogRepository::log($userId, 'deferred_debit.create', [
            'kind'     => $kind,
            'amount'   => $amount,
            'category' => $data['category'],
        ], targetAccountId: $accId);

        $this->setFlash('success', sprintf(
            match ($kind) {
                DeferredDebitRepository::KIND_FEE    => 'Frais bancaires enregistrés en débit différé (%s €). Seront débités le %s.',
                DeferredDebitRepository::KIND_REFUND => 'Avoir enregistré en débit différé (%s €). Sera crédité le %s.',
                default                              => 'Opération à débit différé enregistrée (%s €). Sera débitée le %s.',
            },
            fmt_number((float) $amount),
            $dtPeriod->format('d/m/Y')
        ));
        $this->redirect('/accounts/' . $accountId);
    }

    public function cancelDeferredDebit(string $accountId, string $debitId)
    {
        $this->requireFeature('deferred_debits');

        $accId = (int) $accountId;
        $ddId  = (int) $debitId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        if (!$this->ensureEventAccountOperational($accId, '/accounts/' . $accountId)) {
            return;
        }

        $dd = $this->deferredDebitModel->find($ddId);
        if (!$dd || (int) $dd['account_id'] !== $accId || $dd['status'] !== DeferredDebitRepository::STATUS_PENDING) {
            $this->setFlash('danger', 'Opération introuvable ou déjà traitée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Frais bancaires : modification et annulation réservées à la modération
        if (($dd['kind'] ?? '') === DeferredDebitRepository::KIND_FEE && !$this->isModerator()) {
            $this->setFlash('danger', 'Ces frais bancaires ont été facturés par la modération et ne peuvent pas être modifiés.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Différés issus d'un paiement TPE : annulation réservée à la page
        // de modération des paiements TPE (y compris pour les modérateurs).
        if (str_starts_with((string) ($dd['comment'] ?? ''), '[TPE')) {
            $this->setFlash('danger', 'Ce débit différé provient d\'un paiement par carte (TPE) et doit être annulé depuis la page de modération des paiements TPE.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Verrou : plus aucune modification possible 7 jours après la fin de période
        $periodEndTs = strtotime($dd['period_end_date'] ?? '');
        if ($periodEndTs && (time() - $periodEndTs) > 7 * 86400) {
            $this->setFlash('danger', 'Cette opération ne peut plus être annulée : la date de fin de période est dépassée de plus de 7 jours.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->deferredDebitModel->cancel($ddId);
        $this->setFlash('success', 'Opération à débit différé annulée.');
        $this->redirect('/accounts/' . $accountId);
    }

    /**
     * Modifier les dates d'une opération à débit différé en attente.
     */
    public function editDeferredDebit(string $accountId, string $debitId)
    {
        $this->requireFeature('deferred_debits');

        $accId  = (int) $accountId;
        $ddId   = (int) $debitId;
        $userId = $this->getCurrentUserId();

        if (!$this->isModerator() && !$this->accountModel->hasAccess($accId, $userId)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $dd = $this->deferredDebitModel->find($ddId);
        if (!$dd || (int) $dd['account_id'] !== $accId) {
            $this->setFlash('danger', 'Opération introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Frais bancaires : modification et annulation réservées à la modération
        if (($dd['kind'] ?? '') === DeferredDebitRepository::KIND_FEE && !$this->isModerator()) {
            $this->setFlash('danger', 'Ces frais bancaires ont été facturés par la modération et ne peuvent pas être modifiés.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Différés issus d'un paiement TPE : édition réservée aux modérateurs.
        // Les utilisateurs sont redirigés vers la page de modération des
        // paiements TPE, qui reste le point d'entrée unique pour l'annulation
        // (réversion du crédit côté commerçant).
        if (str_starts_with((string) ($dd['comment'] ?? ''), '[TPE') && !$this->isModerator()) {
            $this->setFlash('danger', 'Ce débit différé provient d\'un paiement par carte (TPE) et doit être modifié depuis la page de modération des paiements TPE.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $isExecuted = $dd['status'] === DeferredDebitRepository::STATUS_EXECUTED;
        $isPending  = $dd['status'] === DeferredDebitRepository::STATUS_PENDING;

        if (!$isPending && !$isExecuted) {
            $this->setFlash('danger', 'Cette opération ne peut plus être modifiée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Verrou général : plus aucune modification possible (utilisateur ou modérateur)
        // 7 jours après la date de fin de période définie
        $periodEndTs = strtotime($dd['period_end_date'] ?? '');
        if ($periodEndTs && (time() - $periodEndTs) > 7 * 86400) {
            $this->setFlash('danger', 'Cette opération ne peut plus être modifiée : la date de fin de période est dépassée de plus de 7 jours.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $data = $this->getPostData(['operation_date', 'period_end_date']);
        $updates = [];

        // Date d'opération
        if (!empty($data['operation_date'])) {
            $dtOp = parse_datetime_input($data['operation_date']);
            if (!$dtOp) {
                $this->setFlash('danger', 'Date d\'opération invalide (format : jj/mm/aaaa hh:mm).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $updates['operation_date'] = $dtOp->format('Y-m-d H:i:s');
        }

        // Date de fin de période
        if (!empty($data['period_end_date'])) {
            $dtPeriod = parse_datetime_input($data['period_end_date']);
            if (!$dtPeriod) {
                $this->setFlash('danger', 'Date de fin de période invalide (format : jj/mm/aaaa).');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            // Pour les DD en attente, la date doit être dans le futur
            if ($isPending && $dtPeriod->format('Y-m-d') < date('Y-m-d')) {
                $this->setFlash('danger', 'La date de fin de période doit être aujourd\'hui ou dans le futur.');
                $this->redirect('/accounts/' . $accountId);
                return;
            }
            $updates['period_end_date'] = $dtPeriod->format('Y-m-d');
        }

        if (empty($updates)) {
            $this->setFlash('warning', 'Aucune modification apportée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->deferredDebitModel->update($ddId, $updates);

        // Pour les DD exécutés : le retirer du relevé de fin de période (opération
        // partagée par tout le groupe) et le repasser en attente
        if ($isExecuted) {
            if (!empty($dd['transaction_id'])) {
                $this->removeFromStatement((int) $dd['transaction_id'], $dd);
            }
            $this->deferredDebitModel->update($ddId, [
                'status'         => DeferredDebitRepository::STATUS_PENDING,
                'transaction_id' => null,
                'executed_at'    => null,
            ]);
            $this->setFlash('success', 'Débit différé modifié. Il a été retiré du relevé de fin de période et sera ré-exécuté à la prochaine échéance.');
        } else {
            $this->setFlash('success', 'Opération à débit différé modifiée.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    /**
     * Retire un débit différé exécuté de l'opération de relevé qui le regroupe :
     * le montant net du relevé est recalculé sur les débits restants, et
     * l'opération est supprimée si plus aucun débit ne s'y rattache ou si le net
     * devient nul.
     *
     * @param array<string, mixed> $removed
     */
    private function removeFromStatement(int $txId, array $removed): void
    {
        $remaining = array_values(array_filter(
            $this->deferredDebitModel->getByTransactionId($txId),
            static fn (array $d): bool => (int) $d['id'] !== (int) $removed['id']
        ));
        $net = round(array_sum(array_map(
            static fn (array $d): float => DeferredDebitRepository::signedAmount($d),
            $remaining
        )), 2);

        if ($remaining === [] || $net == 0.0) {
            foreach ($remaining as $d) {
                $this->deferredDebitModel->update((int) $d['id'], ['transaction_id' => null]);
            }
            $this->transactionModel->delete($txId);
            return;
        }

        $this->transactionModel->update($txId, [
            'type'    => $net < 0 ? 'expense' : 'income',
            'amount'  => abs($net),
            'comment' => \App\Services\DeferredDebitSettlement::statementComment(
                (string) ($remaining[0]['period_end_date'] ?? $removed['period_end_date']),
                count($remaining)
            ),
        ]);
    }

    private function ensureEventAccountOperational(int $accountId, string $redirect): bool
    {
        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect($redirect);
            return false;
        }

        if (!AccountRepository::manualOperationsAllowed((string) ($account['type'] ?? ''))) {
            $this->setFlash('danger', 'Les opérations manuelles sont désactivées sur les comptes événementiels.');
            $this->redirect($redirect);
            return false;
        }

        if (!$this->isModerator() && !AccountRepository::userManualOperationsAllowed((string) ($account['type'] ?? ''))) {
            $this->setFlash('danger', 'Un compte crédit ne fonctionne que par virements : les opérations manuelles sont réservées à la modération.');
            $this->redirect($redirect);
            return false;
        }

        $reason = AccountRepository::operationBlockedReason($account);
        if ($reason !== null) {
            $this->setFlash('danger', $reason);
            $this->redirect($redirect);
            return false;
        }

        return true;
    }
}
