<?php

namespace Tests\Feature;

use App\Support\Jwt;

class ApiTest extends FeatureTestCase
{
    public function test_api_mobile_exige_un_jwt_valide(): void
    {
        $this->getJson('/api/v1/mobile/status')->assertStatus(401)
            ->assertJson(['success' => false, 'message' => "Token d'authentification requis."]);
        $this->getJson('/api/v1/mobile/status', ['Authorization' => 'Bearer faux.jeton.x'])->assertStatus(401);
    }

    public function test_api_mobile_accepte_un_jwt_signe(): void
    {
        $id    = $this->makeUser('mod', 'moderator');
        $token = Jwt::encode(['user_id' => $id, 'global_role' => 'moderator']);

        $this->getJson('/api/v1/mobile/status', ['Authorization' => "Bearer {$token}"])->assertOk();
    }

    public function test_api_paiement_exige_des_identifiants(): void
    {
        $this->postJson('/api/v1/payments/debit', [])->assertStatus(401)
            ->assertJson(['message' => 'Authentification requise.']);
    }
}
