<?php

namespace App\Http\Controllers;

use App\Repositories\AccountRepository;
use App\Repositories\FriendshipRepository;
use Illuminate\Support\Facades\DB;

/**
 * Recherche globale (Ctrl+K) : opérations, comptes, amis, demandes et pages.
 * Ne renvoie que ce que l'utilisateur effectif a le droit de voir.
 */
class SearchController extends Controller
{
    private const LIMIT = 6;

    public function search()
    {
        $q = trim((string) request()->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $q      = mb_substr($q, 0, 80);
        $like   = '%' . addcslashes($q, '%_\\') . '%';
        $userId = (int) $this->getCurrentUserId();
        $access = (new AccountRepository())->getAccessibleAccounts($userId);
        $accounts = array_merge($access['own'] ?? [], $access['shared'] ?? []);
        $byId   = [];
        foreach ($accounts as $a) {
            $byId[(int) $a['id']] = $a;
        }

        $groups = [];

        $pages = array_values(array_filter(self::pages(), fn ($p) => mb_stripos($p['title'] . ' ' . $p['keywords'], $q) !== false));
        if ($pages) {
            $groups[] = ['label' => 'Pages', 'items' => array_map(fn ($p) => [
                'title' => $p['title'], 'sub' => $p['sub'], 'url' => $p['url'], 'icon' => $p['icon'],
            ], array_slice($pages, 0, self::LIMIT))];
        }

        $accItems = [];
        foreach ($accounts as $a) {
            if (mb_stripos((string) $a['name'], $q) !== false) {
                $accItems[] = ['title' => $a['name'], 'sub' => (AccountRepository::TYPES[$a['type'] ?? '']['label'] ?? 'Compte') . ' · ' . $a['currency'],
                    'url' => '/accounts/' . (int) $a['id'], 'icon' => 'bi-wallet2'];
            }
        }
        if ($accItems) {
            $groups[] = ['label' => 'Comptes', 'items' => array_slice($accItems, 0, self::LIMIT)];
        }

        if ($byId) {
            $rows = DB::table('transactions')
                ->whereIn('account_id', array_keys($byId))
                ->where(fn ($w) => $w->where('comment', 'like', $like)->orWhere('category', 'like', $like))
                ->orderByDesc('created_at')->limit(self::LIMIT)
                ->get(['id', 'account_id', 'type', 'amount', 'category', 'comment', 'created_at']);
            if ($rows->isNotEmpty()) {
                $groups[] = ['label' => 'Opérations', 'items' => $rows->map(function ($t) use ($byId) {
                    $acc = $byId[(int) $t->account_id];
                    $sign = $t->type === 'income' ? '+' : '−';
                    return [
                        'title' => trim((string) $t->comment) !== '' ? $t->comment : $t->category,
                        'sub'   => date('d/m/Y', strtotime($t->created_at)) . ' · ' . $acc['name'] . ' · ' . $t->category,
                        'meta'  => $sign . number_format((float) $t->amount, 2, ',', ' ') . ' ' . $acc['currency'],
                        'tone'  => $t->type === 'income' ? 'pos' : 'neg',
                        'url'   => '/accounts/' . (int) $t->account_id . '?q=' . urlencode(trim((string) $t->comment) !== '' ? $t->comment : $t->category) . '#history',
                        'icon'  => category_icon($t->category),
                    ];
                })->all()];
            }
        }

        $friends = array_values(array_filter((new FriendshipRepository())->getFriends($userId),
            fn ($f) => mb_stripos((string) $f['friend_username'], $q) !== false));
        if ($friends) {
            $groups[] = ['label' => 'Amis', 'items' => array_map(fn ($f) => [
                'title' => $f['friend_username'], 'sub' => 'Ami', 'url' => '/friends', 'icon' => 'bi-person',
            ], array_slice($friends, 0, self::LIMIT))];
        }

        $tickets = DB::table('tickets')->where('user_id', $userId)->where('subject', 'like', $like)
            ->orderByDesc('created_at')->limit(self::LIMIT)->get(['id', 'subject', 'status']);
        if ($tickets->isNotEmpty()) {
            $groups[] = ['label' => 'Demandes', 'items' => $tickets->map(fn ($t) => [
                'title' => $t->subject, 'sub' => 'Demande #' . $t->id, 'url' => '/tickets/' . (int) $t->id, 'icon' => 'bi-ticket-perforated',
            ])->all()];
        }

        return response()->json(['groups' => $groups]);
    }

    /** Pages de l'application proposées par la recherche. */
    private static function pages(): array
    {
        $pages = [
            ['/dashboard', 'Tableau de bord', 'accueil comptes solde', 'bi-house', 'Vos comptes'],
            ['/transfers/create', 'Faire un virement', 'virement envoyer argent', 'bi-arrow-left-right', 'Opérations'],
            ['/transfers/recurring', 'Virements permanents', 'récurrent programmé', 'bi-arrow-repeat', 'Opérations'],
            ['/beneficiaries', 'Bénéficiaires', 'carnet amis virement', 'bi-person-lines-fill', 'Opérations'],
            ['/accounts/create', 'Ouvrir un compte', 'nouveau compte épargne', 'bi-plus-circle', 'Opérations'],
            ['/cards', 'Cartes', 'carte bancaire plafond', 'bi-credit-card-2-front', 'Paiements'],
            ['/checkbooks', 'Chéquiers', 'chèque', 'bi-journal-check', 'Paiements'],
            ['/payment-requests', 'Demandes d\'argent', 'rembourser demander', 'bi-send', 'Paiements'],
            ['/budget', 'Budgets', 'budget catégorie mensuel', 'bi-pie-chart', 'Finance'],
            ['/loans', 'Crédits', 'prêt emprunt échéance', 'bi-cash-coin', 'Finance'],
            ['/loans/simulator', 'Simulateur de crédit', 'simulation mensualité', 'bi-calculator', 'Finance'],
            ['/interests', 'Intérêts', 'épargne rémunération', 'bi-graph-up-arrow', 'Finance'],
            ['/friends', 'Amis', 'contacts', 'bi-people', 'Social'],
            ['/messages', 'Messagerie', 'messages conversation', 'bi-envelope', 'Social'],
            ['/tickets', 'Demandes au support', 'ticket aide réclamation', 'bi-ticket-perforated', 'Support'],
            ['/notifications', 'Notifications', 'alertes', 'bi-bell', 'Compte'],
            ['/profile', 'Mon profil', 'mot de passe pin qr', 'bi-person', 'Compte'],
            ['/profile#alertes', 'Mes alertes', 'notification email seuil', 'bi-bell', 'Profil'],
        ];
        if (is_professional() || is_moderator()) {
            $pages[] = ['/pos', 'Terminal de paiement', 'tpe encaisser carte', 'bi-shop', 'Paiements'];
        }
        if (is_moderator()) {
            $pages[] = ['/moderation', 'Modération', 'administration', 'bi-shield-check', 'Modération'];
            $pages[] = ['/moderation/users', 'Utilisateurs', 'modération comptes', 'bi-people', 'Modération'];
            $pages[] = ['/moderation/audit-log', 'Journal d\'audit', 'logs historique', 'bi-journal-text', 'Modération'];
        }

        return array_map(fn ($p) => ['url' => $p[0], 'title' => $p[1], 'keywords' => $p[2], 'icon' => $p[3], 'sub' => $p[4]], $pages);
    }
}
