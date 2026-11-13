<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\User;
use App\Repositories\AccountRepository;
use App\Repositories\FriendshipRepository;
use App\Services\AlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AlertTest extends FeatureTestCase
{
    private function accountFor(int $userId): int
    {
        $this->actingAs(User::find($userId))->post('/accounts/create', ['name' => 'Courant', 'currency' => 'EUR', 'overdraft' => '0', 'account_type' => 'standard', 'cap' => '']);

        return (int) collect((new AccountRepository())->getByUser($userId))->last()['id'];
    }

    public function test_depense_importante_selon_seuil_et_canaux(): void
    {
        Mail::fake();
        $id = $this->makeUser();
        $a  = $this->accountFor($id);

        $this->post('/profile/alerts', ['alerts' => ['large_expense' => ['in_app' => '1', 'email' => '1', 'threshold' => '100']]])
            ->assertRedirect('/profile#alertes');
        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '1000', 'category' => 'Salaire', 'comment' => '']);
        $this->post("/accounts/{$a}/transactions", ['type' => 'expense', 'amount' => '40', 'category' => 'Alimentation', 'comment' => '']);
        $this->post("/accounts/{$a}/transactions", ['type' => 'expense', 'amount' => '150', 'category' => 'Alimentation', 'comment' => 'Courses']);

        $this->assertSame(1, DB::table('notifications')->where('user_id', $id)->where('type', 'alert_large_expense')->count());
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->alertTitle, '150,00 EUR') && $m->hasTo('alice@test.local'));
        Mail::assertSentCount(1);
    }

    public function test_pas_d_alerte_sans_seuil_ni_email_par_defaut(): void
    {
        Mail::fake();
        $id = $this->makeUser();
        $a  = $this->accountFor($id);
        $this->post("/accounts/{$a}/transactions", ['type' => 'income', 'amount' => '1000', 'category' => 'Salaire', 'comment' => '']);
        $this->post("/accounts/{$a}/transactions", ['type' => 'expense', 'amount' => '900', 'category' => 'Alimentation', 'comment' => '']);

        $this->assertSame(0, DB::table('notifications')->where('type', 'alert_large_expense')->count());
        Mail::assertNothingSent();
    }

    public function test_virement_recu_d_un_ami(): void
    {
        Mail::fake();
        $alice = $this->makeUser('alice');
        $bob   = $this->makeUser('bob');
        $from  = $this->accountFor($alice);
        $this->accountFor($bob);
        $f = new FriendshipRepository();
        $f->acceptRequest($f->sendRequest($alice, $bob));

        $this->actingAs(User::find($bob))->post('/profile/alerts', ['alerts' => ['transfer_received' => ['in_app' => '1', 'email' => '1']]]);

        $this->actingAs(User::find($alice));
        $this->post("/accounts/{$from}/transactions", ['type' => 'income', 'amount' => '500', 'category' => 'Salaire', 'comment' => '']);
        $this->post('/beneficiaries', ['friend_id' => $bob]);
        $this->post('/transfers/create', ['from_account_id' => $from, 'to_account_id' => 'b:' . $bob, 'amount' => '75', 'motif' => 'Ciné', 'mode' => 'personal']);

        $this->assertSame(1, DB::table('notifications')->where('user_id', $bob)->where('type', 'alert_transfer_received')->count());
        $this->assertSame(0, DB::table('notifications')->where('user_id', $alice)->where('type', 'alert_transfer_received')->count());
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('bob@test.local') && str_contains($m->alertBody, 'alice'));
    }

    public function test_preferences_par_defaut(): void
    {
        $s = AlertService::settingsFor($this->makeUser());
        $this->assertTrue($s['low_balance']['in_app']);
        $this->assertFalse($s['large_expense']['email']);
        $this->assertNull($s['large_expense']['threshold']);
    }

    public function test_rappel_echeance_credit_une_seule_fois(): void
    {
        $id = $this->makeUser();
        $a  = $this->accountFor($id);
        $loanId = DB::table('loans')->insertGetId([
            'account_id' => $a, 'user_id' => $id, 'loan_type' => 'personal', 'amount' => 1200,
            'annual_rate' => 5, 'status' => 'active', 'granted_by' => $id,
        ]);
        DB::table('loan_installments')->insert([
            ['loan_id' => $loanId, 'due_date' => date('Y-m-d', strtotime('+2 days')), 'amount' => 105.5, 'principal' => 100, 'interest' => 5.5, 'status' => 'pending'],
            ['loan_id' => $loanId, 'due_date' => date('Y-m-d', strtotime('+20 days')), 'amount' => 105.5, 'principal' => 100, 'interest' => 5.5, 'status' => 'pending'],
        ]);

        $this->artisan('bank:loan-due-reminders')->assertExitCode(0);
        $this->artisan('bank:loan-due-reminders')->assertExitCode(0);

        $notes = DB::table('notifications')->where('user_id', $id)->where('type', 'alert_loan_due')->get();
        $this->assertCount(1, $notes, 'une seule échéance proche, rappelée une seule fois');
        $this->assertStringContainsString('105,50 EUR', $notes[0]->body);
    }
}
