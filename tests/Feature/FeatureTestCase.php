<?php

namespace Tests\Feature;

use App\Repositories\UserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class FeatureTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $name = 'alice', string $role = 'user'): int
    {
        $users = new UserRepository();
        $id = $users->register($name, "{$name}@test.local", 'Secret1234!', '1990-01-01');
        if ($role !== 'user') {
            $users->updateRole($id, $role);
        }

        return $id;
    }
}
