<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Objectif d'épargne attaché à un compte (un par compte) ; la progression
 * se lit sur le solde du compte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_goals', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('account_id')->unique();
            $table->string('name', 80);
            $table->decimal('target_amount', 15, 2);
            $table->date('target_date')->nullable();
            $table->dateTime('reached_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('account_id')->references('id')->on('accounts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_goals');
    }
};
