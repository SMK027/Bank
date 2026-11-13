<?php

namespace Tests\Feature;

use App\Models\User;

class ModerationUserTest extends FeatureTestCase
{
    public function test_fiche_utilisateur_reservee_aux_moderateurs(): void
    {
        $bob = $this->makeUser('bob');
        $this->actingAs(User::find($bob))->post('/accounts/create', ['name' => 'Courant de Bob', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);

        $this->actingAs(User::find($this->makeUser('mod', 'moderator')))
            ->get("/moderation/users/{$bob}")->assertOk()
            ->assertSee('bob@test.local')->assertSee('Courant de Bob')->assertSee('Prendre la main');

        $this->actingAs(User::find($this->makeUser('eve')))->get("/moderation/users/{$bob}")->assertRedirect('/');
        $this->actingAs(User::find($this->makeUser('mod2', 'moderator')))->get('/moderation/users/999999')->assertRedirect('/moderation/users');
    }
}
