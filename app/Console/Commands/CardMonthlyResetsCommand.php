<?php

namespace App\Console\Commands;

use App\Batch\CardMonthlyResets;
use Illuminate\Console\Command;

class CardMonthlyResetsCommand extends Command
{
    protected $signature = 'bank:process-card-resets {--force : Exécute même si ce n\'est pas le 1er du mois}';

    protected $description = 'Remet à zéro le plafond mensuel des cartes à débit immédiat';

    public function handle(CardMonthlyResets $batch): int
    {
        $run = $batch->run([...($this->option('force') ? ['--force'] : [])], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
