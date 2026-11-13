<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Données de référence historiquement insérées par les scripts SQL
 * (feature flags, état global du TPE). insertOrIgnore : sans effet sur une
 * base existante, et ne réactive jamais un drapeau désactivé.
 */
return new class extends Migration
{
    public function up(): void
    {
        $flags = [
            // [clé, libellé, description, catégorie]
            ['accounts.create', 'Ouverture de compte bancaire', 'Permet aux utilisateurs d\'ouvrir un nouveau compte (courant, épargne, etc.).', 'accounts'],
            ['accounts.edit', 'Modification d\'un compte', 'Édition du nom, du découvert, du type d\'un compte.', 'accounts'],
            ['accounts.event_open', 'Ouverture de compte événementiel', 'Permet la création de comptes événementiels depuis la modération.', 'accounts'],
            ['accounts.share', 'Partage d\'accès à un compte', 'Octroi d\'un accès permanent ou temporaire à un autre utilisateur.', 'accounts'],
            ['accounts.transfer', 'Transfert de compte bancaire', 'Permet de transférer la propriété d\'un compte bancaire à un autre utilisateur.', 'accounts'],
            ['auth.login', 'Connexion (email + mot de passe)', 'Permet aux utilisateurs de se connecter avec leur email et leur mot de passe.', 'auth'],
            ['auth.login_pin', 'Connexion rapide par PIN', 'Permet la connexion via code PIN à 6 chiffres.', 'auth'],
            ['auth.password_reset', 'Réinitialisation du mot de passe', 'Active le formulaire « mot de passe oublié » et l\'envoi d\'emails de réinitialisation.', 'auth'],
            ['auth.register', 'Inscription de nouveaux utilisateurs', 'Permet la création de nouveaux comptes utilisateur.', 'auth'],
            ['cards.create', 'Création de cartes bancaires', 'Émission de nouvelles cartes virtuelles.', 'cards'],
            ['checkbooks.confirm', 'Confirmation d\'encaissement', 'Permet de confirmer l\'encaissement d\'un chèque émis.', 'Chéquiers'],
            ['checkbooks.create', 'Création de chéquier', 'Permet aux utilisateurs de créer des chéquiers.', 'Chéquiers'],
            ['checkbooks.oppose', 'Opposition chéquier / chèque', 'Permet de mettre un chéquier ou un chèque en opposition.', 'Chéquiers'],
            ['deferred_debits', 'Débits différés', 'Création et gestion des débits différés.', 'operations'],
            ['loans.request', 'Demande de crédit', 'Soumission d\'une demande de crédit.', 'loans'],
            ['loans.simulate', 'Simulation de crédit', 'Calculatrice de simulation de crédit.', 'loans'],
            ['transactions.create', 'Création d\'opérations manuelles', 'Saisie manuelle de dépenses et de revenus sur un compte.', 'operations'],
            ['transactions.edit', 'Modification / suppression d\'opérations', 'Édition et suppression de transactions existantes.', 'operations'],
            ['transfers.create', 'Virements internes', 'Réalisation de virements entre comptes BankApp.', 'operations'],
            ['transfers.recurring', 'Virements récurrents', 'Création de virements programmés récurrents.', 'operations'],
        ];

        DB::table('feature_flags')->insertOrIgnore(array_map(fn (array $f) => [
            'flag_key'    => $f[0],
            'enabled'     => 1,
            'label'       => $f[1],
            'description' => $f[2],
            'category'    => $f[3],
        ], $flags));

        DB::table('pos_status')->insertOrIgnore(['id' => 1, 'reason' => '']);
    }

    public function down(): void
    {
        // Données de référence : conservées.
    }
};
