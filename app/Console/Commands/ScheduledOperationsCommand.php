<?php

namespace App\Console\Commands;

use App\Batch\ScheduledOperations;
use Illuminate\Console\Command;

class ScheduledOperationsCommand extends Command
{
    protected $signature = 'bank:process-scheduled';

    protected $description = 'Exécute les opérations programmées échues (virements, prélèvements, mandats…)';

    public function handle(ScheduledOperations $batch): int
    {
        $run = $batch->run([], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
