<?php

use App\Http\Controllers\Controller;
use App\Repositories\AccountRepository;
use App\Repositories\FeatureFlagRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Auth;

/*
| Fonctions d'aide globales (vues et contrôleurs).
|
| e(), csrf_field(), csrf_token() et url() sont fournies par Laravel.
|
| Prise de main modérateur : lorsqu'un modérateur contrôle le compte d'un
| utilisateur, current_user_id() / current_username() renvoient l'utilisateur
| ciblé, sauf sur les pages /moderation et /supervisor où le modérateur agit
| en son nom propre. L'identité réellement authentifiée reste Auth::id().
*/

/**
 * Indique si la requête courante relève de l'espace modération / superviseur,
 * où la prise de main ne s'applique pas.
 */
function is_moderation_path(): bool
{
    $path = '/' . ltrim(request()->path(), '/');

    return str_starts_with($path, '/moderation') || str_starts_with($path, '/supervisor/');
}

/**
 * Adresse IP réelle du client (proxys de confiance : voir bootstrap/app.php).
 * En développement Docker, la passerelle (172.x.x.1) représente l'hôte local.
 */
function get_client_ip(): string
{
    $ip = request()->ip() ?? '127.0.0.1';

    if (preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\.\d+\.1$/', $ip)) {
        return '127.0.0.1';
    }

    return $ip;
}

function is_authenticated(): bool
{
    return Auth::check();
}

/**
 * Contexte de prise de main actif, ou null.
 *
 * @return array{moderator_user_id:int, target_user_id:int, target_username:string, started_at:mixed}|null
 */
function account_control_context(): ?array
{
    $ctx = session(Controller::ACCOUNT_CONTROL_SESSION_KEY);
    if (! is_array($ctx) || ! isset($ctx['target_user_id'], $ctx['target_username'], $ctx['started_at'])) {
        return null;
    }

    return $ctx;
}

function is_account_control_active(): bool
{
    return account_control_context() !== null;
}

/**
 * Identifiant de l'utilisateur « effectif » (ciblé en cas de prise de main).
 */
function current_user_id(): ?int
{
    $authId = Auth::id();
    $ctx    = account_control_context();

    if ($ctx === null || is_moderation_path()) {
        return $authId !== null ? (int) $authId : null;
    }

    return (int) $ctx['target_user_id'];
}

function current_username(): string
{
    $ctx = account_control_context();
    if ($ctx !== null && ! is_moderation_path()) {
        return (string) $ctx['target_username'];
    }

    return (string) (Auth::user()?->username ?? '');
}

function current_global_role(): string
{
    return (string) (Auth::user()?->global_role ?? 'user');
}

function is_moderator(): bool
{
    return current_global_role() === 'moderator';
}

/**
 * Indique si une fonctionnalité gérée par feature flag est activée.
 */
function feature_enabled(string $key, bool $default = true): bool
{
    return FeatureFlagRepository::isEnabled($key, $default);
}

/**
 * Accès au TPE : profil professionnel validé, ou au moins un compte « pro » actif.
 */
function is_professional(): bool
{
    $userId = current_user_id();
    if (! $userId) {
        return false;
    }

    static $cache = [];

    return $cache[$userId] ??= UserRepository::isProfessional((new UserRepository())->find($userId))
        || collect((new AccountRepository())->getByUser($userId))
            ->contains(fn (array $a) => ($a['type'] ?? '') === 'pro' && empty($a['disabled_at']));
}

function current_avatar(): string
{
    return (string) (session('avatar') ?? '');
}

/**
 * Formate un montant avec notation compacte pour les grandes valeurs.
 *
 * - En dessous de 1 000 000 : formatage standard (1 234,56)
 * - Au-delà : notation compacte avec suffixe (M / Md / Bn / Bd / Tn / Td / Qa / Qd / Qi / Qid / Sx / Sxd ...)
 *   La valeur exacte est toujours accessible via l'attribut title du <abbr>.
 *
 * @param float  $amount   Montant brut
 * @param int    $decimals Décimales pour la partie compacte (défaut : 2)
 * @return string          Chaîne HTML (avec <abbr> si compaction active)
 */
function fmt_amount_smart(float $amount, int $decimals = 2): string
{
    $exact = number_format($amount, $decimals, ',', ' ');
    $abs   = abs($amount);

    $scales = [
        ['threshold' => 1.0e39, 'suffix' => 'Sxd'],
        ['threshold' => 1.0e36, 'suffix' => 'Sx'],
        ['threshold' => 1.0e33, 'suffix' => 'Qid'],
        ['threshold' => 1.0e30, 'suffix' => 'Qi'],
        ['threshold' => 1.0e27, 'suffix' => 'Qd'],
        ['threshold' => 1.0e24, 'suffix' => 'Qa'],
        ['threshold' => 1.0e21, 'suffix' => 'Td'],
        ['threshold' => 1.0e18, 'suffix' => 'Tn'],
        ['threshold' => 1.0e15, 'suffix' => 'Bd'],
        ['threshold' => 1.0e12, 'suffix' => 'Bn'],
        ['threshold' => 1.0e9,  'suffix' => 'Md'],
        ['threshold' => 1.0e6,  'suffix' => 'M'],
    ];

    $compact = null;
    foreach ($scales as $scale) {
        $threshold = (float) $scale['threshold'];
        if ($abs >= $threshold) {
            $compact = number_format($amount / $threshold, $decimals, ',', ' ') . '&nbsp;' . $scale['suffix'];
            break;
        }
    }

    if ($compact === null) {
        return $exact;
    }

    return '<abbr title="' . htmlspecialchars($exact, ENT_QUOTES, 'UTF-8') . '" style="text-decoration:underline dotted;cursor:help;">'
        . $compact
        . '</abbr>';
}

/**
 * Formate un montant pour un message destiné à l'utilisateur : « 1 234,56 ».
 */
function fmt_number(float $amount): string
{
    return number_format($amount, 2, ',', ' ');
}

/**
 * Convertit une saisie de montant en nombre arrondi au centime.
 *
 * Accepte la virgule ou le point décimal et les séparateurs de milliers
 * (espace, espace insécable) : « 1 234,56 », « 1234.56 », « -12,5 ».
 * Retourne null si la saisie est vide ou n'est pas un nombre.
 */
function parse_amount(mixed $raw): ?float
{
    if ($raw === null) {
        return null;
    }
    if (is_int($raw) || is_float($raw)) {
        return round((float) $raw, 2);
    }
    $s = str_replace([' ', "\xc2\xa0", "\xe2\x80\xaf"], '', trim((string) $raw));
    $s = str_replace(',', '.', $s);
    if ($s === '' || !preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $s)) {
        return null;
    }
    return round((float) $s, 2);
}

/**
 * Formate une date pour l'affichage.
 */
function format_date(?string $date, string $format = 'd/m/Y H:i'): string
{
    if (!$date) {
        return '-';
    }
    $dt = new DateTime($date);
    return $dt->format($format);
}

/**
 * Parse une saisie de date flexible (formats multiples).
 * Accepte : d/m/Y H:i, d/m/Y, Y-m-d\TH:i, Y-m-d H:i:s, Y-m-d H:i
 * Retourne un DateTime ou null si le parsing échoue.
 */
function parse_datetime_input(?string $raw): ?DateTime
{
    $raw = trim($raw ?? '');
    if ($raw === '') {
        return null;
    }

    $formats = [
        'd/m/Y H:i',
        'd/m/Y',
        'Y-m-d\TH:i',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
    ];

    foreach ($formats as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $raw);
        if ($dt !== false) {
            return $dt;
        }
    }

    return null;
}

/**
 * Formate une date relative (il y a X minutes, etc.).
 */
function time_ago(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $now = new DateTime();
    $then = new DateTime($date);
    $diff = $now->diff($then);

    if ($diff->y > 0) {
        return "il y a {$diff->y} an" . ($diff->y > 1 ? 's' : '');
    }
    if ($diff->m > 0) {
        return "il y a {$diff->m} mois";
    }
    if ($diff->d > 0) {
        return "il y a {$diff->d} jour" . ($diff->d > 1 ? 's' : '');
    }
    if ($diff->h > 0) {
        return "il y a {$diff->h} heure" . ($diff->h > 1 ? 's' : '');
    }
    if ($diff->i > 0) {
        return "il y a {$diff->i} minute" . ($diff->i > 1 ? 's' : '');
    }
    return "à l'instant";
}

/**
 * Icône Bootstrap Icons associée à une catégorie d'opération.
 */
function category_icon(?string $category): string
{
    return [
        'Alimentation' => 'bi-basket', 'Transport' => 'bi-car-front', 'Logement' => 'bi-house',
        'Santé' => 'bi-heart-pulse', 'Loisirs' => 'bi-controller', 'Vêtements' => 'bi-bag',
        'Éducation' => 'bi-mortarboard', 'Factures' => 'bi-receipt', 'Abonnements' => 'bi-arrow-repeat',
        'Restaurants' => 'bi-cup-hot', 'Voyages' => 'bi-airplane', 'Animaux' => 'bi-heart',
        'Cadeaux' => 'bi-gift', 'Impôts & taxes' => 'bi-bank', 'Épargne' => 'bi-piggy-bank',
        'Salaire' => 'bi-briefcase', 'Freelance' => 'bi-laptop', 'Investissement' => 'bi-graph-up-arrow',
        'Remboursement' => 'bi-arrow-counterclockwise', 'Allocations' => 'bi-building', 'Vente' => 'bi-tag',
        'Intérêts' => 'bi-percent', 'Loyer perçu' => 'bi-key', 'Virement' => 'bi-arrow-left-right',
        'Prélèvement' => 'bi-calendar2-check', 'Agios' => 'bi-exclamation-triangle', 'Crédit' => 'bi-cash-coin',
        'Chèque' => 'bi-journal-check', 'Carte' => 'bi-credit-card',
        'Carte bancaire' => 'bi-credit-card-2-back',
    ][$category ?? ''] ?? 'bi-tag';
}

/**
 * Libellé de jour relatif pour regrouper un historique (« Aujourd'hui », « Hier », « 12 novembre 2026 »).
 */
function day_label(string $date): string
{
    $d = new DateTime(substr($date, 0, 10));
    $today = new DateTime('today');
    $diff = (int) $today->diff($d)->format('%r%a');
    if ($diff === 0) {
        return 'Aujourd\'hui';
    }
    if ($diff === -1) {
        return 'Hier';
    }
    $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $label = (int) $d->format('j') . ' ' . $months[(int) $d->format('n') - 1];

    return $d->format('Y') === $today->format('Y') ? $label : $label . ' ' . $d->format('Y');
}
