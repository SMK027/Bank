<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;

class SearchTest extends FeatureTestCase
{
    public function test_recherche_cloisonnee_par_utilisateur(): void
    {
        $alice = $this->makeUser('alice');
        $eve   = $this->makeUser('eve');
        foreach ([[$alice, 'Courant Alice', 'Pizzeria Napoli'], [$eve, 'Compte Eve', 'Pizzeria secrète']] as [$u, $name, $comment]) {
            $this->actingAs(User::find($u))->post('/accounts/create', ['name' => $name, 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);
            $a = (int) (new AccountRepository())->getByUser($u)[0]['id'];
            $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '100', 'category' => 'Salaire', 'comment' => '']);
            $this->post("/accounts/{$a}/transactions", ['type' => 'expense', 'amount' => '23.5', 'category' => 'Restaurants', 'comment' => $comment]);
        }

        $json = $this->actingAs(User::find($alice))->getJson('/search?q=pizzeria')->assertOk()->json();
        $all  = collect($json['groups'])->flatMap(fn ($g) => $g['items'])->pluck('title')->all();
        $this->assertContains('Pizzeria Napoli', $all);
        $this->assertNotContains('Pizzeria secrète', $all);

        $this->getJson('/search?q=Compte Eve')->assertOk()->assertJsonMissing(['title' => 'Compte Eve']);
        $this->getJson('/search?q=virement')->assertOk()->assertJsonFragment(['title' => 'Faire un virement']);
        $this->getJson('/search?q=a')->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_recherche_reservee_aux_connectes(): void
    {
        $this->getJson('/search?q=test')->assertStatus(401);
    }
}
