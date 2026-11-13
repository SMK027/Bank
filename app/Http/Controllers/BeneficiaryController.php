<?php

namespace App\Http\Controllers;

use App\Repositories\AuditLogRepository;
use App\Repositories\BeneficiaryRepository;
use App\Repositories\FriendshipRepository;

/**
 * Carnet de bénéficiaires : les amis vers lesquels l'utilisateur peut virer
 * de l'argent en deux clics depuis le formulaire de virement.
 */
class BeneficiaryController extends Controller
{
    public function index()
    {
        $userId        = (int) $this->getCurrentUserId();
        $beneficiaries = (new BeneficiaryRepository())->listForUser($userId);
        $already       = array_flip(array_map('intval', array_column($beneficiaries, 'beneficiary_user_id')));
        $candidates    = array_values(array_filter(
            (new FriendshipRepository())->getFriends($userId),
            fn (array $f) => !isset($already[(int) $f['friend_id']])
        ));

        return $this->render('beneficiaries/index', [
            'title'         => 'Bénéficiaires',
            'beneficiaries' => $beneficiaries,
            'candidates'    => $candidates,
        ]);
    }

    public function store()
    {
        $userId   = (int) $this->getCurrentUserId();
        $friendId = (int) request()->post('friend_id');
        $repo     = new BeneficiaryRepository();

        if (!(new FriendshipRepository())->areFriends($userId, $friendId)) {
            $this->setFlash('danger', 'Seuls vos amis peuvent être ajoutés comme bénéficiaires.');
            $this->redirect('/beneficiaries');
        }
        if ($repo->findForUser($userId, $friendId)) {
            $this->setFlash('info', 'Ce bénéficiaire est déjà dans votre carnet.');
            $this->redirect('/beneficiaries');
        }
        if (!$repo->receivingAccountFor($friendId)) {
            $this->setFlash('warning', 'Cet ami n\'a pas de compte pouvant recevoir un virement pour le moment.');
            $this->redirect('/beneficiaries');
        }

        $repo->add($userId, $friendId, request()->post('label'));
        AuditLogRepository::log($userId, 'beneficiary.add', ['beneficiary_user_id' => $friendId], targetUserId: $friendId);
        $this->setFlash('success', 'Bénéficiaire ajouté.');
        $this->redirect('/beneficiaries');
    }

    public function destroy(string $id)
    {
        $userId = (int) $this->getCurrentUserId();
        $repo   = new BeneficiaryRepository();
        $row    = $repo->find((int) $id);

        if (!$row || (int) $row['user_id'] !== $userId) {
            $this->setFlash('danger', 'Bénéficiaire introuvable.');
            $this->redirect('/beneficiaries');
        }

        $repo->delete((int) $id);
        AuditLogRepository::log($userId, 'beneficiary.remove', ['beneficiary_user_id' => (int) $row['beneficiary_user_id']]);
        $this->setFlash('success', 'Bénéficiaire retiré du carnet.');
        $this->redirect('/beneficiaries');
    }
}
