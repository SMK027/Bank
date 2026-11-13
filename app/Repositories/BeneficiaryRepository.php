<?php

namespace App\Repositories;

/**
 * Carnet de bénéficiaires (amis vers lesquels on peut virer de l'argent).
 */
class BeneficiaryRepository extends Repository
{
    protected string $table = 'beneficiaries';

    /** Types de comptes pouvant recevoir un virement d'un bénéficiaire. */
    public const RECEIVING_TYPES = ['standard', 'pro', 'joint', 'online'];

    /**
     * Bénéficiaires d'un utilisateur, avec le nom de l'ami et son compte de réception.
     */
    public function listForUser(int $userId): array
    {
        $stmt = $this->getPdo()->prepare(
            'SELECT b.*, u.username
             FROM beneficiaries b JOIN users u ON u.id = b.beneficiary_user_id
             WHERE b.user_id = ?
             ORDER BY COALESCE(b.label, u.username)'
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['receiving_account'] = $this->receivingAccountFor((int) $r['beneficiary_user_id']);
        }

        return $rows;
    }

    public function findForUser(int $userId, int $beneficiaryUserId): ?array
    {
        return $this->findOneBy(['user_id' => $userId, 'beneficiary_user_id' => $beneficiaryUserId]);
    }

    public function add(int $userId, int $beneficiaryUserId, ?string $label): int
    {
        return $this->create([
            'user_id'             => $userId,
            'beneficiary_user_id' => $beneficiaryUserId,
            'label'               => $label !== null && trim($label) !== '' ? mb_substr(trim($label), 0, 80) : null,
        ]);
    }

    /**
     * Compte de réception principal d'un utilisateur : son plus ancien compte
     * actif d'un type courant (jamais interne, désactivé, gelé ou masqué).
     */
    public function receivingAccountFor(int $userId): ?array
    {
        $in = implode(',', array_fill(0, count(self::RECEIVING_TYPES), '?'));
        $stmt = $this->getPdo()->prepare(
            "SELECT id, name, currency FROM accounts
             WHERE user_id = ? AND type IN ({$in})
               AND disabled_at IS NULL AND COALESCE(internal, 0) = 0
               AND COALESCE(frozen, 0) = 0 AND COALESCE(hidden_from_owner, 0) = 0
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute(array_merge([$userId], self::RECEIVING_TYPES));
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
