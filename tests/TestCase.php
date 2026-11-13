<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garde-fou : les tests vident la base (RefreshDatabase). Avant tout
     * test, on refuse de continuer si la base n'est pas une base dédiée
     * dont le nom finit par _test.
     *
     * createApplication() s'exécute avant les traits (RefreshDatabase
     * compris) et n'est redéfinie par aucun d'eux.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $config   = $app['config'];
        $database = (string) $config->get('database.connections.' . $config->get('database.default') . '.database');
        if (!str_ends_with($database, '_test')) {
            fwrite(STDERR, "\nTests interrompus : la base « {$database} » n'est pas une base de test (nom attendu en *_test).\n");
            exit(1);
        }

        return $app;
    }
}
