<?php

namespace App\Repositories;

/**
 * Objectifs d'épargne (un par compte d'épargne).
 */
class SavingsGoalRepository extends Repository
{
    protected string $table = 'savings_goals';

    /** Types de comptes pouvant porter un objectif (comptes rémunérés). */
    public static function eligible(?string $type): bool
    {
        return (bool) (AccountRepository::TYPES[$type ?? '']['interest'] ?? false);
    }

    public function forAccount(int $accountId): ?array
    {
        return $this->findOneBy(['account_id' => $accountId]);
    }

    /**
     * @param  int[]  $accountIds
     * @return array<int, array>  objectifs indexés par compte
     */
    public function forAccounts(array $accountIds): array
    {
        if (!$accountIds) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($accountIds), '?'));
        $stmt = $this->getPdo()->prepare("SELECT * FROM savings_goals WHERE account_id IN ({$in})");
        $stmt->execute(array_values($accountIds));
        $out = [];
        foreach ($stmt->fetchAll() as $g) {
            $out[(int) $g['account_id']] = $g;
        }
        return $out;
    }

    public function save(int $accountId, string $name, float $target, ?string $date): void
    {
        $data = ['name' => $name, 'target_amount' => $target, 'target_date' => $date, 'reached_at' => null];
        if ($existing = $this->forAccount($accountId)) {
            $this->update((int) $existing['id'], $data);
        } else {
            $this->create($data + ['account_id' => $accountId]);
        }
    }

    /**
     * Progression d'un objectif pour un solde donné.
     *
     * @return array{pct: int, saved: float, remaining: float, months_left: int|null, monthly_needed: float|null, reached: bool}
     */
    public static function progress(array $goal, float $balance): array
    {
        $target    = max(0.01, (float) $goal['target_amount']);
        $saved     = max(0.0, $balance);
        $remaining = max(0.0, $target - $saved);
        $months    = null;
        $monthly   = null;
        if (!empty($goal['target_date']) && $remaining > 0) {
            $diff   = (new \DateTime('today'))->diff(new \DateTime($goal['target_date']));
            $months = $diff->invert ? 0 : max(1, $diff->y * 12 + $diff->m + ($diff->d > 0 ? 1 : 0));
            $monthly = $months > 0 ? round($remaining / $months, 2) : null;
        }

        return [
            'pct'            => (int) min(100, floor($saved / $target * 100)),
            'saved'          => $saved,
            'remaining'      => $remaining,
            'months_left'    => $months,
            'monthly_needed' => $monthly,
            'reached'        => $remaining <= 0,
        ];
    }

    /** Marque l'objectif atteint ; renvoie true la première fois seulement. */
    public function markReached(array $goal): bool
    {
        if (!empty($goal['reached_at'])) {
            return false;
        }
        $this->update((int) $goal['id'], ['reached_at' => date('Y-m-d H:i:s')]);
        return true;
    }
}
