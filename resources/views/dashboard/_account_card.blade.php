@php
/**
 * Carte de compte du tableau de bord.
 *
 * @var array  $account
 * @var string $variant  'own' | 'event-own' | 'event-internal' | 'event-shared' | 'internal' | 'shared'
 */
$isEvent    = str_starts_with($variant, 'event');
$isShared   = in_array($variant, ['shared', 'event-shared'], true);
$isInternal = in_array($variant, ['internal', 'event-internal'], true);
$isGuardian = ($account['_access_type'] ?? '') === 'guardian';
$balance    = (float) $account['balance'];
$currency   = $account['currency'];
$future     = (float) ($account['future_balance'] ?? $balance);
$overdraft  = (float) ($account['overdraft'] ?? 0);

$classes = ['card', 'account-card'];
$classes[] = $isShared ? 'account-shared' : ($balance >= 0 ? 'account-positive' : 'account-negative');
if ($isEvent)    { $classes[] = 'account-card--event'; }
elseif ($isInternal) { $classes[] = 'account-card--internal'; }
if (!empty($account['frozen'])) { $classes[] = 'account-frozen'; }
@endphp
<a href="/accounts/{!! (int) $account['id'] !!}" class="card-link" aria-label="{{ $account['name'] }} — solde {{ number_format((float) $balance, 2, ',', ' ') }} {{ $currency }}">
    <div class="{!! implode(' ', $classes) !!}">
        <div class="card-body">
            <div class="account-card__head">
                <h3 class="account-card__name" title="{{ $account['name'] }}">{{ $account['name'] }}</h3>
                <div class="account-card__badges">
                    @if ($isEvent)
                        <span class="badge badge-event"><i class="bi bi-calendar2-week" aria-hidden="true"></i> Événement</span>
                    @endif
                    @if ($isInternal || (!empty($account['internal']) && $isShared))
                        <span class="badge badge-internal" title="Compte interne de modération (test)"><i class="bi bi-tools" aria-hidden="true"></i> Interne</span>
                    @endif
                    @if (!empty($account['frozen']))
                        <span class="badge badge-frozen"><i class="bi bi-snow" aria-hidden="true"></i> Gelé</span>
                    @endif
                    @if (!empty($account['disabled_at']))
                        <span class="badge badge-closing"><i class="bi bi-slash-circle" aria-hidden="true"></i> Résiliation</span>
                    @endif
                    @if ($isShared)
                        @if ($isGuardian)
                            <span class="badge badge-warning"><i class="bi bi-person-lock" aria-hidden="true"></i> Responsable légal</span>
                        @elseif ($variant === 'event-shared')
                            <span class="badge badge-info">Partagé</span>
                        @else
                            <span class="badge badge-info">{!! ($account['_access_type'] ?? '') === 'permanent' ? 'Permanent' : 'Temporaire' !!}</span>
                        @endif
                    @elseif ($variant === 'event-own')
                        <span class="badge badge-success">Personnel</span>
                    @endif
                </div>
            </div>

            @if ($isGuardian && !empty($account['_minor_username']))
                <div class="account-card__owner"><i class="bi bi-person-badge" aria-hidden="true"></i> Compte de {{ $account['_minor_username'] }}</div>
            @endif

            <div class="account-card__label">Solde</div>
            <div class="account-balance {!! $balance >= 0 ? 'balance-positive' : 'balance-negative' !!}">
                {!! fmt_amount_smart($balance) !!}<span class="currency">{{ $currency }}</span>
            </div>

            @php
 if (!$isEvent && !$isShared && $balance < 0):
                $ratio = $overdraft > 0 ? (int) min(100, round(abs($balance) / $overdraft * 100)) : 100;
                $fill  = $ratio >= 100 ? 'overdraft-full' : ($ratio >= 75 ? 'overdraft-critical' : '');
            
@endphp
                <div class="overdraft-gauge" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{!! $ratio !!}" aria-label="Découvert utilisé">
                    <div class="overdraft-gauge-label">
                        <span class="overdraft-icon"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Découvert utilisé</span>
                        <span>{!! $ratio !!}&nbsp;%</span>
                    </div>
                    <div class="overdraft-gauge-track">
                        <div class="overdraft-gauge-fill {!! $fill !!}" style="width:{!! $ratio !!}%"></div>
                    </div>
                </div>
            @endif

            @if (!empty($savingsGoals[(int) $account['id']]))
                @php $__gp = \App\Repositories\SavingsGoalRepository::progress($savingsGoals[(int) $account['id']], $balance); @endphp
                <div class="card-goal" aria-label="Objectif {{ $savingsGoals[(int) $account['id']]['name'] }} : {{ $__gp['pct'] }} %">
                    <div class="card-goal__head"><span><i class="bi bi-flag" aria-hidden="true"></i> {{ $savingsGoals[(int) $account['id']]['name'] }}</span><strong>{{ $__gp['pct'] }} %</strong></div>
                    <div class="card-goal__track"><div class="card-goal__fill" style="width: {{ $__gp['pct'] }}%"></div></div>
                </div>
            @endif

            @php
                $showPending   = !$isEvent && abs($future - $balance) > 0.001;
                $showOverdraft = $variant === 'own' && $overdraft > 0 && $balance >= 0;
                $showExpiry    = $variant === 'shared' && !empty($account['_access_expires']);
            @endphp
            @if ($showPending || $showOverdraft || $isEvent || $showExpiry)
            <div class="account-card__meta">
                @if ($showPending)
                <div class="meta-row meta-pending"><span><i class="bi bi-clock" aria-hidden="true"></i> Solde à venir</span><strong>{!! fmt_amount_smart($future) !!} {{ $currency }} <small>({{ $future > $balance ? '+' : '−' }}{{ number_format(abs($future - $balance), 2, ',', ' ') }})</small></strong></div>
                @endif
                @if ($showOverdraft)
                <div class="meta-row"><span><i class="bi bi-shield-check" aria-hidden="true"></i> Découvert autorisé</span><strong>{!! fmt_amount_smart($overdraft) !!} {{ $currency }}</strong></div>
                @endif
                @if ($isEvent)
                <div class="meta-row meta-event"><span><i class="bi bi-calendar-x" aria-hidden="true"></i> Fin</span><strong>{{ !empty($account['event_end_at']) ? (new DateTime($account['event_end_at']))->format('d/m/Y à H\hi') : 'Non définie' }}</strong></div>
                @endif
                @if ($showExpiry)
                <div class="meta-row"><span><i class="bi bi-hourglass-split" aria-hidden="true"></i> Accès jusqu'au</span><strong>{{ date('d/m/Y', strtotime($account['_access_expires'])) }}</strong></div>
                @endif</div>
            @endif
        </div>
    </div>
</a>
