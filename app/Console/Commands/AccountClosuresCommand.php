<?php

namespace App\Console\Commands;

use App\Batch\AccountClosures;
use Illuminate\Console\Command;

class AccountClosuresCommand extends Command
{
    protected $signature = 'bank:process-account-closures {--force : Clôture immédiate, sans attendre la fin du mois}';

    protected $description = 'Clôture définitivement les comptes désactivés';

    public function handle(AccountClosures $batch): int
    {
        $run = $batch->run([...($this->option('force') ? ['--force'] : [])], fn (string $line) => $this->output->write($line));

        return $run['exit'];
    }
}
