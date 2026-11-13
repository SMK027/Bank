<?php

namespace App\Console\Commands;

use App\Batch\LoanInstallments;
use Illuminate\Console\Command;

class LoanInstallmentsCommand extends Command
{
    protected $signature = 'bank:process-loan-installments';

    protected $description = 'Prélève les échéances de crédit échues';

    public function handle(LoanInstallments $batch): int
    {
        $run = $batch->run([], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
