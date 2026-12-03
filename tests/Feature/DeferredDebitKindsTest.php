<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use App\Repositories\DeferredDebitRepository;
use Illuminate\Support\Facades\DB;

/**
 * Frais bancaires et avoirs en débit différé, et ordre d'affichage de l'encours.
 */
class DeferredDebitKindsTest extends FeatureTestCase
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
        DB::table('accounts')->where('id', $this->account)->update(['deferred_debit_enabled' => 1]);
        $this->post("/accounts/{$this->account}/transactions", ['type' => 'income', 'amount' => '100', 'category' => 'Salaire', 'comment' => '']);
    }

    /** @param array<string, string> $fields */
    private function postDeferred(array $fields): void
    {
        $this->post("/accounts/{$this->account}/deferred-debits", $fields + [
            'comment'         => '',
            'period_end_date' => now()->addDays(10)->format('d/m/Y'),
        ]);
    }

    public function test_un_utilisateur_ne_peut_pas_facturer_de_frais(): void
    {
        $this->postDeferred(['kind' => 'fee', 'amount' => '5', 'category' => 'Frais de gestion']);

        $this->assertSame(0, DB::table('deferred_debits')->count());
    }

    public function test_frais_et_avoir_sont_imputes_en_fin_de_periode(): void
    {
        $this->postDeferred(['kind' => 'refund', 'amount' => '20', 'category' => 'Remboursement']);
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));
        $this->postDeferred(['kind' => 'fee', 'amount' => '5', 'category' => 'Frais de gestion']);

        $this->assertDatabaseHas('deferred_debits', ['kind' => 'refund', 'amount' => 20, 'status' => 'pending']);
        $this->assertDatabaseHas('deferred_debits', ['kind' => 'fee', 'amount' => 5, 'status' => 'pending']);
        // Solde à venir : 100 − 5 + 20
        $this->assertEqualsWithDelta(115.0, (new AccountRepository())->getFutureBalance($this->account), 0.001);

        DB::table('deferred_debits')->update(['period_end_date' => now()->subDay()->format('Y-m-d')]);
        $this->artisan('bank:process-deferred-debits')->assertSuccessful();

        // Une seule opération de relevé, du montant net (+20 − 5)
        $this->assertSame(2, DB::table('deferred_debits')->where('status', 'executed')->count());
        $txIds = DB::table('deferred_debits')->distinct()->pluck('transaction_id');
        $this->assertCount(1, $txIds);
        $this->assertDatabaseHas('transactions', ['id' => $txIds[0], 'type' => 'income', 'amount' => 15, 'category' => 'Carte bancaire']);
        $this->assertEqualsWithDelta(115.0, (new AccountRepository())->getBalance($this->account), 0.001);
    }

    public function test_le_releve_est_debite_meme_sans_provision_suffisante(): void
    {
        DB::table('accounts')->where('id', $this->account)->update(['type' => 'online']);
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));
        foreach (['60', '70'] as $amount) {
            $this->postDeferred(['kind' => 'fee', 'amount' => $amount, 'category' => 'Frais de gestion', 'force_override' => '1']);
        }

        DB::table('deferred_debits')->update(['period_end_date' => now()->subDay()->format('Y-m-d')]);
        $this->artisan('bank:process-deferred-debits')->assertSuccessful();

        $this->assertSame(2, DB::table('deferred_debits')->where('status', 'executed')->count());
        $this->assertSame(1, DB::table('transactions')->where('category', 'Carte bancaire')->where('type', 'expense')->where('amount', 130)->count());
        $this->assertEqualsWithDelta(-30.0, (new AccountRepository())->getBalance($this->account), 0.001);
    }

    public function test_modifier_un_debit_execute_le_retire_du_releve(): void
    {
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));
        foreach (['10', '25'] as $amount) {
            $this->postDeferred(['kind' => 'fee', 'amount' => $amount, 'category' => 'Frais de gestion']);
        }
        DB::table('deferred_debits')->update(['period_end_date' => now()->subDay()->format('Y-m-d')]);
        $this->artisan('bank:process-deferred-debits')->assertSuccessful();
        $txId = (int) DB::table('deferred_debits')->value('transaction_id');
        $id   = (int) DB::table('deferred_debits')->where('amount', 10)->value('id');

        $this->post("/accounts/{$this->account}/deferred-debits/{$id}/edit", [
            'period_end_date' => now()->addDays(10)->format('d/m/Y'),
        ]);

        $this->assertDatabaseHas('deferred_debits', ['id' => $id, 'status' => 'pending', 'transaction_id' => null]);
        $this->assertDatabaseHas('transactions', ['id' => $txId, 'type' => 'expense', 'amount' => 25]);
    }

    public function test_un_utilisateur_ne_peut_pas_annuler_des_frais(): void
    {
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));
        $this->postDeferred(['kind' => 'fee', 'amount' => '5', 'category' => 'Frais de gestion']);
        $id = (int) DB::table('deferred_debits')->value('id');

        $this->actingAs(User::find($this->owner));
        $this->post("/accounts/{$this->account}/deferred-debits/{$id}/cancel");

        $this->assertDatabaseHas('deferred_debits', ['id' => $id, 'status' => 'pending']);
    }

    public function test_encours_trie_du_plus_recent_au_plus_ancien(): void
    {
        foreach (['01/11/2026 10:00', '20/11/2026 10:00', '10/11/2026 10:00'] as $date) {
            $this->postDeferred(['kind' => 'refund', 'amount' => '1', 'category' => 'Remboursement', 'operation_date' => $date]);
        }

        $dates = array_column((new DeferredDebitRepository())->getPendingByAccount($this->account), 'operation_date');

        $this->assertSame(['2026-11-20 10:00:00', '2026-11-10 10:00:00', '2026-11-01 10:00:00'], $dates);
    }

    /** Exécute deux frais (10 + 25) et renvoie l'id du relevé, en tant que modérateur. */
    private function executedStatement(): int
    {
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));
        foreach (['10', '25'] as $amount) {
            $this->postDeferred(['kind' => 'fee', 'amount' => $amount, 'category' => 'Frais de gestion']);
        }
        DB::table('deferred_debits')->update(['period_end_date' => now()->subDay()->format('Y-m-d')]);
        $this->artisan('bank:process-deferred-debits')->assertSuccessful();

        return (int) DB::table('deferred_debits')->value('transaction_id');
    }

    public function test_supprimer_le_releve_sans_choix_est_refuse(): void
    {
        $txId = $this->executedStatement();

        $this->post("/accounts/{$this->account}/transactions/{$txId}/delete");

        $this->assertDatabaseHas('transactions', ['id' => $txId]);
        $this->assertSame(2, DB::table('deferred_debits')->where('status', 'executed')->count());
    }

    public function test_supprimer_le_releve_en_annulant_les_debits(): void
    {
        $txId = $this->executedStatement();

        $this->post("/accounts/{$this->account}/transactions/{$txId}/delete", ['deferred_action' => 'cancel']);

        $this->assertDatabaseMissing('transactions', ['id' => $txId]);
        $this->assertSame(2, DB::table('deferred_debits')->where('status', 'cancelled')->count());
        $this->assertEqualsWithDelta(100.0, (new AccountRepository())->getBalance($this->account), 0.001);
    }

    public function test_supprimer_le_releve_en_remettant_les_debits_en_attente(): void
    {
        $txId = $this->executedStatement();

        $this->post("/accounts/{$this->account}/transactions/{$txId}/delete", ['deferred_action' => 'pending']);

        $this->assertDatabaseMissing('transactions', ['id' => $txId]);
        $this->assertSame(2, DB::table('deferred_debits')->where('status', 'pending')->whereNull('transaction_id')->count());

        // Nouveau relevé au traitement suivant
        $this->artisan('bank:process-deferred-debits')->assertSuccessful();
        $this->assertDatabaseHas('transactions', ['category' => 'Carte bancaire', 'type' => 'expense', 'amount' => 35]);
    }
}
