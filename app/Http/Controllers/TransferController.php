<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\BeneficiaryRepository;
use App\Repositories\FriendshipRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\OverdraftAuthorizationRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\RecurringTransferRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\TransferRepository;
use App\Repositories\UserRepository;
use App\Services\CurrencyConverter;
use Illuminate\Support\Facades\DB;

class TransferController extends Controller
{
    private AccountRepository $accountModel;
    private TransactionRepository $transactionModel;
    private TransferRepository $transferModel;
    private RecurringTransferRepository $recurringTransferModel;
    private UserRepository $userModel;
    private NotificationRepository $notifModel;
    private GuardianshipRepository $guardianshipModel;

    public function __construct()
    {
        $this->accountModel           = new AccountRepository();
        $this->transactionModel       = new TransactionRepository();
        $this->transferModel          = new TransferRepository();
        $this->recurringTransferModel = new RecurringTransferRepository();
        $this->userModel              = new UserRepository();
        $this->notifModel             = new NotificationRepository();
        $this->guardianshipModel      = new GuardianshipRepository();
    }

    public function createForm()
    {
        $this->requireFeature('transfers.create');
        $userId = $this->getCurrentUserId();

        // Onglet Personnel : comptes propres + partagés (identique à un utilisateur normal)
        $accounts = $this->accountModel->getAccessibleAccounts($userId);
        foreach ($accounts['own'] as &$acc) {
            $acc['balance'] = $this->accountModel->getBalance((int) $acc['id']);
        }
        unset($acc);
        foreach ($accounts['shared'] as &$acc) {
            $acc['balance'] = $this->accountModel->getBalance((int) $acc['id']);
        }
        unset($acc);
        $ownAccounts    = $accounts['own'];
        $sharedAccounts = $accounts['shared'];

        // Onglet Modération : tous les comptes enrichis (modérateur uniquement)
        $allAccountsJson = null;
        $allUsers        = [];
        if ($this->isModerator()) {
            $allUsers    = $this->userModel->findAll('username', 'ASC');
            $usersMap    = array_column($allUsers, null, 'id');
            $enriched    = [];
            foreach ($this->accountModel->findAll('id', 'ASC') as $acc) {
                $uid  = (int) $acc['user_id'];
                $user = $usersMap[$uid] ?? null;
                $enriched[] = [
                    'id'           => (int) $acc['id'],
                    'name'         => $acc['name'],
                    'type'         => $acc['type'] ?? 'standard',
                    'currency'     => $acc['currency'],
                    'overdraft'    => (float) ($acc['overdraft'] ?? 0),
                    'balance'      => $this->accountModel->getBalance((int) $acc['id']),
                    'frozen'       => !empty($acc['frozen']),
                    'no_overdraft' => !AccountRepository::typeAllowsOverdraft($acc['type'] ?? 'standard'),
                    'internal'     => !empty($acc['internal']),
                    'user_id'      => $uid,
                    'user_name'    => $user ? ($user['username'] ?? 'Utilisateur #' . $uid) : 'Utilisateur #' . $uid,
                ];
            }
            $allAccountsJson = json_encode($enriched, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        }

        // Pré-sélection du compte émetteur si passé en GET
        $preselect = (request()->query('from') !== null) ? (int) request()->query('from') : null;
        // Onglet actif par défaut si passé en GET (?tab=moderation)
        $activeTab = ((request()->query('tab') !== null) && request()->query('tab') === 'moderation') ? 'moderation' : 'personal';

        return $this->render('transfers/create', [
            'title'          => 'Virement entre comptes',
            'ownAccounts'    => $ownAccounts,
            'sharedAccounts' => $sharedAccounts,
            'preselect'      => $preselect,
            'beneficiaries'  => array_values(array_filter(
                (new BeneficiaryRepository())->listForUser((int) $userId),
                fn (array $b) => $b['receiving_account'] !== null
            )),
            'preselectBeneficiary' => (int) (request()->query('beneficiary') ?? 0),
            // Pré-remplissage (ex. bouton « Programmer » d'un objectif d'épargne)
            'prefill' => [
                'to'        => (int) (request()->query('to') ?? 0),
                'amount'    => is_numeric(request()->query('amount')) && (float) request()->query('amount') > 0 ? round((float) request()->query('amount'), 2) : null,
                'motif'     => mb_substr(trim((string) (request()->query('motif') ?? '')), 0, 120),
                'recurring' => max(0, min(365, (int) (request()->query('recurring') ?? 0))),
            ],
            'isModerator'    => $this->isModerator(),
            'allAccountsJson'=> $allAccountsJson,
            'allUsers'       => $allUsers,
            'accountTypes'   => AccountRepository::TYPES,
            'activeTab'      => $activeTab,
        ]);
    }

    public function create()
    {
        $this->requireFeature('transfers.create');

        $userId = $this->getCurrentUserId();
        $data   = $this->getPostData(['from_account_id', 'to_account_id', 'amount', 'motif', 'mode', 'scheduled_at', 'interval_days', 'first_execution_at',
            'recurrence_mode', 'execution_day', 'max_occurrences', 'end_date', 'target_balance', 'min_source_balance']);

        $fromId      = (int) $data['from_account_id'];
        $toId        = (int) $data['to_account_id'];
        // Récurrent dès qu'un intervalle ou une première échéance est saisi
        // (un intervalle de 0 est alors refusé au lieu d'être ignoré).
        $isRecurring = trim((string) ($data['interval_days'] ?? '')) !== ''
            || trim((string) ($data['first_execution_at'] ?? '')) !== '';
        $modMode = $this->isModerator() && ($data['mode'] ?? '') === 'moderation';

        // Destinataire choisi dans le carnet de bénéficiaires (« b:<id de l'ami> ») :
        // résolu côté serveur vers le compte de réception principal de l'ami.
        $viaBeneficiary = false;
        if (!$modMode && str_starts_with((string) $data['to_account_id'], 'b:')) {
            $benefUserId = (int) substr((string) $data['to_account_id'], 2);
            $benefRepo   = new BeneficiaryRepository();
            $receiving   = ($benefRepo->findForUser((int) $userId, $benefUserId)
                && (new FriendshipRepository())->areFriends((int) $userId, $benefUserId))
                ? $benefRepo->receivingAccountFor($benefUserId)
                : null;
            if (!$receiving) {
                $this->setFlash('danger', 'Bénéficiaire invalide ou sans compte de réception actif.');
                $this->redirect('/transfers/create');
            }
            $toId           = (int) $receiving['id'];
            $viaBeneficiary = true;
        }

        // Comptes identiques
        if ($fromId === $toId) {
            $this->setFlash('danger', 'Le compte émetteur et le compte destinataire doivent être différents.');
            $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
            return;
        }

        // Montant strictement positif
        $amount = parse_amount($data['amount']) ?? 0.0;
        if ($amount <= 0) {
            $this->setFlash('danger', 'Le montant doit être strictement positif.');
            $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
            return;
        }

        // Vérifier l'accès au compte émetteur (bypass uniquement en mode modération)
        if (!$modMode && !$this->accountModel->hasAccess($fromId, $userId)) {
            $this->setFlash('danger', 'Accès refusé au compte émetteur.');
            $this->redirect('/transfers/create');
            return;
        }

        // Vérifier que le compte destinataire existe et est accessible
        $toAccount = $this->accountModel->find($toId);
        if (!$toAccount || (!$modMode && !$viaBeneficiary && !$this->accountModel->hasAccess($toId, $userId))) {
            $this->setFlash('danger', 'Compte destinataire introuvable ou accès refusé.');
            $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
            return;
        }

        $fromAccount = $this->accountModel->find($fromId);
        if (!$fromAccount) {
            $this->setFlash('danger', 'Compte émetteur introuvable.');
            $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
            return;
        }

        if (!$this->ensureTransferAllowedByEventRules($fromAccount, $toAccount, $modMode)) {
            return;
        }

        $fromBlockedReason = AccountRepository::operationBlockedReason($fromAccount);
        if ($fromBlockedReason !== null) {
            $this->setFlash('danger', 'Compte émetteur: ' . $fromBlockedReason);
            $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
            return;
        }
        $toBlockedReason = AccountRepository::operationBlockedReason($toAccount);
        if ($toBlockedReason !== null) {
            $this->setFlash('danger', 'Compte destinataire: ' . $toBlockedReason);
            $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
            return;
        }

        // Bloquer les virements mixtes entre un compte interne et un compte normal (hors mode modération)
        if (!$modMode) {
            $fromInternal = AccountRepository::isInternal($fromAccount);
            $toInternal   = AccountRepository::isInternal($toAccount);
            if ($fromInternal !== $toInternal) {
                $this->setFlash('danger', 'Virement impossible : les comptes internes de modération ne peuvent pas échanger directement avec des comptes normaux.');
                $this->redirect('/transfers/create?tab=personal');
                return;
            }
        }

        // Bloquer le virement si le compte émetteur est gelé
        if ($this->accountModel->isFrozen($fromId)) {
            $this->setFlash('danger', sprintf(
                'Virement impossible : le compte émetteur « %s » est gelé. Les virements sortants sont bloqués.',
                $fromAccount['name'] ?? ''
            ));
            $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
            return;
        }
        // Bloquer le virement sortant si le compte émetteur est désactivé (sauf modération)
        if ($this->accountModel->isDisabled($fromId) && !$modMode) {
            $this->setFlash('danger', sprintf(
                'Virement impossible : le compte « %s » est en cours de résiliation. Les virements sortants sont bloqués.',
                $fromAccount['name'] ?? ''
            ));
            $this->redirect('/transfers/create?tab=personal');
            return;
        }        $balance     = $this->accountModel->getBalance($fromId);
        $overdraft   = (float) ($fromAccount['overdraft'] ?? 0);
        $accountType = $fromAccount['type'] ?? 'standard';

        // Intégrer l'autorisation de dépassement émise par la modération (hors mode modérateur)
        $authExtraLimit = 0.0;
        if (!$modMode) {
            $authModel      = new OverdraftAuthorizationRepository();
            $authExtraLimit = $authModel->getExtraLimitForAccount($fromId);
            $overdraft     += $authExtraLimit;
        }
        $hasAuth = $authExtraLimit > 0.0;

        // Vérifier si le solde sera insuffisant
        $newBalance = $balance - $amount;
        if ($newBalance < -$overdraft) {
            if (!AccountRepository::typeAllowsOverdraft($accountType) && !$hasAuth) {
                $this->setFlash('danger', sprintf(
                    'Virement impossible : le compte émetteur (%s) ne permet pas le solde négatif. Solde disponible : %s %s.',
                    $fromAccount['name'],
                    number_format($balance, 2, ',', ' '),
                    $fromAccount['currency']
                ));
            } else {
                $this->setFlash('danger', sprintf(
                    'Fonds insuffisants : le virement dépasserait le découvert autorisé. Solde disponible : %s %s (découvert autorisé : %s %s).',
                    number_format($balance, 2, ',', ' '),
                    $fromAccount['currency'],
                    number_format($overdraft, 2, ',', ' '),
                    $fromAccount['currency']
                ));
            }
            $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
            return;
        }

        $motif = trim($data['motif'] ?: '');
        if (mb_strlen($motif) > 255) {
            $this->setFlash('danger', 'Le motif ne doit pas dépasser 255 caractères.');
            $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
            return;
        }

        // ── Virement récurrent ────────────────────────────────────────────────
        if ($isRecurring) {
            $this->requireFeature('transfers.recurring');
            $back      = '/transfers/create' . ($modMode ? '?tab=moderation' : '');
            $isMonthly = ($data['recurrence_mode'] ?? '') === 'monthly';
            $intervalDays = null;
            $executionDay = null;
            if ($isMonthly) {
                $executionDay = (int) $data['execution_day'];
                if ($executionDay < 1 || $executionDay > 31) {
                    $this->setFlash('danger', 'Le jour d\'exécution mensuel doit être compris entre 1 et 31.');
                    $this->redirect($back);
                    return;
                }
            } else {
                $intervalDays = (int) $data['interval_days'];
                if ($intervalDays < 1) {
                    $this->setFlash('danger', "L'intervalle entre chaque virement doit être d'au moins 1 jour.");
                    $this->redirect($back);
                    return;
                }
            }

            // Conditions de révocation automatique (facultatives, combinables)
            $endOptions = [];
            if (($data['max_occurrences'] ?? '') !== '') {
                if (!ctype_digit($data['max_occurrences']) || (int) $data['max_occurrences'] < 1) {
                    $this->setFlash('danger', 'Le nombre d\'occurrences doit être un entier positif.');
                    $this->redirect($back);
                    return;
                }
                $endOptions['max_occurrences'] = (int) $data['max_occurrences'];
            }
            if (($data['end_date'] ?? '') !== '') {
                $endDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['end_date']);
                if (!$endDate || $endDate->format('Y-m-d') !== $data['end_date']) {
                    $this->setFlash('danger', 'La date de fin est invalide.');
                    $this->redirect($back);
                    return;
                }
                $endOptions['end_at'] = $data['end_date'];
            }
            foreach (['target_balance' => 'Le solde cible du destinataire', 'min_source_balance' => 'Le solde plancher de l\'émetteur'] as $key => $label) {
                if (($data[$key] ?? '') === '') {
                    continue;
                }
                $val = parse_amount($data[$key]);
                if ($val === null) {
                    $this->setFlash('danger', $label . ' est invalide.');
                    $this->redirect($back);
                    return;
                }
                $endOptions[$key] = round($val, 2);
            }
            $rawFirst = trim($data['first_execution_at'] ?? '');
            $dtFirst  = parse_datetime_input($rawFirst);
            if (!$dtFirst) {
                $this->setFlash('danger', 'La date du premier virement est invalide (format attendu : jj/mm/aaaa hh:mm).');
                $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
                return;
            }
            if (!$this->isModerator() && $dtFirst->getTimestamp() <= time()) {
                $this->setFlash('danger', 'La date du premier virement doit être dans le futur.');
                $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
                return;
            }
            // Jour fixe : la première occurrence est le jour choisi, à partir de la date saisie.
            if ($executionDay !== null) {
                $dtFirst = RecurringTransferRepository::firstMonthlyDate(\DateTimeImmutable::createFromInterface($dtFirst), $executionDay);
            }
            if (isset($endOptions['end_at']) && $dtFirst->format('Y-m-d') > $endOptions['end_at']) {
                $this->setFlash('danger', 'La date de fin est antérieure au premier virement.');
                $this->redirect($back);
                return;
            }
            $firstExecutionAt = $dtFirst->format('Y-m-d H:i:s');

            $recRow = ['interval_days' => $intervalDays, 'execution_day' => $executionDay] + $endOptions;
            $scheduleLabel = RecurringTransferRepository::scheduleLabel($recRow);
            $endLabels     = RecurringTransferRepository::endConditionLabels($recRow, (string) $fromAccount['currency']);

            $this->recurringTransferModel->createRecurringTransfer(
                $fromId,
                $toId,
                $userId,
                $amount,
                $motif,
                $intervalDays,
                $firstExecutionAt,
                ['execution_day' => $executionDay] + $endOptions
            );

            AuditLogRepository::log($userId, AuditLogRepository::ACTION_TRANSFER_RECURRING_CREATE, [
                'amount'        => $amount,
                'interval_days' => $intervalDays,
                'execution_day' => $executionDay,
                'end'           => $endOptions ?: null,
                'from_account'  => $fromAccount['name'],
                'to_account'    => $toAccount['name'],
            ], targetAccountId: $fromId);

            $this->notifModel->notify(
                $userId,
                'recurring_transfer_created',
                'Virement récurrent créé',
                sprintf(
                    'Virement de %s %s de « %s » vers « %s » %s, premier le %s%s.',
                    number_format($amount, 2, ',', ' '),
                    $fromAccount['currency'],
                    $fromAccount['name'],
                    $toAccount['name'],
                    $scheduleLabel,
                    $dtFirst->format('d/m/Y à H\hi'),
                    $endLabels ? ' ; fin : ' . implode(', ', $endLabels) : ''
                ),
                '/transfers/recurring'
            );

            $this->setFlash('success', sprintf(
                'Virement récurrent créé (%s %s de « %s » vers « %s » %s, premier le %s%s).',
                number_format($amount, 2, ',', ' '),
                $fromAccount['currency'],
                $fromAccount['name'],
                $toAccount['name'],
                $scheduleLabel,
                $dtFirst->format('d/m/Y à H\hi'),
                $endLabels ? ' ; fin : ' . implode(', ', $endLabels) : ''
            ));
            $this->redirect('/accounts/' . $fromId);
            return;
        }
        // ─────────────────────────────────────────────────────────────────────

        // Date future : virement planifié. Date passée : exécution immédiate
        // avec cette date comme date d'effet (affichée dans l'historique).
        $scheduledAt = null;
        $effectiveAt = null;
        if (!empty($data['scheduled_at'])) {
            $dt = parse_datetime_input($data['scheduled_at']);
            if (!$dt) {
                $this->setFlash('danger', 'La date du virement est invalide (format attendu : jj/mm/aaaa hh:mm).');
                $this->redirect('/transfers/create' . ($modMode ? '?tab=moderation' : ''));
                return;
            }
            if ($dt->getTimestamp() > time()) {
                $scheduledAt = $dt->format('Y-m-d H:i:s');
            } else {
                $effectiveAt = $dt->format('Y-m-d H:i:s');
            }
        }
        $label = 'Virement' . ($motif !== '' ? ' — ' . $motif : '');

        // ── Conversion de devise (si nécessaire) ─────────────────────────────
        $fromCurrency    = (string) ($fromAccount['currency'] ?? 'EUR');
        $toCurrency      = (string) ($toAccount['currency']   ?? 'EUR');
        $exchangeRate    = null;
        $convertedAmount = $amount;
        $debitLabel      = $label;
        $creditLabel     = $label;

        if ($fromCurrency !== $toCurrency) {
            try {
                $converter = new CurrencyConverter();
                $result    = $converter->convert($amount, $fromCurrency, $toCurrency);
                $exchangeRate    = $result['rate'];
                $convertedAmount = $result['amount'];
            } catch (\Throwable $e) {
                $this->setFlash('danger', sprintf(
                    'Virement impossible : conversion %s → %s indisponible (%s). Réessayez plus tard.',
                    $fromCurrency,
                    $toCurrency,
                    $e->getMessage()
                ));
                $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
                return;
            }

            $convDetail = sprintf(
                ' (conversion %s %s → %s %s, taux 1 %s = %s %s)',
                number_format($amount, 2, ',', ' '),
                $fromCurrency,
                number_format($convertedAmount, 2, ',', ' '),
                $toCurrency,
                $fromCurrency,
                rtrim(rtrim(number_format($exchangeRate, 6, ',', ' '), '0'), ','),
                $toCurrency
            );
            $debitLabel  = $label . $convDetail;
            $creditLabel = $label . $convDetail;
        }
        // ─────────────────────────────────────────────────────────────────────

        // Vérifier le plafond d'épargne du compte destinataire (non applicable aux comptes internes)
        $toCap = (float) ($toAccount['cap'] ?? 0);
        if (AccountRepository::typeHasCap($toAccount['type'] ?? '') && $toCap > 0 && !AccountRepository::isInternal($toAccount)) {
            $toBalance = $this->accountModel->getFutureBalance($toId);
            if ($toBalance + $convertedAmount > $toCap) {
                $this->setFlash('danger', sprintf(
                    'Virement impossible : le compte destinataire « %s » est un compte épargne plafonné à %s %s. Solde actuel : %s %s.',
                    $toAccount['name'],
                    number_format($toCap, 2, ',', ' '),
                    $toAccount['currency'],
                    number_format($toBalance, 2, ',', ' '),
                    $toAccount['currency']
                ));
                $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
                return;
            }
        }

        $debitTxId = $this->transactionModel->addTransaction(
            $fromId,
            'expense',
            $amount,
            'Virement',
            $debitLabel,
            $userId,
            $scheduledAt
        );

        // Crédit sur le compte destinataire (montant converti si devises différentes)
        $creditTxId = $this->transactionModel->addTransaction(
            $toId,
            'income',
            $convertedAmount,
            'Virement',
            $creditLabel,
            $userId,
            $scheduledAt
        );

        // Enregistrement du virement en base
        $transferId = $this->transferModel->createTransfer(
            $fromId,
            $toId,
            $userId,
            $amount,
            $motif,
            $scheduledAt,
            $debitTxId,
            $creditTxId,
            $fromCurrency,
            $toCurrency,
            $exchangeRate,
            $convertedAmount
        );

        if ($effectiveAt !== null) {
            DB::table('transactions')->whereIn('id', [$debitTxId, $creditTxId])
                ->update(['created_at' => $effectiveAt]);
            DB::table('transfers')->where('id', $transferId)
                ->update(['created_at' => $effectiveAt, 'executed_at' => $effectiveAt]);
        }

        // Vérification du franchissement du seuil d'alerte (virement immédiat uniquement)
        if ($scheduledAt === null && AccountRepository::crossedAlertThreshold($fromAccount, $balance, $balance - $amount)) {
            $this->notifModel->sendBalanceAlert(
                (int) $fromAccount['user_id'],
                $fromAccount,
                $balance - $amount,
                $this->guardianshipModel
            );
        }

        if ($scheduledAt !== null) {
            $convInfo = $exchangeRate !== null
                ? sprintf(
                    ' (sera converti en %s %s au taux du jour)',
                    number_format($convertedAmount, 2, ',', ' '),
                    $toCurrency
                )
                : '';
            $this->setFlash('success', sprintf(
                'Virement de %s %s planifié pour le %s de « %s » vers « %s »%s.',
                number_format($amount, 2, ',', ' '),
                $fromAccount['currency'],
                date('d/m/Y à H\hi', strtotime($scheduledAt)),
                $fromAccount['name'],
                $toAccount['name'],
                $convInfo
            ));
            // Alerte modérateurs : virement planifié
            $this->notifModel->notifyModerators(
                'mod_transfer_pending',
                'Virement planifié en attente',
                sprintf(
                    'Virement de %s %s de « %s » vers « %s » prévu le %s.',
                    number_format($amount, 2, ',', ' '),
                    $fromAccount['currency'],
                    $fromAccount['name'],
                    $toAccount['name'],
                    date('d/m/Y', strtotime($scheduledAt))
                ),
                '/moderation/transfers'
            );
        } else {
            $convInfo = $exchangeRate !== null
                ? sprintf(
                    ' (converti en %s %s au taux 1 %s = %s %s)',
                    number_format($convertedAmount, 2, ',', ' '),
                    $toCurrency,
                    $fromCurrency,
                    rtrim(rtrim(number_format($exchangeRate, 6, ',', ' '), '0'), ','),
                    $toCurrency
                )
                : '';
            $this->setFlash('success', sprintf(
                'Virement de %s %s effectué de « %s » vers « %s »%s%s.',
                number_format($amount, 2, ',', ' '),
                $fromAccount['currency'],
                $fromAccount['name'],
                $toAccount['name'],
                $convInfo,
                $effectiveAt !== null ? ', avec date d\'effet au ' . date('d/m/Y à H\hi', strtotime($effectiveAt)) : ''
            ));
            // Notifier le propriétaire du compte destinataire s'il est différent de l'émetteur
            $toOwner = $this->userModel->find((int) $toAccount['user_id']);
            if ($toOwner && (int) $toOwner['id'] !== $userId) {
                $notifTitle = $exchangeRate !== null
                    ? sprintf('Virement reçu : %s %s', number_format($convertedAmount, 2, ',', ' '), $toCurrency)
                    : sprintf('Virement reçu : %s %s', number_format($amount, 2, ',', ' '), $fromAccount['currency']);
                $notifBody = sprintf('De « %s »%s.', $fromAccount['name'], $motif !== '' ? ' — ' . $motif : '');
                if ($exchangeRate !== null) {
                    $notifBody .= sprintf(
                        ' (Conversion depuis %s %s au taux 1 %s = %s %s.)',
                        number_format($amount, 2, ',', ' '),
                        $fromCurrency,
                        $fromCurrency,
                        rtrim(rtrim(number_format($exchangeRate, 6, ',', ' '), '0'), ','),
                        $toCurrency
                    );
                }
                $this->notifModel->notify(
                    (int) $toOwner['id'],
                    'transfer_received',
                    $notifTitle,
                    $notifBody,
                    '/accounts/' . $toId
                );
            }
        }
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_TRANSFER_CREATE, [
            'transfer_id'  => $transferId,
            'amount'       => $amount,
            'from_account' => $fromAccount['name'],
            'to_account'   => $toAccount['name'],
        ], targetAccountId: $fromId);
        $this->redirect('/accounts/' . $fromId);
    }

    /**
     * Affiche la liste des virements récurrents de l'utilisateur courant.
     */
    public function listRecurring()
    {
        // Consultation toujours possible : le flag ne bloque que la création.
        $userId = $this->getCurrentUserId();

        $all = $this->recurringTransferModel->getByUser($userId);

        // Enrichir avec les noms de comptes
        foreach ($all as &$r) {
            $fromAcc = $this->accountModel->find((int) $r['from_account_id']);
            $toAcc   = $this->accountModel->find((int) $r['to_account_id']);
            $r['from_account_name'] = $fromAcc['name'] ?? ('Compte #' . $r['from_account_id']);
            $r['to_account_name']   = $toAcc['name']   ?? ('Compte #' . $r['to_account_id']);
        }
        unset($r);

        return $this->render('transfers/recurring', [
            'title'   => 'Virements récurrents',
            'items'   => $all,
        ]);
    }

    /**
     * Annule un virement récurrent (POST).
     */
    public function cancelRecurring(string $id)
    {
        // Annulation toujours possible : le flag ne bloque que la création.

        $recId  = (int) $id;
        $userId = $this->getCurrentUserId();
        $record = $this->recurringTransferModel->find($recId);

        if (!$record) {
            $this->setFlash('danger', 'Virement récurrent introuvable.');
            $this->redirect('/transfers/recurring');
            return;
        }

        // Seul le créateur ou un modérateur peut annuler
        if ((int) $record['user_id'] !== $userId && !$this->isModerator()) {
            $this->setFlash('danger', 'Vous ne pouvez pas annuler ce virement récurrent.');
            $this->redirect('/transfers/recurring');
            return;
        }

        if (!$this->recurringTransferModel->canCancel($record)) {
            $this->setFlash('danger', 'Ce virement récurrent est déjà annulé.');
            $this->redirect('/transfers/recurring');
            return;
        }

        $fromAccount = $this->accountModel->find((int) $record['from_account_id']);
        if ($fromAccount && ($reason = AccountRepository::operationBlockedReason($fromAccount)) !== null) {
            $this->setFlash('danger', $reason);
            $this->redirect('/transfers/recurring');
            return;
        }

        $this->recurringTransferModel->cancel($recId);
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_TRANSFER_RECURRING_CANCEL, [
            'amount'        => $record['amount'],
            'interval_days' => $record['interval_days'],
        ], targetAccountId: (int) $record['from_account_id']);
        $this->setFlash('success', 'Virement récurrent annulé.');
        $redirectTo = request()->post('redirect_to') ?? '';
        // Valide que la redirection est un chemin interne (pas une URL externe)
        if ($redirectTo !== '' && preg_match('~^/[a-zA-Z0-9/_#-]*$~', $redirectTo)) {
            $this->redirect($redirectTo);
        } else {
            $this->redirect('/transfers/recurring');
        }
    }

    private function ensureTransferAllowedByEventRules(array $fromAccount, array $toAccount, bool $modMode): bool
    {
        $fromIsEvent = AccountRepository::isEventType((string) ($fromAccount['type'] ?? ''));
        $toIsEvent   = AccountRepository::isEventType((string) ($toAccount['type'] ?? ''));

        if (!$fromIsEvent) {
            return true;
        }

        if ($fromIsEvent && $toIsEvent) {
            $this->setFlash('danger', 'Virement impossible : les virements entre comptes événementiels sont strictement interdits.');
        } else {
            $this->setFlash('danger', 'Virement impossible : un compte événementiel ne peut émettre aucun virement vers un autre type de compte.');
        }

        $this->redirect('/transfers/create?tab=' . ($modMode ? 'moderation' : 'personal'));
        return false;
    }
}

