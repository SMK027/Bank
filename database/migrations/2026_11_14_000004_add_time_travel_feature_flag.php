<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drapeau « Avancer le temps » (simulation), désactivé par défaut.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_flags')->insertOrIgnore([
            'flag_key'    => 'moderation.time_travel',
            'enabled'     => 0,
            'label'       => 'Avancer le temps (simulation)',
            'description' => 'Permet aux modérateurs de rapprocher toutes les échéances futures de 7 ou 30 jours et d\'exécuter les traitements. Irréversible : à réserver aux démonstrations.',
            'category'    => 'moderation',
        ]);
    }

    public function down(): void
    {
        DB::table('feature_flags')->where('flag_key', 'moderation.time_travel')->delete();
    }
};
