<?php

declare(strict_types=1);

namespace App\Repositories;


class DeferredDebitRepository extends Repository
{
    protected string $table = 'deferred_debits';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_EXECUTED  = 'executed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Natures d'opération : les achats et frais débitent, les avoirs créditent. */
    public const KIND_PURCHASE = 'purchase';
    public const KIND_FEE      = 'fee';
    public const KIND_REFUND   = 'refund';

    public const KINDS = [
        self::KIND_PURCHASE => 'Achat',
        self::KIND_FEE      => 'Frais bancaires',
        self::KIND_REFUND   => 'Avoir / remboursement',
    ];

    public static function isValidKind(string $kind): bool
    {
        return array_key_exists($kind, self::KINDS);
    }

    /**
     * Catégories proposées selon la nature : dépenses pour un achat, dépenses et
     * catégories de modération pour des frais, entrées pour un avoir.
     *
     * @return array<string, string>
     */
    public static function categoriesForKind(string $kind): array
    {
        return match ($kind) {
            self::KIND_FEE    => TransactionRepository::MODERATION_CATEGORIES + TransactionRepository::EXPENSE_CATEGORIES,
            self::KIND_REFUND => TransactionRepository::INCOME_CATEGORIES,
            default           => TransactionRepository::EXPENSE_CATEGORIES,
        };
    }

    public static function isCredit(array $dd): bool
    {
        return ($dd['kind'] ?? self::KIND_PURCHASE) === self::KIND_REFUND;
    }

    /** Montant signé : négatif pour un débit, positif pour un avoir. */
    public static function signedAmount(array $dd): float
    {
        $amount = (float) $dd['amount'];
        return self::isCredit($dd) ? $amount : -$amount;
    }

    /** Expression SQL du montant net à débiter (les avoirs viennent en déduction). */
    public static function netDebitSql(string $alias = ''): string
    {
        $p = $alias !== '' ? $alias . '.' : '';
        return "CASE WHEN {$p}kind = '" . self::KIND_REFUND . "' THEN -{$p}amount ELSE {$p}amount END";
    }

    public function createDeferredDebit(
        int $accountId,
        int $userId,
        float $amount,
        string $category,
        string $comment,
        string $operationDate,
        string $periodEndDate,
        ?int $cardId = null,
        string $kind = self::KIND_PURCHASE
    ): int {
        $row = [
            'account_id'      => $accountId,
            'user_id'         => $userId,
            'amount'          => $amount,
            'kind'            => $kind,
            'category'        => $category,
            'comment'         => $comment,
            'operation_date'  => $operationDate,
            'period_end_date' => $periodEndDate,
            'status'          => self::STATUS_PENDING,
        ];
        if ($cardId !== null) {
            $row['card_id'] = $cardId;
        }
        return $this->create($row);
    }

    /**
     * Opérations en attente pour un compte, les plus récentes en premier.
     */
    public function getPendingByAccount(int $accountId): array
    {
        $stmt = $this->getPdo()->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE account_id = :account_id AND status = :status
             ORDER BY operation_date DESC, id DESC"
        );
        $stmt->execute(['account_id' => $accountId, 'status' => self::STATUS_PENDING]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Total net à débiter en attente pour un compte (avoirs déduits).
     */
    public function getPendingTotalByAccount(int $accountId): float
    {
        $net  = self::netDebitSql();
        $stmt = $this->getPdo()->prepare(
            "SELECT COALESCE(SUM({$net}), 0) FROM `{$this->table}`
             WHERE account_id = :account_id AND status = :status"
        );
        $stmt->execute(['account_id' => $accountId, 'status' => self::STATUS_PENDING]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * Toutes les opérations en attente dont la période est échue (à exécuter par le cron).
     */
    public function getDue(): array
    {
        $stmt = $this->getPdo()->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE status = :status AND period_end_date <= CURDATE()
             ORDER BY period_end_date ASC, (kind = 'refund') DESC, operation_date ASC"
        );
        $stmt->execute(['status' => self::STATUS_PENDING]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Nombre d'opérations en attente dont la période est échue.
     */
    public function countDue(): int
    {
        $stmt = $this->getPdo()->prepare(
            "SELECT COUNT(*) FROM `{$this->table}`
             WHERE status = :status AND period_end_date <= CURDATE()"
        );
        $stmt->execute(['status' => self::STATUS_PENDING]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Débits différés rattachés à une même opération de relevé.
     */
    public function getByTransactionId(int $transactionId): array
    {
        return $this->findBy(['transaction_id' => $transactionId]);
    }

    public function markExecuted(int $id, ?int $transactionId): bool
    {
        return $this->update($id, [
            'status'         => self::STATUS_EXECUTED,
            'transaction_id' => $transactionId,
            'executed_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public function cancel(int $id): bool
    {
        return $this->update($id, ['status' => self::STATUS_CANCELLED]);
    }

    /**
     * Débits différés exécutés récemment pour un compte (< $days jours).
     */
    public function getRecentlyExecutedByAccount(int $accountId, int $days = 7): array
    {
        $stmt = $this->getPdo()->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE account_id = :account_id AND status = :status
               AND executed_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
             ORDER BY executed_at DESC"
        );
        $stmt->execute([
            'account_id' => $accountId,
            'status'     => self::STATUS_EXECUTED,
            'days'       => $days,
        ]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Tous les débits différés exécutés pour un compte (pour modérateurs).
     */
    public function getExecutedByAccount(int $accountId): array
    {
        return $this->findBy(
            ['account_id' => $accountId, 'status' => self::STATUS_EXECUTED],
            'executed_at',
            'DESC'
        );
    }

    /**
     * Retourne le sous-ensemble des IDs de transactions donnés qui sont liés
     * à un débit différé exécuté (champ transaction_id).
     * Utilisé pour bloquer la suppression par les utilisateurs normaux.
     *
     * @param  int[] $txIds
     * @return int[]
     */
    public function getExecutedTransactionIds(array $txIds): array
    {
        if (empty($txIds)) {
            return [];
        }
        $ids = array_values(array_map('intval', $txIds));
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->getPdo()->prepare(
            "SELECT transaction_id FROM `{$this->table}`
             WHERE status = ? AND transaction_id IN ($ph)"
        );
        $stmt->execute(array_merge([self::STATUS_EXECUTED], $ids));
        return array_map('intval', array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'transaction_id'));
    }
}
