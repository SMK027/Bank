<?php

namespace App\Batch;

use App\Services\AlertService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rappel des échéances de crédit prélevées dans les 3 prochains jours
 * (alerte « Échéance de crédit proche »). Un seul rappel par échéance.
 */
class LoanDueReminders extends BatchProcess
{
    public const DAYS_BEFORE = 3;

    protected function process(array $argv): int
    {
        $rows = DB::select(
            "SELECT li.id, li.due_date, li.amount, l.id AS loan_id, l.user_id, a.currency
             FROM loan_installments li
             JOIN loans l ON l.id = li.loan_id
             LEFT JOIN accounts a ON a.id = l.account_id
             WHERE li.status = 'pending'
               AND li.due_date BETWEEN CURDATE() AND CURDATE() + INTERVAL ? DAY",
            [self::DAYS_BEFORE]
        );

        $sent = 0;
        foreach ($rows as $r) {
            if (!Cache::add('loan_due_reminder:' . $r->id, 1, now()->addDays(self::DAYS_BEFORE + 2))) {
                continue; // déjà rappelée
            }
            $amount = number_format((float) $r->amount, 2, ',', ' ') . ' ' . ($r->currency ?? 'EUR');
            AlertService::send((int) $r->user_id, 'loan_due',
                'Échéance de crédit le ' . date('d/m/Y', strtotime($r->due_date)),
                sprintf('Une mensualité de %s de votre crédit #%d sera prélevée le %s. Pensez à vérifier le solde du compte.',
                    $amount, $r->loan_id, date('d/m/Y', strtotime($r->due_date))),
                '/loans/' . (int) $r->loan_id);
            $sent++;
        }

        $this->log(sprintf("[%s] Rappels d'échéance envoyés : %d.\n", date('Y-m-d H:i:s'), $sent));

        return 0;
    }
}
