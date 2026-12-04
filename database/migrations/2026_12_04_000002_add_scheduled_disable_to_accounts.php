<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Résiliation programmée d'un compte : à la date choisie, le compte est désactivé
 * par le traitement de clôture, puis supprimé au 1er du mois suivant comme une
 * résiliation classique.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE accounts
            ADD COLUMN scheduled_disable_at DATE NULL DEFAULT NULL
                COMMENT 'Date de désactivation programmée (résiliation différée)' AFTER disabled_at,
            ADD COLUMN scheduled_disable_by INT(10) UNSIGNED NULL DEFAULT NULL
                COMMENT 'Auteur de la programmation' AFTER scheduled_disable_at,
            ADD KEY idx_accounts_scheduled_disable (scheduled_disable_at),
            ADD CONSTRAINT fk_accounts_scheduled_disable_by FOREIGN KEY (scheduled_disable_by) REFERENCES users (id) ON DELETE SET NULL");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE accounts DROP FOREIGN KEY fk_accounts_scheduled_disable_by');
        DB::statement('ALTER TABLE accounts DROP KEY idx_accounts_scheduled_disable, DROP COLUMN scheduled_disable_by, DROP COLUMN scheduled_disable_at');
    }
};
