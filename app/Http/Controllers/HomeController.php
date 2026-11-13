<?php

declare(strict_types=1);

namespace App\Http\Controllers;


/**
 * Contrôleur de la page d'accueil.
 * Exemple de contrôleur simple à adapter.
 */
class HomeController extends Controller
{
    /**
     * Page d'accueil.
     */
    public function index()
    {
        return $this->render('home/index', [
            'title' => 'Accueil',
        ]);
    }

    /**
     * Page de mentions légales.
     */
    public function legal()
    {
        return $this->render('home/legal', [
            'title' => 'Mentions légales',
        ]);
    }
}
