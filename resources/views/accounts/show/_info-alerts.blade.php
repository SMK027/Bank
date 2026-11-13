@if ($isOwner && empty($account['type']))
<div class="alert alert-warning" style="display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
    <span>
        <i class="bi bi-tag"></i>
        <strong>Type de compte non défini.</strong>
        Définissez un type pour activer les règles de découvert adaptées.
    </span>
    <a href="/accounts/{!! (int) $account['id'] !!}/edit" class="btn btn-warning btn-sm" style="white-space:nowrap;">
        <i class="bi bi-pencil"></i> Définir le type
    </a>
</div>
@endif

@if (!empty($account['balance_alert_threshold']) && $balance < (float) $account['balance_alert_threshold'])
<div class="alert" style="border-left:4px solid var(--warning);display:flex;align-items:center;gap:0.75rem;">
    <i class="bi bi-bell-fill text-warning" style="font-size:1.3rem;"></i>
    <div>
        <strong>Solde sous le seuil d'alerte.</strong>
        Le solde actuel ({!! fmt_amount_smart($balance) !!} {{ $account['currency'] }})
        est inférieur au seuil configuré
        ({!! fmt_amount_smart((float) $account['balance_alert_threshold']) !!} {{ $account['currency'] }}).
    </div>
</div>
@endif

@if (!empty($overdraftAuthorization))
@php
    $__auth       = $overdraftAuthorization;
    $__authStatus = \App\Repositories\OverdraftAuthorizationRepository::computeStatus($__auth);
@endphp
<div class="alert" style="border-left:4px solid var(--success);display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
    <div style="display:flex;align-items:center;gap:0.75rem;">
        <i class="bi bi-shield-plus" style="font-size:1.3rem;color:var(--success);flex-shrink:0;"></i>
        <div>
            <strong>Autorisation de dépassement active.</strong>
            Limite supplémentaire de <strong>{!! fmt_amount_smart((float) $__auth['extra_limit']) !!} {{ $account['currency'] }}</strong>
            accordée à partir du {{ date('d/m/Y', strtotime($__auth['start_date'])) }}
            {!! $__auth['end_date'] ? 'jusqu\'au ' . e(date('d/m/Y', strtotime($__auth['end_date']))) : '(sans date de fin)' !!}.
            @if (!empty($__auth['reason']))
                — <em>{{ $__auth['reason'] }}</em>
            @endif
        </div>
    </div>
    @if ($isModerator)
    <form method="POST" action="/moderation/overdraft-authorizations/{!! (int) $__auth['id'] !!}/revoke"
          onsubmit="return confirm('Révoquer cette autorisation ?');" style="flex-shrink:0;">
        @csrf
        <button type="submit" class="btn btn-danger btn-sm">
            <i class="bi bi-x-circle"></i> Révoquer
        </button>
    </form>
    @endif
</div>
@endif
