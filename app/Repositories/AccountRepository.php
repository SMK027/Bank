<?php

declare(strict_types=1);

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class AccountRepository extends Repository
{
    protected string $table = 'accounts';

    /**
     * SELECT commun : jointure vers `event_schedules` pour exposer de façon
     * uniforme event_title / event_start_at / event_end_at (comptes non
     * événementiels ou sans event_schedule_id lié → valeurs NULL).
     */
    private const EVENT_SCHEDULE_JOIN = '
        LEFT JOIN `event_schedules` ON `event_schedules`.`id` = `accounts`.`event_schedule_id`';

    private const EVENT_SCHEDULE_SELECT = '`accounts`.*,
        `event_schedules`.`title`    AS `event_title`,
        `event_schedules`.`start_at` AS `event_start_at`,
        `event_schedules`.`end_at`   AS `event_end_at`';

    private function validateColumn(string $name): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Identifiant SQL invalide : {$name}");
        }
        return $name;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->getPdo()->prepare(
            'SELECT ' . self::EVENT_SCHEDULE_SELECT . '
             FROM `accounts`' . self::EVENT_SCHEDULE_JOIN . '
             WHERE `accounts`.`id` = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findAll(string $orderBy = 'id', string $direction = 'ASC'): array
    {
        $col = $this->validateColumn($orderBy);
        $dir = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $stmt = $this->getPdo()->query(
            'SELECT ' . self::EVENT_SCHEDULE_SELECT . '
             FROM `accounts`' . self::EVENT_SCHEDULE_JOIN . "
             ORDER BY `accounts`.`{$col}` {$dir}"
        );
        return $stmt->fetchAll();
    }

    public function findBy(array $criteria, string $orderBy = 'id', string $direction = 'ASC'): array
    {
        if (empty($criteria)) {
            return $this->findAll($orderBy, $direction);
        }

        $col = $this->validateColumn($orderBy);
        $dir = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        $conditions = [];
        $params     = [];
        foreach ($criteria as $key => $value) {
            $c = $this->validateColumn($key);
            if ($value === null) {
                $conditions[] = "`accounts`.`{$c}` IS NULL";
            } else {
                $conditions[] = "`accounts`.`{$c}` = ?";
                $params[]     = $value;
            }
        }
        $where = implode(' AND ', $conditions);

        $stmt = $this->getPdo()->prepare(
            'SELECT ' . self::EVENT_SCHEDULE_SELECT . '
             FROM `accounts`' . self::EVENT_SCHEDULE_JOIN . "
             WHERE {$where}
             ORDER BY `accounts`.`{$col}` {$dir}"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findOneBy(array $criteria): ?array
    {
        $conditions = [];
        $params     = [];
        foreach ($criteria as $key => $value) {
            $c = $this->validateColumn($key);
            if ($value === null) {
                $conditions[] = "`accounts`.`{$c}` IS NULL";
            } else {
                $conditions[] = "`accounts`.`{$c}` = ?";
                $params[]     = $value;
            }
        }
        $where = implode(' AND ', $conditions);

        $stmt = $this->getPdo()->prepare(
            'SELECT ' . self::EVENT_SCHEDULE_SELECT . '
             FROM `accounts`' . self::EVENT_SCHEDULE_JOIN . "
             WHERE {$where}
             LIMIT 1"
        );
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Types de comptes : label + droit au découvert.
     */
    public const TYPES = [
        'standard' => ['label' => 'Compte courant',       'overdraft' => true,  'cap' => false, 'interest' => false],
        'pro'      => ['label' => 'Compte professionnel', 'overdraft' => true,  'cap' => false, 'interest' => false],
        'joint'    => ['label' => 'Compte joint',         'overdraft' => true,  'cap' => false, 'interest' => false],
        'vault'    => ['label' => 'Coffre d\'entreprise',  'overdraft' => false, 'cap' => false, 'interest' => false],
        'savings'  => ['label' => 'Compte épargne',       'overdraft' => false, 'cap' => true,  'interest' => true],
        'online'   => ['label' => 'Banque en ligne',      'overdraft' => false, 'cap' => false, 'interest' => true],
        'event'    => ['label' => 'Compte événementiel',  'overdraft' => false, 'cap' => false, 'interest' => false],
        'minor'    => ['label' => 'Compte mineur',        'overdraft' => false, 'cap' => false, 'interest' => false],
        // Compte de prêt ou de crédit renouvelable : le découvert autorisé sert d'enveloppe
        // de crédit. Ouvert par la modération uniquement, virements seulement côté titulaire.
        'credit'   => ['label' => 'Compte crédit',        'overdraft' => true,  'cap' => false, 'interest' => false],
    ];

    /** Types ouverts uniquement par la modération (jamais proposés aux utilisateurs). */
    public const MODERATION_ONLY_TYPES = ['minor', 'credit'];

    /** Indique si le type est un compte crédit. */
    public static function isCreditType(string $type): bool
    {
        return $type === 'credit';
    }

    /** Retourne les types de comptes éligibles aux intérêts. */
    public static function getInterestEligibleTypes(): array
    {
        return array_keys(array_filter(
            self::TYPES,
            fn(array $def) => $def['interest'] ?? false
        ));
    }

    /** Indique si un type de compte peut recevoir des intérêts. */
    public static function typeHasInterest(string $type): bool
    {
        return (bool) (self::TYPES[$type]['interest'] ?? false);
    }

    /**
     * Types créables par un mineur via le formulaire standard.
     * Le type 'minor' est réservé à la modération uniquement.
     */
    public const MINOR_ALLOWED_TYPES = ['savings'];

    /**
     * Types créables par un professionnel vérifié.
     * Les professionnels ne peuvent créer que des comptes pro ou épargne.
     */
    public const PRO_ALLOWED_TYPES = ['pro', 'savings', 'vault', 'event'];

    /** Devises proposées à l'ouverture d'un compte. */
    public const CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'CAD', 'JPY', 'XOF', 'MAD'];

    /** Longueur maximale du nom d'un compte. */
    public const NAME_MAX_LENGTH = 100;

    /**
     * Valide le nom et la devise saisis pour un compte.
     * Retourne un message d'erreur, ou null si la saisie est valide.
     */
    public static function validateNameAndCurrency(string $name, string $currency): ?string
    {
        if (trim($name) === '' || $currency === '') {
            return 'Le nom et la devise sont requis.';
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            return sprintf('Le nom du compte ne doit pas dépasser %d caractères.', self::NAME_MAX_LENGTH);
        }
        if (!in_array($currency, self::CURRENCIES, true)) {
            return 'Devise non prise en charge.';
        }
        return null;
    }

    /**
     * Retourne les types de comptes créables via le formulaire standard.
     * - Mineur : épargne uniquement.
     * - Professionnel : pro + épargne uniquement.
     * - Adulte standard : tout sauf 'minor' et 'pro'.
     */
    public static function getAllowedTypes(bool $isMinor, bool $isProfessional = false): array
    {
        if ($isMinor) {
            return array_filter(
                self::TYPES,
                fn(string $key) => in_array($key, self::MINOR_ALLOWED_TYPES, true),
                ARRAY_FILTER_USE_KEY
            );
        }
        if ($isProfessional) {
            return array_filter(
                self::TYPES,
                fn(string $key) => in_array($key, self::PRO_ALLOWED_TYPES, true),
                ARRAY_FILTER_USE_KEY
            );
        }
        // Adultes non-pros : tous les types sauf ceux réservés à la modération et 'pro'
        return array_filter(
            self::TYPES,
            fn(string $key) => !in_array($key, self::MODERATION_ONLY_TYPES, true) && $key !== 'pro',
            ARRAY_FILTER_USE_KEY
        );
    }

    public static function isEventType(string $type): bool
    {
        return $type === 'event';
    }

    /**
     * Les comptes événementiels ne sont opérationnels que durant leur fenêtre.
     */
    public static function isOperationalNow(array $account, ?int $atTimestamp = null): bool
    {
        $type = (string) ($account['type'] ?? '');
        if (!self::isEventType($type)) {
            return true;
        }

        $at = $atTimestamp ?? time();
        $start = !empty($account['event_start_at']) ? strtotime((string) $account['event_start_at']) : null;
        $end   = !empty($account['event_end_at']) ? strtotime((string) $account['event_end_at']) : null;

        if ($start === null || $end === null) {
            return false;
        }

        return $at >= $start && $at <= $end;
    }

    public static function operationBlockedReason(array $account): ?string
    {
        if (self::isOperationalNow($account)) {
            return null;
        }

        if (!self::isEventType((string) ($account['type'] ?? ''))) {
            return null;
        }

        $startRaw = $account['event_start_at'] ?? null;
        $endRaw   = $account['event_end_at'] ?? null;

        if ($startRaw && strtotime((string) $startRaw) > time()) {
            return 'Les opérations sur ce compte événementiel ne sont pas encore ouvertes.';
        }

        if ($endRaw) {
            return 'Cet événement est terminé depuis le ' . (new \DateTime((string) $endRaw))->format('d/m/Y à H\hi') . '. Les opérations sont définitivement bloquées.';
        }

        return 'Les opérations sur ce compte événementiel sont bloquées hors période.';
    }

    /**
     * Indique si le compte est réservé exclusivement aux utilisateurs majeurs :
     * - compte courant (standard)
     * - compte professionnel (pro)
     * - compte joint avec découvert autorisé (overdraft > 0)
     * Les mineurs ne peuvent y être ajoutés qu'à la main par un modérateur.
     */
    public static function isAdultOnlyAccount(array $account): bool
    {
        $type = $account['type'] ?? '';
        if (in_array($type, ['pro', 'standard', 'vault', 'credit'], true)) {
            return true;
        }
        if ($type === 'joint' && (float) ($account['overdraft'] ?? 0) > 0.0) {
            return true;
        }
        return false;
    }

    public static function typeAllowsOverdraft(string $type): bool
    {
        return self::TYPES[$type]['overdraft'] ?? true;
    }

    public static function typeHasCap(string $type): bool
    {
        return (bool) (self::TYPES[$type]['cap'] ?? false);
    }

    /** Types de comptes éligibles au débit différé (comptes majeurs, hors épargne). */
    public static function typeAllowsDeferredDebit(string $type): bool
    {
        return in_array($type, ['standard', 'pro', 'joint', 'online'], true);
    }

    /**
     * Indique si un type de compte peut être associé à une carte bancaire.
     * Les comptes d'épargne sont exclus.
     */
    public static function manualOperationsAllowed(string $type): bool
    {
        return !self::isEventType($type);
    }

    /**
     * Indique si le titulaire peut saisir des opérations manuelles (débit/crédit).
     * Le compte crédit ne fonctionne que par virements ; la modération garde la main.
     */
    public static function userManualOperationsAllowed(string $type): bool
    {
        return self::manualOperationsAllowed($type) && !self::isCreditType($type);
    }

    public static function typeAllowsCard(string $type): bool
    {
        return !in_array($type, ['savings', 'vault', 'event', 'credit'], true);
    }

    public static function typeAllowsBudget(string $type): bool
    {
        return !in_array($type, ['event', 'credit'], true);
    }

    // ── Suspension TPE d'un compte professionnel ─────────────────────────────

    /**
     * Vérifie si le compte est suspendu du TPE.
     * Accepte un tableau `account` (résultat de `find()`). Tient compte
     * de la réactivation automatique par `pos_suspended_until`.
     */
    public static function isPosSuspended(array $account): bool
    {
        if (empty($account['pos_suspended_at'])) {
            return false;
        }
        // Réactivation automatique transparente
        if (!empty($account['pos_suspended_until'])
            && strtotime((string) $account['pos_suspended_until']) <= time()
        ) {
            return false;
        }
        return true;
    }

    /**
     * Suspend l'accès au TPE pour ce compte.
     *
     * @param int         $accountId
     * @param int         $moderatorId
     * @param string      $reason       Motif obligatoire (≤ 500 car.).
     * @param string|null $until        Datetime SQL ou null (durée indéterminée).
     */
    public function suspendPos(int $accountId, int $moderatorId, string $reason, ?string $until = null): bool
    {
        $pdo  = DB::connection()->getPdo();
        $stmt = $pdo->prepare(
            'UPDATE accounts
                SET pos_suspended_at    = ?,
                    pos_suspended_until = ?,
                    pos_suspended_by    = ?,
                    pos_suspend_reason  = ?
              WHERE id = ?'
        );
        return (bool) $stmt->execute([
            date('Y-m-d H:i:s'),
            $until,
            $moderatorId,
            mb_substr($reason, 0, 500),
            $accountId,
        ]);
    }

    /** Réactive l'accès au TPE pour ce compte. */
    public function resumePos(int $accountId, int $moderatorId): bool
    {
        $pdo  = DB::connection()->getPdo();
        $stmt = $pdo->prepare(
            "UPDATE accounts
                SET pos_suspended_at    = NULL,
                    pos_suspended_until = NULL,
                    pos_suspended_by    = ?,
                    pos_suspend_reason  = ''
              WHERE id = ?"
        );
        return (bool) $stmt->execute([$moderatorId, $accountId]);
    }

    /**
     * Retourne les comptes professionnels dont le TPE est actuellement suspendu
     * (hors expirations dépassées), enrichis des infos utilisateur.
     */
    public function getPosSuspendedAccounts(): array
    {
        $pdo  = DB::connection()->getPdo();
        $stmt = $pdo->query(
            "SELECT a.*, u.username, u.email
               FROM accounts a
               JOIN users u ON u.id = a.user_id
              WHERE a.type = 'pro'
                AND a.pos_suspended_at IS NOT NULL
                AND (a.pos_suspended_until IS NULL
                     OR a.pos_suspended_until > NOW())
              ORDER BY a.pos_suspended_at DESC"
        );
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }


    /**
     * Indique si une opération vient de faire franchir le seuil d'alerte à la baisse.
     * Retourne true uniquement si le solde était >= seuil avant et < seuil après l'opération.
     */
    public static function crossedAlertThreshold(array $account, float $balanceBefore, float $balanceAfter): bool
    {
        if (($account['balance_alert_threshold'] ?? null) === null) {
            return false;
        }
        $threshold = (float) $account['balance_alert_threshold'];
        return $balanceBefore >= $threshold && $balanceAfter < $threshold;
    }

    public function createAccount(
        int $userId,
        string $name,
        string $currency,
        float $overdraft = 0.0,
        string $type = 'standard',
        ?float $cap = null,
        bool $internal = false,
        ?int $eventScheduleId = null
    ): int
    {
        if (!self::typeAllowsOverdraft($type)) {
            $overdraft = 0.0;
        }
        if (!self::typeHasCap($type)) {
            $cap = null;
        }
        $row = [
            'user_id'   => $userId,
            'name'      => $name,
            'currency'  => $currency,
            'overdraft' => $overdraft,
            'type'      => $type,
            'cap'       => $cap,
            'internal'  => $internal ? 1 : 0,
        ];

        if ($eventScheduleId !== null && self::isEventType($type)) {
            $row['event_schedule_id'] = $eventScheduleId;
        }

        $accountId = $this->create($row);
        if (self::isEventType($type)) {
            $this->update($accountId, ['event_overdraft_limit' => 0.0]);
            $transaction = new TransactionRepository();
            $transaction->addTransaction(
                $accountId,
                'income',
                500.0,
                'Vente',
                'Versement d’ouverture du compte événementiel',
                $userId,
                null
            );
        }

        return $accountId;
    }

    /**
     * Indique si un compte est un compte interne de modération (test).
     * Les comptes internes ne peuvent pas être partagés aux utilisateurs normaux.
     */
    public static function isInternal(array $account): bool
    {
        return !empty($account['internal']);
    }

    public function getByUser(int $userId): array
    {
        return $this->findBy(['user_id' => (string) $userId]);
    }

    public function getBalance(int $accountId): float
    {
        // Agrégat SQL (au lieu de charger toutes les opérations en mémoire) ;
        // une opération programmée n'est comptée qu'une fois sa date passée.
        $stmt = $this->getPdo()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END), 0)
             FROM transactions
             WHERE account_id = ? AND (scheduled_at IS NULL OR scheduled_at <= ?)"
        );
        $stmt->execute([$accountId, date('Y-m-d H:i:s')]);
        return (float) $stmt->fetchColumn();
    }

    public function getFutureBalance(int $accountId): float
    {
        // Toutes les opérations, programmées comprises (agrégat SQL)
        $stmt = $this->getPdo()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END), 0)
             FROM transactions WHERE account_id = ?"
        );
        $stmt->execute([$accountId]);
        $balance = (float) $stmt->fetchColumn();

        // Déduire les prélèvements planifiés non encore exécutés
        $directDebitModel = new DirectDebitRepository();
        $upcomingDebits = $directDebitModel->findBy(
            ['to_account_id' => $accountId, 'status' => DirectDebitRepository::STATUS_SCHEDULED]
        );
        foreach ($upcomingDebits as $d) {
            $balance -= (float) $d['amount'];
        }

        // Ajouter les prélèvements planifiés où ce compte est émetteur (il sera crédité)
        $upcomingCredits = $directDebitModel->findBy(
            ['from_account_id' => $accountId, 'status' => DirectDebitRepository::STATUS_SCHEDULED]
        );
        foreach ($upcomingCredits as $d) {
            $balance += (float) $d['amount'];
        }

        // Mandats actifs (compte débité ou émetteur) avec prochaine exécution dans le mois en cours
        $mandateModel = new MandateRepository();
        $monthStart   = date('Y-m-01 00:00:00');
        $monthEnd     = date('Y-m-t 23:59:59');
        foreach ($mandateModel->getUpcomingByAccount($accountId) as $m) {
            $next = $m['next_execution_at'] ?? null;
            if (!$next || $next < $monthStart || $next > $monthEnd) {
                continue;
            }
            if ((int) $m['recipient_account_id'] === $accountId) {
                $balance -= (float) $m['amount'];
            } elseif ((int) ($m['emitter_account_id'] ?? 0) === $accountId) {
                $balance += (float) $m['amount'];
            }
        }

        // Déduire les débits différés en attente
        $deferredDebitModel = new DeferredDebitRepository();
        $balance -= $deferredDebitModel->getPendingTotalByAccount($accountId);

        // Déduire les échéances de crédit en attente exigibles d'ici la fin du mois
        // en cours (les échéances en retard restent comptées) : les échéances
        // ultérieures fausseraient le solde réellement disponible.
        $installmentModel      = new LoanInstallmentRepository();
        $upcomingInstallments  = $installmentModel->getUpcomingByAccount($accountId);
        $monthEndDate          = date('Y-m-t');
        foreach ($upcomingInstallments as $inst) {
            if (substr((string) $inst['due_date'], 0, 10) > $monthEndDate) {
                continue;
            }
            $balance -= (float) $inst['amount'];
        }

        return $balance;
    }

    /**
     * Calcule en batch les soldes courant et "à venir" de plusieurs comptes.
     *
     * Effectue un nombre constant de requêtes (5) quelle que soit la cardinalité
     * de $accountIds, contrairement à des appels individuels à getBalance() /
     * getFutureBalance() qui produisent un comportement N+1 sur le dashboard.
     *
     * @param int[] $accountIds
     * @return array<int, array{balance: float, future_balance: float}>
     */
    public function getBalancesBatch(array $accountIds): array
    {
        $result = [];
        foreach ($accountIds as $id) {
            // pending_debits : total des opérations débitrices à venir (positif),
            // sans les crédits attendus.
            $result[(int) $id] = ['balance' => 0.0, 'future_balance' => 0.0, 'pending_debits' => 0.0];
        }
        if (empty($result)) {
            return $result;
        }

        $ids          = array_keys($result);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo          = $this->getPdo();
        $now          = date('Y-m-d H:i:s');
        $monthStart   = date('Y-m-01 00:00:00');
        $monthEnd     = date('Y-m-t 23:59:59');

        // 1. Transactions : solde courant (non planifiées) + base du solde à venir
        $stmt = $pdo->prepare(
            "SELECT account_id,
                    SUM(CASE WHEN (scheduled_at IS NULL OR scheduled_at <= ?)
                             THEN CASE WHEN type = 'income' THEN amount ELSE -amount END
                             ELSE 0 END) AS current_balance,
                    SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) AS total_balance,
                    SUM(CASE WHEN type = 'expense' AND scheduled_at > ? THEN amount ELSE 0 END) AS pending_expenses
               FROM transactions
              WHERE account_id IN ($placeholders)
              GROUP BY account_id"
        );
        $stmt->execute(array_merge([$now, $now], $ids));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $aid = (int) $row['account_id'];
            $result[$aid]['balance']        = (float) $row['current_balance'];
            $result[$aid]['future_balance'] = (float) $row['total_balance'];
            $result[$aid]['pending_debits'] = (float) $row['pending_expenses'];
        }

        // 2. Prélèvements (direct debits) planifiés : compte cible débité
        $stmt = $pdo->prepare(
            "SELECT to_account_id AS aid, SUM(amount) AS total
               FROM direct_debits
              WHERE status = ? AND to_account_id IN ($placeholders)
              GROUP BY to_account_id"
        );
        $stmt->execute(array_merge([DirectDebitRepository::STATUS_SCHEDULED], $ids));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['aid']]['future_balance'] -= (float) $row['total'];
            $result[(int) $row['aid']]['pending_debits'] += (float) $row['total'];
        }

        // 3. Prélèvements planifiés : compte émetteur crédité
        $stmt = $pdo->prepare(
            "SELECT from_account_id AS aid, SUM(amount) AS total
               FROM direct_debits
              WHERE status = ? AND from_account_id IN ($placeholders)
              GROUP BY from_account_id"
        );
        $stmt->execute(array_merge([DirectDebitRepository::STATUS_SCHEDULED], $ids));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['aid']]['future_balance'] += (float) $row['total'];
        }

        // 4. Mandats actifs avec prochaine exécution dans le mois courant
        $stmt = $pdo->prepare(
            "SELECT emitter_account_id, recipient_account_id, amount
               FROM mandates
              WHERE status = ?
                AND next_execution_at IS NOT NULL
                AND next_execution_at BETWEEN ? AND ?
                AND (emitter_account_id IN ($placeholders) OR recipient_account_id IN ($placeholders))"
        );
        $stmt->execute(array_merge([MandateRepository::STATUS_ACTIVE, $monthStart, $monthEnd], $ids, $ids));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $amount    = (float) $row['amount'];
            $recipient = (int) $row['recipient_account_id'];
            $emitter   = (int) ($row['emitter_account_id'] ?? 0);
            if (isset($result[$recipient])) {
                $result[$recipient]['future_balance'] -= $amount;
                $result[$recipient]['pending_debits'] += $amount;
            }
            if ($emitter !== 0 && isset($result[$emitter])) {
                $result[$emitter]['future_balance'] += $amount;
            }
        }

        // 5. Débits différés en attente
        $stmt = $pdo->prepare(
            "SELECT account_id, SUM(" . DeferredDebitRepository::netDebitSql() . ") AS total
               FROM deferred_debits
              WHERE status = ? AND account_id IN ($placeholders)
              GROUP BY account_id"
        );
        $stmt->execute(array_merge([DeferredDebitRepository::STATUS_PENDING], $ids));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['account_id']]['future_balance'] -= (float) $row['total'];
            $result[(int) $row['account_id']]['pending_debits'] += (float) $row['total'];
        }

        // 6. Échéances de crédit exigibles d'ici la fin du mois en cours
        //    (crédits actifs / en cours d'approbation, retards compris)
        $stmt = $pdo->prepare(
            "SELECT l.account_id AS aid, SUM(li.amount) AS total
               FROM loan_installments li
               JOIN loans l ON l.id = li.loan_id
              WHERE li.status = ?
                AND li.due_date <= ?
                AND l.status IN (?, ?)
                AND l.account_id IN ($placeholders)
              GROUP BY l.account_id"
        );
        $stmt->execute(array_merge(
            [LoanInstallmentRepository::STATUS_PENDING, date('Y-m-t'), LoanRepository::STATUS_PENDING, LoanRepository::STATUS_ACTIVE],
            $ids
        ));
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['aid']]['future_balance'] -= (float) $row['total'];
            $result[(int) $row['aid']]['pending_debits'] += (float) $row['total'];
        }

        return $result;
    }

    public function isOwner(int $accountId, int $userId): bool
    {
        $account = $this->find($accountId);
        return $account && (int) $account['user_id'] === $userId;
    }

    /**
     * Transfère la propriété d'un compte bancaire à un nouvel utilisateur.
     * Met également à jour l'appartenance des cartes bancaires et chéquiers raccordés,
     * et révoque d'éventuels accès partagés du nouveau propriétaire sur ce compte.
     */
    public function transferOwnership(int $accountId, int $newUserId): bool
    {
        $account = $this->find($accountId);
        if (!$account) {
            return false;
        }

        $pdo = $this->getPdo();
        DB::beginTransaction();

        try {
            // Mettre à jour le propriétaire du compte
            $this->update($accountId, ['user_id' => $newUserId]);

            // Mettre à jour le propriétaire des cartes bancaires associées
            (new PaymentCardRepository())->transferAccountCards($accountId, $newUserId);

            // Mettre à jour le propriétaire des chéquiers associés
            (new CheckbookRepository())->transferAccountCheckbooks($accountId, $newUserId);

            // Supprimer d'éventuels accès partagés du nouveau propriétaire sur ce compte
            (new AccountAccessRepository())->revokeAccess($accountId, $newUserId);

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            return false;
        }
    }

    public function hasAccess(int $accountId, int $userId): bool
    {
        $account = $this->find($accountId);
        if (!$account) {
            return false;
        }
        if ((int) $account['user_id'] === $userId) {
            // Le mineur ne peut pas consulter un compte que son responsable légal a masqué
            return empty($account['hidden_from_owner']);
        }
        $accessModel = new AccountAccessRepository();
        if ($accessModel->hasValidAccess($accountId, $userId)) {
            return true;
        }
        // Responsable légal actif : accès complet, même si le compte est masqué au mineur
        $guardianshipModel = new GuardianshipRepository();
        return $guardianshipModel->isActiveGuardianOf($userId, (int) $account['user_id']);
    }

    public function isFrozen(int $accountId): bool
    {
        $account = $this->find($accountId);
        return $account !== null && !empty($account['frozen']);
    }

    public function freezeAccount(int $accountId, ?string $reason = null, ?string $frozenUntil = null, ?int $frozenBy = null): bool
    {
        return $this->update($accountId, [
            'frozen'        => 1,
            'frozen_reason' => $reason,
            'frozen_until'  => $frozenUntil,
            'frozen_by'     => $frozenBy,
        ]);
    }

    public function unfreezeAccount(int $accountId): bool
    {
        return $this->update($accountId, [
            'frozen'        => 0,
            'frozen_reason' => null,
            'frozen_until'  => null,
            'frozen_by'     => null,
        ]);
    }

    /**
     * Retourne les comptes dont le gel temporaire a expiré (frozen_until passé).
     */
    public function getAccountsToAutoUnfreeze(): array
    {
        $stmt = $this->getPdo()->prepare(
            "SELECT * FROM `accounts` WHERE frozen = 1 AND frozen_until IS NOT NULL AND frozen_until <= NOW()"
        );
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function isDisabled(int $accountId): bool
    {
        $account = $this->find($accountId);
        return $account !== null && !empty($account['disabled_at']);
    }

    public function disableAccount(int $accountId): bool
    {
        // Une désactivation (immédiate ou programmée échue) remplace toute programmation.
        return $this->update($accountId, [
            'disabled_at'          => date('Y-m-d H:i:s'),
            'scheduled_disable_at' => null,
            'scheduled_disable_by' => null,
        ]);
    }

    /**
     * Raison empêchant la désactivation d'un compte (null si elle est possible) :
     * solde négatif ou débits différés en attente d'encaissement.
     */
    public function disableBlockedReason(int $accountId): ?string
    {
        $account = $this->find($accountId);
        $balance = $this->getBalance($accountId);
        if ($balance < 0) {
            return sprintf(
                'le solde est négatif (%s %s) : le découvert doit être apuré avant la résiliation',
                number_format($balance, 2, ',', ' '),
                $account['currency'] ?? 'EUR'
            );
        }
        $pending = (new DeferredDebitRepository())->getPendingByAccount($accountId);
        if (!empty($pending)) {
            return sprintf('%d opération(s) à débit différé sont en attente d\'encaissement', count($pending));
        }
        return null;
    }

    /** Programme la désactivation d'un compte à une date (Y-m-d). */
    public function scheduleDisable(int $accountId, string $date, int $byUserId): bool
    {
        return $this->update($accountId, [
            'scheduled_disable_at' => $date,
            'scheduled_disable_by' => $byUserId,
        ]);
    }

    /** Annule une résiliation programmée. */
    public function cancelScheduledDisable(int $accountId): bool
    {
        return $this->update($accountId, ['scheduled_disable_at' => null, 'scheduled_disable_by' => null]);
    }

    /**
     * Comptes actifs dont la désactivation programmée est échue.
     */
    public function getDueScheduledDisables(): array
    {
        $stmt = $this->getPdo()->prepare(
            'SELECT * FROM `accounts`
              WHERE `disabled_at` IS NULL AND `scheduled_disable_at` IS NOT NULL AND `scheduled_disable_at` <= ?'
        );
        $stmt->execute([date('Y-m-d')]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Réactive un compte désactivé (annule la résiliation). Les comptes
     * événementiels ne sont jamais reconductibles : une fois désactivés
     * (manuellement ou automatiquement à la fin de l'événement), ils ne
     * peuvent plus être réactivés et attendent la purge du cron mensuel.
     */
    public function enableAccount(int $accountId): bool
    {
        $account = $this->find($accountId);
        if ($account !== null && self::isEventType((string) ($account['type'] ?? ''))) {
            return false;
        }

        return $this->update($accountId, ['disabled_at' => null]);
    }

    /**
     * Comptes événementiels non internes dont l'événement lié est terminé et
     * qui ne sont pas encore désactivés : à clôturer automatiquement
     * (résiliation irréversible), avant suppression définitive par le cron
     * mensuel des comptes en résiliation.
     */
    public function getExpiredEventAccountsToClose(): array
    {
        // Comparaison via l'heure PHP courante (fuseau applicatif, ex. Europe/Paris)
        // plutôt que NOW() SQL (fuseau serveur DB, potentiellement différent) —
        // pour rester cohérent avec AccountRepository::isOperationalNow() qui détermine déjà
        // si un compte événementiel est hors période côté application.
        $stmt = $this->getPdo()->prepare(
            "SELECT `accounts`.*
               FROM `accounts`
               JOIN `event_schedules` ON `event_schedules`.`id` = `accounts`.`event_schedule_id`
              WHERE `accounts`.`type` = 'event'
                AND `accounts`.`internal` = 0
                AND `accounts`.`disabled_at` IS NULL
                AND `event_schedules`.`end_at` < ?"
        );
        $stmt->execute([date('Y-m-d H:i:s')]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Retourne les comptes éligibles à la clôture définitive :
     * disabled_at IS NOT NULL ET disabled_at < premier jour du mois courant.
     *
     * Si $force = true, retourne tous les comptes avec disabled_at IS NOT NULL,
     * sans contrainte de date (suppression forcée avant la fin du mois).
     */
    public function getEligibleForClosure(bool $force = false): array
    {
        if ($force) {
            $stmt = $this->getPdo()->query(
                'SELECT * FROM `accounts` WHERE `disabled_at` IS NOT NULL'
            );
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }
        $firstOfMonth = date('Y-m-01 00:00:00');
        $stmt = $this->getPdo()->prepare(
            'SELECT * FROM `accounts` WHERE `disabled_at` IS NOT NULL AND `disabled_at` < ?'
        );
        $stmt->execute([$firstOfMonth]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Compte les comptes actuellement désactivés (en attente de clôture définitive).
     */
    public function countDisabled(): int
    {
        $stmt = $this->getPdo()->query(
            'SELECT COUNT(*) FROM `accounts` WHERE `disabled_at` IS NOT NULL'
        );
        return (int) $stmt->fetchColumn();
    }

    public function getAccessibleAccounts(int $userId): array
    {
        // Comptes masqués par un responsable légal : invisibles pour le mineur propriétaire
        $ownAccounts = array_values(array_filter(
            $this->getByUser($userId),
            fn($a) => empty($a['hidden_from_owner'])
        ));

        $accessModel = new AccountAccessRepository();
        $sharedAccesses = $accessModel->getValidAccessesForUser($userId);

        $sharedAccounts = [];
        foreach ($sharedAccesses as $access) {
            $account = $this->find((int) $access['account_id']);
            if ($account) {
                $account['_shared'] = true;
                $account['_access_type'] = $access['type'];
                $account['_access_expires'] = $access['expires_at'] ?? null;
                $sharedAccounts[] = $account;
            }
        }

        // Ajouter les comptes des mineurs dont l'utilisateur est responsable légal actif
        $guardianshipModel = new GuardianshipRepository();
        $minorLinks        = $guardianshipModel->getMinorsOf($userId);
        $userModel         = new UserRepository();
        foreach ($minorLinks as $link) {
            $minorUser = $userModel->find((int) $link['minor_user_id']);
            if (!$minorUser || !UserRepository::isMinorFromDate($minorUser['birth_date'] ?? null)) {
                continue; // Le mineur est devenu majeur : procuration expirée
            }
            $minorAccounts = $this->getByUser((int) $link['minor_user_id']);
            foreach ($minorAccounts as $account) {
                // Éviter les doublons (ex. partagé ET tuteur)
                $alreadyIncluded = false;
                foreach ($sharedAccounts as $sa) {
                    if ((int) $sa['id'] === (int) $account['id']) {
                        $alreadyIncluded = true;
                        break;
                    }
                }
                if (!$alreadyIncluded) {
                    $account['_shared']         = true;
                    $account['_access_type']    = 'guardian';
                    $account['_access_expires'] = null;
                    $account['_minor_username'] = $minorUser['username'];
                    $sharedAccounts[]           = $account;
                }
            }
        }

        return ['own' => $ownAccounts, 'shared' => $sharedAccounts];
    }

    /**
     * Recherche de comptes par nom de compte ou nom d'utilisateur (pour l'autocomplete).
     */
    public function searchByQuery(string $q, int $limit = 15, ?string $type = null): array
    {
        $term   = '%' . $q . '%';
        $sql    = 'SELECT a.id, a.name, a.currency, a.type,
                          u.username, u.email, u.company_name, u.siret
                   FROM accounts a
                   LEFT JOIN users u ON u.id = a.user_id
                   WHERE (
                       a.name         LIKE ?
                    OR u.username     LIKE ?
                    OR u.email        LIKE ?
                    OR u.company_name LIKE ?
                    OR u.siret        LIKE ?
                   )';
        $params = [$term, $term, $term, $term, $term];

        if ($type !== null) {
            if ($type === 'pro') {
                // Inclut les comptes de type pro ET tous les comptes
                // appartenant à un utilisateur professionnel vérifié.
                $sql .= ' AND (a.type = ? OR u.is_professional = 1)';
            } else {
                $sql .= ' AND a.type = ?';
            }
            $params[] = $type;
        }

        $sql .= ' ORDER BY a.name ASC LIMIT ' . (int) $limit;
        $stmt = $this->getPdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
