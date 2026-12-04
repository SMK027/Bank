<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CheckbookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseSplitController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\ModerationLoanController;
use App\Http\Controllers\ModerationOverdraftController;
use App\Http\Controllers\ModerationUserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentRequestController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SavingsGoalController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SavingsInterestController;
use App\Http\Controllers\SupervisorController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TimeAdvanceController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\VaultController;

/*
| Routes web. Middlewares :
|   bank.auth : session authentifiée (statut du compte vérifié en temps réel)
|   moderator : rôle modérateur (+ step-up superviseur pendant une prise de main)
| Les URL reprennent à l'identique celles de l'application historique.
*/

// --- Routes publiques ---
Route::get('/', [HomeController::class, 'index']);

// --- Routes d'authentification ---
Route::get('/login', [AuthController::class, 'loginForm']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/login/pin', [AuthController::class, 'loginPinForm']);
Route::post('/login/pin', [AuthController::class, 'loginPin']);
Route::get('/register', [AuthController::class, 'registerForm']);
Route::post('/register', [AuthController::class, 'register']);
Route::get('/logout', [AuthController::class, 'logout']);
Route::get('/forgot-password', [AuthController::class, 'forgotPasswordForm']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::get('/reset-password/{token}', [AuthController::class, 'resetPasswordForm']);
Route::post('/reset-password/{token}', [AuthController::class, 'resetPassword']);

// --- Dashboard ---
Route::get('/search', [SearchController::class, 'search'])->middleware(['bank.auth', 'throttle:60,1']);
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['bank.auth']);

// --- Profil ---
Route::get('/profile', [ProfileController::class, 'index'])->middleware(['bank.auth']);
Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->middleware(['bank.auth']);
Route::post('/profile/alerts', [ProfileController::class, 'saveAlerts'])->middleware(['bank.auth']);
Route::get('/profile/birth-date', [ProfileController::class, 'birthDateForm'])->middleware(['bank.auth']);
Route::post('/profile/birth-date', [ProfileController::class, 'saveBirthDate'])->middleware(['bank.auth']);
Route::get('/profile/professional', [ProfileController::class, 'professionalForm'])->middleware(['bank.auth']);
Route::post('/profile/professional', [ProfileController::class, 'saveProfessional'])->middleware(['bank.auth']);
Route::post('/profile/professional/remove', [ProfileController::class, 'removeProfessional'])->middleware(['bank.auth']);
Route::get('/profile/verify-siret', [ProfileController::class, 'verifySiret'])->middleware(['bank.auth']);
Route::post('/profile/pin', [ProfileController::class, 'savePin'])->middleware(['bank.auth']);
Route::get('/profile/pin/change', [ProfileController::class, 'pinChangeForm'])->middleware(['bank.auth']);
Route::post('/profile/pin/change', [ProfileController::class, 'pinChange'])->middleware(['bank.auth']);
Route::post('/profile/account-number/reset', [ProfileController::class, 'resetAccountNumber'])->middleware(['bank.auth']);
Route::get('/profile/qrcode', [ProfileController::class, 'qrCode'])->middleware(['bank.auth']);

// --- Comptes bancaires ---
Route::get('/accounts/create', [AccountController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/accounts/create', [AccountController::class, 'create'])->middleware(['bank.auth']);
Route::get('/accounts/{id}', [AccountController::class, 'show'])->middleware(['bank.auth']);
Route::get('/accounts/{id}/statement', [AccountController::class, 'statementForm'])->middleware(['bank.auth']);
Route::get('/accounts/{id}/statement/pdf', [AccountController::class, 'generateStatement'])->middleware(['bank.auth']);
Route::get('/accounts/{id}/export.csv', [AccountController::class, 'exportCsv'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/goal', [SavingsGoalController::class, 'save'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/goal/delete', [SavingsGoalController::class, 'destroy'])->middleware(['bank.auth']);
Route::get('/accounts/{id}/edit', [AccountController::class, 'editForm'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/edit', [AccountController::class, 'edit'])->middleware(['bank.auth']);
Route::get('/accounts/{id}/transfer', [AccountController::class, 'transferForm'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/transfer', [AccountController::class, 'transfer'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/disable', [AccountController::class, 'disableAccount'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/enable', [AccountController::class, 'enableAccount'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/schedule-disable', [AccountController::class, 'scheduleDisable'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/unschedule-disable', [AccountController::class, 'unscheduleDisable'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/toggle-hidden', [AccountController::class, 'toggleHidden'])->middleware(['bank.auth']);

// --- Transactions ---
Route::post('/accounts/{accountId}/transactions', [TransactionController::class, 'create'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-overdraft/unlock', [AccountController::class, 'unlockEventOverdraft'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-overdraft/upgrade', [AccountController::class, 'upgradeEventOverdraft'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-developer-mode/overdraft', [AccountController::class, 'setEventTycoonDeveloperOverdraftLimit'])->middleware(['bank.auth', 'moderator']);
Route::post('/accounts/{accountId}/event-developer-mode/multiplier', [AccountController::class, 'setEventTycoonDeveloperRevenueMultiplier'])->middleware(['bank.auth', 'moderator']);
Route::post('/accounts/{accountId}/event-developer-mode/multiplier/clear', [AccountController::class, 'clearEventTycoonDeveloperRevenueMultiplier'])->middleware(['bank.auth', 'moderator']);
Route::post('/accounts/{accountId}/event-passive-income/pause', [AccountController::class, 'pauseEventPassiveIncome'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-passive-income/resume', [AccountController::class, 'resumeEventPassiveIncome'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-upgrades/buy', [AccountController::class, 'buyEventUpgrade'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-income-boost/buy', [AccountController::class, 'buyEventIncomeBoost'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-upgrades/level', [AccountController::class, 'upgradeEventUpgradeLevel'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/event-developer-mode/disable', [AccountController::class, 'disableEventTycoonDeveloperMode'])->middleware(['bank.auth', 'moderator']);
Route::post('/accounts/{accountId}/transactions/{transactionId}/edit', [TransactionController::class, 'editTransaction'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/transactions/{transactionId}/delete', [TransactionController::class, 'deleteTransaction'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/transactions/{transactionId}/toggle-budget-exclusion', [TransactionController::class, 'toggleBudgetExclusion'])->middleware(['bank.auth']);

// --- Coffre d'entreprise (encaissements / décaissements) ---
Route::get('/accounts/{id}/vault', [VaultController::class, 'form'])->middleware(['bank.auth']);
Route::post('/accounts/{id}/vault', [VaultController::class, 'operate'])->middleware(['bank.auth']);

// --- Débits différés ---
Route::post('/accounts/{accountId}/deferred-debits', [TransactionController::class, 'createDeferredDebit'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/deferred-debits/{debitId}/edit', [TransactionController::class, 'editDeferredDebit'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/deferred-debits/{debitId}/cancel', [TransactionController::class, 'cancelDeferredDebit'])->middleware(['bank.auth']);

// --- Budgets mensuels ---
Route::get('/budget', [BudgetController::class, 'index'])->middleware(['bank.auth']);
Route::post('/budget/save', [BudgetController::class, 'save'])->middleware(['bank.auth']);

// --- Demandes d'argent ---
Route::get('/payment-requests', [PaymentRequestController::class, 'index'])->middleware(['bank.auth']);
Route::post('/payment-requests/create', [PaymentRequestController::class, 'create'])->middleware(['bank.auth']);
Route::post('/payment-requests/{id}/pay', [PaymentRequestController::class, 'pay'])->middleware(['bank.auth']);
Route::post('/payment-requests/{id}/refuse', [PaymentRequestController::class, 'refuse'])->middleware(['bank.auth']);
Route::post('/payment-requests/{id}/cancel', [PaymentRequestController::class, 'cancel'])->middleware(['bank.auth']);
Route::get('/payment-requests/search-users', [PaymentRequestController::class, 'searchUsers'])->middleware(['bank.auth']);

// --- Amis ---
Route::get('/friends', [FriendController::class, 'index'])->middleware(['bank.auth']);
Route::post('/friends/send', [FriendController::class, 'send'])->middleware(['bank.auth']);
Route::post('/friends/{id}/accept', [FriendController::class, 'accept'])->middleware(['bank.auth']);
Route::post('/friends/{id}/refuse', [FriendController::class, 'refuse'])->middleware(['bank.auth']);
Route::post('/friends/{id}/cancel', [FriendController::class, 'cancel'])->middleware(['bank.auth']);
Route::post('/friends/{id}/remove', [FriendController::class, 'remove'])->middleware(['bank.auth']);
Route::get('/friends/search-users', [FriendController::class, 'searchUsers'])->middleware(['bank.auth']);
Route::get('/friends/list', [FriendController::class, 'listFriends'])->middleware(['bank.auth']);

// --- Répartition de dépenses ---
Route::post('/accounts/{accountId}/transactions/{transactionId}/split', [ExpenseSplitController::class, 'create'])->middleware(['bank.auth']);

// --- Virements ---
Route::get('/beneficiaries', [BeneficiaryController::class, 'index'])->middleware(['bank.auth']);
Route::post('/beneficiaries', [BeneficiaryController::class, 'store'])->middleware(['bank.auth']);
Route::post('/beneficiaries/{id}/delete', [BeneficiaryController::class, 'destroy'])->middleware(['bank.auth']);
Route::get('/transfers/create', [TransferController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/transfers/create', [TransferController::class, 'create'])->middleware(['bank.auth']);
Route::get('/transfers/recurring', [TransferController::class, 'listRecurring'])->middleware(['bank.auth']);
Route::post('/transfers/recurring/{id}/cancel', [TransferController::class, 'cancelRecurring'])->middleware(['bank.auth']);

// --- Modération ---
Route::get('/moderation', [ModerationController::class, 'index'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/features', [ModerationController::class, 'features'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/features/{key}/toggle', [ModerationController::class, 'toggleFeature'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/events', [ModerationController::class, 'events'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/events', [ModerationController::class, 'createEvent'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/events/{id}/update', [ModerationController::class, 'updateEvent'])->middleware(['bank.auth', 'moderator']);

// --- Superviseurs ---
Route::get('/moderation/supervisors', [SupervisorController::class, 'index'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/supervisors/create', [SupervisorController::class, 'create'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/supervisors/{id}/edit', [SupervisorController::class, 'editCredentials'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/supervisors', [SupervisorController::class, 'store'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/supervisors/{id}/update', [SupervisorController::class, 'updateCredentials'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/supervisors/{id}/habilitations', [SupervisorController::class, 'editHabilitations'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/supervisors/{id}/habilitations', [SupervisorController::class, 'updateHabilitations'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/supervisors/{id}/toggle', [SupervisorController::class, 'toggleStatus'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/supervisors/{id}/pin/reset', [SupervisorController::class, 'resetPin'])->middleware(['bank.auth', 'moderator']);

// --- Bypass superviseur (accessible sans connexion) ---
Route::get('/supervisor/bypass', [SupervisorController::class, 'bypassForm']);
Route::post('/supervisor/bypass', [SupervisorController::class, 'bypassAuthenticate']);
Route::get('/supervisor/bypass/replay', [SupervisorController::class, 'bypassReplay']);
Route::get('/moderation/transfers', [ModerationController::class, 'transfers'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/transfers/{id}/cancel', [ModerationController::class, 'cancelTransfer'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/transfers/{id}/execute', [ModerationController::class, 'executeScheduledTransfer'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/transfers/{id}/reschedule', [ModerationController::class, 'rescheduleTransfer'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/users', [ModerationController::class, 'users'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/users/{id}', [ModerationUserController::class, 'show'])->whereNumber('id')->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/birth-date', [ModerationUserController::class, 'updateBirthDate'])->whereNumber('id')->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/role', [ModerationController::class, 'setRole'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/control/start', [ModerationController::class, 'startUserControl'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/control/stop', [ModerationController::class, 'stopUserControl'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/suspend', [ModerationController::class, 'suspendUser'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/ban', [ModerationController::class, 'banUser'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/activate', [ModerationController::class, 'activateUser'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/users/{id}/pin/reset', [ModerationController::class, 'resetUserPin'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/freeze', [ModerationController::class, 'freeze'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/unfreeze', [ModerationController::class, 'unfreeze'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/charge-agios', [ModerationController::class, 'chargeAgios'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/transactions', [ModerationController::class, 'createModerationTransaction'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/accounts/{id}/agios', [ModerationController::class, 'agiosReport'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/disable', [ModerationController::class, 'disableAccount'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/enable', [ModerationController::class, 'enableAccount'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/toggle-deferred-debit', [ModerationController::class, 'toggleDeferredDebit'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/force-closures', [ModerationController::class, 'forceCloseAccounts'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/time-advance', [TimeAdvanceController::class, 'run'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/deferred-debits/force-process', [ModerationController::class, 'forceProcessDeferredDebits'])->middleware(['bank.auth', 'moderator']);

// Prélèvements
Route::get('/moderation/direct-debits', [ModerationController::class, 'directDebits'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/direct-debits/create', [ModerationController::class, 'createDirectDebitForm'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits', [ModerationController::class, 'createDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits/{id}/cancel', [ModerationController::class, 'cancelDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits/{id}/reject', [ModerationController::class, 'rejectDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits/{id}/retry', [ModerationController::class, 'retryDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits/{id}/reactivate', [ModerationController::class, 'reactivateDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/direct-debits/accounts/search', [ModerationController::class, 'searchAccounts'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/users/search', [ModerationController::class, 'searchUsers'])->middleware(['bank.auth', 'moderator']);

// Mandats professionnels
Route::get('/moderation/mandates', [ModerationController::class, 'mandates'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/mandates/create', [ModerationController::class, 'createMandateForm'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/mandates/lookup', [ModerationController::class, 'lookupMandate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/mandates', [ModerationController::class, 'createMandate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/mandates/{id}/edit', [ModerationController::class, 'editMandate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/mandates/{id}/revoke', [ModerationController::class, 'revokeMandate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/mandates/{id}/reschedule', [ModerationController::class, 'rescheduleMandate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/direct-debits/{id}/reschedule', [ModerationController::class, 'rescheduleDirectDebit'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/recurring-transfers', [ModerationController::class, 'recurringTransfers'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/recurring-transfers/{id}/reschedule', [ModerationController::class, 'rescheduleRecurringTransfer'])->middleware(['bank.auth', 'moderator']);

// Journal d'audit
Route::get('/moderation/audit-log', [AuditLogController::class, 'index'])->middleware(['bank.auth', 'moderator']);

// Comptes mineurs & tutelles légales
Route::get('/moderation/accounts/create', [ModerationController::class, 'createAccountForm'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts', [ModerationController::class, 'createAccountForUser'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/internal-accounts/create', [ModerationController::class, 'createInternalAccountForm'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/internal-accounts', [ModerationController::class, 'createInternalAccount'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/accounts/{id}/compute-interests', [ModerationController::class, 'computeInternalInterests'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/minor-accounts/create', [ModerationController::class, 'createMinorAccountForm'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/minor-accounts', [ModerationController::class, 'createMinorAccount'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/guardianships', [ModerationController::class, 'guardianships'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/guardianships/{minorId}/add', [ModerationController::class, 'addGuardian'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/guardianships/{id}/remove', [ModerationController::class, 'removeGuardian'])->middleware(['bank.auth', 'moderator']);

// --- Partage d'accès ---
Route::post('/accounts/{accountId}/access', [AccessController::class, 'grant'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/access/{userId}/revoke', [AccessController::class, 'revoke'])->middleware(['bank.auth']);

// --- Tickets (utilisateurs) ---
Route::get('/tickets', [TicketController::class, 'index'])->middleware(['bank.auth']);
Route::get('/tickets/create', [TicketController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/tickets', [TicketController::class, 'store'])->middleware(['bank.auth']);
Route::get('/tickets/{id}', [TicketController::class, 'show'])->middleware(['bank.auth']);
Route::post('/tickets/{id}/reply', [TicketController::class, 'reply'])->middleware(['bank.auth']);
Route::post('/tickets/{id}/close', [TicketController::class, 'close'])->middleware(['bank.auth']);

// --- Tickets (modération) ---
Route::get('/moderation/tickets', [ModerationController::class, 'ticketIndex'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/tickets/{id}', [ModerationController::class, 'ticketShow'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/tickets/{id}/reply', [ModerationController::class, 'ticketReply'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/tickets/{id}/status', [ModerationController::class, 'ticketUpdateStatus'])->middleware(['bank.auth', 'moderator']);

// --- Messagerie interne ---
Route::get('/messages', [MessageController::class, 'index'])->middleware(['bank.auth']);
Route::get('/messages/create', [MessageController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/messages', [MessageController::class, 'store'])->middleware(['bank.auth']);
Route::get('/messages/search-users', [MessageController::class, 'searchUsers'])->middleware(['bank.auth', 'moderator']);
Route::get('/messages/{id}', [MessageController::class, 'show'])->middleware(['bank.auth']);
Route::post('/messages/{id}/reply', [MessageController::class, 'reply'])->middleware(['bank.auth']);
Route::post('/messages/{id}/close', [MessageController::class, 'close'])->middleware(['bank.auth', 'moderator']);
Route::post('/messages/{id}/reopen', [MessageController::class, 'reopen'])->middleware(['bank.auth', 'moderator']);
Route::post('/messages/{id}/add-participant', [MessageController::class, 'addParticipant'])->middleware(['bank.auth', 'moderator']);

// --- Notifications ---
Route::get('/notifications', [NotificationController::class, 'index'])->middleware(['bank.auth']);

// --- Intérêts épargne ---
Route::get('/interests', [SavingsInterestController::class, 'index'])->middleware(['bank.auth']);
Route::get('/interests/{id}/confirm', [SavingsInterestController::class, 'confirmForm'])->middleware(['bank.auth']);
Route::post('/interests/{id}/confirm', [SavingsInterestController::class, 'confirm'])->middleware(['bank.auth']);

// --- Simulateur de crédits ---
Route::get('/loans/simulator', [LoanController::class, 'simulatorForm'])->middleware(['bank.auth']);
Route::post('/loans/simulator', [LoanController::class, 'simulate'])->middleware(['bank.auth']);

// --- Crédits utilisateur ---
Route::get('/loans', [LoanController::class, 'myLoans'])->middleware(['bank.auth']);
Route::get('/loans/{id}', [LoanController::class, 'show'])->middleware(['bank.auth']);
Route::post('/loans/{id}/accept', [LoanController::class, 'accept'])->middleware(['bank.auth']);
Route::post('/loans/{id}/reject', [LoanController::class, 'reject'])->middleware(['bank.auth']);

// --- Modération : crédits ---
Route::get('/moderation/loans', [ModerationLoanController::class, 'index'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/loans/create', [ModerationLoanController::class, 'createForm'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans', [ModerationLoanController::class, 'create'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/loans/{id}', [ModerationLoanController::class, 'show'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/rate', [ModerationLoanController::class, 'updateRate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments', [ModerationLoanController::class, 'addInstallment'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/bulk', [ModerationLoanController::class, 'bulkInstallments'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/{iid}/duplicate', [ModerationLoanController::class, 'duplicateInstallment'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/{iid}/cancel', [ModerationLoanController::class, 'cancelInstallment'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/{iid}/reschedule', [ModerationLoanController::class, 'rescheduleInstallment'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/{iid}/penalty', [ModerationLoanController::class, 'updatePenalty'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/installments/{iid}/refund', [ModerationLoanController::class, 'refundInstallment'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/cancel', [ModerationLoanController::class, 'cancelLoan'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/delete', [ModerationLoanController::class, 'deleteLoan'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/{id}/reassign', [ModerationLoanController::class, 'reassign'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/loans/process-installments', [ModerationLoanController::class, 'processInstallments'])->middleware(['bank.auth', 'moderator']);

// --- Modération : taux d'intérêt épargne ---
Route::get('/moderation/savings-rate', [ModerationController::class, 'savingsRate'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/savings-rate', [ModerationController::class, 'setSavingsRate'])->middleware(['bank.auth', 'moderator']);
Route::get('/notifications/count', [NotificationController::class, 'unreadCount'])->middleware(['bank.auth']);
Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware(['bank.auth']);
Route::post('/notifications/delete-read', [NotificationController::class, 'deleteRead'])->middleware(['bank.auth']);
Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->middleware(['bank.auth']);
Route::post('/notifications/{id}/delete', [NotificationController::class, 'delete'])->middleware(['bank.auth']);

// --- Cartes bancaires (utilisateur) ---
Route::get('/cards', [CardController::class, 'index'])->middleware(['bank.auth']);
Route::get('/cards/create', [CardController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/cards', [CardController::class, 'create'])->middleware(['bank.auth']);
Route::post('/cards/{id}/account', [CardController::class, 'updateAccount'])->middleware(['bank.auth']);
Route::post('/cards/{id}/settings', [CardController::class, 'updateSettings'])->middleware(['bank.auth']);
Route::post('/cards/{id}/delete', [CardController::class, 'delete'])->middleware(['bank.auth']);
Route::post('/cards/{id}/toggle', [CardController::class, 'toggleStatus'])->middleware(['bank.auth']);
Route::post('/cards/{id}/override-spent', [CardController::class, 'overrideMonthlySpent'])->middleware(['bank.auth']);
Route::post('/cards/{id}/reset-spent', [CardController::class, 'resetMonthlySpent'])->middleware(['bank.auth']);
Route::get('/cards/{id}/reveal', [CardController::class, 'revealForm'])->middleware(['bank.auth']);
Route::post('/cards/{id}/reveal', [CardController::class, 'reveal'])->middleware(['bank.auth']);
Route::post('/cards/{id}/reveal-qr', [CardController::class, 'revealQr'])->middleware(['bank.auth']);

// --- Clients API (modération) ---
Route::get('/moderation/api-clients', [ApiClientController::class, 'index'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/api-clients', [ApiClientController::class, 'create'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/api-clients/{id}/revoke', [ApiClientController::class, 'revoke'])->middleware(['bank.auth', 'moderator']);

// --- API REST de paiement par carte ---

// --- API mobile (app Expo TPE) ---

// --- Terminal de paiement électronique (TPE) ---
Route::get('/pos', [PosController::class, 'index'])->middleware(['bank.auth']);
Route::post('/pos/charge', [PosController::class, 'charge'])->middleware(['bank.auth']);
Route::get('/pos/verify-card', [PosController::class, 'verifyCard'])->middleware(['bank.auth']);
Route::get('/moderation/pos-payments', [PosController::class, 'moderationIndex'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/disable', [PosController::class, 'moderationDisable'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/enable', [PosController::class, 'moderationEnable'])->middleware(['bank.auth', 'moderator']);
Route::get('/moderation/pos-payments/merchants/search', [PosController::class, 'moderationMerchantSearch'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/user/{id}/suspend', [PosController::class, 'moderationMerchantSuspend'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/user/{id}/resume', [PosController::class, 'moderationMerchantResume'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/{id}/cancel', [PosController::class, 'moderationCancel'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/pos-payments/{id}/refund', [PosController::class, 'moderationRefund'])->middleware(['bank.auth', 'moderator']);

// --- Autorisations de dépassement de découvert ---
Route::get('/moderation/overdraft-authorizations', [ModerationOverdraftController::class, 'index'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/overdraft-authorizations/create', [ModerationOverdraftController::class, 'create'])->middleware(['bank.auth', 'moderator']);
Route::post('/moderation/overdraft-authorizations/{id}/revoke', [ModerationOverdraftController::class, 'revoke'])->middleware(['bank.auth', 'moderator']);

// --- Chéquiers ---
Route::get('/checkbooks', [CheckbookController::class, 'index'])->middleware(['bank.auth']);
Route::get('/checkbooks/create', [CheckbookController::class, 'createForm'])->middleware(['bank.auth']);
Route::post('/checkbooks/create', [CheckbookController::class, 'create'])->middleware(['bank.auth']);
Route::get('/checkbooks/{id}', [CheckbookController::class, 'show'])->middleware(['bank.auth']);
Route::post('/checkbooks/{id}/oppose', [CheckbookController::class, 'oppose'])->middleware(['bank.auth']);
Route::post('/checkbooks/{checkbookId}/checks/{checkId}/confirm', [CheckbookController::class, 'confirmCheck'])->middleware(['bank.auth']);
Route::post('/checkbooks/{checkbookId}/checks/{checkId}/oppose', [CheckbookController::class, 'opposeCheck'])->middleware(['bank.auth']);

// Actions rapides depuis la page d'un compte
Route::post('/accounts/{accountId}/checks/{checkId}/confirm', [CheckbookController::class, 'confirmCheckFromAccount'])->middleware(['bank.auth']);
Route::post('/accounts/{accountId}/checks/{checkId}/oppose', [CheckbookController::class, 'opposeCheckFromAccount'])->middleware(['bank.auth']);
