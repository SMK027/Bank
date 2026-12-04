    <!-- Formulaire d'ajout de transaction -->
    <dialog class="sheet" id="dlg-tx" aria-labelledby="dlg-tx-title">
    <div class="card card-static sheet__card">
        <div class="card-header">
            @if (($account['type'] ?? '') === 'vault')
            <h3 id="dlg-tx-title"><i class="bi bi-safe2"></i> Opération de caisse</h3>
            @else
            <h3 id="dlg-tx-title"><i class="bi bi-plus-circle"></i> Nouvelle opération</h3>
            @endif
            <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            @if (($account['type'] ?? '') === 'vault')
            @php /* ── Formulaire dédié coffre ─────────────────────────────── */ @endphp
            @if (!empty($account['frozen']))
            <div class="alert alert-frozen mb-1r">
                <i class="bi bi-snow"></i>
                <strong>Coffre gelé.</strong> Aucune opération n'est possible.
            </div>
            @elseif ($isDisabled && !$isModerator)
            <div class="alert alert-danger alert-row alert-row--tight">
                <i class="bi bi-slash-circle alert-icon"></i>
                <span><strong>Coffre en résiliation.</strong> L'enregistrement de nouvelles opérations est désactivé.</span>
            </div>
            @else
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/vault" id="vault-form-inline">
                @csrf
                <!-- Type -->
                <div class="form-group">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.6rem;">
                        <label id="vi-income-label"
                               style="display:flex;align-items:center;gap:0.5rem;padding:0.65rem 0.75rem;
                                      border:2px solid var(--success,#06d6a0);border-radius:8px;cursor:pointer;
                                      background:rgba(6,214,160,0.07);transition:all .18s;font-size:0.88rem;font-weight:600;">
                            <input type="radio" name="operation_type" value="income" id="vi-income" checked style="display:none;">
                            <i class="bi bi-arrow-down-circle-fill" style="color:var(--success,#06d6a0);font-size:1.15rem;"></i>
                            Encaissement
                        </label>
                        <label id="vi-expense-label"
                               style="display:flex;align-items:center;gap:0.5rem;padding:0.65rem 0.75rem;
                                      border:2px solid var(--gray-light);border-radius:8px;cursor:pointer;
                                      transition:all .18s;font-size:0.88rem;font-weight:600;">
                            <input type="radio" name="operation_type" value="expense" id="vi-expense" style="display:none;">
                            <i class="bi bi-arrow-up-circle-fill" style="color:var(--danger);font-size:1.15rem;"></i>
                            Décaissement
                        </label>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="vi-amount" class="form-label">Montant ({{ $account['currency'] }})</label>
                        <input type="number" id="vi-amount" name="amount"
                               class="form-control" inputmode="decimal"
                               min="0.01" step="0.01" placeholder="0,00" required>
                    </div>
                    <div class="form-group">
                        <label for="vi-category" class="form-label">Catégorie</label>
                        <select id="vi-category" name="category" class="form-control" required>
                            <option value="">— Choisir —</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="vi-tiers" class="form-label">
                            Tiers <span class="text-muted" style="font-weight:400;font-size:0.82em;">(optionnel)</span>
                        </label>
                        <input type="text" id="vi-tiers" name="tiers"
                               class="form-control" maxlength="150" placeholder="Client, fournisseur…">
                    </div>
                    <div class="form-group">
                        <label for="vi-comment" class="form-label">
                            Commentaire <span class="text-muted" style="font-weight:400;font-size:0.82em;">(optionnel)</span>
                        </label>
                        <input type="text" id="vi-comment" name="comment"
                               class="form-control" maxlength="255" placeholder="Référence, libellé…">
                    </div>
                </div>
                <button type="submit" id="vi-submit" class="btn btn-primary btn-block">
                    <i class="bi bi-arrow-down-circle" id="vi-submit-icon"></i>
                    <span id="vi-submit-label">Enregistrer l'encaissement</span>
                </button>
                <div style="text-align:center;margin-top:0.6rem;">
                    <a href="/accounts/{!! (int) $account['id'] !!}/vault" style="font-size:0.82rem;color:var(--gray);">
                        <i class="bi bi-arrows-fullscreen"></i> Formulaire complet (date, tiers…)
                    </a>
                </div>
            </form>
            <script>
            (function () {
                var incCats = {!! json_encode(
                    array_map(fn($emoji, $label) => ['value' => $label, 'label' => $emoji . ' ' . $label],
                        array_values(\App\Repositories\TransactionRepository::VAULT_INCOME_CATEGORIES),
                        array_keys(\App\Repositories\TransactionRepository::VAULT_INCOME_CATEGORIES)),
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
                ) !!};
                var expCats = {!! json_encode(
                    array_map(fn($emoji, $label) => ['value' => $label, 'label' => $emoji . ' ' . $label],
                        array_values(\App\Repositories\TransactionRepository::VAULT_EXPENSE_CATEGORIES),
                        array_keys(\App\Repositories\TransactionRepository::VAULT_EXPENSE_CATEGORIES)),
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
                ) !!};
                var inR = document.getElementById('vi-income');
                var exR = document.getElementById('vi-expense');
                var inL = document.getElementById('vi-income-label');
                var exL = document.getElementById('vi-expense-label');
                var cat = document.getElementById('vi-category');
                var ico = document.getElementById('vi-submit-icon');
                var lbl = document.getElementById('vi-submit-label');
                function fill(cats) {
                    cat.innerHTML = '<option value="">— Choisir —</option>';
                    cats.forEach(function(c) {
                        var o = document.createElement('option');
                        o.value = c.value; o.textContent = c.label;
                        cat.appendChild(o);
                    });
                }
                function setIncome() {
                    inL.style.borderColor = 'var(--success,#06d6a0)';
                    inL.style.background  = 'rgba(6,214,160,0.07)';
                    exL.style.borderColor = 'var(--gray-light)';
                    exL.style.background  = '';
                    ico.className = 'bi bi-arrow-down-circle';
                    lbl.textContent = "Enregistrer l'encaissement";
                    fill(incCats);
                }
                function setExpense() {
                    exL.style.borderColor = 'var(--danger)';
                    exL.style.background  = 'rgba(239,71,111,0.06)';
                    inL.style.borderColor = 'var(--gray-light)';
                    inL.style.background  = '';
                    ico.className = 'bi bi-arrow-up-circle';
                    lbl.textContent = 'Enregistrer le décaissement';
                    fill(expCats);
                }
                fill(incCats);
                inR.addEventListener('change', setIncome);
                exR.addEventListener('change', setExpense);
                inL.addEventListener('click', function() { inR.checked = true; setIncome(); });
                exL.addEventListener('click', function() { exR.checked = true; setExpense(); });
            })();
            </script>
            @endif
            @php else: /* ── Formulaire standard (comptes non-vault) ─────────── */ @endphp
            @if ($isFrozen)
            <div class="alert alert-danger alert-row alert-row--tight">
                <i class="bi bi-snow alert-icon"></i>
                <span><strong>Compte gelé.</strong> Les opérations sortantes sont bloquées ; seules les entrées peuvent être enregistrées.</span>
            </div>
            @else
            @if ($isDisabled && $isModerator)
            <div class="alert alert-warning" style="margin-bottom:1rem;display:flex;align-items:center;gap:0.6rem;">
                <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                <span><strong>Compte en résiliation</strong> — vous agissez en tant que modérateur.</span>
            </div>
            @endif
            @if (\App\Repositories\AccountRepository::typeHasCap($account['type'] ?? '') && (float) ($account['cap'] ?? 0) > 0 && !$isModerator)
            <div class="alert alert-info mb-1r">
                <i class="bi bi-piggy-bank"></i>
                Plafond d'épargne : <strong>{!! fmt_amount_smart((float) $account['cap']) !!} {{ $account['currency'] }}</strong>.
                Les crédits dépassant ce plafond sont bloqués.
            </div>
            @endif
            @if (($account['type'] ?? '') === 'event')
            <div class="alert alert-warning" style="margin-bottom:1rem;display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
                <i class="bi bi-slash-circle" style="font-size:1.2rem;"></i>
                <div>
                    <strong>Opérations manuelles désactivées.</strong>
                    Les comptes événementiels ne peuvent ni recevoir de carte bancaire ni de chéquier, ni accepter d'opérations manuelles de débit/crédit.
                </div>
            </div>
            @elseif (\App\Repositories\AccountRepository::isCreditType($account['type'] ?? '') && !$isModerator)
            <div class="alert alert-info" style="margin-bottom:1rem;display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
                <i class="bi bi-bank" style="font-size:1.2rem;"></i>
                <div>
                    <strong>Compte crédit.</strong>
                    Il fonctionne uniquement par virements depuis ou vers vos autres comptes
                    (<a href="/transfers/create">faire un virement</a>) : pas de carte, de chéquier ni d'opération manuelle.
                    @if ((float) ($account['overdraft'] ?? 0) > 0)
                    Enveloppe de crédit autorisée : <strong>{!! fmt_amount_smart((float) $account['overdraft']) !!} {{ $account['currency'] }}</strong>.
                    @endif
                </div>
            </div>
            @else
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/transactions"
                  id="transaction-form"
                  data-balance="{{ (string) $balance }}"
                  data-overdraft="{{ (string) ((float) $account['overdraft']) }}"
                  data-no-overdraft="{!! \App\Repositories\AccountRepository::typeAllowsOverdraft($account['type'] ?? 'standard') ? '0' : '1' !!}"
                  data-is-frozen="{!! $isFrozen ? '1' : '0' !!}"
                  data-is-moderator="{!! $isModerator ? '1' : '0' !!}">
                @csrf
                <div class="form-row">
                    <div class="form-group">
                        <label for="type" class="form-label">Type</label>
                        <select id="type" name="type" class="form-control" required>
                            <option value="income">💰 Entrée</option>
                            <option value="expense">💸 Dépense</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="amount" class="form-label">Montant</label>
                        <input type="number" id="amount" name="amount" class="form-control"
                               inputmode="decimal" placeholder="0,00" min="0.01" step="0.01" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="category" class="form-label">Catégorie</label>
                        <select id="category" name="category" class="form-control" required>
                            <option value="">-- Choisir --</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="comment" class="form-label">Commentaire</label>
                        <input type="text" id="comment" name="comment" class="form-control"
                               placeholder="Ex : Courses supermarché">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="scheduled_at" class="form-label">
                            <i class="bi bi-clock"></i> Date programmée <span class="text-muted label-hint">(optionnel — laisser vide pour maintenant)</span>
                        </label>
                        <input type="text" id="scheduled_at" name="scheduled_at" class="form-control"
                               placeholder="jj/mm/aaaa hh:mm">
                    </div>
                </div>
                @php
                    $hasCheckbooks = !empty($activeCheckbooks) && \App\Repositories\CheckbookRepository::typeAllowsCheckbook($account['type'] ?? '');
                    $hasCards      = !empty($txCards);
                    $showPaymentMethod = $hasCheckbooks || $hasCards;
                
@endphp
                @if ($showPaymentMethod)
                <div class="form-group tx-expense-only" id="tx-payment-method-group" style="display:none;">
                    <label class="form-label"><i class="bi bi-wallet2"></i> Moyen de paiement</label>
                    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                        <label class="choice-chip">
                            <input type="radio" name="payment_method" value="direct" checked> Aucun (débit direct)
                        </label>
                        @if ($hasCards)
                        <label class="choice-chip">
                            <input type="radio" name="payment_method" value="card">
                            <i class="bi bi-credit-card"></i> Carte bancaire
                        </label>
                        @endif
                        @if ($hasCheckbooks)
                        <label class="choice-chip">
                            <input type="radio" name="payment_method" value="check">
                            <i class="bi bi-journal-check"></i> Chèque
                        </label>
                        @endif
                    </div>
                </div>
                @endif

                @if ($hasCards)
                <div class="form-group tx-expense-only" id="tx-card-group" style="display:none;">
                    <label for="tx-card" class="form-label">
                        <i class="bi bi-credit-card"></i> Carte bancaire
                        <span class="text-muted label-hint">(optionnel)</span>
                    </label>
                    <select id="tx-card" name="card_id" class="form-control">
                        <option value="">-- Aucune carte --</option>
                        @foreach ($txCards as $tc)
                            <option value="{!! (int) $tc['id'] !!}">{{ trim(($tc['label'] ? $tc['label'] . ' ' : '') . $tc['masked']) }}</option>
                        @endforeach
                    </select>
                    <span class="form-hint" id="tx-card-limit-hint" style="display:none;"></span>
                </div>
                @endif

                @if ($hasCheckbooks)
                <div class="form-group tx-expense-only" id="tx-check-group" style="display:none;">
                    <label for="tx-checkbook" class="form-label">
                        <i class="bi bi-journal-check"></i> Chéquier
                        <span class="text-muted label-hint">(la dépense sera enregistrée « à venir » jusqu'à confirmation)</span>
                    </label>
                    <select id="tx-checkbook" name="checkbook_id" class="form-control">
                        <option value="">-- Sélectionner un chéquier --</option>
                        @foreach ($activeCheckbooks as $cb)
                            <option value="{!! (int) $cb['id'] !!}">{{ $cb['label'] }}</option>
                        @endforeach
                    </select>
                    <div class="mt-05">
                        <label for="tx-check-payee" class="form-label" style="font-size:0.85em;margin-bottom:0.25rem;">
                            Bénéficiaire du chèque <span class="text-muted" style="font-weight:400;">(optionnel)</span>
                        </label>
                        <input type="text" id="tx-check-payee" name="check_payee" class="form-control"
                               placeholder="Ex : EDF, Mairie de Paris…" maxlength="150">
                    </div>
                    <div class="alert alert-info" style="margin-top:0.6rem;padding:0.5rem 0.75rem;font-size:0.85rem;">
                        <i class="bi bi-info-circle"></i>
                        Le montant sera débité uniquement lorsque vous confirmerez l'encaissement du chèque.
                    </div>
                </div>
                @endif

                <!-- Avertissement découvert (affiché par JS) -->
                <div id="overdraft-warning" style="display:none; margin-bottom:0.75rem;">
                    @php $typeAllows = \App\Repositories\AccountRepository::typeAllowsOverdraft($account['type'] ?? 'standard'); @endphp
                    <div class="alert {!! $isModerator ? 'alert-warning' : 'alert-danger' !!}" style="margin-bottom:0.5rem;display:flex;align-items:baseline;gap:0.5rem;">
                        <i class="bi bi-exclamation-triangle-fill" style="flex-shrink:0;"></i>
                        <span>
                        @if ($typeAllows && $isModerator)
                            <strong>Attention</strong> : cette opération dépasse le découvert autorisé.
                            Solde prévu&nbsp;: <strong id="overdraft-preview"></strong>.
                        @elseif ($typeAllows)
                            <strong>Opération impossible</strong> : elle dépasserait votre découvert autorisé.
                            Solde prévu&nbsp;: <strong id="overdraft-preview"></strong>.
                        @elseif ($isModerator)
                            <strong>Exception modérateur</strong> : le type «&nbsp;{{ \App\Repositories\AccountRepository::TYPES[$account['type'] ?? 'standard']['label'] ?? '' }}&nbsp;» n'autorise pas normalement le solde négatif.
                            Solde prévu&nbsp;: <strong id="overdraft-preview"></strong>.
                        @else
                            <strong>Opération impossible</strong> : le type «&nbsp;{{ \App\Repositories\AccountRepository::TYPES[$account['type'] ?? 'standard']['label'] ?? '' }}&nbsp;» n'autorise pas le solde négatif.
                            Solde prévu&nbsp;: <strong id="overdraft-preview"></strong>.
                        @endif
                        </span>
                    </div>
                    @if ($isModerator)
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;color:var(--danger);">
                            <input type="checkbox" id="force-checkbox" name="force_overdraft" value="1">
                            {!! $isModerator && !$typeAllows ? 'Confirmer l&rsquo;exception et forcer l&rsquo;opération' : 'Forcer l&rsquo;opération et accepter le dépassement' !!}
                        </label>
                    </div>
                    @else
                        <input type="hidden" id="force-checkbox" name="force_overdraft" value="0">
                    @endif
                </div>

                <button type="submit" id="transaction-submit" class="btn btn-primary btn-block">
                    <i class="bi bi-check-lg"></i> Enregistrer
                </button>
            </form>

            <script>
            (function () {
                var form      = document.getElementById('transaction-form');
                var typeEl    = document.getElementById('type');
                var amountEl  = document.getElementById('amount');
                var warning   = document.getElementById('overdraft-warning');
                var preview   = document.getElementById('overdraft-preview');
                var checkbox  = document.getElementById('force-checkbox');
                var submitBtn = document.getElementById('transaction-submit');

                var balance      = parseFloat(form.dataset.balance)   || 0;
                var overdraft    = parseFloat(form.dataset.overdraft) || 0;
                var noOverdraft  = form.dataset.noOverdraft === '1';
                var isFrozen     = form.dataset.isFrozen === '1';
                var isModerator  = form.dataset.isModerator === '1';
                var canForce     = isModerator;
                var currency     = '{{ $account['currency'] }}';

                // Si le compte est gelé, forcer le type sur "income" et désactiver la sélection
                if (isFrozen) {
                    typeEl.value = 'income';
                    for (var i = 0; i < typeEl.options.length; i++) {
                        if (typeEl.options[i].value === 'expense') {
                            typeEl.options[i].disabled = true;
                        }
                    }
                }

                function fmt(n) {
                    return n.toLocaleString('fr-FR', {minimumFractionDigits:2, maximumFractionDigits:2}) + '\u00a0' + currency;
                }

                function check() {
                    var type   = typeEl.value;
                    var amount = parseFloat(amountEl.value) || 0;

                    if (type !== 'expense' || amount <= 0) {
                        warning.style.display = 'none';
                        checkbox.checked = false;
                        submitBtn.disabled = false;
                        return;
                    }

                    var newBalance = balance - amount;
                    var exceeds    = newBalance < -overdraft;

                    if (exceeds) {
                        preview.textContent = fmt(newBalance);
                        warning.style.display = 'block';
                        if (canForce) {
                            checkbox.style.display      = '';
                            checkbox.parentElement.style.display = '';
                            submitBtn.disabled = !checkbox.checked;
                        } else {
                            // Type restreint et non modérateur : impossible de forcer
                            checkbox.style.display      = 'none';
                            checkbox.parentElement.style.display = 'none';
                            submitBtn.disabled = true;
                        }
                    } else {
                        warning.style.display = 'none';
                        checkbox.checked = false;
                        submitBtn.disabled = false;
                    }
                }

                checkbox.addEventListener('change', function () {
                    if (canForce) submitBtn.disabled = !this.checked;
                });

                // Catégories dynamiques par type
                var expenseCategories = {!! json_encode($expenseCategories, JSON_UNESCAPED_UNICODE) !!};
                var incomeCategories  = {!! json_encode($incomeCategories, JSON_UNESCAPED_UNICODE) !!};
                var categoryEl = document.getElementById('category');

                function updateCategories() {
                    var cats = typeEl.value === 'income' ? incomeCategories : expenseCategories;
                    var current = categoryEl.value;
                    categoryEl.innerHTML = '<option value="">-- Choisir --</option>';
                    for (var name in cats) {
                        var opt = document.createElement('option');
                        opt.value = name;
                        opt.textContent = cats[name] + ' ' + name;
                        if (name === current) opt.selected = true;
                        categoryEl.appendChild(opt);
                    }
                }
                typeEl.addEventListener('change', updateCategories);
                updateCategories();

                typeEl.addEventListener('change', check);
                amountEl.addEventListener('input', check);

                // Affichage conditionnel des champs réservés aux dépenses
                var expenseOnlyEls = form.querySelectorAll('.tx-expense-only');
                function updateExpenseFields() {
                    var isExpense = typeEl.value === 'expense';
                    expenseOnlyEls.forEach(function (el) {
                        el.style.display = isExpense ? '' : 'none';
                    });
                    // Vider la carte et le chéquier si on bascule vers une entrée
                    if (!isExpense) {
                        var cardSel = document.getElementById('tx-card');
                        if (cardSel) cardSel.value = '';
                        var txHint = document.getElementById('tx-card-limit-hint');
                        if (txHint) { txHint.style.display = 'none'; txHint.innerHTML = ''; }
                        var cbSel = document.getElementById('tx-checkbook');
                        if (cbSel) cbSel.value = '';
                        // Réinitialiser les radios
                        var pmRadios = form.querySelectorAll('[name="payment_method"]');
                        pmRadios.forEach(function(r) { if (r.value === 'direct') r.checked = true; });
                    }
                    // Toujours synchroniser l'affichage carte/chèque avec le radio sélectionné
                    updatePaymentMethod();
                }
                typeEl.addEventListener('change', updateExpenseFields);
                updateExpenseFields();

                // Gestion du moyen de paiement (carte / chèque / direct)
                function updatePaymentMethod() {
                    var selectedMethod = 'direct';
                    var pmRadios = form.querySelectorAll('[name="payment_method"]');
                    pmRadios.forEach(function(r) { if (r.checked) selectedMethod = r.value; });

                    var cardGroup  = document.getElementById('tx-card-group');
                    var checkGroup = document.getElementById('tx-check-group');
                    var cbSel      = document.getElementById('tx-checkbook');
                    var cardSel    = document.getElementById('tx-card');
                    var txHint     = document.getElementById('tx-card-limit-hint');

                    if (cardGroup)  cardGroup.style.display  = (selectedMethod === 'card')  ? '' : 'none';
                    if (checkGroup) checkGroup.style.display = (selectedMethod === 'check') ? '' : 'none';

                    // Vider les champs non actifs
                    if (selectedMethod !== 'card') {
                        if (cardSel) cardSel.value = '';
                        if (txHint) { txHint.style.display = 'none'; txHint.innerHTML = ''; }
                    }
                    if (selectedMethod !== 'check') {
                        if (cbSel) cbSel.value = '';
                    }
                }
                // Délégation d'événement sur les radios du moyen de paiement
                form.addEventListener('change', function (e) {
                    if (e.target && e.target.name === 'payment_method') {
                        updatePaymentMethod();
                    }
                });
                // Appel initial
                updatePaymentMethod();

                @if (!empty($txCards))
                // Hint plafond en temps réel pour le sélecteur carte
                var txCardSel  = document.getElementById('tx-card');
                var txCardHint = document.getElementById('tx-card-limit-hint');
                var txCardsData = {!! json_encode(array_column(
                    array_filter($txCards, fn($c) => $c['monthly_limit'] !== null),
                    null,
                    'id'
                ), JSON_UNESCAPED_UNICODE) !!};

                function updateTxCardHint() {
                    if (!txCardSel || !txCardHint) return;
                    var cardId = parseInt(txCardSel.value, 10);
                    var amount = parseFloat(amountEl.value) || 0;
                    var card   = txCardsData[cardId];
                    if (!card) { txCardHint.style.display = 'none'; txCardHint.innerHTML = ''; return; }
                    var limit   = parseFloat(card.monthly_limit);
                    var already = parseFloat(card.monthly_total) || 0;
                    var after   = already + amount;
                    var remain  = Math.max(0, limit - already);
                    var fmtC = function(n) {
                        return n.toLocaleString('fr-FR', {minimumFractionDigits:2, maximumFractionDigits:2}) + '\u00a0{{ $account['currency'] }}';
                    };
                    if (after > limit) {
                        txCardHint.style.color = 'var(--danger)';
                        txCardHint.innerHTML   = '<i class="bi bi-exclamation-triangle-fill"></i> Plafond dépassé\u00a0: '
                            + fmtC(after) + ' / ' + fmtC(limit) + ' (disponible\u00a0: ' + fmtC(remain) + ').';
                    } else {
                        txCardHint.style.color = after / limit >= 0.8 ? 'var(--warning,#f59e0b)' : 'var(--success,#22c55e)';
                        txCardHint.innerHTML   = '<i class="bi bi-check-circle"></i> Après cette opération\u00a0: '
                            + fmtC(after) + ' / ' + fmtC(limit) + ' (disponible\u00a0: ' + fmtC(Math.max(0, limit - after)) + ').';
                    }
                    txCardHint.style.display = 'block';
                }

                if (txCardSel)  txCardSel.addEventListener('change', updateTxCardHint);
                amountEl.addEventListener('input', function () { if (typeEl.value === 'expense') updateTxCardHint(); });
                typeEl.addEventListener('change', function () { if (typeEl.value !== 'expense') { txCardHint.style.display = 'none'; } });
                @endif
            })();
            </script>
            @endif {{-- fin du bloc compte événementiel --}}
            @endif {{-- fin du bloc conditionnel compte non désactivé (ou modérateur) --}}
            @endif {{-- fin vault/standard --}}
        </div>
    </div>
    </dialog>

    <!-- ── Opérations modération (modérateurs uniquement) ─────────────── -->
    @if ($isModerator)
    @php $modCats = \App\Repositories\TransactionRepository::MODERATION_CATEGORIES; @endphp
    <dialog class="sheet sheet--mod" id="dlg-mod" aria-labelledby="dlg-mod-title">
    <div class="card card-static sheet__card">
        <div class="card-header" style="display:flex;align-items:center;gap:0.5rem;">
            <i class="bi bi-shield-lock-fill text-warning"></i>
            <h3 class="m-0" id="dlg-mod-title">Opérations modération</h3>
            <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            <p style="font-size:0.83rem;color:var(--text-muted);margin-bottom:0.85rem;">
                Opérations réservées à la modération. Elles ne peuvent pas être modifiées ou supprimées par les utilisateurs.
                Un montant <strong>positif</strong> créditera le compte ; un montant <strong>négatif</strong> le débitera.
            </p>
            <form method="POST"
                  action="/moderation/accounts/{!! (int) $account['id'] !!}/transactions"
                  id="moderation-tx-form">
                @csrf
                <div class="form-row">
                    <div class="form-group">
                        <label for="mod-category" class="form-label">Catégorie</label>
                        <select id="mod-category" name="category" class="form-control" required>
                            <option value="">-- Choisir --</option>
                            @foreach ($modCats as $name => $emoji)
                                <option value="{{ $name }}">{{ $emoji . ' ' . $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="mod-amount" class="form-label">
                            Montant <span style="font-weight:400;font-size:0.83em;color:var(--text-muted);">(+ crédit, − débit)</span>
                        </label>
                        <div style="display:flex;align-items:center;gap:0.5rem;">
                            <input type="number" id="mod-amount" name="amount"
                                   step="0.01" required
                                   placeholder="ex. -25,00 ou 50,00"
                                  
                                   class="form-control flex-1"
                                   oninput="modTxPreview()">
                            <span style="font-size:0.85rem;color:var(--text-muted);white-space:nowrap;">{{ $account['currency'] }}</span>
                        </div>
                        <div id="mod-amount-preview" style="margin-top:0.3rem;font-size:0.82rem;display:none;"></div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group flex-1">
                        <label for="mod-comment" class="form-label">Commentaire <span class="label-hint">(facultatif)</span></label>
                        <input type="text" id="mod-comment" name="comment"
                               maxlength="255" class="form-control"
                               placeholder="Motif de l'opération">
                    </div>
                </div>
                <button type="submit" class="btn btn-warning btn-block"
                        onclick="return modTxConfirm()">
                    <i class="bi bi-shield-check"></i> Enregistrer l'opération de modération
                </button>
            </form>
        </div>
    </div>
    </dialog>
    <script>
    function modTxPreview() {
        var val = parseFloat(document.getElementById('mod-amount').value);
        var previewEl = document.getElementById('mod-amount-preview');
        var currency = '{{ $account['currency'] }}';
        if (!isNaN(val) && val !== 0) {
            var isCredit = val > 0;
            previewEl.style.display = '';
            previewEl.style.color = isCredit ? 'var(--success,#22c55e)' : 'var(--danger)';
            previewEl.innerHTML = isCredit
                ? '<i class="bi bi-arrow-up-circle-fill"></i> Crédit de <strong>' + Math.abs(val).toFixed(2).replace('.', ',') + '\u00a0' + currency + '</strong>'
                : '<i class="bi bi-arrow-down-circle-fill"></i> Débit de <strong>' + Math.abs(val).toFixed(2).replace('.', ',') + '\u00a0' + currency + '</strong>';
        } else {
            previewEl.style.display = 'none';
        }
    }
    function modTxConfirm() {
        var val = parseFloat(document.getElementById('mod-amount').value);
        var cat = document.getElementById('mod-category').value;
        if (!cat) { alert('Veuillez choisir une catégorie.'); return false; }
        if (isNaN(val) || val === 0) { alert('Le montant doit être non nul.'); return false; }
        var currency = '{{ $account['currency'] }}';
        var dir = val > 0 ? 'crédit' : 'débit';
        return confirm('Enregistrer une opération de modération (' + cat + ') : ' + dir + ' de ' + Math.abs(val).toFixed(2).replace('.', ',') + '\u00a0' + currency + ' ?');
    }
    </script>
    @endif

    <!-- Formulaire débit différé (si activé sur le compte) -->
    @if (!empty($deferredDebitEnabled))
    <dialog class="sheet" id="dlg-deferred" aria-labelledby="dlg-deferred-title">
    <div class="card card-static sheet__card">
        <div class="card-header">
            <h3 id="dlg-deferred-title"><i class="bi bi-credit-card"></i> Opération à débit différé</h3>
            <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            @if ($isFrozen)
            <div class="alert alert-frozen" style="margin-bottom:0;">
                <i class="bi bi-snow"></i>
                <strong>Compte gelé.</strong> Les opérations sortantes sont bloquées.
            </div>
            @elseif ($isDisabled && !$isModerator)
            <div class="alert alert-danger alert-row alert-row--tight">
                <i class="bi bi-slash-circle alert-icon"></i>
                <span><strong>Compte en résiliation.</strong> L'enregistrement de nouvelles opérations est désactivé.</span>
            </div>
            @else
            <p style="font-size:0.85rem;color:var(--text-muted);margin-bottom:0.8rem;">
                <i class="bi bi-info-circle"></i>
                Enregistrez une dépense par carte de crédit, un avoir{{ $isModerator ? ' ou des frais bancaires' : '' }}. L'opération sera imputée à la date de fin de période.
            </p>
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/deferred-debits" id="deferred-debit-form">
                @csrf
                @php
                    $ddKinds = \App\Repositories\DeferredDebitRepository::KINDS;
                    if (!$isModerator) { unset($ddKinds[\App\Repositories\DeferredDebitRepository::KIND_FEE]); }
                    $ddCategoriesByKind = [];
                    foreach (array_keys($ddKinds) as $k) {
                        $ddCategoriesByKind[$k] = \App\Repositories\DeferredDebitRepository::categoriesForKind($k);
                    }
                @endphp
                <div class="form-group">
                    <label for="dd-kind" class="form-label">Nature de l'opération</label>
                    <select id="dd-kind" name="kind" class="form-control">
                        @foreach ($ddKinds as $k => $kLabel)
                            <option value="{{ $k }}">{{ $kLabel }}</option>
                        @endforeach
                    </select>
                    <span class="form-hint" id="dd-kind-hint"></span>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="dd-amount" class="form-label">Montant</label>
                        <input type="number" id="dd-amount" name="amount" class="form-control"
                               inputmode="decimal" placeholder="0,00" min="0.01" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="dd-category" class="form-label">Catégorie</label>
                        <select id="dd-category" name="category" class="form-control" required>
                            <option value="">-- Choisir --</option>
                            @foreach ($ddCategoriesByKind[\App\Repositories\DeferredDebitRepository::KIND_PURCHASE] as $cat => $emoji)
                                <option value="{{ $cat }}">{!! $emoji !!} {{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <script>
                (function () {
                    var kindSelect = document.getElementById('dd-kind');
                    var catSelect  = document.getElementById('dd-category');
                    var kindHint   = document.getElementById('dd-kind-hint');
                    var submitLbl  = document.getElementById('dd-submit-label');
                    var categories = {!! json_encode($ddCategoriesByKind, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
                    var hints = {
                        purchase: 'Dépense par carte, débitée à la date de fin de période.',
                        fee: 'Frais bancaires facturés au titulaire, débités à la date de fin de période.',
                        refund: 'Avoir ou remboursement, crédité à la date de fin de période (vient en déduction de l\'encours).'
                    };
                    var labels = { purchase: 'Enregistrer le débit différé', fee: 'Facturer les frais', refund: 'Enregistrer l\'avoir' };
                    function refresh() {
                        var kind = kindSelect.value;
                        var current = catSelect.value;
                        catSelect.innerHTML = '';
                        var placeholder = document.createElement('option');
                        placeholder.value = '';
                        placeholder.textContent = '-- Choisir --';
                        catSelect.appendChild(placeholder);
                        Object.keys(categories[kind] || {}).forEach(function (cat) {
                            var opt = document.createElement('option');
                            opt.value = cat;
                            opt.textContent = categories[kind][cat] + ' ' + cat;
                            if (cat === current) opt.selected = true;
                            catSelect.appendChild(opt);
                        });
                        if (kind === 'refund' && !catSelect.value && categories.refund['Remboursement']) {
                            catSelect.value = 'Remboursement';
                        }
                        kindHint.textContent = hints[kind] || '';
                        if (submitLbl) submitLbl.textContent = labels[kind] || labels.purchase;
                        kindSelect.form.dataset.ddKind = kind;
                        kindSelect.form.dispatchEvent(new Event('dd-kind-change'));
                    }
                    kindSelect.addEventListener('change', refresh);
                    refresh();
                })();
                </script>
                <div class="form-row">
                    <div class="form-group">
                        <label for="dd-comment" class="form-label">Commentaire</label>
                        <input type="text" id="dd-comment" name="comment" class="form-control"
                               placeholder="Ex : Achat en magasin">
                    </div>
                </div>
                @php $cardRequiredSinceDisplay = date('d/m/Y', strtotime($cardRequiredSince)); @endphp
                @if (!empty($accountCards))
                <div class="form-group" id="dd-card-group">
                    <label for="dd-card" class="form-label">
                        <i class="bi bi-credit-card"></i> Carte bancaire associée
                        <span id="dd-card-required-badge" style="color:var(--danger);font-weight:600;"> *</span>
                        <span id="dd-card-optional-hint" class="text-muted" style="font-weight:400;font-size:0.85em;display:none;">(optionnel pour les opérations antérieures au {{ $cardRequiredSinceDisplay }})</span>
                    </label>
                    <select id="dd-card" name="card_id" class="form-control" required>
                        <option value="">-- Choisir une carte --</option>
                        @foreach ($accountCards as $ac)
                            @php
                            $acLabel = trim(($ac['label'] ? $ac['label'] . ' ' : '') . $ac['masked']);
                            if ($ac['monthly_limit'] !== null) {
                                $acRemaining = max(0.0, $ac['monthly_limit'] - ($ac['monthly_total'] ?? 0));
                                $acSpentFmt  = number_format($ac['monthly_total'] ?? 0, 2, ',', ' ');
                                $acLimitFmt  = number_format($ac['monthly_limit'], 2, ',', ' ');
                                $acRemainFmt = number_format($acRemaining, 2, ',', ' ');
                                $acLimitInfo = " — plafond : {$acSpentFmt} € / {$acLimitFmt} € (reste {$acRemainFmt} €)";
                            } else {
                                $acLimitInfo = '';
                            }
                            
@endphp
                            <option value="{!! (int) $ac['id'] !!}">{{ $acLabel . $acLimitInfo }}</option>
                        @endforeach
                    </select>
                    <span class="form-hint" id="dd-card-limit-hint" style="display:none;"></span>
                </div>
                @else
                <div class="alert alert-warning" id="dd-no-card-warning" style="display:none;padding:0.6rem 0.9rem;margin-bottom:0.5rem;">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Aucune carte active n'est associée à ce compte. Pour les opérations datant du <strong>{{ $cardRequiredSinceDisplay }}</strong> ou après, une carte bancaire est obligatoire.
                    <a href="/cards" style="margin-left:0.4em;">Configurer une carte</a>
                </div>
                @endif
                <div class="form-row">
                    <div class="form-group">
                        <label for="dd-operation-date" class="form-label">
                            <i class="bi bi-clock"></i> Date de l'opération
                            <span class="text-muted label-hint">(laisser vide pour maintenant)</span>
                        </label>
                        <input type="text" id="dd-operation-date" name="operation_date" class="form-control"
                               placeholder="jj/mm/aaaa hh:mm">
                    </div>
                    <div class="form-group">
                        <label for="dd-period-end" class="form-label">
                            <i class="bi bi-calendar-event"></i> Date de fin de période <span class="text-danger">*</span>
                        </label>
                        @php
                        $ddSuggest = '';
                        $ddMinDays = 5; // délai minimum (en jours) avant la date de fin de période
                        if (!empty($deferredDebitDay)) {
                            $day   = (int) $deferredDebitDay;
                            $now   = new DateTime('today');

                            // Construit une date candidate dans le mois donné (en clampant au dernier jour du mois)
                            $buildCandidate = static function (DateTime $monthRef, int $configuredDay): DateTime {
                                $lastDay   = (int) $monthRef->format('t');
                                $actualDay = min($configuredDay, $lastDay);
                                return new DateTime($monthRef->format('Y-m-') . str_pad((string) $actualDay, 2, '0', STR_PAD_LEFT));
                            };

                            // Candidate du mois en cours
                            $candidate = $buildCandidate($now, $day);
                            $daysLeft  = (int) $now->diff($candidate)->format('%r%a');

                            // Si le jour configuré est déjà passé ou trop proche, on bascule au mois suivant
                            if ($daysLeft < $ddMinDays) {
                                $nextMonth = (clone $now)->modify('first day of next month');
                                $candidate = $buildCandidate($nextMonth, $day);
                            }
                            $ddSuggest = $candidate->format('d/m/Y');
                        }
                        
@endphp
                        <input type="text" id="dd-period-end" name="period_end_date" class="form-control"
                               placeholder="jj/mm/aaaa" required
                               value="{{ $ddSuggest }}">
                        <span class="form-hint">
                            Date à laquelle l'opération sera débitée.
                            Un délai minimum de <strong>{!! (int) ($ddMinDays ?? 5) !!} jours</strong> avant cette date est requis.
                            @if ($ddSuggest)
                                <br><i class="bi bi-info-circle"></i> Pré-remplie au <strong>{!! (int) $deferredDebitDay !!}</strong> du mois
                                d'après vos <a href="/accounts/{!! (int) $account['id'] !!}/edit">préférences</a>.
                            @else
                                <br><i class="bi bi-lightbulb"></i> <a href="/accounts/{!! (int) $account['id'] !!}/edit">Définissez votre jour de débit mensuel</a> pour pré-remplir ce champ.
                            @endif
                        </span>
                    </div>
                </div>
                @if ($isModerator)
                <div class="form-group mt-05">
                    <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.88rem;cursor:pointer;">
                        <input type="checkbox" name="force_override" value="1">
                        <i class="bi bi-shield-exclamation" style="color:var(--warning);"></i>
                        Forcer l'opération même si les fonds sont insuffisants
                    </label>
                </div>
                @endif
                <button type="submit" class="btn btn-primary btn-block">
                    <i class="bi bi-credit-card"></i> <span id="dd-submit-label">Enregistrer le débit différé</span>
                </button>
            </form>
            @if (!empty($accountCards))
            <script>
            (function () {
                var cardSelect    = document.getElementById('dd-card');
                var amountInput   = document.getElementById('dd-amount');
                var opDateInput   = document.getElementById('dd-operation-date');
                var hint          = document.getElementById('dd-card-limit-hint');
                var requiredBadge = document.getElementById('dd-card-required-badge');
                var optionalHint  = document.getElementById('dd-card-optional-hint');

                // Seuil : carte obligatoire si operation_date >= cette valeur (sync TransactionController::CARD_REQUIRED_SINCE)
                var CARD_REQUIRED_SINCE = '{!! date('Y-m-d', strtotime($cardRequiredSince)) !!}';

                var cards = {!! json_encode(array_column(
                    array_filter($accountCards, fn($c) => $c['monthly_limit'] !== null),
                    null,
                    'id'
                ), JSON_UNESCAPED_UNICODE) !!};

                /**
                 * Parse une date saisie en jj/mm/aaaa (hh:mm) → objet Date ou null.
                 * Renvoie null si vide (= maintenant, toujours >= seuil).
                 */
                function parseOpDate(raw) {
                    if (!raw || !raw.trim()) return null; // vide = maintenant
                    var m = raw.trim().match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/);
                    if (!m) return null;
                    return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
                }

                function isCardRequired() {
                    // Carte facultative pour les frais et avoirs
                    var form = document.getElementById('deferred-debit-form');
                    if (form && form.dataset.ddKind && form.dataset.ddKind !== 'purchase') return false;
                    var raw = opDateInput ? opDateInput.value : '';
                    var opDate = parseOpDate(raw);
                    if (opDate === null) return true; // date vide = maintenant >= seuil
                    var parts = CARD_REQUIRED_SINCE.split('-');
                    var cutoff = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                    return opDate >= cutoff;
                }

                function updateCardRequired() {
                    if (!cardSelect) return;
                    var required = isCardRequired();
                    cardSelect.required = required;
                    if (requiredBadge) requiredBadge.style.display = required ? '' : 'none';
                    var ddFormEl = document.getElementById('deferred-debit-form');
                    var isPurchase = !ddFormEl || !ddFormEl.dataset.ddKind || ddFormEl.dataset.ddKind === 'purchase';
                    if (optionalHint)  optionalHint.style.display  = (required || !isPurchase) ? 'none' : '';
                }

                function updateHint() {
                    if (!cardSelect) return;
                    var cardId = parseInt(cardSelect.value, 10);
                    var amount = parseFloat(amountInput ? amountInput.value : 0) || 0;
                    var card   = cards[cardId];
                    var ddKind = (document.getElementById('deferred-debit-form') || {dataset: {}}).dataset.ddKind;
                    if (!card || card.monthly_limit === null || (ddKind && ddKind !== 'purchase')) {
                        hint.style.display = 'none';
                        hint.textContent   = '';
                        return;
                    }
                    var limit   = parseFloat(card.monthly_limit);
                    var already = parseFloat(card.monthly_total) || 0;
                    var after   = already + amount;
                    var remain  = Math.max(0, limit - already);
                    var fmt = function(n) {
                        return n.toLocaleString('fr-FR', {minimumFractionDigits:2, maximumFractionDigits:2}) + '\u00a0€';
                    };
                    if (after > limit) {
                        hint.style.color   = 'var(--danger)';
                        hint.innerHTML     = '<i class="bi bi-exclamation-triangle-fill"></i> Plafond dépassé : '
                            + fmt(after) + ' / ' + fmt(limit) + ' (disponible\u00a0: ' + fmt(remain) + ').';
                    } else {
                        hint.style.color   = after / limit >= 0.8 ? 'var(--warning,#f59e0b)' : 'var(--success,#22c55e)';
                        hint.innerHTML     = '<i class="bi bi-check-circle"></i> Après cette opération\u00a0: '
                            + fmt(after) + ' / ' + fmt(limit) + ' (disponible\u00a0: ' + fmt(Math.max(0, limit - after)) + ').';
                    }
                    hint.style.display = 'block';
                }

                if (cardSelect)  cardSelect.addEventListener('change', updateHint);
                if (amountInput) amountInput.addEventListener('input', updateHint);
                if (opDateInput) opDateInput.addEventListener('input', updateCardRequired);
                var ddForm = document.getElementById('deferred-debit-form');
                if (ddForm) ddForm.addEventListener('dd-kind-change', function () { updateCardRequired(); updateHint(); });

                // Initialisation au chargement
                updateCardRequired();
            })();
            </script>
            @else
            <script>
            (function () {
                // Aucune carte disponible : afficher l'avertissement si la date d'opération >= seuil
                var opDateInput = document.getElementById('dd-operation-date');
                var warning     = document.getElementById('dd-no-card-warning');
                var CARD_REQUIRED_SINCE = '{!! date('Y-m-d', strtotime($cardRequiredSince)) !!}';

                function parseOpDate(raw) {
                    if (!raw || !raw.trim()) return null;
                    var m = raw.trim().match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/);
                    if (!m) return null;
                    return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
                }

                function updateWarning() {
                    if (!warning) return;
                    var raw    = opDateInput ? opDateInput.value : '';
                    var opDate = parseOpDate(raw);
                    var parts  = CARD_REQUIRED_SINCE.split('-');
                    var cutoff = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                    var required = (opDate === null) || (opDate >= cutoff);
                    warning.style.display = required ? '' : 'none';
                }

                if (opDateInput) opDateInput.addEventListener('input', updateWarning);
                updateWarning(); // état initial
            })();
            </script>
            @endif
            @endif
        </div>
    </div>
    </dialog>
    @endif

    <!-- Partage de compte (propriétaire ou modérateur, interdit pour comptes mineurs sauf modérateur) -->
    @if ($isMinorAccount && $isOwner && !$isModerator)
    <dialog class="sheet" id="dlg-share" aria-labelledby="dlg-share-title">
    <div class="card card-static sheet__card">
        <div class="card-header">
            <h3 id="dlg-share-title"><i class="bi bi-person-plus"></i> Partager l'accès</h3>
            <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            <div class="alert alert-warning" style="margin:0;display:flex;align-items:center;gap:0.6rem;">
                <i class="bi bi-lock-fill" style="font-size:1.2rem;"></i>
                <span>Le partage d'accès est <strong>interdit</strong> pour les comptes mineurs.
                Seul un <strong>modérateur</strong> peut accorder des accès exceptionnels.</span>
            </div>
        </div>
    </div>
    </dialog>
    @elseif ($isOwner || $isModerator)
    <dialog class="sheet" id="dlg-share" aria-labelledby="dlg-share-title">
    <div class="card card-static sheet__card">
        <div class="card-header">
            <h3 id="dlg-share-title"><i class="bi bi-person-plus"></i> Partager l'accès</h3>
            <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            @if ($isModerator && !$isOwner)
            <div class="alert alert-info" style="margin-bottom:1rem;display:flex;align-items:center;gap:0.5rem;">
                <i class="bi bi-shield-check"></i>
                <span>Vous gérez ce compte en tant que <strong>modérateur</strong>.</span>
            </div>
            @endif
            @if (!$isModerator && \App\Repositories\AccountRepository::isAdultOnlyAccount($account))
            <div class="alert alert-warning" style="margin-bottom:1rem;display:flex;align-items:center;gap:0.5rem;">
                <i class="bi bi-person-x-fill" style="flex-shrink:0;font-size:1.1rem;"></i>
                <span>Ce type de compte (<strong>{{ \App\Repositories\AccountRepository::TYPES[$account['type']]['label'] ?? $account['type'] }}</strong>)
                est <strong>réservé aux majeurs</strong>. L'ajout d'un utilisateur mineur sera
                automatiquement refusé. Seul un <strong>modérateur</strong> peut accorder une dérogation.</span>
            </div>
            @endif
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/access">
                @csrf
                <div class="form-group">
                    <label for="email" class="form-label">Email de l'utilisateur</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="utilisateur@email.com" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="access_type" class="form-label">Type d'accès</label>
                        <select id="access_type" name="access_type" class="form-control" onchange="toggleExpires(this)">
                            <option value="permanent">Permanent</option>
                            <option value="temporary">Temporaire</option>
                        </select>
                    </div>
                    <div class="form-group" id="expires_group" style="display:none">
                        <label for="expires_at" class="form-label">Expire le</label>
                        <input type="datetime-local" id="expires_at" name="expires_at" class="form-control">
                    </div>
                </div>
                <button type="submit" class="btn btn-success btn-block">
                    <i class="bi bi-share"></i> Donner accès
                </button>
            </form>

            @if (!empty($accesses))
                <hr style="margin: 1.25rem 0; border-color: var(--gray-light);">
                <h4>Accès en cours</h4>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Utilisateur</th>
                                <th>Type</th>
                                <th>Expiration</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($accesses as $access)
                                <tr>
                                    <td>{{ $access['username'] }}</td>
                                    <td>
                                        <span class="badge {!! $access['type'] === 'permanent' ? 'badge-primary' : 'badge-warning' !!}">
                                            {!! $access['type'] === 'permanent' ? 'Permanent' : 'Temporaire' !!}
                                        </span>
                                    </td>
                                    <td>
                                        @if (!empty($access['expires_at']))
                                            {!! date('d/m/Y H:i', strtotime($access['expires_at'])) !!}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        <form class="d-inline" method="POST" action="/accounts/{!! (int) $account['id'] !!}/access/{!! (int) $access['user_id'] !!}/revoke"
                                             >
                                            @csrf
                                            <button type="submit" class="btn btn-danger btn-sm"
                                                    onclick="return confirm('Révoquer cet accès ?')">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
    </dialog>
    @endif

    <!-- Responsables légaux (compte mineur) -->
    @if ($isMinorAccount)
    <div class="card mb-2" style="border-left:4px solid #f59e0b;">
        <div class="card-header" style="display:flex;align-items:center;gap:0.6rem;">
            <h3 class="m-0"><i class="bi bi-person-lock" style="color:#f59e0b;"></i> Responsables légaux</h3>
            <span class="badge" style="background:#f59e0b;color:#fff;">Compte mineur</span>
        </div>
        <div class="card-body">
            @if (empty($guardians))
                <div class="alert alert-warning" style="margin:0;font-size:0.88rem;">
                    <i class="bi bi-exclamation-triangle"></i>
                    Aucun responsable légal désigné pour ce compte.
                    @if ($isModerator)
                        <a href="/moderation/guardianships" style="margin-left:0.4rem;">
                            <i class="bi bi-person-plus"></i> Ajouter un tuteur
                        </a>
                    @endif
                </div>
            @else
                <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    @foreach ($guardians as $guardian)
                    <div style="display:flex;align-items:center;gap:0.6rem;padding:0.5rem 0.75rem;
                                background:rgba(245,158,11,0.06);border-radius:var(--border-radius,6px);">
                        <i class="bi bi-person-check-fill" style="color:#f59e0b;font-size:1.1rem;"></i>
                        <span class="font-bold">{{ $guardian['username'] }}</span>
                        <span class="badge badge-secondary text-small">Responsable légal</span>
                    </div>
                    @endforeach
                </div>
                <div style="margin-top:0.75rem;font-size:0.78rem;color:var(--text-muted);">
                    <i class="bi bi-info-circle"></i>
                    La procuration expire automatiquement à la majorité du titulaire.
                </div>
                @if ($isModerator)
                <div style="margin-top:0.6rem;">
                    <a href="/moderation/guardianships" class="btn btn-outline btn-sm">
                        <i class="bi bi-pencil"></i> Gérer les tutelles
                    </a>
                </div>
                @endif
            @endif
        </div>
    </div>
    @endif
