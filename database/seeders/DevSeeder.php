<?php

namespace Database\Seeders;

use App\Repositories\SupervisorRepository;
use App\Repositories\UserRepository;
use Illuminate\Database\Seeder;

/**
 * Comptes de connexion par défaut pour le développement.
 * N'insère rien si les comptes existent déjà (ré-exécution sans danger).
 *
 * Usage : php artisan db:seed
 */
class DevSeeder extends Seeder
{
    private const USERS = [
        'admin' => ['username' => 'admin', 'email' => 'admin@bankapp.local', 'password' => 'Admin1234!', 'birth_date' => '1990-01-01', 'role' => 'moderator', 'pin' => '000000'],
        'user'  => ['username' => 'demo',  'email' => 'demo@bankapp.local',  'password' => 'Demo1234!',  'birth_date' => '1995-06-15', 'role' => 'user',      'pin' => '123456'],
    ];

    private const SUPERVISOR = ['first_name' => 'Super', 'last_name' => 'Viseur', 'supervisor_id' => 'SUPERVISOR01', 'pin' => '135790'];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->error('Jeu de données de développement : refusé en production.');

            return;
        }

        $users       = new UserRepository();
        $supervisors = new SupervisorRepository();
        $ids         = [];

        foreach (self::USERS as $key => $def) {
            if ($existing = $users->findByEmail($def['email'])) {
                $this->command->line("- Utilisateur « {$def['username']} » existe déjà (id {$existing['id']}), inchangé.");
                $ids[$key] = (int) $existing['id'];
                continue;
            }

            $id = $users->register($def['username'], $def['email'], $def['password'], $def['birth_date']);
            $users->setPin($id, $def['pin']);
            if ($def['role'] !== 'user') {
                $users->updateRole($id, $def['role']);
            }
            $ids[$key] = $id;
            $this->command->info("+ Utilisateur « {$def['username']} » créé (id {$id}, rôle {$def['role']}).");
        }

        $sup = self::SUPERVISOR;
        if ($supervisors->findBySupervisorId($sup['supervisor_id']) === null) {
            $supervisors->createSupervisor($sup['first_name'], $sup['last_name'], $sup['supervisor_id'], $sup['pin'], $ids['admin']);
            $this->command->info("+ Superviseur « {$sup['supervisor_id']} » créé.");
        }

        $this->command->newLine();
        $this->command->line('Admin (modérateur)   : admin@bankapp.local / Admin1234!  (PIN 000000)');
        $this->command->line('Utilisateur standard : demo@bankapp.local / Demo1234!  (PIN 123456)');
        $this->command->line('Superviseur          : SUPERVISOR01 / PIN 135790');
    }
}
