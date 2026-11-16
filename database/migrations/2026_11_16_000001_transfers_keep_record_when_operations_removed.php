<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Un virement doit survivre à la suppression de ses opérations.
 *
 * transfers.debit_tx_id / credit_tx_id étaient NOT NULL avec ON DELETE
 * CASCADE : retirer les opérations en attente d'un virement planifié (lors
 * de son annulation par la modération, ou d'un transfert de propriété du
 * compte) supprimait aussi la ligne du virement, et donc sa trace dans
 * l'historique de la modération.
 *
 * Les colonnes deviennent nullables et la contrainte passe en SET NULL :
 * le virement reste, marqué « annulé », sans opérations rattachées.
 */
return new class extends Migration
{
    private const COLUMNS = ['debit_tx_id', 'credit_tx_id'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            $fk = "fk_transfers_{$column}";
            DB::statement("ALTER TABLE transfers DROP FOREIGN KEY {$fk}");
            DB::statement("ALTER TABLE transfers MODIFY {$column} INT UNSIGNED NULL DEFAULT NULL");
            DB::statement("UPDATE transfers SET {$column} = NULL WHERE {$column} = 0");
            DB::statement("ALTER TABLE transfers ADD CONSTRAINT {$fk} FOREIGN KEY ({$column})
                           REFERENCES transactions (id) ON DELETE SET NULL");
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            $fk = "fk_transfers_{$column}";
            DB::statement("ALTER TABLE transfers DROP FOREIGN KEY {$fk}");
            // Un virement sans opération ne peut pas revenir en NOT NULL + CASCADE.
            DB::statement("DELETE FROM transfers WHERE {$column} IS NULL");
            DB::statement("ALTER TABLE transfers MODIFY {$column} INT UNSIGNED NOT NULL DEFAULT 0");
            DB::statement("ALTER TABLE transfers ADD CONSTRAINT {$fk} FOREIGN KEY ({$column})
                           REFERENCES transactions (id) ON DELETE CASCADE");
        }
    }
};
