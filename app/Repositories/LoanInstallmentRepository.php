<?php

declare(strict_types=1);

namespace App\Repositories;


/**
 * Échéance d'un crédit.
 *
 * Chaque ligne représente une mensualité planifiée par la modération.
 * À la date d'échéance, le compte est débité du montant de la mensualité.
 */
class LoanInstallmentRepository extends Repository
{
    protected string $table      = 'loan_installments';
    protected bool   $hasUpdatedAt = false;

    public const STATUS_PENDING   = 'pending';
    public const STATUS_PAID      = 'paid';
    public const STATUS_FAILED    = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED  = 'refunded';

    public const STATUS_LABELS = [
        self::STATUS_PENDING   => 'En attente',
        self::STATUS_PAID      => 'Payée',
        self::STATUS_FAILED    => 'Échouée',
        self::STATUS_CANCELLED => 'Annulée',
        self::STATUS_REFUNDED  => 'Paiement reversé',
    ];

    public const STATUS_BADGE = [
        self::STATUS_PENDING   => 'badge-warning',
        self::STATUS_PAID      => 'badge-success',
        self::STATUS_FAILED    => 'badge-danger',
        self::STATUS_CANCELLED => 'badge-secondary',
        self::STATUS_REFUNDED  => 'badge-info',
    ];

    // ── Lecture ──────────────────────────────────────────────────────────────

    /**
     * Retourne toutes les échéances d'un crédit, ordonnées par date.
     */
    public function getByLoan(int $loanId): array
    {
        return $this->findBy(['loan_id' => $loanId], 'due_date', 'ASC');
    }

    /**
     * Retourne les échéances en attente dont la date est échue.
     */
    public function getDue(): array
    {
        $today = date('Y-m-d');
        // Les crédits dont le compte de prélèvement a été supprimé (account_id IS NULL)
        // sont exclus tant qu'un nouveau compte ne leur a pas été réaffecté par la modération.
        $stmt  = $this->getPdo()->prepare(
            'SELECT li.*, l.account_id, l.user_id, l.amount AS loan_amount,
                    l.amount_repaid, a.currency, a.name AS account_name
             FROM `loan_installments` li
             JOIN `loans`    l ON l.id = li.loan_id
             JOIN `accounts` a ON a.id = l.account_id
             WHERE li.status = ?
               AND li.due_date <= ?
               AND l.status = ?
               AND l.account_id IS NOT NULL'
        );
        $stmt->execute([self::STATUS_PENDING, $today, LoanRepository::STATUS_ACTIVE]);
        return $stmt->fetchAll();
    }

    /**
     * Retourne les échéances à venir (pending) pour un compte donné, triées par date.
     */
    public function getUpcomingByAccount(int $accountId): array
    {
        $stmt = $this->getPdo()->prepare(
            'SELECT li.*, l.loan_type, l.annual_rate, l.user_id AS loan_user_id
             FROM `loan_installments` li
             JOIN `loans` l ON l.id = li.loan_id
             WHERE li.status = ?
               AND l.account_id = ?
               AND l.status IN (?, ?)
             ORDER BY li.due_date ASC'
        );
        $stmt->execute([
            self::STATUS_PENDING,
            $accountId,
            LoanRepository::STATUS_PENDING,
            LoanRepository::STATUS_ACTIVE,
        ]);
        return $stmt->fetchAll();
    }

    // ── Écriture ──────────────────────────────────────────────────────────────

    /**
     * Ajoute une échéance à un crédit avec décomposition capital/intérêts.
     *
     * @param float $principal  Part capital de la mensualité
     * @param float $interest   Part intérêts (calculée sur le capital restant)
     */
    public function addInstallment(int $loanId, string $dueDate, float $principal, float $interest): int
    {
        return $this->create([
            'loan_id'   => $loanId,
            'due_date'  => $dueDate,
            'amount'    => round($principal + $interest, 2),
            'principal' => $principal,
            'interest'  => $interest,
            'status'    => self::STATUS_PENDING,
        ]);
    }

    /** Fréquences proposées pour la création d'échéances en série : clé => [libellé, mois, jours]. */
    public const FREQUENCIES = [
        'weekly'     => ['Hebdomadaire', 0, 7],
        'biweekly'   => ['Toutes les 2 semaines', 0, 14],
        'monthly'    => ['Mensuelle', 1, 0],
        'quarterly'  => ['Trimestrielle', 3, 0],
        'semiannual' => ['Semestrielle', 6, 0],
        'annual'     => ['Annuelle', 12, 0],
    ];

    /** Nombre maximal d'échéances créées en une fois. */
    public const MAX_SERIES = 360;

    /**
     * Date de la n-ième occurrence (n = 0 pour la date de départ) d'une série.
     * Les fréquences mensuelles partent toujours de la date de départ et se calent
     * sur le dernier jour du mois si besoin (31/01 → 28/02 → 31/03…).
     */
    public static function nthDate(string $startDate, string $frequency, int $n): string
    {
        [, $months, $days] = self::FREQUENCIES[$frequency];
        $start = new \DateTimeImmutable($startDate);
        if ($months === 0) {
            return $start->modify('+' . ($days * $n) . ' days')->format('Y-m-d');
        }
        $firstOfMonth = $start->modify('first day of this month')->modify('+' . ($months * $n) . ' months');
        $day          = min((int) $start->format('d'), (int) $firstOfMonth->format('t'));
        return $firstOfMonth->setDate((int) $firstOfMonth->format('Y'), (int) $firstOfMonth->format('m'), $day)->format('Y-m-d');
    }

    /**
     * Prépare une série d'échéances de même montant total (capital + intérêts, taux
     * forfaitaire comme pour un ajout unitaire), sans rien écrire.
     *
     * Avec $count = null, la série se poursuit jusqu'à épuisement du capital restant à
     * planifier, la dernière échéance étant réduite au reliquat. Avec un $count donné,
     * la série est refusée (null) si elle dépasse ce capital.
     *
     * @return array<int, array{due_date:string, principal:float, interest:float}>|null
     */
    public static function planSeries(
        string $startDate,
        string $frequency,
        float $amount,
        ?int $count,
        float $annualRate,
        float $schedulablePrincipal
    ): ?array {
        $rate      = $annualRate / 100.0;
        $principal = round($amount / (1 + $rate), 2);
        if ($principal <= 0 || $schedulablePrincipal <= 0) {
            return null;
        }

        $plan      = [];
        $remaining = round($schedulablePrincipal, 2);
        $max       = $count ?? self::MAX_SERIES;
        for ($i = 0; $i < $max && $remaining > 0.005; $i++) {
            $p = $principal;
            if ($p > $remaining + 0.005) {
                if ($count !== null) {
                    return null; // dépasse le capital restant à planifier
                }
                $p = $remaining;
            }
            $interest = $p === $principal ? round($amount - $principal, 2) : round($p * $rate, 2);
            $plan[]    = ['due_date' => self::nthDate($startDate, $frequency, $i), 'principal' => $p, 'interest' => $interest];
            $remaining = round($remaining - $p, 2);
        }
        if ($count !== null && count($plan) < $count) {
            return null; // capital épuisé avant la fin de la série
        }
        return $plan;
    }

    /**
     * Enregistre une série préparée par planSeries() dans une seule transaction.
     *
     * @param array<int, array{due_date:string, principal:float, interest:float}> $plan
     * @return int[] IDs créés
     */
    public function addSeries(int $loanId, array $plan): array
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($loanId, $plan) {
            $ids = [];
            foreach ($plan as $row) {
                $ids[] = $this->addInstallment($loanId, $row['due_date'], $row['principal'], $row['interest']);
            }
            return $ids;
        });
    }

    /**
     * Recalcule les intérêts de toutes les mensualités en attente suite à un changement de taux.
     *
     * Parcourt les mensualités dans l'ordre chronologique. Pour chacune, l'intérêt
     * est recalculé sur le capital restant (encours progressivement réduit par chaque principal).
     *
     * @param int   $loanId              ID du crédit
     * @param float $annualRate          Nouveau taux annuel (%)
     * @return int  Nombre de mensualités recalculées
     */
    public function recalculateInterestForPending(int $loanId, float $annualRate): int
    {
        $pending = $this->findBy(['loan_id' => $loanId, 'status' => self::STATUS_PENDING], 'due_date', 'ASC');
        $rate    = $annualRate / 100.0;
        $count   = 0;

        foreach ($pending as $inst) {
            $principal = (float) $inst['principal'];
            $interest  = round($principal * $rate, 2);
            $amount    = round($principal + $interest, 2);
            $this->update((int) $inst['id'], [
                'interest' => $interest,
                'amount'   => $amount,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * Marque une échéance comme payée.
     */
    public function markPaid(int $id, int $transactionId): bool
    {
        return $this->update($id, [
            'status'         => self::STATUS_PAID,
            'paid_at'        => date('Y-m-d H:i:s'),
            'transaction_id' => $transactionId,
        ]);
    }

    /**
     * Marque une échéance comme échouée.
     */
    public function markFailed(int $id): bool
    {
        return $this->update($id, ['status' => self::STATUS_FAILED]);
    }

    /**
     * Annule une échéance.
     */
    public function cancel(int $id): bool
    {
        return $this->update($id, ['status' => self::STATUS_CANCELLED]);
    }

    /**
     * Marque une échéance comme remboursée par la modération.
     */
    public function markRefunded(int $id, int $refundTxId): bool
    {
        return $this->update($id, [
            'status'       => self::STATUS_REFUNDED,
            'refund_tx_id' => $refundTxId,
        ]);
    }

    /**
     * Retourne les échéances payées d'un crédit.
     */
    public function getPaidByLoan(int $loanId): array
    {
        return $this->findBy(['loan_id' => $loanId, 'status' => self::STATUS_PAID], 'due_date', 'ASC');
    }

    /**
     * Retourne les échéances échouées d'un crédit.
     */
    public function getFailedByLoan(int $loanId): array
    {
        return $this->findBy(['loan_id' => $loanId, 'status' => self::STATUS_FAILED], 'due_date', 'ASC');
    }

    /**
     * Met à jour la pénalité de retard d'une mensualité en attente.
     * Recalcule automatiquement le montant total (principal + intérêts + pénalité).
     *
     * @param int   $id      ID de l'échéance (doit être STATUS_PENDING)
     * @param float $penalty Nouveau montant de pénalité (>= 0)
     */
    public function updatePenalty(int $id, float $penalty): bool
    {
        $inst = $this->find($id);
        if (!$inst || $inst['status'] !== self::STATUS_PENDING) {
            return false;
        }

        $penalty   = max(0.0, round($penalty, 2));
        $newAmount = round((float) $inst['principal'] + (float) $inst['interest'] + $penalty, 2);

        return $this->update($id, [
            'penalty' => $penalty,
            'amount'  => $newAmount,
        ]);
    }

    /**
     * Replanifie une mensualité (pending ou failed) : modifie la date, applique une pénalité
     * éventuelle et recalcule le montant total. Une mensualité failed repasse à pending.
     *
     * @param int    $id       ID de l'échéance (doit être STATUS_PENDING ou STATUS_FAILED)
     * @param string $newDate  Nouvelle date d'échéance (Y-m-d)
     * @param float  $penalty  Montant de la pénalité (>= 0)
     * @return bool
     */
    public function reschedule(int $id, string $newDate, float $penalty = 0.0): bool
    {
        $inst = $this->find($id);
        if (!$inst || !in_array($inst['status'], [self::STATUS_PENDING, self::STATUS_FAILED], true)) {
            return false;
        }

        $penalty     = max(0.0, round($penalty, 2));
        $newAmount   = round((float) $inst['principal'] + (float) $inst['interest'] + $penalty, 2);

        return $this->update($id, [
            'due_date' => $newDate,
            'penalty'  => $penalty,
            'amount'   => $newAmount,
            'status'   => self::STATUS_PENDING,
        ]);
    }
}
