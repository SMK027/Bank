<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use App\Repositories\FriendshipRepository;

class BeneficiaryTest extends FeatureTestCase
{
    private function account(int $userId, string $type = 'standard'): int
    {
        $this->actingAs(User::find($userId))->post('/accounts/create', ['name' => 'C', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => $type, 'cap' => '']);

        return (int) collect((new AccountRepository())->getByUser($userId))->last()['id'];
    }

    private function befriend(int $a, int $b): void
    {
        $f = new FriendshipRepository();
        $f->acceptRequest($f->sendRequest($a, $b));
    }

    public function test_virement_vers_un_beneficiaire(): void
    {
        $alice = $this->makeUser('alice');
        $bob   = $this->makeUser('bob');
        $from  = $this->account($alice);
        $to    = $this->account($bob);
        $this->befriend($alice, $bob);

        $this->actingAs(User::find($alice));
        $this->post("/accounts/{$from}/transactions", ['type' => 'income', 'amount' => '500', 'category' => 'Salaire', 'comment' => '']);
        $this->post('/beneficiaries', ['friend_id' => $bob, 'label' => 'Coloc'])->assertRedirect('/beneficiaries');
        $this->get('/beneficiaries')->assertOk()->assertSee('Coloc');
        $this->get('/transfers/create?beneficiary=' . $bob)->assertOk()->assertSee('value="b:' . $bob . '"', false);

        $this->post('/transfers/create', ['from_account_id' => $from, 'to_account_id' => 'b:' . $bob, 'amount' => '120', 'motif' => 'Loyer', 'mode' => 'personal']);

        $accounts = new AccountRepository();
        $this->assertEqualsWithDelta(380.0, $accounts->getBalance($from), 0.001);
        $this->assertEqualsWithDelta(120.0, $accounts->getBalance($to), 0.001);
    }

    public function test_beneficiaire_refuse_hors_amis_et_virement_refuse_hors_carnet(): void
    {
        $alice = $this->makeUser('alice');
        $eve   = $this->makeUser('eve');
        $from  = $this->account($alice);
        $to    = $this->account($eve);

        $this->actingAs(User::find($alice));
        $this->post("/accounts/{$from}/transactions", ['type' => 'income', 'amount' => '500', 'category' => 'Salaire', 'comment' => '']);
        $this->post('/beneficiaries', ['friend_id' => $eve]);
        $this->assertDatabaseMissing('beneficiaries', ['user_id' => $alice, 'beneficiary_user_id' => $eve]);

        // Tentative directe, avec l'identifiant du compte ou via « b: »
        $this->post('/transfers/create', ['from_account_id' => $from, 'to_account_id' => (string) $to, 'amount' => '50', 'motif' => 'x', 'mode' => 'personal']);
        $this->post('/transfers/create', ['from_account_id' => $from, 'to_account_id' => 'b:' . $eve, 'amount' => '50', 'motif' => 'x', 'mode' => 'personal']);
        $this->assertEqualsWithDelta(0.0, (new AccountRepository())->getBalance($to), 0.001);
    }
}
