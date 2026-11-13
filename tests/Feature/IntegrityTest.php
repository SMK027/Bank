<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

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

    /** Crée un utilisateur avec un compte EUR (100) et un compte USD (40). */
    private function userWithEurAndUsd(): int
    {
        $id = $this->makeUser();
        $this->actingAs(User::find($id));
        foreach (['EUR', 'USD'] as $cur) {
            $this->post('/accounts/create', ['name' => $cur, 'currency' => $cur, 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
        }
        foreach ((new AccountRepository())->getByUser($id) as $acc) {
            $this->post("/accounts/{$acc['id']}/transactions", ['type' => 'income', 'amount' => $acc['currency'] === 'EUR' ? '100' : '40', 'category' => 'Salaire', 'comment' => '']);
        }
        return $id;
    }

    public function test_total_du_tableau_de_bord_converti_en_une_seule_devise(): void
    {
        // Aucun appel réseau : le taux vient du cache (récent, donc non expiré).
        Http::preventStrayRequests();
        DB::table('exchange_rates')->insert([
            'base_currency' => 'USD', 'target_currency' => 'EUR', 'rate' => 0.9,
            'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->userWithEurAndUsd();

        // 100 EUR + 40 USD × 0,9 = 136 EUR, affiché en un seul total.
        $this->get('/dashboard')->assertOk()
            ->assertSee('136,00 €', false)
            ->assertSee('Toutes devises converties en EUR', false)
            ->assertDontSee('non converti', false);
    }

    public function test_total_du_tableau_de_bord_sans_taux_disponible(): void
    {
        // API de change indisponible et aucun taux en cache : la devise reste à part.
        Http::fake(['*' => Http::response([], 500)]);
        $this->userWithEurAndUsd();

        $this->get('/dashboard')->assertOk()
            ->assertSee('100,00 €', false)
            ->assertSee('40,00 $', false)
            ->assertSee('(non converti)', false)
            ->assertDontSee('140,00');
    }
}
