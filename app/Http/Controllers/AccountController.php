<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\ApiPaymentRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DeferredDebitRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\AccountAccessRepository;
use App\Repositories\DirectDebitRepository;
use App\Repositories\EventAccountUpgradeRepository;
use App\Repositories\EventScheduleRepository;
use App\Repositories\FeatureFlagRepository;
use App\Repositories\GuardianshipRepository;
use App\Repositories\MandateRepository;
use App\Repositories\PaymentCardRepository;
use App\Repositories\RecurringTransferRepository;
use App\Repositories\SavingsInterestRepository;
use App\Repositories\SavingsRateRepository;
use App\Repositories\LoanRepository;
use App\Repositories\LoanInstallmentRepository;
use App\Repositories\CheckRepository;
use App\Repositories\CheckbookRepository;
use App\Repositories\OverdraftAuthorizationRepository;
use App\Repositories\SupervisorRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    private AccountRepository $accountModel;
    private TransactionRepository $transactionModel;
    private AccountAccessRepository $accessModel;
    private DirectDebitRepository $directDebitModel;
    private DeferredDebitRepository $deferredDebitModel;
    private UserRepository $userModel;
    private RecurringTransferRepository $recurringTransferModel;
    private SavingsRateRepository $rateModel;
    private LoanRepository $loanModel;
    private PaymentCardRepository $cardModel;
    private CheckbookRepository $checkbookModel;
    private CheckRepository $checkModel;
    private EventScheduleRepository $eventScheduleModel;
    private EventAccountUpgradeRepository $eventAccountUpgradeModel;

    public function __construct()
    {
        $this->accountModel           = new AccountRepository();
        $this->rateModel              = new SavingsRateRepository();
        $this->checkbookModel         = new CheckbookRepository();
        $this->checkModel             = new CheckRepository();
        $this->transactionModel       = new TransactionRepository();
        $this->accessModel            = new AccountAccessRepository();
        $this->directDebitModel       = new DirectDebitRepository();
        $this->deferredDebitModel     = new DeferredDebitRepository();
        $this->userModel              = new UserRepository();
        $this->recurringTransferModel = new RecurringTransferRepository();
        $this->loanModel              = new LoanRepository();
        $this->cardModel              = new PaymentCardRepository();
        $this->eventScheduleModel     = new EventScheduleRepository();
        $this->eventAccountUpgradeModel = new EventAccountUpgradeRepository();
    }

    public function createForm()
    {
        $this->requireFeature('accounts.create');
        $user    = $this->userModel->find($this->getCurrentUserId());
        $isMinor = UserRepository::isMinorFromDate($user['birth_date'] ?? null);
        if ($isMinor) {
            $this->setFlash('danger', 'Les mineurs ne peuvent pas créer de compte. Les comptes sont ouverts par la modération.');
            $this->redirect('/dashboard');
            return;
        }
        $isPro = UserRepository::isProfessional($user);
        $activeEvent = $this->eventScheduleModel->findActiveAt();
        $types = AccountRepository::getAllowedTypes($isMinor, $isPro);
        if ($activeEvent === null) {
            unset($types['event']);
        }

        return $this->render('accounts/create', [
            'title'        => 'Créer un compte bancaire',
            'accountTypes' => $types,
            'isMinor'      => $isMinor,
            'isPro'        => $isPro,
            'activeEvent'  => $activeEvent,
        ]);
    }

    public function create()
    {
        $this->requireFeature('accounts.create');

        $data = $this->getPostData(['name', 'currency', 'overdraft', 'account_type', 'cap']);

        if ($error = AccountRepository::validateNameAndCurrency((string) $data['name'], (string) $data['currency'])) {
            $this->setFlash('danger', $error);
            $this->redirect('/accounts/create');
            return;
        }

        $user    = $this->userModel->find($this->getCurrentUserId());
        $isMinor = UserRepository::isMinorFromDate($user['birth_date'] ?? null);

        // Les mineurs ne peuvent pas créer de compte eux-mêmes
        if ($isMinor) {
            $this->setFlash('danger', 'Les mineurs ne peuvent pas créer de compte. Les comptes sont ouverts par la modération.');
            $this->redirect('/dashboard');
            return;
        }

        // Les types 'minor' et 'credit' sont réservés à la modération, jamais au formulaire utilisateur
        if (in_array($data['account_type'] ?? '', AccountRepository::MODERATION_ONLY_TYPES, true)) {
            $this->setFlash('danger', sprintf(
                'Les comptes de type « %s » sont ouverts uniquement par la modération.',
                AccountRepository::TYPES[$data['account_type']]['label']
            ));
            $this->redirect('/dashboard');
            return;
        }

        // Le type 'pro' est réservé aux utilisateurs professionnels
        if (($data['account_type'] ?? '') === 'pro' && !UserRepository::isProfessional($user)) {
            $this->setFlash('danger', 'Les comptes professionnels sont réservés aux utilisateurs ayant un statut professionnel vérifié.');
            $this->redirect('/accounts/create');
            return;
        }

        $allowedTypes = AccountRepository::getAllowedTypes($isMinor, UserRepository::isProfessional($user));

        if (!array_key_exists($data['account_type'], $allowedTypes)) {
            $this->setFlash('danger', 'Type de compte non autorisé pour votre profil.');
            $this->redirect('/accounts/create');
            return;
        }

        $type      = $data['account_type'];
        // Le découvert autorisé est accordé par la modération uniquement.
        $overdraft = 0.0;
        $cap       = AccountRepository::typeHasCap($type) && $data['cap'] !== '' ? abs(parse_amount($data['cap']) ?? 0.0) : null;

        $eventScheduleId = null;
        if ($type === 'event') {
            $activeEvent = $this->eventScheduleModel->findActiveAt();
            if ($activeEvent === null) {
                $this->setFlash('danger', 'Aucun événement actif. L\'ouverture de comptes événementiels est fermée.');
                $this->redirect('/accounts/create');
                return;
            }

            if (!FeatureFlagRepository::isEnabled('accounts.event_open')) {
                $this->requireSupervisorValidation('accounts.event_open');
            }

            $eventScheduleId = (int) $activeEvent['id'];
        }

        $accountId = $this->accountModel->createAccount(
            $this->getCurrentUserId(),
            $data['name'],
            $data['currency'],
            $overdraft,
            $type,
            $cap,
            false,
            $eventScheduleId
        );

        AuditLogRepository::log($this->getCurrentUserId(), AuditLogRepository::ACTION_ACCOUNT_CREATE, ['name' => $data['name'], 'type' => $type], targetAccountId: $accountId);
        $this->setFlash('success', 'Compte bancaire créé avec succès !');
        $this->redirect('/dashboard');
    }

    public function unlockEventOverdraft(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas modifier ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->getEventOverdraftLimit($accountId) > 0.0) {
            $this->setFlash('info', 'L’autorisation de découvert est déjà activée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->unlockEventOverdraft($accountId)) {
            $message = $this->eventAccountUpgradeModel->isDeveloperModeActive()
                ? 'Découvert événementiel activé gratuitement en mode développeur : limite initiale de 200 € mise en place.'
                : 'Découvert événementiel activé : limite initiale de 200 € mise en place.';
            $this->setFlash('success', $message);
        } else {
            $this->setFlash('danger', 'Activation impossible : solde insuffisant pour payer les 2000 € d’ouverture.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function upgradeEventOverdraft(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas modifier ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $currentLimit = $this->eventAccountUpgradeModel->getEventOverdraftLimit($accountId);
        if ($currentLimit <= 0.0 && !$this->eventAccountUpgradeModel->isDeveloperModeActive()) {
            $this->setFlash('danger', 'Activez d’abord le découvert événementiel avant de le renforcer.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->upgradeEventOverdraftLimit($accountId, 1.0)) {
            $newLimit = $this->eventAccountUpgradeModel->getEventOverdraftLimit($accountId);
            $this->setFlash('success', $this->eventAccountUpgradeModel->isDeveloperModeActive()
                ? sprintf('Découvert renforcé gratuitement en mode développeur : limite portée à %s €.', fmt_number((float) $newLimit))
                : sprintf('Découvert renforcé : limite portée à %s €.', fmt_number((float) $newLimit)));
        } else {
            $this->setFlash('danger', 'Amélioration impossible : fonds insuffisants ou limite maximale atteinte.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function setEventTycoonDeveloperOverdraftLimit(string $accountId)
    {

        $accountId = (int) $accountId;
        $account = $this->accountModel->find($accountId);
        if (!$account || ($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Compte événementiel introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->eventAccountUpgradeModel->isDeveloperModeActive()) {
            $this->setFlash('danger', 'Activez le mode développeur avant d’appliquer un ajustement technique.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $limit = (request()->post('limit') !== null) ? (float) request()->post('limit') : 0.0;
        if ($limit <= 0.0) {
            $this->setFlash('danger', 'La limite doit être supérieure à zéro.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->setDeveloperOverdraftLimit($accountId, $limit)) {
            $this->setFlash('success', sprintf('Découvert développeur appliqué : %s €.', fmt_number((float) $limit)));
        } else {
            $this->setFlash('danger', 'Impossible d’appliquer la limite développeur.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function setEventTycoonDeveloperRevenueMultiplier(string $accountId)
    {

        $accountId = (int) $accountId;
        $account = $this->accountModel->find($accountId);
        if (!$account || ($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Compte événementiel introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->eventAccountUpgradeModel->isDeveloperModeActive()) {
            $this->setFlash('danger', 'Activez le mode développeur avant d’appliquer un multiplicateur.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $percentage = (request()->post('percentage') !== null) ? (float) request()->post('percentage') : 0.0;
        $durationValue = (request()->post('duration_value') !== null) ? (int) request()->post('duration_value') : 0;
        $durationUnit = trim((string) (request()->post('duration_unit') ?? 'hours'));

        if ($durationValue <= 0) {
            $this->setFlash('danger', 'La durée doit être supérieure à zéro.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->setDeveloperRevenueMultiplier($accountId, $percentage, $durationValue, $durationUnit, $this->getCurrentUserId())) {
            $this->setFlash('success', sprintf('Multiplicateur de revenus appliqué : %+.2f%% pendant %d %s.', $percentage, $durationValue, $durationUnit));
        } else {
            $this->setFlash('danger', 'Impossible d’appliquer le multiplicateur développeur.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function clearEventTycoonDeveloperRevenueMultiplier(string $accountId)
    {

        $accountId = (int) $accountId;
        $account = $this->accountModel->find($accountId);
        if (!$account || ($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Compte événementiel introuvable.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->eventAccountUpgradeModel->clearDeveloperState($accountId);
        $this->setFlash('success', 'Bonus de revenus développeur réinitialisé.');
        $this->redirect('/accounts/' . $accountId);
    }

    public function pauseEventPassiveIncome(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas modifier ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->pausePassiveIncome($accountId)) {
            $this->setFlash('success', 'Le versement automatique des revenus passifs a été suspendu.');
        } else {
            $this->setFlash('info', 'Le versement automatique des revenus passifs est déjà suspendu.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function resumeEventPassiveIncome(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas modifier ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $compensation = $this->eventAccountUpgradeModel->resumePassiveIncome($accountId);
        if ($compensation > 0.0) {
            $this->setFlash('success', sprintf('Versement automatique réactivé. Un crédit de %s € a été ajouté pour compenser la pause.', fmt_number((float) $compensation)));
        } else {
            $this->setFlash('success', 'Versement automatique réactivé.');
        }

        $this->redirect('/accounts/' . $accountId);
    }

    public function buyEventUpgrade(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas acheter d’amélioration pour ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->isPassiveIncomePaused($accountId)) {
            $this->setFlash('danger', 'Le versement automatique est suspendu. Réactivez-le avant d’acheter de nouvelles améliorations.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $upgradeKey = trim((string) (request()->post('upgrade_key') ?? ''));
        $quantity = (request()->post('quantity') !== null) ? (int) request()->post('quantity') : 1;
        $quantity = max(1, $quantity);

        $developerMode = $this->eventAccountUpgradeModel->isDeveloperModeActive();

        if ($upgradeKey === '' || !$this->eventAccountUpgradeModel->buyUpgrade($accountId, $upgradeKey, $quantity)) {
            $this->setFlash('danger', 'Achat impossible : fonds insuffisants, amélioration invalide, quantité non valide, ou versement automatique suspendu.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $label = EventAccountUpgradeRepository::UPGRADES[$upgradeKey]['label'] ?? 'amélioration';
        $this->setFlash('success', sprintf(
            $developerMode
                ? '%s ajoutée%s gratuitement en mode développeur !'
                : '%s ajoutée%s avec succès !',
            $label,
            $quantity > 1 ? ' (x' . $quantity . ')' : ''
        ));
        $this->redirect('/accounts/' . $accountId);
    }

    public function buyEventIncomeBoost(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas lancer de campagne marketing pour ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $packKey = trim((string) (request()->post('pack') ?? ''));
        $developerMode = $this->eventAccountUpgradeModel->isDeveloperModeActive();

        if ($packKey === '' || !$this->eventAccountUpgradeModel->buyIncomeBoost($accountId, $packKey)) {
            $this->setFlash('danger', 'Campagne impossible : fonds insuffisants, campagne déjà active, versement automatique suspendu, ou offre invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $label = EventAccountUpgradeRepository::BOOST_PACKS[$packKey]['label'] ?? 'Campagne marketing';
        $this->setFlash('success', $developerMode
            ? sprintf('%s lancée gratuitement en mode développeur !', $label)
            : sprintf('%s lancée avec succès !', $label));
        $this->redirect('/accounts/' . $accountId);
    }

    public function upgradeEventUpgradeLevel(string $accountId)
    {
        $accountId = (int) $accountId;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || !$this->accountModel->isOwner($accountId, $userId)) {
            $this->setFlash('danger', 'Vous ne pouvez pas améliorer ce compte.');
            $this->redirect('/dashboard');
            return;
        }

        if (($account['type'] ?? '') !== 'event') {
            $this->setFlash('danger', 'Cette action n’est disponible que pour les comptes événementiels.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if ($this->eventAccountUpgradeModel->isPassiveIncomePaused($accountId)) {
            $this->setFlash('danger', 'Le versement automatique est suspendu. Réactivez-le avant d’améliorer une installation.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $upgradeKey = trim((string) (request()->post('upgrade_key') ?? ''));
        $levelCount = max(1, (int) (request()->post('level_count') ?? 1));
        if ($upgradeKey === '') {
            $this->setFlash('danger', 'Amélioration de niveau invalide.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $failureReason = $this->eventAccountUpgradeModel->getUpgradeLevelFailureReason($accountId, $upgradeKey, $levelCount);
        if ($failureReason !== null) {
            $this->setFlash('danger', $failureReason);
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $developerMode = $this->eventAccountUpgradeModel->isDeveloperModeActive();

        if (!$this->eventAccountUpgradeModel->upgradeLevel($accountId, $upgradeKey, $levelCount)) {
            $this->setFlash('danger', 'Amélioration de niveau impossible : erreur non identifiée.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $label = EventAccountUpgradeRepository::UPGRADES[$upgradeKey]['label'] ?? 'amélioration';
        $this->setFlash('success', $developerMode
            ? 'Niveau de ' . $label . ' amélioré gratuitement en mode développeur.'
            : 'Niveau de ' . $label . ' amélioré avec succès.');
        $this->redirect('/accounts/' . $accountId);
    }

    public function disableEventTycoonDeveloperMode(string $accountId)
    {

        $accountId = (int) $accountId;
        $this->eventAccountUpgradeModel->clearDeveloperState($accountId);
        SupervisorRepository::consumeBypass(SupervisorController::EVENT_TYCOON_DEV_MODE_KEY);

        $this->setFlash('success', 'Mode développeur du tycoon désactivé.');
        $this->redirect('/accounts/' . $accountId);
    }

    public function show(string $id)
    {
        $accountId = (int) $id;
        $userId = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account || (!$this->isModerator() && !$this->accountModel->hasAccess($accountId, $userId))) {
            $this->setFlash('danger', 'Compte introuvable ou accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $eventBlockedReason = AccountRepository::operationBlockedReason($account);

        $transactions = $this->transactionModel->getByAccount($accountId);
        // Enrichir chaque transaction avec le nom de l'auteur et le statut programmé
        foreach ($transactions as &$t) {
            $authorId = isset($t['user_id']) ? (int) $t['user_id'] : 0;
            if ($authorId === 0) {
                // user_id = 0 : action explicitement anonymisée (ex. annulation par modération)
                $t['author_name'] = 'Modération';
            } else {
                $author = $this->userModel->find($authorId);
                if ($author && ($author['global_role'] ?? 'user') === 'moderator'
                    && !$this->accountModel->hasAccess($accountId, $authorId)) {
                    // Modérateur sans accès légitime → action de modération anonymisée
                    $t['author_name'] = 'Modération';
                } else {
                    $t['author_name'] = $author ? $author['username'] : 'Inconnu';
                }
            }
            $t['is_pending'] = TransactionRepository::isPending($t);
        }
        unset($t);
        $balance       = $this->accountModel->getBalance($accountId);
        $futureBalance = $this->accountModel->getFutureBalance($accountId);
        $totalIncome   = $this->transactionModel->getTotalIncome($accountId, true);
        $totalExpense  = $this->transactionModel->getTotalExpense($accountId, true);
        $totalIncomeFuture  = $this->transactionModel->getTotalIncome($accountId);
        $totalExpenseFuture = $this->transactionModel->getTotalExpense($accountId);
        $hasPending    = abs($futureBalance - $balance) > 0.001;
        $isOwner = $this->accountModel->isOwner($accountId, $userId);
        $isModerator = $this->isModerator();
        $eventDeveloperMode = $isModerator && $this->eventAccountUpgradeModel->isDeveloperModeActive();
        $eventDeveloperState = $this->eventAccountUpgradeModel->getDeveloperState($accountId);
        $isFrozen    = $this->accountModel->isFrozen($accountId);
        $isDisabled  = $this->accountModel->isDisabled($accountId);

        // Récupérer les accès partagés
        $accesses = [];
        if ($isOwner || $isModerator) {
            $rawAccesses = $this->accessModel->getAccessesForAccount($accountId);
            foreach ($rawAccesses as &$access) {
                $user = $this->userModel->find((int) $access['user_id']);
                $access['username'] = $user ? $user['username'] : 'Inconnu';
            }
            unset($access);
            $accesses = $rawAccesses;
        }

        // Récupérer le propriétaire
        $owner = $this->userModel->find((int) $account['user_id']);

        // Responsables légaux si le propriétaire est mineur
        $guardians       = [];
        $isMinorAccount  = UserRepository::isMinorFromDate($owner['birth_date'] ?? null);
        $isGuardian      = false;
        if ($isMinorAccount) {
            $guardianshipModel = new GuardianshipRepository();
            $isGuardian = !$isOwner
                && $guardianshipModel->isActiveGuardianOf($userId, (int) $account['user_id']);
            foreach ($guardianshipModel->getGuardiansOf((int) $account['user_id']) as $g) {
                $guardianUser = $this->userModel->find((int) $g['guardian_user_id']);
                if ($guardianUser) {
                    $guardians[] = $guardianUser;
                }
            }
        }

        // Transactions à venir (programmées futures) — enrichies depuis le chargement complet
        // On exclut les transactions liées à un chèque (affichées dans la section chèques).
        $pendingTransactions = array_values(array_filter(
            $transactions,
            fn($t) => $t['is_pending'] && empty($t['check_id'])
        ));

        // Pagination des transactions exécutées (serveur)
        $txPerPage    = max(5, min(100, (int) (request()->query('per_page') ?? 25)));
        $txFilters    = $this->historyFilters();
        $txTotalCount = $this->transactionModel->countExecutedByAccount($accountId, $txFilters);
        $txTotalPages = max(1, (int) ceil($txTotalCount / $txPerPage));
        $txPage       = max(1, min($txTotalPages, (int) (request()->query('page') ?? 1)));
        $txOffset     = ($txPage - 1) * $txPerPage;

        $executedTransactions = $this->transactionModel->getExecutedByAccountPaginated($accountId, $txPerPage, $txOffset, $txFilters);
        $authorNames = []; // un seul calcul par auteur (évite une requête par ligne)
        foreach ($executedTransactions as &$t) {
            $authorId = isset($t['user_id']) ? (int) $t['user_id'] : 0;
            if (!array_key_exists($authorId, $authorNames)) {
                if ($authorId === 0) {
                    $authorNames[$authorId] = 'Modération';
                } else {
                    $author = $this->userModel->find($authorId);
                    $authorNames[$authorId] = ($author && ($author['global_role'] ?? 'user') === 'moderator'
                        && !$this->accountModel->hasAccess($accountId, $authorId))
                        ? 'Modération'
                        : ($author ? $author['username'] : 'Inconnu');
                }
            }
            $t['author_name'] = $authorNames[$authorId];
            $t['is_pending'] = false;
        }
        unset($t);

        // IDs des transactions de la page courante liées à un virement/prélèvement (non supprimables)
        $pageTxIds   = array_column($executedTransactions, 'id');
        $linkedTxIds = $pageTxIds ? $this->transactionModel->getProtectedIds($pageTxIds) : [];

        // IDs des transactions liées à un débit différé exécuté : non supprimables
        // par les utilisateurs normaux ; pour la modération, la suppression
        // demande le sort des débits regroupés (annulation ou remise en attente).
        $deferredTxIds = $pageTxIds
            ? $this->deferredDebitModel->getExecutedTransactionIds($pageTxIds)
            : [];

        // Prélèvements planifiés sur ce compte (to_account) non encore exécutés
        // Prélèvements planifiés liés au compte (qu'il soit débité ou crédité via mandat émis)
        $upcomingDebits = $this->directDebitModel->getUpcomingByAccount($accountId);
        foreach ($upcomingDebits as &$d) {
            $isCredit = $d['from_account_id'] !== null && (int) $d['from_account_id'] === $accountId;
            $d['direction'] = $isCredit ? 'credit' : 'debit';
            // Contrepartie (autre compte impliqué)
            $counterpartyId = $isCredit
                ? ($d['to_account_id'] !== null ? (int) $d['to_account_id'] : null)
                : ($d['from_account_id'] !== null ? (int) $d['from_account_id'] : null);
            if ($counterpartyId === null) {
                $d['counterparty_name'] = 'Banque';
            } else {
                $cp = $this->accountModel->find($counterpartyId);
                $d['counterparty_name'] = $cp['name'] ?? ('Compte #' . $counterpartyId);
            }
        }
        unset($d);

        // Mandats actifs où ce compte est débité (recipient) avec prochaine exécution dans le mois en cours :
        // affichés comme des prélèvements virtuels.
        $mandateModel  = new MandateRepository();
        $monthStart    = date('Y-m-01 00:00:00');
        $monthEnd      = date('Y-m-t 23:59:59');
        foreach ($mandateModel->getUpcomingByAccount($accountId) as $m) {
            if ((int) $m['recipient_account_id'] !== $accountId) {
                continue; // on ne prend que les mandats débiteurs pour ce compte
            }
            if (empty($m['next_execution_at'])) {
                continue;
            }
            $next = $m['next_execution_at'];
            if ($next < $monthStart || $next > $monthEnd) {
                continue;
            }
            $emitterId = $m['emitter_account_id'] !== null ? (int) $m['emitter_account_id'] : null;
            $upcomingDebits[] = [
                'id'                => null,
                'mandate_number'    => $m['number'],
                'scheduled_at'      => $next,
                'amount'            => (float) $m['amount'],
                'motif'             => $m['description'] ?? null,
                'from_account_id'   => $emitterId,
                'to_account_id'     => $accountId,
                'status'            => 'scheduled',
                'direction'         => 'debit',
                'counterparty_name' => $emitterId === null
                    ? 'Banque'
                    : ($m['emitter_name'] ?? ('Compte #' . $emitterId)),
                'is_mandate'        => true,
            ];
        }
        // Re-tri par date d'exécution prévue
        usort($upcomingDebits, fn($a, $b) => strcmp($a['scheduled_at'], $b['scheduled_at']));

        // Échéances de crédit à venir (pending, sur ce compte) : seules celles exigibles
        // d'ici la fin du mois en cours (retards compris) sont listées, les suivantes
        // restent consultables depuis le détail du crédit.
        $installmentModel         = new LoanInstallmentRepository();
        $monthEndDate             = date('Y-m-t');
        $upcomingLoanInstallments = [];
        foreach ($installmentModel->getUpcomingByAccount($accountId) as $inst) {
            if (substr((string) $inst['due_date'], 0, 10) > $monthEndDate) {
                continue;
            }
            // Lien vers le crédit : fiche de modération, ou fiche client pour le titulaire du crédit.
            $inst['loan_url'] = $isModerator
                ? '/moderation/loans/' . (int) $inst['loan_id']
                : ((int) $inst['loan_user_id'] === $userId ? '/loans/' . (int) $inst['loan_id'] : null);
            $upcomingLoanInstallments[] = $inst;
        }

        // Débits différés en attente (encours carte)
        $pendingDeferredDebits = [];
        $deferredDebitEnabled  = !empty($account['deferred_debit_enabled']);
        $executedDeferredDebits = [];
        if ($deferredDebitEnabled) {
            $pendingDeferredDebits = $this->deferredDebitModel->getPendingByAccount($accountId);
            foreach ($pendingDeferredDebits as &$dd) {
                $authorId = (int) ($dd['user_id'] ?? 0);
                $author   = $this->userModel->find($authorId);
                $dd['author_name'] = $author ? $author['username'] : 'Inconnu';
                $card = !empty($dd['card_id']) ? $this->cardModel->find((int) $dd['card_id']) : null;
                $dd['card_last4'] = $card['last4'] ?? null;
            }
            unset($dd);

            // Débits différés exécutés (modérateurs uniquement, limités à 7 jours)
            if ($isModerator) {
                $executedDeferredDebits = $this->deferredDebitModel->getRecentlyExecutedByAccount($accountId);
                foreach ($executedDeferredDebits as &$dd) {
                    $authorId = (int) ($dd['user_id'] ?? 0);
                    $author   = $this->userModel->find($authorId);
                    $dd['author_name'] = $author ? $author['username'] : 'Inconnu';
                }
                unset($dd);
            }
        }

        // Intérêts accumulés en cours d'année (TWAB Jan 1 → aujourd'hui)
        $accruedInterest = null;
        $accountRate     = isset($account['interest_rate']) ? (float) $account['interest_rate'] : 0.0;
        if (AccountRepository::typeHasInterest($account['type'] ?? '') && $accountRate !== 0.0) {
            // Comptes internes : pas de plafonnement par le taux de modération
            $rateSegments    = !empty($account['internal'])
                ? []
                : $this->rateModel->getRateSegmentsForYear($account['type'], (int) date('Y'));
            $accruedInterest = SavingsInterestRepository::calculateAccrued(
                $accountId,
                $accountRate,
                $this->transactionModel,
                $rateSegments
            );
        }

        // Encaissements TPE (comptes professionnels uniquement)
        $posPayments = [];
        if (($account['type'] ?? '') === 'pro') {
            $paymentModel = new ApiPaymentRepository();
            $posPayments  = $paymentModel->getByMerchantAccount($accountId);
        }

        // Virements récurrents liés à ce compte (émetteur ou destinataire)
        // Seuls les virements permanents actifs sont affichés (les annulés restent
        // consultables depuis la liste des virements récurrents de l'utilisateur).
        $recurringTransfers = array_values(array_filter(
            $this->recurringTransferModel->getByAccount($accountId),
            fn (array $r) => ($r['status'] ?? '') === RecurringTransferRepository::STATUS_ACTIVE
        ));
        foreach ($recurringTransfers as &$r) {
            $fromAcc = $this->accountModel->find((int) $r['from_account_id']);
            $toAcc   = $this->accountModel->find((int) $r['to_account_id']);
            $r['from_account_name'] = $fromAcc['name'] ?? ('Compte #' . $r['from_account_id']);
            $r['to_account_name']   = $toAcc['name']   ?? ('Compte #' . $r['to_account_id']);
        }
        unset($r);

        // Cartes bancaires actives et non expirées du compte
        // $txCards : pour le formulaire "Nouvelle opération" (toutes dépenses, facultatif)
        // $accountCards : pour le formulaire "Débit différé" (avec totaux mensuels)
        $txCards = [];
        foreach ($this->cardModel->getByAccount($accountId) as $c) {
            if ($c['status'] !== 'active' || PaymentCardRepository::isExpired($c)) {
                continue;
            }
            $txMonthlyLimit = isset($c['monthly_limit']) && $c['monthly_limit'] !== null
                ? (float) $c['monthly_limit']
                : null;
            $txMonthlyTotal = $txMonthlyLimit !== null
                ? $this->cardModel->getMonthlyTotal((int) $c['id'])
                : null;
            $txCards[] = [
                'id'            => (int) $c['id'],
                'label'         => $c['label'] ?? null,
                'masked'        => PaymentCardRepository::mask($c['card_number']),
                'monthly_limit' => $txMonthlyLimit,
                'monthly_total' => $txMonthlyTotal,
            ];
        }

        $accountCards = [];
        if ($deferredDebitEnabled) {
            foreach ($this->cardModel->getByAccount($accountId) as $c) {
                if ($c['status'] !== 'active' || PaymentCardRepository::isExpired($c)) {
                    continue;
                }
                $monthlyTotal = null;
                if (isset($c['monthly_limit']) && $c['monthly_limit'] !== null) {
                    $monthlyTotal = $this->cardModel->getMonthlyTotal((int) $c['id']);
                }
                $accountCards[] = [
                    'id'           => (int) $c['id'],
                    'label'        => $c['label'] ?? null,
                    'masked'       => PaymentCardRepository::mask($c['card_number']),
                    'monthly_limit' => isset($c['monthly_limit']) ? (float) $c['monthly_limit'] : null,
                    'monthly_total' => $monthlyTotal,
                ];
            }
        }

        return $this->render('accounts/show', [
            'title'                => $account['name'],
            'account'             => $account,
            'transactions'        => $transactions,
            'pendingTransactions'  => $pendingTransactions,
            'executedTransactions' => $executedTransactions,
            'txPage'               => $txPage,
            'txTotalPages'         => $txTotalPages,
            'txTotalCount'         => $txTotalCount,
            'txPerPage'            => $txPerPage,
            'txFilters'            => $txFilters,
            'chartData'            => $this->chartData($accountId, $balance),
            'savingsGoal'          => $this->savingsGoalFor($account, $balance),
            'upcomingDebits'       => $upcomingDebits,
            'upcomingLoanInstallments' => $upcomingLoanInstallments,
            'balance'             => $balance,
            'futureBalance'      => $futureBalance,
            'hasPending'         => $hasPending,
            'totalIncome'        => $totalIncome,
            'totalExpense'       => $totalExpense,
            'totalIncomeFuture'  => $totalIncomeFuture,
            'totalExpenseFuture' => $totalExpenseFuture,
            'isOwner'            => $isOwner,
            'isModerator'        => $isModerator,
            'eventDeveloperMode' => $eventDeveloperMode,
            'eventDeveloperState' => $eventDeveloperState,
            'isFrozen'           => $isFrozen,
            'isDisabled'         => $isDisabled,
            'accesses'           => $accesses,
            'owner'              => $owner,
            'guardians'          => $guardians,
            'isMinorAccount'     => $isMinorAccount,
            'isGuardian'         => $isGuardian,
            'categories'         => TransactionRepository::CATEGORIES,
            'expenseCategories'  => TransactionRepository::EXPENSE_CATEGORIES,
            'incomeCategories'   => TransactionRepository::INCOME_CATEGORIES,
            'mandates'           => [],
            'upcomingMandates'   => [],
            'linkedTxIds'        => $linkedTxIds,
            'deferredTxIds'      => $deferredTxIds,
            'recurringTransfers' => $recurringTransfers,
            'accruedInterest'    => $accruedInterest,
            'deferredDebitEnabled'    => $deferredDebitEnabled,
            'pendingDeferredDebits'  => $pendingDeferredDebits,
            'executedDeferredDebits' => $executedDeferredDebits,
            'deferredDebitDay'       => $deferredDebitEnabled ? ($account['deferred_debit_day'] ?? null) : null,
            'posPayments'            => $posPayments,
            'accountCards'           => $accountCards,
            'txCards'                => $txCards,
            // Sync avec TransactionController::CARD_REQUIRED_SINCE
            'cardRequiredSince'      => \App\Http\Controllers\TransactionController::CARD_REQUIRED_SINCE,
            // Autorisation de dépassement de découvert active (null si aucune)
            'overdraftAuthorization' => (new OverdraftAuthorizationRepository())->getActiveForAccount($accountId),
            // Chéquiers actifs du compte (pour le formulaire de dépense par chèque)
            'activeCheckbooks'       => CheckbookRepository::typeAllowsCheckbook($account['type'] ?? '')
                ? $this->checkbookModel->getActiveByAccount($accountId)
                : [],
            // Chèques en attente d'encaissement sur ce compte
            'pendingChecks'          => $this->checkModel->getEmittedByAccount($accountId),
            'eventBlockedReason'       => $eventBlockedReason,
        ]);
    }

    public function editForm(string $id)
    {
        $this->requireFeature('accounts.edit');
        $accountId = (int) $id;
        $userId = $this->getCurrentUserId();

        $account    = $this->accountModel->find($accountId);
        $isOwner    = $account && $this->accountModel->isOwner($accountId, $userId);
        $isGuardian = false;
        if (!$isOwner && $account) {
            $guardianshipModel = new GuardianshipRepository();
            $isGuardian = $guardianshipModel->isActiveGuardianOf($userId, (int) $account['user_id']);
        }

        if (!$account || (!$isOwner && !$isGuardian)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        // Pour les comptes internes : autoriser le changement de type + pas de limite de taux.
        $isInternal = !empty($account['internal']);
        $maxRate    = null;
        $maxRates   = [];
        if ($isInternal) {
            foreach (AccountRepository::getInterestEligibleTypes() as $iType) {
                $maxRates[$iType] = null; // pas de plafond pour les comptes internes
            }
        } elseif (AccountRepository::typeHasInterest($account['type'] ?? '')) {
            $maxRate = $this->rateModel->getCurrentRate($account['type']);
        }

        return $this->render('accounts/edit', [
            'title'      => 'Modifier le compte',
            'account'    => $account,
            'maxRate'    => $maxRate,
            'isGuardian' => $isGuardian,
            'isInternal' => $isInternal,
            'accountTypes' => AccountRepository::TYPES,
            'maxRates'   => $maxRates,
        ]);
    }

    public function edit(string $id)
    {
        $this->requireFeature('accounts.edit');
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();

        $account    = $this->accountModel->find($accountId);
        $isOwner    = $account && $this->accountModel->isOwner($accountId, $userId);
        $isGuardian = false;
        if (!$isOwner && $account) {
            $guardianshipModel = new GuardianshipRepository();
            $isGuardian = $guardianshipModel->isActiveGuardianOf($userId, (int) $account['user_id']);
        }

        if (!$account || (!$isOwner && !$isGuardian)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $data = $this->getPostData(['name', 'currency', 'overdraft', 'account_type', 'cap', 'balance_alert_threshold', 'interest_rate', 'deferred_debit_day']);

        if ($error = AccountRepository::validateNameAndCurrency((string) $data['name'], (string) $data['currency'])) {
            $this->setFlash('danger', $error);
            $this->redirect('/accounts/' . $id . '/edit');
            return;
        }

        // Changer la devise d'un compte qui a déjà des opérations fausserait son solde.
        if ($data['currency'] !== $account['currency']
            && \Illuminate\Support\Facades\DB::table('transactions')->where('account_id', $accountId)->exists()) {
            $this->setFlash('danger', 'La devise ne peut plus être modifiée : ce compte a déjà des opérations.');
            $this->redirect('/accounts/' . $id . '/edit');
            return;
        }

        $type           = $account['type'] ?? 'standard';
        // Comptes internes de modération : changement de type autorisé.
        if (!empty($account['internal']) && !empty($data['account_type'])
            && array_key_exists($data['account_type'], AccountRepository::TYPES)) {
            $type = $data['account_type'];
        }
        $alertThreshold = ($data['balance_alert_threshold'] ?? '') !== ''
            ? max(0.0, (float) $data['balance_alert_threshold'])
            : null;

        if ($isGuardian && !$isOwner) {
            // Responsable légal : modification limitée au nom, devise et seuil d'alerte
            $this->accountModel->update($accountId, [
                'name'                    => $data['name'],
                'currency'                => $data['currency'],
                'balance_alert_threshold' => $alertThreshold,
            ]);
        } else {
            // Découvert : fixé par la modération uniquement ; l'utilisateur conserve la valeur actuelle.
            if ($this->isModerator()) {
                $overdraft = AccountRepository::typeAllowsOverdraft($type) ? abs(parse_amount($data['overdraft'] ?: 0) ?? 0.0) : 0.0;
            } else {
                $overdraft = AccountRepository::typeAllowsOverdraft($type) ? (float) ($account['overdraft'] ?? 0) : 0.0;
            }
            $cap          = AccountRepository::typeHasCap($type) && $data['cap'] !== '' ? abs(parse_amount($data['cap']) ?? 0.0) : null;
            $isInternal   = !empty($account['internal']);
            $interestRate = null;
            if (AccountRepository::typeHasInterest($type) && ($data['interest_rate'] ?? '') !== '') {
                $rawPct       = (float) str_replace(',', '.', $data['interest_rate']);
                $interestRate = round($rawPct / 100, 5);
                if (!$isInternal) {
                    $maxRate = $this->rateModel->getCurrentRate($type);
                    if ($maxRate !== null && $interestRate > $maxRate) {
                        $interestRate = $maxRate;
                    }
                }
            }
            $this->accountModel->update($accountId, [
                'name'                    => $data['name'],
                'currency'                => $data['currency'],
                'overdraft'               => $overdraft,
                'type'                    => $type,
                'cap'                     => $cap,
                'balance_alert_threshold' => $alertThreshold,
                'interest_rate'           => $interestRate,
                'deferred_debit_day'      => $this->parseDeferredDebitDay($data['deferred_debit_day'] ?? null, $account),
            ]);
        }

        $this->setFlash('success', 'Compte modifié avec succès.');
        $this->redirect('/accounts/' . $id);
    }

    /**
     * Après un transfert de propriété, annule les virements programmés et
     * récurrents créés par l'ancien titulaire qui impliquent ce compte : il ne
     * doit plus alimenter (ni prélever) un compte qui ne lui appartient plus.
     * Retourne la liste des opérations annulées (pour le journal d'audit).
     */
    private function cancelPreviousOwnerSchedules(int $accountId, int $oldOwnerId): array
    {
        return DB::transaction(function () use ($accountId, $oldOwnerId) {
            $involving = fn ($q) => $q->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId);

            $scheduled = DB::table('transfers')
                ->where('user_id', $oldOwnerId)
                ->where('status', \App\Repositories\TransferRepository::STATUS_SCHEDULED)
                ->where($involving)
                ->get(['id', 'debit_tx_id', 'credit_tx_id']);
            foreach ($scheduled as $t) {
                // Opérations encore en attente : on les retire. Le virement reste,
                // marqué annulé (ses références passent à NULL).
                DB::table('transactions')
                    ->whereIn('id', array_filter([(int) $t->debit_tx_id, (int) $t->credit_tx_id]))
                    ->whereNotNull('scheduled_at')
                    ->delete();
                DB::table('transfers')->where('id', $t->id)
                    ->update(['status' => \App\Repositories\TransferRepository::STATUS_CANCELLED, 'updated_at' => now()]);
            }

            $recurringIds = DB::table('recurring_transfers')
                ->where('user_id', $oldOwnerId)
                ->where('status', RecurringTransferRepository::STATUS_ACTIVE)
                ->where($involving)
                ->pluck('id')->all();
            DB::table('recurring_transfers')->whereIn('id', $recurringIds)
                ->update(['status' => RecurringTransferRepository::STATUS_CANCELLED, 'updated_at' => now()]);

            return [
                'scheduled_transfers' => $scheduled->pluck('id')->all(),
                'recurring_transfers' => $recurringIds,
            ];
        });
    }

    /**
     * Parse et valide le jour préféré de débit différé (1-28 ou null).
     */
    private function parseDeferredDebitDay(?string $value, array $account): ?int
    {
        if (!$account['deferred_debit_enabled']) {
            return $account['deferred_debit_day'] ?? null;
        }
        if ($value === null || $value === '') {
            return null;
        }
        $day = (int) $value;
        return ($day >= 1 && $day <= 31) ? $day : null;
    }

    /**
     * Bascule la visibilité d'un compte mineur pour son propriétaire.
     * Seul un responsable légal actif peut effectuer cette action.
     */
    public function toggleHidden(string $id)
    {
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();

        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        $guardianshipModel = new GuardianshipRepository();
        if (!$guardianshipModel->isActiveGuardianOf($userId, (int) $account['user_id'])) {
            $this->setFlash('danger', 'Accès refusé. Seul un responsable légal peut modifier la visibilité de ce compte.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $hide  = empty($account['hidden_from_owner']);
        $minor = $this->userModel->find((int) $account['user_id']);
        $this->accountModel->update($accountId, ['hidden_from_owner' => $hide ? 1 : 0]);

        AuditLogRepository::log(
            $userId,
            $hide ? AuditLogRepository::ACTION_ACCOUNT_HIDE : AuditLogRepository::ACTION_ACCOUNT_SHOW,
            ['name' => $account['name']],
            targetUserId: (int) $account['user_id'],
            targetAccountId: $accountId
        );

        $this->setFlash('success', $hide
            ? sprintf('Le compte « %s » est maintenant masqué pour %s.', $account['name'], $minor['username'] ?? 'le mineur')
            : sprintf('Le compte « %s » est à nouveau visible pour %s.', $account['name'], $minor['username'] ?? 'le mineur')
        );
        $this->redirect('/accounts/' . $accountId);
    }

    public function disableAccount(string $id)
    {
        $accountId   = (int) $id;
        $userId      = $this->getCurrentUserId();
        $isOwner     = $this->accountModel->isOwner($accountId, $userId);
        $isModerator = $this->isModerator();

        if (!$isOwner && !$isModerator) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        if (!empty($account['disabled_at'])) {
            $this->setFlash('info', 'Ce compte est déjà en cours de résiliation.');
            $this->redirect('/accounts/' . $accountId);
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
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        // Si un crédit actif est associé au compte, on n'efface pas le crédit :
        // la suppression du compte (en fin de mois) mettra simplement account_id à NULL
        // (ON DELETE SET NULL). La modération devra ensuite réaffecter ce crédit
        // à un autre compte du contractant pour les prélèvements de mensualités.
        $hasActiveLoan = $this->loanModel->hasActiveLoanForAccount($accountId);

        // Bloquer la résiliation si des débits différés sont en attente
        $pendingDD = $this->deferredDebitModel->getPendingByAccount($accountId);
        if (!empty($pendingDD)) {
            $this->setFlash('danger', sprintf(
                'Impossible de résilier ce compte : %d opération(s) à débit différé en attente d\'encaissement.',
                count($pendingDD)
            ));
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->accountModel->disableAccount($accountId);
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_ACCOUNT_DISABLE, ['name' => $account['name'] ?? '?', 'has_active_loan' => $hasActiveLoan], targetAccountId: $accountId);
        if ($hasActiveLoan) {
            $this->setFlash('warning',
                'Compte désactivé. Il sera définitivement supprimé à la fin du mois. '
                . 'Attention : un crédit actif est associé à ce compte. Il sera conservé, '
                . 'mais la modération devra réaffecter les prélèvements à un autre de vos comptes.'
            );
        } else {
            $this->setFlash('success', 'Compte désactivé. Il sera définitivement supprimé à la fin du mois.');
        }
        $this->redirect('/accounts/' . $accountId);
    }

    /**
     * Programme la résiliation d'un compte à une date future (titulaire ou modération).
     * À cette date le compte est désactivé, puis supprimé au 1er du mois suivant.
     */
    public function scheduleDisable(string $id)
    {
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();
        $account   = $this->accountModel->find($accountId);
        if (!$account || (!$this->accountModel->isOwner($accountId, $userId) && !$this->isModerator())) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }
        $back = '/accounts/' . $accountId;
        if (!empty($account['disabled_at'])) {
            $this->setFlash('info', 'Ce compte est déjà en cours de résiliation.');
            $this->redirect($back);
            return;
        }

        $raw  = trim((string) request()->post('scheduled_disable_at', ''));
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) {
            $this->setFlash('danger', 'Date de résiliation invalide.');
            $this->redirect($back);
            return;
        }
        if ($raw <= date('Y-m-d')) {
            $this->setFlash('danger', 'La date de résiliation programmée doit être postérieure à aujourd\'hui (pour une résiliation immédiate, utilisez « Désactiver »).');
            $this->redirect($back);
            return;
        }
        if ($raw > date('Y-m-d', strtotime('+5 years'))) {
            $this->setFlash('danger', 'La résiliation ne peut pas être programmée à plus de 5 ans.');
            $this->redirect($back);
            return;
        }

        $this->accountModel->scheduleDisable($accountId, $raw, $userId);
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_ACCOUNT_DISABLE_SCHEDULED, [
            'name' => $account['name'] ?? '?',
            'date' => $raw,
        ], targetUserId: (int) $account['user_id'], targetAccountId: $accountId);

        if ((int) $account['user_id'] !== $userId) {
            (new \App\Repositories\NotificationRepository())->notify(
                (int) $account['user_id'],
                'account_disable_scheduled',
                'Résiliation programmée',
                sprintf('La modération a programmé la résiliation de votre compte « %s » au %s.', $account['name'], $date->format('d/m/Y')),
                $back
            );
        }

        $this->setFlash('success', sprintf(
            'Résiliation programmée : le compte sera désactivé le %s, puis supprimé définitivement le %s.',
            $date->format('d/m/Y'),
            $date->modify('first day of next month')->format('d/m/Y')
        ));
        $this->redirect($back);
    }

    /** Annule une résiliation programmée (titulaire ou modération). */
    public function unscheduleDisable(string $id)
    {
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();
        $account   = $this->accountModel->find($accountId);
        if (!$account || (!$this->accountModel->isOwner($accountId, $userId) && !$this->isModerator())) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }
        if (empty($account['scheduled_disable_at'])) {
            $this->setFlash('info', 'Aucune résiliation n\'est programmée sur ce compte.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $this->accountModel->cancelScheduledDisable($accountId);
        AuditLogRepository::log($userId, AuditLogRepository::ACTION_ACCOUNT_DISABLE_UNSCHEDULED, [
            'name' => $account['name'] ?? '?',
            'date' => $account['scheduled_disable_at'],
        ], targetUserId: (int) $account['user_id'], targetAccountId: $accountId);
        $this->setFlash('success', 'Résiliation programmée annulée.');
        $this->redirect('/accounts/' . $accountId);
    }

    public function enableAccount(string $id)
    {
        $accountId   = (int) $id;
        $userId      = $this->getCurrentUserId();
        $isOwner     = $this->accountModel->isOwner($accountId, $userId);
        $isModerator = $this->isModerator();

        if (!$isOwner && !$isModerator) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        if (empty($account['disabled_at'])) {
            $this->setFlash('info', 'Ce compte n\'est pas désactivé.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        if (!$this->accountModel->enableAccount($accountId)) {
            $this->setFlash('danger', 'Les comptes événementiels ne peuvent pas être réactivés.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        AuditLogRepository::log($userId, AuditLogRepository::ACTION_ACCOUNT_ENABLE, ['name' => $account['name'] ?? '?'], targetAccountId: $accountId);
        $this->setFlash('success', 'Compte réactivé avec succès.');
        $this->redirect('/accounts/' . $accountId);
    }

    // -----------------------------------------------------------------------
    // Transfert de propriété du compte
    // -----------------------------------------------------------------------

    public function transferForm(string $id)
    {
        $this->requireFeature('accounts.transfer');
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();

        $account     = $this->accountModel->find($accountId);
        $isOwner     = $account && $this->accountModel->isOwner($accountId, $userId);
        $isModerator = $this->isModerator();

        if (!$account || (!$isOwner && !$isModerator)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        if (AccountRepository::isInternal($account) && !$isModerator) {
            $this->setFlash('danger', 'Les comptes internes ne peuvent pas être transférés par les utilisateurs.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $owner           = $this->userModel->find((int) $account['user_id']);
        $cardsCount      = count($this->cardModel->getByAccount($accountId));
        $checkbooksCount = count($this->checkbookModel->getByAccount($accountId));

        return $this->render('accounts/transfer', [
            'title'           => 'Transférer le compte',
            'account'         => $account,
            'owner'           => $owner,
            'cardsCount'      => $cardsCount,
            'checkbooksCount' => $checkbooksCount,
        ]);
    }

    public function transfer(string $id)
    {
        $this->requireFeature('accounts.transfer');
        $accountId   = (int) $id;
        $userId      = $this->getCurrentUserId();
        $isOwner     = $this->accountModel->isOwner($accountId, $userId);
        $isModerator = $this->isModerator();

        $account = $this->accountModel->find($accountId);
        if (!$account || (!$isOwner && !$isModerator)) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        if (AccountRepository::isInternal($account) && !$isModerator) {
            $this->setFlash('danger', 'Les comptes internes ne peuvent pas être transférés par les utilisateurs.');
            $this->redirect('/accounts/' . $accountId);
            return;
        }

        $recipient = trim((string) (request()->post('recipient') ?? ''));
        if ($recipient === '') {
            $this->setFlash('danger', 'L’identifiant (email ou nom d’utilisateur) du nouveau propriétaire est requis.');
            $this->redirect('/accounts/' . $accountId . '/transfer');
            return;
        }

        $targetUser = $this->userModel->findByEmail($recipient) ?? $this->userModel->findByUsername($recipient);
        if (!$targetUser) {
            $this->setFlash('danger', 'Aucun utilisateur trouvé avec cet identifiant (email ou nom d’utilisateur).');
            $this->redirect('/accounts/' . $accountId . '/transfer');
            return;
        }

        if ((int) $targetUser['id'] === (int) $account['user_id']) {
            $this->setFlash('danger', 'L’utilisateur sélectionné est déjà propriétaire de ce compte.');
            $this->redirect('/accounts/' . $accountId . '/transfer');
            return;
        }

        if (UserRepository::isMinorFromDate($targetUser['birth_date'] ?? null) && AccountRepository::isAdultOnlyAccount($account)) {
            $typeLabel = AccountRepository::TYPES[$account['type']]['label'] ?? $account['type'];
            $this->setFlash('danger', 'Le transfert à un mineur est interdit pour ce type de compte (' . $typeLabel . ').');
            $this->redirect('/accounts/' . $accountId . '/transfer');
            return;
        }

        $oldOwnerId = (int) $account['user_id'];
        $newOwnerId = (int) $targetUser['id'];

        if ($this->accountModel->transferOwnership($accountId, $newOwnerId)) {
            $cancelled    = $this->cancelPreviousOwnerSchedules($accountId, $oldOwnerId);
            $cancelledOps = count($cancelled['scheduled_transfers']) + count($cancelled['recurring_transfers']);

            AuditLogRepository::log(
                $userId,
                AuditLogRepository::ACTION_ACCOUNT_TRANSFER,
                [
                    'account_name'       => $account['name'],
                    'old_owner_id'       => $oldOwnerId,
                    'new_owner_id'       => $newOwnerId,
                    'new_owner_username' => $targetUser['username'],
                    'cancelled_schedules' => $cancelled,
                ],
                targetUserId: $newOwnerId,
                targetAccountId: $accountId
            );

            $notifModel = new \App\Repositories\NotificationRepository();
            $notifModel->notify(
                $newOwnerId,
                'account_transferred',
                'Nouveau compte bancaire transféré',
                sprintf('Le compte « %s » vous a été transféré. Vos cartes bancaires et chéquiers raccordés ont également été mis à jour.', $account['name']),
                '/accounts/' . $accountId
            );

            $this->setFlash('success', sprintf(
                'Le compte « %s » et ses moyens de paiement (cartes et chéquiers) ont été transférés à %s avec succès.%s',
                $account['name'],
                $targetUser['username'],
                $cancelledOps > 0
                    ? sprintf(' %d virement(s) programmé(s) ou récurrent(s) de l\'ancien titulaire impliquant ce compte ont été annulés.', $cancelledOps)
                    : ''
            ));

            if ($isModerator && !$isOwner) {
                $this->redirect('/moderation');
            } else {
                $this->redirect('/dashboard');
            }
            return;
        }

        $this->setFlash('danger', 'Échec du transfert de compte.');
        $this->redirect('/accounts/' . $accountId . '/transfer');
    }

    // -----------------------------------------------------------------------
    // Relevé de compte (PDF)
    // -----------------------------------------------------------------------

    public function statementForm(string $id)
    {
        $accountId   = (int) $id;
        $userId      = $this->getCurrentUserId();
        $isModerator = $this->isModerator();

        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        $hasAccess = $this->accountModel->isOwner($accountId, $userId)
            || $this->accountModel->hasAccess($accountId, $userId)
            || $isModerator;

        if (!$hasAccess) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        return $this->render('accounts/statement_form', [
            'title'   => 'Relevé de compte — ' . $account['name'],
            'account' => $account,
        ]);
    }

    public function generateStatement(string $id)
    {
        $accountId   = (int) $id;
        $userId      = $this->getCurrentUserId();
        $isModerator = $this->isModerator();

        $account = $this->accountModel->find($accountId);
        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        $hasAccess = $this->accountModel->isOwner($accountId, $userId)
            || $this->accountModel->hasAccess($accountId, $userId)
            || $isModerator;

        if (!$hasAccess) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
            return;
        }

        // Validation des dates (GET params)
        $dateFrom = request()->query('date_from') ?? '';
        $dateTo   = request()->query('date_to')   ?? '';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $this->setFlash('danger', 'Dates invalides.');
            $this->redirect("/accounts/{$accountId}/statement");
            return;
        }

        if ($dateFrom > $dateTo) {
            $this->setFlash('danger', 'La date de début doit être antérieure à la date de fin.');
            $this->redirect("/accounts/{$accountId}/statement");
            return;
        }

        $owner        = $this->userModel->find((int) $account['user_id']);
        $transactions = $this->transactionModel->getByAccountBetween($accountId, $dateFrom, $dateTo);
        $openingBal   = $this->transactionModel->getBalanceBeforeDate($accountId, $dateFrom);

        // Calcul du solde courant et des totaux
        $totalIncome  = 0.0;
        $totalExpense = 0.0;
        $runningBal   = $openingBal;

        foreach ($transactions as &$t) {
            if ($t['type'] === 'income') {
                $totalIncome += (float) $t['amount'];
                $runningBal  += (float) $t['amount'];
            } else {
                $totalExpense += (float) $t['amount'];
                $runningBal   -= (float) $t['amount'];
            }
            $t['running_balance'] = $runningBal;
        }
        unset($t);
        $closingBal = $runningBal;

        // Génération du HTML du relevé
        $accountTypes = \App\Repositories\AccountRepository::TYPES;
        $typeLabel    = $accountTypes[$account['type']]['label'] ?? ucfirst($account['type']);
        $generatedAt  = (new \DateTime())->format('d/m/Y à H:i');

        $html = $this->renderStatementHtml(
            $account,
            $owner,
            $typeLabel,
            $dateFrom,
            $dateTo,
            $openingBal,
            $closingBal,
            $totalIncome,
            $totalExpense,
            $transactions,
            $generatedAt
        );

        // Génération PDF avec mPDF
        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4',
            'margin_top'    => 15,
            'margin_bottom' => 20,
            'margin_left'   => 15,
            'margin_right'  => 15,
            'tempDir'       => sys_get_temp_dir(),
        ]);

        $mpdf->SetTitle('Relevé de compte — ' . $account['name']);
        $mpdf->SetAuthor('BankApp');
        $mpdf->SetCreator('BankApp');

        $mpdf->SetHTMLFooter('
            <table width="100%" style="font-size:8pt;color:#888;border-top:1px solid #ddd;padding-top:4px;">
                <tr>
                    <td>Document généré le ' . $generatedAt . ' — Confidentiel</td>
                    <td style="text-align:right;">Page {PAGENO} / {nbpg}</td>
                </tr>
            </table>');

        $mpdf->WriteHTML($html);

        $filename = 'releve_' . preg_replace('/[^a-z0-9]+/', '_', strtolower($account['name']))
                  . '_' . str_replace('-', '', $dateFrom)
                  . '_' . str_replace('-', '', $dateTo)
                  . '.pdf';

        return response($mpdf->Output($filename, \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    private function renderStatementHtml(
        array   $account,
        ?array  $owner,
        string  $typeLabel,
        string  $dateFrom,
        string  $dateTo,
        float   $openingBal,
        float   $closingBal,
        float   $totalIncome,
        float   $totalExpense,
        array   $transactions,
        string  $generatedAt
    ): string {
        $fmt = fn(float $v): string => number_format($v, 2, ',', ' ') . ' ' . e($account['currency']);

        $fromFmt = (new \DateTime($dateFrom))->format('d/m/Y');
        $toFmt   = (new \DateTime($dateTo))->format('d/m/Y');

        $rows = '';
        foreach ($transactions as $t) {
            $isIncome  = $t['type'] === 'income';
            $amount    = (float) $t['amount'];
            $bal       = (float) $t['running_balance'];
            $color     = $isIncome ? '#16a34a' : '#dc2626';
            $sign      = $isIncome ? '+' : '−';
            $balColor  = $bal < 0 ? '#dc2626' : '#1e293b';
            $date      = (new \DateTime($t['created_at']))->format('d/m/Y H:i');

            $rows .= '<tr>
                <td style="color:#64748b;font-size:10pt;">' . e($date) . '</td>
                <td>' . e($t['category']) . '</td>
                <td style="max-width:200px;">' . e($t['comment'] ?: '—') . '</td>
                <td style="text-align:right;color:' . $color . ';font-weight:600;">'
                    . $sign . ' ' . number_format($amount, 2, ',', ' ') . '</td>
                <td style="text-align:right;color:' . $balColor . ';font-weight:600;">'
                    . number_format($bal, 2, ',', ' ') . ' ' . e($account['currency']) . '</td>
            </tr>';
        }

        if (empty($transactions)) {
            $rows = '<tr><td colspan="5" style="text-align:center;color:#94a3b8;padding:20px;">Aucune opération sur cette période.</td></tr>';
        }

        $ownerName = e($owner['username'] ?? 'Inconnu');

        return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    body          { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1e293b; margin: 0; }
    h1            { font-size: 18pt; color: #1e40af; margin: 0 0 4px; }
    h2            { font-size: 12pt; color: #334155; margin: 0 0 10px; font-weight: normal; }
    .header-block { border-bottom: 2px solid #1e40af; padding-bottom: 12px; margin-bottom: 18px; }
    .bank-name    { font-size: 22pt; font-weight: 700; color: #1e40af; letter-spacing: 1px; }
    .meta-grid    { width: 100%; }
    .meta-grid td { vertical-align: top; padding: 2px 0; }
    .label        { color: #64748b; font-size: 9pt; }
    .value        { color: #1e293b; font-weight: 600; }
    .summary-box  { background: #f1f5f9; border-radius: 6px; padding: 12px 16px; margin: 16px 0; }
    .summary-grid { width: 100%; }
    .summary-grid td { padding: 4px 8px; font-size: 9.5pt; }
    .s-label      { color: #64748b; }
    .s-value      { font-weight: 700; text-align: right; }
    .income       { color: #16a34a; }
    .expense      { color: #dc2626; }
    .neutral      { color: #1e293b; }
    table.ops     { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.ops th  { background: #1e40af; color: #fff; padding: 7px 8px; font-size: 9pt; text-align: left; }
    table.ops td  { padding: 6px 8px; font-size: 9pt; border-bottom: 1px solid #e2e8f0; }
    table.ops tr:nth-child(even) td { background: #f8fafc; }
    .closing-row td { font-weight: 700; background: #eff6ff !important; border-top: 2px solid #1e40af; }
    .no-break     { page-break-inside: avoid; }
</style>
</head>
<body>

<div class="header-block">
    <table style="width:100%">
        <tr>
            <td>
                <div class="bank-name">&#127981; BankApp</div>
                <div style="color:#64748b;font-size:9pt;">Banque de simulation — Relevé de compte</div>
            </td>
            <td style="text-align:right;vertical-align:bottom;">
                <div style="font-size:9pt;color:#64748b;">Généré le ' . $generatedAt . '</div>
            </td>
        </tr>
    </table>
</div>

<h1>' . e($account['name']) . '</h1>
<h2>Relevé du ' . $fromFmt . ' au ' . $toFmt . '</h2>

<table class="meta-grid" style="margin-bottom:6px;">
    <tr>
        <td style="width:50%">
            <span class="label">Type de compte&nbsp;</span>
            <span class="value">' . $typeLabel . '</span>
        </td>
        <td>
            <span class="label">Titulaire&nbsp;</span>
            <span class="value">' . $ownerName . '</span>
        </td>
    </tr>
    <tr>
        <td>
            <span class="label">Devise&nbsp;</span>
            <span class="value">' . e($account['currency']) . '</span>
        </td>
        <td>
            <span class="label">N° de compte&nbsp;</span>
            <span class="value">#' . (int) $account['id'] . '</span>
        </td>
    </tr>
</table>

<div class="summary-box no-break">
    <table class="summary-grid">
        <tr>
            <td class="s-label">Solde d\'ouverture (' . $fromFmt . ')</td>
            <td class="s-value neutral">' . $fmt($openingBal) . '</td>
            <td style="width:50px;"></td>
            <td class="s-label">Nombre d\'opérations</td>
            <td class="s-value neutral">' . count($transactions) . '</td>
        </tr>
        <tr>
            <td class="s-label">Total crédits (entrées)</td>
            <td class="s-value income">+ ' . $fmt($totalIncome) . '</td>
            <td></td>
            <td class="s-label">Total débits (sorties)</td>
            <td class="s-value expense">− ' . $fmt($totalExpense) . '</td>
        </tr>
        <tr>
            <td class="s-label" style="font-weight:700;font-size:10.5pt;">Solde de clôture (' . $toFmt . ')</td>
            <td class="s-value neutral" style="font-size:12pt;">' . $fmt($closingBal) . '</td>
            <td colspan="3"></td>
        </tr>
    </table>
</div>

<table class="ops">
    <thead>
        <tr>
            <th style="width:17%">Date</th>
            <th style="width:16%">Catégorie</th>
            <th>Libellé</th>
            <th style="width:14%;text-align:right;">Montant (' . e($account['currency']) . ')</th>
            <th style="width:18%;text-align:right;">Solde courant</th>
        </tr>
    </thead>
    <tbody>
        ' . $rows . '
    </tbody>
</table>

</body>
</html>';
    }

    /**
     * Objectif d'épargne du compte et sa progression ; notifie le titulaire
     * la première fois que l'objectif est atteint.
     */
    private function savingsGoalFor(array $account, float $balance): ?array
    {
        if (!\App\Repositories\SavingsGoalRepository::eligible($account['type'] ?? null)) {
            return null;
        }
        $repo = new \App\Repositories\SavingsGoalRepository();
        $goal = $repo->forAccount((int) $account['id']);
        if (!$goal) {
            return ['goal' => null, 'progress' => null];
        }
        $progress = \App\Repositories\SavingsGoalRepository::progress($goal, $balance);
        if ($progress['reached'] && $repo->markReached($goal)) {
            (new \App\Repositories\NotificationRepository())->notify(
                (int) $account['user_id'], 'savings_goal_reached',
                'Objectif atteint : ' . $goal['name'],
                sprintf('Votre compte « %s » a atteint son objectif de %s %s.', $account['name'],
                    number_format((float) $goal['target_amount'], 2, ',', ' '), $account['currency']),
                '/accounts/' . (int) $account['id']
            );
        }

        return ['goal' => $goal, 'progress' => $progress];
    }

    /**
     * Données des graphiques de la page compte (90 derniers jours) :
     * solde de fin de journée et dépenses par catégorie et par jour.
     */
    private function chartData(int $accountId, float $currentBalance): array
    {
        $days  = 90;
        $start = (new \DateTimeImmutable('today'))->modify('-' . ($days - 1) . ' days');
        $net   = $this->transactionModel->dailyNetSince($accountId, $start->format('Y-m-d 00:00:00'));

        // Solde de fin du jour J = solde actuel − flux des jours postérieurs à J.
        $series = [];
        $after  = 0.0;
        for ($d = new \DateTimeImmutable('today'); $d >= $start; $d = $d->modify('-1 day')) {
            $key = $d->format('Y-m-d');
            $series[] = ['d' => $key, 'b' => round($currentBalance - $after, 2)];
            $after += $net[$key] ?? 0.0;
        }

        return [
            'balance'  => array_reverse($series),
            'expenses' => $this->transactionModel->expensesByCategorySince($accountId, $start->format('Y-m-d 00:00:00')),
        ];
    }

    /**
     * Export CSV des opérations exécutées (mêmes filtres que l'historique).
     */
    public function exportCsv(string $id)
    {
        $accountId = (int) $id;
        $userId    = $this->getCurrentUserId();
        $account   = $this->accountModel->find($accountId);

        if (!$account) {
            $this->setFlash('danger', 'Compte introuvable.');
            $this->redirect('/dashboard');
        }
        if (!($this->accountModel->isOwner($accountId, $userId)
            || $this->accountModel->hasAccess($accountId, $userId)
            || $this->isModerator())) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
        }

        $rows     = $this->transactionModel->getExecutedByAccountFiltered($accountId, $this->historyFilters());
        $currency = (string) $account['currency'];
        $filename = 'operations_' . (preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $account['name'])) ?: 'compte')
                  . '_' . date('Ymd') . '.csv';

        AuditLogRepository::log($userId, 'account.export_csv', ['account_id' => $accountId, 'rows' => count($rows)]);

        // Empêche l'interprétation d'une cellule texte comme formule par un tableur.
        $text = fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

        return response()->streamDownload(function () use ($rows, $currency, $text) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
            fputcsv($out, ['Date', "Date d'exécution", 'Type', 'Catégorie', 'Libellé', 'Montant', 'Devise'], ';', '"', '');
            foreach ($rows as $t) {
                $signed = ($t['type'] === 'income' ? 1 : -1) * (float) $t['amount'];
                fputcsv($out, [
                    date('d/m/Y H:i', strtotime($t['created_at'])),
                    !empty($t['scheduled_at']) ? date('d/m/Y H:i', strtotime($t['scheduled_at'])) : '',
                    $t['type'] === 'income' ? 'Entrée' : 'Dépense',
                    $text($t['category']),
                    $text($t['comment'] ?? ''),
                    number_format($signed, 2, ',', ''),
                    $currency,
                ], ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Filtres de l'historique des opérations, lus dans la query string.
     */
    private function historyFilters(): array
    {
        $f = [];
        foreach (['q', 'type', 'category', 'from', 'to', 'min', 'max'] as $key) {
            $value = trim((string) (request()->query($key) ?? ''));
            if ($value !== '') {
                $f[$key] = mb_substr($value, 0, 100);
            }
        }

        return $f;
    }
}
