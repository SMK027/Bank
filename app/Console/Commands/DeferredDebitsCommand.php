<?php

namespace App\Console\Commands;

use App\Batch\DeferredDebits;
use Illuminate\Console\Command;

class DeferredDebitsCommand extends Command
{
    protected $signature = 'bank:process-deferred-debits';

    protected $description = 'Exécute les débits différés arrivés en fin de période';

    public function handle(DeferredDebits $batch): int
    {
        $run = $batch->run([], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
