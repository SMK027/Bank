<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Intégrité référentielle.
 *
 * 21 colonnes faisaient référence à un compte ou à une opération sans clé
 * étrangère. La clôture définitive d'un compte (suppression) laissait donc
 * des références mortes : paiements par carte, intérêts, prélèvements,
 * échéances de crédit… pointant vers des comptes ou opérations disparus.
 *
 * 1. Réparation des données existantes :
 *    - référence vers une opération disparue → NULL (l'historique reste) ;
 *    - ligne qui n'a de sens qu'avec son compte (intérêts, améliorations du
 *      tycoon, prélèvement sur un compte supprimé) → supprimée ;
 *    - paiement par carte d'un compte supprimé → conservé côté marchand,
 *      références côté client mises à NULL.
 * 2. Ajout des clés étrangères (CASCADE / SET NULL) pour que cela ne se
 *    reproduise plus.
 *
 * audit_logs.target_account_id reste volontairement sans contrainte : le
 * journal doit garder la trace d'un compte supprimé.
 */
return new class extends Migration
{
    /** [table, colonne, table cible, règle de suppression] */
    private const FOREIGN_KEYS = [
        ['savings_interests',      'account_id',            'accounts',      'CASCADE'],
        ['savings_interests',      'transaction_id',        'transactions',  'SET NULL'],
        ['event_account_upgrades', 'account_id',            'accounts',      'CASCADE'],
        ['api_payments',           'account_id',            'accounts',      'SET NULL'],
        ['api_payments',           'card_id',               'payment_cards', 'SET NULL'],
        ['api_payments',           'transaction_id',        'transactions',  'SET NULL'],
        ['api_payments',           'credit_transaction_id', 'transactions',  'SET NULL'],
        ['api_payments',           'deferred_debit_id',     'deferred_debits', 'SET NULL'],
        ['api_payment_refunds',    'customer_tx_id',        'transactions',  'SET NULL'],
        ['api_payment_refunds',    'merchant_tx_id',        'transactions',  'SET NULL'],
        ['deferred_debits',        'transaction_id',        'transactions',  'SET NULL'],
        ['direct_debits',          'from_account_id',       'accounts',      'SET NULL'],
        ['direct_debits',          'to_account_id',         'accounts',      'CASCADE'],
        ['direct_debits',          'debit_tx_id',           'transactions',  'SET NULL'],
        ['direct_debits',          'credit_tx_id',          'transactions',  'SET NULL'],
        ['loans',                  'credit_tx_id',          'transactions',  'SET NULL'],
        ['loans',                  'cancel_tx_id',          'transactions',  'SET NULL'],
        ['loan_installments',      'transaction_id',        'transactions',  'SET NULL'],
        ['loan_installments',      'refund_tx_id',          'transactions',  'SET NULL'],
        ['payment_requests',       'to_account_id',         'accounts',      'SET NULL'],
        ['transfers',              'debit_tx_id',           'transactions',  'CASCADE'],
        ['transfers',              'credit_tx_id',          'transactions',  'CASCADE'],
    ];

    public function up(): void
    {
        $report = [];

        foreach (self::FOREIGN_KEYS as [$table, $column, $target, $rule]) {
            $orphans = "`{$table}`.`{$column}` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `{$target}` x WHERE x.id = `{$table}`.`{$column}`)";
            $n = $rule === 'CASCADE'
                ? DB::affectingStatement("DELETE FROM `{$table}` WHERE {$orphans}")
                : DB::affectingStatement("UPDATE `{$table}` SET `{$column}` = NULL WHERE {$orphans}");
            if ($n > 0) {
                $report["{$table}.{$column}"] = ($rule === 'CASCADE' ? 'supprimées : ' : 'déréférencées : ') . $n;
            }
        }

        // Notifications pointant vers un compte supprimé : lien retiré.
        $n = DB::affectingStatement(
            "UPDATE notifications SET link = NULL
             WHERE link REGEXP '^/accounts/[0-9]+([/?#].*)?$'
               AND CAST(REGEXP_REPLACE(link, '^/accounts/([0-9]+).*$', '\\\\1') AS UNSIGNED) NOT IN (SELECT id FROM accounts)"
        );
        if ($n > 0) {
            $report['notifications.link'] = 'liens retirés : ' . $n;
        }

        // Accès temporaires expirés (déjà ignorés par l'application).
        $n = DB::affectingStatement("DELETE FROM account_accesses WHERE type = 'temporary' AND expires_at < NOW()");
        if ($n > 0) {
            $report['account_accesses'] = 'accès expirés supprimés : ' . $n;
        }

        // Utilisateurs sans numéro de compte (créés hors application) : la
        // connexion par PIN leur était impossible.
        $users = new \App\Repositories\UserRepository();
        foreach (DB::table('users')->whereNull('account_number')->pluck('id') as $id) {
            $users->assignAccountNumber((int) $id);
            $report['users.account_number'] = ($report['users.account_number'] ?? 0) + 1;
        }

        foreach (self::FOREIGN_KEYS as [$table, $column, $target, $rule]) {
            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`id`) ON DELETE %s',
                $table, $this->name($table, $column), $column, $target, $rule
            ));
        }

        if ($report) {
            Log::info('Réparation de l\'intégrité référentielle', $report);
        }
    }

    public function down(): void
    {
        foreach (self::FOREIGN_KEYS as [$table, $column]) {
            DB::statement(sprintf('ALTER TABLE `%s` DROP FOREIGN KEY `%s`', $table, $this->name($table, $column)));
        }
    }

    private function name(string $table, string $column): string
    {
        return substr("fk_{$table}_{$column}", 0, 64);
    }
};
