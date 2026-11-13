<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tâches planifiées (remplacent les entrées de docker/crontab).
| Le conteneur exécute `php artisan schedule:run` chaque minute.
| Les journaux restent dans data/*.log, comme avec l'ancienne crontab.
*/

// Opérations programmées échues (virements, prélèvements, mandats, débits différés…)
Schedule::command('bank:process-scheduled')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(base_path('data/scheduled-cron.log'));

// Intérêts annuels des comptes épargne — 1er janvier à minuit
Schedule::command('bank:process-interests')
    ->yearlyOn(1, 1, '00:00')
    ->appendOutputTo(base_path('data/interests-cron.log'));

// Clôture définitive des comptes désactivés — tous les jours à 02h00
Schedule::command('bank:process-account-closures')
    ->dailyAt('02:00')
    ->appendOutputTo(base_path('data/closures-cron.log'));

// Échéances de crédits — tous les jours à 06h00
Schedule::command('bank:process-loan-installments')
    ->dailyAt('06:00')
    ->appendOutputTo(base_path('data/loans-cron.log'));

// Plafond mensuel des cartes à débit immédiat — 1er du mois à 00h05
Schedule::command('bank:process-card-resets')
    ->monthlyOn(1, '00:05')
    ->appendOutputTo(base_path('data/card-resets-cron.log'));

// Rappel des échéances de crédit à 3 jours — tous les jours à 08h00
Schedule::command('bank:loan-due-reminders')
    ->dailyAt('08:00')
    ->appendOutputTo(base_path('data/loan-reminders-cron.log'));

// Contrôle de cohérence des données — tous les jours à 03h00
Schedule::command('bank:check-integrity --details')
    ->dailyAt('03:00')
    ->appendOutputTo(base_path('data/integrity-check.log'));
