<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Fonctions d'aide globales (app/helpers.php).
 */
class HelpersTest extends TestCase
{
    public function test_echappement_html(): void
    {
        $this->assertSame('&lt;script&gt;', e('<script>'));
        $this->assertSame('', e(null));
        $this->assertSame('&quot;a&quot; &#039;b&#039;', e('"a" \'b\''));
    }

    public function test_ip_client_derriere_proxy(): void
    {
        $this->app->instance('request', Request::create('/', 'GET', server: [
            'REMOTE_ADDR'          => '10.0.0.5',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 10.0.0.5',
        ]));
        // Les proxys sont de confiance (bootstrap/app.php) : seul le middleware les applique.
        request()->setTrustedProxies(['10.0.0.5'], Request::HEADER_X_FORWARDED_FOR);

        $this->assertSame('203.0.113.7', get_client_ip());
    }

    public function test_ip_passerelle_docker_ramenee_a_localhost(): void
    {
        $this->app->instance('request', Request::create('/', 'GET', server: ['REMOTE_ADDR' => '172.18.0.1']));

        $this->assertSame('127.0.0.1', get_client_ip());
    }

    public function test_format_date(): void
    {
        $this->assertSame('15/03/2026 14:30', format_date('2026-03-15 14:30:00'));
        $this->assertSame('15/03/2026', format_date('2026-03-15 14:30:00', 'd/m/Y'));
        $this->assertSame('-', format_date(null));
    }

    public function test_parse_datetime_input_formats_multiples(): void
    {
        $this->assertSame('2026-03-15 14:30', parse_datetime_input('15/03/2026 14:30')?->format('Y-m-d H:i'));
        $this->assertSame('2026-03-15 14:30', parse_datetime_input('2026-03-15T14:30')?->format('Y-m-d H:i'));
        $this->assertNull(parse_datetime_input('n\'importe quoi'));
        $this->assertNull(parse_datetime_input(''));
    }

    public function test_time_ago(): void
    {
        $this->assertSame('à l\'instant', time_ago(date('Y-m-d H:i:s')));
        $this->assertSame('il y a 5 minutes', time_ago(date('Y-m-d H:i:s', time() - 300)));
        $this->assertSame('il y a 2 jours', time_ago(date('Y-m-d H:i:s', time() - 2 * 86400 - 60)));
        $this->assertSame('-', time_ago(null));
    }

    public function test_montant_standard_et_compact(): void
    {
        $this->assertSame('1 234,56', fmt_amount_smart(1234.56));
        $this->assertSame('-50,00', fmt_amount_smart(-50));

        $compact = fmt_amount_smart(2_500_000_000_000.0);
        $this->assertStringContainsString('<abbr title="2 500 000 000 000,00"', $compact);
        $this->assertStringContainsString('Bn', $compact);
    }

    public function test_utilisateur_non_connecte(): void
    {
        $this->assertFalse(is_authenticated());
        $this->assertNull(current_user_id());
        $this->assertSame('user', current_global_role());
        $this->assertFalse(is_account_control_active());
    }
}
