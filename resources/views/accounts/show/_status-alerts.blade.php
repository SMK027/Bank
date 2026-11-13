@if ($isFrozen)
<div class="alert alert-frozen" style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
    <i class="bi bi-snow" style="font-size:1.4rem;"></i>
    <div>
        <strong>Compte gelé.</strong>
        Les opérations sortantes et les virements débiteurs sont bloqués.
        Ce compte peut encore recevoir des versements.
        @if (!empty($account['frozen_reason']))
            <br><span style="font-size:0.85em;"><i class="bi bi-chat-left-text"></i> <strong>Motif :</strong> {{ $account['frozen_reason'] }}</span>
        @endif
        @if (!empty($account['frozen_until']))
            <br><span style="font-size:0.85em;"><i class="bi bi-clock"></i> Dégel automatique prévu le
                <strong>{{ (new DateTime($account['frozen_until']))->format('d/m/Y à H\hi') }}</strong>.
            </span>
        @endif
    </div>
</div>
@endif

@if ($isDisabled)
<div class="alert alert-danger" style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
    <i class="bi bi-slash-circle" style="font-size:1.4rem;"></i>
    <div>
        <strong>Compte en cours de résiliation.</strong>
        Désactivé le {!! date('d/m/Y', strtotime($account['disabled_at'] ?? '')) !!}.
        Aucune nouvelle opération ne peut être enregistrée. Les virements sortants sont bloqués.
        La réception de virements reste possible. Ce compte sera définitivement supprimé à la fin du mois.
        @if (($account['type'] ?? '') === 'event')
            <span style="margin-left:0.75rem;font-style:italic;">Les comptes événementiels ne peuvent pas être réactivés.</span>
        @elseif ($isOwner && !$isModerator)
        <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/enable" style="display:inline;margin-left:0.75rem;">
            @csrf
            <button type="submit" class="btn btn-success btn-sm"
                    onclick="return confirm('Annuler la résiliation et réactiver ce compte ?')">
                <i class="bi bi-arrow-counterclockwise"></i> Annuler la résiliation
            </button>
        </form>
        @endif
    </div>
</div>
@endif

@if (!empty($eventBlockedReason))
<div class="alert alert-danger" style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
    <i class="bi bi-calendar-x" style="font-size:1.4rem;"></i>
    <div>
        <strong>Compte événementiel hors période.</strong>
        {{ $eventBlockedReason }}
    </div>
</div>
@endif
