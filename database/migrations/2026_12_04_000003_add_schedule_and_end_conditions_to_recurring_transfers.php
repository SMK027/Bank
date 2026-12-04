<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Virements récurrents :
 *  - exécution à jour fixe chaque mois (execution_day, 1–31, ramené au dernier jour
 *    des mois plus courts) en alternative à l'intervalle en jours ;
 *  - révocation automatique à la première condition atteinte : nombre d'occurrences,
 *    date de fin, solde cible du compte destinataire, solde plancher de l'émetteur ;
 *  - motif de révocation conservé (cancel_reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE recurring_transfers
            MODIFY COLUMN interval_days INT(10) UNSIGNED NULL COMMENT 'Intervalle en jours (NULL en mode jour fixe)',
            ADD COLUMN execution_day TINYINT UNSIGNED NULL DEFAULT NULL
                COMMENT 'Jour fixe du mois (1-31, dernier jour si le mois est plus court)' AFTER interval_days,
            ADD COLUMN max_occurrences INT UNSIGNED NULL DEFAULT NULL
                COMMENT 'Révocation après N exécutions réussies' AFTER last_executed_at,
            ADD COLUMN executed_count INT UNSIGNED NOT NULL DEFAULT 0
                COMMENT 'Nombre d''exécutions réussies' AFTER max_occurrences,
            ADD COLUMN end_at DATE NULL DEFAULT NULL
                COMMENT 'Révocation après cette date' AFTER executed_count,
            ADD COLUMN target_balance DECIMAL(15,2) NULL DEFAULT NULL
                COMMENT 'Révocation quand le compte destinataire atteint ce solde' AFTER end_at,
            ADD COLUMN min_source_balance DECIMAL(15,2) NULL DEFAULT NULL
                COMMENT 'Révocation quand le compte émetteur passerait sous ce solde' AFTER target_balance,
            ADD COLUMN cancel_reason VARCHAR(30) NULL DEFAULT NULL
                COMMENT 'Motif de révocation : user, occurrences, end_date, target_balance, source_floor' AFTER min_source_balance");

        // Les virements existants repartent de 0 occurrence (aucun lien fiable avec
        // les virements déjà exécutés) ; les annulations passées sont des annulations manuelles.
        DB::statement("UPDATE recurring_transfers SET cancel_reason = 'user' WHERE status = 'cancelled'");
    }

    public function down(): void
    {
        DB::statement('UPDATE recurring_transfers SET interval_days = 30 WHERE interval_days IS NULL');
        DB::statement("ALTER TABLE recurring_transfers
            MODIFY COLUMN interval_days INT(10) UNSIGNED NOT NULL,
            DROP COLUMN execution_day, DROP COLUMN max_occurrences, DROP COLUMN executed_count,
            DROP COLUMN end_at, DROP COLUMN target_balance, DROP COLUMN min_source_balance,
            DROP COLUMN cancel_reason");
    }
};
