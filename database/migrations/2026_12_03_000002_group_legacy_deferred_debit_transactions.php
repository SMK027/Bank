<?php

use App\Services\DeferredDebitSettlement;
use App\Repositories\TransactionRepository;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Regroupe les débits différés exécutés avant la mise en place du relevé
 * unique : pour chaque couple (compte, fin de période), les opérations
 * individuelles sont remplacées par une seule opération « Carte bancaire »
 * du montant net de ces opérations (leur effet sur le solde est conservé à
 * l'identique), datée de la première d'entre elles.
 *
 * Un groupe est laissé tel quel si l'une de ses opérations est introuvable,
 * appartient à un autre compte, ou est référencée par une autre table
 * (ventilation, paiement TPE, chèque…), afin de ne perdre aucune donnée.
 */
return new class extends Migration
{
    /** Colonnes qui référencent transactions.id (hors deferred_debits). */
    private const REFERENCES = [
        ['expense_splits', 'transaction_id'],
        ['checks', 'transaction_id'],
        ['savings_interests', 'transaction_id'],
        ['api_payments', 'transaction_id'],
        ['api_payments', 'credit_transaction_id'],
        ['api_payment_refunds', 'customer_tx_id'],
        ['api_payment_refunds', 'merchant_tx_id'],
        ['direct_debits', 'debit_tx_id'],
        ['direct_debits', 'credit_tx_id'],
        ['loans', 'credit_tx_id'],
        ['loans', 'cancel_tx_id'],
        ['loan_installments', 'transaction_id'],
        ['loan_installments', 'refund_tx_id'],
        ['transfers', 'debit_tx_id'],
        ['transfers', 'credit_tx_id'],
    ];

    public function up(): void
    {
        $rows = DB::table('deferred_debits as d')
            ->join('transactions as t', 't.id', '=', 'd.transaction_id')
            ->where('d.status', 'executed')
            ->where('t.category', '<>', TransactionRepository::DEFERRED_STATEMENT_CATEGORY)
            ->orderBy('d.id')
            ->get(['d.id', 'd.account_id', 'd.period_end_date', 'd.transaction_id']);

        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->account_id . '_' . $row->period_end_date][] = $row;
        }

        foreach ($groups as $group) {
            DB::transaction(fn () => $this->regroup($group));
        }
    }

    /** @param array<int, object> $group */
    private function regroup(array $group): void
    {
        $accountId = (int) $group[0]->account_id;
        $period    = (string) $group[0]->period_end_date;
        $ddIds     = array_map(fn ($r) => (int) $r->id, $group);
        $txIds     = array_values(array_unique(array_map(fn ($r) => (int) $r->transaction_id, $group)));

        $txs = DB::table('transactions')->whereIn('id', $txIds)->lockForUpdate()->get();
        $ownerId = DB::table('accounts')->where('id', $accountId)->value('user_id');

        $ref  = $this->referencedBy($txIds);
        $skip = match (true) {
            $ownerId === null                                        => 'compte introuvable',
            $txs->count() !== count($txIds)                          => 'opération introuvable',
            $txs->contains(fn ($t) => (int) $t->account_id !== $accountId) => 'opération d\'un autre compte',
            $txs->contains(fn ($t) => $t->scheduled_at !== null)     => 'opération planifiée',
            $ref !== null                                            => 'opération référencée par ' . $ref,
            default                                                  => null,
        };
        if ($skip !== null) {
            Log::warning(sprintf(
                'Regroupement des débits différés ignoré (compte #%d, période du %s) : %s.',
                $accountId, $period, $skip
            ));
            return;
        }

        $net = round($txs->sum(fn ($t) => $t->type === 'income' ? (float) $t->amount : -(float) $t->amount), 2);

        $newTxId = null;
        if ($net != 0.0) {
            $createdAt = $txs->min('created_at');
            $newTxId = DB::table('transactions')->insertGetId([
                'account_id'           => $accountId,
                'user_id'              => (int) $ownerId,
                'type'                 => $net < 0 ? 'expense' : 'income',
                'amount'               => abs($net),
                'category'             => TransactionRepository::DEFERRED_STATEMENT_CATEGORY,
                'comment'              => DeferredDebitSettlement::statementComment($period, count($ddIds)),
                'excluded_from_budget' => $txs->every(fn ($t) => (int) $t->excluded_from_budget === 1) ? 1 : 0,
                'created_at'           => $createdAt,
                'updated_at'           => now(),
            ]);
        }

        DB::table('deferred_debits')->whereIn('id', $ddIds)->update(['transaction_id' => $newTxId]);
        DB::table('transactions')->whereIn('id', $txIds)->delete();
    }

    /** @param int[] $txIds */
    private function referencedBy(array $txIds): ?string
    {
        foreach (self::REFERENCES as [$table, $column]) {
            if (Schema::hasColumn($table, $column)
                && DB::table($table)->whereIn($column, $txIds)->exists()) {
                return "{$table}.{$column}";
            }
        }
        return null;
    }

    public function down(): void
    {
        // Irréversible : le détail des opérations individuelles n'est pas conservé.
    }
};
