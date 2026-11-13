@extends('layouts.main')

@section('content')
@php
/** @var array $payments */
/** @var array $cardsById */
/** @var array $filters */
/** @var bool  $hasFilters */
/** @var array $posStatus */
/** @var array $suspendedUsers */
$filters            = $filters            ?? [];
$hasFilters         = $hasFilters         ?? false;
$posStatus          = $posStatus          ?? ['is_disabled' => false, 'reason' => '', 'disabled_at' => null, 'disabled_until' => null];
$suspendedUsers     = $suspendedUsers     ?? [];
$f = static fn(string $k): string => htmlspecialchars((string) ($filters[$k] ?? ''), ENT_QUOTES, 'UTF-8');
@endphp
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
    <h1><i class="bi bi-shop"></i> Paiements TPE</h1>
    <span class="text-muted text-small">
        {!! count($payments) !!} opération(s){!! $hasFilters ? ' (filtrées)' : ' récente(s)' !!}
    </span>
</div>

<!-- Panneau d'activation/désactivation du TPE -->
<div class="card mb-3 pos-status-card">
    <div class="card-body" style="display:flex;flex-direction:column;gap:0.6rem;">
        @if ($posStatus['is_disabled'])
            <div style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
                <span class="badge badge-danger" style="font-size:0.85rem;">
                    <i class="bi bi-power"></i> TPE désactivé
                </span>
                @if (!empty($posStatus['disabled_at']))
                    <span class="text-muted text-small">
                        depuis le {{ date('d/m/Y H:i', strtotime($posStatus['disabled_at'])) }}
                    </span>
                @endif
                @if (!empty($posStatus['disabled_until']))
                    <span class="text-muted text-small">
                        — réactivation auto le {{ date('d/m/Y H:i', strtotime($posStatus['disabled_until'])) }}
                    </span>
                @else
                    <span class="text-muted text-small">— durée indéterminée</span>
                @endif
            </div>
            @if (!empty($posStatus['reason']))
                <div class="text-small">
                    <strong>Motif :</strong> {{ $posStatus['reason'] }}
                </div>
            @endif
            <form method="POST" action="/moderation/pos-payments/enable" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-success btn-sm"
                        onclick="return confirm('Réactiver le TPE pour toute la plateforme ?');">
                    <i class="bi bi-power"></i> Réactiver le TPE
                </button>
            </form>
        @else
            <div style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
                <span class="badge badge-success" style="font-size:0.85rem;">
                    <i class="bi bi-check-circle"></i> TPE actif
                </span>
                <span class="text-muted text-small">Tous les commerçants peuvent encaisser des paiements par carte.</span>
            </div>
            <details>
                <summary class="btn btn-outline-danger btn-sm" style="cursor:pointer;display:inline-block;">
                    <i class="bi bi-power"></i> Désactiver le TPE
                </summary>
                <form method="POST" action="/moderation/pos-payments/disable"
                      style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0.6rem;align-items:end;margin-top:0.75rem;"
                      onsubmit="return confirm('Désactiver le TPE pour toute la plateforme ?');">
                    @csrf
                    <div style="grid-column:1 / -1;">
                        <label class="form-label text-small" for="pos-disable-reason">Motif <span class="text-danger">*</span></label>
                        <textarea id="pos-disable-reason" name="reason" rows="2" maxlength="500"
                                  class="form-control form-control-sm" required
                                  placeholder="Décrivez la raison de la désactivation (incident, maintenance, fraude…)"></textarea>
                    </div>
                    <div>
                        <label class="form-label text-small" for="pos-disable-until">Réactivation automatique (facultatif)</label>
                        <input type="datetime-local" id="pos-disable-until" name="disabled_until"
                               class="form-control form-control-sm">
                        <small class="text-muted">Laissez vide pour une désactivation à durée indéterminée.</small>
                    </div>
                    <div style="display:flex;align-items:end;">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="bi bi-power"></i> Confirmer la désactivation
                        </button>
                    </div>
                </form>
            </details>
        @endif
    </div>
</div>

<!-- Panneau : comptes professionnels suspendus du TPE + formulaire de suspension -->
<div class="card mb-3">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;">
        <h4 style="margin:0;font-size:0.95rem;">
            <i class="bi bi-shop-window"></i> Suspension d'un commerçant
        </h4>
        @if (!empty($suspendedUsers))
            <span class="badge badge-danger">{!! count($suspendedUsers) !!} commerçant(s) suspendu(s)</span>
        @else
            <span class="badge badge-success">Aucune suspension active</span>
        @endif
    </div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:1rem;">

        @if (!empty($suspendedUsers))
        <!-- Liste des commerçants actuellement suspendus -->
        <div class="table-responsive">
            <table class="table" style="font-size:0.88rem;">
                <thead>
                    <tr>
                        <th>Commerçant</th>
                        <th>Suspendu depuis</th>
                        <th>Jusqu'au</th>
                        <th>Motif</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($suspendedUsers as $su)
                    <tr>
                        <td>
                            {{ $su['company_name'] ?? $su['username'] }}
                            <br><small class="text-muted">{{ $su['email'] }}</small>
                            @if (!empty($su['siret']))
                                <br><small class="text-muted">SIRET {{ $su['siret'] }}</small>
                            @endif
                        </td>
                        <td class="text-small">{{ date('d/m/Y H:i', strtotime($su['pos_suspended_at'])) }}</td>
                        <td class="text-small">
                            @if (!empty($su['pos_suspended_until']))
                                {{ date('d/m/Y H:i', strtotime($su['pos_suspended_until'])) }}
                            @else
                                <span class="text-muted">Indéterminée</span>
                            @endif
                        </td>
                        <td class="text-small">{!! e($su['pos_suspend_reason'] ?? '') ?: '<span class="text-muted">—</span>' !!}</td>
                        <td style="text-align:right;">
                            <form method="POST"
                                  action="/moderation/pos-payments/user/{!! (int) $su['id'] !!}/resume"
                                  style="display:inline;"
                                  onsubmit="return confirm('Réactiver l\'accès TPE de ce commerçant ?');">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm">
                                    <i class="bi bi-play-fill"></i> Réactiver
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif

        <!-- Formulaire de nouvelle suspension -->
        <details {!! empty($suspendedAccounts) ? 'open' : '' !!}>
            <summary class="btn btn-outline-danger btn-sm" style="cursor:pointer;display:inline-block;">
                <i class="bi bi-slash-circle"></i> Suspendre un compte commerçant
            </summary>
            <form method="POST" action=""
                  id="pos-merchant-suspend-form"
                  style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:0.6rem;align-items:end;margin-top:0.75rem;"
                  onsubmit="
                    var id = document.getElementById('pos-suspend-account-id').value;
                    if (!id) { alert('Sélectionnez un compte professionnel dans la liste.'); return false; }
                    this.action = '/moderation/pos-payments/user/' + id + '/suspend';
                    return confirm('Suspendre ce compte du TPE ?');
                  ">
                @csrf
                <!-- Champ caché qui reçoit l'ID sélectionné -->
                <input type="hidden" id="pos-suspend-account-id">
                <!-- Autocomplete -->
                <div style="grid-column:1 / -1;position:relative;">
                    <label class="form-label text-small" for="pos-suspend-account-search">
                        Compte professionnel <span class="text-danger">*</span>
                    </label>
                    <input type="text" id="pos-suspend-account-search"
                           class="form-control form-control-sm"
                           placeholder="Rechercher par nom de compte, titulaire, e-mail, société, SIRET…"
                           autocomplete="off">
                    <div id="pos-suspend-account-suggestions"
                         style="display:none;position:absolute;z-index:400;width:100%;
                                background:var(--card-bg,#fff);border:1px solid var(--border-color);
                                border-radius:4px;max-height:200px;overflow-y:auto;
                                box-shadow:0 4px 12px rgba(0,0,0,.15);top:calc(100% + 2px);left:0;">
                    </div>
                    <div id="pos-suspend-account-badge" style="display:none;margin-top:0.35rem;font-size:0.82rem;">
                        <span class="badge bg-success" id="pos-suspend-account-label"></span>
                        <a href="#" id="pos-suspend-account-clear" style="margin-left:0.4rem;font-size:0.78rem;">
                            <i class="bi bi-x-circle"></i> Effacer
                        </a>
                    </div>
                </div>
                <div style="grid-column:1 / -1;">
                    <label class="form-label text-small" for="pos-suspend-reason">
                        Motif <span class="text-danger">*</span>
                    </label>
                    <textarea id="pos-suspend-reason" name="reason" rows="2" maxlength="500"
                              class="form-control form-control-sm" required
                              placeholder="Raison de la suspension (fraude, contrôle, plainte…)"></textarea>
                </div>
                <div>
                    <label class="form-label text-small" for="pos-suspend-until">
                        Réactivation automatique (facultatif)
                    </label>
                    <input type="datetime-local" id="pos-suspend-until" name="suspended_until"
                           class="form-control form-control-sm">
                    <small class="text-muted">Vide = durée indéterminée.</small>
                </div>
                <div style="display:flex;align-items:end;">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="bi bi-slash-circle"></i> Confirmer la suspension
                    </button>
                </div>
            </form>
        </details>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="/moderation/pos-payments" class="pos-search-form"
              style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0.6rem 0.8rem;align-items:end;">
            <div>
                <label class="form-label text-small" for="pos-f-client">Client</label>
                <input type="text" id="pos-f-client" name="client" value="{!! $f('client') !!}"
                       class="form-control form-control-sm"
                       placeholder="Nom, compte ou #id" autocomplete="off">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-merchant">Commerçant</label>
                <input type="text" id="pos-f-merchant" name="merchant" value="{!! $f('merchant') !!}"
                       class="form-control form-control-sm"
                       placeholder="Nom, compte ou #id" autocomplete="off">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-amount-min">Montant min</label>
                <input type="number" id="pos-f-amount-min" name="amount_min" value="{!! $f('amount_min') !!}"
                       step="0.01" min="0" class="form-control form-control-sm" placeholder="0,00">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-amount-max">Montant max</label>
                <input type="number" id="pos-f-amount-max" name="amount_max" value="{!! $f('amount_max') !!}"
                       step="0.01" min="0" class="form-control form-control-sm" placeholder="0,00">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-date-from">Du</label>
                <input type="date" id="pos-f-date-from" name="date_from" value="{!! $f('date_from') !!}"
                       class="form-control form-control-sm">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-date-to">Au</label>
                <input type="date" id="pos-f-date-to" name="date_to" value="{!! $f('date_to') !!}"
                       class="form-control form-control-sm">
            </div>
            <div>
                <label class="form-label text-small" for="pos-f-status">Statut</label>
                <select id="pos-f-status" name="status" class="form-control form-control-sm">
                    @php $st = $filters['status'] ?? ''; @endphp
                    <option value=""           {!! $st === ''           ? 'selected' : '' !!}>Tous</option>
                    <option value="success"    {!! $st === 'success'    ? 'selected' : '' !!}>Succès</option>
                    <option value="deferred"   {!! $st === 'deferred'   ? 'selected' : '' !!}>Différé</option>
                    <option value="failed"     {!! $st === 'failed'     ? 'selected' : '' !!}>Échec</option>
                    <option value="cancelled"  {!! $st === 'cancelled'  ? 'selected' : '' !!}>Annulé</option>
                </select>
            </div>
            <div style="display:flex;gap:0.4rem;align-items:end;">
                <button type="submit" class="btn btn-primary btn-sm" style="white-space:nowrap;">
                    <i class="bi bi-search"></i> Rechercher
                </button>
                @if ($hasFilters)
                <a href="/moderation/pos-payments" class="btn btn-outline btn-sm" style="white-space:nowrap;"
                   title="Réinitialiser les filtres">
                    <i class="bi bi-x-lg"></i>
                </a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @if (empty($payments))
            <p class="text-muted text-center" style="padding:1.5rem 0;margin:0;">
                <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:0.5rem;"></i>
                {!! $hasFilters
                    ? 'Aucun paiement TPE ne correspond aux critères de recherche.'
                    : 'Aucun paiement TPE enregistré.' !!}
            </p>
        @else
            <div class="table-responsive">
                <table class="table moderation-pos-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Carte</th>
                            <th>Client</th>
                            <th>Commerçant</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    @php
 foreach ($payments as $p):
                        $cancelled        = !empty($p['cancelled_at']);
                        $failed           = ($p['status'] ?? '') === 'failed';
                        $deferred         = !empty($p['deferred_debit_id']);
                        $cardLast4        = $cardsById[(int) ($p['card_id'] ?? 0)]['last4'] ?? null;
                        $isRefundOp       = ($p['operation'] ?? 'debit') !== 'debit';
                        $pid              = (int) $p['id'];
                        $origAmount       = (float) $p['amount'];
                        $alreadyRefunded  = (float) ($refundsMap[$pid] ?? 0);
                        $refundable       = round($origAmount - $alreadyRefunded, 2);
                        $currency         = e($p['currency'] ?? 'EUR');
                    
@endphp
                        <tr>
                            <td>{!! $pid !!}</td>
                            <td>
                                <span class="text-small">{!! date('d/m/Y H:i', strtotime($p['created_at'])) !!}</span>
                            </td>
                            <td>
                                @if ($cardLast4 !== null)
                                    <code>**** {{ $cardLast4 }}</code>
                                @else
                                    <span class="text-muted text-small">Carte supprimée</span>
                                @endif
                                @if ($isRefundOp)
                                    <br><span class="badge badge-info text-small">Remboursement</span>
                                @endif
                            </td>
                            <td>
                                @if (!empty($p['account_id']))
                                    @if (!empty($p['client_name']))
                                        <strong class="text-small">{{ $p['client_name'] }}</strong><br>
                                    @endif
                                    <a href="/accounts/{!! (int) $p['account_id'] !!}" class="text-small">
                                        {!! !empty($p['client_account_name']) ? e($p['client_account_name']) : '#' . (int) $p['account_id'] !!}
                                    </a>
                                @else
                                    <span class="text-muted text-small">Compte supprimé</span>
                                @endif
                            </td>
                            <td>
                                @if (!empty($p['merchant_account_id']))
                                    @if (!empty($p['merchant_name']))
                                        <strong class="text-small">{{ $p['merchant_name'] }}</strong><br>
                                    @endif
                                    <a href="/accounts/{!! (int) $p['merchant_account_id'] !!}" class="text-small">
                                        {!! !empty($p['merchant_account_name']) ? e($p['merchant_account_name']) : '#' . (int) $p['merchant_account_id'] !!}
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <strong>{!! number_format($origAmount, 2, ',', ' ') !!}</strong>
                                <span class="text-muted text-small">{!! $currency !!}</span>
                                @if ($alreadyRefunded > 0)
                                    <br><span class="text-small" style="color:var(--warning,#d97706);"
                                              title="Montant remboursé">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        {!! number_format($alreadyRefunded, 2, ',', ' ') !!} {!! $currency !!}
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if ($cancelled)
                                    <span class="badge bg-secondary">Annulé</span>
                                @elseif ($failed)
                                    <span class="badge badge-danger">Échec</span>
                                @elseif ($deferred)
                                    <span class="badge bg-warning text-dark">Différé</span>
                                @else
                                    <span class="badge badge-success">Succès</span>
                                    @if ($alreadyRefunded > 0 && $refundable > 0)
                                        <br><span class="badge bg-warning text-dark text-small" style="margin-top:0.2rem;">Remb. partiel</span>
                                    @elseif ($alreadyRefunded >= $origAmount - 0.001)
                                        <br><span class="badge bg-secondary text-small" style="margin-top:0.2rem;">Remb. total</span>
                                    @endif
                                @endif
                            </td>
                            <td style="text-align:right;white-space:nowrap;">
                                @if (!$cancelled && !$failed)
                                    <div style="display:flex;flex-direction:column;gap:0.3rem;align-items:flex-end;">

                                    @if ($refundable > 0.001 && !$isRefundOp)
                                        <!-- Remboursement partiel -->
                                        <details style="display:inline-block;text-align:left;">
                                            <summary class="btn btn-sm btn-warning" style="cursor:pointer;color:#000;">
                                                <i class="bi bi-arrow-counterclockwise"></i> Rembourser
                                            </summary>
                                            <div style="margin-top:0.5rem;min-width:260px;padding:0.6rem;background:var(--bg-secondary,#f8f9fa);border:1px solid var(--border-color);border-radius:4px;">
                                                <p class="text-small" style="margin:0 0 0.4rem;">
                                                    Remboursable&nbsp;: <strong>{!! number_format($refundable, 2, ',', ' ') !!} {!! $currency !!}</strong>
                                                </p>
                                                <form method="POST" action="/moderation/pos-payments/{!! $pid !!}/refund"
                                                      onsubmit="return confirm('Confirmer le remboursement ?');">
                                                    @csrf
                                                    <div style="display:flex;gap:0.4rem;flex-direction:column;">
                                                        <input type="number" name="refund_amount"
                                                               class="form-control form-control-sm"
                                                               min="0.01" max="{!! $refundable !!}"
                                                               step="0.01"
                                                               placeholder="Montant (max {!! number_format($refundable, 2, ',', ' ') !!} {!! $currency !!})"
                                                               required>
                                                        <input type="text" name="reason"
                                                               class="form-control form-control-sm"
                                                               placeholder="Motif (facultatif)" maxlength="255">
                                                        <button type="submit" class="btn btn-sm btn-warning" style="color:#000;">
                                                            <i class="bi bi-check-lg"></i> Valider
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </details>
                                    @endif

                                    <!-- Annulation complète -->
                                    <details style="display:inline-block;text-align:left;">
                                        <summary class="btn btn-sm btn-danger" style="cursor:pointer;">
                                            <i class="bi bi-x-circle"></i> Annuler
                                        </summary>
                                        <form method="POST" action="/moderation/pos-payments/{!! $pid !!}/cancel"
                                              style="display:flex;gap:0.4rem;align-items:center;margin-top:0.5rem;"
                                              onsubmit="return confirm('Annuler définitivement ce paiement TPE ?');">
                                            @csrf
                                            <input type="text" name="reason" class="form-control form-control-sm"
                                                   placeholder="Motif (facultatif)" maxlength="255">
                                            <button type="submit" class="btn btn-sm btn-danger">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </form>
                                    </details>

                                    </div>
                                @elseif ($cancelled)
                                    <span class="text-muted text-small" title="{{ (string) ($p['cancel_reason'] ?? '') }}">
                                        {!! date('d/m/Y H:i', strtotime($p['cancelled_at'])) !!}
                                    </span>
                                @else
                                    <span class="text-muted text-small">{{ (string) ($p['reason'] ?? '') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    'use strict';

    var searchInput  = document.getElementById('pos-suspend-account-search');
    var hiddenId     = document.getElementById('pos-suspend-account-id');
    var suggestions  = document.getElementById('pos-suspend-account-suggestions');
    var badge        = document.getElementById('pos-suspend-account-badge');
    var badgeLabel   = document.getElementById('pos-suspend-account-label');
    var clearBtn     = document.getElementById('pos-suspend-account-clear');

    if (!searchInput) return;

    var timer = null;

    function selectAccount(acc) {
        hiddenId.value = acc.id;
        var detail = acc.name + ' #' + acc.id;
        if (acc.company_name) detail += ' · ' + acc.company_name;
        if (acc.email)        detail += ' · ' + acc.email;
        badgeLabel.textContent = detail;
        badge.style.display = 'inline';
        searchInput.style.display = 'none';
        suggestions.style.display = 'none';
    }

    function clearSelection() {
        hiddenId.value = '';
        badgeLabel.textContent = '';
        badge.style.display = 'none';
        searchInput.style.display = '';
        searchInput.value = '';
        searchInput.focus();
    }

    clearBtn.addEventListener('click', function (e) {
        e.preventDefault();
        clearSelection();
    });

    searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        var q = searchInput.value.trim();
        if (q.length < 2) { suggestions.style.display = 'none'; return; }

        timer = setTimeout(function () {
            fetch('/moderation/pos-payments/merchants/search?q=' + encodeURIComponent(q), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) {
                    if (!r.ok) {
                        console.error('[TPE autocomplétion] Réponse HTTP', r.status, r.statusText);
                        return [];
                    }
                    return r.json();
                })
                .then(function (data) {
                    if (!Array.isArray(data) || !data.length) { suggestions.style.display = 'none'; return; }
                    suggestions.innerHTML = '';
                    data.forEach(function (acc) {
                        var item = document.createElement('div');
                        item.style.cssText = 'padding:0.5rem 0.8rem;cursor:pointer;border-bottom:1px solid var(--border-color);';

                        var mainLine = document.createElement('div');
                        mainLine.style.cssText = 'font-size:0.92rem;font-weight:600;';
                        mainLine.textContent = acc.name + (acc.currency ? ' (' + acc.currency.toUpperCase() + ')' : '');

                        var subLine = document.createElement('div');
                        subLine.style.cssText = 'font-size:0.78rem;color:var(--text-muted,#6c757d);margin-top:0.1rem;';
                        var parts = [];
                        if (acc.owner)        parts.push(acc.owner);
                        if (acc.email)        parts.push(acc.email);
                        if (acc.company_name) parts.push(acc.company_name);
                        if (acc.siret)        parts.push('SIRET\u00a0' + acc.siret);
                        parts.push('#' + acc.id);
                        subLine.textContent = parts.join(' · ');

                        item.appendChild(mainLine);
                        item.appendChild(subLine);

                        item.addEventListener('mouseenter', function () { item.style.background = 'var(--hover-bg,#f0f0f0)'; });
                        item.addEventListener('mouseleave', function () { item.style.background = ''; });
                        item.addEventListener('click', function () { selectAccount(acc); });
                        suggestions.appendChild(item);
                    });
                    suggestions.style.display = 'block';
                })
                .catch(function (err) {
                    console.error('[TPE autocomplétion] Erreur fetch :', err);
                    suggestions.style.display = 'none';
                });
        }, 250);
    });

    document.addEventListener('click', function (e) {
        if (!suggestions.contains(e.target) && e.target !== searchInput) {
            suggestions.style.display = 'none';
        }
    });
}());
</script>
@endsection
