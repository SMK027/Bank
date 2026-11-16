<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Support\Facades\DB;

/**
 * Gestion par la modération d'un virement planifié pas encore exécuté.
 */
class ModerationScheduledTransferTest extends FeatureTestCase
{
    /** @return array{0:int,1:int,2:int} [id du virement, compte émetteur, compte destinataire] */
    private function scheduledTransfer(string $amount = '30'): array
    {
        $this->actingAs(User::find($this->makeUser('bob')));
        foreach (['Courant', 'Livret'] as $name) {
            $this->post('/accounts/create', ['name' => $name, 'currency' => 'EUR', 'account_type' => 'standard', 'cap' => '']);
        }
        [$from, $to] = array_map(fn ($a) => (int) $a['id'], (new AccountRepository())->getByUser(
            (int) DB::table('users')->where('username', 'bob')->value('id')
        ));
        $this->post("/accounts/{$from}/transactions", ['type' => 'income', 'amount' => '100', 'category' => 'Salaire', 'comment' => '']);
        $this->post('/transfers/create', [
            'from_account_id' => $from, 'to_account_id' => $to, 'amount' => $amount,
            'motif' => 'loyer', 'mode' => 'personal', 'scheduled_at' => now()->addDays(10)->format('d/m/Y H:i'),
        ]);

        $id = (int) DB::table('transfers')->where('motif', 'loyer')->value('id');
        $this->actingAs(User::find($this->makeUser('mod', 'moderator')));

        return [$id, $from, $to];
    }

    private function balance(int $accountId): float
    {
        return (new AccountRepository())->getBalance($accountId);
    }

    public function test_annuler_un_virement_planifie_ne_cree_aucune_operation_inverse(): void
    {
        [$id, $from, $to] = $this->scheduledTransfer();

        $this->post("/moderation/transfers/{$id}/cancel")->assertRedirect('/moderation/transfers');

        $this->assertDatabaseHas('transfers', ['id' => $id, 'status' => 'cancelled', 'debit_tx_id' => null, 'credit_tx_id' => null]);
        $this->assertSame(0, DB::table('transactions')->where('comment', "Annulation virement #{$id}")->count());
        $this->assertSame(0, DB::table('transactions')->whereIn('account_id', [$from, $to])->whereNotNull('scheduled_at')->count());
        $this->assertEqualsWithDelta(100.0, $this->balance($from), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance($to), 0.001);
    }

    public function test_executer_un_virement_planifie_maintenant(): void
    {
        [$id, $from, $to] = $this->scheduledTransfer();

        $this->post("/moderation/transfers/{$id}/execute")->assertRedirect('/moderation/transfers');

        $this->assertDatabaseHas('transfers', ['id' => $id, 'status' => 'success']);
        $this->assertEqualsWithDelta(70.0, $this->balance($from), 0.001);
        $this->assertEqualsWithDelta(30.0, $this->balance($to), 0.001);
    }

    public function test_replanifier_un_virement_planifie(): void
    {
        [$id] = $this->scheduledTransfer();
        $newDate = now()->addDays(20)->setTime(8, 30);

        $this->post("/moderation/transfers/{$id}/reschedule", ['scheduled_at' => $newDate->format('d/m/Y H:i')]);

        $transfer = DB::table('transfers')->find($id);
        $this->assertSame('scheduled', $transfer->status);
        $this->assertSame($newDate->format('Y-m-d H:i:00'), $transfer->scheduled_at);
        $this->assertSame(2, DB::table('transactions')->whereIn('id', [$transfer->debit_tx_id, $transfer->credit_tx_id])
            ->where('scheduled_at', $newDate->format('Y-m-d H:i:00'))->count());
    }

    public function test_une_date_passee_est_refusee_pour_la_replanification(): void
    {
        [$id] = $this->scheduledTransfer();
        $before = DB::table('transfers')->where('id', $id)->value('scheduled_at');

        $this->post("/moderation/transfers/{$id}/reschedule", ['scheduled_at' => '01/01/2020 10:00']);

        $this->assertSame($before, DB::table('transfers')->where('id', $id)->value('scheduled_at'));
    }
}
