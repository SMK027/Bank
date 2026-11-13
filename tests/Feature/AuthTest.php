<?php

namespace Tests\Feature;

use App\Http\Middleware\ValidateCsrfToken;
use App\Repositories\UserRepository;
use Illuminate\Http\Request;

class AuthTest extends FeatureTestCase
{
    public function test_pages_publiques(): void
    {
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    public function test_invite_redirige_vers_connexion(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertSame('Vous devez être connecté.', session('flash')['message']);
    }

    public function test_connexion_et_deconnexion(): void
    {
        $id = $this->makeUser();

        $this->post('/login', ['email' => 'alice@test.local', 'password' => 'Secret1234!'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(\App\Models\User::find($id));
        $this->get('/dashboard')->assertOk()->assertSee('Tableau de bord');

        $this->get('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_mauvais_mot_de_passe(): void
    {
        $this->makeUser();
        $this->post('/login', ['email' => 'alice@test.local', 'password' => 'faux'])->assertRedirect();
        $this->assertGuest();
    }

    public function test_compte_suspendu_deconnecte_en_cours_de_session(): void
    {
        $id = $this->makeUser();
        $this->post('/login', ['email' => 'alice@test.local', 'password' => 'Secret1234!']);

        (new UserRepository())->update($id, ['status' => 'banned']);
        $this->withSession(['status_checked_at' => 0])->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_champ_csrf_historique_accepte(): void
    {
        $request = Request::create('/x', 'POST', ['csrf_token' => 'abc']);
        $method  = new \ReflectionMethod(ValidateCsrfToken::class, 'getTokenFromRequest');

        $this->assertSame('abc', $method->invoke($this->app->make(ValidateCsrfToken::class), $request));
    }
}
