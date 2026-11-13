<?php

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CheckbookRepository;
use App\Repositories\LoanRepository;
use App\Repositories\PaymentCardRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;

/**
 * Fiche utilisateur de la modération : tout ce qui concerne une personne
 * (comptes, cartes, chéquiers, crédits, demandes, journal) sur une page.
 */
class ModerationUserController extends Controller
{
    public function show(string $id)
    {
        $userId = (int) $id;
        $user   = (new UserRepository())->find($userId);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/moderation/users');
        }

        $accountsRepo = new AccountRepository();
        $accounts     = $accountsRepo->getByUser($userId);
        $balances     = $accountsRepo->getBalancesBatch(array_map(fn ($a) => (int) $a['id'], $accounts));
        foreach ($accounts as &$a) {
            $a['balance'] = $balances[(int) $a['id']]['balance'] ?? 0.0;
        }
        unset($a);

        $audit = DB::table('audit_logs')
            ->leftJoin('users as actor', 'actor.id', '=', 'audit_logs.user_id')
            ->where(fn ($w) => $w->where('audit_logs.user_id', $userId)->orWhere('audit_logs.target_user_id', $userId))
            ->orderByDesc('audit_logs.id')->limit(25)
            ->get(['audit_logs.*', 'actor.username as actor_name'])
            ->map(fn ($r) => (array) $r)->all();

        $totals = [];
        foreach ($accounts as $a) {
            if (empty($a['disabled_at'])) {
                $totals[$a['currency']] = ($totals[$a['currency']] ?? 0) + (float) $a['balance'];
            }
        }

        return $this->render('moderation/user_show', [
            'title'      => 'Fiche — ' . $user['username'],
            'user'       => $user,
            'accounts'   => $accounts,
            'totals'     => $totals,
            'cards'      => (new PaymentCardRepository())->getByUser($userId),
            'checkbooks' => (new CheckbookRepository())->getByUser($userId),
            'loans'      => (new LoanRepository())->getForUser($userId),
            'tickets'    => (new TicketRepository())->getByUser($userId),
            'audit'      => $audit,
            'isSelf'     => $userId === (int) $this->getAuthenticatedUserId(),
        ]);
    }
}
