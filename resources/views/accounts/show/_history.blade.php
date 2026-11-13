<!-- ======================================================= -->
<!-- Section : Opérations effectuées                         -->
<!-- ======================================================= -->
<div class="card mt-2">
    <div class="card-header">
        <h3><i class="bi bi-clock-history"></i> Opérations effectuées</h3>
    </div>
    <div class="card-body">
        @if (!empty($executedDeferredDebits))
        <!-- Débits différés exécutés (modifiables) -->
        <h4 style="margin-bottom:0.6rem;font-size:0.95rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">
            <i class="bi bi-credit-card-2-back"></i> Débits différés exécutés
            <span class="badge badge-secondary">{!! count($executedDeferredDebits) !!}</span>
        </h4>
        <div class="table-responsive" style="margin-bottom:1.25rem;">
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
                                    <i class="bi bi-credit-card-2-back" style="color:var(--success,#22c55e);"></i>
                                    {{ date('d/m/Y H:i', strtotime($dd['operation_date'])) }}
                                @else
                                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                      style="display:flex;align-items:center;gap:0.3rem;">
                                    @csrf
                                    <i class="bi bi-credit-card-2-back" style="color:var(--success,#22c55e);flex-shrink:0;"></i>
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
                                        <br><small class="text-muted" title="Opération TPE — gérée par la modération">Gérée par la modération</small>
                                    @else
                                        <br><small class="text-muted" title="Verrouill&eacute; : plus de 7 jours apr&egrave;s la fin de p&eacute;riode">Verrouillé</small>
                                    @endif
                                @else
                                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits/{!! (int) $dd['id'] !!}/edit"
                                      style="display:flex;align-items:center;gap:0.3rem;">
                                    @csrf
                                    <i class="bi bi-check-circle" style="color:var(--success,#22c55e);flex-shrink:0;"></i>
                                    <input type="text" name="period_end_date"
                                           value="{{ date('d/m/Y', strtotime($dd['period_end_date'])) }}"
                                           placeholder="jj/mm/aaaa"
                                           style="font-size:0.78rem;padding:0.2rem 0.4rem;border:1px solid var(--border-color);border-radius:4px;background:var(--input-bg,#fff);color:var(--text-color);width:95px">
                                    <button type="submit" class="btn btn-outline btn-sm" style="padding:0.15rem 0.35rem;font-size:0.72rem;" title="Modifier la date de fin de période">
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
                                    <i class="bi bi-credit-card-2-front" style="color:var(--info,#3b82f6);" title="Carte associée"></i>
                                @endif
                                {!! e($dd['comment'] ?? '') ?: '<span style="color:var(--text-muted)">—</span>' !!}
                            </td>
                            <td class="text-right font-bold text-danger">
                                -{!! fmt_amount_smart((float) $dd['amount']) !!}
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

        @if (empty($executedTransactions) && empty($executedDeferredDebits))
            <div class="empty-state">
                <div class="empty-icon">📊</div>
                <p>Aucune opération effectuée pour le moment.</p>
            </div>
        @else
        @if (!empty($executedTransactions))
            @php
                $txAuthors = array_values(array_unique(array_column($executedTransactions, 'author_name')));
                sort($txAuthors);
            
@endphp
            <!-- Barre de filtres -->
            <div class="filter-bar" id="tx-filter-bar" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:flex-end;margin-bottom:1rem;">
                <div class="form-group" style="margin:0;min-width:150px;">
                    <label class="form-label" style="font-size:0.8rem;">Type</label>
                    <select id="tx-filter-type" class="form-control form-control-sm">
                        <option value="">Tous</option>
                        <option value="income">Entrées</option>
                        <option value="expense">Dépenses</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;min-width:110px;">
                    <label class="form-label" style="font-size:0.8rem;">Montant min</label>
                    <input type="number" id="tx-filter-min" class="form-control form-control-sm" min="0" step="0.01" placeholder="0,00">
                </div>
                <div class="form-group" style="margin:0;min-width:110px;">
                    <label class="form-label" style="font-size:0.8rem;">Montant max</label>
                    <input type="number" id="tx-filter-max" class="form-control form-control-sm" min="0" step="0.01" placeholder="∞">
                </div>
                <div class="form-group" style="margin:0;min-width:150px;">
                    <label class="form-label" style="font-size:0.8rem;">Auteur</label>
                    <select id="tx-filter-author" class="form-control form-control-sm">
                        <option value="">Tous</option>
                        @foreach ($txAuthors as $a)
                            <option value="{{ $a }}">{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin:0;min-width:90px;">
                    <label class="form-label" style="font-size:0.8rem;">Par page</label>
                    <select id="tx-per-page" class="form-control form-control-sm">
                        <option value="10"  {!! $txPerPage === 10  ? 'selected' : '' !!}>10</option>
                        <option value="25"  {!! $txPerPage === 25  ? 'selected' : '' !!}>25</option>
                        <option value="50"  {!! $txPerPage === 50  ? 'selected' : '' !!}>50</option>
                        <option value="100" {!! $txPerPage === 100 ? 'selected' : '' !!}>100</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label" style="font-size:0.8rem;">&nbsp;</label>
                    <button type="button" id="tx-filter-reset" class="btn btn-outline btn-sm" style="display:block;">
                        <i class="bi bi-x-lg"></i> Réinitialiser
                    </button>
                </div>
                <div style="margin-left:auto;align-self:flex-end;">
                    <span id="tx-filter-count" class="text-muted" style="font-size:0.82rem;"></span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table" id="tx-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Catégorie</th>
                            <th>Par</th>
                            <th>Commentaire</th>
                            <th class="text-right">Montant</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                        // Récupère en une seule requête les transactions déjà réparties sur cette page
                        $__splitModel  = new \App\Repositories\ExpenseSplitRepository();
                        $__txIdsPage   = array_column($executedTransactions, 'id');
                        $__splitTxIds  = array_flip($__splitModel->getSplitTransactionIds($__txIdsPage));
                        
@endphp
                        @php
 foreach ($executedTransactions as $t):
                            $txIsLinked           = in_array((int) $t['id'], $linkedTxIds ?? []);
                            $txIsLinkedToDeferred = in_array((int) $t['id'], $deferredTxIds ?? []);
                            $txIsTpe              = \App\Repositories\TransactionRepository::isModerationOnly($t);
                            $txIsAlreadySplit     = isset($__splitTxIds[(int) $t['id']]);
                            $txAge                = time() - strtotime($t['created_at']);
                            $isEventAccount       = (($account['type'] ?? '') === 'event');
                            $txEditable  = !$isEventAccount && !$txIsLinked && !$txIsTpe && ($isModerator || $txAge <= 7 * 86400);
                            $txDeletable = !$isEventAccount && $txEditable && ($isModerator || !$txIsLinkedToDeferred);
                            $txHasScheduled = !empty($t['scheduled_at']);
                        
@endphp
                            <tr data-type="{{ $t['type'] }}"
                                data-amount="{{ (string) (float) $t['amount'] }}"
                                data-author="{{ $t['author_name'] }}">
                                <td>
                                    @if ($txEditable)
                                        <span class="tx-date-display-{!! (int) $t['id'] !!}">
                                            {!! date('d/m/Y H:i', strtotime($t['created_at'])) !!}
                                        </span>
                                        <form method="POST"
                                              action="/accounts/{!! (int) $account['id'] !!}/transactions/{!! (int) $t['id'] !!}/edit"
                                              class="tx-date-form-{!! (int) $t['id'] !!}" style="display:none;">
                                            @csrf
                                            <div style="display:flex;flex-direction:column;gap:0.3rem;">
                                                <label style="font-size:0.72rem;color:var(--text-muted);margin:0;">Enregistrement</label>
                                                <input type="text" name="created_at" class="form-control form-control-sm"
                                                       placeholder="jj/mm/aaaa hh:mm"
                                                       value="{!! date('d/m/Y H:i', strtotime($t['created_at'])) !!}"
                                                       style="width:145px;font-size:0.82rem;">
                                                @if ($txHasScheduled)
                                                    <label style="font-size:0.72rem;color:var(--text-muted);margin:0;">Exécution</label>
                                                    <input type="text" name="scheduled_at" class="form-control form-control-sm"
                                                           placeholder="jj/mm/aaaa hh:mm"
                                                           value="{!! date('d/m/Y H:i', strtotime($t['scheduled_at'])) !!}"
                                                           style="width:145px;font-size:0.82rem;">
                                                @endif
                                                <div style="display:flex;gap:0.3rem;margin-top:0.15rem;">
                                                    <button type="submit" class="btn btn-primary btn-sm" style="padding:0.15rem 0.5rem;font-size:0.78rem;">
                                                        <i class="bi bi-check-lg"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline btn-sm tx-date-cancel" data-tx-id="{!! (int) $t['id'] !!}"
                                                            style="padding:0.15rem 0.5rem;font-size:0.78rem;">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    @else
                                        {!! date('d/m/Y H:i', strtotime($t['created_at'])) !!}
                                    @endif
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
                                <td style="white-space:nowrap;">
                                    @if (($account['type'] ?? '') !== 'event' && $t['type'] === 'expense' && !$txIsTpe && empty($t['pending']))
                                    <button type="button"
                                            class="btn btn-outline btn-sm"
                                            style="padding:0.15rem 0.4rem;font-size:0.82rem;{!! $txIsAlreadySplit ? 'opacity:0.45;' : '' !!}"
                                            title="{!! $txIsAlreadySplit ? 'Dépense déjà répartie' : 'Répartir cette dépense entre amis' !!}"
                                            @if (!$txIsAlreadySplit)
                                            onclick="openSplitModal({!! (int) $t['id'] !!}, '{{ addslashes($t['comment'] ?? '') }}', {!! (float) $t['amount'] !!}, '{{ $account['currency'] }}')"
                                            @else
                                            disabled
                                            @endif
                                            >
                                        <i class="bi bi-{!! $txIsAlreadySplit ? 'people-fill' : 'people' !!}"></i>
                                    </button>
                                    @endif
                                    @if (($account['type'] ?? '') !== 'event' && $t['type'] === 'expense' && !$txIsTpe)
                                    <form method="POST"
                                          action="/accounts/{!! (int) $account['id'] !!}/transactions/{!! (int) $t['id'] !!}/toggle-budget-exclusion"
                                          style="display:inline;">
                                        @csrf
                                        @if (!empty($t['excluded_from_budget']))
                                        <button type="submit" class="btn btn-outline btn-sm"
                                                title="Exclue du budget — cliquer pour réintégrer"
                                                style="padding:0.15rem 0.4rem;font-size:0.82rem;opacity:0.55;color:var(--danger);border-color:var(--danger);">
                                            <i class="bi bi-pie-chart"></i>
                                        </button>
                                        @else
                                        <button type="submit" class="btn btn-outline btn-sm"
                                                title="Incluse dans le budget — cliquer pour exclure"
                                                style="padding:0.15rem 0.4rem;font-size:0.82rem;">
                                            <i class="bi bi-pie-chart-fill"></i>
                                        </button>
                                        @endif
                                    </form>
                                    @endif
                                    @if ($txIsTpe)
                                    @php $txIsTpeOp = str_starts_with((string) ($t['comment'] ?? ''), '[TPE'); @endphp
                                    @if ($txIsTpeOp)
                                    <span class="badge badge-secondary" style="font-size:0.7rem;" title="Opération TPE — gérée par la modération">
                                        <i class="bi bi-shop"></i> TPE
                                    </span>
                                    @else
                                    <span class="badge badge-secondary" style="font-size:0.7rem;" title="Opération de modération — non modifiable">
                                        <i class="bi bi-shield-lock"></i> Modération
                                    </span>
                                    @endif
                                    @else
                                    @if ($txEditable)
                                    <button type="button" class="btn btn-outline btn-sm tx-date-edit" data-tx-id="{!! (int) $t['id'] !!}"
                                            title="Modifier les dates" style="padding:0.15rem 0.4rem;font-size:0.82rem;">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endif
                                    @if ($txDeletable)
                                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/transactions/{!! (int) $t['id'] !!}/delete"
                                          style="display:inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                                onclick="return confirm('Supprimer cette opération ?')"
                                                style="padding:0.15rem 0.4rem;font-size:0.82rem;"
                                                title="{!! $isModerator ? 'Supprimer' : 'Supprimer (disponible 7 jours après création)' !!}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    @elseif ($txIsLinked)
                                    <span class="badge badge-secondary" style="font-size:0.7rem;opacity:0.7" title="Liée à un virement ou prélèvement — annuler l'opération parente">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p id="tx-empty-filtered" style="display:none;text-align:center;color:var(--text-muted);padding:1rem 0;">
                    Aucune opération ne correspond aux filtres.
                </p>
            </div>
            <!-- Navigation de pagination -->
            @php
                $txBaseUrl  = '/accounts/' . (int) $account['id'] . '?per_page=' . $txPerPage . '&page=';
                $txWinStart = max(1, $txPage - 2);
                $txWinEnd   = min($txTotalPages, $txPage + 2);
            
@endphp
            <div style="display:flex;align-items:center;justify-content:space-between;margin-top:0.75rem;flex-wrap:wrap;gap:0.5rem;">
                <p class="text-muted" style="margin:0;font-size:0.82rem;">
                    @if ($txTotalCount > 0)
                        {!! number_format((($txPage - 1) * $txPerPage) + 1) !!}–{!! number_format(min($txPage * $txPerPage, $txTotalCount)) !!}
                        sur {!! number_format($txTotalCount) !!} opération{!! $txTotalCount > 1 ? 's' : '' !!}
                    @endif
                </p>
                @if ($txTotalPages > 1)
                <div style="display:flex;gap:0.3rem;flex-wrap:wrap;align-items:center;">
                    @if ($txPage > 1)
                        <a href="{{ $txBaseUrl . 1 }}" class="btn btn-outline btn-sm" title="Première"><i class="bi bi-chevron-double-left"></i></a>
                        <a href="{{ $txBaseUrl . ($txPage - 1) }}" class="btn btn-outline btn-sm"><i class="bi bi-chevron-left"></i></a>
                    @endif
                    @if ($txWinStart > 1)
                        <a href="{{ $txBaseUrl . 1 }}" class="btn btn-outline btn-sm">1</a>
                        @if ($txWinStart > 2)<span class="btn btn-sm" style="pointer-events:none;opacity:0.45">…</span>@endif
                    @endif
                    @for ($p = $txWinStart; $p <= $txWinEnd; $p++)
                        @if ($p === $txPage)
                            <span class="btn btn-primary btn-sm">{!! $p !!}</span>
                        @else
                            <a href="{{ $txBaseUrl . $p }}" class="btn btn-outline btn-sm">{!! $p !!}</a>
                        @endif
                    @endfor
                    @if ($txWinEnd < $txTotalPages)
                        @if ($txWinEnd < $txTotalPages - 1)<span class="btn btn-sm" style="pointer-events:none;opacity:0.45">…</span>@endif
                        <a href="{{ $txBaseUrl . $txTotalPages }}" class="btn btn-outline btn-sm">{!! $txTotalPages !!}</a>
                    @endif
                    @if ($txPage < $txTotalPages)
                        <a href="{{ $txBaseUrl . ($txPage + 1) }}" class="btn btn-outline btn-sm"><i class="bi bi-chevron-right"></i></a>
                        <a href="{{ $txBaseUrl . $txTotalPages }}" class="btn btn-outline btn-sm" title="Dernière"><i class="bi bi-chevron-double-right"></i></a>
                    @endif
                </div>
                @endif
            </div>
            <script>
            (function () {
                var typeEl   = document.getElementById('tx-filter-type');
                var minEl    = document.getElementById('tx-filter-min');
                var maxEl    = document.getElementById('tx-filter-max');
                var authorEl = document.getElementById('tx-filter-author');
                var resetBtn = document.getElementById('tx-filter-reset');
                var countEl  = document.getElementById('tx-filter-count');
                var emptyMsg = document.getElementById('tx-empty-filtered');
                var rows     = document.querySelectorAll('#tx-table tbody tr');

                function applyFilters() {
                    var type   = typeEl.value;
                    var min    = minEl.value !== '' ? parseFloat(minEl.value) : null;
                    var max    = maxEl.value !== '' ? parseFloat(maxEl.value) : null;
                    var author = authorEl.value.toLowerCase();
                    var visible = 0;

                    rows.forEach(function (row) {
                        var rType   = row.dataset.type;
                        var rAmount = parseFloat(row.dataset.amount);
                        var rAuthor = row.dataset.author.toLowerCase();

                        var ok = true;
                        if (type   && rType !== type)     ok = false;
                        if (min !== null && rAmount < min) ok = false;
                        if (max !== null && rAmount > max) ok = false;
                        if (author && rAuthor !== author)  ok = false;

                        row.style.display = ok ? '' : 'none';
                        if (ok) visible++;
                    });

                    countEl.textContent = visible < rows.length
                        ? visible + ' / ' + rows.length + ' sur cette page'
                        : '';
                    emptyMsg.style.display = visible === 0 ? '' : 'none';
                }

                typeEl.addEventListener('change', applyFilters);
                minEl.addEventListener('input', applyFilters);
                maxEl.addEventListener('input', applyFilters);
                authorEl.addEventListener('change', applyFilters);

                resetBtn.addEventListener('click', function () {
                    typeEl.value   = '';
                    minEl.value    = '';
                    maxEl.value    = '';
                    authorEl.value = '';
                    applyFilters();
                });

                var perPageEl = document.getElementById('tx-per-page');
                if (perPageEl) {
                    perPageEl.addEventListener('change', function () {
                        window.location.href = '/accounts/{!! (int) $account['id'] !!}?per_page=' + this.value + '&page=1';
                    });
                }

                applyFilters();

                // Toggle inline date editing per transaction
                document.querySelectorAll('.tx-date-edit').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        var txId = this.dataset.txId;
                        document.querySelector('.tx-date-display-' + txId).style.display = 'none';
                        var form = document.querySelector('.tx-date-form-' + txId);
                        form.style.display = '';
                        if (typeof initFlatpickrs === 'function') initFlatpickrs();
                    });
                });
                document.querySelectorAll('.tx-date-cancel').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        var txId = this.dataset.txId;
                        document.querySelector('.tx-date-display-' + txId).style.display = '';
                        document.querySelector('.tx-date-form-' + txId).style.display = 'none';
                    });
                });
            })();
            </script>
        @endif
        @endif
    </div>
</div>
