<?php

namespace Tests\Feature;

use App\Models\User;

class AccessControlTest extends FeatureTestCase
{
    public function test_moderation_refusee_aux_utilisateurs(): void
    {
        $this->actingAs(User::find($this->makeUser()))
            ->get('/moderation')->assertRedirect('/');
    }

    public function test_moderation_accessible_aux_moderateurs(): void
    {
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')))
            ->get('/moderation')->assertOk();
    }

    public function test_prise_de_main_exige_le_superviseur_pour_les_actions(): void
    {
        $modId  = $this->makeUser('mod', 'moderator');
        $userId = $this->makeUser('bob');

        $this->actingAs(User::find($modId))->post("/moderation/users/{$userId}/control/start")
            ->assertRedirect('/dashboard');
        $this->post("/moderation/users/{$userId}/suspend", ['reason' => 'x'])
            ->assertRedirectContains('/supervisor/bypass?feature=moderation.account_control_stepup');
    }
}
