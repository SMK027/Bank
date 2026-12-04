@if ($isOwner || $isModerator)
<!-- Zone résiliation du compte -->
<div class="card mt-2" style="border: 1px solid var(--danger);">
    <div class="card-body">
        @if ($isDisabled)
        <div class="d-flex justify-between align-center flex-wrap gap-1">
            <div>
                <h4 style="margin:0;color:var(--danger)"><i class="bi bi-slash-circle"></i> Compte en cours de résiliation</h4>
                <p class="text-small text-muted m-0">
                    Désactivé le {!! date('d/m/Y à H:i', strtotime($account['disabled_at'] ?? '')) !!}.
                    Ce compte sera définitivement supprimé à la fin du mois.
                    @if (($account['type'] ?? '') === 'event')
                        Les comptes événementiels ne peuvent pas être réactivés.
                    @endif
                </p>
            </div>
            @if (($account['type'] ?? '') !== 'event')
            <form method="POST" action="/{!! $isModerator ? 'moderation/' : '' !!}accounts/{!! (int) $account['id'] !!}/enable">
                @csrf
                <button type="submit" class="btn btn-success btn-sm"
                        onclick="return confirm('Annuler la résiliation et réactiver ce compte ?')">
                    <i class="bi bi-arrow-counterclockwise"></i> Annuler la résiliation
                </button>
            </form>
            @endif
        </div>
        @else
        <div class="d-flex justify-between align-center flex-wrap gap-1">
            <div>
                <h4 class="text-danger m-0">Désactiver ce compte</h4>
                <p class="text-small text-muted m-0">
                    Le compte sera définitivement supprimé à la fin du mois calendaire.
                    Les prélèvements en cours restent effectifs jusqu'à la fin du mois.
                </p>
            </div>
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/disable">
                @csrf
                <button type="submit" class="btn btn-danger btn-sm"
                        onclick="return confirm('Désactiver ce compte ? Il sera définitivement supprimé à la fin du mois. Cette action peut être annulée avant la fin du mois.')">
                    <i class="bi bi-slash-circle"></i> Désactiver
                </button>
            </form>
        </div>

        <!-- Résiliation programmée -->
        <div style="border-top:1px solid var(--border-color);margin-top:0.85rem;padding-top:0.85rem;">
            @if (!empty($account['scheduled_disable_at']))
            @php $__sd = new DateTimeImmutable($account['scheduled_disable_at']); @endphp
            <div class="d-flex justify-between align-center flex-wrap gap-1">
                <div>
                    <h4 class="m-0" style="color:var(--warning,#f59e0b)"><i class="bi bi-calendar-x"></i> Résiliation programmée</h4>
                    <p class="text-small text-muted m-0">
                        Le compte sera désactivé le <strong>{{ $__sd->format('d/m/Y') }}</strong>
                        puis supprimé définitivement le {{ $__sd->modify('first day of next month')->format('d/m/Y') }}.
                        Il reste pleinement utilisable d'ici là. La désactivation sera reportée tant que le solde
                        est négatif ou que des débits différés sont en attente.
                    </p>
                </div>
                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/unschedule-disable">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('Annuler la résiliation programmée ?')">
                        <i class="bi bi-x-lg"></i> Annuler la programmation
                    </button>
                </form>
            </div>
            @else
            <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/schedule-disable"
                  class="d-flex justify-between align-center flex-wrap gap-1"
                  onsubmit="return confirm('Programmer la résiliation de ce compte à cette date ?')">
                @csrf
                <div>
                    <h4 class="m-0">Programmer la résiliation</h4>
                    <p class="text-small text-muted m-0">
                        Choisissez une date, même dans plusieurs mois : le compte sera désactivé ce jour-là, puis supprimé au 1er du mois suivant.
                    </p>
                </div>
                <div style="display:flex;gap:0.5rem;align-items:center;">
                    <input type="date" name="scheduled_disable_at" class="form-control" required
                           min="{{ date('Y-m-d', strtotime('+1 day')) }}" max="{{ date('Y-m-d', strtotime('+5 years')) }}"
                           style="width:auto;font-size:0.85rem;padding:0.3rem 0.5rem;height:auto;">
                    <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);border-color:var(--danger)">
                        <i class="bi bi-calendar-x"></i> Programmer
                    </button>
                </div>
            </form>
            @endif
        </div>
        @endif
    </div>
</div>
@endif

<script>
function toggleExpires(select) {
    document.getElementById('expires_group').style.display = select.value === 'temporary' ? '' : 'none';
}
</script>
