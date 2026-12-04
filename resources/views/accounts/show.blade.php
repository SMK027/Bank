@extends('layouts.main')

@section('content')
@php
/**
 * @var array       $account
 * @var array       $transactions
 * @var array       $pendingTransactions
 * @var array       $executedTransactions
 * @var int         $txPage
 * @var int         $txTotalPages
 * @var int         $txTotalCount
 * @var int         $txPerPage
 * @var array       $upcomingDebits
 * @var array       $upcomingLoanInstallments
 * @var float       $balance
 * @var float       $futureBalance
 * @var bool        $hasPending
 * @var float       $totalIncome
 * @var float       $totalExpense
 * @var float       $totalIncomeFuture
 * @var float       $totalExpenseFuture
 * @var bool        $isOwner
 * @var bool        $isModerator
 * @var bool        $isFrozen
 * @var bool        $isDisabled
 * @var string|null $eventBlockedReason
 * @var array       $accesses
 * @var array|null  $owner
 * @var array       $guardians
 * @var bool        $isMinorAccount
 * @var bool        $isGuardian
 * @var array       $categories
 * @var array       $expenseCategories
 * @var array       $incomeCategories
 * @var array       $mandates
 * @var array       $upcomingMandates
 * @var array       $linkedTxIds
 * @var array       $recurringTransfers
 * @var float|null  $accruedInterest
 * @var bool        $deferredDebitEnabled
 * @var array       $pendingDeferredDebits
 * @var array       $executedDeferredDebits
 * @var int|null    $deferredDebitDay
 * @var array       $posPayments
 * @var array       $activeCheckbooks
 * @var array       $pendingChecks
 * @var bool        $eventDeveloperMode
 * @var array       $eventDeveloperState
 */
@endphp

@if (($account['type'] ?? '') === 'event')
    @push('styles')
        <link rel="stylesheet" href="/css/account-event.css?v={{ filemtime(public_path('css/account-event.css')) }}">
    @endpush
@endif

@php
    $__type        = $account['type'] ?? '';
    $__typeLabel   = \App\Repositories\AccountRepository::TYPES[$__type]['label'] ?? 'Compte';
    $__typeIcon    = ['standard' => 'bi-wallet2', 'pro' => 'bi-briefcase', 'joint' => 'bi-people', 'vault' => 'bi-safe2',
                      'savings' => 'bi-piggy-bank', 'online' => 'bi-globe2', 'event' => 'bi-calendar2-week', 'minor' => 'bi-person-heart', 'credit' => 'bi-bank'][$__type] ?? 'bi-wallet2';
    $__cur         = $account['currency'];
    $__accId       = (int) $account['id'];
    $activeRecurring = count(array_filter($recurringTransfers ?? [], fn ($r) => ($r['status'] ?? '') === 'active'));
    $__posCount    = count(array_filter($posPayments ?? [], fn ($p) => empty($p['cancelled_at'])));

    // Découvert (utilisé aussi par la fenêtre « Prélever agios »)
    $typeAllowsOd      = \App\Repositories\AccountRepository::typeAllowsOverdraft($__type ?: 'standard');
    $overdraftLimit    = $typeAllowsOd ? -(float) ($account['overdraft'] ?? 0) : 0.0;
    $isOverdraftExceed = $balance < $overdraftLimit;
    $_od               = (float) $account['overdraft'];
    $_ratio            = $balance < 0 ? ($_od > 0 ? (int) min(100, round(abs($balance) / $_od * 100)) : 100) : 0;
    $_fillClass        = $_ratio >= 100 ? 'overdraft-full' : ($_ratio >= 75 ? 'overdraft-critical' : '');

    $__showCap = \App\Repositories\AccountRepository::typeHasCap($__type) && (float) ($account['cap'] ?? 0) > 0;
@endphp

<div class="account-show-page">
    @include('accounts.show._hero')
    @include('accounts.show._status-alerts')
    @include('accounts.show._event')
    @include('accounts.show._event-script')
    @include('accounts.show._info-alerts')
    @include('accounts.show._charts')
    @include('accounts.show._forms')
    @include('accounts.show._goal-dialog')
    @include('accounts.show._upcoming')
    @include('accounts.show._history')
    @include('accounts.show._split-modal')
    @include('accounts.show._pos')
    @include('accounts.show._recurring')
    @include('accounts.show._closure')
    @include('accounts.show._agios-modal')
    @include('accounts.show._freeze-modal')
</div><!-- /.account-show-page -->
@endsection
