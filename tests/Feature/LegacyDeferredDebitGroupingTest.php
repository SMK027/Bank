<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Support\Facades\DB;

/**
 * Regroupement des débits différés exécutés avant la mise en place du relevé unique.
 */
class LegacyDeferredDebitGroupingTest extends FeatureTestCase
{
    private int $owner;
    private int $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->makeUser('bob');
        $this->actingAs(User::find($this->owner));
        $this->post('/accounts/create', ['name' => 'Courant', 'currency' => 'EUR', 'account_type' => 'standard', 'cap' => '']);
        $this->account = (int) (new AccountRepository())->getByUser($this->owner)[0]['id'];
        $this->post("/accounts/{$this->account}/transactions", ['type' => 'income', 'amount' => '100', 'category' => 'Salaire', 'comment' => '']);
    }

    /** Débit différé exécuté « à l'ancienne », avec sa propre opération. */
    private function legacyExecuted(string $type, float $amount, string $period, string $kind = 'purchase'): int
    {
        $txId = DB::table('transactions')->insertGetId([
            'account_id' => $this->account, 'user_id' => $this->owner, 'type' => $type,
            'amount' => $amount, 'category' => 'Alimentation', 'comment' => 'Débit différé — Alimentation',
            'created_at' => $period . ' 00:01:00',
        ]);

        return DB::table('deferred_debits')->insertGetId([
            'account_id' => $this->account, 'user_id' => $this->owner, 'amount' => $amount, 'kind' => $kind,
            'category' => 'Alimentation', 'comment' => '', 'operation_date' => '2026-10-01 12:00:00',
            'period_end_date' => $period, 'status' => 'executed', 'transaction_id' => $txId,
            'executed_at' => $period . ' 00:01:00',
        ]);
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_03_000002_group_legacy_deferred_debit_transactions.php'))->up();
    }

    public function test_les_operations_d_une_periode_sont_regroupees(): void
    {
        $this->legacyExecuted('expense', 30, '2026-10-05');
        $this->legacyExecuted('expense', 12.5, '2026-10-05');
        $this->legacyExecuted('expense', 8, '2026-11-05');
        $balance = (new AccountRepository())->getBalance($this->account);

        $this->migrate();

        $this->assertSame(2, DB::table('transactions')->where('category', 'Carte bancaire')->count());
        $this->assertDatabaseHas('transactions', ['category' => 'Carte bancaire', 'type' => 'expense', 'amount' => 42.5, 'created_at' => '2026-10-05 00:01:00']);
        $this->assertSame(0, DB::table('transactions')->where('category', 'Alimentation')->count());
        $this->assertCount(2, DB::table('deferred_debits')->distinct()->pluck('transaction_id'));
        $this->assertEqualsWithDelta($balance, (new AccountRepository())->getBalance($this->account), 0.001);

        // Idempotent
        $this->migrate();
        $this->assertSame(2, DB::table('transactions')->where('category', 'Carte bancaire')->count());
    }

    public function test_un_groupe_reference_ailleurs_est_laisse_intact(): void
    {
        $this->legacyExecuted('expense', 30, '2026-10-05');
        $ddId = $this->legacyExecuted('expense', 12.5, '2026-10-05');
        $txId = (int) DB::table('deferred_debits')->where('id', $ddId)->value('transaction_id');
        DB::table('expense_splits')->insert(['transaction_id' => $txId] + $this->splitColumns());

        $this->migrate();

        $this->assertSame(0, DB::table('transactions')->where('category', 'Carte bancaire')->count());
        $this->assertSame(2, DB::table('transactions')->where('category', 'Alimentation')->count());
    }

    /** Colonnes obligatoires d'une ventilation, hors transaction_id. */
    private function splitColumns(): array
    {
        return ['account_id' => $this->account, 'created_by' => $this->owner, 'total_amount' => 5];
    }
}
