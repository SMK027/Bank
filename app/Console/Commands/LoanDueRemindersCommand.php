<?php

namespace App\Console\Commands;

use App\Batch\LoanDueReminders;
use Illuminate\Console\Command;

class LoanDueRemindersCommand extends Command
{
    protected $signature = 'bank:loan-due-reminders';

    protected $description = 'Rappelle les échéances de crédit des 3 prochains jours (alerte « Échéance proche »)';

    public function handle(LoanDueReminders $batch): int
    {
        return $batch->run([], fn (string $line) => $this->output->write($line))['exit'];
    }
}
