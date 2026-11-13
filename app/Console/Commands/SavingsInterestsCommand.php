<?php

namespace App\Console\Commands;

use App\Batch\SavingsInterests;
use Illuminate\Console\Command;

class SavingsInterestsCommand extends Command
{
    protected $signature = 'bank:process-interests {--year= : Année de calcul (par défaut : l\'année écoulée)}';

    protected $description = 'Calcule les intérêts annuels des comptes épargne';

    public function handle(SavingsInterests $batch): int
    {
        $run = $batch->run([...($this->option('year') ? ['--year=' . $this->option('year')] : [])], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
