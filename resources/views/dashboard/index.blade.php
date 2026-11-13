@extends('layouts.main')

@section('content')
@php
$ownEventAccounts = array_values(array_filter($ownAccounts, fn(array $a) => ($a['type'] ?? '') === 'event'));
$ownRegularAccounts = array_values(array_filter($ownAccounts, fn(array $a) => ($a['type'] ?? '') !== 'event'));

$internalEventAccounts = array_values(array_filter($internalAccounts ?? [], fn(array $a) => ($a['type'] ?? '') === 'event'));
$internalRegularAccounts = array_values(array_filter($internalAccounts ?? [], fn(array $a) => ($a['type'] ?? '') !== 'event'));

$sharedEventAccounts = array_values(array_filter($sharedAccounts, fn(array $a) => ($a['type'] ?? '') === 'event'));
$sharedRegularAccounts = array_values(array_filter($sharedAccounts, fn(array $a) => ($a['type'] ?? '') !== 'event'));

$eventAccountsCount = count($ownEventAccounts) + count($internalEventAccounts) + count($sharedEventAccounts);
@endphp

@php
@endphp

<div class="page-header">
    <div>
        <h1><i class="bi bi-bank2" aria-hidden="true"></i> Tableau de bord</h1>
        <p class="page-description">Bienvenue, {{ current_username() }}. Voici un aperçu de vos comptes.</p>
    </div>
    @if (!$isMinor)
    <a href="/accounts/create" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nouveau compte</a>
    @endif
</div>

<!-- Synthèse -->
<div class="stats-grid">
    @php $__sym = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF', 'CAD' => 'CA$', 'JPY' => '¥', 'XOF' => 'CFA', 'MAD' => 'DH']; @endphp
    <div class="stat-card stat-card--hero">
        <div class="stat-label">Solde total personnel</div>
        @php
            $g    = $grandTotal;
            $gSym = $__sym[$g['currency']] ?? $g['currency'];
            $multi = count($g['breakdown']) > 1 || !empty($g['unconverted']);
            $detail = collect($g['breakdown'])->map(fn ($b, $c) => fmt_number($b['balance']) . ' ' . $c
                . ($c !== $g['currency'] ? ' (1 ' . $c . ' = ' . number_format($b['rate'], 4, ',', ' ') . ' ' . $g['currency'] . ')' : ''))->implode(' · ');
        @endphp
        <div class="stat-value" @if ($multi) title="Converti aux taux en vigueur : {{ $detail }}" @endif>{!! fmt_amount_smart($g['balance']) !!} {{ $gSym }}</div>
        @if ($g['pending_debits'] > 0.001)
            <div class="stat-sub" title="Solde après toutes les opérations débitrices à venir ({{ fmt_number($g['pending_debits']) }} {{ $g['currency'] }} de débits)"><i class="bi bi-clock" aria-hidden="true"></i> À venir : {!! fmt_amount_smart($g['balance'] - $g['pending_debits']) !!} {{ $gSym }}</div>
        @endif
        @if (count($g['breakdown']) > 1)
            <div class="stat-sub stat-sub--currency"><i class="bi bi-currency-exchange" aria-hidden="true"></i> Toutes devises converties en {{ $g['currency'] }}</div>
        @endif
        @foreach ($g['unconverted'] as $cur => $t)
            <div class="stat-sub stat-sub--currency" title="Taux de change indisponible : montant non converti">+ {!! fmt_amount_smart($t['balance']) !!} {{ $__sym[$cur] ?? $cur }} (non converti)</div>
        @endforeach
    </div>
    <div class="stat-card">
        <div class="stat-label">Mes comptes</div>
        <div class="stat-value">{!! count($ownRegularAccounts) !!}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Comptes partagés</div>
        <div class="stat-value">{!! count($sharedRegularAccounts) !!}</div>
    </div>
    @if ($eventAccountsCount > 0)
    <div class="stat-card">
        <div class="stat-label">Comptes événementiels</div>
        <div class="stat-value">{!! $eventAccountsCount !!}</div>
    </div>
    @endif
    @if (!empty($internalRegularAccounts))
    <div class="stat-card">
        <div class="stat-label">Comptes internes (test)</div>
        <div class="stat-value">{!! count($internalRegularAccounts) !!}</div>
    </div>
    @endif
</div>

<!-- Mes comptes -->
<h2 class="section-title">
    <i class="bi bi-wallet2" aria-hidden="true"></i> Mes comptes
    @if (!empty($ownRegularAccounts))<span class="section-count">{!! count($ownRegularAccounts) !!}</span>@endif
</h2>

@if (empty($ownRegularAccounts))
    <div class="empty-state">
        <div class="empty-icon"><i class="bi bi-bank" aria-hidden="true"></i></div>
        @if ($isMinor)
            <p>Aucun compte bancaire ouvert pour le moment.</p>
            <p class="text-muted text-small">Les comptes mineurs sont ouverts par la modération.</p>
        @else
            <p>Vous n'avez pas encore de compte bancaire.</p>
            <a href="/accounts/create" class="btn btn-primary">Créer mon premier compte</a>
        @endif
    </div>
@else
    <div class="card-grid">
        @foreach ($ownRegularAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'own'])
        @endforeach
    </div>
@endif

<!-- Comptes partagés et sous tutelle -->
@if (!empty($sharedRegularAccounts))
    <h2 class="section-title">
        <i class="bi bi-people" aria-hidden="true"></i> Comptes partagés &amp; sous tutelle
        <span class="section-count">{!! count($sharedRegularAccounts) !!}</span>
    </h2>
    <div class="card-grid">
        @foreach ($sharedRegularAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'shared'])
        @endforeach
    </div>
@endif

@if ($eventAccountsCount > 0)
    <h2 class="section-title section-title--event">
        <i class="bi bi-calendar2-week" aria-hidden="true"></i> Comptes événementiels
        <span class="section-count">{!! $eventAccountsCount !!}</span>
    </h2>
    <div class="section-note section-note--event">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>Valables uniquement jusqu'à la fin de l'événement, non reconductibles.</span>
    </div>
    <div class="card-grid">
        @foreach ($ownEventAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'event-own'])
        @endforeach
        @foreach ($internalEventAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'event-internal'])
        @endforeach
        @foreach ($sharedEventAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'event-shared'])
        @endforeach
    </div>
@endif

@if (!empty($eventLeaderboard))
    <h2 class="section-title section-title--event">
        <i class="bi bi-trophy" aria-hidden="true"></i> Classement événementiel
    </h2>
    <div class="table-responsive leaderboard mb-3">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Rang</th>
                    <th scope="col">Compte</th>
                    <th scope="col">Prestige</th>
                    <th scope="col" class="amount">Revenu / min</th>
                    <th scope="col" class="amount">Améliorations</th>
                    <th scope="col" class="amount">Investissement</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($eventLeaderboard as $entry)
                    <tr>
                        <td>
                            @php $rank = (int) $entry['rank']; @endphp
                            <span class="badge {!! $rank === 1 ? 'badge-gold' : 'badge-neutral' !!}">#{!! $rank !!}</span>
                        </td>
                        <td><strong>{{ $entry['name'] }}</strong></td>
                        <td>{{ $entry['prestige_tier'] }}</td>
                        <td class="amount text-success">+{!! fmt_amount_smart((float) $entry['income_per_minute']) !!} €</td>
                        <td class="amount">{!! (int) $entry['owned_upgrades_count'] !!}</td>
                        <td class="amount">{!! fmt_amount_smart((float) $entry['total_spent']) !!} €</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<!-- Comptes internes de modération -->
@if (!empty($internalRegularAccounts))
    <h2 class="section-title section-title--internal">
        <i class="bi bi-tools" aria-hidden="true"></i> Comptes internes (test)
        <span class="section-count">{!! count($internalRegularAccounts) !!}</span>
    </h2>
    <div class="section-note section-note--internal">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>Réservés à la modération : toutes les opérations sont autorisées, partage impossible.</span>
    </div>
    <div class="card-grid">
        @foreach ($internalRegularAccounts as $account)
            @include('dashboard._account_card', ['account' => $account, 'variant' => 'internal'])
        @endforeach
    </div>
@endif
@endsection
