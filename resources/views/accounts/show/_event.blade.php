@if (($account['type'] ?? '') === 'event' && empty($eventBlockedReason))
<div class="event-economy-banner">
    <div class="event-economy-banner__icon">
        <i class="bi bi-calendar2-week"></i>
    </div>
    <div class="event-economy-banner__content">
        <div class="event-economy-banner__eyebrow">Compte événementiel actif</div>
        <h2>Tableau de bord événementiel</h2>
        <p>Suivez la progression, les revenus passifs et les améliorations sans perdre le fil, même sur mobile.</p>
    </div>
</div>
@php
 
    $eventUpgradeShop = (new \App\Repositories\EventAccountUpgradeRepository())->getShopState((int) $account['id']);
    $eventPassiveIncome = (new \App\Repositories\EventAccountUpgradeRepository())->getPassiveIncome((int) $account['id']);
    $eventEconomySummary = (new \App\Repositories\EventAccountUpgradeRepository())->getEventEconomySummary((int) $account['id']);
    $eventOverdraftLimit = (new \App\Repositories\EventAccountUpgradeRepository())->getEventOverdraftLimit((int) $account['id']);
    $eventActiveBoost = (new \App\Repositories\EventAccountUpgradeRepository())->getActiveBoost((int) $account['id']);
    $eventDevModeBypassUrl = '/supervisor/bypass?feature=' . urlencode(\App\Http\Controllers\SupervisorController::EVENT_TYCOON_DEV_MODE_KEY) . '&redirect=' . urlencode(request()->getRequestUri());
@endphp
<div class="card mb-3" style="border-left:4px solid #0f766e;background:linear-gradient(135deg, rgba(15,118,110,0.08), rgba(16,185,129,0.04));">
    <div class="card-header" style="background:transparent;border-bottom:1px solid rgba(15,118,110,0.15);">
        <h3 style="margin:0;"><i class="bi bi-graph-up-arrow"></i> Économie du compte événementiel</h3>
    </div>
    <div class="card-body">
        @if ($isModerator)
        <div class="event-dev-toolbar">
            <div>
                <div class="event-dev-toolbar__label">Mode développeur</div>
                <div class="event-dev-toolbar__text">
                    @if ($eventDeveloperMode)
                        Actif pour cette session modérateur.
                    @else
                        Authentification superviseur requise pour l’activer.
                    @endif
                </div>
            </div>
            <div class="event-dev-toolbar__action">
                @if ($eventDeveloperMode)
                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-developer-mode/disable">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-slash-circle"></i> Quitter le mode développeur
                        </button>
                    </form>
                @else
                    <a href="{{ $eventDevModeBypassUrl }}" class="btn btn-dark btn-sm">
                        <i class="bi bi-shield-lock"></i> Activer le mode développeur
                    </a>
                @endif
            </div>
        </div>
        @endif

        <div class="event-kpi-grid">
            <div class="event-kpi-card event-kpi-card--accent">
                <span class="event-kpi-card__label">Versement d’ouverture</span>
                <strong class="event-kpi-card__value">+{!! fmt_amount_smart(500.0) !!}</strong>
                <span class="event-kpi-card__hint">Crédit initial automatique</span>
            </div>
            <div class="event-kpi-card">
                <span class="event-kpi-card__label">Revenu passif</span>
                <strong class="event-kpi-card__value">+{!! fmt_amount_smart($eventPassiveIncome) !!}/min</strong>
                <span class="event-kpi-card__hint">Versé chaque minute</span>
            </div>
            <div class="event-kpi-card">
                <span class="event-kpi-card__label">Prestige</span>
                <strong class="event-kpi-card__value">{{ $eventEconomySummary['prestige_tier'] }}</strong>
                <span class="event-kpi-card__hint">Niveau actuel de progression</span>
            </div>
            <div class="event-kpi-card">
                <span class="event-kpi-card__label">Améliorations</span>
                <strong class="event-kpi-card__value">{!! (int) $eventEconomySummary['owned_upgrades_count'] !!}</strong>
                <span class="event-kpi-card__hint">Objets déjà achetés</span>
            </div>
            <div class="event-kpi-card">
                <span class="event-kpi-card__label">Bonus de fidélité</span>
                <strong class="event-kpi-card__value">+{!! number_format((float) $eventEconomySummary['loyalty_bonus_percentage'], 2, ',', ' ') !!}%</strong>
                <span class="event-kpi-card__hint">+2% de revenus / 10 améliorations (max 40%)</span>
            </div>
        </div>

        <div class="event-summary-strip">
            <div>
                <div class="event-summary-strip__label">Prochaine étape</div>
                <div class="event-summary-strip__value">
                    {{ $eventEconomySummary['next_upgrade_label'] ?? 'Aucune amélioration supplémentaire disponible' }}
                    @if (!empty($eventEconomySummary['next_upgrade_cost']))
                        <span>pour {!! fmt_amount_smart((float) $eventEconomySummary['next_upgrade_cost']) !!}</span>
                    @endif
                </div>
            </div>
            <div class="event-summary-strip__metric">
                <span>Investissement total</span>
                <strong>{!! fmt_amount_smart((float) $eventEconomySummary['total_spent']) !!}</strong>
            </div>
        </div>

        <div class="event-status-panel event-status-panel--overdraft">
            <div class="event-status-panel__body">
                <div class="event-status-panel__label">Découvert événementiel</div>
                <div class="event-status-panel__text">
                    @if ($eventOverdraftLimit > 0)
                        {!! fmt_amount_smart((float) $eventOverdraftLimit) !!} de marge autorisée (max. -15000 €).
                        <span class="text-warning">Réduction des revenus : {!! round((new \App\Repositories\EventAccountUpgradeRepository())->getIncomeReductionFromOverdraft((int) $account['id']) * 100, 0) !!}%.</span>
                    @else
                        Non activé. Déblocage possible pour 2000 € puis limite initiale de 200 €.
                    @endif
                </div>
            </div>
            <div class="event-status-panel__action">
                @if ($eventOverdraftLimit <= 0)
                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-overdraft/unlock">
                        @csrf
                        <button type="submit" class="btn btn-warning btn-sm">
                            <i class="bi bi-shield-check"></i> Débloquer pour 2000 €
                        </button>
                    </form>
                @elseif ($eventOverdraftLimit >= 15000)
                    <span class="badge" style="background:#0f766e;color:#fff;padding:0.65rem 0.85rem;white-space:normal;text-align:center;">Découvert maximum débloqué</span>
                @else
                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-overdraft/upgrade">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning btn-sm">
                            <i class="bi bi-arrow-up-circle"></i> Améliorer le découvert
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @php $passiveIncomePaused = (new \App\Repositories\EventAccountUpgradeRepository())->isPassiveIncomePaused((int) $account['id']); @endphp
        @if ($passiveIncomePaused)
            <div class="event-status-panel event-status-panel--paused">
                <div class="event-status-panel__body">
                    <div class="event-status-panel__label">Versement automatique suspendu</div>
                    <div class="event-status-panel__text">Arrêté le {{ (new DateTime((string) $account['passive_income_paused_at']))->format('d/m/Y à H\hi') }}.</div>
                </div>
                <div class="event-status-panel__action">
                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-passive-income/resume">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="bi bi-play-circle"></i> Réactiver
                        </button>
                    </form>
                </div>
            </div>
        @else
            <div class="event-status-panel event-status-panel--active">
                <div class="event-status-panel__body">
                    <div class="event-status-panel__label">Versement automatique actif</div>
                    <div class="event-status-panel__text">Les revenus passifs sont versés automatiquement chaque minute pendant l’événement.</div>
                </div>
                <div class="event-status-panel__action">
                    <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-passive-income/pause">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning btn-sm">
                            <i class="bi bi-pause-circle"></i> Suspendre
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <div class="event-status-panel {!! !empty($eventActiveBoost['active']) ? 'event-status-panel--active' : '' !!}">
            <div class="event-status-panel__body">
                <div class="event-status-panel__label">Campagne marketing</div>
                <div class="event-status-panel__text">
                    @if (!empty($eventActiveBoost['active']))
                        <strong>{{ (string) $eventActiveBoost['label'] }}</strong> active
                        (x{!! number_format((float) $eventActiveBoost['multiplier'], 2, ',', ' ') !!} revenus)
                        jusqu’au {{ date('d/m/Y à H\hi', (int) $eventActiveBoost['expires_at']) }}.
                    @else
                        Lancez une campagne pour booster temporairement vos revenus passifs. Une seule campagne active à la fois.
                    @endif
                </div>
            </div>
        </div>

        @if (empty($eventActiveBoost['active']))
        <div class="event-upgrade-grid" style="margin-top:0.75rem;">
            @foreach (\App\Repositories\EventAccountUpgradeRepository::BOOST_PACKS as $packKey => $pack)
                <div class="card event-upgrade-card" style="border:1px solid rgba(15,118,110,0.2);background:rgba(255,255,255,0.8);">
                    <div class="card-body" style="padding:1rem;">
                        <strong>{{ $pack['label'] }}</strong>
                        <div class="event-upgrade-card__description">{{ $pack['description'] }}</div>
                        <div class="event-upgrade-card__pricing" style="margin-top:0.5rem;">
                            <span class="event-upgrade-card__price-line">
                                <strong>{!! fmt_amount_smart((float) $pack['cost']) !!}</strong>
                            </span>
                            <span class="text-success">x{!! number_format((float) $pack['multiplier'], 2, ',', ' ') !!} pendant {!! (int) $pack['duration_minutes'] !!} min</span>
                        </div>
                        <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-income-boost/buy" style="margin-top:0.75rem;">
                            @csrf
                            <input type="hidden" name="pack" value="{{ $packKey }}">
                            <button type="submit" class="btn btn-sm btn-primary" style="width:100%;">
                                <i class="bi bi-megaphone"></i> Lancer la campagne
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
        @endif

        @if ($eventDeveloperMode)
        <div class="event-dev-panel">
            <div class="event-dev-panel__header">
                <div>
                    <div class="event-dev-panel__eyebrow">Diagnostics tycoon</div>
                    <strong>Vue technique réservée aux modérateurs</strong>
                </div>
                <span class="badge" style="background:#111827;color:#fff;">DEV</span>
            </div>
            @if (!empty($eventDeveloperState['active']) && !empty($eventDeveloperState['revenue_multiplier']))
                <div class="event-dev-panel__state">
                    <strong>Bonus de revenus actif :</strong>
                    {!! (($eventDeveloperState['revenue_percentage'] ?? 0.0) >= 0 ? '+' : '') !!}{!! number_format((float) ($eventDeveloperState['revenue_percentage'] ?? 0.0), 2, ',', ' ') !!}%
                    (x{!! number_format((float) ($eventDeveloperState['revenue_multiplier'] ?? 1.0), 2, ',', ' ') !!})
                    @if (!empty($eventDeveloperState['expires_at']))
                        jusqu’au {{ date('d/m/Y à H\hi', (int) $eventDeveloperState['expires_at']) }}
                    @endif
                </div>
            @endif
            <div class="event-dev-panel__grid">
                <div class="event-dev-panel__item">
                    <span>Compte ID</span>
                    <strong>{!! (int) $account['id'] !!}</strong>
                </div>
                <div class="event-dev-panel__item">
                    <span>Limit. découvert</span>
                    <strong>{!! fmt_amount_smart((float) $eventOverdraftLimit) !!}</strong>
                </div>
                <div class="event-dev-panel__item">
                    <span>Pause revenus</span>
                    <strong>{!! !empty($account['passive_income_paused_at']) ? e((string) $account['passive_income_paused_at']) : 'Non' !!}</strong>
                </div>
                <div class="event-dev-panel__item">
                    <span>Améliorations</span>
                    <strong>{!! (int) $eventEconomySummary['owned_upgrades_count'] !!}</strong>
                </div>
            </div>
            <div class="event-dev-actions">
                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-developer-mode/overdraft" class="event-dev-form">
                    @csrf
                    <label class="form-label" for="dev_overdraft_limit">Découvert développeur</label>
                    <div class="event-dev-form-row">
                        <input id="dev_overdraft_limit" type="number" min="1" step="0.01" name="limit" class="form-control form-control-sm" value="{{ (string) max(200.0, (float) $eventOverdraftLimit) }}">
                        <button type="submit" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-up-circle"></i> Appliquer</button>
                    </div>
                    <small class="text-muted">Permet d’aller au-delà de -15000 sans coût.</small>
                </form>

                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-developer-mode/multiplier" class="event-dev-form">
                    @csrf
                    <label class="form-label">Multiplicateur de revenus temporaire</label>
                    <div class="event-dev-form-row event-dev-form-row--compact">
                        <input type="number" name="percentage" step="0.01" class="form-control form-control-sm" placeholder="%" value="20">
                        <input type="number" name="duration_value" min="1" class="form-control form-control-sm" value="1">
                        <select name="duration_unit" class="form-select form-select-sm">
                            <option value="hour">Heure(s)</option>
                            <option value="day">Jour(s)</option>
                            <option value="minute">Minute(s)</option>
                        </select>
                    </div>
                    <div class="event-dev-form-row">
                        <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-lightning-charge"></i> Appliquer</button>
                    </div>
                    <small class="text-muted">Exemples: +20% pendant 1 heure, -15% pendant 3 jours.</small>
                </form>

                @if (!empty($eventDeveloperState['active']) && abs((float) ($eventDeveloperState['revenue_multiplier'] ?? 1.0) - 1.0) > 0.0001)
                <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-developer-mode/multiplier/clear" class="event-dev-form" style="margin-top:-0.25rem;">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Réinitialiser le bonus de revenus</button>
                </form>
                @endif
            </div>
        </div>
        @endif

        <div class="event-upgrade-grid">
            @foreach ($eventUpgradeShop as $upgrade)
                <div class="card event-upgrade-card" style="border:1px solid rgba(15,118,110,0.2);background:rgba(255,255,255,0.8);box-shadow:0 10px 25px rgba(15,118,110,0.08);">
                    <div class="card-body" style="padding:1rem;">
                        <div class="event-upgrade-card__header">
                            <div class="event-upgrade-card__title-block">
                                <strong>{{ $upgrade['label'] }}</strong>
                                <div class="event-upgrade-card__description">
                                    {{ $upgrade['description'] }}
                                </div>
                            </div>
                            <span class="badge event-upgrade-card__owned">x{!! (int) $upgrade['owned'] !!}</span>
                        </div>
                        <div class="event-upgrade-card__pricing">
                            <span class="event-upgrade-card__price-line">
                                <strong class="event-upgrade-unit-price" data-upgrade-key="{{ $upgrade['key'] }}">{!! fmt_amount_smart((float) $upgrade['cost']) !!}</strong>
                                <span> / achat</span>
                            </span>
                            <span class="text-success">+{!! fmt_amount_smart((float) $upgrade['income_per_minute']) !!} / min</span>
                        </div>
                        <div class="event-upgrade-card__meta">
                            <span class="badge bg-light text-dark">Niveau {!! (int) $upgrade['level'] !!}</span>
                            <span class="text-muted" style="font-size:0.8rem;">Amélioration : {!! fmt_amount_smart((float) $upgrade['next_level_cost']) !!}</span>
                        </div>
                        <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-upgrades/buy" style="margin-top:0.85rem;"
                              data-upgrade-form="{{ $upgrade['key'] }}"
                              data-base-cost="{!! (float) (\App\Repositories\EventAccountUpgradeRepository::UPGRADES[$upgrade['key']]['cost'] ?? 0.0) !!}"
                              data-owned="{!! (int) $upgrade['owned'] !!}"
                              data-growth="{!! \App\Repositories\EventAccountUpgradeRepository::getPriceGrowth() !!}">
                            @csrf
                            <input type="hidden" name="upgrade_key" value="{{ $upgrade['key'] }}">
                            <div class="event-upgrade-card__qty-row">
                                <label for="qty_{{ $upgrade['key'] }}" style="font-size:0.8rem;color:var(--text-muted);margin:0;">Qté</label>
                                <input id="qty_{{ $upgrade['key'] }}" type="number" name="quantity" min="1" value="1" class="form-control form-control-sm event-upgrade-qty" style="max-width:80px;" data-upgrade-key="{{ $upgrade['key'] }}">
                            </div>
                            <div class="event-upgrade-total" data-upgrade-key="{{ $upgrade['key'] }}" style="margin-top:0.6rem;font-size:0.82rem;color:var(--text-muted);">
                                Total estimé : <strong>{!! fmt_amount_smart((float) $upgrade['cost']) !!}</strong>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary" style="width:100%;margin-top:0.75rem;">
                                <i class="bi bi-cart-plus"></i> Acheter
                            </button>
                        </form>
                        <button type="button" class="btn btn-sm btn-outline-success level-up-trigger" data-modal-target="#level-up-modal-{{ $upgrade['key'] }}" style="width:100%;margin-top:0.5rem;">
                            <i class="bi bi-arrow-up-circle"></i> Améliorer le niveau
                        </button>

                        <template id="level-up-template-{{ $upgrade['key'] }}">
                            <div class="modal fade d-none event-level-modal" id="level-up-modal-{{ $upgrade['key'] }}" tabindex="-1" aria-labelledby="level-up-modal-label-{{ $upgrade['key'] }}" aria-hidden="true" style="display:none;">
                                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable event-level-modal-dialog">
                                    <div class="modal-content event-level-modal-content">
                                        <form method="POST" action="/accounts/{!! (int) $account['id'] !!}/event-upgrades/level">
                                            @csrf
                                            <input type="hidden" name="upgrade_key" value="{{ $upgrade['key'] }}">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="level-up-modal-label-{{ $upgrade['key'] }}">Améliorer : {{ $upgrade['label'] }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="level-count-field mb-3">
                                                    <label for="level_count_{{ $upgrade['key'] }}" class="form-label">Nombre de niveaux</label>
                                                    <input id="level_count_{{ $upgrade['key'] }}" type="number" name="level_count" min="1" value="1" class="form-control level-count-input" data-upgrade-key="{{ $upgrade['key'] }}" data-current-level="{!! (int) $upgrade['level'] !!}" data-base-cost="{!! (float) (
                                                        \App\Repositories\EventAccountUpgradeRepository::UPGRADES[$upgrade['key']]['cost'] ?? 0.0
                                                    ) !!}">
                                                </div>
                                                <div class="level-up-estimate alert alert-light mb-0 small">
                                                    <strong>Coût total estimé :</strong>
                                                    <span class="level-up-total-price" data-upgrade-key="{{ $upgrade['key'] }}">{!! fmt_amount_smart((float) $upgrade['next_level_cost']) !!}</span>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                                                <button type="submit" class="btn btn-success btn-sm">
                                                    <i class="bi bi-arrow-up-circle"></i> Confirmer
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif
