@if ($isOwner || $isModerator)
<!-- Zone résiliation du compte -->
<div class="card mt-2" style="border: 1px solid var(--danger);">
    <div class="card-body">
        @if ($isDisabled)
        <div class="d-flex justify-between align-center flex-wrap gap-1">
            <div>
                <h4 style="margin:0;color:var(--danger)"><i class="bi bi-slash-circle"></i> Compte en cours de résiliation</h4>
                <p class="text-small text-muted" style="margin:0">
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
                <h4 class="text-danger" style="margin:0">Désactiver ce compte</h4>
                <p class="text-small text-muted" style="margin:0">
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
        @endif
    </div>
</div>
@endif

<script>
function toggleExpires(select) {
    document.getElementById('expires_group').style.display = select.value === 'temporary' ? '' : 'none';
}
</script>
