@extends('layouts.main')

@section('content')
@php
/** @var array<string,array<int,array<string,mixed>>> $grouped */
$categoryLabels = [
    'auth'         => "Authentification",
    'accounts'     => "Comptes bancaires",
    'transactions' => "Opérations",
    'transfers'    => "Virements",
    'deferred'     => "Débits différés",
    'cards'        => "Cartes bancaires",
    'loans'        => "Crédits",
];
$categoryIcons = [
    'auth'         => 'bi-shield-lock',
    'accounts'     => 'bi-bank',
    'transactions' => 'bi-cash-stack',
    'transfers'    => 'bi-arrow-left-right',
    'deferred'     => 'bi-clock-history',
    'cards'        => 'bi-credit-card',
    'loans'        => 'bi-piggy-bank',
];
@endphp
<div class="page-header">
    <div>
        <h1><i class="bi bi-toggles"></i> Fonctionnalités du site</h1>
        <p class="page-description">
            Activez ou désactivez des pans entiers de la simulation pour
            préparer un scénario pédagogique (incident, maintenance, mode
            consultation seule…). Les modérateurs ne sont jamais bloqués
            par ces interrupteurs.
        </p>
    </div>
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
        <a href="/moderation" class="btn btn-outline btn-sm"><i class="bi bi-shield-check"></i> Comptes</a>
        <a href="/moderation/users" class="btn btn-outline btn-sm"><i class="bi bi-people"></i> Utilisateurs</a>
        <a href="/moderation/audit-log" class="btn btn-outline btn-sm"><i class="bi bi-journal-text"></i> Journal d'audit</a>
        <a href="/moderation/events" class="btn btn-outline btn-sm"><i class="bi bi-calendar2-week"></i> Événements</a>
        <a href="/moderation/supervisors" class="btn btn-outline btn-sm"><i class="bi bi-person-badge"></i> Superviseurs</a>
        <span class="btn btn-outline btn-sm disabled" aria-current="page"><i class="bi bi-toggles"></i> Fonctionnalités</span>
    </div>
</div>

<div class="alert alert-warning" style="margin-bottom:1.5rem;">
    <i class="bi bi-exclamation-triangle"></i>
    <strong>Attention :</strong> désactiver <code>auth.login</code> empêche
    toute nouvelle connexion, y compris celle des modérateurs. Réactivez la
    fonctionnalité depuis une session déjà ouverte ou directement en base.
</div>

@if (empty($grouped))
    <div class="card"><div class="card-body">
        <p class="text-muted">Aucune fonctionnalité configurée. Vérifiez que la migration 054 a bien été appliquée.</p>
    </div></div>
@else
    @foreach ($grouped as $category => $flags)
        <div class="card" style="margin-bottom:1.5rem;">
            <div class="card-header">
                <h3>
                    <i class="bi {{ $categoryIcons[$category] ?? 'bi-toggle2-on' }}"></i>
                    {{ $categoryLabels[$category] ?? ucfirst($category) }}
                </h3>
            </div>
            <div class="card-body" style="padding:0;overflow-x:auto;-webkit-overflow-scrolling:touch;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Fonctionnalité</th>
                            <th>Description</th>
                            <th style="width:120px;">État</th>
                            <th style="width:180px;">Dernière modif.</th>
                            <th style="width:160px;text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($flags as $flag)
                            @php $enabled = (int) $flag['enabled'] === 1; @endphp
                            <tr>
                                <td>
                                    <strong>{{ $flag['label'] }}</strong>
                                    <br><code style="font-size:0.75rem;color:var(--text-muted,#6b7280);">{{ $flag['flag_key'] }}</code>
                                </td>
                                <td style="max-width:480px;">{{ $flag['description'] ?? '' }}</td>
                                <td>
                                    @if ($enabled)
                                        <span class="badge bg-success"><i class="bi bi-check-circle"></i> Activée</span>
                                    @else
                                        <span class="badge bg-danger"><i class="bi bi-x-circle"></i> Désactivée</span>
                                    @endif
                                </td>
                                <td>
                                    @if (!empty($flag['updated_at']))
                                        <small class="text-muted">
                                            {{ date('d/m/Y H:i', strtotime((string) $flag['updated_at'])) }}
                                        </small>
                                    @else
                                        <small class="text-muted">—</small>
                                    @endif
                                </td>
                                <td style="text-align:right;">
                                    <form method="post" action="/moderation/features/{{ $flag['flag_key'] }}/toggle" style="display:inline;"
                                          onsubmit="return confirm('{!! $enabled ? 'Désactiver' : 'Activer' !!} la fonctionnalité « {{ addslashes($flag['label']) }} » ?');">
                                        <input type="hidden" name="csrf_token" value="{{ csrf_token() }}">
                                        @if ($enabled)
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-toggle-on"></i> Désactiver
                                            </button>
                                        @else
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-toggle-off"></i> Activer
                                            </button>
                                        @endif
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
@endif
@endsection
