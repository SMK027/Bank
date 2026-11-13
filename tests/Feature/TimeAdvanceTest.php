<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Support\Facades\DB;

class TimeAdvanceTest extends FeatureTestCase
{
    public function test_avancer_le_temps(): void
    {
        \App\Repositories\FeatureFlagRepository::clearCache();
        $mod = $this->makeUser('mod', 'moderator');
        $this->actingAs(User::find($mod));
        $this->post('/accounts/create', ['name' => 'Courant', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
        $a = (int) (new AccountRepository())->getByUser($mod)[0]['id'];

        DB::table('transactions')->insert([
            ['account_id' => $a, 'user_id' => $mod, 'type' => 'income', 'amount' => 100, 'category' => 'Salaire', 'comment' => 'J+10', 'scheduled_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now()],
            ['account_id' => $a, 'user_id' => $mod, 'type' => 'income', 'amount' => 50, 'category' => 'Salaire', 'comment' => 'J+40', 'scheduled_at' => now()->addDays(40), 'created_at' => now(), 'updated_at' => now()],
        ]);
        $accounts = new AccountRepository();
        $this->assertEqualsWithDelta(0.0, $accounts->getBalance($a), 0.001);

        // Drapeau désactivé par défaut : refus, même pour un modérateur
        $this->post('/moderation/time-advance', ['days' => '30'])->assertRedirect('/moderation');
        $this->assertEqualsWithDelta(0.0, $accounts->getBalance($a), 0.001);

        DB::table('feature_flags')->where('flag_key', 'moderation.time_travel')->update(['enabled' => 1]);
        \App\Repositories\FeatureFlagRepository::clearCache();
        $this->post('/moderation/time-advance', ['days' => '45'])->assertRedirect('/moderation');
        $this->assertEqualsWithDelta(0.0, $accounts->getBalance($a), 0.001, 'durée non autorisée');

        $this->post('/moderation/time-advance', ['days' => '30'])->assertRedirect('/moderation');
        $this->assertEqualsWithDelta(100.0, $accounts->getBalance($a), 0.001, 'J+10 devenue exigible');
        $later = DB::table('transactions')->where('comment', 'J+40')->value('scheduled_at');
        $this->assertEqualsWithDelta(10 * 86400, strtotime($later) - time(), 120, 'J+40 rapprochée à J+10');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $mod, 'action' => 'moderation.time_advance']);
    }

    public function test_refuse_aux_non_moderateurs(): void
    {
        DB::table('feature_flags')->where('flag_key', 'moderation.time_travel')->update(['enabled' => 1]);
        \App\Repositories\FeatureFlagRepository::clearCache();
        $this->actingAs(User::find($this->makeUser()))->post('/moderation/time-advance', ['days' => '7'])->assertRedirect('/');
    }
}
