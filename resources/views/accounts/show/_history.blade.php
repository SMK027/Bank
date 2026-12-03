<!-- ======================================================= -->
<!-- Section : Opérations effectuées                         -->
<!-- ======================================================= -->
<div class="card mt-2" id="history">
    <div class="card-header">
        <h3><i class="bi bi-clock-history"></i> Opérations effectuées</h3>
    </div>
    <div class="card-body">
        @if (!empty($executedDeferredDebits))
        <!-- Débits différés exécutés (modifiables) -->
        <h4 class="subsection-title">
            <i class="bi bi-credit-card-2-back"></i> Débits différés exécutés
            <span class="badge badge-secondary">{!! count($executedDeferredDebits) !!}</span>
        </h4>
        <div class="table-responsive mb-125">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date opération</th>
                        <th>Fin de période</th>
                        <th>Catégorie</th>
                        <th>Par</th>
                        <th>Commentaire</th>
                        <th class="text-right">Montant</th>
                        <th>Exécuté le</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($executedDeferredDebits as $dd)
                        @php
                            $periodEndTs = strtotime($dd['period_end_date'] ?? '');
                            $ddLocked = $periodEndTs && (time() - $periodEndTs) > 7 * 86400;
                            $ddIsTpe  = str_starts_with((string) ($dd['comment'] ?? ''), '[TPE');
                            // Les opérations TPE ne sont modifiables que par les modérateurs.
                            if ($ddIsTpe && !is_moderator()) { $ddLocked = true; }
                        
@endphp
                        <tr>
                            <td>
                                @if ($ddLocked)
                                    <i class="bi bi-credit-card-2-back text-success"></i>
                                    {{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}
                                @else
                                <form class="inline-flex-row" method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                     >
                                    @csrf
                                    <i class="bi bi-credit-card-2-back" style="color:var(--success,#22c55e);flex-shrink:0;"></i>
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
                                        <br><small class="text-muted" title="Opération TPE — gérée par la modération">Gérée par la modération</small>
                                    @else
                                        <br><small class="text-muted" title="Verrouill&eacute; : plus de 7 jours apr&egrave;s la fin de p&eacute;riode">Verrouillé</small>
                                    @endif
                                @else
                                <form class="inline-flex-row" method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                     >
                                    @csrf
                                    <i class="bi bi-check-circle" style="color:var(--success,#22c55e);flex-shrink:0;"></i>
                                    <input type="text" name="period_end_date"
                                           value="{{ date('d/m/Y', strtotime($dd['period_end_date'])) }}"
                                           placeholder="jj/mm/aaaa"
                                           style="font-size:0.78rem;padding:0.2rem 0.4rem;border:1px solid var(--border-color);border-radius:4px;background:var(--input-bg,#fff);color:var(--text-color);width:95px">
                                    <button type="submit" class="btn btn-outline btn-sm btn-xs" title="Modifier la date de fin de période">
                                        <i class="bi bi-check-lg"></i>
                                    </button>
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
                            @php $ddIsRefund = \App\Repositories\DeferredDebitRepository::isCredit($dd); @endphp
                            <td class="text-right font-bold {{ $ddIsRefund ? 'text-success' : 'text-danger' }}">
                                {{ $ddIsRefund ? '+' : '-' }}{!! fmt_amount_smart((float) $dd['amount']) !!}
                            </td>
                            <td style="font-size:0.8rem;color:var(--text-muted);">
                                {!! $dd['executed_at'] ? date('d/m/Y H:i', strtotime($dd['executed_at'])) : '—' !!}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @php
            $txFilters   = $txFilters ?? [];
            $txFiltered  = !empty($txFilters);
            $txAccUrl    = '/accounts/' . (int) $account['id'];
            $txQuery     = fn (array $extra = []) => http_build_query(array_merge($txFilters, ['per_page' => $txPerPage], $extra));
            $txCatList   = array_unique(array_merge(array_keys($expenseCategories ?? []), array_keys($incomeCategories ?? []), $categories ?? []));
            sort($txCatList);
            // Répartitions déjà faites sur cette page (une seule requête)
            $__splitTxIds = array_flip((new \App\Repositories\ExpenseSplitRepository())->getSplitTransactionIds(array_column($executedTransactions, 'id')));
            // Regroupement par jour (ordre décroissant conservé)
            $txByDay = [];
            foreach ($executedTransactions as $t) {
                $txByDay[substr($t['created_at'], 0, 10)][] = $t;
            }
        @endphp

        @if (empty($executedTransactions) && empty($executedDeferredDebits) && !$txFiltered)
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-receipt" aria-hidden="true"></i></div>
                <p>Aucune opération effectuée pour le moment.</p>
            </div>
        @else
            <!-- Filtres (traités côté serveur, sur tout l'historique) -->
            <form method="GET" action="{{ $txAccUrl }}#history" class="tx-filters" role="search" aria-label="Filtrer l'historique">
                <input type="hidden" name="per_page" value="{{ $txPerPage }}">
                <div class="tx-filters__search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <label for="tx-q" class="sr-only">Rechercher</label>
                    <input type="search" id="tx-q" name="q" value="{{ $txFilters['q'] ?? '' }}" placeholder="Rechercher un libellé ou une catégorie" class="form-control">
                </div>
                <details class="tx-filters__more" @if (array_diff_key($txFilters, ['q' => 1])) open @endif>
                    <summary><i class="bi bi-sliders" aria-hidden="true"></i> Filtres
                        @if ($n = count(array_diff_key($txFilters, ['q' => 1])))<span class="tx-filters__count">{{ $n }}</span>@endif
                    </summary>
                    <div class="tx-filters__grid">
                        <div class="form-group">
                            <label for="tx-type" class="form-label">Type</label>
                            <select id="tx-type" name="type" class="form-control">
                                <option value="">Tous</option>
                                <option value="income" @selected(($txFilters['type'] ?? '') === 'income')>Entrées</option>
                                <option value="expense" @selected(($txFilters['type'] ?? '') === 'expense')>Dépenses</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tx-cat" class="form-label">Catégorie</label>
                            <select id="tx-cat" name="category" class="form-control">
                                <option value="">Toutes</option>
                                @foreach ($txCatList as $cat)
                                    <option value="{{ $cat }}" @selected(($txFilters['category'] ?? '') === $cat)>{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tx-from" class="form-label">Du</label>
                            <input type="date" id="tx-from" name="from" value="{{ $txFilters['from'] ?? '' }}" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="tx-to" class="form-label">Au</label>
                            <input type="date" id="tx-to" name="to" value="{{ $txFilters['to'] ?? '' }}" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="tx-min" class="form-label">Montant min.</label>
                            <input type="number" id="tx-min" name="min" min="0" step="0.01" value="{{ $txFilters['min'] ?? '' }}" class="form-control" inputmode="decimal">
                        </div>
                        <div class="form-group">
                            <label for="tx-max" class="form-label">Montant max.</label>
                            <input type="number" id="tx-max" name="max" min="0" step="0.01" value="{{ $txFilters['max'] ?? '' }}" class="form-control" inputmode="decimal">
                        </div>
                    </div>
                </details>
                <div class="tx-filters__actions">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel" aria-hidden="true"></i> Appliquer</button>
                    @if ($txFiltered)
                        <a href="{{ $txAccUrl }}?per_page={{ $txPerPage }}#history" class="btn btn-outline btn-sm"><i class="bi bi-x-lg" aria-hidden="true"></i> Effacer</a>
                    @endif
                    <a href="{{ $txAccUrl }}/export.csv?{{ http_build_query($txFilters) }}" class="btn btn-outline btn-sm" title="Exporter les opérations filtrées au format CSV">
                        <i class="bi bi-filetype-csv" aria-hidden="true"></i> Export CSV
                    </a>
                </div>
            </form>

            <p class="tx-summary" aria-live="polite">
                @if ($txTotalCount > 0)
                    {{ number_format($txTotalCount, 0, ',', ' ') }} opération{{ $txTotalCount > 1 ? 's' : '' }}{{ $txFiltered ? ' correspondant aux filtres' : '' }}
                @elseif ($txFiltered)
                    Aucune opération ne correspond aux filtres.
                @endif
            </p>

            @if (!empty($executedTransactions))
            <div class="tx-list" id="tx-list">
                @foreach ($txByDay as $day => $dayTx)
                    @php
                        $dayNet = array_sum(array_map(fn ($t) => ($t['type'] === 'income' ? 1 : -1) * (float) $t['amount'], $dayTx));
                    @endphp
                    <section class="tx-day" aria-label="{{ day_label($day) }}">
                        <header class="tx-day__head">
                            <h4>{{ day_label($day) }}</h4>
                            <span class="{{ $dayNet >= 0 ? 'text-success' : 'text-danger' }}">{{ $dayNet >= 0 ? '+' : '−' }}{!! fmt_amount_smart(abs($dayNet)) !!} {{ $account['currency'] }}</span>
                        </header>
                        <ul class="tx-rows">
                        @foreach ($dayTx as $t)
                            @php
                                $tid                  = (int) $t['id'];
                                $txIsLinked           = in_array($tid, $linkedTxIds ?? []);
                                $txIsLinkedToDeferred = in_array($tid, $deferredTxIds ?? []);
                                $txIsTpe              = \App\Repositories\TransactionRepository::isModerationOnly($t);
                                $txIsTpeOp            = $txIsTpe && str_starts_with((string) ($t['comment'] ?? ''), '[TPE');
                                $txIsAlreadySplit     = isset($__splitTxIds[$tid]);
                                $txAge                = time() - strtotime($t['created_at']);
                                $isEventAccount       = (($account['type'] ?? '') === 'event');
                                $txEditable  = !$isEventAccount && !$txIsLinked && !$txIsTpe && ($isModerator || $txAge <= 7 * 86400);
                                $txDeletable = !$isEventAccount && $txEditable && ($isModerator || !$txIsLinkedToDeferred);
                                $txHasScheduled = !empty($t['scheduled_at']);
                                $txIncome    = $t['type'] === 'income';
                                $txCanSplit  = !$isEventAccount && !$txIncome && !$txIsTpe && empty($t['pending']);
                                $txCanBudget = !$isEventAccount && !$txIncome && !$txIsTpe;
                                $txHasMenu   = $txEditable || $txDeletable || $txCanSplit || $txCanBudget;
                                $txTitle     = trim((string) ($t['comment'] ?? '')) !== '' ? $t['comment'] : $t['category'];
                            @endphp
                            <li class="tx-row {{ $txIncome ? 'is-income' : 'is-expense' }} {{ !empty($t['excluded_from_budget']) ? 'is-excluded' : '' }}">
                                <span class="tx-row__icon" aria-hidden="true"><i class="bi {{ category_icon($t['category']) }}"></i></span>
                                <div class="tx-row__main">
                                    <div class="tx-row__title">{{ $txTitle }}</div>
                                    <div class="tx-row__meta">
                                        <span>{{ $t['category'] }}</span>
                                        <span>{{ date('H:i', strtotime($t['created_at'])) }}</span>
                                        <span title="Auteur"><i class="bi bi-person" aria-hidden="true"></i> {{ $t['author_name'] }}</span>
                                        @if ($txIsTpe)
                                            <span class="badge badge-neutral">{!! $txIsTpeOp ? '<i class="bi bi-shop" aria-hidden="true"></i> TPE' : '<i class="bi bi-shield-lock" aria-hidden="true"></i> Modération' !!}</span>
                                        @elseif ($txIsLinked)
                                            <span class="badge badge-neutral" title="Liée à un virement ou prélèvement — annuler l'opération parente"><i class="bi bi-link-45deg" aria-hidden="true"></i> Liée</span>
                                        @endif
                                        @if ($txIsAlreadySplit)<span class="badge badge-info"><i class="bi bi-people-fill" aria-hidden="true"></i> Répartie</span>@endif
                                        @if (!empty($t['excluded_from_budget']))<span class="badge badge-neutral">Hors budget</span>@endif
                                    </div>

                                    @if ($txEditable)
                                        <form method="POST" action="{{ $txAccUrl }}/transactions/{{ $tid }}/edit" class="tx-date-form tx-date-form-{{ $tid }}" hidden>
                                            @csrf
                                            <label>Enregistrement
                                                <input type="text" name="created_at" class="form-control form-control-sm" placeholder="jj/mm/aaaa hh:mm"
                                                       value="{{ date('d/m/Y H:i', strtotime($t['created_at'])) }}">
                                            </label>
                                            @if ($txHasScheduled)
                                                <label>Exécution
                                                    <input type="text" name="scheduled_at" class="form-control form-control-sm" placeholder="jj/mm/aaaa hh:mm"
                                                           value="{{ date('d/m/Y H:i', strtotime($t['scheduled_at'])) }}">
                                                </label>
                                            @endif
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
                                            <button type="button" class="btn btn-outline btn-sm tx-date-cancel" data-tx-id="{{ $tid }}">Annuler</button>
                                        </form>
                                    @endif
                                </div>
                                <div class="tx-row__amount">{{ $txIncome ? '+' : '−' }}{!! fmt_amount_smart((float) $t['amount']) !!}</div>

                                @if ($txHasMenu)
                                <details class="tx-menu">
                                    <summary aria-label="Actions sur l'opération"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></summary>
                                    <div class="tx-menu__panel" role="menu">
                                        @if ($txEditable)
                                            <button type="button" class="tx-menu__item tx-date-edit" data-tx-id="{{ $tid }}" role="menuitem">
                                                <i class="bi bi-calendar-event" aria-hidden="true"></i> Modifier les dates
                                            </button>
                                        @endif
                                        @if ($txCanSplit)
                                            <button type="button" class="tx-menu__item" role="menuitem" @disabled($txIsAlreadySplit)
                                                    @unless ($txIsAlreadySplit) onclick="openSplitModal({{ $tid }}, '{{ addslashes($t['comment'] ?? '') }}', {{ (float) $t['amount'] }}, '{{ $account['currency'] }}')" @endunless>
                                                <i class="bi bi-people" aria-hidden="true"></i> {{ $txIsAlreadySplit ? 'Déjà répartie' : 'Répartir entre amis' }}
                                            </button>
                                        @endif
                                        @if ($txCanBudget)
                                            <form method="POST" action="{{ $txAccUrl }}/transactions/{{ $tid }}/toggle-budget-exclusion">
                                                @csrf
                                                <button type="submit" class="tx-menu__item" role="menuitem">
                                                    <i class="bi bi-pie-chart" aria-hidden="true"></i> {{ !empty($t['excluded_from_budget']) ? 'Réintégrer au budget' : 'Exclure du budget' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ($txDeletable && $txIsLinkedToDeferred)
                                            <button type="button" class="tx-menu__item tx-menu__item--danger" role="menuitem"
                                                    data-dialog-open="dlg-del-statement-{{ $tid }}" aria-haspopup="dialog">
                                                <i class="bi bi-trash" aria-hidden="true"></i> Supprimer le relevé…
                                            </button>
                                        @elseif ($txDeletable)
                                            <form method="POST" action="{{ $txAccUrl }}/transactions/{{ $tid }}/delete">
                                                @csrf
                                                <button type="submit" class="tx-menu__item tx-menu__item--danger" role="menuitem"
                                                        onclick="return confirm('Supprimer cette opération ?')"
                                                        title="{{ $isModerator ? 'Supprimer' : 'Supprimer (disponible 7 jours après création)' }}">
                                                    <i class="bi bi-trash" aria-hidden="true"></i> Supprimer
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                                @if ($txDeletable && $txIsLinkedToDeferred)
                                <dialog class="sheet" id="dlg-del-statement-{{ $tid }}" aria-labelledby="dlg-del-statement-{{ $tid }}-title">
                                <div class="card card-static sheet__card">
                                    <div class="card-header">
                                        <h3 id="dlg-del-statement-{{ $tid }}-title"><i class="bi bi-trash" aria-hidden="true"></i> Supprimer le relevé de débits différés</h3>
                                        <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                    </div>
                                    <div class="card-body">
                                        <p>Cette opération regroupe les débits différés de la période. Que faut-il faire de ces débits ?</p>
                                        <form method="POST" action="{{ $txAccUrl }}/transactions/{{ $tid }}/delete" class="d-flex" style="flex-direction:column;gap:0.5rem;">
                                            @csrf
                                            <button type="submit" name="deferred_action" value="cancel" class="btn btn-danger btn-block">
                                                <i class="bi bi-x-circle" aria-hidden="true"></i> Annuler les débits différés (rien ne sera débité)
                                            </button>
                                            <button type="submit" name="deferred_action" value="pending" class="btn btn-outline btn-block">
                                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Remettre les débits en attente (nouveau relevé au prochain traitement)
                                            </button>
                                            <button type="button" class="btn btn-link btn-block" data-close>Ne rien supprimer</button>
                                        </form>
                                    </div>
                                </div>
                                </dialog>
                                @endif
                                @else
                                    <span class="tx-menu-spacer" aria-hidden="true"></span>
                                @endif
                            </li>
                        @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            <!-- Pagination (conserve les filtres) -->
            @php
                $txWinStart = max(1, $txPage - 2);
                $txWinEnd   = min($txTotalPages, $txPage + 2);
                $txPageUrl  = fn (int $p) => $txAccUrl . '?' . $txQuery(['page' => $p]) . '#history';
            @endphp
            <nav class="tx-pager" aria-label="Pagination de l'historique">
                <p>{{ number_format((($txPage - 1) * $txPerPage) + 1, 0, ',', ' ') }}–{{ number_format(min($txPage * $txPerPage, $txTotalCount), 0, ',', ' ') }} sur {{ number_format($txTotalCount, 0, ',', ' ') }}</p>
                @if ($txTotalPages > 1)
                    <div class="tx-pager__pages">
                        @if ($txPage > 1)<a href="{{ $txPageUrl($txPage - 1) }}" class="btn btn-outline btn-sm" aria-label="Page précédente"><i class="bi bi-chevron-left"></i></a>@endif
                        @if ($txWinStart > 1)<a href="{{ $txPageUrl(1) }}" class="btn btn-outline btn-sm">1</a>@if ($txWinStart > 2)<span class="tx-pager__gap">…</span>@endif @endif
                        @for ($p = $txWinStart; $p <= $txWinEnd; $p++)
                            @if ($p === $txPage)
                                <span class="btn btn-primary btn-sm" aria-current="page">{{ $p }}</span>
                            @else
                                <a href="{{ $txPageUrl($p) }}" class="btn btn-outline btn-sm">{{ $p }}</a>
                            @endif
                        @endfor
                        @if ($txWinEnd < $txTotalPages)@if ($txWinEnd < $txTotalPages - 1)<span class="tx-pager__gap">…</span>@endif<a href="{{ $txPageUrl($txTotalPages) }}" class="btn btn-outline btn-sm">{{ $txTotalPages }}</a>@endif
                        @if ($txPage < $txTotalPages)<a href="{{ $txPageUrl($txPage + 1) }}" class="btn btn-outline btn-sm" aria-label="Page suivante"><i class="bi bi-chevron-right"></i></a>@endif
                    </div>
                @endif
                <label class="tx-pager__per">Par page
                    <select class="form-control form-control-sm" onchange="window.location.href='{{ $txAccUrl }}?{{ http_build_query($txFilters) }}&per_page=' + this.value + '#history'">
                        @foreach ([10, 25, 50, 100] as $n)
                            <option value="{{ $n }}" @selected($txPerPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </label>
            </nav>
            @endif

            <script>
            (function () {
                // Modification des dates en ligne
                document.querySelectorAll('.tx-date-edit').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var form = document.querySelector('.tx-date-form-' + this.dataset.txId);
                        this.closest('details').removeAttribute('open');
                        form.hidden = false;
                        if (typeof initFlatpickrs === 'function') initFlatpickrs();
                        var input = form.querySelector('input[name="created_at"]');
                        if (input) input.focus();
                    });
                });
                document.querySelectorAll('.tx-date-cancel').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        document.querySelector('.tx-date-form-' + this.dataset.txId).hidden = true;
                    });
                });
                // Un seul menu « ⋯ » ouvert à la fois ; fermeture au clic extérieur et à Échap
                var menus = document.querySelectorAll('.tx-menu');
                menus.forEach(function (m) {
                    m.addEventListener('toggle', function () {
                        if (m.open) menus.forEach(function (o) { if (o !== m) o.removeAttribute('open'); });
                    });
                });
                document.addEventListener('click', function (e) {
                    menus.forEach(function (m) { if (!m.contains(e.target)) m.removeAttribute('open'); });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') menus.forEach(function (m) { m.removeAttribute('open'); });
                });
            })();
            </script>
        @endif
    </div>
</div>
