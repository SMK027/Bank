<?php

declare(strict_types=1);

namespace App\Repositories;


/**
 * Modèle Virement récurrent.
 *
 * Chaque instance représente un modèle de virement répété automatiquement
 * toutes les `interval_days` jours, ou à jour fixe chaque mois (`execution_day`),
 * jusqu'à annulation ou révocation automatique (cf. conditions de fin). Chaque occurrence concrète crée un
 * enregistrement dans la table `transfers`.
 */
class RecurringTransferRepository extends Repository
{
    protected string $table = 'recurring_transfers';

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    /** Motifs de révocation (cancel_reason) => libellé. */
    public const CANCEL_REASONS = [
        'user'           => 'Annulé',
        'occurrences'    => 'Nombre d\'occurrences atteint',
        'end_date'       => 'Date de fin dépassée',
        'target_balance' => 'Solde cible du destinataire atteint',
        'source_floor'   => 'Solde plancher de l\'émetteur atteint',
    ];

    /**
     * Crée un virement récurrent.
     *
     * Planification : soit $intervalDays (tous les N jours), soit $options['execution_day']
     * (jour fixe du mois). Conditions de révocation facultatives dans $options :
     * max_occurrences, end_at (Y-m-d), target_balance, min_source_balance.
     */
    public function createRecurringTransfer(
        int    $fromAccountId,
        int    $toAccountId,
        int    $userId,
        float  $amount,
        string $motif,
        ?int   $intervalDays,
        string $firstExecutionAt,
        array  $options = []
    ): int {
        return $this->create([
            'from_account_id'    => $fromAccountId,
            'to_account_id'      => $toAccountId,
            'user_id'            => $userId,
            'amount'             => $amount,
            'motif'              => $motif,
            'status'             => self::STATUS_ACTIVE,
            'interval_days'      => $intervalDays,
            'execution_day'      => $options['execution_day'] ?? null,
            'next_execution_at'  => $firstExecutionAt,
            'max_occurrences'    => $options['max_occurrences'] ?? null,
            'end_at'             => $options['end_at'] ?? null,
            'target_balance'     => $options['target_balance'] ?? null,
            'min_source_balance' => $options['min_source_balance'] ?? null,
        ]);
    }

    /**
     * Date du jour $day (ramené au dernier jour si le mois est plus court) dans le mois
     * de $ref décalé de $monthOffset mois, à l'heure de $ref.
     */
    public static function monthlyDate(\DateTimeImmutable $ref, int $day, int $monthOffset): \DateTimeImmutable
    {
        $first = $ref->modify('first day of this month')->modify(($monthOffset >= 0 ? '+' : '') . $monthOffset . ' months');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min($day, (int) $first->format('t')));
    }

    /** Première occurrence du jour fixe $day à partir de $start (inclus). */
    public static function firstMonthlyDate(\DateTimeImmutable $start, int $day): \DateTimeImmutable
    {
        $candidate = self::monthlyDate($start, $day, 0);
        return $candidate < $start ? self::monthlyDate($start, $day, 1) : $candidate;
    }

    /** Libellé de la périodicité : « tous les 30 j » ou « le 5 de chaque mois ». */
    public static function scheduleLabel(array $r): string
    {
        if (!empty($r['execution_day'])) {
            $d = (int) $r['execution_day'];
            return $d >= 29
                ? sprintf('le %d de chaque mois (ou le dernier jour)', $d)
                : sprintf('le %d de chaque mois', $d);
        }
        return sprintf('tous les %d j', (int) ($r['interval_days'] ?? 0));
    }

    /** Conditions de révocation lisibles (vide si aucune). */
    public static function endConditionLabels(array $r, string $currency = '€'): array
    {
        $out = [];
        if (!empty($r['max_occurrences'])) {
            $out[] = sprintf('%d occurrence(s) (%d effectuée(s))', (int) $r['max_occurrences'], (int) ($r['executed_count'] ?? 0));
        }
        if (!empty($r['end_at'])) {
            $out[] = 'jusqu\'au ' . date('d/m/Y', strtotime($r['end_at']));
        }
        if (isset($r['target_balance']) && $r['target_balance'] !== null) {
            $out[] = sprintf('jusqu\'à un solde destinataire de %s %s', number_format((float) $r['target_balance'], 2, ',', ' '), $currency);
        }
        if (isset($r['min_source_balance']) && $r['min_source_balance'] !== null) {
            $out[] = sprintf('tant que l\'émetteur reste au-dessus de %s %s', number_format((float) $r['min_source_balance'], 2, ',', ' '), $currency);
        }
        return $out;
    }

    /** Libellé du statut, motif de révocation compris. */
    public static function statusLabel(array $r): string
    {
        if (($r['status'] ?? '') === self::STATUS_ACTIVE) {
            return 'Actif';
        }
        return self::CANCEL_REASONS[$r['cancel_reason'] ?? 'user'] ?? 'Annulé';
    }

    /**
     * Retourne les virements récurrents actifs dont la prochaine exécution est échue.
     */
    public function getDue(): array
    {
        $now     = time();
        $records = $this->findBy(['status' => self::STATUS_ACTIVE], 'next_execution_at', 'ASC');

        return array_values(array_filter($records, function (array $r) use ($now): bool {
            return !empty($r['next_execution_at']) && strtotime($r['next_execution_at']) <= $now;
        }));
    }

    /**
     * Planifie l'occurrence suivante. $succeeded = true compte l'occurrence comme
     * exécutée (les échecs reprogramment sans incrémenter le compteur).
     * Le calendrier part de l'échéance prévue (et non de l'heure réelle du passage),
     * pour qu'un jour fixe reste fixe même si le traitement passe en retard.
     */
    public function markExecuted(int $id, bool $succeeded = false): bool
    {
        $record = $this->find($id);
        if (!$record) {
            return false;
        }

        $last = new \DateTimeImmutable($record['next_execution_at'] ?? 'now');
        if (!empty($record['execution_day'])) {
            $next = self::monthlyDate($last, (int) $record['execution_day'], 1);
        } else {
            $next = $last->modify('+' . max(1, (int) ($record['interval_days'] ?? 1)) . ' days');
        }

        $data = [
            'last_executed_at'  => date('Y-m-d H:i:s'),
            'next_execution_at' => $next->format('Y-m-d H:i:s'),
        ];
        if ($succeeded) {
            $data['executed_count'] = (int) ($record['executed_count'] ?? 0) + 1;
        }
        return $this->update($id, $data);
    }

    /** Révoque automatiquement un virement récurrent (condition de fin atteinte). */
    public function revoke(int $id, string $reason): bool
    {
        return $this->update($id, ['status' => self::STATUS_CANCELLED, 'cancel_reason' => $reason]);
    }

    /**
     * Annule un virement récurrent.
     */
    public function cancel(int $id): bool
    {
        return $this->update($id, ['status' => self::STATUS_CANCELLED, 'cancel_reason' => 'user']);
    }

    /**
     * Retourne les virements récurrents liés à un compte (émetteur ou destinataire).
     */
    public function getByAccount(int $accountId): array
    {
        $all = $this->findAll('created_at', 'DESC');
        return array_values(array_filter($all, function (array $r) use ($accountId): bool {
            return (int) $r['from_account_id'] === $accountId
                || (int) $r['to_account_id']   === $accountId;
        }));
    }

    /**
     * Retourne les virements récurrents initiés par un utilisateur.
     */
    public function getByUser(int $userId): array
    {
        return $this->findBy(['user_id' => (string) $userId], 'created_at', 'DESC');
    }

    /**
     * Indique si un utilisateur peut annuler ce virement récurrent
     * (propriétaire ou modérateur = vérification faite dans le contrôleur).
     */
    public function canCancel(array $recurringTransfer): bool
    {
        return ($recurringTransfer['status'] ?? '') === self::STATUS_ACTIVE;
    }

    public function updateNextExecution(int $id, string $nextExecutionAt): bool
    {
        return $this->update($id, ['next_execution_at' => $nextExecutionAt]);
    }
}
