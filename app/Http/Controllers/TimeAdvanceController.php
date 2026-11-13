<?php

namespace App\Http\Controllers;

use App\Batch\TimeAdvance;
use App\Repositories\AuditLogRepository;
use App\Repositories\FeatureFlagRepository;

/**
 * Simulation « Avancer le temps » (modération, derrière un feature flag).
 */
class TimeAdvanceController extends Controller
{
    public function run()
    {
        // Contrôle strict : contrairement aux autres drapeaux, les modérateurs
        // ne contournent pas celui-ci.
        if (!FeatureFlagRepository::isEnabled('moderation.time_travel', false)) {
            $this->setFlash('danger', 'La simulation « Avancer le temps » est désactivée (Modération → Fonctionnalités).');
            $this->redirect('/moderation');
        }

        $days = (int) request()->post('days');
        if (!in_array($days, TimeAdvance::ALLOWED_DAYS, true)) {
            $this->setFlash('danger', 'Durée non autorisée.');
            $this->redirect('/moderation');
        }

        $run = (new TimeAdvance())->run(['--days=' . $days]);
        @file_put_contents(base_path('data/time-advance.log'),
            sprintf("[%s] === Avance de %d jours par le modérateur #%d ===\n", date('Y-m-d H:i:s'), $days, $this->getAuthenticatedUserId()) . $run['output'] . "\n",
            FILE_APPEND);
        AuditLogRepository::log($this->getAuthenticatedUserId(), 'moderation.time_advance', ['days' => $days, 'shifted' => $run['result']['shifted'] ?? 0]);

        $this->setFlash('success', sprintf('Temps avancé de %d jours : %d échéance(s) rapprochée(s), traitements exécutés.', $days, $run['result']['shifted'] ?? 0));
        $this->redirect('/moderation');
    }
}
