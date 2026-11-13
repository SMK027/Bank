<?php

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\SavingsGoalRepository;

/**
 * Définition / suppression de l'objectif d'épargne d'un compte.
 */
class SavingsGoalController extends Controller
{
    public function save(string $id)
    {
        $account = $this->ownedSavingsAccount((int) $id);
        $name    = trim((string) request()->post('name', ''));
        $target  = parse_amount(request()->post('target_amount', '0')) ?? 0.0;
        $rawDate = trim((string) request()->post('target_date', ''));
        $date    = $rawDate !== '' ? \DateTime::createFromFormat('!Y-m-d', $rawDate) : null;

        if ($name === '' || mb_strlen($name) > 80 || $target <= 0 || $target > 1e12) {
            $this->setFlash('danger', 'Indiquez un nom (80 caractères max.) et un montant cible positif.');
            $this->redirect('/accounts/' . (int) $account['id']);
        }
        $cap = (float) ($account['cap'] ?? 0);
        if ($cap > 0 && $target > $cap) {
            $this->setFlash('danger', sprintf(
                'L\'objectif ne peut pas dépasser le plafond du compte (%s %s).',
                number_format($cap, 2, ',', ' '),
                $account['currency'] ?? ''
            ));
            $this->redirect('/accounts/' . (int) $account['id']);
        }
        if ($rawDate !== '' && (!$date || $date < new \DateTime('today'))) {
            $this->setFlash('danger', 'La date cible doit être aujourd\'hui ou plus tard.');
            $this->redirect('/accounts/' . (int) $account['id']);
        }

        (new SavingsGoalRepository())->save((int) $account['id'], $name, round($target, 2), $date?->format('Y-m-d'));
        AuditLogRepository::log($this->getCurrentUserId(), 'savings_goal.save',
            ['account_id' => (int) $account['id'], 'target' => $target, 'date' => $date?->format('Y-m-d')]);
        $this->setFlash('success', 'Objectif d\'épargne enregistré.');
        $this->redirect('/accounts/' . (int) $account['id']);
    }

    public function destroy(string $id)
    {
        $account = $this->ownedSavingsAccount((int) $id);
        $repo    = new SavingsGoalRepository();
        if ($goal = $repo->forAccount((int) $account['id'])) {
            $repo->delete((int) $goal['id']);
            AuditLogRepository::log($this->getCurrentUserId(), 'savings_goal.delete', ['account_id' => (int) $account['id']]);
        }
        $this->setFlash('success', 'Objectif supprimé.');
        $this->redirect('/accounts/' . (int) $account['id']);
    }

    /** Compte d'épargne dont l'utilisateur est titulaire (ou modérateur). */
    private function ownedSavingsAccount(int $accountId): array
    {
        $accounts = new AccountRepository();
        $account  = $accounts->find($accountId);
        if (!$account || !($accounts->isOwner($accountId, (int) $this->getCurrentUserId()) || $this->isModerator())) {
            $this->setFlash('danger', 'Accès refusé.');
            $this->redirect('/dashboard');
        }
        if (!SavingsGoalRepository::eligible($account['type'] ?? null)) {
            $this->setFlash('danger', 'Les objectifs sont réservés aux comptes d\'épargne.');
            $this->redirect('/accounts/' . $accountId);
        }
        return $account;
    }
}
