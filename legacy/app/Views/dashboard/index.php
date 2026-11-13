<?php
$ownEventAccounts = array_values(array_filter($ownAccounts, fn(array $a) => ($a['type'] ?? '') === 'event'));
$ownRegularAccounts = array_values(array_filter($ownAccounts, fn(array $a) => ($a['type'] ?? '') !== 'event'));

$internalEventAccounts = array_values(array_filter($internalAccounts ?? [], fn(array $a) => ($a['type'] ?? '') === 'event'));
$internalRegularAccounts = array_values(array_filter($internalAccounts ?? [], fn(array $a) => ($a['type'] ?? '') !== 'event'));

$sharedEventAccounts = array_values(array_filter($sharedAccounts, fn(array $a) => ($a['type'] ?? '') === 'event'));
$sharedRegularAccounts = array_values(array_filter($sharedAccounts, fn(array $a) => ($a['type'] ?? '') !== 'event'));

$eventAccountsCount = count($ownEventAccounts) + count($internalEventAccounts) + count($sharedEventAccounts);
?>

<?php
$card = function (array $account, string $variant): void {
    include __DIR__ . '/_account_card.php';
};
$pendingDelta = 0.0;
foreach ($ownRegularAccounts as $a) {
    $pendingDelta += (float) ($a['future_balance'] ?? $a['balance']) - (float) $a['balance'];
}
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-bank2" aria-hidden="true"></i> Tableau de bord</h1>
        <p class="page-description">Bienvenue, <?= e(current_username()) ?>. Voici un aperçu de vos comptes.</p>
    </div>
    <?php if (!$isMinor): ?>
    <a href="/accounts/create" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nouveau compte</a>
    <?php endif; ?>
</div>

<!-- Synthèse -->
<div class="stats-grid">
    <div class="stat-card stat-card--hero">
        <div class="stat-label">Solde total personnel</div>
        <div class="stat-value"><?= fmt_amount_smart($totalBalance) ?> €</div>
        <?php if (abs($pendingDelta) > 0.001): ?>
            <div class="stat-sub"><i class="bi bi-clock" aria-hidden="true"></i> <?= $pendingDelta > 0 ? '+' : '' ?><?= fmt_amount_smart($pendingDelta) ?> € à venir</div>
        <?php endif; ?>
    </div>
    <div class="stat-card">
        <div class="stat-label">Mes comptes</div>
        <div class="stat-value"><?= count($ownRegularAccounts) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Comptes partagés</div>
        <div class="stat-value"><?= count($sharedRegularAccounts) ?></div>
    </div>
    <?php if ($eventAccountsCount > 0): ?>
    <div class="stat-card">
        <div class="stat-label">Comptes événementiels</div>
        <div class="stat-value"><?= $eventAccountsCount ?></div>
    </div>
    <?php endif; ?>
    <?php if (!empty($internalRegularAccounts)): ?>
    <div class="stat-card">
        <div class="stat-label">Comptes internes (test)</div>
        <div class="stat-value"><?= count($internalRegularAccounts) ?></div>
    </div>
    <?php endif; ?>
</div>

<!-- Mes comptes -->
<h2 class="section-title">
    <i class="bi bi-wallet2" aria-hidden="true"></i> Mes comptes
    <?php if (!empty($ownRegularAccounts)): ?><span class="section-count"><?= count($ownRegularAccounts) ?></span><?php endif; ?>
</h2>

<?php if (empty($ownRegularAccounts)): ?>
    <div class="empty-state">
        <div class="empty-icon"><i class="bi bi-bank" aria-hidden="true"></i></div>
        <?php if ($isMinor): ?>
            <p>Aucun compte bancaire ouvert pour le moment.</p>
            <p class="text-muted text-small">Les comptes mineurs sont ouverts par la modération.</p>
        <?php else: ?>
            <p>Vous n'avez pas encore de compte bancaire.</p>
            <a href="/accounts/create" class="btn btn-primary">Créer mon premier compte</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card-grid">
        <?php foreach ($ownRegularAccounts as $account) { $card($account, 'own'); } ?>
    </div>
<?php endif; ?>

<!-- Comptes partagés et sous tutelle -->
<?php if (!empty($sharedRegularAccounts)): ?>
    <h2 class="section-title">
        <i class="bi bi-people" aria-hidden="true"></i> Comptes partagés &amp; sous tutelle
        <span class="section-count"><?= count($sharedRegularAccounts) ?></span>
    </h2>
    <div class="card-grid">
        <?php foreach ($sharedRegularAccounts as $account) { $card($account, 'shared'); } ?>
    </div>
<?php endif; ?>

<?php if ($eventAccountsCount > 0): ?>
    <h2 class="section-title section-title--event">
        <i class="bi bi-calendar2-week" aria-hidden="true"></i> Comptes événementiels
        <span class="section-count"><?= $eventAccountsCount ?></span>
    </h2>
    <div class="section-note section-note--event">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>Valables uniquement jusqu'à la fin de l'événement, non reconductibles.</span>
    </div>
    <div class="card-grid">
        <?php foreach ($ownEventAccounts as $account) { $card($account, 'event-own'); } ?>
        <?php foreach ($internalEventAccounts as $account) { $card($account, 'event-internal'); } ?>
        <?php foreach ($sharedEventAccounts as $account) { $card($account, 'event-shared'); } ?>
    </div>
<?php endif; ?>

<?php if (!empty($eventLeaderboard)): ?>
    <h2 class="section-title section-title--event">
        <i class="bi bi-trophy" aria-hidden="true"></i> Classement événementiel
    </h2>
    <div class="table-responsive leaderboard mb-3">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Rang</th>
                    <th scope="col">Compte</th>
                    <th scope="col">Prestige</th>
                    <th scope="col" class="amount">Revenu / min</th>
                    <th scope="col" class="amount">Améliorations</th>
                    <th scope="col" class="amount">Investissement</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($eventLeaderboard as $entry): ?>
                    <tr>
                        <td>
                            <?php $rank = (int) $entry['rank']; ?>
                            <span class="badge <?= $rank === 1 ? 'badge-gold' : 'badge-neutral' ?>">#<?= $rank ?></span>
                        </td>
                        <td><strong><?= e($entry['name']) ?></strong></td>
                        <td><?= e($entry['prestige_tier']) ?></td>
                        <td class="amount text-success">+<?= fmt_amount_smart((float) $entry['income_per_minute']) ?> €</td>
                        <td class="amount"><?= (int) $entry['owned_upgrades_count'] ?></td>
                        <td class="amount"><?= fmt_amount_smart((float) $entry['total_spent']) ?> €</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Comptes internes de modération -->
<?php if (!empty($internalRegularAccounts)): ?>
    <h2 class="section-title section-title--internal">
        <i class="bi bi-tools" aria-hidden="true"></i> Comptes internes (test)
        <span class="section-count"><?= count($internalRegularAccounts) ?></span>
    </h2>
    <div class="section-note section-note--internal">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>Réservés à la modération : toutes les opérations sont autorisées, partage impossible.</span>
    </div>
    <div class="card-grid">
        <?php foreach ($internalRegularAccounts as $account) { $card($account, 'internal'); } ?>
    </div>
<?php endif; ?>
