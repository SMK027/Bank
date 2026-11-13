@if (($account['type'] ?? '') === 'pro' && isset($posPayments))
<!-- ======================================================= -->
<!-- Section : Encaissements TPE                             -->
<!-- ======================================================= -->
<div class="card mt-2" id="pos-payments-section" style="border-left:3px solid var(--success,#22c55e);">
    <div class="card-header" style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
        <h3 style="margin:0;"><i class="bi bi-credit-card-2-front" style="color:var(--success,#22c55e);"></i> Encaissements TPE</h3>
        @php
            $totalNet  = 0.0;
            $cntOk     = 0;
            $cntCancel = 0;
            foreach ($posPayments as $_pp) {
                if (!empty($_pp['cancelled_at'])) { $cntCancel++; continue; }
                $totalNet += (float) $_pp['net_amount'];
                $cntOk++;
            }
        
@endphp
        @if ($cntOk > 0)
            <span class="badge" style="background:var(--success,#22c55e);color:#fff;">{!! $cntOk !!} encaissement{!! $cntOk > 1 ? 's' : '' !!}</span>
        @endif
        @if ($cntCancel > 0)
            <span class="badge bg-secondary">{!! $cntCancel !!} annulé{!! $cntCancel > 1 ? 's' : '' !!}</span>
        @endif
        @if ($isModerator)
            <a href="/moderation/pos-payments?merchant={!! (int) $account['id'] !!}"
               class="btn btn-outline btn-sm" style="margin-left:auto;font-size:0.82rem;"
               title="Gérer les encaissements depuis la modération">
                <i class="bi bi-shield-check"></i> Modération TPE
            </a>
        @else
            <span style="margin-left:auto;font-size:0.9rem;font-weight:600;color:var(--success,#22c55e);">
                Net encaissé : {!! number_format($totalNet, 2, ',', ' ') !!} {{ $account['currency'] }}
            </span>
        @endif
    </div>
    <div class="card-body" style="{!! empty($posPayments) ? 'padding:1.5rem;' : 'padding:0;' !!}">
        @if (empty($posPayments))
            <div style="text-align:center;color:var(--text-muted);padding:1rem 0;">
                <i class="bi bi-credit-card-2-front" style="font-size:1.8rem;opacity:0.25;display:block;margin-bottom:0.5rem;"></i>
                Aucun encaissement TPE enregistré sur ce compte.
            </div>
        @else
            <div class="table-responsive">
                <table class="table" style="margin:0;">
                    <thead>
                        <tr>
                            <th style="width:3.5rem;">#</th>
                            <th>Date</th>
                            <th>Carte</th>
                            <th>Client</th>
                            <th class="text-right">Montant</th>
                            <th class="text-right">Remboursé</th>
                            <th class="text-right">Net</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                    @php
 foreach ($posPayments as $pp):
                        $ppCancelled = !empty($pp['cancelled_at']);
                        $ppDeferred  = !empty($pp['deferred_debit_id']);
                        $ppRefunded  = (float) $pp['total_refunded'] > 0;
                        $ppNet       = (float) $pp['net_amount'];
                        $ppAmount    = (float) $pp['amount'];
                    
@endphp
                        <tr class="{!! $ppCancelled ? 'text-muted' : '' !!}">
                            <td class="text-small">{!! (int) $pp['id'] !!}</td>
                            <td class="text-small">{!! date('d/m/Y H:i', strtotime($pp['created_at'])) !!}</td>
                            <td>
                                @if (!empty($pp['comment']))
                                    <span class="text-small text-muted" title="{{ $pp['comment'] }}">
                                        {{ substr($pp['comment'], 0, 30) }}
                                    </span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if (!empty($pp['client_name']))
                                    <strong class="text-small">{{ $pp['client_name'] }}</strong>
                                    @if (!empty($pp['client_account_name']))
                                        <br><span class="text-small text-muted">{{ $pp['client_account_name'] }}</span>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <strong>{!! number_format($ppAmount, 2, ',', ' ') !!}</strong>
                                <span class="text-muted text-small">{{ $pp['currency'] }}</span>
                            </td>
                            <td class="text-right">
                                @if ($ppRefunded)
                                    <span style="color:var(--warning,#d97706);">
                                        {!! number_format((float) $pp['total_refunded'], 2, ',', ' ') !!}
                                    </span>
                                    <span class="text-muted text-small">{{ $pp['currency'] }}</span>
                                    <!-- Détail remboursements -->
                                    <details style="display:inline-block;margin-top:0.2rem;font-size:0.78rem;">
                                        <summary style="cursor:pointer;color:var(--text-muted);">
                                            {!! count($pp['refunds']) !!} remb.
                                        </summary>
                                        <div style="padding:0.4rem 0.5rem;background:var(--bg-secondary,#f8f9fa);border-radius:4px;margin-top:0.2rem;white-space:nowrap;">
                                            @foreach ($pp['refunds'] as $rf)
                                                <div>
                                                    {!! date('d/m/Y H:i', strtotime($rf['refunded_at'])) !!}
                                                    — {!! number_format((float) $rf['amount'], 2, ',', ' ') !!} {{ $pp['currency'] }}
                                                    @if (!empty($rf['refunded_by_name']))
                                                        <span class="text-muted">(par {{ $rf['refunded_by_name'] }})</span>
                                                    @endif
                                                    @if (!empty($rf['reason']))
                                                        <br><span class="text-muted" style="padding-left:0.5rem;">{{ $rf['reason'] }}</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @if ($ppCancelled)
                                    <span class="text-muted">—</span>
                                @else
                                    <strong style="color:{!! $ppNet > 0 ? 'var(--success,#22c55e)' : 'var(--text-muted)' !!};">
                                        {!! number_format($ppNet, 2, ',', ' ') !!}
                                    </strong>
                                    <span class="text-muted text-small">{{ $pp['currency'] }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($ppCancelled)
                                    <span class="badge bg-secondary">Annulé</span>
                                    @if (!empty($pp['cancel_reason']))
                                        <br><small class="text-muted" title="{{ $pp['cancel_reason'] }}">{{ mb_substr($pp['cancel_reason'], 0, 35) }}{!! mb_strlen($pp['cancel_reason']) > 35 ? '…' : '' !!}</small>
                                    @endif
                                @elseif ($ppDeferred)
                                    <span class="badge bg-warning text-dark">Différé</span>
                                @elseif ($ppRefunded && $ppNet <= 0.001)
                                    <span class="badge badge-success">Succès</span>
                                    <br><span class="badge bg-secondary text-small" style="margin-top:0.2rem;">Remboursé intégralement</span>
                                @elseif ($ppRefunded)
                                    <span class="badge badge-success">Succès</span>
                                    <br><span class="badge bg-warning text-dark text-small" style="margin-top:0.2rem;">Remb. partiel</span>
                                @else
                                    <span class="badge badge-success">Succès</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr style="border-top:2px solid var(--border-color);font-weight:600;">
                            <td colspan="4" class="text-right text-small text-muted">Total</td>
                            <td class="text-right">
                                {!! number_format(array_sum(array_column($posPayments, 'amount')), 2, ',', ' ') !!}
                                <span class="text-muted text-small">{{ $account['currency'] }}</span>
                            </td>
                            <td class="text-right" style="color:var(--warning,#d97706);">
                                {!! number_format(array_sum(array_column($posPayments, 'total_refunded')), 2, ',', ' ') !!}
                                <span class="text-muted text-small">{{ $account['currency'] }}</span>
                            </td>
                            <td class="text-right" style="color:var(--success,#22c55e);">
                                {!! number_format($totalNet, 2, ',', ' ') !!}
                                <span class="text-muted text-small">{{ $account['currency'] }}</span>
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
</div>
@endif
