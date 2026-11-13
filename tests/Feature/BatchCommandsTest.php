<?php

namespace Tests\Feature;

class BatchCommandsTest extends FeatureTestCase
{
    public function test_commandes_planifiees_sans_donnees(): void
    {
        foreach (['bank:process-scheduled', 'bank:process-loan-installments', 'bank:process-deferred-debits',
                  'bank:process-account-closures', 'bank:process-card-resets --force', 'bank:process-interests --year=2025'] as $cmd) {
            $this->artisan($cmd)->assertExitCode(0);
        }
    }

    public function test_donnees_de_reference_presentes(): void
    {
        $this->assertDatabaseCount('feature_flags', 20);
        $this->assertDatabaseHas('pos_status', ['id' => 1]);
    }
}
