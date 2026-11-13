<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Point de départ du schéma sous Laravel.
 *
 * Le schéma complet (état après les 74 migrations SQL historiques de
 * database/legacy-sql/) est chargé depuis database/schema/mariadb-schema.sql
 * lors d'un premier `php artisan migrate` sur une base vide.
 *
 * Une base existante issue de l'ancienne application est rattachée à ce
 * point de départ par `php artisan bank:adopt-legacy-schema`.
 *
 * Toute évolution ultérieure du schéma se fait par une nouvelle migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Rien : le schéma de référence est fourni par le dump.
    }

    public function down(): void
    {
        // Pas de retour arrière possible vers un état antérieur au dump.
    }
};
