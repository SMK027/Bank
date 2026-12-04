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
                        'url'     => $inst['loan_url'] ?? null,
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
                           + array_sum(array_map(fn ($d) => \App\Repositories\DeferredDebitRepository::isCredit($d) ? 0 : (float) $d['amount'], $pendingDeferredDebits ?? []));
                $upCredits = array_sum(array_map(fn ($i) => $i['credit'] ? $i['amount'] : 0, $upItems))
                           + array_sum(array_map(fn ($d) => \App\Repositories\DeferredDebitRepository::isCredit($d) ? (float) $d['amount'] : 0, $pendingDeferredDebits ?? []));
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
                                    <div class="tx-row__title">
                                        @if (!empty($it['url']))
                                            <a href="{{ $it['url'] }}" title="Voir le détail du crédit">{{ $it['title'] }} <i class="bi bi-box-arrow-up-right" aria-hidden="true" style="font-size:0.75em"></i></a>
                                        @else
                                            {{ $it['title'] }}
                                        @endif
                                    </div>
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
            <!-- Encours : opérations carte à débit différé -->
            @php
                // Montant net signé : négatif = à débiter, positif = avoirs supérieurs aux débits
                $ddNet = static fn (array $items): float => array_sum(array_map(fn ($d) => \App\Repositories\DeferredDebitRepository::signedAmount($d), $items));
                $ddFmtNet = static fn (float $net): string => ($net > 0 ? '+' : '−') . fmt_amount_smart(abs($net));
                $totalEncours = $ddNet($pendingDeferredDebits);
                $deferredGroups = [];
                foreach ($pendingDeferredDebits as $dd) {
                    $deferredGroups[$dd['period_end_date']][] = $dd;
                }
                ksort($deferredGroups);
            @endphp
            <div class="up-encours">
                <div class="up-encours__head">
                    <div>
                        <h4><i class="bi bi-credit-card" aria-hidden="true"></i> Encours carte</h4>
                        <p>Paiements par carte, frais et avoirs à débit différé : ils seront imputés en une seule fois à la date indiquée, les plus récents en premier.</p>
                    </div>
                    <div class="up-encours__total">
                        <span>{{ count($pendingDeferredDebits) }} opération{{ count($pendingDeferredDebits) > 1 ? 's' : '' }}</span>
                        <strong class="{{ $totalEncours > 0 ? 'text-success' : 'text-danger' }}">{!! $ddFmtNet($totalEncours) !!} {{ $account['currency'] }}</strong>
                    </div>
                </div>

                <div class="tx-list up-list">
                @foreach ($deferredGroups as $periodEnd => $groupItems)
                    @php
                        $periodTs    = strtotime($periodEnd);
                        $periodDue   = $periodEnd <= date('Y-m-d');
                        $groupTotal  = $ddNet($groupItems);
                    @endphp
                    <section class="tx-day {{ $periodDue ? 'up-day--overdue' : '' }}">
                        <header class="tx-day__head">
                            <h4>
                                @if ($periodDue)
                                    <i class="bi bi-hourglass-split" aria-hidden="true"></i> Échu le {{ date('d/m/Y', $periodTs) }} — débit en cours
                                @else
                                    Débit le {{ date('d/m/Y', $periodTs) }}
                                @endif
                            </h4>
                            <span class="{{ $groupTotal > 0 ? 'text-success' : 'text-danger' }}">{!! $ddFmtNet($groupTotal) !!} {{ $account['currency'] }}</span>
                        </header>
                        <ul class="tx-rows">
                        @foreach ($groupItems as $dd)
                            @php
                                $ddId        = (int) $dd['id'];
                                $periodEndTs = strtotime($dd['period_end_date'] ?? '');
                                $ddIsTpe     = str_starts_with((string) ($dd['comment'] ?? ''), '[TPE');
                                $ddKind      = $dd['kind'] ?? \App\Repositories\DeferredDebitRepository::KIND_PURCHASE;
                                $ddIsFee     = $ddKind === \App\Repositories\DeferredDebitRepository::KIND_FEE;
                                $ddIsRefund  = $ddKind === \App\Repositories\DeferredDebitRepository::KIND_REFUND;
                                $ddLocked    = ($periodEndTs && (time() - $periodEndTs) > 7 * 86400) || (($ddIsTpe || $ddIsFee) && !is_moderator());
                                $ddTitle     = trim((string) ($dd['comment'] ?? '')) !== '' ? $dd['comment'] : $dd['category'];
                                $ddBase      = '/accounts/' . (int) $account['id'] . '/deferred-debits/' . $ddId;
                            @endphp
                            <li class="tx-row {{ $ddIsRefund ? 'is-income' : 'is-expense' }}">
                                <span class="tx-row__icon" aria-hidden="true"><i class="bi {{ category_icon($dd['category']) }}"></i></span>
                                <div class="tx-row__main">
                                    <div class="tx-row__title">{{ $ddTitle }}</div>
                                    <div class="tx-row__meta">
                                        @if ($ddIsFee)
                                            <span class="badge up-kind up-kind--deferred-fee">Frais bancaires</span>
                                            <span class="up-date"><i class="bi bi-bank" aria-hidden="true"></i> facturés le {{ date('d/m/Y à H\hi', strtotime($dd['operation_date'])) }}</span>
                                        @elseif ($ddIsRefund)
                                            <span class="badge up-kind up-kind--deferred-refund">Avoir</span>
                                            <span class="up-date"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> remboursé le {{ date('d/m/Y à H\hi', strtotime($dd['operation_date'])) }}</span>
                                        @else
                                            <span class="badge up-kind up-kind--deferred">Débit différé</span>
                                            <span class="up-date"><i class="bi bi-bag" aria-hidden="true"></i> payé le {{ date('d/m/Y à H\hi', strtotime($dd['operation_date'])) }}</span>
                                        @endif
                                        <span>{{ $dd['category'] }}</span>
                                        @if (!empty($dd['card_last4']))
                                            <span><i class="bi bi-credit-card-2-front" aria-hidden="true"></i> •••• {{ $dd['card_last4'] }}</span>
                                        @endif
                                        <span>par {{ $dd['author_name'] }}</span>
                                        @if ($ddIsTpe)
                                            <a href="/moderation/pos-payments" class="badge badge-neutral" style="text-decoration:none;" title="Débit différé issu d'un paiement TPE — annulation réservée à la modération des paiements TPE">
                                                <i class="bi bi-shield-lock" aria-hidden="true"></i> TPE
                                            </a>
                                        @elseif ($ddIsFee && !is_moderator())
                                            <span class="badge badge-neutral" title="Frais facturés par la modération"><i class="bi bi-shield-lock" aria-hidden="true"></i> Modération</span>
                                        @elseif ($ddLocked)
                                            <span class="badge badge-neutral" title="Plus modifiable : la période est close depuis plus de 7 jours"><i class="bi bi-lock" aria-hidden="true"></i> Verrouillé</span>
                                        @endif
                                    </div>

                                    @unless ($ddLocked)
                                    <form method="POST" action="{{ $ddBase }}/edit" class="tx-date-form up-dd-form" id="dd-edit-{{ $ddId }}" hidden>
                                        @csrf
                                        <label>Date du paiement
                                            <input type="text" name="operation_date" class="form-control form-control-sm" placeholder="jj/mm/aaaa hh:mm"
                                                   value="{{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}">
                                        </label>
                                        <label>Date de débit (fin de période)
                                            <input type="text" name="period_end_date" class="form-control form-control-sm" placeholder="jj/mm/aaaa"
                                                   value="{{ date('d/m/Y', strtotime($dd['period_end_date'])) }}">
                                        </label>
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
                                        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('dd-edit-{{ $ddId }}').hidden = true">Annuler</button>
                                    </form>
                                    @endunless
                                </div>
                                <div class="tx-row__amount">{{ $ddIsRefund ? '+' : '−' }}{!! fmt_amount_smart((float) $dd['amount']) !!}</div>
                                @if ($ddLocked)
                                    <span class="tx-menu-spacer" aria-hidden="true"></span>
                                @else
                                    <details class="tx-menu">
                                        <summary aria-label="Actions sur l'opération"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></summary>
                                        <div class="tx-menu__panel" role="menu">
                                            <button type="button" class="tx-menu__item" role="menuitem"
                                                    onclick="document.getElementById('dd-edit-{{ $ddId }}').hidden = false; this.closest('details').open = false;">
                                                <i class="bi bi-calendar-event" aria-hidden="true"></i> Modifier les dates
                                            </button>
                                            <form method="POST" action="{{ $ddBase }}/cancel">
                                                @csrf
                                                <button type="submit" class="tx-menu__item tx-menu__item--danger" role="menuitem"
                                                        onclick="return confirm('Annuler cette opération à débit différé ?')">
                                                    <i class="bi bi-x-circle" aria-hidden="true"></i> Annuler l'opération
                                                </button>
                                            </form>
                                        </div>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                        </ul>
                    </section>
                @endforeach
                </div>
            </div>
            @endif

        @endif
    </div>
</div>
