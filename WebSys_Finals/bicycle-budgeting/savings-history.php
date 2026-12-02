
<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
redirect('build-history.php');

$pageTitle = 'Savings History';
$pdo = require __DIR__ . '/config/database.php';
$userId = current_user_id();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM savings_records WHERE user_id = ?');
$stmt->execute(array($userId));
$totalRecords = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM savings_records WHERE user_id = ?');
$stmt->execute(array($userId));
$totalSavings = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare('
    SELECT s.saving_id, s.project_id, s.amount, s.saving_date, s.notes, p.project_name
    FROM savings_records s
    LEFT JOIN projects p ON p.project_id = s.project_id AND p.user_id = s.user_id
    WHERE s.user_id = ?
    ORDER BY s.saving_date DESC, s.saving_id DESC
');
$stmt->execute(array($userId));
$records = $stmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="page-header savings-history-page-header">
    <div>
        <p class="eyebrow">YOUR SAVINGS RECORDS</p>
        <h1>Savings History</h1>
        <p>Review all the savings contributions you have recorded for your bicycle builds.</p>
    </div>
    <a href="<?= h(url('savings.php')) ?>" class="savings-history-back-link">← Back to Savings Tracker</a>
</div>

<section class="dashboard-stats savings-history-summary">
    <article class="stat-card">
        <span>Total Savings</span>
        <h2><?= money($totalSavings) ?></h2>
        <p>All recorded contributions</p>
    </article>
    <article class="stat-card">
        <span>Total Records</span>
        <h2><?= number_format($totalRecords) ?></h2>
        <p>Number of savings entries</p>
    </article>
</section>

<section class="content-card savings-history-full-card">
    <div class="savings-history-full-heading">
        <div>
            <h2>All Savings Records</h2>
            <p>Your contributions, starting with the most recent.</p>
        </div>
        <span class="savings-history-record-count"><?= number_format($totalRecords) ?> Records</span>
    </div>

    <?php if (!$records): ?>
        <div class="savings-history-empty">
            <h3>No Savings Records Yet</h3>
            <p>Your recorded savings contributions will appear here.</p>
            <a href="<?= h(url('savings.php')) ?>" class="savings-history-back-link">Add Your First Savings Record</a>
        </div>
    <?php else: ?>
        <div class="savings-history-record-list">
            <?php foreach ($records as $record): ?>
                <article class="savings-history-record">
                    <div class="savings-history-record-details">
                        <div class="savings-history-record-date">
                            <?= h(date('M d, Y', strtotime($record['saving_date']))) ?>
                        </div>
                        <div class="savings-history-record-info">
                            <strong><?= h($record['project_name'] ? $record['project_name'] : 'Unassigned Build') ?></strong>
                            <p><?= h($record['notes'] ? $record['notes'] : 'Savings contribution') ?></p>
                            <small>Record #<?= (int)$record['saving_id'] ?></small>
                        </div>
                    </div>
                    <div class="savings-history-record-amount">
                        <span>AMOUNT SAVED</span>
                        <strong><?= money($record['amount']) ?></strong>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
