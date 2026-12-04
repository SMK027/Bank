<!-- ======================================================= -->
<!-- Section : Virements permanents (récurrents)             -->
<!-- ======================================================= -->
<div class="card mt-2" id="recurring-transfers" style="border-left:3px solid var(--primary);">
    <div class="card-header" style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
        <h3 class="m-0"><i class="bi bi-arrow-repeat" style="color:var(--primary);"></i> Virements permanents</h3>
        @php $activeCount = count(array_filter($recurringTransfers ?? [], fn($r) => ($r['status'] ?? '') === 'active')); @endphp
        @if ($activeCount > 0)
            <span class="badge" style="background:var(--primary);color:#fff;">{!! $activeCount !!} actif{!! $activeCount > 1 ? 's' : '' !!}</span>
        @endif
        <a href="/transfers/create" class="btn btn-primary btn-sm" style="margin-left:auto;">
            <i class="bi bi-plus-lg"></i> Nouveau
        </a>
    </div>
    <div class="card-body" style="{!! empty($recurringTransfers) ? 'padding:1.5rem;' : 'padding:0;' !!}">
        @if (empty($recurringTransfers))
            <div class="empty-inline-center">
                <i class="bi bi-arrow-repeat" style="font-size:1.8rem;opacity:0.25;display:block;margin-bottom:0.5rem;"></i>
                Aucun virement permanent lié à ce compte.
                <div class="mt-075">
                    <a href="/transfers/create" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg"></i> Créer un virement récurrent
                    </a>
                </div>
            </div>
        @else
        <div class="table-responsive">
            <table class="table m-0" id="recurring-transfers-table">
                <thead>
                    <tr>
                        <th>Sens</th>
                        <th>De</th>
                        <th>Vers</th>
                        <th class="text-right">Montant</th>
                        <th>Intervalle</th>
                        <th>Prochain</th>
                        <th>Motif</th>
                        <th>Statut</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recurringTransfers as $r)
                    @php $isEmitter = (int) $r['from_account_id'] === (int) $account['id']; @endphp
                    <tr>
                        <td>
                            @if ($isEmitter)
                                <span class="badge badge-danger" title="Ce compte est émetteur">
                                    <i class="bi bi-arrow-up-right"></i> Sortant
                                </span>
                            @else
                                <span class="badge badge-success" title="Ce compte est destinataire">
                                    <i class="bi bi-arrow-down-left"></i> Entrant
                                </span>
                            @endif
                        </td>
                        <td style="font-size:0.88rem;">
                            @if ($isEmitter)
                                <strong>{{ $r['from_account_name'] }}</strong>
                                <small class="text-muted">(ce compte)</small>
                            @else
                                {{ $r['from_account_name'] }}
                            @endif
                        </td>
                        <td style="font-size:0.88rem;">
                            @if (!$isEmitter)
                                <strong>{{ $r['to_account_name'] }}</strong>
                                <small class="text-muted">(ce compte)</small>
                            @else
                                {{ $r['to_account_name'] }}
                            @endif
                        </td>
                        <td class="text-right font-bold {!! $isEmitter ? 'text-danger' : 'text-success' !!}">
                            {!! $isEmitter ? '−' : '+' !!}
                            {!! fmt_amount_smart((float) $r['amount']) !!}
                            {{ $account['currency'] }}
                        </td>
                        <td style="white-space:nowrap;font-size:0.88rem;">
                            <i class="bi bi-arrow-clockwise" style="opacity:0.5;"></i>
                            {{ \App\Repositories\RecurringTransferRepository::scheduleLabel($r) }}
                            @php $__end = \App\Repositories\RecurringTransferRepository::endConditionLabels($r, $account['currency']); @endphp
                            @if ($__end)
                            <div style="font-size:0.75rem;color:var(--text-muted);white-space:normal;" title="Conditions de fin">
                                <i class="bi bi-stop-circle"></i> {{ implode(' · ', $__end) }}
                            </div>
                            @endif
                        </td>
                        <td style="font-size:0.85rem;white-space:nowrap;">
                            @if (($r['status'] ?? '') === 'active')
                                <i class="bi bi-calendar-event" style="opacity:0.5;"></i>
                                {{ format_date($r['next_execution_at']) }}
                            @else
                                —
                            @endif
                        </td>
                        <td style="font-size:0.85rem;color:var(--text-muted);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            {{ $r['motif'] ?: '—' }}
                        </td>
                        <td>
                            @if (($r['status'] ?? '') === 'active')
                                <span class="badge badge-success">Actif</span>
                            @else
                                <span class="badge badge-secondary">Annulé</span>
                            @endif
                        </td>
                        <td>
                            @if (($r['status'] ?? '') === 'active' && ($isOwner || $isModerator))
                            <form class="d-inline" method="POST" action="/transfers/recurring/{!! (int) $r['id'] !!}/cancel"
                                 
                                  onsubmit="return confirm('Annuler ce virement récurrent #{!! (int) $r['id'] !!} ?')">
                                @csrf
                                <input type="hidden" name="redirect_to" value="/accounts/{!! (int) $account['id'] !!}#recurring-transfers">
                                <button type="submit" class="btn btn-outline-danger btn-sm"
                                        style="padding:0.2rem 0.5rem;font-size:0.78rem;"
                                        title="Annuler ce virement récurrent">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            </form>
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
