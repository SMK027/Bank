<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Préférences d'alerte par utilisateur : canal application / e-mail et seuil.
 * Absence de ligne = réglages par défaut (voir App\Services\AlertService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_settings', function (Blueprint $table) {
            $table->unsignedInteger('user_id');
            $table->string('alert_key', 40);
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
            $table->decimal('threshold', 15, 2)->nullable();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->primary(['user_id', 'alert_key']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_settings');
    }
};
