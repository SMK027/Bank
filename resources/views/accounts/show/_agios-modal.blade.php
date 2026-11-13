<!-- ── Modal Agios ────────────────────────────────────────────── -->
@if ($isModerator)
<div id="agiosModalOverlay" class="agios-modal-overlay">
    <div class="agios-modal">
        <div class="agios-modal__header">
            <h3 class="agios-modal__title">
                <i class="bi bi-bank2"></i>
                Prélever des agios
            </h3>
            <button type="button" onclick="closeAgiosModal()" class="agios-modal__close" title="Fermer">&times;</button>
        </div>

        @if (!$isOverdraftExceed)
        <div class="alert alert-warning" style="font-size:0.84rem;margin-bottom:1rem;">
            <i class="bi bi-exclamation-triangle"></i>
            <strong>Solde actuellement régularisé</strong> — le découvert a été compensé
            (solde&nbsp;: <strong>{!! number_format($balance, 2, ',', ' ') !!} {{ $account['currency'] }}</strong>).
            Vous pouvez tout de même prélever des agios en raison d'un dépassement antérieur.
        </div>
        @else
        <div class="alert alert-danger" style="font-size:0.84rem;margin-bottom:1rem;">
            <i class="bi bi-exclamation-triangle-fill"></i>
            Solde actuel&nbsp;: <strong>{!! number_format($balance, 2, ',', ' ') !!} {{ $account['currency'] }}</strong>.
            @if ($typeAllowsOd && (float)($account['overdraft'] ?? 0) > 0)
                Découvert autorisé&nbsp;: <strong>{!! number_format((float)$account['overdraft'], 2, ',', ' ') !!} {{ $account['currency'] }}</strong>.
                Dépassement actif&nbsp;: <strong>{!! number_format(abs($balance + (float)$account['overdraft']), 2, ',', ' ') !!} {{ $account['currency'] }}</strong>.
            @else
                Aucun découvert autorisé. Dépassement actif&nbsp;: <strong>{!! number_format(abs($balance), 2, ',', ' ') !!} {{ $account['currency'] }}</strong>.
            @endif
        </div>
        @endif

        @php $currentOverdraft = round(max(0.0, $overdraftLimit - $balance), 2); @endphp
        <form method="POST" action="/moderation/accounts/{!! (int) $account['id'] !!}/charge-agios" id="agiosModalForm">
            @csrf
            <input type="hidden" name="taeg_rate"    id="agiosHiddenRate"    value="">
            <input type="hidden" name="taeg_capital" id="agiosHiddenCapital" value="">
            <input type="hidden" name="taeg_days"    id="agiosHiddenDays"    value="">

            <!-- Toggle Manuel / TAEG -->
            <div class="agios-mode-toggle">
                <button type="button" id="agiosBtnManuel" onclick="agiosSwitchMode('manuel')"
                        class="agios-mode-toggle__btn active">
                    <i class="bi bi-pencil"></i> Manuel
                </button>
                <button type="button" id="agiosBtnTaeg" onclick="agiosSwitchMode('taeg')"
                        class="agios-mode-toggle__btn">
                    <i class="bi bi-calculator"></i> Par TAEG
                </button>
            </div>

            <!-- Panel Manuel -->
            <div id="agiosPanelManuel" class="agios-panel">
                <label style="display:block;font-size:0.83rem;font-weight:600;margin-bottom:0.35rem;">
                    Montant des agios <span style="color:var(--danger)">*</span>
                </label>
                <div class="agios-amount-row">
                    <input type="number" name="amount" id="agiosAmount"
                           min="0.01" step="0.01" required placeholder="0.00">
                    <span class="agios-currency-tag">{{ $account['currency'] }}</span>
                </div>
            </div>

            <!-- Panel TAEG -->
            <div id="agiosPanelTaeg" class="agios-panel" style="display:none;">
                <div class="agios-taeg-grid">
                    <div class="agios-field">
                        <label>TAEG&nbsp;(%)</label>
                        <input type="number" id="agiosTaegRate" min="0.01" step="0.01"
                               placeholder="ex.&nbsp;15.00" oninput="agiosCalcTaeg()">
                    </div>
                    <div class="agios-field">
                        <label>Capital&nbsp;({{ $account['currency'] }})</label>
                        <input type="number" id="agiosTaegCapital" min="0.01" step="0.01"
                               value="{!! $currentOverdraft > 0 ? $currentOverdraft : '' !!}"
                               placeholder="0.00" oninput="agiosCalcTaeg()">
                    </div>
                    <div class="agios-field">
                        <label>Durée&nbsp;(jours)</label>
                        <input type="number" id="agiosTaegDays" min="1" step="1"
                               placeholder="ex.&nbsp;30" oninput="agiosCalcTaeg()">
                    </div>
                </div>
                <div class="agios-formula-hint">
                    Formule&nbsp;: Capital &times; TAEG&nbsp;% &divide; 100 &times; Jours &divide; 365
                </div>
                <div class="agios-result-box">
                    <span>Agios calculés</span>
                    <span class="agios-result-box__value" id="agiosTaegResult">—</span>
                </div>
            </div>

            <!-- Commentaire (commun aux deux modes) -->
            <div class="agios-comment-field" style="margin-top:1rem;">
                <label>Commentaire <span style="font-weight:400;color:var(--text-muted)">(facultatif)</span></label>
                <input type="text" name="comment" maxlength="255"
                       placeholder="Agios — dépassement du découvert autorisé">
            </div>

            <div class="agios-form-footer">
                <button type="button" onclick="closeAgiosModal()" class="btn btn-outline btn-sm">Annuler</button>
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="bi bi-exclamation-triangle-fill"></i> Confirmer le prélèvement
                </button>
            </div>
        </form>
    </div>
</div>
<script>
function agiosSwitchMode(mode) {
    var isManuel = mode === 'manuel';
    document.getElementById('agiosPanelManuel').style.display = isManuel ? '' : 'none';
    document.getElementById('agiosPanelTaeg').style.display   = isManuel ? 'none' : '';
    document.getElementById('agiosBtnManuel').classList.toggle('active', isManuel);
    document.getElementById('agiosBtnTaeg').classList.toggle('active', !isManuel);
    var amt = document.getElementById('agiosAmount');
    amt.required = isManuel;
    if (isManuel) {
        document.getElementById('agiosHiddenRate').value    = '';
        document.getElementById('agiosHiddenCapital').value = '';
        document.getElementById('agiosHiddenDays').value    = '';
    } else {
        agiosCalcTaeg();
    }
}
function agiosCalcTaeg() {
    var rate    = parseFloat(document.getElementById('agiosTaegRate').value);
    var capital = parseFloat(document.getElementById('agiosTaegCapital').value);
    var days    = parseFloat(document.getElementById('agiosTaegDays').value);
    var resultEl = document.getElementById('agiosTaegResult');
    var amt      = document.getElementById('agiosAmount');
    if (rate > 0 && capital > 0 && days > 0) {
        var amount = Math.round(capital * (rate / 100) * (days / 365) * 100) / 100;
        resultEl.textContent = amount.toFixed(2).replace('.', ',') + '\u00a0{{ $account['currency'] }}';
        resultEl.classList.add('ready');
        amt.value = amount;
        document.getElementById('agiosHiddenRate').value    = rate;
        document.getElementById('agiosHiddenCapital').value = capital;
        document.getElementById('agiosHiddenDays').value    = days;
    } else {
        resultEl.textContent = '—';
        resultEl.classList.remove('ready');
        amt.value = '';
        document.getElementById('agiosHiddenRate').value    = '';
        document.getElementById('agiosHiddenCapital').value = '';
        document.getElementById('agiosHiddenDays').value    = '';
    }
}
document.getElementById('agiosModalForm').addEventListener('submit', function (e) {
    var amount = parseFloat(document.getElementById('agiosAmount').value);
    if (!amount || amount <= 0) {
        e.preventDefault();
        alert('Veuillez saisir un montant ou renseigner les trois champs TAEG.');
    }
});
function openAgiosModal() {
    var overlay = document.getElementById('agiosModalOverlay');
    overlay.classList.add('open');
    agiosSwitchMode('manuel');
    var inp = document.getElementById('agiosAmount');
    if (inp) { inp.value = ''; inp.focus(); }
}
function closeAgiosModal() {
    document.getElementById('agiosModalOverlay').classList.remove('open');
}
document.getElementById('agiosModalOverlay').addEventListener('click', function (e) {
    if (e.target === this) closeAgiosModal();
});
</script>
@endif
