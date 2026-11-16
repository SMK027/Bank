<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Réparation des virements planifiés annulés avant le correctif 536b760.
 *
 * L'ancienne annulation par la modération d'un virement planifié jamais
 * exécuté (status = cancelled, executed_at IS NULL) :
 *  - créait des opérations inverses « Annulation virement #N » (auteur 0)
 *    qui créditaient l'émetteur et débitaient le destinataire alors
 *    qu'aucun argent n'avait bougé ;
 *  - laissait les opérations en attente du virement rattachées à celui-ci,
 *    impossibles à supprimer (opérations « liées »).
 *
 * Pour ces virements, on supprime les opérations en attente et les
 * opérations inverses : les soldes redeviennent ceux d'un virement qui n'a
 * jamais eu lieu. Chaque réparation est tracée dans le journal d'audit.
 * Un virement réellement exécuté puis annulé (executed_at renseigné) n'est
 * pas concerné : son remboursement est légitime.
 */
return new class extends Migration
{
    public function up(): void
    {
        $transfers = DB::table('transfers')
            ->where('status', 'cancelled')
            ->whereNull('executed_at')
            ->get(['id', 'from_account_id', 'amount', 'debit_tx_id', 'credit_tx_id']);

        foreach ($transfers as $t) {
            $pending = DB::table('transactions')
                ->whereIn('id', array_filter([(int) $t->debit_tx_id, (int) $t->credit_tx_id]))
                ->whereNotNull('scheduled_at')
                ->pluck('id')->all();

            $reverse = DB::table('transactions')
                ->where('comment', 'Annulation virement #' . $t->id)
                ->where('user_id', 0)
                ->get(['id', 'account_id', 'type', 'amount'])
                ->map(fn ($r) => (array) $r)->all();

            if (!$pending && !$reverse) {
                continue;
            }

            DB::transaction(function () use ($t, $pending, $reverse) {
                DB::table('transactions')
                    ->whereIn('id', array_merge($pending, array_column($reverse, 'id')))
                    ->delete();

                DB::table('audit_logs')->insert([
                    'user_id'           => null,
                    'action'            => 'transfer.repair_cancelled_scheduled',
                    'details'           => json_encode([
                        'transfer_id'          => (int) $t->id,
                        'amount'               => (float) $t->amount,
                        'pending_tx_removed'   => $pending,
                        'reverse_ops_removed'  => $reverse,
                    ], JSON_UNESCAPED_UNICODE),
                    'target_account_id' => (int) $t->from_account_id,
                    'ip_address'        => null,
                    'created_at'        => now(),
                ]);
            });
        }
    }

    public function down(): void
    {
        // Réparation de données : non réversible (les détails sont dans audit_logs).
    }
};
