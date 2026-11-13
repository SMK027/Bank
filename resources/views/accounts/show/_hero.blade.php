<section class="acct-hero acct-hero--{{ $__type ?: 'standard' }} {{ $isFrozen ? 'is-frozen' : '' }} {{ $isDisabled ? 'is-disabled' : '' }}" aria-labelledby="acct-title">
    <div class="acct-hero__top">
        <a href="{{ $isModerator && !$isOwner ? '/moderation' : '/dashboard' }}" class="acct-back">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $isModerator && !$isOwner ? 'Modération' : 'Mes comptes' }}
        </a>
        <div class="acct-hero__badges">
            @if (!empty($account['internal']))
                <span class="badge badge-internal" title="Compte interne de modération (test) — non partageable"><i class="bi bi-tools" aria-hidden="true"></i> Interne</span>
            @endif
            @if ($isFrozen)
                <span class="badge badge-frozen"><i class="bi bi-snow" aria-hidden="true"></i> Gelé</span>
            @endif
            @if ($isDisabled)
                <span class="badge badge-closing"><i class="bi bi-slash-circle" aria-hidden="true"></i> En résiliation</span>
            @endif
            @if (!empty($account['hidden_from_owner']))
                <span class="badge badge-neutral" title="Ce compte est masqué pour son propriétaire"><i class="bi bi-eye-slash" aria-hidden="true"></i> Masqué</span>
            @endif
            @if ($isGuardian)
                <span class="badge badge-warning"><i class="bi bi-person-lock" aria-hidden="true"></i> Responsable légal</span>
            @endif
            @if ($isModerator && !$isOwner)
                <span class="badge badge-mod"><i class="bi bi-shield-check" aria-hidden="true"></i> Vue modérateur</span>
            @endif
        </div>
    </div>

    <div class="acct-hero__identity">
        <span class="acct-hero__icon" aria-hidden="true"><i class="bi {{ $__typeIcon }}"></i></span>
        <div class="acct-hero__name">
            <h1 id="acct-title">{{ $account['name'] }}</h1>
            <p>
                {{ $__typeLabel }} · {{ $__cur }}
                @if (!$isOwner)
                    · {{ $isGuardian ? 'Compte de' : ($isModerator ? 'Propriétaire :' : 'Partagé par') }} <strong>{{ $owner['username'] ?? 'Inconnu' }}</strong>
                @endif
                @if ($__type === 'event')
                    · <span class="acct-hero__event"><i class="bi bi-calendar-x" aria-hidden="true"></i>
                        Fin : <strong>{{ !empty($account['event_end_at']) ? (new DateTime($account['event_end_at']))->format('d/m/Y à H\hi') : 'non définie' }}</strong>, non reconductible</span>
                @endif
            </p>
        </div>
    </div>

    <div class="acct-hero__balance">
        <div>
            <div class="acct-hero__label">Solde actuel</div>
            <div class="acct-hero__amount {{ $balance < 0 ? 'is-negative' : '' }}">
                {!! fmt_amount_smart($balance) !!}<span class="acct-hero__cur">{{ $__cur }}</span>
            </div>
        </div>
        @if ($hasPending)
            <div class="acct-hero__future" title="Solde après exécution des opérations programmées">
                <i class="bi bi-clock" aria-hidden="true"></i>
                <span>À venir</span>
                <strong class="{{ $futureBalance < 0 ? 'is-negative' : '' }}">{!! fmt_amount_smart($futureBalance) !!} {{ $__cur }}</strong>
                @php $__delta = $futureBalance - $balance; @endphp
                @if (abs($__delta) > 0.001)<small>({{ $__delta > 0 ? '+' : '−' }}{{ number_format(abs($__delta), 2, ',', ' ') }})</small>@endif
            </div>
        @endif
    </div>

    @if ($balance < 0)
        <div class="acct-hero__gauge" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $_ratio }}"
             aria-label="{{ $_od > 0 ? 'Découvert utilisé' : 'Solde négatif sans découvert autorisé' }}">
            <div class="acct-hero__gauge-head">
                <span><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    {{ $_od > 0 ? 'Découvert utilisé' : 'Solde négatif — aucun découvert autorisé' }}</span>
                <strong>{{ $_ratio }} %</strong>
            </div>
            <div class="overdraft-gauge-track"><div class="overdraft-gauge-fill {{ $_fillClass }}" style="width: {{ $_ratio }}%"></div></div>
            @if ($_od > 0)
                <div class="acct-hero__gauge-foot">
                    <span>{!! fmt_amount_smart(abs($balance)) !!} {{ $__cur }} utilisés</span>
                    <span>Limite {!! fmt_amount_smart($_od) !!} {{ $__cur }}</span>
                </div>
            @endif
        </div>
    @endif

    <dl class="acct-metrics">
        <div class="acct-metric">
            <dt><i class="bi bi-arrow-down-left" aria-hidden="true"></i> Entrées</dt>
            <dd class="text-success">{!! $totalIncome > 0 ? '+' : '' !!}{!! fmt_amount_smart($totalIncome) !!}</dd>
            @if ($hasPending && $totalIncomeFuture > $totalIncome)<small>{!! fmt_amount_smart($totalIncomeFuture) !!} avec l'à-venir</small>@endif
        </div>
        <div class="acct-metric">
            <dt><i class="bi bi-arrow-up-right" aria-hidden="true"></i> Dépenses</dt>
            <dd class="text-danger">{!! $totalExpense > 0 ? '−' : '' !!}{!! fmt_amount_smart($totalExpense) !!}</dd>
            @if ($hasPending && $totalExpenseFuture > $totalExpense)<small>{!! fmt_amount_smart($totalExpenseFuture) !!} avec l'à-venir</small>@endif
        </div>
        @if ($_od > 0)
            <div class="acct-metric">
                <dt><i class="bi bi-shield-check" aria-hidden="true"></i> Découvert autorisé</dt>
                <dd>{!! fmt_amount_smart($_od) !!}</dd>
            </div>
        @endif
        @if ($__showCap)
            <div class="acct-metric">
                <dt><i class="bi bi-bar-chart-steps" aria-hidden="true"></i> Plafond d'épargne</dt>
                <dd>{!! fmt_amount_smart((float) $account['cap']) !!}</dd>
                <small>{{ (int) min(100, round(max(0, $balance) / (float) $account['cap'] * 100)) }} % atteint</small>
            </div>
        @endif
        @if ($accruedInterest !== null)
            <div class="acct-metric" title="Intérêts calculés au prorata temporis depuis le 1er janvier. Remis à zéro chaque 1er janvier.">
                <dt><i class="bi bi-graph-up-arrow" aria-hidden="true"></i> Intérêts {{ date('Y') }}</dt>
                <dd class="text-success">+{!! fmt_amount_smart($accruedInterest) !!}</dd>
                <small>Taux {{ number_format((float) $account['interest_rate'] * 100, 2, ',', ' ') }} %</small>
            </div>
        @endif
        @if (!empty($account['balance_alert_threshold']))
            <div class="acct-metric">
                <dt><i class="bi bi-bell" aria-hidden="true"></i> Seuil d'alerte</dt>
                <dd>{!! fmt_amount_smart((float) $account['balance_alert_threshold']) !!}</dd>
            </div>
        @endif
    </dl>

    @if (!empty($savingsGoal))
        @php [$__goal, $__gp] = [$savingsGoal['goal'], $savingsGoal['progress']]; @endphp
        @if ($__goal)
            <div class="acct-goal">
                <div class="acct-goal__head">
                    <span><i class="bi bi-flag" aria-hidden="true"></i> Objectif · <strong>{{ $__goal['name'] }}</strong></span>
                    <span>{!! fmt_amount_smart($__gp['saved']) !!} / {!! fmt_amount_smart((float) $__goal['target_amount']) !!} {{ $__cur }}</span>
                </div>
                <div class="acct-goal__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $__gp['pct'] }}"
                     aria-label="Progression de l'objectif {{ $__goal['name'] }}">
                    <div class="acct-goal__fill" style="width: {{ $__gp['pct'] }}%"></div>
                </div>
                <div class="acct-goal__foot">
                    @if ($__gp['reached'])
                        <span><i class="bi bi-trophy" aria-hidden="true"></i> Objectif atteint, bravo !</span>
                    @else
                        <span>{{ $__gp['pct'] }} % · reste {!! fmt_amount_smart($__gp['remaining']) !!} {{ $__cur }}
                            @if (!empty($__goal['target_date']))
                                avant le {{ date('d/m/Y', strtotime($__goal['target_date'])) }}
                                @if ($__gp['monthly_needed']) — soit {!! fmt_amount_smart($__gp['monthly_needed']) !!} {{ $__cur }} / mois @endif
                            @endif
                        </span>
                        @if ($isOwner && $__gp['monthly_needed'])
                            <a class="acct-goal__cta" href="/transfers/create?to={{ $__accId }}&amount={{ $__gp['monthly_needed'] }}&recurring=30&motif={{ urlencode('Objectif ' . $__goal['name']) }}">
                                <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Programmer {!! fmt_amount_smart($__gp['monthly_needed']) !!} {{ $__cur }} / mois
                            </a>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    @endif

    <div class="acct-actions">
        <button type="button" class="acct-action acct-action--primary" data-dialog-open="dlg-tx" aria-haspopup="dialog">
            <i class="bi bi-plus-lg" aria-hidden="true"></i><span>{{ $__type === 'vault' ? 'Opération de caisse' : 'Opération' }}</span>
        </button>
        @if (!empty($deferredDebitEnabled))
            <button type="button" class="acct-action" data-dialog-open="dlg-deferred" aria-haspopup="dialog">
                <i class="bi bi-credit-card" aria-hidden="true"></i><span>Débit différé</span>
            </button>
        @endif
        @if ($isOwner || $isModerator)
            <button type="button" class="acct-action" data-dialog-open="dlg-share" aria-haspopup="dialog">
                <i class="bi bi-person-plus" aria-hidden="true"></i><span>Partager</span>
            </button>
        @endif
        @if (!empty($savingsGoal) && ($isOwner || $isModerator))
            <button type="button" class="acct-action" data-dialog-open="dlg-goal" aria-haspopup="dialog">
                <i class="bi bi-flag" aria-hidden="true"></i><span>{{ $savingsGoal['goal'] ? 'Objectif' : 'Fixer un objectif' }}</span>
            </button>
        @endif
        <a href="/accounts/{{ $__accId }}/statement" class="acct-action" title="Générer un relevé PDF">
            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>Relevé</span>
        </a>
        <a href="#recurring-transfers" class="acct-action" title="Virements permanents">
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>Permanents</span>
            @if ($activeRecurring > 0)<span class="acct-action__count">{{ $activeRecurring }}</span>@endif
        </a>
        @if ($__type === 'pro' && !empty($posPayments))
            <a href="#pos-payments-section" class="acct-action" title="Encaissements TPE">
                <i class="bi bi-credit-card-2-front" aria-hidden="true"></i><span>Encaissements</span>
                <span class="acct-action__count">{{ $__posCount }}</span>
            </a>
        @endif
        @if ($__type === 'vault')
            <a href="/accounts/{{ $__accId }}/vault" class="acct-action" title="Opérations de caisse">
                <i class="bi bi-safe2" aria-hidden="true"></i><span>Caisse</span>
            </a>
        @endif
        @if ($isOwner || $isGuardian)
            <a href="/accounts/{{ $__accId }}/edit" class="acct-action">
                <i class="bi bi-pencil" aria-hidden="true"></i><span>Modifier</span>
            </a>
        @endif
        @if ($isOwner || $isModerator)
            <a href="/accounts/{{ $__accId }}/transfer" class="acct-action" title="Transférer le compte à un autre utilisateur">
                <i class="bi bi-person-gear" aria-hidden="true"></i><span>Transférer</span>
            </a>
        @endif
        @if ($isGuardian)
            <form method="POST" action="/accounts/{{ $__accId }}/toggle-hidden" class="acct-action-form">
                @csrf
                @if (!empty($account['hidden_from_owner']))
                    <button type="submit" class="acct-action"
                            onclick="return confirm('Rendre ce compte visible pour {{ addslashes($owner['username'] ?? 'le mineur') }} ?')">
                        <i class="bi bi-eye" aria-hidden="true"></i><span>Afficher à l'enfant</span>
                    </button>
                @else
                    <button type="submit" class="acct-action"
                            onclick="return confirm('Masquer ce compte à {{ addslashes($owner['username'] ?? 'le mineur') }} ?\nIl restera propriétaire mais ne pourra plus le consulter.')">
                        <i class="bi bi-eye-slash" aria-hidden="true"></i><span>Masquer à l'enfant</span>
                    </button>
                @endif
            </form>
        @endif
    </div>
</section>

@if ($isModerator)
    <div class="acct-modbar" role="toolbar" aria-label="Actions de modération">
        <span class="acct-modbar__title"><i class="bi bi-shield-check" aria-hidden="true"></i> Modération</span>
        <div class="acct-modbar__actions">
            <button type="button" class="btn btn-sm btn-outline" data-dialog-open="dlg-mod" aria-haspopup="dialog">
                <i class="bi bi-shield-lock" aria-hidden="true"></i> Opération modération
            </button>
            @if ($isFrozen)
                <form method="POST" action="/moderation/accounts/{{ $__accId }}/unfreeze">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline" onclick="return confirm('Dégeler ce compte ?')">
                        <i class="bi bi-sun" aria-hidden="true"></i> Dégeler
                    </button>
                </form>
            @else
                <button type="button" class="btn btn-sm btn-outline"
                        onclick="openFreezeModal({{ $__accId }}, {{ json_encode($account['name']) }})">
                    <i class="bi bi-snow" aria-hidden="true"></i> Geler
                </button>
            @endif

            @if ($__type !== 'vault')
                <button type="button" class="btn btn-sm {{ $isOverdraftExceed ? 'btn-danger' : 'btn-outline' }}" onclick="openAgiosModal()">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Prélever agios
                </button>
                <a href="/moderation/accounts/{{ $__accId }}/agios" class="btn btn-sm btn-outline"
                   title="Rapport des épisodes de dépassement de découvert et rejets associés">
                    <i class="bi bi-graph-down-arrow" aria-hidden="true"></i> Rapport agios
                </a>
            @endif

            @if (!empty($account['internal']) && $__type === 'savings' && !empty($account['interest_rate']))
                <form method="POST" action="/moderation/accounts/{{ $__accId }}/compute-interests">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline"
                            onclick="return confirm('Recalculer et créer une entrée d\'intérêts en attente pour ce compte interne ?')">
                        <i class="bi bi-graph-up-arrow" aria-hidden="true"></i> Simuler intérêts
                    </button>
                </form>
            @endif

            @if ($isDisabled)
                @if ($__type === 'event')
                    <span class="badge badge-neutral" title="Les comptes événementiels ne peuvent pas être réactivés.">Résiliation définitive</span>
                @else
                    <form method="POST" action="/moderation/accounts/{{ $__accId }}/enable">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('Réactiver ce compte et annuler la résiliation ?')">
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Réactiver
                        </button>
                    </form>
                @endif
            @else
                <form method="POST" action="/moderation/accounts/{{ $__accId }}/disable">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Désactiver ce compte ? Il sera supprimé définitivement en fin de mois.')">
                        <i class="bi bi-slash-circle" aria-hidden="true"></i> Désactiver
                    </button>
                </form>
            @endif
        </div>
    </div>
@endif
