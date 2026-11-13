<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Support\Facades\DB;

class IntegrityTest extends FeatureTestCase
{
    public function test_controle_d_integrite_base_saine(): void
    {
        $this->artisan('bank:check-integrity')->assertExitCode(0);
    }

    public function test_cloture_sans_references_orphelines(): void
    {
        $id = $this->makeUser();
        $this->actingAs(User::find($id))->post('/accounts/create', ['name' => 'Livret', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'savings', 'cap' => '1000']);
        $a  = (int) (new AccountRepository())->getByUser($id)[0]['id'];
        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '100', 'category' => 'Salaire', 'comment' => '']);
        $tx = (int) DB::table('transactions')->where('account_id', $a)->value('id');
        DB::table('savings_interests')->insert(['account_id' => $a, 'account_type' => 'savings', 'year' => 2025, 'rate' => 0.02, 'calculated_amount' => 2, 'max_amount' => 2, 'confirmed_amount' => 2, 'status' => 'confirmed', 'transaction_id' => $tx]);
        DB::table('notifications')->insert(['user_id' => $id, 'type' => 'x', 'title' => 'x', 'link' => "/accounts/{$a}", 'is_read' => 0]);

        DB::table('accounts')->where('id', $a)->update(['disabled_at' => now()]);
        $this->artisan('bank:process-account-closures --force')->assertExitCode(0);

        $this->assertDatabaseMissing('accounts', ['id' => $a]);
        $this->assertDatabaseMissing('savings_interests', ['account_id' => $a]);
        $this->assertDatabaseHas('notifications', ['user_id' => $id, 'type' => 'x', 'link' => null]);
        $this->artisan('bank:check-integrity')->assertExitCode(0);
    }

    public function test_totaux_du_tableau_de_bord_par_devise(): void
    {
        $id = $this->makeUser();
        $this->actingAs(User::find($id));
        foreach (['EUR', 'USD'] as $cur) {
            $this->post('/accounts/create', ['name' => $cur, 'currency' => $cur, 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
        }
        foreach ((new AccountRepository())->getByUser($id) as $acc) {
            $this->post("/accounts/{$acc['id']}/transactions", ['type' => 'income', 'amount' => $acc['currency'] === 'EUR' ? '100' : '40', 'category' => 'Salaire', 'comment' => '']);
        }
        $this->get('/dashboard')->assertOk()->assertSee('100,00 €', false)->assertSee('40,00 $', false)->assertDontSee('140,00');
    }
}
