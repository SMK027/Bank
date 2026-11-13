<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rattache une base créée par l'ancienne application (scripts SQL de
 * database/legacy-sql/) au système de migrations de Laravel.
 *
 * Idempotente : sans effet sur une base vide (le dump de schéma s'en charge)
 * ou déjà rattachée. À lancer avant `php artisan migrate` lors du déploiement.
 */
#[Signature('bank:adopt-legacy-schema')]
#[Description('Rattache une base de l\'ancienne application aux migrations Laravel')]
class AdoptLegacySchema extends Command
{
    public const BASELINE = '2026_11_13_000000_legacy_baseline';

    /** Codes MariaDB tolérés lors du rejeu : colonne, index ou table déjà présents. */
    private const IGNORED_ERRORS = [1050, 1060, 1061];

    public function handle(): int
    {
        /** @var MigrationRepositoryInterface $repository */
        $repository = $this->laravel->make('migration.repository');

        if (! Schema::hasTable('accounts')) {
            $this->components->info('Base vide : le schéma sera créé par `php artisan migrate`.');

            return self::SUCCESS;
        }

        if ($repository->repositoryExists() && in_array(self::BASELINE, $repository->getRan(), true)) {
            $this->components->info('Base déjà rattachée aux migrations Laravel.');

            return self::SUCCESS;
        }

        $this->components->info('Base historique détectée : mise à niveau via les scripts SQL…');
        $pdo = DB::connection()->getPdo();

        foreach (glob(database_path('legacy-sql/*.sql')) ?: [] as $file) {
            try {
                $pdo->exec((string) file_get_contents($file));
                $this->components->twoColumnDetail(basename($file), '<fg=green>OK</>');
            } catch (\PDOException $e) {
                if (! in_array((int) ($e->errorInfo[1] ?? 0), self::IGNORED_ERRORS, true)) {
                    $this->components->error(basename($file).' : '.$e->getMessage());

                    return self::FAILURE;
                }
                $this->components->twoColumnDetail(basename($file), '<fg=yellow>déjà appliquée</>');
            }
        }

        if (! $repository->repositoryExists()) {
            $repository->createRepository();
        }
        $repository->log(self::BASELINE, 1);

        $this->components->info('Base rattachée. Lancez maintenant `php artisan migrate`.');

        return self::SUCCESS;
    }
}
