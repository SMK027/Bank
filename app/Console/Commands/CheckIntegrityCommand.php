<?php

namespace App\Console\Commands;

use App\Repositories\AccountRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle de cohérence des données.
 *
 * Erreurs : données contradictoires qui ne devraient jamais exister.
 * Points d'attention : situations cohérentes mais qui demandent une action
 * (crédit sans compte, découvert dépassé, traitement planifié en retard…).
 *
 * Code de sortie 1 en cas d'erreur (utilisable en supervision).
 */
class CheckIntegrityCommand extends Command
{
    protected $signature = 'bank:check-integrity {--details : Afficher les identifiants concernés}';

    protected $description = 'Vérifie la cohérence des données bancaires (erreurs et points d\'attention)';

    public function handle(): int
    {
        $now = date('Y-m-d H:i:s');

        $errors = [
            'Virement réussi sans ses deux opérations' =>
                "SELECT id FROM transfers WHERE status = 'success' AND (debit_tx_id IS NULL OR credit_tx_id IS NULL)",
            'Virement dont les opérations ne correspondent pas (comptes ou sens)' =>
                "SELECT tr.id FROM transfers tr JOIN transactions d ON d.id = tr.debit_tx_id JOIN transactions c ON c.id = tr.credit_tx_id
                 WHERE d.account_id <> tr.from_account_id OR c.account_id <> tr.to_account_id OR d.type <> 'expense' OR c.type <> 'income'",
            'Virement dont le débit ne correspond pas au montant' =>
                "SELECT tr.id FROM transfers tr JOIN transactions d ON d.id = tr.debit_tx_id WHERE ABS(d.amount - tr.amount) > 0.005",
            'Prélèvement réussi sans opération de débit (compte existant)' =>
                "SELECT id FROM direct_debits WHERE status = 'success' AND debit_tx_id IS NULL",
            'Échéance payée sans opération alors que le compte du crédit existe' =>
                "SELECT i.id FROM loan_installments i JOIN loans l ON l.id = i.loan_id WHERE i.status = 'paid' AND i.transaction_id IS NULL AND l.account_id IS NOT NULL",
            'Crédit débloqué sans opération alors que son compte existe' =>
                "SELECT id FROM loans WHERE disburse_funds = 1 AND accepted_at IS NOT NULL AND credit_tx_id IS NULL AND account_id IS NOT NULL AND status IN ('active', 'closed')",
            'Montant remboursé d\'un crédit ≠ somme des échéances payées' =>
                "SELECT l.id FROM loans l LEFT JOIN (SELECT loan_id, SUM(amount) s FROM loan_installments WHERE status = 'paid' GROUP BY loan_id) p ON p.loan_id = l.id
                 WHERE ABS(COALESCE(p.s, 0) - l.amount_repaid) > 0.01",
            'Crédit soldé ou annulé avec des échéances encore en attente' =>
                "SELECT DISTINCT l.id FROM loans l JOIN loan_installments i ON i.loan_id = l.id WHERE l.status IN ('closed', 'cancelled', 'rejected') AND i.status = 'pending'",
            'Intérêts confirmés sans opération' =>
                "SELECT id FROM savings_interests WHERE status = 'confirmed' AND transaction_id IS NULL",
            'Opération de montant nul ou négatif, ou de type inconnu' =>
                "SELECT id FROM transactions WHERE amount <= 0 OR type NOT IN ('income', 'expense')",
            'Compte de type inconnu' =>
                'SELECT id FROM accounts WHERE type IS NULL OR type NOT IN (' . implode(',', array_map(fn ($t) => "'{$t}'", array_keys(AccountRepository::TYPES))) . ')',
            'Carte active sur un compte résilié' =>
                "SELECT c.id FROM payment_cards c JOIN accounts a ON a.id = c.account_id WHERE c.status = 'active' AND a.disabled_at IS NOT NULL",
            'Carte dont le titulaire n\'est pas celui du compte' =>
                'SELECT c.id FROM payment_cards c JOIN accounts a ON a.id = c.account_id WHERE c.user_id <> a.user_id',
            'Adresse e-mail en double' =>
                'SELECT MIN(id) FROM users GROUP BY LOWER(email) HAVING COUNT(*) > 1',
            'Utilisateur sans numéro de compte (connexion par PIN impossible)' =>
                'SELECT id FROM users WHERE account_number IS NULL',
            'Bénéficiaire qui n\'est plus un ami' =>
                "SELECT b.id FROM beneficiaries b WHERE NOT EXISTS (SELECT 1 FROM friendships f WHERE f.status = 'accepted'
                 AND ((f.requester_id = b.user_id AND f.recipient_id = b.beneficiary_user_id) OR (f.recipient_id = b.user_id AND f.requester_id = b.beneficiary_user_id)))",
        ];

        $warnings = [
            'Crédit actif sans compte de prélèvement (compte clôturé, à réaffecter)' =>
                "SELECT id FROM loans WHERE status = 'active' AND account_id IS NULL",
            'Crédit actif sans aucune échéance en attente' =>
                "SELECT l.id FROM loans l WHERE l.status = 'active' AND NOT EXISTS (SELECT 1 FROM loan_installments i WHERE i.loan_id = l.id AND i.status = 'pending')",
            'Compte au-delà du découvert autorisé' => null, // calculé ci-dessous
            'Compte d\'épargne au-delà de son plafond' => null,
            'Compte gelé sans motif' =>
                "SELECT id FROM accounts WHERE frozen = 1 AND (frozen_reason IS NULL OR frozen_reason = '')",
            'Virement planifié en retard (planificateur arrêté ?)' =>
                "SELECT id FROM transfers WHERE status = 'pending' AND scheduled_at < '{$now}' - INTERVAL 1 HOUR",
            'Virement permanent en retard (planificateur arrêté ?)' =>
                "SELECT id FROM recurring_transfers WHERE status = 'active' AND next_execution_at < '{$now}' - INTERVAL 1 HOUR",
            'Prélèvement planifié en retard (planificateur arrêté ?)' =>
                "SELECT id FROM direct_debits WHERE status = 'scheduled' AND scheduled_at < '{$now}' - INTERVAL 1 HOUR",
            'Échéance de crédit en retard (planificateur arrêté ?)' =>
                "SELECT id FROM loan_installments WHERE status = 'pending' AND due_date < CURDATE()",
        ];

        // Soldes : une seule requête groupée
        $accounts = DB::table('accounts')->whereNull('disabled_at')->where('type', '<>', 'event')->get();
        $balances = (new AccountRepository())->getBalancesBatch($accounts->pluck('id')->map(fn ($v) => (int) $v)->all());
        $overdrawn = $overCap = [];
        foreach ($accounts as $a) {
            $b     = $balances[(int) $a->id]['balance'] ?? 0.0;
            $limit = AccountRepository::typeAllowsOverdraft($a->type) ? (float) $a->overdraft : 0.0;
            if ($b < -$limit - 0.004) {
                $overdrawn[] = $a->id;
            }
            if (AccountRepository::typeHasCap($a->type) && (float) $a->cap > 0 && $b > (float) $a->cap + 0.004) {
                $overCap[] = $a->id;
            }
        }

        $errorCount = $this->section('Erreurs', $errors, 'error');
        $this->section('Points d\'attention', $warnings, 'warn', [
            'Compte au-delà du découvert autorisé' => $overdrawn,
            'Compte d\'épargne au-delà de son plafond' => $overCap,
        ]);

        $this->newLine();
        $errorCount === 0
            ? $this->components->info('Aucune incohérence détectée.')
            : $this->components->error("{$errorCount} incohérence(s) détectée(s).");

        return $errorCount === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return int nombre de lignes en anomalie */
    private function section(string $title, array $checks, string $level, array $precomputed = []): int
    {
        $this->newLine();
        $this->line("<options=bold>{$title}</>");
        $total = 0;
        foreach ($checks as $label => $sql) {
            $ids = $sql === null ? ($precomputed[$label] ?? []) : array_map(fn ($r) => (array_values((array) $r))[0], DB::select($sql));
            $n = count($ids);
            $total += $n;
            $status = $n === 0 ? '<fg=green>OK</>' : ($level === 'error' ? "<fg=red>{$n}</>" : "<fg=yellow>{$n}</>");
            $details = $n > 0 && $this->option('details') ? ' <fg=gray>#' . implode(', #', array_slice($ids, 0, 20)) . ($n > 20 ? '…' : '') . '</>' : '';
            $this->components->twoColumnDetail($label . $details, $status);
        }
        return $total;
    }
}
