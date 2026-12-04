<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Batch\AccountClosures;
use App\Batch\DeferredDebits;
use Illuminate\Support\Facades\DB;
use App\Repositories\AccountRepository;
use App\Repositories\AccountAccessRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DirectDebitRepository;
use App\Repositories\FeatureFlagRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\MandateRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\TicketRepository;
use App\Repositories\TicketMessageRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\TransferRepository;
use App\Repositories\UserRepository;
use App\Repositories\EventScheduleRepository;
use App\Repositories\SavingsInterestRepository;
use App\Repositories\SavingsRateRepository;
use App\Repositories\DeferredDebitRepository;
use App\Repositories\LoanRepository;
use App\Repositories\LoanInstallmentRepository;
use App\Repositories\RecurringTransferRepository;

class ModerationController extends Controller
{
    private AccountRepository $accountModel;
    private AccountAccessRepository $accessModel;
    private UserRepository $userModel;
    private TransferRepository $transferModel;
    private TransactionRepository $transactionModel;
    private DirectDebitRepository $directDebitModel;
    private GuardianshipRepository   $guardianshipModel;
    private TicketRepository         $ticketModel;
    private TicketMessageRepository  $ticketMessageModel;
    private MandateRepository        $mandateModel;
    private NotificationRepository   $notifModel;
    private SavingsRateRepository     $rateModel;
    private SavingsInterestRepository $interestModel;
    private RecurringTransferRepository $recurringTransferModel;
    private EventScheduleRepository $eventScheduleModel;

    public function __construct()
    {
        $this->accountModel       = new AccountRepository();
        $this->accessModel        = new AccountAccessRepository();
        $this->userModel          = new UserRepository();
        $this->transferModel      = new TransferRepository();
        $this->transactionModel   = new TransactionRepository();
        $this->directDebitModel   = new DirectDebitRepository();
        $this->guardianshipModel  = new GuardianshipRepository();
        $this->ticketModel        = new TicketRepository();
        $this->ticketMessageModel = new TicketMessageRepository();
        $this->mandateModel       = new MandateRepository();
        $this->notifModel         = new NotificationRepository();
        $this->rateModel          = new SavingsRateRepository();
        $this->interestModel      = new SavingsInterestRepository();
        $this->recurringTransferModel = new RecurringTransferRepository();
        $this->eventScheduleModel = new EventScheduleRepository();
    }

    /**
     * Tableau de bord modérateur — liste tous les comptes.
     */
    public function index()
    {

        $allAccounts = $this->accountModel->findAll('id', 'ASC');

        // Soldes, propriétaires et accès partagés chargés en quelques requêtes
        // groupées (au lieu de plusieurs requêtes par compte).
        $ids       = array_map(fn ($a) => (int) $a['id'], $allAccounts);
        $balances  = $this->accountModel->getBalancesBatch($ids);
        $usernames = DB::table('users')->pluck('username', 'id')->all();
        $shared    = [];
        foreach (DB::table((new AccountAccessRepository())->tableName())->get(['account_id', 'user_id']) as $row) {
            if (isset($usernames[$row->user_id])) {
                $shared[(int) $row->account_id][] = $usernames[$row->user_id];
            }
        }
        foreach ($allAccounts as &$acc) {
            $acc['balance']      = $balances[(int) $acc['id']]['balance'] ?? 0.0;
            $acc['owner_name']   = $usernames[(int) $acc['user_id']] ?? 'Inconnu';
            $acc['shared_users'] = $shared[(int) $acc['id']] ?? [];
        }
        unset($acc);

        $deferredDebitModel = new DeferredDebitRepository();

        return $this->render('moderation/index', [
            'title'       => 'Modération — Comptes',
            'allAccounts' => $allAccounts,
            'pendingClosureCount'        => $this->accountModel->countDisabled(),
            'pendingDeferredDebitCount'  => $deferredDebitModel->countDue(),
            'kpis'                       => $this->moderationKpis($allAccounts),
        ]);
    }

    /**
     * Indicateurs du tableau de bord de modération.
     */
    private function moderationKpis(array $accounts): array
    {
        $since7 = date('Y-m-d H:i:s', strtotime('-7 days'));
        $ops    = DB::table('transactions')
            ->where('created_at', '>=', $since7)
            ->where(fn ($w) => $w->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS volume')->first();
        $daily  = DB::table('transactions')
            ->where('created_at', '>=', date('Y-m-d 00:00:00', strtotime('-13 days')))
            ->selectRaw('DATE(created_at) AS d, COUNT(*) AS n')->groupBy('d')->pluck('n', 'd')->all();
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = ['d' => $d, 'n' => (int) ($daily[$d] ?? 0)];
        }

        $overdrawn = array_values(array_filter($accounts, function ($a) {
            if (!empty($a['disabled_at']) || ($a['type'] ?? '') === 'event') {
                return false;
            }
            $limit = AccountRepository::typeAllowsOverdraft($a['type'] ?? 'standard') ? (float) ($a['overdraft'] ?? 0) : 0.0;
            return (float) $a['balance'] < -$limit - 0.004;
        }));

        return [
            'users_active'  => DB::table('users')->where('status', 'active')->count(),
            'users_new7'    => DB::table('users')->where('created_at', '>=', $since7)->count(),
            'users_blocked' => DB::table('users')->whereIn('status', ['suspended', 'banned'])->count(),
            'ops7'          => (int) $ops->n,
            'volume7'       => (float) $ops->volume,
            'frozen'        => count(array_filter($accounts, fn ($a) => !empty($a['frozen']))),
            'overdrawn'     => $overdrawn,
            'tickets_open'  => DB::table('tickets')->whereNotIn('status', ['closed', 'resolved', 'rejected'])->count(),
            'daily_ops'     => $series,
        ];
    }

    /**
     * Geler un compte (POST).
     */
    public function freeze(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        // Motif (facultatif)
        $reason = trim((string) (request()->post('reason') ?? ''));
        $reason = $reason !== '' ? $reason : null;

        // Date de fin de gel (facultatif) — vient d'un input datetime-local (Y-m-dTH:i)
        $frozenUntil = null;
        $frozenUntilRaw = trim((string) (request()->post('frozen_until') ?? ''));
        if ($frozenUntilRaw !== '') {
            try {
                $dt = new \DateTime($frozenUntilRaw);
            } catch (\Exception) {
                $dt = null;
            }
            // La redirection lève une exception : elle doit rester hors du try.
            if ($dt === null || $dt <= new \DateTime()) {
                $this->setFlash('danger', $dt === null
                    ? 'La date de fin de gel est invalide.'
                    : 'La date de fin de gel doit être dans le futur.');
                $this->redirect(request()->headers->get('referer') ?? '/moderation');
                return;
            }
            $frozenUntil = $dt->format('Y-m-d H:i:s');
        }

        $this->accountModel->freezeAccount($accountId, $reason, $frozenUntil, $this->getCurrentUserId());

        $auditDetails = ['name' => $account['name']];
        if ($reason !== null)     { $auditDetails['reason']      = $reason; }
        if ($frozenUntil !== null) { $auditDetails['frozen_until'] = $frozenUntil; }
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_ACCOUNT_FREEZE, $auditDetails, targetUserId: (int) $account['user_id'], targetAccountId: $accountId);

        $notifBody = 'Votre compte a été gelé par la modération. Les opérations sortantes sont bloquées.';
        if ($reason !== null)     { $notifBody .= ' Motif : ' . $reason; }
        if ($frozenUntil !== null) {
            $notifBody .= ' Le gel prendra fin automatiquement le ' . (new \DateTime($frozenUntil))->format('d/m/Y à H\hi') . '.';
        }
        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            'account_frozen',
            'Compte « ' . $account['name'] . ' » gelé',
            $notifBody
        );

        $msg = 'Compte « ' . $account['name'] . ' » gelé avec succès.';
        if ($frozenUntil !== null) {
            $msg .= ' Dégel automatique le ' . (new \DateTime($frozenUntil))->format('d/m/Y à H\hi') . '.';
        }
        $this->setFlash('success', $msg);
        $this->redirect(request()->headers->get('referer') ?? '/moderation');
    }

    /**
     * Dégeler un compte (POST).
     */
    public function unfreeze(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        $this->accountModel->unfreezeAccount($accountId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_ACCOUNT_UNFREEZE, ['name' => $account['name']], targetUserId: (int) $account['user_id'], targetAccountId: $accountId);
        // Notifier le propriétaire du compte (et ses tuteurs si compte mineur)
        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            'account_unfrozen',
            'Compte « ' . $account['name'] . ' » dégelé',
            'Les restrictions sur votre compte ont été levées. Vous pouvez effectuer à nouveau des opérations sortantes.'
        );
        $this->setFlash('success', 'Compte « ' . $account['name'] . ' » dégelé avec succès.');
        $this->redirect(request()->headers->get('referer') ?? '/moderation');
    }

    /**
     * Prélever des agios sur un compte en dépassement de découvert (POST).
     *
     * Condition : le compte doit avoir eu un dépassement (actuel ou passé).
     * Le prélèvement est autorisé même après compensation du découvert.
     */
    public function chargeAgios(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        $balance   = $this->accountModel->getBalance($accountId);
        $overdraft = (float) ($account['overdraft'] ?? 0);

        // Les coffres d'entreprise n'ont pas de découvert et ne peuvent pas subir d'agios.
        if (($account['type'] ?? '') === 'vault') {
            $this->setFlash('danger', 'Les coffres d\'entreprise ne peuvent pas subir d\'agios.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $data   = $this->getPostData(['amount', 'comment', 'taeg_rate', 'taeg_capital', 'taeg_days']);
        $amount = parse_amount($data['amount'] ?? null) ?? 0.0;

        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant des agios doit être supérieur à zéro.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $comment     = trim($data['comment'] ?? '') ?: 'Agios — dépassement du découvert autorisé';
        $moderatorId = $this->getCurrentUserId();

        $this->transactionModel->addTransaction(
            $accountId,
            'expense',
            $amount,
            'Agios',
            $comment,
            $moderatorId
        );

        AuditLogRepository::log(
            $moderatorId,
            AuditLogRepository::ACTION_ACCOUNT_AGIOS,
            [
                'amount'              => $amount,
                'balance_at_charge'   => $balance,
                'overdraft_limit'     => $overdraft,
                'comment'             => $comment,
                'taeg_rate'           => !empty($data['taeg_rate'])    ? round((float) $data['taeg_rate'], 4)    : null,
                'taeg_capital'        => !empty($data['taeg_capital']) ? round((float) $data['taeg_capital'], 2) : null,
                'taeg_days'           => !empty($data['taeg_days'])    ? (int) $data['taeg_days']                : null,
            ],
            targetUserId: (int) $account['user_id'],
            targetAccountId: $accountId
        );

        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            'warning',
            'Agios prélevés sur « ' . $account['name'] . ' »',
            sprintf(
                'Des agios de %s %s ont été prélevés sur votre compte « %s » en raison d\'un dépassement du découvert autorisé.',
                number_format($amount, 2, ',', ' '),
                $account['currency'],
                $account['name']
            )
        );

        $this->setFlash('success', sprintf(
            'Agios de %s %s prélevés sur le compte « %s ».',
            number_format($amount, 2, ',', ' '),
            $account['currency'],
            $account['name']
        ));
        $this->redirect('/accounts/' . $accountId);
    }

    /**
     * Créer une opération de modération sur un compte (POST).
     * Le montant est signé : positif = entrée, négatif = dépense.
     * La catégorie doit appartenir à TransactionRepository::MODERATION_CATEGORIES.
     * L'opération ne sera ni modifiable ni supprimable par les utilisateurs.
     */
    public function createModerationTransaction(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        $data     = $this->getPostData(['amount', 'category', 'comment']);
        $rawAmount = parse_amount($data['amount'] ?? null) ?? 0.0;
        $category  = trim($data['category'] ?? '');
        $comment   = trim($data['comment'] ?? '');

        if ($rawAmount == 0.0) {
            $this->setFlash('danger', 'Le montant doit être non nul.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!array_key_exists($category, TransactionRepository::MODERATION_CATEGORIES)) {
            $this->setFlash('danger', 'Catégorie de modération invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $type   = $rawAmount > 0 ? 'income' : 'expense';
        $amount = abs($rawAmount);
        $moderatorId = $this->getCurrentUserId();

        $this->transactionModel->addTransaction(
            $accountId,
            $type,
            $amount,
            $category,
            $comment ?: $category . ' — opération de modération',
            $moderatorId
        );

        AuditLogRepository::log(
            $moderatorId,
            AuditLogRepository::ACTION_ACCOUNT_MODERATION_TX,
            [
                'type'     => $type,
                'amount'   => $amount,
                'category' => $category,
                'comment'  => $comment,
            ],
            targetUserId:    (int) $account['user_id'],
            targetAccountId: $accountId
        );

        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            $type === 'income' ? 'info' : 'warning',
            sprintf('%s sur « %s »', $category, $account['name']),
            sprintf(
                'Une opération de modération (%s) de %s %s a été enregistrée sur votre compte « %s ».',
                $category,
                number_format($amount, 2, ',', ' '),
                $account['currency'],
                $account['name']
            )
        );

        $this->setFlash('success', sprintf(
            'Opération %s de %s %s (%s) enregistrée sur « %s ».',
            $type === 'income' ? 'créditrice' : 'débitrice',
            number_format($amount, 2, ',', ' '),
            $account['currency'],
            $category,
            $account['name']
        ));
        $this->redirect('/accounts/' . $accountId);
    }

    /**
     * Rapport d'analyse des épisodes de dépassement de découvert pour un compte (GET).
     * Affiche les périodes en dépassement, l'évolution du solde et les rejets associés.
     */
    public function agiosReport(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        $typeAllowsOd  = AccountRepository::typeAllowsOverdraft($account['type'] ?? 'standard');
        $overdraft     = (float) ($account['overdraft'] ?? 0);
        $overdraftLimit = $typeAllowsOd ? -$overdraft : 0.0;

        // Reconstruction de l'historique de solde et des épisodes de dépassement
        $history  = $this->transactionModel->buildOverdraftHistory($accountId, $overdraftLimit);
        $episodes = $history['episodes'];
        $allTx    = $history['transactions'];

        // Pour chaque épisode, on enrichit les rejets pendant la période
        $directDebitModel     = new DirectDebitRepository();
        $transferModel        = new TransferRepository();
        $loanInstallmentModel = new LoanInstallmentRepository();

        // Prélèvements (rejected/failed) sur ce compte
        $allDirectDebits = $directDebitModel->findBy(['to_account_id' => (string) $accountId]);
        $failedDd = array_filter($allDirectDebits, fn($d) =>
            in_array($d['status'], [DirectDebitRepository::STATUS_REJECTED, DirectDebitRepository::STATUS_FAILED], true)
        );

        // Virements émis depuis ce compte (failed)
        $allTransfers = $transferModel->findAll('created_at', 'ASC');
        $failedTransfers = array_filter($allTransfers, fn($t) =>
            (int) $t['from_account_id'] === $accountId
            && $t['status'] === TransferRepository::STATUS_FAILED
        );

        // Mensualités de crédit échouées sur ce compte
        $pdo              = DB::connection()->getPdo();
        $stmtInst         = $pdo->prepare(
            'SELECT li.*, l.amount AS loan_amount, l.loan_type
             FROM loan_installments li
             JOIN loans l ON l.id = li.loan_id
             WHERE l.account_id = ? AND li.status = ?
             ORDER BY li.due_date ASC'
        );
        $stmtInst->execute([$accountId, LoanInstallmentRepository::STATUS_FAILED]);
        $failedInstallments = $stmtInst->fetchAll(\PDO::FETCH_ASSOC);

        // Agios déjà prélevés (catégorie Agios, expense)
        $agiosTx = array_filter($allTx, fn($t) =>
            $t['type'] === 'expense' && ($t['category'] ?? '') === 'Agios'
        );

        // Injecte les rejets dans chaque épisode
        foreach ($episodes as &$ep) {
            $start = $ep['started_at'];
            $end   = $ep['ended_at'] ?? date('Y-m-d H:i:s');

            $ep['rejected_dd'] = array_values(array_filter($failedDd, fn($d) =>
                !empty($d['scheduled_at'])
                && $d['scheduled_at'] >= $start
                && $d['scheduled_at'] <= $end
            ));

            $ep['failed_transfers'] = array_values(array_filter($failedTransfers, fn($t) =>
                $t['created_at'] >= $start && $t['created_at'] <= $end
            ));

            $ep['failed_installments'] = array_values(array_filter($failedInstallments, fn($i) =>
                !empty($i['due_date'])
                && $i['due_date'] >= substr($start, 0, 10)
                && $i['due_date'] <= substr($end, 0, 10)
            ));

            $ep['agios_charged'] = array_values(array_filter($agiosTx, fn($t) =>
                $t['created_at'] >= $start && $t['created_at'] <= $end
            ));

            $ep['duration_days'] = (int) ceil(
                (strtotime($end) - strtotime($ep['started_at'])) / 86400
            );
        }
        unset($ep);

        $owner = $this->userModel->find((int) $account['user_id']);

        return $this->render('moderation/agios_report', [
            'title'          => 'Rapport agios — ' . $account['name'],
            'account'        => $account,
            'owner'          => $owner,
            'overdraftLimit' => $overdraftLimit,
            'overdraft'      => $overdraft,
            'typeAllowsOd'   => $typeAllowsOd,
            'episodes'       => array_reverse($episodes), // plus récent en tête
            'allTx'          => $allTx,
            'agiosTx'        => array_values($agiosTx),
            'currentBalance' => $this->accountModel->getBalance($accountId),
        ]);
    }

    /**
     * Activer / désactiver le débit différé sur un compte (POST).
     */
    public function toggleDeferredDebit(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        if (!AccountRepository::typeAllowsDeferredDebit($account['type'] ?? '')) {
            $this->setFlash('danger', 'Ce type de compte ne peut pas disposer du débit différé.');
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        $current = !empty($account['deferred_debit_enabled']);
        $this->accountModel->update($accountId, ['deferred_debit_enabled' => $current ? 0 : 1]);

        $action = $current ? 'désactivé' : 'activé';
        AuditLogRepository::log(
            $this->getCurrentUserId(),
            'account.deferred_debit_toggle',
            ['name' => $account['name'], 'enabled' => !$current],
            targetUserId: (int) $account['user_id'],
            targetAccountId: $accountId
        );
        $this->setFlash('success', sprintf(
            'Débit différé %s sur le compte « %s ».',
            $action,
            $account['name']
        ));
        $this->redirect(request()->headers->get('referer') ?? '/moderation');
    }

    /**
     * Désactiver un compte (modération) — POST.
     * Le compte est marqué disabled_at = NOW() et sera définitivement supprimé en fin de mois.
     */
    public function disableAccount(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        if (!empty($account['disabled_at'])) {
            $this->setFlash('info', 'Ce compte est déjà en cours de résiliation.');
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        // Bloquer la résiliation si le solde est négatif (découvert)
        $balance = $this->accountModel->getBalance($accountId);
        if ($balance < 0) {
            $this->setFlash('danger', sprintf(
                'Impossible de résilier ce compte : le solde est négatif (%s %s). Le découvert doit être apuré avant la résiliation.',
                number_format($balance, 2, ',', ' '),
                $account['currency'] ?? 'EUR'
            ));
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        // Bloquer la résiliation si des débits différés sont en attente
        $deferredDebitModel = new DeferredDebitRepository();
        $pendingDD = $deferredDebitModel->getPendingByAccount($accountId);
        if (!empty($pendingDD)) {
            $this->setFlash('danger', sprintf(
                'Impossible de résilier ce compte : %d opération(s) à débit différé en attente d\'encaissement.',
                count($pendingDD)
            ));
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        $this->accountModel->disableAccount($accountId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_ACCOUNT_DISABLE, ['name' => $account['name']], targetUserId: (int) $account['user_id'], targetAccountId: $accountId);
        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            'account_disabled',
            'Compte « ' . $account['name'] . ' » désactivé',
            'Votre compte a été désactivé par la modération. Il sera définitivement supprimé à la fin du mois. Les prélèvements du mois en cours restent effectifs.'
        );
        $this->setFlash('success', 'Compte « ' . $account['name'] . ' » désactivé. Suppression en fin de mois.');
        $this->redirect(request()->headers->get('referer') ?? '/moderation');
    }

    /**
     * Forcer immédiatement l'exécution du processus de clôture des comptes désactivés
     * (équivalent du CRON mensuel, mais sans attendre la fin du mois).
     */
    public function forceCloseAccounts()
    {

        $pending = $this->accountModel->countDisabled();
        if ($pending === 0) {
            $this->setFlash('info', 'Aucun compte désactivé à clôturer.');
            $this->redirect('/moderation');
            return;
        }

        // Exécution du traitement planifié en mode manuel ; sortie conservée pour le journal.
        try {
            $run = (new AccountClosures())->run(['--force']);
        } catch (\Throwable $e) {
            AuditLogRepository::log(
                $this->getCurrentUserId(),
                'account.force_close_failed',
                ['error' => $e->getMessage()]
            );
            $this->setFlash('danger', 'Erreur lors de la clôture forcée : ' . $e->getMessage());
            $this->redirect('/moderation');
            return;
        }
        $output = $run['output'];
        $result = $run['result'];

        // Persiste la sortie dans le même fichier de log que le CRON.
        $logFile = base_path('data/closures-cron.log');
        @file_put_contents(
            $logFile,
            sprintf("[%s] === Forçage manuel par modérateur #%d ===\n", date('Y-m-d H:i:s'), $this->getCurrentUserId())
                . $output . "\n",
            FILE_APPEND
        );

        $closed = $result['closed'] ?? 0;
        $errors = $result['errors'] ?? 0;

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            'account.force_close',
            ['closed' => $closed, 'errors' => $errors, 'pending_before' => $pending]
        );

        if ($errors > 0) {
            $this->setFlash('warning', sprintf(
                'Clôture forcée terminée : %d compte(s) clôturé(s), %d erreur(s). Voir le journal.',
                $closed, $errors
            ));
        } else {
            $this->setFlash('success', sprintf(
                'Clôture forcée terminée : %d compte(s) définitivement supprimé(s).',
                $closed
            ));
        }

        $this->redirect('/moderation');
    }

    /**
     * Forcer immédiatement l'exécution des débits différés échus
     * (équivalent de la section 5 du CRON principal, déclenché manuellement).
     */
    public function forceProcessDeferredDebits()
    {

        $deferredDebitModel = new DeferredDebitRepository();
        $pending = $deferredDebitModel->countDue();
        if ($pending === 0) {
            $this->setFlash('info', 'Aucun débit différé échu à exécuter.');
            $this->redirect('/moderation');
            return;
        }

        // Exécution du traitement planifié en mode manuel ; sortie conservée pour le journal.
        try {
            $run = (new DeferredDebits())->run();
        } catch (\Throwable $e) {
            AuditLogRepository::log(
                $this->getCurrentUserId(),
                'deferred_debit.force_process_failed',
                ['error' => $e->getMessage()]
            );
            $this->setFlash('danger', 'Erreur lors du traitement forcé des débits différés : ' . $e->getMessage());
            $this->redirect('/moderation');
            return;
        }
        $output = $run['output'];
        $result = $run['result'];

        // Persiste la sortie dans un fichier de log dédié.
        $logFile = base_path('data/deferred-debits-cron.log');
        @file_put_contents(
            $logFile,
            sprintf("[%s] === Forçage manuel par modérateur #%d ===\n", date('Y-m-d H:i:s'), $this->getCurrentUserId())
                . $output . "\n",
            FILE_APPEND
        );

        $executed = $result['executed'] ?? 0;
        $errors   = $result['errors']   ?? 0;

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            'deferred_debit.force_process',
            ['executed' => $executed, 'errors' => $errors, 'pending_before' => $pending]
        );

        if ($errors > 0) {
            $this->setFlash('warning', sprintf(
                'Traitement forcé terminé : %d débit(s) différé(s) exécuté(s), %d erreur(s). Voir le journal.',
                $executed, $errors
            ));
        } else {
            $this->setFlash('success', sprintf(
                'Traitement forcé terminé : %d débit(s) différé(s) exécuté(s).',
                $executed
            ));
        }

        $this->redirect('/moderation');
    }

    /**
     * Réactiver un compte désactivé (modération) — POST.
     */
    public function enableAccount(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        if (empty($account['disabled_at'])) {
            $this->setFlash('info', 'Ce compte n\'est pas désactivé.');
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        if (!$this->accountModel->enableAccount($accountId)) {
            $this->setFlash('danger', 'Les comptes événementiels ne peuvent pas être réactivés.');
            $this->redirect(request()->headers->get('referer') ?? '/moderation');
            return;
        }

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_ACCOUNT_ENABLE, ['name' => $account['name']], targetUserId: (int) $account['user_id'], targetAccountId: $accountId);
        $this->notifyAccountOwner(
            (int) $account['user_id'],
            $accountId,
            'account_enabled',
            'Compte « ' . $account['name'] . ' » réactivé',
            'La résiliation de votre compte a été annulée par la modération. Votre compte fonctionne de nouveau normalement.'
        );
        $this->setFlash('success', 'Compte « ' . $account['name'] . ' » réactivé avec succès.');
        $this->redirect(request()->headers->get('referer') ?? '/moderation');
    }
    public function users()
    {

        $allUsers = $this->userModel->findAll('id', 'ASC');
        $currentUserId = $this->getAuthenticatedUserId();
        $accountControl = $this->getAccountControlContext();

        return $this->render('moderation/users', [
            'title'         => 'Modération — Utilisateurs',
            'allUsers'      => $allUsers,
            'currentUserId' => $currentUserId,
            'accountControl'=> $accountControl,
        ]);
    }

    /**
     * Permet à un modérateur de prendre la main sur un compte utilisateur (POST).
     */
    public function startUserControl(string $id)
    {

        $targetId    = (int) $id;
        $moderatorId = $this->getAuthenticatedUserId();

        if ($moderatorId === null) {
            $this->setFlash('danger', 'Session modérateur invalide.');
            $this->redirect('/moderation/users');
            return;
        }

        if ($targetId === $moderatorId) {
            $this->setFlash('danger', 'Vous ne pouvez pas prendre la main sur votre propre compte.');
            $this->redirect('/moderation/users');
            return;
        }

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        if (($target['global_role'] ?? 'user') === 'moderator') {
            $this->setFlash('danger', 'Impossible de prendre la main sur le compte d\'un autre modérateur.');
            $this->redirect('/moderation/users');
            return;
        }

        session()->put(self::ACCOUNT_CONTROL_SESSION_KEY, [
            'moderator_user_id' => $moderatorId,
            'target_user_id'    => $targetId,
            'target_username'   => (string) ($target['username'] ?? ('Utilisateur #' . $targetId)),
            'started_at'        => date('Y-m-d H:i:s'),
        ]);

        AuditLogRepository::log(
            $moderatorId,
            AuditLogRepository::ACTION_ACCOUNT_CONTROL_START,
            ['target_username' => (string) ($target['username'] ?? ''), 'target_user_id' => $targetId],
            targetUserId: $targetId
        );

        $this->setFlash('success', 'Prise de main activée sur « ' . e((string) $target['username']) . ' ».');
        $this->redirect('/dashboard');
    }

    /**
     * Met fin à la prise de main d'un compte utilisateur (POST).
     */
    public function stopUserControl()
    {

        $moderatorId = $this->getAuthenticatedUserId();
        $ctx = $this->getAccountControlContext();

        if ($ctx === null) {
            $this->setFlash('info', 'Aucune prise de main active.');
            $this->redirect('/moderation/users');
            return;
        }

        session()->forget(self::ACCOUNT_CONTROL_SESSION_KEY);

        AuditLogRepository::log(
            $moderatorId,
            AuditLogRepository::ACTION_ACCOUNT_CONTROL_STOP,
            ['target_username' => (string) ($ctx['target_username'] ?? ''), 'target_user_id' => (int) ($ctx['target_user_id'] ?? 0)],
            targetUserId: (int) ($ctx['target_user_id'] ?? 0)
        );

        $this->setFlash('success', 'Prise de main désactivée. Retour au compte modérateur.');
        $this->redirect('/moderation/users');
    }

    /**
     * Modifier le rôle d'un utilisateur (POST).
     */
    public function setRole(string $id)
    {

        $targetId = (int) $id;

        // Un modérateur ne peut pas changer son propre rôle
        if ($targetId === $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous ne pouvez pas modifier votre propre rôle.');
            $this->redirect('/moderation/users');
            return;
        }

        $data = $this->getPostData(['role']);
        $role = $data['role'];

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        if (!$this->userModel->updateRole($targetId, $role)) {
            $this->setFlash('danger', 'Rôle invalide.');
            $this->redirect('/moderation/users');
            return;
        }

        $labels = ['user' => 'Utilisateur', 'moderator' => 'Modérateur'];
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_USER_ROLE_CHANGE, ['username' => $target['username'], 'new_role' => $role], targetUserId: $targetId);
        $this->setFlash('success', 'Rôle de « ' . $target['username'] . ' » mis à jour : ' . ($labels[$role] ?? $role) . '.');
        $this->redirect('/moderation/users');
    }

    /**
     * Suspendre un compte utilisateur (POST).
     */
    public function suspendUser(string $id)
    {

        $targetId = (int) $id;

        if ($targetId === $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous ne pouvez pas suspendre votre propre compte.');
            $this->redirect('/moderation/users');
            return;
        }

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        if (($target['global_role'] ?? 'user') === 'moderator') {
            $this->setFlash('danger', 'Impossible de suspendre un modérateur.');
            $this->redirect('/moderation/users');
            return;
        }

        $data  = $this->getPostData(['suspended_until']);
        $until = !empty($data['suspended_until']) ? trim($data['suspended_until']) : null;

        if ($until !== null) {
            $dt = \DateTime::createFromFormat('Y-m-d', $until);
            if (!$dt || $dt->format('Y-m-d') !== $until) {
                $this->setFlash('danger', 'Date de suspension invalide.');
                $this->redirect('/moderation/users');
                return;
            }
            if ($dt <= new \DateTime('today')) {
                $this->setFlash('danger', 'La date de fin de suspension doit être dans le futur.');
                $this->redirect('/moderation/users');
                return;
            }
            $until = $dt->format('Y-m-d') . ' 23:59:59';
        }

        $this->userModel->suspend($targetId, $until);

        $msg  = '« ' . $target['username'] . ' » est suspendu';
        $msg .= $until
            ? ' jusqu\'au ' . (new \DateTime($until))->format('d/m/Y') . '.'
            : ' indéfiniment.';
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_USER_SUSPEND, ['username' => $target['username'], 'until' => $until], targetUserId: $targetId);
        // Notifier l'utilisateur suspendu
        $notifBody = 'Votre compte a été suspendu' . ($until
            ? ' jusqu\'au ' . (new \DateTime($until))->format('d/m/Y') . '.'
            : ' indéfiniment.');
        $this->notifModel->notify(
            $targetId,
            'account_suspended',
            'Votre compte a été suspendu',
            $notifBody,
            null
        );
        $this->setFlash('success', $msg);
        $this->redirect('/moderation/users');
    }

    /**
     * Bannir un compte utilisateur (POST).
     */
    public function banUser(string $id)
    {

        $targetId = (int) $id;

        if ($targetId === $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous ne pouvez pas bannir votre propre compte.');
            $this->redirect('/moderation/users');
            return;
        }

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        if (($target['global_role'] ?? 'user') === 'moderator') {
            $this->setFlash('danger', 'Impossible de bannir un modérateur.');
            $this->redirect('/moderation/users');
            return;
        }

        $this->userModel->ban($targetId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_USER_BAN, ['username' => $target['username']], targetUserId: $targetId);
        // Notifier l'utilisateur banni
        $this->notifModel->notify(
            $targetId,
            'account_banned',
            'Votre compte a été banni',
            'Votre compte a été définitivement banni de la plateforme par la modération.',
            null
        );
        $this->setFlash('success', '« ' . $target['username'] . ' » a été banni de la plateforme.');
        $this->redirect('/moderation/users');
    }

    /**
     * Réactiver un compte utilisateur suspendu ou banni (POST).
     */
    public function activateUser(string $id)
    {

        $targetId = (int) $id;

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        $this->userModel->activate($targetId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_USER_ACTIVATE, ['username' => $target['username']], targetUserId: $targetId);
        // Notifier l'utilisateur réactivé
        $this->notifModel->notify(
            $targetId,
            'account_activated',
            'Votre compte a été réactivé',
            'Votre compte a été réactivé par la modération. Vous pouvez de nouveau vous connecter et utiliser la plateforme.',
            null
        );
        $this->setFlash('success', 'Le compte de « ' . $target['username'] . ' » a été réactivé.');
        $this->redirect('/moderation/users');
    }

    /**
     * Réinitialise le code PIN d'un utilisateur et génère un code temporaire (POST).
     * Le code temporaire est affiché une seule fois dans le flash de succès.
     */
    public function resetUserPin(string $id)
    {

        $targetId = (int) $id;

        if ($targetId === $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous ne pouvez pas réinitialiser votre propre code PIN.');
            $this->redirect('/moderation/users');
            return;
        }

        $target = $this->userModel->find($targetId);
        if (!$target) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
            return;
        }

        $tempPin = $this->userModel->resetPinByModerator($targetId);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_USER_PIN_RESET,
            ['username' => $target['username']],
            targetUserId: $targetId
        );

        $this->notifModel->notify(
            $targetId,
            'pin_reset_by_moderator',
            'Code PIN réinitialisé par la modération',
            'Votre code PIN a été réinitialisé par la modération. Un code temporaire vous a été communiqué. Vous devrez le modifier lors de votre prochaine connexion ou depuis votre profil.',
            null
        );

        $this->setFlash(
            'success',
            'Code PIN de « ' . e($target['username']) . ' » réinitialisé. '
            . 'Code temporaire : <strong>' . e($tempPin) . '</strong>'
            . ' — à communiquer à l\'utilisateur (visible une seule fois).'
        );
        $this->redirect('/moderation/users');
    }

    /**
     * Liste de tous les virements (espace modération).
     */
    public function transfers()
    {

        $allUsers    = $this->userModel->findAll('username', 'ASC');
        $usersMap    = array_column($allUsers, null, 'id');
        $accountsMap = array_column($this->accountModel->findAll('id', 'ASC'), null, 'id');

        $rawTransfers      = $this->transferModel->findAll('created_at', 'DESC');
        $enrichedTransfers = [];
        foreach ($rawTransfers as $t) {
            $tUid    = (int) ($t['user_id'] ?? 0);
            $fromAcc = $accountsMap[$t['from_account_id']] ?? null;
            $toAcc   = $accountsMap[$t['to_account_id']]   ?? null;
            $tUser   = $usersMap[$tUid] ?? null;
            $enrichedTransfers[] = [
                'id'           => (int) $t['id'],
                'user_name'    => $tUser   ? ($tUser['username']  ?? 'Utilisateur #' . $tUid)            : 'Utilisateur #' . $tUid,
                'from_account' => $fromAcc ? ($fromAcc['name']    ?? 'Compte #' . $t['from_account_id']) : 'Compte #' . $t['from_account_id'],
                'to_account'   => $toAcc   ? ($toAcc['name']      ?? 'Compte #' . $t['to_account_id'])   : 'Compte #' . $t['to_account_id'],
                'amount'       => (float)  ($t['amount']       ?? 0),
                'motif'        => $t['motif']       ?? '',
                'status'       => $t['status']       ?? TransferRepository::STATUS_SUCCESS,
                'scheduled_at' => $t['scheduled_at'] ?? null,
                'executed_at'  => $t['executed_at']  ?? null,
                'created_at'   => $t['created_at']   ?? null,
            ];
        }

        $transfersJson = json_encode(
            $enrichedTransfers,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );

        $tfAuthors = [];
        foreach ($enrichedTransfers as $tf) {
            if (!empty($tf['user_name']) && !in_array($tf['user_name'], $tfAuthors, true)) {
                $tfAuthors[] = $tf['user_name'];
            }
        }
        sort($tfAuthors);

        return $this->render('moderation/transfers', [
            'title'         => 'Modération — Virements',
            'transfersJson' => $transfersJson,
            'tfAuthors'     => $tfAuthors,
            'totalCount'    => count($enrichedTransfers),
            'csrfToken'     => csrf_token(),
        ]);
    }

    /**
     * Annuler un virement (POST) — modérateurs uniquement.
     * Conditions : statut « scheduled » OU « success » exécuté il y a ≤ 7 jours.
     */
    public function cancelTransfer(string $id)
    {

        $transferId = (int) $id;
        $transfer   = $this->transferModel->find($transferId);

        if (!$transfer) {
            $this->setFlash('danger', 'Virement introuvable.');
            $this->redirect('/moderation/transfers');
            return;
        }

        if (!$this->transferModel->canCancel($transfer)) {
            $this->setFlash('danger', 'Ce virement ne peut pas être annulé : statut incompatible ou délai de 7 jours dépassé.');
            $this->redirect('/moderation/transfers');
            return;
        }

        // Virement planifié, pas encore exécuté : aucun argent n'a bougé, il n'y
        // a rien à rembourser. On retire ses opérations en attente.
        if (($transfer['status'] ?? '') === TransferRepository::STATUS_SCHEDULED) {
            $this->cancelScheduledTransfer($transfer);
            return;
        }

        $moderatorId = $this->getCurrentUserId();
        $amount      = (float) $transfer['amount'];
        $motif       = 'Annulation virement #' . $transferId;

        // Pour un virement inter-devises, le compte destinataire avait été crédité
        // du montant converti (avec le taux figé au moment du virement). On utilise
        // ce même montant pour le débit de restitution afin de ne pas pénaliser ni
        // avantager les utilisateurs en cas de variation du taux de change.
        $debitAmount = isset($transfer['converted_amount']) && $transfer['converted_amount'] !== null
            ? (float) $transfer['converted_amount']
            : $amount;

        $fromAccount = $this->accountModel->find((int) $transfer['from_account_id']);
        $toAccount   = $this->accountModel->find((int) $transfer['to_account_id']);
        $fromCurrency = $transfer['from_currency'] ?? ($fromAccount['currency'] ?? '');
        $toCurrency   = $transfer['to_currency']   ?? ($toAccount['currency']   ?? '');

        // Remboursement sur le compte émetteur (income) — devise émetteur
        // user_id = 0 : action de modération → affiché comme "Modération" sur le compte
        $this->transactionModel->addTransaction(
            (int) $transfer['from_account_id'],
            'income',
            $amount,
            'Virement',
            $motif,
            0
        );

        // Récupération sur le compte destinataire (expense) — devise destinataire
        $this->transactionModel->addTransaction(
            (int) $transfer['to_account_id'],
            'expense',
            $debitAmount,
            'Virement',
            $motif,
            0
        );

        $this->transferModel->markCancelled($transferId);

        AuditLogRepository::log($moderatorId, AuditLogRepository::ACTION_TRANSFER_CANCEL, [
            'transfer_id'      => $transferId,
            'amount'           => $amount,
            'from_currency'    => $fromCurrency,
            'debit_amount'     => $debitAmount,
            'to_currency'      => $toCurrency,
        ], targetAccountId: (int) $transfer['from_account_id']);
        // Notifier les propriétaires des comptes concernés (et leurs tuteurs si mineurs)
        if ($fromAccount) {
            $this->notifyAccountOwner(
                (int) $fromAccount['user_id'],
                (int) $fromAccount['id'],
                'transfer_cancelled',
                'Virement #' . $transferId . ' annulé',
                'Le virement de ' . number_format($amount, 2, ',', ' ') . ' ' . $fromCurrency . ' depuis votre compte « ' . $fromAccount['name'] . ' » a été annulé par la modération. Le montant a été recrédité.'
            );
        }
        if ($toAccount && $toAccount['user_id'] !== ($fromAccount['user_id'] ?? null)) {
            $this->notifyAccountOwner(
                (int) $toAccount['user_id'],
                (int) $toAccount['id'],
                'transfer_cancelled',
                'Virement #' . $transferId . ' annulé',
                'Un virement de ' . number_format($debitAmount, 2, ',', ' ') . ' ' . $toCurrency . ' vers votre compte « ' . $toAccount['name'] . ' » a été annulé par la modération.'
            );
        }

        $this->setFlash('success', 'Virement #' . $transferId . ' annulé avec succès. Les soldes ont été rétablis.');
        $this->redirect('/moderation/transfers');
    }

    // ── Virements planifiés non exécutés : gestion manuelle ─────────────

    /**
     * Charge un virement encore planifié (non exécuté) ou interrompt la requête.
     */
    private function findScheduledTransferOrFail(int $transferId): array
    {
        $transfer = $this->transferModel->find($transferId);
        if (!$transfer || ($transfer['status'] ?? '') !== TransferRepository::STATUS_SCHEDULED) {
            $this->setFlash('danger', 'Virement introuvable ou déjà traité : seul un virement planifié non exécuté peut être géré ici.');
            $this->redirect('/moderation/transfers');
        }
        return $transfer;
    }

    /** Identifiants des opérations encore en attente d'un virement planifié. */
    private function pendingTransferTxIds(array $transfer): array
    {
        $ids = array_filter([(int) ($transfer['debit_tx_id'] ?? 0), (int) ($transfer['credit_tx_id'] ?? 0)]);
        if (empty($ids)) {
            return [];
        }
        return DB::table('transactions')->whereIn('id', $ids)->whereNotNull('scheduled_at')->pluck('id')->all();
    }

    /** Prévient les titulaires des deux comptes d'un virement. */
    private function notifyTransferParties(array $transfer, string $type, string $title, string $body): void
    {
        $notified = [];
        foreach ([(int) $transfer['from_account_id'], (int) $transfer['to_account_id']] as $accId) {
            $acc = $this->accountModel->find($accId);
            if (!$acc || isset($notified[(int) $acc['user_id']])) {
                continue;
            }
            $notified[(int) $acc['user_id']] = true;
            $this->notifyAccountOwner((int) $acc['user_id'], $accId, $type, $title, $body);
        }
    }

    /**
     * Annulation d'un virement planifié : ses opérations en attente sont
     * retirées (aucune opération inverse, rien n'ayant été débité ni crédité).
     */
    private function cancelScheduledTransfer(array $transfer): void
    {
        $transferId = (int) $transfer['id'];
        $txIds      = $this->pendingTransferTxIds($transfer);

        DB::transaction(function () use ($transferId, $txIds) {
            if ($txIds) {
                DB::table('transactions')->whereIn('id', $txIds)->delete();
            }
            $this->transferModel->markCancelled($transferId);
        });

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_TRANSFER_CANCEL, [
            'transfer_id'        => $transferId,
            'amount'             => (float) $transfer['amount'],
            'scheduled_at'       => $transfer['scheduled_at'],
            'pending_tx_removed' => $txIds,
        ], targetAccountId: (int) $transfer['from_account_id']);

        $this->notifyTransferParties($transfer, 'transfer_cancelled',
            'Virement planifié #' . $transferId . ' annulé',
            sprintf('Le virement de %s %s prévu le %s a été annulé par la modération. Il ne sera pas exécuté.',
                fmt_number((float) $transfer['amount']), $transfer['from_currency'] ?? '',
                date('d/m/Y à H\hi', strtotime($transfer['scheduled_at']))));

        $this->setFlash('success', sprintf(
            'Virement planifié #%d annulé : %d opération(s) en attente retirée(s), aucun mouvement de fonds.',
            $transferId, count($txIds)
        ));
        $this->redirect('/moderation/transfers');
    }

    /**
     * Exécute immédiatement un virement planifié (comme le ferait le
     * traitement automatique à l'échéance).
     */
    public function executeScheduledTransfer(string $id)
    {
        $transfer   = $this->findScheduledTransferOrFail((int) $id);
        $transferId = (int) $transfer['id'];
        $txIds      = $this->pendingTransferTxIds($transfer);

        if (count($txIds) !== 2) {
            $this->setFlash('danger', 'Les opérations de ce virement sont incomplètes : annulez-le plutôt que de l\'exécuter.');
            $this->redirect('/moderation/transfers');
        }

        DB::transaction(function () use ($transferId, $txIds) {
            DB::table('transactions')->whereIn('id', $txIds)->update(['scheduled_at' => null, 'updated_at' => now()]);
            $this->transferModel->markSuccess($transferId);
        });

        AuditLogRepository::log($this->getCurrentUserId(), 'transfer.execute_now', [
            'transfer_id'  => $transferId,
            'amount'       => (float) $transfer['amount'],
            'scheduled_at' => $transfer['scheduled_at'],
        ], targetAccountId: (int) $transfer['from_account_id']);

        $this->notifyTransferParties($transfer, 'transfer_executed',
            'Virement #' . $transferId . ' exécuté',
            sprintf('Le virement de %s %s prévu le %s a été exécuté par anticipation par la modération.',
                fmt_number((float) $transfer['amount']), $transfer['from_currency'] ?? '',
                date('d/m/Y à H\hi', strtotime($transfer['scheduled_at']))));

        $this->setFlash('success', 'Virement #' . $transferId . ' exécuté : les deux comptes ont été mis à jour.');
        $this->redirect('/moderation/transfers');
    }

    /**
     * Replanifie un virement non exécuté (virement et opérations en attente).
     */
    public function rescheduleTransfer(string $id)
    {
        $transfer   = $this->findScheduledTransferOrFail((int) $id);
        $transferId = (int) $transfer['id'];
        $dt         = parse_datetime_input((string) (request()->post('scheduled_at') ?? ''));

        if (!$dt || $dt->getTimestamp() <= time()) {
            $this->setFlash('danger', 'Indiquez une nouvelle date future (jj/mm/aaaa hh:mm). Pour exécuter tout de suite, utilisez « Exécuter maintenant ».');
            $this->redirect('/moderation/transfers');
        }
        $newDate = $dt->format('Y-m-d H:i:s');
        $txIds   = $this->pendingTransferTxIds($transfer);

        DB::transaction(function () use ($transferId, $txIds, $newDate) {
            if ($txIds) {
                DB::table('transactions')->whereIn('id', $txIds)->update(['scheduled_at' => $newDate, 'updated_at' => now()]);
            }
            $this->transferModel->update($transferId, ['scheduled_at' => $newDate]);
        });

        AuditLogRepository::log($this->getCurrentUserId(), 'transfer.reschedule', [
            'transfer_id' => $transferId,
            'old_date'    => $transfer['scheduled_at'],
            'new_date'    => $newDate,
        ], targetAccountId: (int) $transfer['from_account_id']);

        $this->notifyTransferParties($transfer, 'transfer_rescheduled',
            'Virement #' . $transferId . ' replanifié',
            sprintf('Le virement de %s %s est désormais prévu le %s (au lieu du %s).',
                fmt_number((float) $transfer['amount']), $transfer['from_currency'] ?? '',
                $dt->format('d/m/Y à H\hi'), date('d/m/Y à H\hi', strtotime($transfer['scheduled_at']))));

        $this->setFlash('success', sprintf('Virement #%d replanifié au %s.', $transferId, $dt->format('d/m/Y à H\hi')));
        $this->redirect('/moderation/transfers');
    }

    // =========================================================
    // PRÉLÈVEMENTS
    // =========================================================

    /**
     * Liste de tous les prélèvements.
     */
    public function directDebits()
    {

        $accountsMap = array_column($this->accountModel->findAll('id', 'ASC'), null, 'id');
        $allUsers    = $this->userModel->findAll('username', 'ASC');
        $usersMap    = array_column($allUsers, null, 'id');

        $rawDebits = $this->directDebitModel->findAll('created_at', 'DESC');
        $enriched  = [];
        foreach ($rawDebits as $d) {
            $toAcc   = $accountsMap[$d['to_account_id']]   ?? null;
            $fromAcc = ($d['from_account_id'] !== null) ? ($accountsMap[$d['from_account_id']] ?? null) : null;
            $creator = $usersMap[$d['created_by']] ?? null;
            $enriched[] = [
                'id'              => (int) $d['id'],
                'mandate_number'  => $d['mandate_number'],
                'scheduled_at'    => $d['scheduled_at'],
                'executed_at'     => $d['executed_at'],
                'amount'          => (float) $d['amount'],
                'motif'           => $d['motif'] ?? '',
                'from_account'    => $fromAcc ? ($fromAcc['name'] ?? 'Compte #' . $d['from_account_id']) : 'Banque',
                'to_account'      => $toAcc   ? ($toAcc['name']   ?? 'Compte #' . $d['to_account_id'])   : 'Compte #' . $d['to_account_id'],
                'status'          => $d['status'],
                'created_by_name' => $creator ? $creator['username'] : 'Modération',
                'created_at'      => $d['created_at'],
            ];
        }

        $debitsJson = json_encode(
            $enriched,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );

        return $this->render('moderation/direct_debits', [
            'title'      => 'Modération — Prélèvements',
            'debitsJson' => $debitsJson,
            'totalCount' => count($enriched),
            'csrfToken'  => csrf_token(),
        ]);
    }

    /**
     * Formulaire de création d'un prélèvement (GET).
     */
    public function createDirectDebitForm()
    {

        $allAccounts = $this->accountModel->findAll('name', 'ASC');

        return $this->render('moderation/direct_debits_create', [
            'title'       => 'Modération — Nouveau prélèvement',
            'allAccounts' => $allAccounts,
            'csrfToken'   => csrf_token(),
        ]);
    }

    /**
     * Créer un prélèvement (POST).
     */
    public function createDirectDebit()
    {

        $data = $this->getPostData([
            'mandate_number', 'scheduled_at', 'amount', 'motif', 'from_account_id', 'to_account_id',
            'mandate_kind', 'recurring_mode', 'interval_days', 'execution_day',
        ]);

        // Validation du numéro de mandat
        $mandateNumber = trim($data['mandate_number'] ?? '');
        if ($mandateNumber === '' || mb_strlen($mandateNumber) > 35) {
            $this->setFlash('danger', 'Le numéro de mandat est obligatoire (35 caractères max.).');
            $this->redirect('/moderation/direct-debits/create');
            return;
        }

        // Mandat inconnu : la modération précise s'il est ponctuel (prélèvement
        // unique, sans mandat enregistré) ou récurrent (mandat enregistré).
        $newMandateKind = null;
        if ($this->mandateModel->findUsableByNumber($mandateNumber) === null) {
            if ($this->mandateModel->numberExists($mandateNumber)) {
                $this->setFlash('danger', sprintf('Le mandat « %s » est révoqué : utilisez un autre numéro.', $mandateNumber));
                $this->redirect('/moderation/direct-debits/create');
                return;
            }
            $newMandateKind = $data['mandate_kind'] ?? '';
            if (!in_array($newMandateKind, [MandateRepository::TYPE_ONE_TIME, MandateRepository::TYPE_RECURRING], true)) {
                $this->setFlash('danger', sprintf(
                    'Le mandat « %s » n\'existe pas : précisez s\'il est ponctuel ou récurrent.',
                    $mandateNumber
                ));
                $this->redirect('/moderation/direct-debits/create');
                return;
            }
        }

        // Validation de la date d'exécution
        $dt = parse_datetime_input($data['scheduled_at'] ?? '');
        if (!$dt) {
            $this->setFlash('danger', 'La date d\'exécution est invalide (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/direct-debits/create');
            return;
        }
        $scheduledAt = $dt->format('Y-m-d H:i:s');

        // Validation du montant
        $amount = parse_amount($data['amount'] ?? null) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être strictement positif.');
            $this->redirect('/moderation/direct-debits/create');
            return;
        }

        // Compte destinataire (obligatoire)
        $toAccountId = (int) ($data['to_account_id'] ?? 0);
        $toAccount   = $toAccountId > 0 ? $this->accountModel->find($toAccountId) : null;
        if (!$toAccount) {
            $this->setFlash('danger', 'Compte destinataire invalide ou introuvable.');
            $this->redirect('/moderation/direct-debits/create');
            return;
        }

        $toBlockedReason = AccountRepository::operationBlockedReason($toAccount);
        if ($toBlockedReason !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $toBlockedReason);
            $this->redirect('/moderation/direct-debits/create');
            return;
        }

        // Compte émetteur (facultatif — vide ou 0 = banque)
        $fromAccountRaw = trim($data['from_account_id'] ?? '');
        $fromAccountId  = null;
        if ($fromAccountRaw !== '' && $fromAccountRaw !== '0') {
            $fromAccountId = (int) $fromAccountRaw;
            $fromAccount = $this->accountModel->find($fromAccountId);
            if (!$fromAccount) {
                $this->setFlash('danger', 'Compte émetteur introuvable.');
                $this->redirect('/moderation/direct-debits/create');
                return;
            }
            $fromBlockedReason = AccountRepository::operationBlockedReason($fromAccount);
            if ($fromBlockedReason !== null) {
                $this->setFlash('danger', 'Compte émetteur: ' . $fromBlockedReason);
                $this->redirect('/moderation/direct-debits/create');
                return;
            }
            if ($fromAccountId === $toAccountId) {
                $this->setFlash('danger', 'Le compte émetteur et le compte destinataire doivent être différents.');
                $this->redirect('/moderation/direct-debits/create');
                return;
            }
        }

        $motif = mb_substr(trim($data['motif'] ?? ''), 0, 255) ?: null;

        if ($newMandateKind === MandateRepository::TYPE_RECURRING) {
            $this->createRecurringMandateFromDirectDebit(
                $mandateNumber, $data, $scheduledAt, $amount, $motif,
                $toAccountId, $toAccount, $fromAccountId, $fromAccountId !== null ? $fromAccount : null
            );
            return;
        }

        $this->directDebitModel->createDirectDebit(
            $mandateNumber,
            $scheduledAt,
            $amount,
            $toAccountId,
            $fromAccountId,
            $motif,
            $this->getCurrentUserId()
        );

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_DIRECT_DEBIT_CREATE, ['mandate' => $mandateNumber, 'amount' => $amount], targetAccountId: $toAccountId);
        $this->setFlash('success', sprintf(
            'Prélèvement de %s %s planifié pour le %s sur « %s » (mandat %s).',
            number_format($amount, 2, ',', ' '),
            $toAccount['currency'] ?? 'EUR',
            date('d/m/Y à H\hi', $dt->getTimestamp()),
            $toAccount['name'],
            $mandateNumber
        ));
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Annuler un prélèvement planifié (POST).
     */
    public function cancelDirectDebit(string $id)
    {

        $debitId     = (int) $id;
        $directDebit = $this->directDebitModel->find($debitId);

        if (!$directDebit) {
            $this->setFlash('danger', 'Prélèvement introuvable.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        if (!$this->directDebitModel->canCancel($directDebit)) {
            $this->setFlash('danger', 'Ce prélèvement ne peut pas être annulé (statut incompatible).');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $this->directDebitModel->markCancelled($debitId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_DIRECT_DEBIT_CANCEL, ['mandate_number' => $directDebit['mandate_number'], 'amount' => (float) $directDebit['amount']], targetAccountId: (int) $directDebit['to_account_id']);
        // Notifier le propriétaire du compte débité (et ses tuteurs si compte mineur)
        $toAccount = $this->accountModel->find((int) $directDebit['to_account_id']);
        if ($toAccount) {
            $this->notifyAccountOwner(
                (int) $toAccount['user_id'],
                (int) $directDebit['to_account_id'],
                'direct_debit_cancelled',
                'Prélèvement #' . $debitId . ' annulé',
                'Le prélèvement (mandat ' . $directDebit['mandate_number'] . ') de ' . number_format((float) $directDebit['amount'], 2, ',', ' ') . ' € prévu sur votre compte « ' . $toAccount['name'] . ' » a été annulé par la modération.'
            );
        }
        $this->setFlash('success', 'Prélèvement #' . $debitId . ' (mandat ' . $directDebit['mandate_number'] . ') annulé.');
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Rejeter un prélèvement exécuté (POST) — crée des transactions inverses.
     */
    public function rejectDirectDebit(string $id)
    {

        $debitId     = (int) $id;
        $directDebit = $this->directDebitModel->find($debitId);

        if (!$directDebit) {
            $this->setFlash('danger', 'Prélèvement introuvable.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        if (!$this->directDebitModel->canReject($directDebit)) {
            $this->setFlash('danger', 'Ce prélèvement ne peut pas être rejeté (seuls les prélèvements exécutés sont rejetables).');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $moderatorId = $this->getCurrentUserId();
        $within48h   = $this->directDebitModel->isWithin48hOfExecution($directDebit);
        $reason      = trim((string) (request()->post('reason') ?? ''));

        // Dans les 48 h suivant l'exécution : motif + mot de passe obligatoires.
        // Au-delà : rejet libre, sans motif ni mot de passe.
        if ($within48h) {
            if ($reason === '') {
                $this->setFlash('danger', 'Le motif de rejet est obligatoire dans les 48 h suivant l\'exécution.');
                $this->redirect('/moderation/direct-debits');
                return;
            }
            if (mb_strlen($reason) > 500) {
                $reason = mb_substr($reason, 0, 500);
            }

            $password = (string) (request()->post('password') ?? '');
            $modUser  = $this->userModel->find($moderatorId);
            if (!$modUser || $password === '' || !password_verify($password, $modUser['password'])) {
                $this->setFlash('danger', 'Mot de passe incorrect : rejet annulé.');
                $this->redirect('/moderation/direct-debits');
                return;
            }
        } else {
            // Hors fenêtre 48 h : motif facultatif (tronqué si fourni).
            if ($reason !== '' && mb_strlen($reason) > 500) {
                $reason = mb_substr($reason, 0, 500);
            }
        }

        $amount        = (float) $directDebit['amount'];
        $toAccountId   = (int) $directDebit['to_account_id'];
        $fromAccountId = $directDebit['from_account_id'] !== null ? (int) $directDebit['from_account_id'] : null;
        $comment       = 'Rejet prélèvement mandat ' . $directDebit['mandate_number']
            . ($reason !== '' ? ' — Motif : ' . $reason : '');

        // Remboursement du compte débité (crédit = reversal)
        $this->transactionModel->addTransaction(
            $toAccountId,
            'income',
            $amount,
            'Rejet de prélèvement',
            $comment,
            $moderatorId
        );

        // Reprise sur le compte émetteur si applicable (débit = reversal)
        if ($fromAccountId !== null) {
            $this->transactionModel->addTransaction(
                $fromAccountId,
                'expense',
                $amount,
                'Rejet de prélèvement',
                $comment,
                $moderatorId
            );
        }

        $this->directDebitModel->markRejected($debitId, $reason !== '' ? $reason : null);

        AuditLogRepository::log($moderatorId, AuditLogRepository::ACTION_DIRECT_DEBIT_REJECT, ['mandate_number' => $directDebit['mandate_number'], 'amount' => $amount, 'reason' => $reason], targetAccountId: $toAccountId);
        // Notifier le propriétaire du compte débité (et ses tuteurs si compte mineur)
        $toAccount = $this->accountModel->find($toAccountId);
        if ($toAccount) {
            $notifBody = 'Le prélèvement (mandat ' . $directDebit['mandate_number'] . ') de '
                . number_format($amount, 2, ',', ' ') . ' € sur votre compte « ' . $toAccount['name']
                . ' » a été rejeté par la modération.'
                . ($reason !== '' ? ' Motif : ' . $reason . '.' : '')
                . ' Le montant a été recrédité.';
            $this->notifyAccountOwner(
                (int) $toAccount['user_id'],
                $toAccountId,
                'direct_debit_rejected',
                'Prélèvement rejeté — ' . number_format($amount, 2, ',', ' ') . ' €',
                $notifBody
            );
        }

        $this->setFlash('success', sprintf(
            'Prélèvement #%d (mandat %s) rejeté — montant de %s € recrédité sur le compte.',
            $debitId,
            $directDebit['mandate_number'],
            number_format($amount, 2, ',', ' ')
        ));
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Réactiver un prélèvement annulé avant sa date d'exécution (POST).
     */
    public function reactivateDirectDebit(string $id)
    {

        $debitId     = (int) $id;
        $directDebit = $this->directDebitModel->find($debitId);

        if (!$directDebit) {
            $this->setFlash('danger', 'Prélèvement introuvable.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        if (!$this->directDebitModel->canReactivate($directDebit)) {
            $this->setFlash('danger', 'Ce prélèvement ne peut pas être réactivé (il doit être annulé et sa date d\'exécution doit être dans le futur).');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $this->directDebitModel->reactivate($debitId);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            'direct_debit.reactivate',
            ['mandate_number' => $directDebit['mandate_number'], 'amount' => (float) $directDebit['amount']],
            targetAccountId: (int) $directDebit['to_account_id']
        );

        $toAccount = $this->accountModel->find((int) $directDebit['to_account_id']);
        if ($toAccount) {
            $scheduledDate = (new \DateTime($directDebit['scheduled_at']))->format('d/m/Y à H\hi');
            $this->notifyAccountOwner(
                (int) $toAccount['user_id'],
                (int) $directDebit['to_account_id'],
                'direct_debit_reactivated',
                'Prélèvement #' . $debitId . ' réactivé',
                'Le prélèvement (mandat ' . $directDebit['mandate_number'] . ') de '
                    . number_format((float) $directDebit['amount'], 2, ',', ' ') . ' €'
                    . ' sur votre compte « ' . $toAccount['name'] . ' »'
                    . ' a été réactivé par la modération et sera exécuté le ' . $scheduledDate . '.'
            );
        }

        $this->setFlash('success', sprintf(
            'Prélèvement #%d (mandat %s) réactivé — exécution prévue le %s.',
            $debitId,
            $directDebit['mandate_number'],
            (new \DateTime($directDebit['scheduled_at']))->format('d/m/Y à H\hi')
        ));
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Réexécute un prélèvement rejeté ou échoué (POST).
     */
    public function retryDirectDebit(string $id)
    {

        $debitId     = (int) $id;
        $directDebit = $this->directDebitModel->find($debitId);

        if (!$directDebit) {
            $this->setFlash('danger', 'Prélèvement introuvable.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        if (!$this->directDebitModel->canRetry($directDebit)) {
            $this->setFlash('danger', 'Ce prélèvement ne peut pas être réexécuté (statut incompatible ou limite d\'une réexécution déjà atteinte).');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $retryData    = $this->getPostData(['scheduled_at']);
        $scheduledAt  = null;
        $rawRetryDate = trim($retryData['scheduled_at'] ?? '');
        if ($rawRetryDate !== '') {
            $dt = parse_datetime_input($rawRetryDate);
            if (!$dt) {
                $this->setFlash('danger', 'Date de planification invalide (format attendu : jj/mm/aaaa hh:mm).');
                $this->redirect('/moderation/direct-debits');
                return;
            }
            $scheduledAt = $dt->format('Y-m-d H:i:s');
        }

        $newId = $this->directDebitModel->retry($debitId, $scheduledAt);

        if ($newId === null) {
            $this->setFlash('danger', 'Erreur lors de la réexécution du prélèvement.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $dateInfo = $scheduledAt ? ' pour le ' . (new \DateTime($scheduledAt))->format('d/m/Y à H\hi') : '';
        $this->setFlash('success', sprintf(
            'Prélèvement #%d (mandat %s) reprogrammé%s → nouveau prélèvement #%d planifié.',
            $debitId,
            $directDebit['mandate_number'],
            $dateInfo,
            $newId
        ));
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Recherche de comptes pour l'autocomplete (GET, JSON).
     * Paramètre : ?q=terme_de_recherche
     */
    public function searchAccounts()
    {

        $q = trim(request()->query('q') ?? '');
        if (strlen($q) < 2) {
            $this->json([]);
            return;
        }

        $type = (request()->query('type') !== null) && request()->query('type') !== '' ? request()->query('type') : null;

        $rows    = $this->accountModel->searchByQuery($q, 15, $type);
        $results = [];
        foreach ($rows as $row) {
            // Construire une ligne de sous-texte avec les infos du titulaire
            $ownerParts = [$row['username']];
            if (!empty($row['email'])) {
                $ownerParts[] = $row['email'];
            }
            if (!empty($row['company_name'])) {
                $ownerParts[] = $row['company_name'];
            }
            if (!empty($row['siret'])) {
                $ownerParts[] = 'SIRET ' . $row['siret'];
            }
            $ownerDetail = implode(' · ', $ownerParts);

            $results[] = [
                'id'           => (int) $row['id'],
                'label'        => $row['name'] . ' (' . strtoupper((string) $row['currency']) . ') — ' . $ownerDetail,
                'name'         => $row['name'],
                'currency'     => $row['currency'],
                'owner'        => $row['username'],
                'email'        => $row['email']        ?? '',
                'company_name' => $row['company_name'] ?? '',
                'siret'        => $row['siret']        ?? '',
            ];
        }

        $this->json($results);
    }

    public function searchUsers()
    {

        $q = trim(request()->query('q') ?? '');
        if (strlen($q) < 2) {
            $this->json([]);
            return;
        }

        $type = request()->query('type') ?? 'all'; // 'minor', 'adult', 'all'
        $rows = $this->userModel->searchByQuery($q, 20);

        $results = [];
        foreach ($rows as $row) {
            $isMinor = UserRepository::isMinorFromDate($row['birth_date'] ?? null);
            if ($type === 'minor' && !$isMinor) continue;
            if ($type === 'adult' && $isMinor) continue;

            $results[] = [
                'id'       => (int) $row['id'],
                'label'    => $row['username'] . ' — ' . $row['email'],
                'username' => $row['username'],
                'email'    => $row['email'],
            ];
        }

        $this->json($results);
    }

    // =========================================================
    // TUTELLES LÉGALES — COMPTES MINEURS
    // =========================================================

    /**
     * Formulaire de création d'un compte mineur (GET).
     * Le modérateur choisit l'utilisateur mineur, le nom du compte et 1 ou 2 tuteurs adultes.
     */
    public function createMinorAccountForm()
    {

        $allUsers   = $this->userModel->findAll('username', 'ASC');
        $minorUsers = array_values(array_filter($allUsers, fn($u) => UserRepository::isMinorFromDate($u['birth_date'] ?? null)));

        return $this->render('moderation/minor_account_create', [
            'title'      => 'Modération — Nouveau compte mineur',
            'minorUsers' => $minorUsers,
            'csrfToken'  => csrf_token(),
        ]);
    }

    /**
     * Créer un compte mineur (POST).
     * Les tutelles légales doivent être configurées séparément avant la création du compte.
     */
    public function createMinorAccount()
    {

        $data = $this->getPostData(['minor_user_id', 'name', 'currency']);

        $minorUserId = (int) ($data['minor_user_id'] ?? 0);
        $minor       = $minorUserId > 0 ? $this->userModel->find($minorUserId) : null;
        if (!$minor || !UserRepository::isMinorFromDate($minor['birth_date'] ?? null)) {
            $this->setFlash('danger', 'Utilisateur mineur introuvable ou non mineur.');
            $this->redirect('/moderation/minor-accounts/create');
            return;
        }

        $name = trim($data['name'] ?? '');
        if ($name === '' || mb_strlen($name) > AccountRepository::NAME_MAX_LENGTH) {
            $this->setFlash('danger', 'Le nom du compte est obligatoire (100 caractères max.).');
            $this->redirect('/moderation/minor-accounts/create');
            return;
        }

        $allowedCurrencies = AccountRepository::CURRENCIES;
        $currency = in_array($data['currency'] ?? '', $allowedCurrencies, true) ? $data['currency'] : 'EUR';

        $moderatorId = $this->getCurrentUserId();

        $minorAccountId = $this->accountModel->createAccount($minorUserId, $name, $currency, 0.0, 'minor', null);

        AuditLogRepository::log($moderatorId, AuditLogRepository::ACTION_MINOR_ACCOUNT_CREATE, [
            'name'  => $name,
            'minor' => $minor['username'],
        ], targetUserId: $minorUserId, targetAccountId: $minorAccountId);

        $this->setFlash('success', sprintf(
            'Compte mineur « %s » créé pour %s.',
            $name,
            $minor['username']
        ));
        $this->redirect('/moderation/guardianships');
    }

    /**
     * Liste de toutes les tutelles légales (GET).
     */
    public function guardianships()
    {

        $allGuardianships = $this->guardianshipModel->findAll('minor_user_id', 'ASC');
        $enriched         = [];
        foreach ($allGuardianships as $g) {
            $minor    = $this->userModel->find((int) $g['minor_user_id']);
            $guardian = $this->userModel->find((int) $g['guardian_user_id']);
            $enriched[] = [
                'id'               => (int) $g['id'],
                'minor_user_id'    => (int) $g['minor_user_id'],
                'guardian_user_id' => (int) $g['guardian_user_id'],
                'minor_username'   => $minor    ? $minor['username']    : 'Utilisateur #' . $g['minor_user_id'],
                'minor_birth_date' => $minor    ? ($minor['birth_date'] ?? null) : null,
                'is_still_minor'   => $minor    ? UserRepository::isMinorFromDate($minor['birth_date'] ?? null) : false,
                'guardian_username' => $guardian ? $guardian['username'] : 'Utilisateur #' . $g['guardian_user_id'],
                'created_at'       => $g['created_at'],
            ];
        }

        $allUsers   = $this->userModel->findAll('username', 'ASC');
        $adultUsers = array_values(array_filter($allUsers, fn($u) => !UserRepository::isMinorFromDate($u['birth_date'] ?? null)));
        $minorUsers = array_values(array_filter($allUsers, fn($u) => UserRepository::isMinorFromDate($u['birth_date'] ?? null)));

        return $this->render('moderation/guardianships', [
            'title'         => 'Modération — Tutelles légales',
            'guardianships' => $enriched,
            'adultUsers'    => $adultUsers,
            'minorUsers'    => $minorUsers,
            'csrfToken'     => csrf_token(),
        ]);
    }

    /**
     * Ajouter un responsable légal à un mineur (POST).
     */
    public function addGuardian(string $minorId)
    {

        $minorUserId = (int) $minorId;
        $minor       = $this->userModel->find($minorUserId);
        if (!$minor || !UserRepository::isMinorFromDate($minor['birth_date'] ?? null)) {
            $this->setFlash('danger', 'Utilisateur mineur introuvable ou non mineur.');
            $this->redirect('/moderation/guardianships');
            return;
        }

        $data           = $this->getPostData(['guardian_user_id']);
        $guardianUserId = (int) ($data['guardian_user_id'] ?? 0);
        $guardian       = $guardianUserId > 0 ? $this->userModel->find($guardianUserId) : null;

        if (!$guardian) {
            $this->setFlash('danger', 'Responsable légal introuvable.');
            $this->redirect('/moderation/guardianships');
            return;
        }
        if (UserRepository::isMinorFromDate($guardian['birth_date'] ?? null)) {
            $this->setFlash('danger', 'Le responsable légal doit être majeur.');
            $this->redirect('/moderation/guardianships');
            return;
        }
        if ($guardianUserId === $minorUserId) {
            $this->setFlash('danger', 'Le responsable légal ne peut pas être le mineur lui-même.');
            $this->redirect('/moderation/guardianships');
            return;
        }
        if ($this->guardianshipModel->countGuardiansOf($minorUserId) >= 2) {
            $this->setFlash('danger', sprintf(
                '%s a déjà 2 responsables légaux (maximum autorisé).',
                $minor['username']
            ));
            $this->redirect('/moderation/guardianships');
            return;
        }
        if ($this->guardianshipModel->isGuardianOf($guardianUserId, $minorUserId)) {
            $this->setFlash('warning', sprintf(
                '%s est déjà responsable légal de %s.',
                $guardian['username'],
                $minor['username']
            ));
            $this->redirect('/moderation/guardianships');
            return;
        }

        $this->guardianshipModel->addGuardian($minorUserId, $guardianUserId, $this->getCurrentUserId());
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_GUARDIANSHIP_ADD, ['minor' => $minor['username'], 'guardian' => $guardian['username']], targetUserId: $minorUserId);
        $this->setFlash('success', sprintf(
            '%s est désormais responsable légal de %s.',
            $guardian['username'],
            $minor['username']
        ));
        $this->redirect('/moderation/guardianships');
    }

    /**
     * Supprimer une tutelle légale (POST).
     */
    public function removeGuardian(string $id)
    {

        $guardianshipId = (int) $id;
        $guardianship   = $this->guardianshipModel->find($guardianshipId);
        if (!$guardianship) {
            $this->setFlash('danger', 'Tutelle introuvable.');
            $this->redirect('/moderation/guardianships');
            return;
        }

        $this->guardianshipModel->removeGuardianship($guardianshipId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_GUARDIANSHIP_REMOVE, ['minor_user_id' => (int) $guardianship['minor_user_id'], 'guardian_user_id' => (int) $guardianship['guardian_user_id']], targetUserId: (int) $guardianship['minor_user_id']);
        $this->setFlash('success', 'Tutelle légale supprimée.');
        $this->redirect('/moderation/guardianships');
    }

    // ============================================================
    // TICKETING
    // ============================================================

    /**
     * Liste de tous les tickets (modération).
     */
    public function ticketIndex()
    {

        $statusFilter = trim(request()->query('status') ?? '');
        if ($statusFilter !== '' && !array_key_exists($statusFilter, TicketRepository::STATUSES)) {
            $statusFilter = '';
        }

        $tickets   = $this->ticketModel->getAll($statusFilter);
        $openCount = $this->ticketModel->countOpen();

        return $this->render('moderation/tickets', [
            'title'        => 'Tickets — Modération',
            'tickets'      => $tickets,
            'statuses'     => TicketRepository::STATUSES,
            'statusFilter' => $statusFilter,
            'openCount'    => $openCount,
        ]);
    }

    /**
     * Détail d'un ticket + réponse modérateur.
     */
    public function ticketShow(string $id)
    {

        $ticketId = (int) $id;
        $ticket   = $this->ticketModel->findWithUser($ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/moderation/tickets');
            return;
        }

        // Passer automatiquement en "in_progress" à la première ouverture
        if ($ticket['status'] === 'open') {
            $this->ticketModel->update($ticketId, ['status' => 'in_progress']);
            $ticket['status'] = 'in_progress';
        }

        $messages = $this->ticketMessageModel->getByTicket($ticketId);
        $account  = $ticket['account_id'] ? $this->accountModel->find((int) $ticket['account_id']) : null;

        return $this->render('moderation/ticket_show', [
            'title'    => '[Mod] Ticket #' . $ticketId . ' — ' . $ticket['subject'],
            'ticket'   => $ticket,
            'messages' => $messages,
            'account'  => $account,
            'statuses' => TicketRepository::STATUSES,
        ]);
    }

    /**
     * Réponse du modérateur à un ticket.
     */
    public function ticketReply(string $id)
    {

        $ticketId    = (int) $id;
        $moderatorId = $this->getCurrentUserId();

        $ticket = $this->ticketModel->find($ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/moderation/tickets');
            return;
        }

        $data = $this->getPostData(['body']);
        $body = trim($data['body']);
        if (mb_strlen($body) < 2) {
            $this->setFlash('danger', 'Réponse trop courte.');
            $this->redirect('/moderation/tickets/' . $ticketId);
            return;
        }

        $this->ticketMessageModel->post($ticketId, $moderatorId, $body, true);

        // Passer en "pending_user" une fois que le modérateur a répondu
        if (!TicketRepository::isClosed($ticket['status'])) {
            $this->ticketModel->update($ticketId, ['status' => 'pending_user']);
        }

        // Notifier le créateur du ticket (si différent du modérateur)
        if ((int) $ticket['user_id'] !== $moderatorId) {
            $this->notifModel->notify(
                (int) $ticket['user_id'],
                'ticket_replied',
                'Réponse à votre ticket #' . $ticketId,
                'La modération a répondu à votre ticket « ' . $ticket['subject'] . ' ».',
                '/tickets/' . $ticketId
            );
        }

        $this->setFlash('success', 'Réponse envoyée.');
        $this->redirect('/moderation/tickets/' . $ticketId . '#messages');
    }

    /**
     * Mise à jour du statut d'un ticket.
     */
    public function ticketUpdateStatus(string $id)
    {

        $ticketId = (int) $id;
        $ticket   = $this->ticketModel->find($ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/moderation/tickets');
            return;
        }

        $data      = $this->getPostData(['status']);
        $newStatus = $data['status'];
        if (!array_key_exists($newStatus, TicketRepository::STATUSES)) {
            $this->setFlash('danger', 'Statut invalide.');
            $this->redirect('/moderation/tickets/' . $ticketId);
            return;
        }

        $this->ticketModel->update($ticketId, ['status' => $newStatus]);
        $this->setFlash('success', 'Statut mis à jour : ' . TicketRepository::statusLabel($newStatus) . '.');
        $this->redirect('/moderation/tickets/' . $ticketId);
    }

    // ================================================================
    // Mandats professionnels
    // ================================================================

    /**
     * Liste des mandats.
     */
    public function mandates()
    {

        $mandates = $this->mandateModel->getAllWithAccounts();

        return $this->render('moderation/mandates', [
            'title'    => 'Modération — Mandats',
            'mandates' => $mandates,
        ]);
    }

    /**
     * Formulaire de création de mandat.
     */
    public function createMandateForm()
    {

        return $this->render('moderation/mandate_create', [
            'title' => 'Créer un mandat',
            'types' => MandateRepository::TYPES,
        ]);
    }

    /**
     * Enregistre un mandat récurrent saisi depuis le formulaire de prélèvement.
     * Sa première échéance est la date du prélèvement : le traitement planifié
     * génère alors chaque prélèvement (le premier compris), sans doublon.
     */
    private function createRecurringMandateFromDirectDebit(
        string $number, array $data, string $firstExecutionAt, float $amount, ?string $motif,
        int $recipientAccountId, array $recipientAccount, ?int $emitterAccountId, ?array $emitterAccount
    ): void {
        // Même règle que la création de mandat : émetteur professionnel ou banque.
        if ($emitterAccount !== null && ($emitterAccount['type'] ?? '') !== 'pro') {
            $this->setFlash('danger', 'Un mandat récurrent exige un compte émetteur professionnel (ou aucun compte : mandat de la banque).');
            $this->redirect('/moderation/direct-debits/create');
        }

        $intervalDays = null;
        $executionDay = null;
        if (($data['recurring_mode'] ?? 'interval') === 'fixed_day') {
            $executionDay = (int) ($data['execution_day'] ?? 0);
            if ($executionDay < 1 || $executionDay > 31) {
                $this->setFlash('danger', 'Le jour d\'exécution fixe doit être compris entre 1 et 31.');
                $this->redirect('/moderation/direct-debits/create');
            }
            // Première échéance : le premier « jour fixe » à partir de la date saisie
            // (même règle de fin de mois que les mandats : 28 en février).
            $start = new \DateTime($firstExecutionAt);
            $first = clone $start;
            for ($i = 0; $i < 2; $i++) {
                $y   = (int) $first->format('Y');
                $mon = (int) $first->format('n');
                $day = $mon === 2 ? min($executionDay, 28) : min($executionDay, (int) $first->format('t'));
                $first->setDate($y, $mon, $day);
                if ($first >= $start) {
                    break;
                }
                $first->modify('first day of next month');
            }
            $firstExecutionAt = $first->format('Y-m-d H:i:s');
        } else {
            $intervalDays = (int) ($data['interval_days'] ?? 0);
            if ($intervalDays < 1) {
                $this->setFlash('danger', 'L\'intervalle de prélèvement doit être d\'au moins 1 jour.');
                $this->redirect('/moderation/direct-debits/create');
            }
        }

        $this->mandateModel->createMandate(
            $number,
            $emitterAccountId,
            $recipientAccountId,
            $motif ?? '',
            $amount,
            MandateRepository::TYPE_RECURRING,
            $intervalDays,
            $this->getCurrentUserId(),
            $firstExecutionAt,
            $executionDay
        );

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_MANDATE_CREATE, [
            'number'        => $number,
            'amount'        => $amount,
            'type'          => MandateRepository::TYPE_RECURRING,
            'bank_mandate'  => $emitterAccountId === null,
            'interval_days' => $intervalDays,
            'execution_day' => $executionDay,
            'source'        => 'direct_debit_form',
        ], targetAccountId: $recipientAccountId);

        $this->setFlash('success', sprintf(
            'Mandat récurrent %s enregistré : %s %s prélevés sur « %s » %s, à partir du %s. Les prélèvements seront générés automatiquement.',
            $number,
            fmt_number($amount),
            $recipientAccount['currency'] ?? 'EUR',
            $recipientAccount['name'],
            $executionDay !== null ? 'le ' . $executionDay . ' de chaque mois' : 'tous les ' . $intervalDays . ' jour(s)',
            date('d/m/Y à H\hi', strtotime($firstExecutionAt))
        ));
        $this->redirect('/moderation/mandates');
    }

    /**
     * Indique si un numéro de mandat existe (formulaire de prélèvement, JSON).
     */
    public function lookupMandate()
    {
        $number  = trim((string) request()->query('number', ''));
        $mandate = $number !== '' ? $this->mandateModel->findOneBy(['number' => $number]) : null;
        $this->json([
            'exists' => $mandate !== null,
            'usable' => $mandate !== null && ($mandate['status'] ?? '') !== MandateRepository::STATUS_REVOKED,
            'type'   => $mandate['type'] ?? null,
        ]);
    }

    /**
     * Traitement de la création de mandat (POST).
     */
    public function createMandate()
    {

        $data = $this->getPostData([
            'number', 'bank_mandate', 'emitter_account_id', 'recipient_account_id',
            'description', 'amount', 'type', 'recurring_mode', 'interval_days',
            'execution_day', 'first_execution_at',
        ]);

        $number = trim($data['number'] ?? '');
        if ($number === '') {
            $this->setFlash('danger', 'Le numéro de mandat est obligatoire.');
            $this->redirect('/moderation/mandates/create');
            return;
        }

        if ($this->mandateModel->numberExists($number)) {
            $this->setFlash('danger', 'Ce numéro de mandat existe déjà.');
            $this->redirect('/moderation/mandates/create');
            return;
        }

        // Mandat émis par la banque : pas de compte émetteur, aucun crédit lors de l'exécution
        $isBankMandate = !empty($data['bank_mandate']);

        // Compte émetteur (pro à créditer) — facultatif si mandat bancaire
        $emitterAccountId = null;
        $emitterAccount   = null;
        if (!$isBankMandate) {
            $emitterAccountId = (int) ($data['emitter_account_id'] ?? 0);
            $emitterAccount   = $emitterAccountId > 0 ? $this->accountModel->find($emitterAccountId) : null;
            if (!$emitterAccount) {
                $this->setFlash('danger', 'Compte émetteur (professionnel) invalide.');
                $this->redirect('/moderation/mandates/create');
                return;
            }
            $emitterBlockedReason = AccountRepository::operationBlockedReason($emitterAccount);
            if ($emitterBlockedReason !== null) {
                $this->setFlash('danger', 'Compte émetteur: ' . $emitterBlockedReason);
                $this->redirect('/moderation/mandates/create');
                return;
            }
            if (($emitterAccount['type'] ?? '') !== 'pro') {
                $this->setFlash('danger', 'Le compte émetteur doit être un compte professionnel.');
                $this->redirect('/moderation/mandates/create');
                return;
            }
        }

        // Compte destinataire (à débiter)
        $recipientAccountId = (int) ($data['recipient_account_id'] ?? 0);
        $recipientAccount = $recipientAccountId > 0 ? $this->accountModel->find($recipientAccountId) : null;
        if (!$recipientAccount) {
            $this->setFlash('danger', 'Compte destinataire invalide.');
            $this->redirect('/moderation/mandates/create');
            return;
        }
        $recipientBlockedReason = AccountRepository::operationBlockedReason($recipientAccount);
        if ($recipientBlockedReason !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $recipientBlockedReason);
            $this->redirect('/moderation/mandates/create');
            return;
        }

        if ($emitterAccountId !== null && $emitterAccountId === $recipientAccountId) {
            $this->setFlash('danger', 'Le compte émetteur et le compte destinataire doivent être différents.');
            $this->redirect('/moderation/mandates/create');
            return;
        }

        $description = trim($data['description'] ?? '');

        $amount = parse_amount($data['amount'] ?? null) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être strictement positif.');
            $this->redirect('/moderation/mandates/create');
            return;
        }

        $type = $data['type'] ?? '';
        if (!array_key_exists($type, MandateRepository::TYPES)) {
            $this->setFlash('danger', 'Type de mandat invalide.');
            $this->redirect('/moderation/mandates/create');
            return;
        }

        $intervalDays = null;
        $executionDay = null;
        if ($type === MandateRepository::TYPE_RECURRING) {
            $recurringMode = $data['recurring_mode'] ?? 'interval';
            if ($recurringMode === 'fixed_day') {
                $executionDay = (int) ($data['execution_day'] ?? 0);
                if ($executionDay < 1 || $executionDay > 31) {
                    $this->setFlash('danger', 'Le jour d\'exécution fixe doit être compris entre 1 et 31.');
                    $this->redirect('/moderation/mandates/create');
                    return;
                }
            } else {
                $intervalDays = (int) ($data['interval_days'] ?? 0);
                if ($intervalDays < 1) {
                    $this->setFlash('danger', 'L\'intervalle de prélèvement doit être d\'au moins 1 jour.');
                    $this->redirect('/moderation/mandates/create');
                    return;
                }
            }
        }

        $firstExecutionAt = null;
        $rawDate = trim($data['first_execution_at'] ?? '');
        if ($rawDate !== '') {
            $dt = parse_datetime_input($rawDate);
            if (!$dt) {
                $this->setFlash('danger', 'Date de première exécution invalide (format attendu : jj/mm/aaaa hh:mm).');
                $this->redirect('/moderation/mandates/create');
                return;
            }
            $firstExecutionAt = $dt->format('Y-m-d H:i:s');
        }

        $this->mandateModel->createMandate(
            $number,
            $emitterAccountId,
            $recipientAccountId,
            $description,
            $amount,
            $type,
            $intervalDays,
            $this->getCurrentUserId(),
            $firstExecutionAt,
            $executionDay
        );

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_MANDATE_CREATE, ['number' => $number, 'amount' => $amount, 'type' => $type, 'bank_mandate' => $isBankMandate], targetAccountId: $recipientAccountId);
        $emitterLabel = $emitterAccount ? $emitterAccount['name'] : 'Banque';
        $this->setFlash('success', sprintf(
            'Mandat %s créé — %s € %s, émetteur « %s », destinataire « %s ».',
            $number,
            number_format($amount, 2, ',', ' '),
            MandateRepository::TYPES[$type],
            $emitterLabel,
            $recipientAccount['name']
        ));
        $this->redirect('/moderation/mandates');
    }

    /**
     * Modifier le montant, le descriptif et le type d'un mandat (POST).
     */
    public function editMandate(string $id)
    {

        $mandateId = (int) $id;
        $mandate   = $this->mandateModel->find($mandateId);

        if (!$mandate) {
            $this->setFlash('danger', 'Mandat introuvable.');
            $this->redirect('/moderation/mandates');
            return;
        }

        if ($mandate['status'] === MandateRepository::STATUS_REVOKED) {
            $this->setFlash('danger', 'Un mandat révoqué ne peut pas être modifié.');
            $this->redirect('/moderation/mandates');
            return;
        }

        $data = $this->getPostData(['description', 'amount', 'type', 'interval_days', 'execution_day']);

        $description = trim($data['description'] ?? '');

        $amount = parse_amount($data['amount'] ?? null) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être strictement positif.');
            $this->redirect('/moderation/mandates');
            return;
        }

        $type = $data['type'] ?? '';
        if (!array_key_exists($type, MandateRepository::TYPES)) {
            $this->setFlash('danger', 'Type de mandat invalide.');
            $this->redirect('/moderation/mandates');
            return;
        }

        $updates = [
            'description' => $description,
            'amount'      => $amount,
            'type'        => $type,
        ];

        if ($type === MandateRepository::TYPE_RECURRING) {
            $executionDay = (int) ($data['execution_day'] ?? 0);
            if ($executionDay >= 1 && $executionDay <= 31) {
                $updates['execution_day']  = $executionDay;
                $updates['interval_days']  = null;
            } else {
                $intervalDays = (int) ($data['interval_days'] ?? 0);
                if ($intervalDays < 1) {
                    $this->setFlash('danger', 'L\'intervalle ou le jour fixe est requis pour un mandat récurrent.');
                    $this->redirect('/moderation/mandates');
                    return;
                }
                $updates['interval_days'] = $intervalDays;
                $updates['execution_day'] = null;
            }
        } else {
            $updates['interval_days'] = null;
            $updates['execution_day'] = null;
        }

        $this->mandateModel->update($mandateId, $updates);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_MANDATE_EDIT,
            [
                'number'      => $mandate['number'],
                'amount'      => $amount,
                'type'        => $type,
                'description' => $description,
            ],
            targetAccountId: (int) $mandate['recipient_account_id']
        );

        $this->setFlash('success', 'Mandat ' . $mandate['number'] . ' modifié.');
        $this->redirect('/moderation/mandates');
    }

    /**
     * Reprogrammer la date de prochaine exécution d'un mandat actif (POST).
     */
    public function rescheduleMandate(string $id)
    {

        $mandateId = (int) $id;
        $mandate   = $this->mandateModel->find($mandateId);

        if (!$mandate || $mandate['status'] !== MandateRepository::STATUS_ACTIVE) {
            $this->setFlash('danger', 'Mandat introuvable ou non actif.');
            $this->redirect('/moderation/mandates');
            return;
        }

        $recipient = $this->accountModel->find((int) $mandate['recipient_account_id']);
        if ($recipient && ($reason = AccountRepository::operationBlockedReason($recipient)) !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $reason);
            $this->redirect('/moderation/mandates');
            return;
        }

        $data    = $this->getPostData(['next_execution_at']);
        $rawDate = trim($data['next_execution_at'] ?? '');
        $dt      = parse_datetime_input($rawDate);
        if (!$dt) {
            $this->setFlash('danger', 'Date invalide (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/mandates');
            return;
        }

        $nextExecutionAt = $dt->format('Y-m-d H:i:s');
        $this->mandateModel->updateNextExecution($mandateId, $nextExecutionAt);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_MANDATE_RESCHEDULE,
            ['number' => $mandate['number'], 'new_date' => $nextExecutionAt],
            targetAccountId: (int) $mandate['recipient_account_id']
        );
        $this->setFlash('success', sprintf(
            'Mandat %s reprogrammé au %s.',
            $mandate['number'],
            $dt->format('d/m/Y à H\\hi')
        ));
        $this->redirect('/moderation/mandates');
    }

    /**
     * Reprogrammer la date d’exécution d’un prélèvement planifié (POST).
     */
    public function rescheduleDirectDebit(string $id)
    {

        $debitId     = (int) $id;
        $directDebit = $this->directDebitModel->find($debitId);

        if (!$directDebit || $directDebit['status'] !== DirectDebitRepository::STATUS_SCHEDULED) {
            $this->setFlash('danger', 'Prélèvement introuvable ou non planifié.');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $toAccount = $this->accountModel->find((int) $directDebit['to_account_id']);
        if ($toAccount && ($reason = AccountRepository::operationBlockedReason($toAccount)) !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $reason);
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $data        = $this->getPostData(['scheduled_at']);
        $rawDate     = trim($data['scheduled_at'] ?? '');
        $dt          = parse_datetime_input($rawDate);
        if (!$dt) {
            $this->setFlash('danger', 'Date invalide (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/direct-debits');
            return;
        }

        $scheduledAt = $dt->format('Y-m-d H:i:s');
        $this->directDebitModel->reschedule($debitId, $scheduledAt);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_DIRECT_DEBIT_RESCHEDULE,
            ['id' => $debitId, 'mandate' => $directDebit['mandate_number'], 'new_date' => $scheduledAt],
            targetAccountId: (int) $directDebit['to_account_id']
        );
        $this->setFlash('success', sprintf(
            'Prélèvement #%d (mandat %s) reprogrammé au %s.',
            $debitId,
            $directDebit['mandate_number'],
            $dt->format('d/m/Y à H\\hi')
        ));
        $this->redirect('/moderation/direct-debits');
    }

    /**
     * Révoquer un mandat (POST).
     */
    public function revokeMandate(string $id)
    {

        $mandateId = (int) $id;
        $mandate   = $this->mandateModel->find($mandateId);

        if (!$mandate) {
            $this->setFlash('danger', 'Mandat introuvable.');
            $this->redirect('/moderation/mandates');
            return;
        }

        if ($mandate['status'] === MandateRepository::STATUS_REVOKED) {
            $this->setFlash('warning', 'Ce mandat est déjà révoqué.');
            $this->redirect('/moderation/mandates');
            return;
        }

        $this->mandateModel->revoke($mandateId);
        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_MANDATE_REVOKE, ['number' => $mandate['number'], 'amount' => $mandate['amount']], targetAccountId: (int) $mandate['emitter_account_id']);
        // Notifier les propriétaires des comptes concernés (et leurs tuteurs si mineurs)
        $emitterAccount   = $this->accountModel->find((int) $mandate['emitter_account_id']);
        $recipientAccount = $this->accountModel->find((int) $mandate['recipient_account_id']);
        if ($emitterAccount) {
            $this->notifyAccountOwner(
                (int) $emitterAccount['user_id'],
                (int) $emitterAccount['id'],
                'mandate_revoked',
                'Mandat ' . $mandate['number'] . ' révoqué',
                'Le mandat ' . $mandate['number'] . ' associé à votre compte « ' . $emitterAccount['name'] . ' » a été révoqué par la modération.'
            );
        }
        if ($recipientAccount && (int) $recipientAccount['user_id'] !== (int) ($emitterAccount['user_id'] ?? -1)) {
            $this->notifyAccountOwner(
                (int) $recipientAccount['user_id'],
                (int) $recipientAccount['id'],
                'mandate_revoked',
                'Mandat ' . $mandate['number'] . ' révoqué',
                'Le mandat ' . $mandate['number'] . ' associé à votre compte « ' . $recipientAccount['name'] . ' » a été révoqué par la modération.'
            );
        }
        $this->setFlash('success', 'Mandat ' . $mandate['number'] . ' révoqué.');
        $this->redirect('/moderation/mandates');
    }

    // =========================================================
    // TAUX D'INTÉRÊT ÉPARGNE
    // =========================================================

    /**
     * Affiche les taux d'intérêt actuels par type de compte et l'historique (GET).
     */
    public function savingsRate()
    {

        // Filtre optionnel par type pour l'historique
        $filterType   = (request()->query('type') !== null) && request()->query('type') !== '' ? request()->query('type') : null;
        $allRates     = $this->rateModel->getAllCurrentRates();
        $history      = $this->rateModel->getHistory(30, $filterType);
        $eligibleTypes = AccountRepository::getInterestEligibleTypes();

        // Filtre utilisateurs pour l'aperçu : IDs passés en GET (ex: ?user_ids[]=3&user_ids[]=7)
        $filterUserIds = [];
        if (!empty(request()->query('user_ids')) && is_array(request()->query('user_ids'))) {
            foreach (request()->query('user_ids') as $uid) {
                $uid = (int) $uid;
                if ($uid > 0) {
                    $filterUserIds[] = $uid;
                }
            }
            $filterUserIds = array_unique($filterUserIds);
        }

        // Résoudre les account_ids autorisés pour les utilisateurs filtrés
        // (comptes propres, partagés et comptes de mineurs sous tutelle)
        $allowedAccountIds = null; // null = tous les comptes
        $filterUserLabels  = [];
        if (!empty($filterUserIds)) {
            $allowedAccountIds = [];
            foreach ($filterUserIds as $uid) {
                $user = $this->userModel->find($uid);
                if (!$user) {
                    continue;
                }
                $filterUserLabels[$uid] = $user['username'];
                $accessible = $this->accountModel->getAccessibleAccounts($uid);
                foreach (array_merge($accessible['own'], $accessible['shared']) as $acc) {
                    $allowedAccountIds[] = (int) $acc['id'];
                }
            }
            $allowedAccountIds = array_unique($allowedAccountIds);
        }

        // Aperçu indicatif des intérêts en cours (?preview=1) — lecture seule, aucune écriture BDD.
        $previewResults = null;
        if ((request()->query('preview') !== null)) {
            $previewResults = [];
            // Pré-calcul des segments de taux par type (une seule requête par type)
            $typeSegments = [];
            foreach ($eligibleTypes as $t) {
                $typeSegments[$t] = $this->rateModel->getRateSegmentsForYear($t, (int) date('Y'));
            }
            foreach ($eligibleTypes as $accountType) {
                foreach ($this->accountModel->findBy(['type' => $accountType]) as $account) {
                    $accountId = (int) $account['id'];

                    // Appliquer le filtre utilisateurs si actif
                    if ($allowedAccountIds !== null && !in_array($accountId, $allowedAccountIds, true)) {
                        continue;
                    }

                    $accountRate = isset($account['interest_rate']) && $account['interest_rate'] !== null
                        ? (float) $account['interest_rate']
                        : null;
                    if ($accountRate === null || $accountRate === 0.0) {
                        continue;
                    }
                    $accrued = SavingsInterestRepository::calculateAccrued($accountId, $accountRate, $this->transactionModel, $typeSegments[$accountType] ?? []);
                    $owner   = $this->userModel->find((int) $account['user_id']);
                    $previewResults[] = [
                        'account_id'   => $accountId,
                        'account_name' => $account['name'],
                        'account_type' => $accountType,
                        'username'     => $owner ? $owner['username'] : '—',
                        'rate'         => $accountRate,
                        'accrued'      => $accrued,
                        'currency'     => $account['currency'],
                    ];
                }
            }
        }

        return $this->render('moderation/savings_rate', [
            'title'            => 'Modération — Taux d\'intérêt épargne',
            'allRates'         => $allRates,
            'history'          => $history,
            'eligibleTypes'    => $eligibleTypes,
            'filterType'       => $filterType,
            'filterUserIds'    => $filterUserIds,
            'filterUserLabels' => $filterUserLabels,
            'previewResults'   => $previewResults,
        ]);
    }

    /**
     * Met à jour le taux d'intérêt pour un type de compte donné (POST).
     */
    public function setSavingsRate()
    {
        $data    = $this->getPostData(['rate', 'account_type', 'effective_date']);
        $rateRaw = (float) str_replace(',', '.', $data['rate'] ?? '');
        $rate    = round($rateRaw / 100, 6); // formulaire en %, on stocke en décimal

        $accountType = $data['account_type'] ?? '';
        if (!AccountRepository::typeHasInterest($accountType)) {
            $this->setFlash('danger', 'Type de compte invalide ou non éligible aux intérêts.');
            $this->redirect('/moderation/savings-rate');
            return;
        }
        if ($rate < 0 || $rate > 1) {
            $this->setFlash('danger', 'Le taux doit être compris entre 0 et 100 %.');
            $this->redirect('/moderation/savings-rate');
            return;
        }

        // Date d'effet : si fournie, doit être dans l'année courante
        $effectiveAt = null;
        $rawDate     = trim($data['effective_date'] ?? '');
        if ($rawDate !== '') {
            $currentYear = (int) date('Y');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)
                || (int) substr($rawDate, 0, 4) !== $currentYear
            ) {
                $this->setFlash('danger', sprintf(
                    'La date d\'effet doit être dans l\'année en cours (%d).', $currentYear
                ));
                $this->redirect('/moderation/savings-rate');
                return;
            }
            $effectiveAt = $rawDate . ' 00:00:00';
        }

        $userId = $this->getCurrentUserId();
        $this->rateModel->setRate($rate, $accountType, $userId, $effectiveAt);
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_INTEREST_RATE_SET, [
            'account_type' => $accountType,
            'rate'         => $rate,
            'effective_at' => $effectiveAt ?? date('Y-m-d H:i:s'),
        ]);
        $label      = AccountRepository::TYPES[$accountType]['label'] ?? $accountType;
        $dateLabel  = $effectiveAt
            ? ' (effectif le ' . date('d/m/Y', strtotime($effectiveAt)) . ')'
            : '';
        $this->setFlash('success', sprintf(
            'Taux d\'intérêt « %s » enregistré : %s %%%s.',
            $label,
            number_format($rateRaw, 2, ',', ' '),
            $dateLabel
        ));
        $this->redirect('/moderation/savings-rate');
    }

    // =========================================================
    // HELPERS PRIVÉS
    // =========================================================

    /**
     * Notifie le propriétaire d'un compte ET ses éventuels responsables légaux (tuteurs).
     * Garantit que les comptes mineurs transmettent bien l'alerte au responsable légal.
     */
    private function notifyAccountOwner(
        int $userId,
        int $accountId,
        string $type,
        string $title,
        string $body
    ): void {
        $link = '/accounts/' . $accountId;
        $this->notifModel->notify($userId, $type, $title, $body, $link);
        foreach ($this->guardianshipModel->getGuardiansOf($userId) as $g) {
            $this->notifModel->notify((int) $g['guardian_user_id'], $type, $title, $body, $link);
        }
    }

    // =========================================================
    // CRÉATION DE COMPTE POUR UN UTILISATEUR DÉFINI
    // =========================================================

    /**
     * Formulaire de création d'un compte pour un utilisateur défini (GET).
     * Le modérateur peut choisir n'importe quel type, sans les restrictions utilisateur.
     */
    public function createAccountForm()
    {

        $maxRates = [];
        foreach (AccountRepository::getInterestEligibleTypes() as $iType) {
            $maxRates[$iType] = $this->rateModel->getCurrentRate($iType);
        }

        return $this->render('moderation/account_create', [
            'title'        => 'Modération — Créer un compte',
            'accountTypes' => AccountRepository::TYPES,
            'maxRates'     => $maxRates,
            'activeEvent'  => $this->eventScheduleModel->findActiveAt(),
            'csrfToken'    => csrf_token(),
        ]);
    }

    /**
     * Création du compte pour l'utilisateur sélectionné (POST).
     */
    public function createAccountForUser()
    {

        $data = $this->getPostData(['target_user_id', 'name', 'currency', 'account_type', 'overdraft', 'cap', 'interest_rate']);

        $targetUserId = (int) ($data['target_user_id'] ?? 0);
        $targetUser   = $targetUserId > 0 ? $this->userModel->find($targetUserId) : null;

        if (!$targetUser) {
            $this->setFlash('danger', 'Utilisateur introuvable. Veuillez sélectionner un utilisateur valide.');
            $this->redirect('/moderation/accounts/create');
            return;
        }

        $name = trim($data['name'] ?? '');
        if ($name === '' || mb_strlen($name) > AccountRepository::NAME_MAX_LENGTH) {
            $this->setFlash('danger', 'Le nom du compte est obligatoire (100 caractères max.).');
            $this->redirect('/moderation/accounts/create');
            return;
        }

        $allowedCurrencies = AccountRepository::CURRENCIES;
        $currency = in_array($data['currency'] ?? '', $allowedCurrencies, true) ? $data['currency'] : 'EUR';

        $type = $data['account_type'] ?? 'standard';
        if (!array_key_exists($type, AccountRepository::TYPES)) {
            $this->setFlash('danger', 'Type de compte invalide.');
            $this->redirect('/moderation/accounts/create');
            return;
        }

        $eventScheduleId = null;
        if ($type === 'event') {
            $activeEvent = $this->eventScheduleModel->findActiveAt();
            if ($activeEvent === null) {
                $this->setFlash('danger', 'Aucun événement actif. L\'ouverture de comptes événementiels est fermée.');
                $this->redirect('/moderation/accounts/create');
                return;
            }

            if (!FeatureFlagRepository::isEnabled('accounts.event_open')) {
                $this->requireSupervisorValidation('accounts.event_open');
            }
            $eventScheduleId = (int) $activeEvent['id'];
        }

        $overdraft = AccountRepository::typeAllowsOverdraft($type) ? abs((float) ($data['overdraft'] ?: 0)) : 0.0;
        $cap       = AccountRepository::typeHasCap($type) && ($data['cap'] ?? '') !== '' ? abs((float) $data['cap']) : null;

        $interestRate = null;
        if (AccountRepository::typeHasInterest($type) && ($data['interest_rate'] ?? '') !== '') {
            $rawPct       = (float) str_replace(',', '.', $data['interest_rate']);
            $interestRate = round($rawPct / 100, 6);
            $maxRate      = $this->rateModel->getCurrentRate($type);
            if ($maxRate !== null && $interestRate > $maxRate) {
                $interestRate = $maxRate;
            }
        }

        $moderatorId = $this->getCurrentUserId();
        $accountId   = $this->accountModel->createAccount($targetUserId, $name, $currency, $overdraft, $type, $cap, false, $eventScheduleId);

        if ($interestRate !== null) {
            $this->accountModel->update($accountId, ['interest_rate' => $interestRate]);
        }

        AuditLogRepository::log($moderatorId, AuditLogRepository::ACTION_ACCOUNT_CREATE, [
            'name' => $name,
            'type' => $type,
            'for'  => $targetUser['username'],
        ], targetUserId: $targetUserId, targetAccountId: $accountId);

        $this->setFlash('success', sprintf(
            'Compte « %s » (%s) créé pour %s avec succès.',
            $name,
            AccountRepository::TYPES[$type]['label'],
            $targetUser['username']
        ));
        $this->redirect('/moderation');
    }

    // =========================================================
    // CRÉATION DE COMPTES INTERNES (TEST DE MODÉRATION)
    // =========================================================

    /**
     * Formulaire de création d'un compte interne (GET).
     * Les comptes internes appartiennent au modérateur connecté, ne peuvent pas
     * être partagés à des utilisateurs normaux, et autorisent toutes les opérations
     * bancaires sans restriction de profil. Ils sont destinés aux tests.
     */
    public function createInternalAccountForm()
    {

        $maxRates = [];
        foreach (AccountRepository::getInterestEligibleTypes() as $iType) {
            $maxRates[$iType] = $this->rateModel->getCurrentRate($iType);
        }

        return $this->render('moderation/internal_account_create', [
            'title'        => 'Modération — Créer un compte interne',
            'accountTypes' => AccountRepository::TYPES,
            'maxRates'     => $maxRates,
            'activeEvent'  => $this->eventScheduleModel->findActiveAt(),
            'csrfToken'    => csrf_token(),
        ]);
    }

    /**
     * Création du compte interne (POST). Le propriétaire est le modérateur connecté.
     */
    public function createInternalAccount()
    {

        $data = $this->getPostData(['name', 'currency', 'account_type', 'overdraft', 'cap', 'interest_rate']);

        $name = trim($data['name'] ?? '');
        if ($name === '' || mb_strlen($name) > AccountRepository::NAME_MAX_LENGTH) {
            $this->setFlash('danger', 'Le nom du compte est obligatoire (100 caractères max.).');
            $this->redirect('/moderation/internal-accounts/create');
            return;
        }

        $allowedCurrencies = AccountRepository::CURRENCIES;
        $currency = in_array($data['currency'] ?? '', $allowedCurrencies, true) ? $data['currency'] : 'EUR';

        $type = $data['account_type'] ?? 'standard';
        if (!array_key_exists($type, AccountRepository::TYPES)) {
            $this->setFlash('danger', 'Type de compte invalide.');
            $this->redirect('/moderation/internal-accounts/create');
            return;
        }

        $eventScheduleId = null;
        if ($type === 'event') {
            $activeEvent = $this->eventScheduleModel->findActiveAt();
            if ($activeEvent === null) {
                $this->setFlash('danger', 'Aucun événement actif. L\'ouverture de comptes événementiels est fermée.');
                $this->redirect('/moderation/internal-accounts/create');
                return;
            }

            if (!FeatureFlagRepository::isEnabled('accounts.event_open')) {
                $this->requireSupervisorValidation('accounts.event_open');
            }
            $eventScheduleId = (int) $activeEvent['id'];
        }

        $overdraft = AccountRepository::typeAllowsOverdraft($type) ? abs((float) ($data['overdraft'] ?: 0)) : 0.0;
        $cap       = AccountRepository::typeHasCap($type) && ($data['cap'] ?? '') !== '' ? abs((float) $data['cap']) : null;

        $interestRate = null;
        if (AccountRepository::typeHasInterest($type) && ($data['interest_rate'] ?? '') !== '') {
            $rawPct       = (float) str_replace(',', '.', $data['interest_rate']);
            $interestRate = round($rawPct / 100, 5);
            // Comptes internes : aucun plafonnement au taux de modération
        }

        $moderatorId = $this->getCurrentUserId();
        $accountId   = $this->accountModel->createAccount(
            $moderatorId,
            $name,
            $currency,
            $overdraft,
            $type,
            $cap,
            true, // internal = true
            $eventScheduleId
        );

        if ($interestRate !== null) {
            $this->accountModel->update($accountId, ['interest_rate' => $interestRate]);
        }

        AuditLogRepository::log($moderatorId, AuditLogRepository::ACTION_ACCOUNT_CREATE, [
            'name'     => $name,
            'type'     => $type,
            'internal' => true,
        ], targetUserId: $moderatorId, targetAccountId: $accountId);

        $this->setFlash('success', sprintf(
            'Compte interne « %s » (%s) créé avec succès.',
            $name,
            AccountRepository::TYPES[$type]['label']
        ));
        $this->redirect('/moderation');
    }

    // ── VIREMENTS RÉCURRENTS ─────────────────────────────────────────────────

    /**
     * Liste tous les virements récurrents (modération).
     */
    public function recurringTransfers()
    {

        $accountsMap = array_column($this->accountModel->findAll('id', 'ASC'), null, 'id');
        $usersMap    = array_column($this->userModel->findAll('username', 'ASC'), null, 'id');

        $rawList  = $this->recurringTransferModel->findAll('created_at', 'DESC');
        $enriched = [];
        foreach ($rawList as $rt) {
            $uid     = (int) ($rt['user_id'] ?? 0);
            $fromAcc = $accountsMap[$rt['from_account_id']] ?? null;
            $toAcc   = $accountsMap[$rt['to_account_id']]   ?? null;
            $user    = $usersMap[$uid] ?? null;
            $enriched[] = [
                'id'                => (int)   $rt['id'],
                'user_name'         => $user    ? ($user['username']    ?? 'Utilisateur #' . $uid)              : 'Utilisateur #' . $uid,
                'from_account'      => $fromAcc ? ($fromAcc['name']     ?? 'Compte #' . $rt['from_account_id']) : 'Compte #' . $rt['from_account_id'],
                'to_account'        => $toAcc   ? ($toAcc['name']       ?? 'Compte #' . $rt['to_account_id'])   : 'Compte #' . $rt['to_account_id'],
                'amount'            => (float)  $rt['amount'],
                'motif'             => $rt['motif']             ?? '',
                'status'            => $rt['status']            ?? RecurringTransferRepository::STATUS_ACTIVE,
                'interval_days'     => (int)    ($rt['interval_days']     ?? 0),
                'schedule_label'    => RecurringTransferRepository::scheduleLabel($rt),
                'end_conditions'    => RecurringTransferRepository::endConditionLabels($rt, $fromAcc['currency'] ?? '€'),
                'status_label'      => RecurringTransferRepository::statusLabel($rt),
                'next_execution_at' => $rt['next_execution_at']  ?? null,
                'last_executed_at'  => $rt['last_executed_at']   ?? null,
                'created_at'        => $rt['created_at']         ?? null,
            ];
        }

        $rtJson    = json_encode(
            $enriched,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
        $rtAuthors = [];
        foreach ($enriched as $rt) {
            if (!empty($rt['user_name']) && !in_array($rt['user_name'], $rtAuthors, true)) {
                $rtAuthors[] = $rt['user_name'];
            }
        }
        sort($rtAuthors);

        return $this->render('moderation/recurring_transfers', [
            'title'      => 'Modération — Virements récurrents',
            'rtJson'     => $rtJson,
            'rtAuthors'  => $rtAuthors,
            'totalCount' => count($enriched),
            'csrfToken'  => csrf_token(),
        ]);
    }

    /**
     * Reprogrammer la prochaine exécution d'un virement récurrent (POST).
     */
    public function rescheduleRecurringTransfer(string $id)
    {

        $rtId = (int) $id;
        $rt   = $this->recurringTransferModel->find($rtId);

        if (!$rt || $rt['status'] !== RecurringTransferRepository::STATUS_ACTIVE) {
            $this->setFlash('danger', 'Virement récurrent introuvable ou non actif.');
            $this->redirect('/moderation/recurring-transfers');
            return;
        }

        $fromAccount = $this->accountModel->find((int) $rt['from_account_id']);
        if ($fromAccount && ($reason = AccountRepository::operationBlockedReason($fromAccount)) !== null) {
            $this->setFlash('danger', 'Compte émetteur: ' . $reason);
            $this->redirect('/moderation/recurring-transfers');
            return;
        }
        $toAccount = $this->accountModel->find((int) $rt['to_account_id']);
        if ($toAccount && ($reason = AccountRepository::operationBlockedReason($toAccount)) !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $reason);
            $this->redirect('/moderation/recurring-transfers');
            return;
        }

        $data    = $this->getPostData(['next_execution_at']);
        $rawDate = trim($data['next_execution_at'] ?? '');
        $dt      = parse_datetime_input($rawDate);
        if (!$dt) {
            $this->setFlash('danger', 'Date invalide (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/recurring-transfers');
            return;
        }

        $nextExecutionAt = $dt->format('Y-m-d H:i:s');
        $this->recurringTransferModel->updateNextExecution($rtId, $nextExecutionAt);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_RECURRING_TRANSFER_RESCHEDULE,
            ['id' => $rtId, 'new_date' => $nextExecutionAt],
            targetAccountId: (int) $rt['from_account_id']
        );
        $this->setFlash('success', sprintf(
            'Virement récurrent #%d reprogrammé au %s.',
            $rtId,
            $dt->format('d/m/Y à H\\hi')
        ));
        $this->redirect('/moderation/recurring-transfers');
    }

    /**
     * Calcule et crée une entrée d'intérêts en attente pour un compte interne d'épargne.
     * Réservé aux modérateurs — permet de tester le versement d'intérêts à tout moment
     * sans attendre le cron du 1er janvier.
     */
    public function computeInternalInterests(string $id)
    {

        $accountId = (int) $id;
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/moderation');
            return;
        }

        if (!AccountRepository::isInternal($account)) {
            $this->setFlash('danger', 'Cette action est réservée aux comptes internes.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!AccountRepository::typeHasInterest($account['type'] ?? '')) {
            $this->setFlash('danger', 'Ce type de compte ne supporte pas les intérêts.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $accountRate = isset($account['interest_rate']) && $account['interest_rate'] !== null
            ? (float) $account['interest_rate']
            : null;

        if ($accountRate === null) {
            $this->setFlash('danger', 'Aucun taux d\'intérêt défini sur ce compte.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $year = (int) date('Y');

        // Supprime l'éventuelle entrée pending existante (permet de recalculer)
        $this->interestModel->deletePendingForAccount($accountId, $year);

        $txModel = new TransactionRepository();

        // Simulation en cours d'année : on utilise calculateAccrued (borné à aujourd'hui)
        // plutôt que calculateProrata (qui calcule jusqu'au 31 décembre).
        // Comptes internes : segments vides → pas de plafonnement au taux de modération.
        $calculatedAmount = SavingsInterestRepository::calculateAccrued($accountId, $accountRate, $txModel, []);

        $balanceBefore = $this->accountModel->getBalance($accountId);
        $maxAmount     = SavingsInterestRepository::computeMaxAmount($balanceBefore, $accountRate, null);
        $calculatedAmount = min($calculatedAmount, $maxAmount);

        if ($calculatedAmount === 0.0) {
            $this->setFlash('danger', 'Le montant calculé est nul (solde insuffisant ou aucune activité).');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $interestId = $this->interestModel->create([
            'account_id'        => $accountId,
            'account_type'      => $account['type'],
            'year'              => $year,
            'rate'              => $accountRate,
            'calculated_amount' => $calculatedAmount,
            'max_amount'        => $maxAmount,
            'status'            => SavingsInterestRepository::STATUS_PENDING,
        ]);

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_INTEREST_RUN,
            ['account_id' => $accountId, 'year' => $year, 'amount' => $calculatedAmount],
            targetAccountId: $accountId
        );

        $this->redirect('/interests/' . $interestId . '/confirm');
    }

    // ── Feature flags ────────────────────────────────────────────────────────

    /**
     * Page d'administration des feature flags.
     */
    public function features()
    {

        $grouped = \App\Repositories\FeatureFlagRepository::getAllGrouped();

        return $this->render('moderation/features', [
            'title'   => 'Modération — Fonctionnalités',
            'grouped' => $grouped,
        ]);
    }

    /**
     * Bascule on/off un feature flag (POST).
     */
    public function toggleFeature(string $key)
    {

        $flag = \App\Repositories\FeatureFlagRepository::get($key);
        if (!$flag) {
            $this->setFlash('danger', 'Fonctionnalité inconnue.');
            $this->redirect('/moderation/features');
            return;
        }

        $newState = !((int) $flag['enabled'] === 1);
        $modId    = $this->getCurrentUserId();
        $ok       = \App\Repositories\FeatureFlagRepository::setEnabled($key, $newState, $modId);

        if ($ok) {
            AuditLogRepository::log(
                $modId,
                AuditLogRepository::ACTION_FEATURE_FLAG_TOGGLE,
                ['key' => $key, 'enabled' => $newState]
            );
            $this->setFlash(
                'success',
                sprintf(
                    'Fonctionnalité « %s » %s.',
                    $flag['label'] ?: $key,
                    $newState ? 'activée' : 'désactivée'
                )
            );
        } else {
            $this->setFlash('warning', 'Aucune modification effectuée.');
        }

        $this->redirect('/moderation/features');
    }

    /**
     * Liste et formulaire de planification des événements.
     */
    public function events()
    {

        $selectedId = (request()->query('edit') !== null) ? (int) request()->query('edit') : null;
        $editEvent = $selectedId ? $this->eventScheduleModel->find($selectedId) : null;

        $events = $this->eventScheduleModel->findUpcoming(100);
        $active = $this->eventScheduleModel->findActiveAt();

        return $this->render('moderation/events', [
            'title'    => 'Modération — Événements',
            'events'   => $events,
            'active'   => $active,
            'editEvent' => $editEvent,
        ]);
    }

    /**
     * Crée un événement planifié (POST).
     */
    public function createEvent()
    {

        $data = $this->getPostData(['title', 'start_at', 'end_at']);

        $title = trim($data['title'] ?? '');
        if ($title === '') {
            $this->setFlash('danger', 'Le titre de l\'événement est obligatoire.');
            $this->redirect('/moderation/events');
            return;
        }

        $start = parse_datetime_input($data['start_at'] ?? '');
        $end   = parse_datetime_input($data['end_at'] ?? '');
        if (!$start || !$end) {
            $this->setFlash('danger', 'Les dates début/fin sont invalides (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/events');
            return;
        }
        if ($end <= $start) {
            $this->setFlash('danger', 'La date de fin doit être postérieure à la date de début.');
            $this->redirect('/moderation/events');
            return;
        }

        $startAt = $start->format('Y-m-d H:i:s');
        $endAt   = $end->format('Y-m-d H:i:s');

        if ($this->eventScheduleModel->hasOverlap($startAt, $endAt)) {
            $this->setFlash('danger', 'Un événement existe déjà sur cette plage. Merci de choisir une période non chevauchante.');
            $this->redirect('/moderation/events');
            return;
        }

        $eventId = $this->eventScheduleModel->createEvent($title, $startAt, $endAt, (int) $this->getCurrentUserId());

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_EVENT_SCHEDULE_CREATE,
            ['event_id' => $eventId, 'title' => $title, 'start_at' => $startAt, 'end_at' => $endAt]
        );

        $this->setFlash('success', 'Événement planifié : « ' . e($title) . ' » du '
            . $start->format('d/m/Y H:i') . ' au ' . $end->format('d/m/Y H:i') . '.');
        $this->redirect('/moderation/events');
    }

    /**
     * Met à jour un événement planifié (POST).
     */
    public function updateEvent(string $id)
    {

        $eventId = (int) $id;
        $event = $this->eventScheduleModel->find($eventId);
        if (!$event) {
            $this->setFlash('danger', 'Événement introuvable.');
            $this->redirect('/moderation/events');
            return;
        }

        $data = $this->getPostData(['title', 'start_at', 'end_at']);
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $this->setFlash('danger', 'Le titre de l\'événement est obligatoire.');
            $this->redirect('/moderation/events?edit=' . $eventId);
            return;
        }

        $start = parse_datetime_input((string) ($data['start_at'] ?? ''));
        $end   = parse_datetime_input((string) ($data['end_at'] ?? ''));
        if (!$start || !$end) {
            $this->setFlash('danger', 'Les dates début/fin sont invalides (format attendu : jj/mm/aaaa hh:mm).');
            $this->redirect('/moderation/events?edit=' . $eventId);
            return;
        }
        if ($end <= $start) {
            $this->setFlash('danger', 'La date de fin doit être postérieure à la date de début.');
            $this->redirect('/moderation/events?edit=' . $eventId);
            return;
        }

        $startAt = $start->format('Y-m-d H:i:s');
        $endAt = $end->format('Y-m-d H:i:s');

        if ($this->eventScheduleModel->hasOverlap($startAt, $endAt, $eventId)) {
            $this->setFlash('danger', 'Un autre événement chevauche déjà cette plage. Merci de choisir une période non contradictoire.');
            $this->redirect('/moderation/events?edit=' . $eventId);
            return;
        }

        $updated = $this->eventScheduleModel->updateEvent($eventId, $title, $startAt, $endAt);
        if (!$updated) {
            $this->setFlash('danger', 'La modification de l\'événement a échoué.');
            $this->redirect('/moderation/events');
            return;
        }

        AuditLogRepository::log(
            $this->getCurrentUserId(),
            AuditLogRepository::ACTION_EVENT_SCHEDULE_CREATE,
            ['event_id' => $eventId, 'title' => $title, 'start_at' => $startAt, 'end_at' => $endAt, 'updated' => true]
        );

        $this->setFlash('success', 'Événement mis à jour : « ' . e($title) . ' ».');
        $this->redirect('/moderation/events');
    }
}

