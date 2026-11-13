<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\BudgetRepository;
use App\Repositories\TransactionRepository;

class BudgetController extends Controller
{
    public function index()
    {
        $userId = $this->getCurrentUserId();

        // Mois sélectionné (défaut : mois courant)
        $month = request()->query('month') ?? date('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }

        // Navigation mois précédent / suivant
        $prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
        $nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
        $isCurrentMonth = ($month === date('Y-m'));

        // Comptes personnels actifs de l'utilisateur (hors internes)
        $accountModel  = new AccountRepository();
        $data          = $accountModel->getAccessibleAccounts($userId);
        $ownAccountIds = array_column(
            array_filter(
                $data['own'],
                fn($a) => empty($a['internal'])
                    && empty($a['disabled_at'])
                    && AccountRepository::typeAllowsBudget((string) ($a['type'] ?? ''))
            ),
            'id'
        );

        // Dépenses réelles par catégorie pour le mois sélectionné
        $txModel          = new TransactionRepository();
        $spentByCategory  = $txModel->getMonthlyExpensesByCategory(
            array_map('intval', $ownAccountIds),
            $month
        );

        // Budgets définis par l'utilisateur
        $budgetModel = new BudgetRepository();
        $budgets     = $budgetModel->getForUser($userId);

        // Toutes les catégories pertinentes (dépenses + budgets définis)
        $allCategories = array_values(array_unique(array_merge(
            array_keys($spentByCategory),
            array_keys($budgets)
        )));
        usort($allCategories, fn($a, $b) => strcmp($a, $b));

        // Total dépensé ce mois
        $totalSpent = array_sum($spentByCategory);

        return $this->render('budget/index', [
            'title'             => 'Budgets mensuels',
            'month'             => $month,
            'prevMonth'         => $prevMonth,
            'nextMonth'         => $nextMonth,
            'isCurrentMonth'    => $isCurrentMonth,
            'spentByCategory'   => $spentByCategory,
            'budgets'           => $budgets,
            'allCategories'     => $allCategories,
            'totalSpent'        => $totalSpent,
            'expenseCategories' => TransactionRepository::EXPENSE_CATEGORIES,
        ]);
    }

    public function save()
    {
        $userId = $this->getCurrentUserId();

        $category = trim(request()->post('category') ?? '');
        $limit    = parse_amount(request()->post('monthly_limit') ?? '0');
        $month    = request()->post('month') ?? date('Y-m');

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }

        if (!array_key_exists($category, TransactionRepository::EXPENSE_CATEGORIES)) {
            $this->setFlash('danger', 'Catégorie de dépense invalide.');
            $this->redirect('/budget?month=' . urlencode($month));
            return;
        }

        if ($limit === null || $limit < 0) {
            $this->setFlash('danger', 'Le plafond doit être un montant positif (0 pour supprimer le budget).');
            $this->redirect('/budget?month=' . urlencode($month));
            return;
        }

        $budgetModel = new BudgetRepository();
        if ($limit == 0) {
            $budgetModel->deleteForCategory($userId, $category);
            $this->setFlash('success', 'Budget supprimé pour « ' . $category . ' ».');
        } else {
            $budgetModel->upsert($userId, $category, $limit);
            $this->setFlash('success', 'Budget mis à jour pour « ' . $category . ' ».');
        }

        $this->redirect('/budget?month=' . urlencode($month));
    }
}
