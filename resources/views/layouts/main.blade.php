<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#3b5bdb">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        // Thème appliqué avant l'affichage pour éviter un flash clair.
        try { var t = localStorage.getItem('theme'); if (t === 'dark' || t === 'light') document.documentElement.dataset.theme = t; } catch (e) {}
    </script>
    <title>{{ $title ?? 'BankApp' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="/css/style.css?v={!! filemtime(public_path('css/style.css')) !!}">
    @stack('styles')
</head>
<body>
    @php
        $__path = '/' . ltrim(request()->path(), '/');
        $__is = function (string ...$prefixes) use ($__path): bool {
            foreach ($prefixes as $p) {
                if ($__path === $p || str_starts_with($__path, rtrim($p, '/') . '/')) {
                    return true;
                }
            }
            return false;
        };
        $__badge = fn (int $n): string => $n > 99 ? '99+' : (string) $n;
    @endphp
    <header class="tb" role="banner">
        <div class="container tb-inner">
            <a href="{{ is_authenticated() ? '/dashboard' : '/' }}" class="tb-brand" aria-label="BankApp — accueil">
                <span class="tb-brand-mark" aria-hidden="true"><i class="bi bi-bank2"></i></span>
                <span class="tb-brand-name">BankApp</span>
            </a>

            @if (is_authenticated())
                @php
                    $__unreadMsgs   = (new \App\Repositories\ConversationRepository())->countTotalUnread((int) current_user_id());
                    $__unreadNotifs = (new \App\Repositories\NotificationRepository())->countUnread((int) current_user_id());
                    $__pendingPR    = (new \App\Repositories\PaymentRequestRepository())->countPendingForRecipient((int) current_user_id());
                    $__pendingFR    = (new \App\Repositories\FriendshipRepository())->countPendingReceived((int) current_user_id());

                    // [libellé, icône, [liens : [url, icône, titre, description]]]
                    $__menus = [
                        'ops' => ['Opérations', 'bi-grid', array_values(array_filter([
                            ['/transfers/create', 'bi-arrow-left-right', 'Virement', 'Entre vos comptes ou vers un tiers'],
                            ['/transfers/recurring', 'bi-arrow-repeat', 'Virements permanents', 'Programmés et récurrents'],
                            ['/beneficiaries', 'bi-person-lines-fill', 'Bénéficiaires', 'Vos amis enregistrés'],
                            ['/accounts/create', 'bi-plus-circle', 'Nouveau compte', 'Courant, épargne, joint…'],
                            ['/tickets', 'bi-ticket-perforated', 'Demandes', 'Support et réclamations'],
                            (is_professional() || is_moderator()) ? ['/pos', 'bi-shop', 'Terminal de paiement', 'Encaisser par carte'] : null,
                        ]))],
                        'finance' => ['Finance', 'bi-bar-chart-line', [
                            ['/budget', 'bi-pie-chart', 'Budgets', 'Suivi mensuel par catégorie'],
                            ['/loans', 'bi-cash-coin', 'Crédits', 'Vos prêts et échéanciers'],
                            ['/loans/simulator', 'bi-calculator', 'Simulateur', 'Estimer une mensualité'],
                            ['/interests', 'bi-graph-up-arrow', 'Intérêts', 'Épargne rémunérée'],
                        ]],
                        'pay' => ['Paiements', 'bi-wallet2', [
                            ['/cards', 'bi-credit-card-2-front', 'Cartes', 'Plafonds, blocage, détails'],
                            ['/checkbooks', 'bi-journal-check', 'Chéquiers', 'Commandes et chèques émis'],
                            ['/payment-requests', 'bi-send', 'Demandes d\'argent', 'Envoyées et reçues'],
                        ]],
                    ];
                    $__modGroups = [
                        'Vue d\'ensemble' => [['/moderation', 'bi-speedometer2', 'Tableau de bord'], ['/moderation/audit-log', 'bi-journal-text', 'Journal d\'audit']],
                        'Comptes & utilisateurs' => [['/moderation/users', 'bi-people', 'Utilisateurs'], ['/moderation/accounts/create', 'bi-plus-square', 'Créer un compte'], ['/moderation/internal-accounts/create', 'bi-tools', 'Compte interne (test)'], ['/moderation/guardianships', 'bi-person-heart', 'Tutelles']],
                        'Transactions' => [['/moderation/transfers', 'bi-arrow-left-right', 'Virements'], ['/moderation/direct-debits', 'bi-calendar2-check', 'Prélèvements'], ['/moderation/mandates', 'bi-file-earmark-text', 'Mandats'], ['/moderation/recurring-transfers', 'bi-arrow-repeat', 'Virements récurrents']],
                        'Crédit, épargne & découvert' => [['/moderation/loans', 'bi-cash-coin', 'Crédits'], ['/moderation/savings-rate', 'bi-piggy-bank', 'Taux d\'épargne'], ['/moderation/overdraft-authorizations', 'bi-shield-plus', 'Dépassements de découvert']],
                        'Support' => [['/moderation/tickets', 'bi-ticket-perforated', 'Tickets'], ['/moderation/api-clients', 'bi-plug', 'Clients API'], ['/moderation/pos-payments', 'bi-shop', 'Paiements TPE']],
                        'Configuration' => [['/moderation/features', 'bi-toggles', 'Fonctionnalités'], ['/moderation/events', 'bi-calendar2-week', 'Événements'], ['/moderation/supervisors', 'bi-person-badge', 'Superviseurs']],
                    ];
                    $__menuActive = fn (array $items): bool => (bool) array_filter($items, fn ($i) => $__is($i[0]));
                @endphp

                <button class="tb-burger" type="button" aria-label="Ouvrir le menu" aria-controls="tbDrawer" aria-expanded="false">
                    <span></span><span></span><span></span>
                </button>

                <div class="tb-drawer" id="tbDrawer">
                    <nav class="tb-nav" aria-label="Navigation principale">
                        <a href="/dashboard" class="tb-link {{ $__is('/dashboard') ? 'is-active' : '' }}" @if ($__is('/dashboard')) aria-current="page" @endif>
                            <i class="bi bi-house" aria-hidden="true"></i><span>Accueil</span>
                        </a>

                        @foreach ($__menus as $__key => [$__label, $__icon, $__items])
                            <div class="tb-dd {{ $__menuActive($__items) ? 'is-active' : '' }}">
                                <button type="button" class="tb-dd-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="tbMenu-{{ $__key }}">
                                    <i class="bi {{ $__icon }}" aria-hidden="true"></i><span>{{ $__label }}</span>
                                    <i class="bi bi-chevron-down tb-chevron" aria-hidden="true"></i>
                                </button>
                                <div class="tb-dd-panel" id="tbMenu-{{ $__key }}">
                                    @foreach ($__items as [$__url, $__ico, $__title, $__desc])
                                        <a href="{{ $__url }}" class="tb-dd-item {{ $__is($__url) ? 'is-active' : '' }}">
                                            <span class="tb-dd-icon" aria-hidden="true"><i class="bi {{ $__ico }}"></i></span>
                                            <span class="tb-dd-text"><strong>{{ $__title }}</strong><small>{{ $__desc }}</small></span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        @if (is_moderator())
                            <div class="tb-dd tb-dd--mod {{ $__is('/moderation') ? 'is-active' : '' }}">
                                <button type="button" class="tb-dd-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="tbMenu-mod">
                                    <i class="bi bi-shield-check" aria-hidden="true"></i><span>Modération</span>
                                    <i class="bi bi-chevron-down tb-chevron" aria-hidden="true"></i>
                                </button>
                                <div class="tb-dd-panel tb-mega" id="tbMenu-mod">
                                    @foreach ($__modGroups as $__group => $__links)
                                        <div class="tb-mega-group">
                                            <div class="tb-mega-title">{{ $__group }}</div>
                                            @foreach ($__links as [$__url, $__ico, $__title])
                                                <a href="{{ $__url }}" class="tb-mega-item {{ $__path === $__url ? 'is-active' : '' }}">
                                                    <i class="bi {{ $__ico }}" aria-hidden="true"></i>{{ $__title }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </nav>

                    <div class="tb-actions">
                        <button type="button" class="tb-search" data-search-open aria-haspopup="dialog" aria-keyshortcuts="Control+K">
                            <i class="bi bi-search" aria-hidden="true"></i><span class="tb-search__label">Rechercher</span><kbd>Ctrl K</kbd>
                        </button>
                        @foreach ([
                            ['/friends', 'bi-people', 'Amis', $__pendingFR],
                            ['/payment-requests', 'bi-send', 'Demandes d\'argent', $__pendingPR],
                            ['/messages', 'bi-envelope', 'Messagerie', $__unreadMsgs],
                            ['/notifications', 'bi-bell', 'Notifications', $__unreadNotifs],
                        ] as [$__url, $__ico, $__title, $__count])
                            <a href="{{ $__url }}" class="tb-icon {{ $__is($__url) ? 'is-active' : '' }}" title="{{ $__title }}"
                               aria-label="{{ $__title }}{{ $__count > 0 ? ' (' . $__count . ' en attente)' : '' }}">
                                <i class="bi {{ $__ico }}{{ $__count > 0 ? '-fill' : '' }}" aria-hidden="true"></i>
                                <span class="tb-icon-label">{{ $__title }}</span>
                                @if ($__count > 0)<span class="tb-badge">{{ $__badge($__count) }}</span>@endif
                            </a>
                        @endforeach

                        <div class="tb-dd tb-dd--user">
                            <button type="button" class="tb-dd-toggle tb-user" aria-expanded="false" aria-haspopup="true" aria-controls="tbMenu-user">
                                <span class="tb-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(current_username(), 0, 1)) }}</span>
                                <span class="tb-user-name">{{ current_username() }}</span>
                                <i class="bi bi-chevron-down tb-chevron" aria-hidden="true"></i>
                            </button>
                            <div class="tb-dd-panel tb-dd-panel--right" id="tbMenu-user">
                                <div class="tb-user-head">
                                    <strong>{{ current_username() }}</strong>
                                    <small>{{ is_moderator() ? 'Modérateur' : 'Client' }}</small>
                                </div>
                                <a href="/profile" class="tb-dd-item {{ $__is('/profile') ? 'is-active' : '' }}">
                                    <span class="tb-dd-icon" aria-hidden="true"><i class="bi bi-person"></i></span>
                                    <span class="tb-dd-text"><strong>Mon profil</strong><small>Mot de passe, PIN, QR code</small></span>
                                </a>
                                <div class="tb-theme" role="group" aria-label="Thème">
                                    <button type="button" data-theme-choice="light" aria-pressed="false"><i class="bi bi-sun" aria-hidden="true"></i> Clair</button>
                                    <button type="button" data-theme-choice="dark" aria-pressed="false"><i class="bi bi-moon-stars" aria-hidden="true"></i> Sombre</button>
                                    <button type="button" data-theme-choice="system" aria-pressed="false"><i class="bi bi-circle-half" aria-hidden="true"></i> Auto</button>
                                </div>
                                <a href="/logout" class="tb-dd-item tb-dd-item--danger">
                                    <span class="tb-dd-icon" aria-hidden="true"><i class="bi bi-box-arrow-right"></i></span>
                                    <span class="tb-dd-text"><strong>Déconnexion</strong></span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tb-backdrop" aria-hidden="true"></div>
            @else
                <div class="tb-guest">
                    <a href="/login" class="tb-link">Connexion</a>
                    <a href="/register" class="btn btn-sm btn-primary">Inscription</a>
                </div>
            @endif
        </div>
    </header>

    <main class="main-content">
        <div class="container">
            @include('partials.flash')

            @if (is_authenticated() && is_moderator() && is_account_control_active())
                @php $control = account_control_context(); @endphp
                <div class="alert alert-warning" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
                    <div>
                        <strong><i class="bi bi-incognito"></i> Prise de main active</strong>
                        <div style="font-size:0.9rem;opacity:0.95;">
                            Vous utilisez actuellement le compte de <strong>{{ (string) ($control['target_username'] ?? '') }}</strong> (#{!! (int) ($control['target_user_id'] ?? 0) !!}).
                            Toute opération de modération nécessite une authentification superviseur.
                        </div>
                    </div>
                    <form method="POST" action="/moderation/users/control/stop" style="margin:0;">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">
                            <i class="bi bi-box-arrow-left"></i> Quitter la prise de main
                        </button>
                    </form>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    @if (is_authenticated())
    <!-- Barre de navigation inférieure (mobile ≤ 768px) -->
    <nav class="bn" aria-label="Navigation principale mobile">
        @foreach ([
            ['/dashboard', 'bi-house', 'Accueil', $__is('/dashboard'), 0],
            ['/cards', 'bi-credit-card-2-front', 'Cartes', $__is('/cards'), 0],
            ['/transfers/create', 'bi-arrow-left-right', 'Virement', $__is('/transfers'), 0],
            ['/notifications', 'bi-bell', 'Alertes', $__is('/notifications'), $__unreadNotifs],
            ['/profile', 'bi-person', 'Profil', $__is('/profile'), 0],
        ] as [$__url, $__ico, $__label, $__active, $__count])
            <a href="{{ $__url }}" class="bn-item {{ $__active ? 'is-active' : '' }} {{ $__url === '/transfers/create' ? 'bn-item--main' : '' }}"
               @if ($__active) aria-current="page" @endif>
                <span class="bn-icon"><i class="bi {{ $__ico }}{{ ($__active || $__count > 0) && !str_contains($__ico, 'arrow') ? '-fill' : '' }}" aria-hidden="true"></i>
                    @if ($__count > 0)<span class="tb-badge">{{ $__badge($__count) }}</span>@endif
                </span>
                <span class="bn-label">{{ $__label }}</span>
            </a>
        @endforeach
    </nav>
    @endif

    <footer class="footer">
        <div class="container">
            <p>&copy; {!! date('Y') !!} BankApp — Simulation bancaire</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
    <script src="/js/app.js?v={!! filemtime(public_path('js/app.js')) !!}"></script>
    @if (is_authenticated())
    <dialog class="sheet search-sheet" id="search-dialog" aria-label="Recherche">
        <div class="card card-static sheet__card">
            <div class="search-sheet__field">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="search-input" placeholder="Rechercher une opération, un compte, une page…" autocomplete="off"
                       role="combobox" aria-expanded="false" aria-controls="search-results" aria-autocomplete="list">
                <button type="button" class="sheet__close" data-close aria-label="Fermer la recherche"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="search-sheet__results" id="search-results" role="listbox" aria-label="Résultats"></div>
            <div class="search-sheet__hint"><kbd>↑</kbd><kbd>↓</kbd> naviguer · <kbd>Entrée</kbd> ouvrir · <kbd>Échap</kbd> fermer</div>
        </div>
    </dialog>
    @endif
    @stack('scripts')
</body>
</html>
