@if (!empty($savingsGoal) && ($isOwner || $isModerator))
    @php $__g = $savingsGoal['goal']; @endphp
    <dialog class="sheet" id="dlg-goal" aria-labelledby="dlg-goal-title">
        <div class="card card-static sheet__card">
            <div class="card-header">
                <h3 id="dlg-goal-title"><i class="bi bi-flag" aria-hidden="true"></i> Objectif d'épargne</h3>
                <button type="button" class="sheet__close" data-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="card-body">
                <form method="POST" action="/accounts/{{ (int) $account['id'] }}/goal">
                    @csrf
                    <div class="form-group">
                        <label for="goal-name" class="form-label">Nom de l'objectif</label>
                        <input type="text" id="goal-name" name="name" class="form-control" maxlength="80" required
                               value="{{ $__g['name'] ?? '' }}" placeholder="Ex : Vacances d'été">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="goal-amount" class="form-label">Montant cible ({{ $account['currency'] }})</label>
                            <input type="number" id="goal-amount" name="target_amount" class="form-control" min="0.01" step="0.01" inputmode="decimal" required
                                   value="{{ isset($__g['target_amount']) ? (float) $__g['target_amount'] : '' }}">
                        </div>
                        <div class="form-group">
                            <label for="goal-date" class="form-label">Date cible <span class="label-hint">(facultatif)</span></label>
                            <input type="date" id="goal-date" name="target_date" class="form-control" min="{{ date('Y-m-d') }}"
                                   value="{{ $__g['target_date'] ?? '' }}">
                        </div>
                    </div>
                    <p class="text-muted text-small">Avec une date cible, l'application calcule le montant mensuel à épargner et propose de le programmer.</p>
                    <button type="submit" class="btn btn-primary btn-block"><i class="bi bi-check-lg" aria-hidden="true"></i> Enregistrer</button>
                </form>
                @if ($__g)
                    <form method="POST" action="/accounts/{{ (int) $account['id'] }}/goal/delete" class="mt-075" onsubmit="return confirm('Supprimer l\'objectif « {{ addslashes($__g['name']) }} » ?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-block"><i class="bi bi-trash" aria-hidden="true"></i> Supprimer l'objectif</button>
                    </form>
                @endif
            </div>
        </div>
    </dialog>
@endif
