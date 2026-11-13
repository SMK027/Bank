<!-- ======================================================= -->
<!-- Section : Opérations à venir                          -->
<!-- ======================================================= -->
@php $hasUpcoming = !empty($pendingTransactions) || !empty($upcomingDebits) || !empty($pendingDeferredDebits) || !empty($upcomingLoanInstallments); @endphp
@php $hasPendingChecks = !empty($pendingChecks); @endphp
@php $totalUpcomingCount = count($pendingTransactions) + count($upcomingDebits) + count($pendingDeferredDebits ?? []) + count($upcomingLoanInstallments ?? []) + count($pendingChecks ?? []); @endphp
<div class="card mt-2" style="border-left: 3px solid var(--warning, #f59e0b);">
    <div class="card-header" style="display:flex;align-items:center;gap:0.6rem;">
        <h3 style="margin:0;"><i class="bi bi-clock" style="color:var(--warning,#f59e0b);"></i> Opérations à venir</h3>
        @if ($hasUpcoming || $hasPendingChecks)
            <span class="badge" style="background:var(--warning,#f59e0b);color:#fff;">
                {!! $totalUpcomingCount !!}
            </span>
        @endif
    </div>
    <div class="card-body">
        @if (!$hasUpcoming && !$hasPendingChecks)
            <div class="empty-state">
                <div class="empty-icon">🕐</div>
                <p>Aucune opération à venir.</p>
            </div>
        @else

            @if ($hasPendingChecks)
            <!-- Chèques émis en attente d'encaissement -->
            <h4 style="margin-bottom:0.6rem;font-size:0.95rem;display:flex;align-items:center;gap:0.4rem;">
                <i class="bi bi-journal-check" style="color:var(--warning,#f59e0b);"></i>
                Chèques en attente d'encaissement
                <span class="badge" style="background:var(--warning,#f59e0b);color:#fff;font-size:0.75em;">{!! count($pendingChecks) !!}</span>
                <a href="/checkbooks" class="text-small text-muted" style="margin-left:auto;font-weight:400;text-decoration:none;">
                    <i class="bi bi-journal-check"></i> Gérer les chéquiers
                </a>
            </h4>
            <div class="table-responsive" style="margin-bottom:1.25rem;">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Chéquier</th>
                            <th>N° chèque</th>
                            <th>Bénéficiaire</th>
                            <th>Montant</th>
                            <th>Émis le</th>
                            @if ($isOwner || $isGuardian || $isModerator)
                            <th style="text-align:right;">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($pendingChecks as $pchk)
                    <tr>
                        <td class="text-small">{{ $pchk['checkbook_label'] ?? '—' }}</td>
                        <td><strong>#{!! (int) $pchk['check_number'] !!}</strong></td>
                        <td>{{ $pchk['payee'] ?: '—' }}</td>
                        <td style="font-weight:600;color:var(--warning,#f59e0b);">
                            {!! number_format((float) $pchk['amount'], 2, ',', ' ') !!}&nbsp;{{ $account['currency'] }}
                        </td>
                        <td class="text-muted text-small">{!! date('d/m/Y', strtotime($pchk['created_at'])) !!}</td>
                        @if ($isOwner || $isGuardian || $isModerator)
                        <td style="text-align:right;">
                            <div class="btn-group btn-group-sm">
                                <form method="POST"
                                      action="/accounts/{!! (int) $account['id'] !!}/checks/{!! (int) $pchk['id'] !!}/confirm">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm"
                                            style="color:var(--success,#22c55e);border-color:var(--success,#22c55e);"
                                            onclick="return confirm('Confirmer l\'encaissement du chèque #{!! (int) $pchk['check_number'] !!} ({!! number_format((float) $pchk['amount'], 2, ',', ' ') !!}&nbsp;{{ $account['currency'] }}) ? Le débit sera effectué immédiatement.')">
                                        <i class="bi bi-check2-circle"></i> Encaissé
                                    </button>
                                </form>
                                <form method="POST"
                                      action="/accounts/{!! (int) $account['id'] !!}/checks/{!! (int) $pchk['id'] !!}/oppose">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm"
                                            style="color:var(--danger);border-color:var(--danger);"
                                            onclick="return confirm('Mettre en opposition le chèque #{!! (int) $pchk['check_number'] !!} ? Le débit en attente sera annulé.')">
                                        <i class="bi bi-slash-circle"></i> Opposition
                                    </button>
                                </form>
                            </div>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            @if (!empty($pendingTransactions))
            <!-- Transactions programmées (income / expense programmés) -->
            <h4 style="margin-bottom:0.6rem;font-size:0.95rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">
                <i class="bi bi-calendar-event"></i> Débits / Crédits programmés
                <span class="badge badge-secondary">{!! count($pendingTransactions) !!}</span>
            </h4>
            <div class="table-responsive" style="margin-bottom:1.25rem;">
                <table class="table" id="pending-tx-table">
                    <thead>
                        <tr>
                            <th>Date prévue</th>
                            <th>Type</th>
                            <th>Catégorie</th>
                            <th>Par</th>
                            <th>Commentaire</th>
                            <th class="text-right">Montant</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pendingTransactions as $t)
                            @php $tIsTpe = \App\Repositories\TransactionRepository::isModerationOnly($t); @endphp
                            <tr style="opacity:0.85;font-style:italic;">
                                <td>
                                    <i class="bi bi-clock" style="color:var(--warning,#f59e0b);"></i>
                                    {!! date('d/m/Y H:i', strtotime($t['scheduled_at'])) !!}
                                    <br><small class="text-muted" style="font-style:normal;">Créée le {!! date('d/m/Y', strtotime($t['created_at'])) !!}</small>
                                </td>
                                <td>
                                    @if ($t['type'] === 'income')
                                        <span class="badge badge-success">Entrée</span>
                                    @else
                                        <span class="badge badge-danger">Dépense</span>
                                    @endif
                                </td>
                                <td>{{ $t['category'] }}</td>
                                <td>
                                    <span class="badge badge-secondary">
                                        <i class="bi bi-person"></i> {{ $t['author_name'] }}
                                    </span>
                                </td>
                                <td>{{ $t['comment'] ?? '' }}</td>
                                <td class="text-right font-bold {!! $t['type'] === 'income' ? 'text-success' : 'text-danger' !!}">
                                    {!! $t['type'] === 'income' ? '+' : '-' !!}{!! fmt_amount_smart((float) $t['amount']) !!}
                                </td>
                                <td>
                                    @if ($tIsTpe)
                                    @php $tIsTpeOp = str_starts_with((string) ($t['comment'] ?? ''), '[TPE'); @endphp
                                    @if ($tIsTpeOp)
                                    <span class="badge badge-secondary" style="font-size:0.7rem;" title="Opération TPE — gérée par la modération">
                                        <i class="bi bi-shop"></i> TPE
                                    </span>
                                    @else
                                    <span class="badge badge-secondary" style="font-size:0.7rem;" title="Opération de modération — non modifiable">
                                        <i class="bi bi-shield-lock"></i> Modération
                                    </span>
                                    @endif
                                    @elseif ($isModerator && !in_array((int) $t['id'], $linkedTxIds ?? []))
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/transactions/{!! (int) $t['id'] !!}/delete"
                                          style="display:inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                                onclick="return confirm('Supprimer cette opération programmée ?')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    @elseif ($isModerator)
                                    <span class="badge badge-secondary" style="font-size:0.7rem;opacity:0.7" title="Liée à un virement ou prélèvement — annuler l'opération parente">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            @if (!empty($upcomingDebits))
            <!-- Prélèvements planifiés (compte débité ou émetteur d'un mandat) -->
            <h4 style="margin-bottom:0.6rem;font-size:0.95rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">
                <i class="bi bi-bank"></i> Prélèvements planifiés
                <span class="badge badge-secondary">{!! count($upcomingDebits) !!}</span>
            </h4>
            <div class="table-responsive">
                <table class="table" id="upcoming-debits-table">
                    <thead>
                        <tr>
                            <th>Date prévue</th>
                            <th>N° mandat</th>
                            <th>Sens</th>
                            <th>Contrepartie</th>
                            <th>Motif</th>
                            <th class="text-right">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($upcomingDebits as $d)
                            @php
                                $isDue    = strtotime($d['scheduled_at']) <= time();
                                $isCredit = ($d['direction'] ?? 'debit') === 'credit';
                            
@endphp
                            <tr style="opacity:0.85;font-style:italic;">
                                <td>
                                    @if ($isDue)
                                        <i class="bi bi-hourglass-split" style="color:var(--danger);"></i>
                                        <strong style="color:var(--danger);">{!! date('d/m/Y H:i', strtotime($d['scheduled_at'])) !!}</strong>
                                        <br><small class="text-danger" style="font-style:normal;">En attente d'exécution</small>
                                    @else
                                        <i class="bi bi-clock" style="color:var(--warning,#f59e0b);"></i>
                                        {!! date('d/m/Y H:i', strtotime($d['scheduled_at'])) !!}
                                    @endif
                                </td>
                                <td>
                                    <span class="badge badge-secondary">{{ $d['mandate_number'] }}</span>
                                </td>
                                <td>
                                    @if ($isCredit)
                                        <span class="badge badge-success" title="Ce compte sera crédité"><i class="bi bi-arrow-down-left"></i> Crédit</span>
                                    @else
                                        <span class="badge badge-danger" title="Ce compte sera débité"><i class="bi bi-arrow-up-right"></i> Débit</span>
                                    @endif
                                </td>
                                <td>{{ $d['counterparty_name'] ?? '—' }}</td>
                                <td>{{ $d['motif'] ?? '—' }}</td>
                                <td class="text-right font-bold {!! $isCredit ? 'text-success' : 'text-danger' !!}">
                                    {!! $isCredit ? '+' : '-' !!}{!! fmt_amount_smart((float) $d['amount']) !!}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            @if (!empty($upcomingLoanInstallments))
            <!-- Échéances de crédit à venir -->
            <h4 style="margin-bottom:0.6rem;font-size:0.95rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">
                <i class="bi bi-cash-coin"></i> Mensualités de crédit
                <span class="badge badge-secondary">{!! count($upcomingLoanInstallments) !!}</span>
            </h4>
            <div class="table-responsive" style="margin-bottom:1.25rem;">
                <table class="table" id="upcoming-installments-table">
                    <thead>
                        <tr>
                            <th>Date d'échéance</th>
                            <th>Crédit</th>
                            <th class="text-right">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($upcomingLoanInstallments as $inst)
                        @php
                            $isDue     = strtotime($inst['due_date']) <= time();
                            $loanTypes = \App\Repositories\LoanSimulationRepository::getTypes();
                            $typeInfo  = $loanTypes[$inst['loan_type']] ?? null;
                        
@endphp
                        <tr style="opacity:0.85;font-style:italic;">
                            <td>
                                @if ($isDue)
                                    <i class="bi bi-hourglass-split" style="color:var(--danger);"></i>
                                    <strong style="color:var(--danger);">{!! date('d/m/Y', strtotime($inst['due_date'])) !!}</strong>
                                    <br><small class="text-danger" style="font-style:normal;">En attente de prélèvement</small>
                                @else
                                    <i class="bi bi-clock" style="color:var(--warning,#f59e0b);"></i>
                                    {!! date('d/m/Y', strtotime($inst['due_date'])) !!}
                                @endif
                            </td>
                            <td>
                                @if ($typeInfo)
                                    <i class="bi {!! htmlspecialchars($typeInfo['icon']) !!}"></i>
                                    {!! htmlspecialchars($typeInfo['label']) !!}
                                @else
                                    {!! htmlspecialchars($inst['loan_type']) !!}
                                @endif
                                <br><small class="text-muted" style="font-style:normal;">Crédit #{!! (int)$inst['loan_id'] !!}</small>
                            </td>
                            <td class="text-right font-bold text-danger">
                                -{!! fmt_amount_smart((float)$inst['amount']) !!} €
                                @if ((float)($inst['penalty'] ?? 0) > 0)
                                <div style="font-size:0.72rem;font-weight:400;color:var(--danger);margin-top:2px;white-space:nowrap">
                                    <i class="bi bi-exclamation-triangle-fill" style="font-size:0.65rem"></i>
                                    dont {!! fmt_amount_smart((float)$inst['penalty']) !!} € de pénalité de retard
                                </div>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            @if (!empty($pendingDeferredDebits))
            <!-- Encours — Débits différés -->
            <h4 style="margin-bottom:0.6rem;margin-top:1rem;font-size:0.95rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">
                <i class="bi bi-credit-card"></i> Encours
                <span class="badge badge-secondary">{!! count($pendingDeferredDebits) !!}</span>
                @php
                    $totalEncours = 0;
                    foreach ($pendingDeferredDebits as $dd) $totalEncours += (float) $dd['amount'];
                
@endphp
                <span style="font-size:0.8rem;font-weight:400;color:var(--danger);margin-left:0.4rem;">
                    Total : {!! fmt_amount_smart($totalEncours) !!} {{ $account['currency'] }}
                </span>
            </h4>
            @php
                // Regroupement des débits différés par période (mois/année de la fin de période)
                $deferredGroups = [];
                foreach ($pendingDeferredDebits as $dd) {
                    $key = date('Y-m', strtotime($dd['period_end_date']));
                    $deferredGroups[$key][] = $dd;
                }
                ksort($deferredGroups);
                $frenchMonths = [
                    '01' => 'Janvier', '02' => 'Février', '03' => 'Mars', '04' => 'Avril',
                    '05' => 'Mai',     '06' => 'Juin',    '07' => 'Juillet', '08' => 'Août',
                    '09' => 'Septembre','10' => 'Octobre','11' => 'Novembre','12' => 'Décembre',
                ];
            
@endphp
            @foreach ($deferredGroups as $groupKey => $groupItems)
                @php
                    [$gYear, $gMonth] = explode('-', $groupKey);
                    $groupLabel = $frenchMonths[$gMonth] . ' ' . $gYear;
                    $groupTotal = 0;
                    foreach ($groupItems as $gi) $groupTotal += (float) $gi['amount'];
                
@endphp
                <h5 style="margin:0.75rem 0 0.4rem;font-size:0.85rem;color:var(--text-muted);font-weight:600;display:flex;align-items:center;gap:0.4rem;">
                    <i class="bi bi-calendar3"></i>
                    <span>{{ $groupLabel }}</span>
                    <span class="badge badge-secondary">{!! count($groupItems) !!}</span>
                    <span style="font-weight:400;color:var(--danger);">
                        Total : {!! fmt_amount_smart($groupTotal) !!} {{ $account['currency'] }}
                    </span>
                </h5>
            <div class="table-responsive" style="margin-bottom:1.25rem;">
                <table class="table dd-table" id="deferred-debits-table-{{ $groupKey }}">
                    <thead>
                        <tr>
                            <th>Date opération</th>
                            <th>Fin de période</th>
                            <th>Catégorie</th>
                            <th>Par</th>
                            <th>Commentaire</th>
                            <th class="text-right">Montant</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groupItems as $dd)
                            @php
                                $isDue = $dd['period_end_date'] <= date('Y-m-d');
                                $periodEndTs = strtotime($dd['period_end_date'] ?? '');
                                $ddLocked = $periodEndTs && (time() - $periodEndTs) > 7 * 86400;
                                $ddIsTpe  = str_starts_with((string) ($dd['comment'] ?? ''), '[TPE');
                                // Les opérations TPE ne sont modifiables que par les modérateurs.
                                if ($ddIsTpe && !is_moderator()) { $ddLocked = true; }
                            
@endphp
                            <tr style="opacity:0.85;font-style:italic;">
                                <td>
                                    @if ($ddLocked)
                                        <i class="bi bi-credit-card" style="color:var(--info,#3b82f6);"></i>
                                        {{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}
                                    @else
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                          style="display:flex;align-items:center;gap:0.3rem;">
                                        @csrf
                                        <i class="bi bi-credit-card" style="color:var(--info,#3b82f6);flex-shrink:0;"></i>
                                        <input type="text" name="operation_date"
                                               value="{{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}"
                                               placeholder="jj/mm/aaaa hh:mm"
                                               style="font-size:0.78rem;padding:0.2rem 0.4rem;border:1px solid var(--border-color);border-radius:4px;background:var(--input-bg,#fff);color:var(--text-color);width:125px">
                                        <button type="submit" class="btn btn-outline btn-sm" style="padding:0.15rem 0.35rem;font-size:0.72rem;" title="Modifier la date d'opération">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>
                                    @endif
                                </td>
                                <td>
                                    @if ($ddLocked)
                                        <i class="bi bi-lock" style="color:var(--text-muted);"></i>
                                        {{ date('d/m/Y', strtotime($dd['period_end_date'])) }}
                                        @if ($ddIsTpe)
                                            <br><small class="text-muted" style="font-style:normal;" title="Opération TPE — gérée par la modération">Gérée par la modération</small>
                                        @else
                                            <br><small class="text-muted" style="font-style:normal;" title="Verrouill&eacute; : plus de 7 jours apr&egrave;s la fin de p&eacute;riode">Verrouillé</small>
                                        @endif
                                    @else
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                          style="display:flex;align-items:center;gap:0.3rem;">
                                        @csrf
                                        @if ($isDue)
                                            <i class="bi bi-hourglass-split" style="color:var(--danger);flex-shrink:0;"></i>
                                        @else
                                            <i class="bi bi-clock" style="color:var(--warning,#f59e0b);flex-shrink:0;"></i>
                                        @endif
                                        <input type="text" name="period_end_date"
                                               value="{{ date('d/m/Y', strtotime($dd['period_end_date'])) }}"
                                               placeholder="jj/mm/aaaa"
                                               style="font-size:0.78rem;padding:0.2rem 0.4rem;border:1px solid var(--border-color);border-radius:4px;background:var(--input-bg,#fff);color:var(--text-color);width:95px">
                                        <button type="submit" class="btn btn-outline btn-sm" style="padding:0.15rem 0.35rem;font-size:0.72rem;" title="Modifier la date de fin de période">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                        @if ($isDue)
                                            <br><small class="text-danger" style="font-style:normal;">En attente</small>
                                        @endif
                                    </form>
                                    @endif
                                </td>
                                <td>{{ $dd['category'] }}</td>
                                <td>
                                    <span class="badge badge-secondary">
                                        <i class="bi bi-person"></i> {{ $dd['author_name'] }}
                                    </span>
                                </td>
                                <td>
                                    @if (!empty($dd['card_id']))
                                        <i class="bi bi-credit-card-2-front" style="color:var(--info,#3b82f6);" title="Carte associée"></i>
                                    @endif
                                    {!! e($dd['comment'] ?? '') ?: '<span style="color:var(--text-muted)">—</span>' !!}
                                </td>
                                <td class="text-right font-bold text-danger">
                                    -{!! fmt_amount_smart((float) $dd['amount']) !!}
                                </td>
                                <td>
                                    @if ($ddIsTpe)
                                    <a href="/moderation/pos-payments" class="badge badge-secondary" style="font-size:0.7rem;text-decoration:none;" title="Débit différé issu d'un paiement TPE — annulation réservée à la page de modération des paiements TPE">
                                        <i class="bi bi-shield-lock"></i> TPE
                                    </a>
                                    @elseif (!$ddLocked)
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/cancel"
                                          style="display:inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                                onclick="return confirm('Annuler cette opération à débit différé ?')"
                                                title="Annuler">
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
            @endforeach
            @endif

        @endif
    </div>
</div>
