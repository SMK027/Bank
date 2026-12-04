{{-- Options de récurrence partagées par les onglets « personnel » (p) et « modération » (m). --}}
@php $f = $f ?? 'p'; @endphp
<div style="display:flex; gap:0.75rem; flex-wrap:wrap; margin-top:0.6rem;">
    <div style="min-width:170px;">
        <label for="recurrence_mode-{{ $f }}" class="form-label" style="font-size:0.85rem; color:var(--text-muted);">
            <i class="bi bi-arrow-repeat"></i> Périodicité
        </label>
        <select id="recurrence_mode-{{ $f }}" name="recurrence_mode" class="form-control js-recurrence-mode" data-form="{{ $f }}">
            <option value="interval">Tous les N jours</option>
            <option value="monthly">Jour fixe chaque mois</option>
        </select>
    </div>
    <div id="execution_day-wrap-{{ $f }}" style="width:150px; display:none;">
        <label for="execution_day-{{ $f }}" class="form-label" style="font-size:0.85rem; color:var(--text-muted);">
            <i class="bi bi-calendar-date"></i> Jour du mois
        </label>
        <input type="number" id="execution_day-{{ $f }}" name="execution_day" class="form-control" min="1" max="31" step="1" placeholder="1 à 31">
    </div>
</div>
<div id="execution_day-hint-{{ $f }}" style="display:none; font-size:0.78rem; color:var(--text-muted); margin-top:0.3rem;">
    Le premier virement part le jour choisi à partir de la date indiquée, à la même heure. Pour un jour absent du mois (29, 30, 31), il part le dernier jour du mois.
</div>

<details style="margin-top:0.75rem;">
    <summary style="cursor:pointer; font-size:0.85rem; font-weight:600;">
        <i class="bi bi-stop-circle"></i> Conditions de fin <span style="font-weight:400; color:var(--text-muted);">— facultatives, la première atteinte révoque le virement</span>
    </summary>
    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:0.75rem; margin-top:0.6rem;">
        <div>
            <label for="max_occurrences-{{ $f }}" class="form-label" style="font-size:0.82rem; color:var(--text-muted);">Nombre d'occurrences</label>
            <input type="number" id="max_occurrences-{{ $f }}" name="max_occurrences" class="form-control" min="1" step="1" placeholder="Ex : 12">
        </div>
        <div>
            <label for="end_date-{{ $f }}" class="form-label" style="font-size:0.82rem; color:var(--text-muted);">Date de fin</label>
            <input type="date" id="end_date-{{ $f }}" name="end_date" class="form-control" min="{{ date('Y-m-d') }}">
        </div>
        <div>
            <label for="target_balance-{{ $f }}" class="form-label" style="font-size:0.82rem; color:var(--text-muted);">Solde cible du destinataire</label>
            <input type="number" id="target_balance-{{ $f }}" name="target_balance" class="form-control" step="0.01" placeholder="Arrêt une fois atteint">
        </div>
        <div>
            <label for="min_source_balance-{{ $f }}" class="form-label" style="font-size:0.82rem; color:var(--text-muted);">Solde plancher de l'émetteur</label>
            <input type="number" id="min_source_balance-{{ $f }}" name="min_source_balance" class="form-control" step="0.01" placeholder="Arrêt si franchi">
        </div>
    </div>
</details>
