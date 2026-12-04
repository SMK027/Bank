<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Auteur de l'acceptation d'un crédit.
 *
 * Jusqu'ici seule la date d'acceptation était conservée. Pour les crédits déjà
 * acceptés, l'auteur est repris du journal d'audit (événement loan.accept) et,
 * à défaut, du titulaire du crédit, seul autorisé à accepter une offre.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE loans
            ADD COLUMN accepted_by INT(10) UNSIGNED NULL DEFAULT NULL
            COMMENT 'Utilisateur ayant accepté le crédit'
            AFTER accepted_at,
            ADD CONSTRAINT fk_loans_accepted_by FOREIGN KEY (accepted_by) REFERENCES users (id) ON DELETE SET NULL");

        DB::statement("UPDATE loans l
            JOIN (
                SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(details, '$.loan_id')) AS UNSIGNED) AS loan_id,
                       MAX(user_id) AS user_id
                  FROM audit_logs
                 WHERE action = 'loan.accept' AND user_id IS NOT NULL AND JSON_VALID(details)
                 GROUP BY loan_id
            ) a ON a.loan_id = l.id
            JOIN users u ON u.id = a.user_id
               SET l.accepted_by = a.user_id
             WHERE l.accepted_at IS NOT NULL AND l.accepted_by IS NULL");

        DB::statement('UPDATE loans SET accepted_by = user_id
             WHERE accepted_at IS NOT NULL AND accepted_by IS NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE loans DROP FOREIGN KEY fk_loans_accepted_by');
        DB::statement('ALTER TABLE loans DROP COLUMN accepted_by');
    }
};
