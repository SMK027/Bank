<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Utilisateur authentifiable (garde « web » de Laravel).
 *
 * La logique métier sur les utilisateurs (recherche, statut, profil pro…)
 * reste dans App\Repositories\UserRepository ; ce modèle sert à
 * l'authentification et aux contrôles d'accès.
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $global_role  'user' | 'moderator'
 * @property string $status       'active' | 'suspended' | 'banned'
 */
class User extends Authenticatable
{
    /** La table ne possède pas de colonne remember_token. */
    protected $rememberTokenName = '';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'pin_hash'];

    protected function casts(): array
    {
        return [
            'password'            => 'hashed',
            'pin_must_change'     => 'boolean',
            'is_professional'     => 'boolean',
            'birth_date'          => 'date',
            'suspended_until'     => 'datetime',
            'pos_suspended_at'    => 'datetime',
            'pos_suspended_until' => 'datetime',
        ];
    }

    public function isModerator(): bool
    {
        return $this->global_role === 'moderator';
    }
}
