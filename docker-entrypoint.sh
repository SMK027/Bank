#!/bin/bash
set -e

# ── Variables d'environnement pour cron ───────────────────────────────────
# Le daemon cron ne hérite pas de l'environnement du container Docker.
# PAM (/etc/environment) est absent ou non configuré dans les images Docker
# minimales — on génère un fichier source explicite pour chaque job cron.
#
# /etc/environment : conservé pour compatibilité (remplacé à chaque démarrage)
printenv | grep -E '^(APP_|DB_|MAIL_|JWT_|SESSION_|CACHE_|LOG_|QUEUE_)' > /etc/environment

# /etc/cron.env : sourceé explicitement par chaque job cron (format bash export)
{
    while IFS= read -r var; do
        printf 'export %s=%q\n' "${var%%=*}" "${var#*=}"
    done < <(printenv | grep -E '^(APP_|DB_|MAIL_|JWT_|SESSION_|CACHE_|LOG_|QUEUE_)')
} > /etc/cron.env
chmod 644 /etc/cron.env

# ── Attendre que MariaDB soit disponible ──────────────────────────────────
echo "Attente de MariaDB (${DB_HOST:-db}:${DB_PORT:-3306})…"
MAX_TRIES=60
i=0
until mysql -h"${DB_HOST:-db}" -P"${DB_PORT:-3306}" \
            --ssl=FALSE \
            -u"${DB_USERNAME:-bankapp}" -p"${DB_PASSWORD:-bankapp_secret}" \
            "${DB_DATABASE:-bankapp}" -e "SELECT 1" >/dev/null 2>&1; do
    i=$((i+1))
    if [ $i -ge $MAX_TRIES ]; then
        echo "ERREUR : MariaDB inaccessible après ${MAX_TRIES} tentatives." >&2
        exit 1
    fi
    sleep 2
done
echo "MariaDB prêt."

# ── Clé applicative ───────────────────────────────────────────────────────
case "${APP_KEY:-}" in
    base64:*) ;;
    *)
        echo "ERREUR : APP_KEY doit être une clé Laravel (base64:…)." >&2
        echo "Générez-en une avec : docker compose run --rm app php artisan key:generate --show" >&2
        echo "(L'ancienne valeur d'APP_KEY doit être reportée dans JWT_SECRET.)" >&2
        exit 1
        ;;
esac

cd /var/www/html

# ── Dépendances PHP ───────────────────────────────────────────────────────
# Le code est monté depuis l'hôte (docker-compose : .:/var/www/html) : le
# vendor/ de l'hôte masque celui de l'image et peut correspondre à une ancienne
# version. On l'aligne sur composer.lock (rapide s'il est déjà à jour), puis on
# régénère le cache de découverte des paquets.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
php artisan package:discover --ansi >/dev/null

# ── Droits d'écriture (volumes montés en développement) ───────────────────
mkdir -p data storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data data storage bootstrap/cache

# ── Base de données ───────────────────────────────────────────────────────
# Rattache une base issue de l'ancienne application (sans effet sinon),
# puis applique les migrations Laravel (schéma complet sur une base vide).
su -s /bin/bash www-data -c "php artisan bank:adopt-legacy-schema"
su -s /bin/bash www-data -c "php artisan migrate --force"

# ── Caches de production ──────────────────────────────────────────────────
if [ "${APP_ENV:-production}" = "production" ]; then
    su -s /bin/bash www-data -c "php artisan optimize"
else
    su -s /bin/bash www-data -c "php artisan optimize:clear" >/dev/null
fi

# ── Démarrer le daemon cron (planificateur Laravel) ───────────────────────
cron

exec apache2-foreground
