# 🏦 BankApp — Simulation bancaire (Laravel)

Application de simulation bancaire complète développée avec Laravel 13 (PHP 8.4), MariaDB et Docker.

## Fonctionnalités

- **Authentification sécurisée** : inscription, connexion email/mot de passe, connexion rapide par PIN, réinitialisation de mot de passe par email, rate-limiting des tentatives échouées.
- **Multi-comptes** : comptes courant, professionnel, joint, épargne, en ligne et mineur, avec gestion du découvert autorisé, du plafond d'épargne et des intérêts.
- **Transactions** : dépenses, entrées, virements internes, virements programmés et récurrents, débits directs (mandats SEPA), débits différés.
- **Crédits** : simulation, demande, validation, échéancier avec intérêts et pénalités de retard, annulation/remboursement.
- **Cartes de paiement** virtuelles : génération de PAN, CVV et expiration, plafonds mensuels, débit immédiat ou différé, terminaux de paiement (TPE) côté pro.
- **Partage d'accès** : accès permanent ou temporaire à d'autres utilisateurs sur un compte.
- **Modération** : gestion des utilisateurs (suspension, bannissement, tutelle des mineurs), des comptes (gel, fermeture) et des crédits.
- **Messagerie interne** et **système de tickets** de support.
- **Notifications** en temps réel et **audit log** complet des actions sensibles.
- **Multi-devise** avec conversion via des taux de change configurables.
- **API REST** pour les paiements externes (clients API, signature HMAC).
- **Responsive** : utilisable sur PC, tablette et mobile (Android/iOS).
- **Interface** : mode sombre, recherche globale (`Ctrl+K`), fenêtres de confirmation, notifications temporaires.
- **Page compte** : historique groupé par jour avec recherche et filtres, export CSV, graphiques (évolution du solde, dépenses par catégorie), formulaires en fenêtres.
- **Bénéficiaires** : virement en deux clics vers ses amis (compte de réception principal).
- **Objectifs d'épargne** : progression, montant mensuel nécessaire et virement permanent pré-rempli.
- **Alertes configurables** : solde bas, dépense importante, virement reçu, échéance de crédit — dans l'application et/ou par e-mail.
- **Modération** : tableau de bord chiffré, fiche utilisateur unique, simulation « avancer le temps » (désactivée par défaut).

## Stack technique

| Composant            | Technologie                                                          |
|----------------------|----------------------------------------------------------------------|
| Backend              | Laravel 13 (PHP ≥ 8.3), Blade                                        |
| Base de données      | MariaDB 11 / MySQL 8 — migrations Laravel + dump de schéma           |
| Frontend             | HTML5, CSS3 responsive (mobile-first), JavaScript vanilla            |
| Serveur HTTP         | Apache + mod_rewrite, derrière Traefik en production                 |
| Conteneurisation     | Docker / Docker Compose                                              |
| Tâches planifiées    | Planificateur Laravel (`schedule:run` lancé par cron chaque minute)  |
| Tests                | PHPUnit 12 sur MariaDB, Larastan (niveau 2)                          |
| Librairies tierces   | mPDF, chillerlan/php-qrcode                                          |

## Installation avec Docker (recommandé)

```bash
cp .env.example .env
# Développement : des clés de dev sont fournies par docker-compose.dev.yml.
docker compose -f docker-compose.dev.yml up -d --build
docker compose -f docker-compose.dev.yml exec app php artisan db:seed   # comptes de démo
```

Au démarrage, le conteneur rattache si besoin une base existante (`bank:adopt-legacy-schema`), applique les migrations (`migrate --force`), met en cache la configuration en production et lance cron.

En production, `APP_KEY` doit être une clé Laravel (`php artisan key:generate --show`) et `JWT_SECRET` le secret de signature des JWT.

## Migration depuis l'ancienne version (PHP sans framework)

1. **Clés** : reportez l'ancienne valeur d'`APP_KEY` dans `JWT_SECRET` (les jetons de l'application mobile restent valides), puis générez une nouvelle `APP_KEY` : `docker compose run --rm app php artisan key:generate --show`.
2. **E-mail** : `MAIL_FROM` devient `MAIL_FROM_ADDRESS` ; `MAIL_ENCRYPTION=tls|ssl` devient `MAIL_SCHEME=smtp|smtps`.
3. **Base de données** : rien à faire. Au premier démarrage, `bank:adopt-legacy-schema` applique les scripts SQL historiques manquants (`database/legacy-sql/`) puis inscrit la base dans les migrations Laravel. Les mots de passe (bcrypt) restent valides.
4. **Sessions** : les utilisateurs connectés devront se reconnecter une fois.

## Installation sans Docker

```bash
composer install
cp .env.example .env && php artisan key:generate
# Renseigner DB_*, JWT_SECRET, MAIL_*
php artisan migrate
php artisan db:seed            # facultatif : comptes de démo
php artisan serve
# Planificateur : * * * * * cd /chemin/du/projet && php artisan schedule:run
```

## Architecture

```
app/
├── Batch/                 # Traitements planifiés (opérations échues, intérêts, clôtures…)
├── Console/Commands/      # Commandes bank:* (une par traitement + adoption du schéma)
├── Http/
│   ├── Controllers/       # Contrôleurs web ; Api/ pour l'API mobile (JWT) et de paiement
│   └── Middleware/        # bank.auth, moderator, en-têtes de sécurité, CSRF
├── Mail/                  # E-mails (réinitialisation de mot de passe)
├── Models/                # Modèle Eloquent User (authentification)
├── Repositories/          # Accès aux données et logique métier SQL (tableaux associatifs)
├── Services/              # Conversion de devises
├── Support/               # JWT, validation SIRET
└── helpers.php            # Helpers globaux (prise de main, formats de montants…)
database/
├── migrations/            # Migrations Laravel
├── schema/                # Dump du schéma de référence (chargé sur base vide)
├── legacy-sql/            # Scripts SQL historiques (adoption d'anciennes bases)
└── seeders/               # Comptes de démonstration
resources/views/           # Gabarits Blade
routes/                    # web.php, api.php, console.php (planification)
docker/                    # Configuration Nginx + crontab
```

### Tâches planifiées

| Commande                              | Horaire              | Journal                      |
|---------------------------------------|----------------------|------------------------------|
| `bank:process-scheduled`              | chaque minute        | `data/scheduled-cron.log`    |
| `bank:process-interests [--year=]`    | 1er janvier, 00:00   | `data/interests-cron.log`    |
| `bank:process-account-closures`       | tous les jours, 02:00| `data/closures-cron.log`     |
| `bank:process-loan-installments`      | tous les jours, 06:00| `data/loans-cron.log`        |
| `bank:process-card-resets [--force]`  | 1er du mois, 00:05   | `data/card-resets-cron.log`  |
| `bank:process-deferred-debits`        | manuel (modération)  | `data/deferred-debits-cron.log` |
| `bank:loan-due-reminders`             | tous les jours, 08:00| `data/loan-reminders-cron.log` |

## Tests

```bash
# Base MariaDB dédiée « bankapp_test » (vidée à chaque test) ; hôte via DB_HOST/DB_PORT.
# Garde-fou : les tests refusent de démarrer sur une base dont le nom ne finit pas par _test.
php vendor/bin/phpunit
vendor/bin/phpstan analyse
```

L'intégration continue (`.github/workflows/ci.yml`) exécute tests, Larastan et `composer audit` à chaque push.

## Sécurité

- **Clés** : `APP_KEY` (chiffrement Laravel) et `JWT_SECRET` (≥ 32 caractères, vérifiée au runtime) sont distinctes.
- **Mots de passe** : bcrypt via `Hash` de Laravel (compatible avec les hash existants).
- **Sessions** : régénération après connexion, cookie `httponly` + `samesite=Lax`, `secure` en production, expiration à la fermeture du navigateur.
- **Statut des comptes** : suspension et bannissement appliqués en cours de session (vérification au plus toutes les 60 s).
- **CSRF** : middleware Laravel sur toutes les requêtes web (champ `_token`, en-tête `X-CSRF-TOKEN` ou champ historique `csrf_token`).
- **XSS** : échappement Blade `{{ }}`.
- **En-têtes HTTP** : CSP, HSTS (en HTTPS), X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy.
- **SQL Injection** : requêtes préparées partout, `ATTR_EMULATE_PREPARES=false`.
- **Rate limiting** : blocage 30 minutes après plusieurs tentatives de connexion échouées.
- **Audit log** : journalisation structurée des actions sensibles (login, virement, modération…).

## Améliorations identifiées

Voir [IMPROVEMENTS.md](IMPROVEMENTS.md) pour la liste des axes d'amélioration ouverts.
