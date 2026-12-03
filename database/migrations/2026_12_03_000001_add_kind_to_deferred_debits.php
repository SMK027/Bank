<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nature des opérations à débit différé.
 *
 * - purchase : achat par carte (débit, comportement historique) ;
 * - fee      : frais bancaires facturés par la modération (débit) ;
 * - refund   : avoir / remboursement (crédit, vient en déduction de l'encours).
 *
 * Le montant reste stocké en valeur positive : c'est la nature qui donne le sens.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE deferred_debits
            ADD COLUMN kind ENUM('purchase','fee','refund') NOT NULL DEFAULT 'purchase'
            COMMENT 'Nature : achat, frais bancaires ou avoir/remboursement'
            AFTER amount");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM deferred_debits WHERE kind <> 'purchase' AND status = 'pending'");
        DB::statement('ALTER TABLE deferred_debits DROP COLUMN kind');
    }
};
