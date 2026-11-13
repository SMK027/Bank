@extends('layouts.main')

@section('content')
@php
    $status  = $user['status'] ?? 'active';
    $isMod   = ($user['global_role'] ?? 'user') === 'moderator';
    $fr = fn (?string $st) => [
        'active' => 'Active', 'blocked' => 'Bloquée', 'expired' => 'Expirée', 'opposed' => 'Opposition', 'cancelled' => 'Annulé',
        'open' => 'Ouverte', 'in_progress' => 'En cours', 'pending' => 'En attente', 'resolved' => 'Résolue', 'closed' => 'Fermée', 'rejected' => 'Refusée',
        'accepted' => 'Accepté', 'closed_loan' => 'Soldé', 'paid' => 'Soldé', 'disbursed' => 'Versé',
    ][$st ?? ''] ?? ($st ?? '—');
    $frLoan = fn (?string $st) => \App\Repositories\LoanRepository::STATUS_LABELS[$st ?? ''] ?? $fr($st);
    $statusBadge = ['active' => ['badge-success', 'Actif'], 'suspended' => ['badge-warning', 'Suspendu'], 'banned' => ['badge-danger', 'Banni']][$status] ?? ['badge-neutral', $status];
@endphp

<nav class="breadcrumb-lite" aria-label="Fil d'Ariane"><a href="/moderation/users"><i class="bi bi-arrow-left" aria-hidden="true"></i> Utilisateurs</a></nav>

<section class="user-sheet card card-static" aria-labelledby="user-title">
    <div class="card-body user-sheet__head">
        <span class="user-sheet__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user['username'], 0, 1)) }}</span>
        <div class="user-sheet__id">
            <h1 id="user-title">{{ $user['username'] }}
                <span class="badge {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                @if ($isMod)<span class="badge badge-mod"><i class="bi bi-shield-check" aria-hidden="true"></i> Modérateur</span>@endif
                @if (!empty($user['is_professional']))<span class="badge badge-info"><i class="bi bi-briefcase" aria-hidden="true"></i> Pro</span>@endif
            </h1>
            <p>{{ $user['email'] }} · n° {{ $user['account_number'] ?? '—' }} · inscrit le {{ date('d/m/Y', strtotime($user['created_at'])) }}
                @if (!empty($user['birth_date'])) · né(e) le {{ date('d/m/Y', strtotime($user['birth_date'])) }} @endif
                @if (!empty($user['company_name'])) · {{ $user['company_name'] }} @endif
            </p>
            @if ($status === 'suspended' && !empty($user['suspended_until']))
                <p class="text-warning">Suspendu jusqu'au {{ date('d/m/Y', strtotime($user['suspended_until'])) }}</p>
            @endif
        </div>
        <dl class="user-sheet__totals">
            @forelse ($totals as $cur => $sum)
                <div><dt>Avoirs {{ $cur }}</dt><dd class="{{ $sum < 0 ? 'text-danger' : '' }}">{!! fmt_amount_smart($sum) !!}</dd></div>
            @empty
                <div><dt>Avoirs</dt><dd>—</dd></div>
            @endforelse
        </dl>
    </div>

    @unless ($isSelf)
    <div class="user-sheet__actions">
        @unless ($isMod)
            <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/control/start">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline"><i class="bi bi-incognito" aria-hidden="true"></i> Prendre la main</button>
            </form>
        @endunless
        <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/birth-date" class="user-sheet__suspend"
              onsubmit="return confirm('Modifier la date de naissance de {{ addslashes($user['username']) }} ? Cela peut changer son statut mineur/majeur.')">
            @csrf
            <label class="sr-only" for="birth-date-edit">Date de naissance</label>
            <input type="date" id="birth-date-edit" name="birth_date" class="form-control form-control-sm" required
                   value="{{ $user['birth_date'] ?? '' }}" max="{{ date('Y-m-d') }}" title="Date de naissance">
            <button type="submit" class="btn btn-sm btn-outline"><i class="bi bi-calendar3" aria-hidden="true"></i> Corriger la naissance</button>
        </form>
        <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/pin/reset" onsubmit="return confirm('Réinitialiser le PIN de {{ addslashes($user['username']) }} ?')">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline"><i class="bi bi-key" aria-hidden="true"></i> Réinitialiser le PIN</button>
        </form>
        @if (!$isMod)
            @if ($status === 'active')
                <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/suspend" class="user-sheet__suspend">
                    @csrf
                    <label class="sr-only" for="suspend-until">Fin de suspension</label>
                    <input type="date" id="suspend-until" name="suspended_until" class="form-control form-control-sm" min="{{ date('Y-m-d', strtotime('+1 day')) }}" title="Date de fin (vide = indéfini)">
                    <button type="submit" class="btn btn-sm btn-outline"><i class="bi bi-pause-circle" aria-hidden="true"></i> Suspendre</button>
                </form>
            @else
                <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/activate">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-play-circle" aria-hidden="true"></i> Réactiver</button>
                </form>
            @endif
            @if ($status !== 'banned')
                <form method="POST" action="/moderation/users/{{ (int) $user['id'] }}/ban" onsubmit="return confirm('Bannir définitivement « {{ addslashes($user['username']) }} » ?')">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle" aria-hidden="true"></i> Bannir</button>
                </form>
            @endif
        @endif
    </div>
    @endunless
</section>

<div class="user-sheet__grid">
    <section class="card card-static" aria-labelledby="us-accounts">
        <div class="card-header"><h3 id="us-accounts"><i class="bi bi-wallet2" aria-hidden="true"></i> Comptes <span class="section-count">{{ count($accounts) }}</span></h3></div>
        @if (empty($accounts))
            <div class="card-body"><p class="empty-inline">Aucun compte.</p></div>
        @else
        <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Compte</th><th scope="col">Type</th><th scope="col" class="amount">Solde</th><th scope="col">État</th></tr></thead>
            <tbody>
            @foreach ($accounts as $a)
                <tr>
                    <td><a href="/accounts/{{ (int) $a['id'] }}">{{ $a['name'] }}</a></td>
                    <td>{{ \App\Repositories\AccountRepository::TYPES[$a['type'] ?? '']['label'] ?? '—' }}</td>
                    <td class="amount {{ (float) $a['balance'] < 0 ? 'text-danger' : '' }}">{!! fmt_amount_smart((float) $a['balance']) !!} {{ $a['currency'] }}</td>
                    <td>
                        @if (!empty($a['disabled_at']))<span class="badge badge-closing">Résiliation</span>
                        @elseif (!empty($a['frozen']))<span class="badge badge-frozen">Gelé</span>
                        @else<span class="badge badge-success">Actif</span>@endif
                        @if (!empty($a['internal']))<span class="badge badge-internal">Interne</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </section>

    <section class="card card-static" aria-labelledby="us-cards">
        <div class="card-header"><h3 id="us-cards"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i> Cartes &amp; chéquiers <span class="section-count">{{ count($cards) + count($checkbooks) }}</span></h3></div>
        <div class="card-body">
            @if (empty($cards) && empty($checkbooks))
                <p class="empty-inline">Aucun moyen de paiement.</p>
            @else
                <ul class="mini-list">
                    @foreach ($cards as $c)
                        <li><i class="bi bi-credit-card" aria-hidden="true"></i> <span>{{ $c['label'] ?: 'Carte' }} •••• {{ $c['last4'] }}</span>
                            <span class="badge {{ ($c['status'] ?? '') === 'active' ? 'badge-success' : 'badge-neutral' }}">{{ $fr($c['status']) }}</span></li>
                    @endforeach
                    @foreach ($checkbooks as $cb)
                        <li><i class="bi bi-journal-check" aria-hidden="true"></i> <span>{{ $cb['label'] ?: 'Chéquier #' . $cb['id'] }}</span>
                            <span class="badge {{ ($cb['status'] ?? '') === 'active' ? 'badge-success' : 'badge-neutral' }}">{{ $fr($cb['status']) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="card card-static" aria-labelledby="us-loans">
        <div class="card-header"><h3 id="us-loans"><i class="bi bi-cash-coin" aria-hidden="true"></i> Crédits <span class="section-count">{{ count($loans) }}</span></h3></div>
        <div class="card-body">
            @if (empty($loans))
                <p class="empty-inline">Aucun crédit.</p>
            @else
                <ul class="mini-list">
                    @foreach ($loans as $l)
                        <li><i class="bi bi-cash-coin" aria-hidden="true"></i>
                            <a href="/moderation/loans/{{ (int) $l['id'] }}">Crédit #{{ (int) $l['id'] }} · {!! fmt_amount_smart((float) $l['amount']) !!}</a>
                            <span class="badge badge-neutral">{{ $frLoan($l['status']) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="card card-static" aria-labelledby="us-tickets">
        <div class="card-header"><h3 id="us-tickets"><i class="bi bi-ticket-perforated" aria-hidden="true"></i> Demandes <span class="section-count">{{ count($tickets) }}</span></h3></div>
        <div class="card-body">
            @if (empty($tickets))
                <p class="empty-inline">Aucune demande.</p>
            @else
                <ul class="mini-list">
                    @foreach (array_slice($tickets, 0, 8) as $t)
                        <li><i class="bi bi-ticket" aria-hidden="true"></i>
                            <a href="/moderation/tickets/{{ (int) $t['id'] }}">{{ $t['subject'] }}</a>
                            <span class="badge badge-neutral">{{ $fr($t['status']) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="card card-static user-sheet__wide" aria-labelledby="us-audit">
        <div class="card-header"><h3 id="us-audit"><i class="bi bi-journal-text" aria-hidden="true"></i> Journal d'activité</h3>
            <a href="/moderation/audit-log?username={{ urlencode($user['username']) }}" class="btn btn-outline btn-sm">Tout voir</a></div>
        @if (empty($audit))
            <div class="card-body"><p class="empty-inline">Aucune entrée.</p></div>
        @else
        <div class="table-responsive"><table class="table table-sm">
            <thead><tr><th scope="col">Date</th><th scope="col">Action</th><th scope="col">Par</th><th scope="col">Détails</th></tr></thead>
            <tbody>
            @foreach ($audit as $e)
                <tr>
                    <td class="nowrap">{{ date('d/m/Y H:i', strtotime($e['created_at'])) }}</td>
                    <td><span class="badge {{ \App\Repositories\AuditLogRepository::badgeClass($e['action']) }}">{{ \App\Repositories\AuditLogRepository::label($e['action']) }}</span></td>
                    <td>{{ $e['actor_name'] ?? 'Système' }}</td>
                    <td class="text-muted text-small">{!! \App\Repositories\AuditLogRepository::summarizeDetails(json_decode($e['details'] ?? '[]', true) ?: []) !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </section>
</div>
@endsection
