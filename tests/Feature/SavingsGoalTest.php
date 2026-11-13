<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;

class SavingsGoalTest extends FeatureTestCase
{
    public function test_objectif_progression_et_notification(): void
    {
        $id = $this->makeUser();
        $this->actingAs(User::find($id));
        $this->post('/accounts/create', ['name' => 'Livret', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'savings', 'cap' => '10000']);
        $a = (int) (new AccountRepository())->getByUser($id)[0]['id'];

        $this->post("/accounts/{$a}/goal", ['name' => 'Vacances', 'target_amount' => '1000', 'target_date' => date('Y-m-d', strtotime('+5 months'))])
            ->assertRedirect("/accounts/{$a}");
        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '250', 'category' => 'Salaire', 'comment' => '']);

        $this->get("/accounts/{$a}")->assertOk()->assertSee('Vacances')->assertSee('25 %')->assertSee('/ mois', false);
        $this->get('/dashboard')->assertOk()->assertSee('25 %');
        $this->assertDatabaseMissing('notifications', ['user_id' => $id, 'type' => 'savings_goal_reached']);

        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '800', 'category' => 'Salaire', 'comment' => '']);
        $this->get("/accounts/{$a}")->assertSee('Objectif atteint');
        $this->get("/accounts/{$a}");
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_objectif_refuse_sur_compte_courant_et_pour_un_tiers(): void
    {
        $owner = $this->makeUser('owner');
        $this->actingAs(User::find($owner));
        $this->post('/accounts/create', ['name' => 'Courant', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
        $this->post('/accounts/create', ['name' => 'Livret', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'savings', 'cap' => '10000']);
        [$cur, $sav] = array_map(fn ($r) => (int) $r['id'], (new AccountRepository())->getByUser($owner));

        $this->post("/accounts/{$cur}/goal", ['name' => 'X', 'target_amount' => '100']);
        $this->actingAs(User::find($this->makeUser('intrus')))->post("/accounts/{$sav}/goal", ['name' => 'X', 'target_amount' => '100']);
        $this->assertDatabaseCount('savings_goals', 0);
    }
}
