<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\EventAccountUpgradeRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\UserRepository;

class DashboardController extends Controller
{
    private AccountRepository $accountModel;

    public function __construct()
    {
        $this->accountModel = new AccountRepository();
    }

    public function index()
    {
        $userId = $this->getCurrentUserId();

        $data = $this->accountModel->getAccessibleAccounts($userId);
        $ownAccounts    = array_values(array_filter($data['own'], fn($a) => empty($a['internal'])));
        $internalAccounts = array_values(array_filter($data['own'], fn($a) => !empty($a['internal'])));
        $sharedAccounts = $data['shared'];

        // Calculer les soldes (courant + à venir) en une seule passe batch
        // pour éviter les requêtes N+1 (cf. IMPROVEMENTS.md §5).
        $allAccountIds = array_map(
            'intval',
            array_merge(
                array_column($ownAccounts, 'id'),
                array_column($internalAccounts, 'id'),
                array_column($sharedAccounts, 'id')
            )
        );
        $balances = $this->accountModel->getBalancesBatch($allAccountIds);

        $applyBalances = function (array &$accounts) use ($balances): void {
            foreach ($accounts as &$account) {
                $aid = (int) $account['id'];
                $account['balance']        = $balances[$aid]['balance'] ?? 0.0;
                $account['future_balance'] = $balances[$aid]['future_balance'] ?? 0.0;
                $account['pending_debits'] = $balances[$aid]['pending_debits'] ?? 0.0;
            }
            unset($account);
        };

        $applyBalances($ownAccounts);
        $applyBalances($internalAccounts);
        $applyBalances($sharedAccounts);

        // Totaux par devise : additionner des euros et des dollars n'a pas de sens.
        $totalsByCurrency = [];
        foreach ($ownAccounts as $account) {
            if (($account['type'] ?? '') === 'event') {
                continue;
            }
            $cur = (string) $account['currency'];
            $totalsByCurrency[$cur] ??= ['balance' => 0.0, 'pending_debits' => 0.0];
            $totalsByCurrency[$cur]['balance']        += (float) $account['balance'];
            $totalsByCurrency[$cur]['pending_debits'] += (float) ($account['pending_debits'] ?? 0.0);
        }
        // Devise principale en premier (EUR, puis par montant décroissant)
        uksort($totalsByCurrency, fn ($x, $y) => [$x !== 'EUR', -abs($totalsByCurrency[$x]['balance'])] <=> [$y !== 'EUR', -abs($totalsByCurrency[$y]['balance'])]);

        $user    = (new UserRepository())->find($userId);
        $isMinor = UserRepository::isMinorFromDate($user['birth_date'] ?? null);
        $eventLeaderboard = (new EventAccountUpgradeRepository())->getLeaderboard(10);

        return $this->render('dashboard/index', [
            'title'            => 'Tableau de bord',
            'ownAccounts'      => $ownAccounts,
            'internalAccounts' => $internalAccounts,
            'sharedAccounts'   => $sharedAccounts,
            'totalsByCurrency' => $totalsByCurrency,
            'isMinor'          => $isMinor,
            'eventLeaderboard' => $eventLeaderboard,
            'savingsGoals'     => (new \App\Repositories\SavingsGoalRepository())->forAccounts(
                array_map(fn ($a) => (int) $a['id'], array_merge($ownAccounts, $sharedAccounts))
            ),
        ]);
    }
}
