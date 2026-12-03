<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DeferredDebitRepository;
use App\Repositories\TransactionRepository;

/**
 * Clôture de période des débits différés.
 *
 * Les opérations échues sont regroupées par couple (compte, date de fin de
 * période) et imputées en UNE seule opération de relevé, du montant net
 * (achats + frais − avoirs) : une dépense si le net est débiteur, une entrée
 * s'il est créditeur, aucune opération s'il est nul. Chaque débit différé du
 * groupe est marqué exécuté et rattaché à cette opération.
 *
 * - Compte introuvable ou désactivé : tout le groupe est annulé.
 * - Compte gelé : les débits (achats, frais) sont annulés, les avoirs restent imputés.
 * - Le relevé est exécuté même si le solde ne le couvre pas (pas de rejet).
 *
 * Utilisé par le CRON principal (ScheduledOperations) et par le batch dédié
 * (DeferredDebits), déclenchable par la modération.
 */
class DeferredDebitSettlement
{
    private AccountRepository $accounts;
    private TransactionRepository $transactions;
    private DeferredDebitRepository $deferredDebits;

    /**
     * @param callable(int $userId, int $accountId, string $type, string $title, string $body): void $notify
     * @param callable(string $message): void $log
     */
    public function __construct(
        private $notify,
        private $log,
    ) {
        $this->accounts       = new AccountRepository();
        $this->transactions   = new TransactionRepository();
        $this->deferredDebits = new DeferredDebitRepository();
    }

    /**
     * @return array{executed: int, errors: int}
     */
    public function settleDue(): array
    {
        $executed = 0;
        $errors   = 0;

        $groups = [];
        foreach ($this->deferredDebits->getDue() as $dd) {
            $groups[$dd['account_id'] . '_' . $dd['period_end_date']][] = $dd;
        }

        foreach ($groups as $group) {
            [$ok, $ko] = $this->settleGroup($group);
            $executed += $ok;
            $errors   += $ko;
        }

        return ['executed' => $executed, 'errors' => $errors];
    }

    /**
     * @param  array<int, array<string, mixed>> $group
     * @return array{0: int, 1: int} [opérations exécutées, opérations en échec]
     */
    private function settleGroup(array $group): array
    {
        $accountId     = (int) $group[0]['account_id'];
        $periodEndDate = (string) $group[0]['period_end_date'];
        $account       = $this->accounts->find($accountId);

        // Compte introuvable → annulation de tout le groupe, sans notification
        if (!$account) {
            foreach ($group as $dd) {
                $this->deferredDebits->cancel((int) $dd['id']);
                $this->log(sprintf('ERREUR débit différé #%d : compte #%d introuvable.', $dd['id'], $accountId));
            }
            return [0, count($group)];
        }

        $frozen   = $this->accounts->isFrozen($accountId);
        $disabled = !empty($account['disabled_at']);

        $retained = [];
        $fails    = [];
        foreach ($group as $dd) {
            $reason = match (true) {
                $disabled                                        => 'disabled',
                $frozen && !DeferredDebitRepository::isCredit($dd) => 'frozen',
                default                                          => null,
            };
            if ($reason === null) {
                $retained[] = $dd;
                continue;
            }
            $this->fail($dd, $accountId, $reason, $fails);
        }

        $net = array_sum(array_map(
            static fn (array $dd): float => DeferredDebitRepository::signedAmount($dd),
            $retained
        ));
        $net = round($net, 2);

        $txId = null;
        if ($retained !== [] && $net != 0.0) {
            $balanceBefore = $this->accounts->getBalance($accountId);
            try {
                $txId = $this->transactions->addTransaction(
                    $accountId,
                    $net < 0 ? 'expense' : 'income',
                    abs($net),
                    TransactionRepository::DEFERRED_STATEMENT_CATEGORY,
                    self::statementComment($periodEndDate, count($retained)),
                    (int) $account['user_id']
                );
            } catch (\Throwable $e) {
                $txId = 0;
                $this->log(sprintf('ERREUR relevé différé compte #%d : %s', $accountId, $e->getMessage()));
            }

            if (!$txId) {
                foreach ($retained as $dd) {
                    $this->fail($dd, $accountId, 'tx_creation_failed', $fails);
                }
                $retained = [];
            } elseif ($net < 0 && AccountRepository::crossedAlertThreshold($account, $balanceBefore, $balanceBefore + $net)) {
                ($this->notify)(
                    (int) $account['user_id'], $accountId, 'balance_alert',
                    'Seuil d\'alerte atteint — ' . ($account['name'] ?? ''),
                    sprintf(
                        'Le solde de votre compte « %s » est passé sous le seuil d\'alerte de %s %s. Solde actuel : %s %s.',
                        $account['name'] ?? '',
                        number_format((float) $account['balance_alert_threshold'], 2, ',', ' '),
                        $account['currency'] ?? '',
                        number_format($balanceBefore + $net, 2, ',', ' '),
                        $account['currency'] ?? ''
                    )
                );
            }
        }

        foreach ($retained as $dd) {
            $this->deferredDebits->markExecuted((int) $dd['id'], $txId ?: null);
            AuditLogRepository::log(null, 'deferred_debit.exec', [
                'deferred_debit_id' => (int) $dd['id'],
                'amount'            => (float) $dd['amount'],
                'kind'              => $dd['kind'] ?? DeferredDebitRepository::KIND_PURCHASE,
                'tx_id'             => $txId ?: null,
            ], targetAccountId: $accountId);
        }

        if ($retained !== []) {
            $this->log(sprintf(
                'Relevé différé compte #%d, période du %s : %d opération(s), net %+.2f%s.',
                $accountId, $periodEndDate, count($retained), $net, $txId ? ' (opération #' . $txId . ')' : ''
            ));
        }

        $this->notifySummary($account, $periodEndDate, count($group), $retained, $net, $fails);

        return [count($retained), count($fails)];
    }

    public static function statementComment(string $periodEndDate, int $count): string
    {
        return sprintf(
            'Relevé carte à débit différé — période close le %s — %d opération%s',
            date('d/m/Y', strtotime($periodEndDate)),
            $count,
            $count > 1 ? 's' : ''
        );
    }

    /**
     * @param array<string, mixed>             $dd
     * @param array<int, array<string, mixed>> $fails
     */
    private function fail(array $dd, int $accountId, string $reason, array &$fails): void
    {
        $id = (int) $dd['id'];
        $this->deferredDebits->cancel($id);
        AuditLogRepository::log(null, 'deferred_debit.cancel', [
            'deferred_debit_id' => $id,
            'amount'            => (float) $dd['amount'],
            'reason'            => $reason,
        ], targetAccountId: $accountId);
        $this->log(sprintf('ERREUR débit différé #%d (compte #%d) : %s.', $id, $accountId, $reason));
        $fails[] = ['reason' => $reason, 'amount' => (float) $dd['amount'], 'category' => $dd['category']];
    }

    /**
     * @param array<string, mixed>             $account
     * @param array<int, array<string, mixed>> $retained
     * @param array<int, array<string, mixed>> $fails
     */
    private function notifySummary(array $account, string $periodEndDate, int $total, array $retained, float $net, array $fails): void
    {
        $currency = $account['currency'] ?? '';
        $lines = [
            sprintf('Fin de période du %s pour le compte « %s » :', date('d/m/Y', strtotime($periodEndDate)), $account['name'] ?? ''),
            sprintf('• %d opération(s) regroupée(s) sur %d.', count($retained), $total),
        ];
        if ($retained !== []) {
            $lines[] = $net == 0.0
                ? '• Montant net nul : aucune opération imputée.'
                : sprintf('• Montant %s en une seule opération : %s %s.', $net < 0 ? 'débité' : 'crédité', fmt_number(abs($net)), $currency);
        }
        if ($fails !== []) {
            $lines[] = sprintf('• %d opération(s) annulée(s) :', count($fails));
            foreach ($fails as $f) {
                $lines[] = sprintf('  – %s %s (%s) : %s.', fmt_number($f['amount']), $currency, $f['category'], match ($f['reason']) {
                    'frozen'   => 'compte gelé',
                    'disabled' => 'compte désactivé',
                    default    => 'erreur technique',
                });
            }
        }

        ($this->notify)(
            (int) $account['user_id'], (int) $account['id'], 'deferred_debit_period_end',
            sprintf('Clôture de période — débits différés du %s', date('d/m/Y', strtotime($periodEndDate))),
            implode("\n", $lines)
        );
    }

    private function log(string $message): void
    {
        ($this->log)(sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $message));
    }
}
