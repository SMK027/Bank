<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use \App\Support\Jwt;
use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\LoginRateLimitRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\OverdraftAuthorizationRepository;
use App\Repositories\PaymentCardRepository;
use App\Repositories\PosStatusRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\UserRepository;

/**
 * API mobile dédiée à l'application TPE Expo.
 *
 * Authentification par JWT (Bearer). Réservée aux comptes professionnels
 * (au moins un compte de type `pro` actif) et aux modérateurs.
 *
 * Endpoints :
 *   POST /api/v1/mobile/login          { email, password }
 *   GET  /api/v1/mobile/status         (Bearer)
 *   POST /api/v1/mobile/transaction    (Bearer) { type, card_number, label, amount, account_id? }
 */
class MobileApiController extends ApiController
{
    private UserRepository $userModel;
    private AccountRepository $accountModel;
    private PaymentCardRepository $cardModel;
    private TransactionRepository $transactionModel;

    public function __construct()
    {
        $this->userModel        = new UserRepository();
        $this->accountModel     = new AccountRepository();
        $this->cardModel        = new PaymentCardRepository();
        $this->transactionModel = new TransactionRepository();
    }

    // ── Authentification ────────────────────────────────────────────────────

    public function login()
    {
        $body     = $this->getJsonBody();
        $email    = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            $this->error('Email et mot de passe requis.', 400);
        }

        $ip      = LoginRateLimitRepository::resolveClientIp();
        $limiter = new LoginRateLimitRepository();
        if ($limiter->isBlocked($ip)) {
            $this->error('Trop de tentatives. Réessayez plus tard.', 429);
        }

        $user = $this->userModel->findByEmail($email);
        if (!$user || !password_verify($password, $user['password'])) {
            $limiter->recordFailedAttempt($ip);
            $this->error('Identifiants invalides.', 401);
        }

        $isModerator = !empty($user['global_role']) && $user['global_role'] === 'moderator';
        $isPro       = UserRepository::isProfessional($user);

        if (!$isPro) {
            $accounts = $this->accountModel->getByUser((int) $user['id']);
            $isPro = !empty(array_filter(
                $accounts,
                fn(array $a) => ($a['type'] ?? '') === 'pro' && empty($a['disabled_at'])
            ));
        }

        if (!$isPro && !$isModerator) {
            $this->error('Accès réservé aux comptes professionnels et à la modération.', 403);
        }

        $limiter->clearIp($ip);

        $token = Jwt::encode([
            'user_id'     => (int) $user['id'],
            'email'       => $user['email'],
            'global_role' => $user['global_role'] ?? 'user',
            'scope'       => 'mobile_pos',
        ], 86400 * 7);

        $this->json([
            'success' => true,
            'token'   => $token,
            'user'    => $this->publicUser($user, $isModerator),
            'pos'     => $this->buildPosStatus($user, $isModerator),
        ]);
    }

    public function status()
    {
        $this->requireAuth();
        $user = $this->userModel->find((int) $this->userId);
        if (!$user) {
            $this->error('Utilisateur introuvable.', 404);
        }
        $isModerator = ($user['global_role'] ?? '') === 'moderator';
        $this->json([
            'success' => true,
            'user'    => $this->publicUser($user, $isModerator),
            'pos'     => $this->buildPosStatus($user, $isModerator),
        ]);
    }

    // ── Transaction ─────────────────────────────────────────────────────────

    public function transaction()
    {
        $this->requireAuth();
        $user = $this->userModel->find((int) $this->userId);
        if (!$user) {
            $this->error('Utilisateur introuvable.', 404);
        }
        $isModerator = ($user['global_role'] ?? '') === 'moderator';

        $posStatus = PosStatusRepository::current();
        if ($posStatus['is_disabled']) {
            $reason = !empty($posStatus['reason']) ? ' (motif : ' . $posStatus['reason'] . ')' : '';
            $this->error('Le TPE est actuellement désactivé par la modération' . $reason . '.', 403);
        }

        $body       = $this->getJsonBody();
        $type       = strtolower((string) ($body['type'] ?? ''));
        $cardNumber = (string) ($body['card_number'] ?? '');
        $label      = trim((string) ($body['label'] ?? ''));
        $amountRaw  = (string) ($body['amount'] ?? '');
        $amount     = (float) str_replace(',', '.', $amountRaw);
        $accountId  = (int) ($body['account_id'] ?? 0);

        if (!in_array($type, ['debit', 'credit'], true)) {
            $this->error('Type de transaction invalide.', 400);
        }
        if ($cardNumber === '') {
            $this->error('Numéro de carte requis.', 400);
        }
        if ($amount <= 0) {
            $this->error('Le montant doit être strictement positif.', 400);
        }
        if ($label === '') {
            $this->error('L\'intitulé de l\'opération est requis.', 400);
        }
        if (mb_strlen($label) > 120) {
            $this->error('Intitulé trop long (120 caractères max).', 400);
        }

        // Suspension TPE au niveau utilisateur (prioritaire — fonctionne même
        // si le commerçant ne possède aucun compte bancaire).
        if (!$isModerator && UserRepository::isPosSuspended($user)) {
            $msg = 'Votre accès au TPE est suspendu par la modération';
            if (!empty($user['pos_suspend_reason'])) {
                $msg .= ' (motif : ' . $user['pos_suspend_reason'] . ')';
            }
            $this->error($msg . '.', 403);
        }

        // Comptes pro éligibles (propres + partagés)
        ['all' => $allProAccounts, 'merchant' => $merchantAccounts] = $this->collectMerchantAccounts((int) $user['id']);

        // Fallback : tous les comptes pro sont suspendus individuellement.
        if (!$isModerator && empty($merchantAccounts) && !empty($allProAccounts)) {
            $reason = '';
            foreach ($allProAccounts as $a) {
                if (AccountRepository::isPosSuspended($a) && !empty($a['pos_suspend_reason'])) {
                    $reason = $a['pos_suspend_reason'];
                    break;
                }
            }
            $msg = 'Votre accès au TPE est suspendu par la modération';
            if ($reason !== '') {
                $msg .= ' (motif : ' . $reason . ')';
            }
            $this->error($msg . '.', 403);
        }

        // Sélection du compte marchand
        //  - DEBIT  : facultatif (0 ou absent => pas de crédit du commerçant)
        //  - CREDIT : obligatoire (par défaut le premier compte pro éligible)
        $merchantAccount = null;
        if ($accountId > 0) {
            foreach ($merchantAccounts as $a) {
                if ((int) $a['id'] === $accountId) {
                    $merchantAccount = $a;
                    break;
                }
            }
            if (!$merchantAccount) {
                $this->error('Compte d\'encaissement invalide.', 400);
            }
        } elseif ($type === 'credit' && !empty($merchantAccounts)) {
            $merchantAccount = $merchantAccounts[0];
        }

        if ($type === 'credit' && !$merchantAccount) {
            $this->error('Aucun compte professionnel actif rattaché pour effectuer un crédit.', 403);
        }

        // Résolution de la carte
        $normalized = PaymentCardRepository::normalize($cardNumber);
        $card = PaymentCardRepository::isValidLuhn($normalized) ? $this->cardModel->findByNumber($normalized) : null;
        if (!$card) {
            $this->error('Carte inconnue ou numéro invalide.', 404);
        }
        if (($card['status'] ?? '') !== 'active') {
            $this->error('Cette carte est bloquée.', 403);
        }
        if (PaymentCardRepository::isExpired($card)) {
            $this->error('Cette carte est expirée.', 403);
        }

        $customerAccount = $this->accountModel->find((int) $card['account_id']);
        if (!$customerAccount) {
            $this->error('Compte client introuvable.', 404);
        }
        if (!AccountRepository::typeAllowsCard($customerAccount['type'] ?? '')) {
            $this->error('Ce compte ne peut pas être débité par carte.', 403);
        }
        if (!empty($customerAccount['disabled_at'])) {
            $this->error('Compte client désactivé.', 403);
        }
        if (!empty($customerAccount['frozen'])) {
            $this->error('Compte client gelé.', 403);
        }
        if ($merchantAccount && (int) $card['account_id'] === (int) $merchantAccount['id']) {
            $this->error('Le compte de la carte est identique au compte d\'encaissement.', 400);
        }

        $masked = PaymentCardRepository::mask($card['card_number']);
        $merchantAmount = round($amount, 2);
        $customerAmount = $merchantAmount; // pas de conversion multi-devise dans le MVP mobile

        if ($type === 'debit') {
            // Plafond mensuel carte
            $monthlyLimit = isset($card['monthly_limit']) && $card['monthly_limit'] !== null
                ? (float) $card['monthly_limit'] : null;
            if ($monthlyLimit !== null) {
                $spent = $this->cardModel->getMonthlyTotal((int) $card['id']);
                if ($customerAmount > round($monthlyLimit - $spent, 2)) {
                    $this->error('Plafond mensuel de la carte dépassé.', 403);
                }
            }
            // Solde + découvert client
            $balance   = $this->accountModel->getFutureBalance((int) $customerAccount['id']);
            $overdraft = AccountRepository::typeAllowsOverdraft($customerAccount['type'] ?? 'standard')
                ? (float) ($customerAccount['overdraft'] ?? 0) : 0.0;
            if (($balance - $customerAmount) < -$overdraft) {
                $this->error('Solde insuffisant sur le compte du client.', 402);
            }
        } else {
            // CREDIT : merchant -> customer (remboursement)
            if (!$merchantAccount) {
                $this->error('Un compte d\'encaissement est requis pour un crédit.', 400);
            }
            $mBalance   = $this->accountModel->getFutureBalance((int) $merchantAccount['id']);
            $mType      = $merchantAccount['type'] ?? 'standard';
            $mOverdraft = AccountRepository::typeAllowsOverdraft($mType)
                ? (float) ($merchantAccount['overdraft'] ?? 0) : 0.0;
            // Autorisation de dépassement émise par la modération : s'ajoute
            // au découvert contractuel (et l'autorise même si le type ne le
            // permet pas par défaut).
            $authExtra = (new OverdraftAuthorizationRepository())->getExtraLimitForAccount((int) $merchantAccount['id']);
            $mOverdraft += $authExtra;
            if (($mBalance - $merchantAmount) < -$mOverdraft) {
                $this->error('Solde insuffisant sur le compte d\'encaissement.', 402);
            }
        }

        // Persistance
        try {
            if ($type === 'debit') {
                $customerTxId = $this->transactionModel->addTransaction(
                    (int) $customerAccount['id'],
                    'expense',
                    $customerAmount,
                    'Achats',
                    sprintf('[TPE mobile] %s — carte %s', $label, $masked),
                    (int) $customerAccount['user_id'],
                    null
                );
                $merchantTxId = $merchantAccount ? $this->transactionModel->addTransaction(
                    (int) $merchantAccount['id'],
                    'income',
                    $merchantAmount,
                    'Encaissement',
                    sprintf('[TPE mobile] %s — carte %s', $label, $masked),
                    (int) $merchantAccount['user_id'],
                    null
                ) : null;
            } else {
                $merchantTxId = $this->transactionModel->addTransaction(
                    (int) $merchantAccount['id'],
                    'expense',
                    $merchantAmount,
                    'Remboursement',
                    sprintf('[TPE mobile • remboursement] %s — carte %s', $label, $masked),
                    (int) $merchantAccount['user_id'],
                    null
                );
                $customerTxId = $this->transactionModel->addTransaction(
                    (int) $customerAccount['id'],
                    'income',
                    $customerAmount,
                    'Remboursement',
                    sprintf('[TPE mobile • remboursement] %s — carte %s', $label, $masked),
                    (int) $customerAccount['user_id'],
                    null
                );
            }
        } catch (\Throwable $e) {
            $this->error('Erreur interne lors de l\'enregistrement de la transaction.', 500);
        }

        // Journal api_payments (visible dans /moderation/pos-payments)
        try {
            $apiClientId = $this->getSystemApiClientId();
            $merchantName = trim((string) ($user['company_name'] ?? ''));
            if ($merchantName === '') {
                $merchantName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            }
            if ($merchantName === '') {
                $merchantName = $user['email'] ?? 'TPE mobile';
            }
            $commentLog = mb_substr($merchantName . ' (mobile) • ' . $label, 0, 255);
            $this->logApiPayment([
                'api_client_id'         => $apiClientId,
                'card_id'               => (int) $card['id'],
                'account_id'            => (int) $customerAccount['id'],
                'transaction_id'        => $type === 'debit' ? $customerTxId : $merchantTxId,
                'credit_transaction_id' => $type === 'debit' ? $merchantTxId : $customerTxId,
                'deferred_debit_id'     => null,
                'operation'             => $type,
                'amount'                => $merchantAmount,
                'currency'              => $merchantAccount['currency'] ?? ($customerAccount['currency'] ?? 'EUR'),
                'status'                => 'success',
                'reason'                => 'mobile',
                'comment'               => $commentLog,
            ]);
        } catch (\Throwable $e) {
            // best-effort : ne bloque pas la réponse mobile
        }

        AuditLogRepository::log(
            (int) $user['id'],
            $type === 'debit' ? AuditLogRepository::ACTION_POS_CHARGE : AuditLogRepository::ACTION_POS_REFUND,
            [
                'source'           => 'mobile',
                'label'            => $label,
                'amount'           => $merchantAmount,
                'card_last4'       => $card['last4'] ?? '',
                'merchant_account' => $merchantAccount ? (int) $merchantAccount['id'] : null,
                'customer_account' => (int) $customerAccount['id'],
                'customer_tx'      => $customerTxId,
                'merchant_tx'      => $merchantTxId,
            ],
            targetUserId: (int) $card['user_id'],
            targetAccountId: (int) $customerAccount['id']
        );

        // Notification au porteur de la carte
        try {
            $notif = new NotificationRepository();
            if ($type === 'debit') {
                $notif->notify(
                    (int) $card['user_id'],
                    'pos_charge',
                    'Paiement par carte',
                    sprintf('Débit de %s %s sur la carte %s — %s', fmt_number((float) $customerAmount), $customerAccount['currency'] ?? 'EUR', $masked, $label),
                    '/transactions'
                );
            } else {
                $notif->notify(
                    (int) $card['user_id'],
                    'pos_refund',
                    'Remboursement sur carte',
                    sprintf('Crédit de %s %s sur la carte %s — %s', fmt_number((float) $customerAmount), $customerAccount['currency'] ?? 'EUR', $masked, $label),
                    '/transactions'
                );
            }
        } catch (\Throwable $e) {
            // notification non bloquante
        }

        $this->json([
            'success' => true,
            'message' => $type === 'debit' ? 'Débit effectué avec succès.' : 'Crédit effectué avec succès.',
            'transaction' => [
                'type'           => $type,
                'amount'         => $merchantAmount,
                'currency'       => $merchantAccount['currency'] ?? ($customerAccount['currency'] ?? 'EUR'),
                'card'           => $masked,
                'label'          => $label,
                'merchant_tx_id' => $merchantTxId,
                'customer_tx_id' => $customerTxId,
                'at'             => date('c'),
            ],
        ]);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────
    /**
     * Identifiant du client API système partagé avec le TPE web,
     * pour que les paiements mobiles apparaissent dans la même liste
     * de modération (/moderation/pos-payments).
     */
    private function getSystemApiClientId(): int
    {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT id FROM api_clients WHERE api_key = ? LIMIT 1');
        $stmt->execute(['pos_internal']);
        $row = $stmt->fetch();
        if ($row) {
            return (int) $row['id'];
        }
        $secret = bin2hex(random_bytes(24));
        $hash   = password_hash($secret, PASSWORD_BCRYPT);
        $ins = $pdo->prepare(
            'INSERT INTO api_clients (name, api_key, api_secret_hash, status, created_by)
             VALUES (?, ?, ?, ?, NULL)'
        );
        $ins->execute(['TPE Interne', 'pos_internal', $hash, 'active']);
        return (int) $pdo->lastInsertId();
    }

    private function logApiPayment(array $data): void
    {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare(
            'INSERT INTO api_payments
                (api_client_id, card_id, account_id, transaction_id, credit_transaction_id, deferred_debit_id, operation, amount, currency, status, reason, comment)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['api_client_id'],
            $data['card_id']               ?? null,
            $data['account_id']            ?? null,
            $data['transaction_id']        ?? null,
            $data['credit_transaction_id'] ?? null,
            $data['deferred_debit_id']     ?? null,
            $data['operation'],
            $data['amount'],
            $data['currency'],
            $data['status'],
            $data['reason']  ?? '',
            $data['comment'] ?? '',
        ]);
    }
    private function publicUser(array $user, bool $isModerator): array
    {
        return [
            'id'         => (int) $user['id'],
            'email'      => $user['email'],
            'first_name' => $user['first_name'] ?? '',
            'last_name'  => $user['last_name'] ?? '',
            'company'    => $user['company_name'] ?? null,
            'role'       => $user['global_role'] ?? 'user',
            'is_moderator'    => $isModerator,
            'is_professional' => UserRepository::isProfessional($user),
        ];
    }

    private function buildPosStatus(array $user, bool $isModerator): array
    {
        $posStatus = PosStatusRepository::current();
        ['all' => $allProAccounts, 'merchant' => $merchantAccounts] = $this->collectMerchantAccounts((int) $user['id']);

        // Suspension au niveau utilisateur (prioritaire).
        $banned    = !$isModerator && UserRepository::isPosSuspended($user);
        $banReason = $banned ? (string) ($user['pos_suspend_reason'] ?? '') : '';

        // Fallback : tous les comptes pro suspendus individuellement.
        if (!$banned && !$isModerator && empty($merchantAccounts) && !empty($allProAccounts)) {
            $banned = true;
            foreach ($allProAccounts as $a) {
                if (!empty($a['pos_suspend_reason'])) {
                    $banReason = (string) $a['pos_suspend_reason'];
                    break;
                }
            }
        }

        return [
            'active'      => !$posStatus['is_disabled'],
            'reason'      => $posStatus['reason'] ?? '',
            'banned'      => $banned,
            'ban_reason'  => $banReason,
            // Un utilisateur authentifié peut effectuer un débit même sans
            // compte d'encaissement (le crédit du commerçant est facultatif).
            // Seul un crédit (remboursement) nécessite un compte pro éligible.
            'can_operate' => !$posStatus['is_disabled'] && !$banned,
            'accounts'    => array_map(fn(array $a) => [
                'id'       => (int) $a['id'],
                'label'    => $a['name'] ?? ('Compte #' . $a['id']),
                'currency' => $a['currency'] ?? 'EUR',
                'shared'   => !empty($a['_shared']),
            ], $merchantAccounts),
        ];
    }

    /**
     * Retourne les comptes pro accessibles à l'utilisateur (en propre ou
     * via partage / tutelle), groupes « tous » et « éligibles TPE » (non
     * suspendus). Les comptes partagés portent la clé `_shared` à true.
     */
    private function collectMerchantAccounts(int $userId): array
    {
        $accessible = $this->accountModel->getAccessibleAccounts($userId);
        $merged = [];
        foreach (($accessible['own'] ?? []) as $a) {
            $merged[(int) $a['id']] = $a;
        }
        foreach (($accessible['shared'] ?? []) as $a) {
            if (!isset($merged[(int) $a['id']])) {
                $merged[(int) $a['id']] = $a;
            }
        }
        $allPro = array_values(array_filter(
            $merged,
            fn(array $a) => ($a['type'] ?? '') === 'pro' && empty($a['disabled_at'])
        ));
        $eligible = array_values(array_filter(
            $allPro,
            fn(array $a) => !AccountRepository::isPosSuspended($a)
        ));
        return ['all' => $allPro, 'merchant' => $eligible];
    }
}
