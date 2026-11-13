<!-- ======================================================= -->
<!-- Section : Opérations à venir                          -->
<!-- ======================================================= -->
@php $hasUpcoming = !empty($pendingTransactions) || !empty($upcomingDebits) || !empty($pendingDeferredDebits) || !empty($upcomingLoanInstallments); @endphp
@php $hasPendingChecks = !empty($pendingChecks); @endphp
@php $totalUpcomingCount = count($pendingTransactions) + count($upcomingDebits) + count($pendingDeferredDebits ?? []) + count($upcomingLoanInstallments ?? []) + count($pendingChecks ?? []); @endphp
<div class="card mt-2" style="border-left: 3px solid var(--warning, #f59e0b);">
    <div class="card-header" style="display:flex;align-items:center;gap:0.6rem;">
        <h3 class="m-0"><i class="bi bi-clock text-warning"></i> Opérations à venir</h3>
        @if ($hasUpcoming || $hasPendingChecks)
            <span class="badge" style="background:var(--warning,#f59e0b);color:#fff;">
                {!! $totalUpcomingCount !!}
            </span>
        @endif
    </div>
    <div class="card-body">
        @if (!$hasUpcoming && !$hasPendingChecks)
            <p class="empty-inline"><i class="bi bi-check2-circle" aria-hidden="true"></i> Aucune opération programmée.</p>
        @else


            @php
                // ── Fil chronologique unique : opérations programmées, prélèvements
                // et mensualités de crédit, regroupés par échéance. ──────────────
                $__cur      = $account['currency'];
                $__now      = time();
                $__today    = strtotime('today');
                $__loanTypes = \App\Repositories\LoanSimulationRepository::getTypes();
                $upItems    = [];

                foreach ($pendingTransactions as $t) {
                    $isTpeLocked = \App\Repositories\TransactionRepository::isModerationOnly($t);
                    $upItems[] = [
                        'kind'    => 'tx',
                        'ts'      => strtotime($t['scheduled_at']),
                        'credit'  => $t['type'] === 'income',
                        'amount'  => (float) $t['amount'],
                        'icon'    => category_icon($t['category']),
                        'title'   => trim((string) ($t['comment'] ?? '')) !== '' ? $t['comment'] : $t['category'],
                        'kindLabel' => $t['type'] === 'income' ? 'Entrée programmée' : 'Dépense programmée',
                        'meta'    => array_filter([
                            $t['category'],
                            !empty($t['author_name']) ? 'par ' . $t['author_name'] : null,
                            'créée le ' . date('d/m/Y', strtotime($t['created_at'])),
                        ]),
                        'tx'      => $t,
                        'lockBadge' => $isTpeLocked
                            ? (str_starts_with((string) ($t['comment'] ?? ''), '[TPE') ? 'tpe' : 'moderation')
                            : null,
                    ];
                }
                foreach ($upcomingDebits as $d) {
                    $isCredit = ($d['direction'] ?? 'debit') === 'credit';
                    $upItems[] = [
                        'kind'    => 'dd',
                        'ts'      => strtotime($d['scheduled_at']),
                        'credit'  => $isCredit,
                        'amount'  => (float) $d['amount'],
                        'icon'    => 'bi-bank',
                        'title'   => trim((string) ($d['motif'] ?? '')) !== ''
                            ? $d['motif']
                            : ($isCredit ? 'Prélèvement reçu' : 'Prélèvement') . (!empty($d['counterparty_name']) ? ' — ' . $d['counterparty_name'] : ''),
                        'kindLabel' => $isCredit ? 'Prélèvement à recevoir' : 'Prélèvement',
                        'meta'    => array_filter([
                            !empty($d['counterparty_name']) ? ($isCredit ? 'de ' : 'par ') . $d['counterparty_name'] : null,
                            'mandat ' . $d['mandate_number'],
                        ]),
                    ];
                }
                foreach ($upcomingLoanInstallments as $inst) {
                    $typeInfo = $__loanTypes[$inst['loan_type']] ?? null;
                    $upItems[] = [
                        'kind'    => 'loan',
                        'ts'      => strtotime($inst['due_date']),
                        'credit'  => false,
                        'amount'  => (float) $inst['amount'],
                        'icon'    => $typeInfo['icon'] ?? 'bi-cash-coin',
                        'title'   => ($typeInfo['label'] ?? 'Crédit') . ' #' . (int) $inst['loan_id'],
                        'kindLabel' => 'Mensualité de crédit',
                        'meta'    => [],
                        'penalty' => (float) ($inst['penalty'] ?? 0),
                        'dateOnly' => true,
                    ];
                }
                usort($upItems, fn ($x, $y) => $x['ts'] <=> $y['ts']);

                // Regroupement : en retard, aujourd'hui, demain, 7 jours, puis par mois.
                $__months = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
                $upGroups = [];
                foreach ($upItems as $it) {
                    $day = strtotime(date('Y-m-d', $it['ts']));
                    // Échéance au jour près (mensualités) ou à l'heure près (le reste).
                    $it['overdue'] = !empty($it['dateOnly']) ? $day < $__today : $it['ts'] < $__now;
                    if ($it['overdue'])                        { $key = 'En retard'; }
                    elseif ($day === $__today)                 { $key = 'Aujourd\'hui'; }
                    elseif ($day === $__today + 86400)         { $key = 'Demain'; }
                    elseif ($day < $__today + 7 * 86400)       { $key = 'Dans les 7 prochains jours'; }
                    else { $key = $__months[(int) date('n', $it['ts'])] . ' ' . date('Y', $it['ts']); }
                    $upGroups[$key][] = $it;
                }

                // Totaux (opérations listées + chèques et débits différés en attente).
                $upDebits  = array_sum(array_map(fn ($i) => $i['credit'] ? 0 : $i['amount'], $upItems))
                           + array_sum(array_map(fn ($c) => (float) $c['amount'], $pendingChecks ?? []))
                           + array_sum(array_map(fn ($d) => (float) $d['amount'], $pendingDeferredDebits ?? []));
                $upCredits = array_sum(array_map(fn ($i) => $i['credit'] ? $i['amount'] : 0, $upItems));
            @endphp

            <!-- Synthèse -->
            <div class="up-summary" role="group" aria-label="Synthèse des opérations à venir">
                <div class="up-summary__item">
                    <span class="up-summary__label"><i class="bi bi-arrow-up-right" aria-hidden="true"></i> Débits à venir</span>
                    <strong class="text-danger">−{!! fmt_amount_smart($upDebits) !!} {{ $__cur }}</strong>
                </div>
                <div class="up-summary__item">
                    <span class="up-summary__label"><i class="bi bi-arrow-down-left" aria-hidden="true"></i> Crédits à venir</span>
                    <strong class="text-success">+{!! fmt_amount_smart($upCredits) !!} {{ $__cur }}</strong>
                </div>
                @isset($futureBalance)
                <div class="up-summary__item">
                    <span class="up-summary__label"><i class="bi bi-clock" aria-hidden="true"></i> Solde à venir</span>
                    <strong class="{{ $futureBalance < 0 ? 'text-danger' : '' }}">{!! fmt_amount_smart($futureBalance) !!} {{ $__cur }}</strong>
                </div>
                @endisset
            </div>

            @if (!empty($upItems))
            <div class="tx-list up-list">
                @foreach ($upGroups as $groupLabel => $items)
                    @php $groupNet = array_sum(array_map(fn ($i) => ($i['credit'] ? 1 : -1) * $i['amount'], $items)); @endphp
                    <section class="tx-day {{ $items[0]['overdue'] ? 'up-day--overdue' : '' }}" aria-label="{{ $groupLabel }}">
                        <header class="tx-day__head">
                            <h4>@if ($items[0]['overdue'])<i class="bi bi-hourglass-split" aria-hidden="true"></i> @endif{{ $groupLabel }}</h4>
                            <span class="{{ $groupNet >= 0 ? 'text-success' : 'text-danger' }}">{{ $groupNet >= 0 ? '+' : '−' }}{!! fmt_amount_smart(abs($groupNet)) !!} {{ $__cur }}</span>
                        </header>
                        <ul class="tx-rows">
                        @foreach ($items as $it)
                            <li class="tx-row {{ $it['credit'] ? 'is-income' : 'is-expense' }} {{ $it['overdue'] ? 'is-overdue' : '' }}">
                                <span class="tx-row__icon" aria-hidden="true"><i class="bi {{ $it['icon'] }}"></i></span>
                                <div class="tx-row__main">
                                    <div class="tx-row__title">{{ $it['title'] }}</div>
                                    <div class="tx-row__meta">
                                        <span class="badge up-kind up-kind--{{ $it['kind'] }}">{{ $it['kindLabel'] }}</span>
                                        <span class="up-date {{ $it['overdue'] ? 'text-danger' : '' }}">
                                            <i class="bi bi-calendar-event" aria-hidden="true"></i>
                                            {{ date(!empty($it['dateOnly']) ? 'd/m/Y' : 'd/m/Y à H\hi', $it['ts']) }}
                                        </span>
                                        @foreach ($it['meta'] as $m)<span>{{ $m }}</span>@endforeach
                                        @if ($it['overdue'])
                                            <span class="badge badge-danger" title="La date est passée : l'opération sera traitée au prochain passage du traitement automatique.">En attente de traitement</span>
                                        @endif
                                        @if (($it['lockBadge'] ?? null) === 'tpe')
                                            <span class="badge badge-neutral" title="Opération TPE — gérée par la modération"><i class="bi bi-shop" aria-hidden="true"></i> TPE</span>
                                        @elseif (($it['lockBadge'] ?? null) === 'moderation')
                                            <span class="badge badge-neutral" title="Opération de modération — non modifiable"><i class="bi bi-shield-lock" aria-hidden="true"></i> Modération</span>
                                        @endif
                                    </div>
                                    @if (!empty($it['penalty']))
                                        <div class="up-penalty"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> dont {!! fmt_amount_smart($it['penalty']) !!} {{ $__cur }} de pénalité de retard</div>
                                    @endif
                                </div>
                                <div class="tx-row__amount">{{ $it['credit'] ? '+' : '−' }}{!! fmt_amount_smart($it['amount']) !!}</div>
                                @if ($it['kind'] === 'tx' && $isModerator && empty($it['lockBadge']) && !in_array((int) $it['tx']['id'], $linkedTxIds ?? []))
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/transactions/{!! (int) $it['tx']['id'] !!}/delete">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Supprimer l'opération programmée"
                                                aria-label="Supprimer l'opération programmée"
                                                onclick="return confirm('Supprimer cette opération programmée ?')">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @elseif ($it['kind'] === 'tx' && $isModerator && empty($it['lockBadge']))
                                    <span class="text-muted" title="Liée à un virement ou prélèvement — annuler l'opération parente"><i class="bi bi-lock" aria-hidden="true"></i></span>
                                @else
                                    <span class="tx-menu-spacer" aria-hidden="true"></span>
                                @endif
                            </li>
                        @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            @endif

            @if ($hasPendingChecks)
            <!-- Chèques émis en attente d'encaissement -->
            @php $canManageChecks = $isOwner || $isGuardian || $isModerator; @endphp
            <div class="tx-list up-list" style="margin-top:0.75rem;">
                <section class="tx-day" aria-label="Chèques à encaisser">
                    <header class="tx-day__head">
                        <h4><i class="bi bi-journal-check" aria-hidden="true"></i> Chèques à encaisser · <a href="/checkbooks" class="text-muted" style="text-transform:none;letter-spacing:0;font-weight:500;">gérer les chéquiers</a></h4>
                        <span class="text-danger">−{!! fmt_amount_smart(array_sum(array_map(fn ($c) => (float) $c['amount'], $pendingChecks))) !!} {{ $account['currency'] }}</span>
                    </header>
                    <ul class="tx-rows">
                    @foreach ($pendingChecks as $pchk)
                        @php $chkAmount = number_format((float) $pchk['amount'], 2, ',', ' ') . ' ' . $account['currency']; @endphp
                        <li class="tx-row is-expense up-check">
                            <span class="tx-row__icon" aria-hidden="true"><i class="bi bi-journal-check"></i></span>
                            <div class="tx-row__main">
                                <div class="tx-row__title">Chèque n°{!! (int) $pchk['check_number'] !!}{{ $pchk['payee'] ? ' — ' . $pchk['payee'] : '' }}</div>
                                <div class="tx-row__meta">
                                    <span class="badge up-kind up-kind--check">Chèque</span>
                                    <span class="up-date"><i class="bi bi-calendar-event" aria-hidden="true"></i> émis le {!! date('d/m/Y', strtotime($pchk['created_at'])) !!}</span>
                                    <span>{{ $pchk['checkbook_label'] ?? '' }}</span>
                                    <span>débité à l'encaissement</span>
                                </div>
                                @if ($canManageChecks)
                                <div class="up-actions">
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/checks/{!! (int) $pchk['id'] !!}/confirm">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--success,#22c55e);border-color:var(--success,#22c55e);"
                                                onclick="return confirm('Confirmer l\'encaissement du chèque n°{!! (int) $pchk['check_number'] !!} ({{ $chkAmount }}) ? Le débit sera effectué immédiatement.')">
                                            <i class="bi bi-check2-circle" aria-hidden="true"></i> Encaissé
                                        </button>
                                    </form>
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/checks/{!! (int) $pchk['id'] !!}/oppose">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);border-color:var(--danger);"
                                                onclick="return confirm('Mettre en opposition le chèque n°{!! (int) $pchk['check_number'] !!} ? Le débit en attente sera annulé.')">
                                            <i class="bi bi-slash-circle" aria-hidden="true"></i> Opposition
                                        </button>
                                    </form>
                                </div>
                                @endif
                            </div>
                            <div class="tx-row__amount">−{!! fmt_amount_smart((float) $pchk['amount']) !!}</div>
                            <span class="tx-menu-spacer" aria-hidden="true"></span>
                        </li>
                    @endforeach
                    </ul>
                </section>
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
            <div class="table-responsive mb-125">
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
                            <tr class="text-note">
                                <td>
                                    @if ($ddLocked)
                                        <i class="bi bi-credit-card text-info"></i>
                                        {{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}
                                    @else
                                    <form class="inline-flex-row" method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                         >
                                        @csrf
                                        <i class="bi bi-credit-card" style="color:var(--info,#3b82f6);flex-shrink:0;"></i>
                                        <input type="text" name="operation_date"
                                               value="{{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}"
                                               placeholder="jj/mm/aaaa hh:mm"
                                               style="font-size:0.78rem;padding:0.2rem 0.4rem;border:1px solid var(--border-color);border-radius:4px;background:var(--input-bg,#fff);color:var(--text-color);width:125px">
                                        <button type="submit" class="btn btn-outline btn-sm btn-xs" title="Modifier la date d'opération">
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
                                            <br><small class="text-muted fs-normal" title="Opération TPE — gérée par la modération">Gérée par la modération</small>
                                        @else
                                            <br><small class="text-muted fs-normal" title="Verrouill&eacute; : plus de 7 jours apr&egrave;s la fin de p&eacute;riode">Verrouillé</small>
                                        @endif
                                    @else
                                    <form class="inline-flex-row" method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                         >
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
                                        <button type="submit" class="btn btn-outline btn-sm btn-xs" title="Modifier la date de fin de période">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                        @if ($isDue)
                                            <br><small class="text-danger fs-normal">En attente</small>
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
                                        <i class="bi bi-credit-card-2-front text-info" title="Carte associée"></i>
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
                                    <form class="d-inline" method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/cancel"
                                         >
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
