<?php

namespace App\Batch;

use Illuminate\Support\Facades\DB;

/**
 * Simulation « Avancer le temps » : rapproche de N jours toutes les échéances
 * futures de la plateforme (sans jamais les placer avant maintenant), puis
 * exécute les traitements planifiés. Les échéances qui tombent dans la
 * fenêtre deviennent exigibles comme si N jours s'étaient écoulés.
 *
 * Irréversible : réservé aux démonstrations (feature flag dédié).
 */
class TimeAdvance extends BatchProcess
{
    public const ALLOWED_DAYS = [7, 30];

    /** [table, colonne, type, statut requis (ou null)] */
    private const SCHEDULES = [
        ['transactions',        'scheduled_at',      'datetime', null],
        ['transfers',           'scheduled_at',      'datetime', null],
        ['recurring_transfers', 'next_execution_at', 'datetime', null],
        ['recurring_transfers', 'end_at',            'date',     'active'],
        ['accounts',            'scheduled_disable_at', 'date',  null],
        ['mandates',            'next_execution_at', 'datetime', null],
        ['direct_debits',       'scheduled_at',      'datetime', null],
        ['deferred_debits',     'period_end_date',   'date',     'pending'],
        ['loan_installments',   'due_date',          'date',     'pending'],
    ];

    protected function process(array $argv): int
    {
        $days = 0;
        foreach ($argv as $arg) {
            if (preg_match('/^--days=(\d+)$/', $arg, $m)) {
                $days = (int) $m[1];
            }
        }
        if (!in_array($days, self::ALLOWED_DAYS, true)) {
            $this->log("Durée non autorisée (7 ou 30 jours).\n");
            return 1;
        }

        $shifted = DB::transaction(function () use ($days) {
            $counts = [];
            foreach (self::SCHEDULES as [$table, $col, $kind, $status]) {
                $now = $kind === 'date' ? 'CURDATE()' : 'NOW()';
                $sql = "UPDATE `{$table}` SET `{$col}` = GREATEST({$now}, `{$col}` - INTERVAL ? DAY) WHERE `{$col}` > {$now}"
                     . ($status ? ' AND `status` = ?' : '');
                $counts["{$table}.{$col}"] = DB::affectingStatement($sql, $status ? [$days, $status] : [$days]);
            }
            return $counts;
        });

        $this->log(sprintf("[%s] Avance de %d jours — échéances rapprochées :\n", date('Y-m-d H:i:s'), $days));
        foreach ($shifted as $what => $n) {
            $this->log(sprintf("  · %-38s %d\n", $what, $n));
        }

        $sink = fn (string $line) => $this->log($line);
        (new ScheduledOperations())->run([], $sink);
        (new LoanInstallments())->run([], $sink);

        $this->result = ['days' => $days, 'shifted' => array_sum($shifted)];

        return 0;
    }
}
