<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;

class AccountFlowTest extends FeatureTestCase
{
    public function test_compte_operation_et_virement(): void
    {
        $id = $this->makeUser();
        $this->actingAs(User::find($id));

        $this->post('/accounts/create', ['name' => 'Courant', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => ''])
            ->assertRedirect('/dashboard');
        $this->post('/accounts/create', ['name' => 'Livret', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'savings', 'cap' => '10000'])
            ->assertRedirect('/dashboard');

        $accounts = new AccountRepository();
        [$a, $b] = array_map(fn ($r) => (int) $r['id'], $accounts->getByUser($id));

        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '1000', 'category' => 'Salaire', 'comment' => ''])
            ->assertRedirect("/accounts/{$a}");
        $this->post('/transfers/create', ['from_account_id' => $a, 'to_account_id' => $b, 'amount' => '300', 'motif' => 'test', 'mode' => 'immediate'])
            ->assertRedirect();

        $this->assertEqualsWithDelta(700.0, $accounts->getBalance($a), 0.001);
        $this->assertEqualsWithDelta(300.0, $accounts->getBalance($b), 0.001);

        $this->get("/accounts/{$a}")->assertOk()->assertSee('700,00');
        $this->get("/accounts/{$a}/statement/pdf?date_from=2020-01-01&date_to=2099-12-31")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_compte_d_un_autre_utilisateur_inaccessible(): void
    {
        $owner = $this->makeUser('owner');
        $this->actingAs(User::find($owner))
            ->post('/accounts/create', ['name' => 'Privé', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
        $accountId = (int) (new AccountRepository())->getByUser($owner)[0]['id'];

        $this->actingAs(User::find($this->makeUser('intrus')))
            ->get("/accounts/{$accountId}")->assertRedirect();
    }
}
