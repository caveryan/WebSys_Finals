
<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
redirect('budget-plan.php');

$pageTitle = 'Savings Tracker';
$pdo = require __DIR__ . '/config/database.php';
ensure_savings_budget_schema($pdo);
$userId = current_user_id();
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!verify_csrf_token($csrfToken)) {
        $errors[] = 'Session expired. Refresh and try again.';
    }

    $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
    $amountInput = isset($_POST['amount']) ? $_POST['amount'] : null;
    $amount = filter_var($amountInput, FILTER_VALIDATE_FLOAT);
    $date = isset($_POST['saving_date']) ? (string)$_POST['saving_date'] : date('Y-m-d');
    $notes = isset($_POST['notes']) ? trim((string)$_POST['notes']) : '';

    $stmt = $pdo->prepare('SELECT project_id,project_name FROM projects WHERE project_id = ? AND user_id = ?');
    $stmt->execute(array($projectId, $userId));
    $selectedProject = $stmt->fetch();
    if (!$selectedProject) {
        $errors[] = 'Choose one of your bicycle plans.';
    }

    if ($amount === false || $amount <= 0 || $amount > 9999999999.99) {
        $errors[] = 'Enter an amount greater than zero and no more than ₱9,999,999,999.99.';
    }

    $dateObject = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        $errors[] = 'Enter a valid date.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT project_id,project_name,budget_amount FROM projects WHERE project_id=? AND user_id=? FOR UPDATE');
            $stmt->execute(array($projectId, $userId));
            $lockedProject = $stmt->fetch();

            if (!$lockedProject) {
                $pdo->rollBack();
                $errors[] = 'That build plan is no longer available. Choose another plan.';
            } elseif ((float)$lockedProject['budget_amount'] + (float)$amount > 9999999999.99) {
                $pdo->rollBack();
                $errors[] = 'This contribution would exceed the maximum build budget of ₱9,999,999,999.99.';
            } else {
                $stmt = $pdo->prepare('UPDATE projects SET budget_amount=budget_amount+? WHERE project_id=? AND user_id=?');
                $stmt->execute(array($amount, $projectId, $userId));
                $stmt = $pdo->prepare('UPDATE builder_plans SET updated_at=CURRENT_TIMESTAMP WHERE project_id=?');
                $stmt->execute(array($projectId));
                $stmt = $pdo->prepare('INSERT INTO savings_records (user_id, project_id, amount, saving_date, notes, budget_applied) VALUES (?, ?, ?, ?, ?, 1)');
                $stmt->execute(array($userId, $projectId, $amount, $date, $notes !== '' ? $notes : null));
                $pdo->commit();

                set_flash('success', money($amount) . ' was added to the build budget for ' . $lockedProject['project_name'] . '.');
                redirect('savings.php');
            }
        } catch (Exception $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Savings budget update: ' . $error->getMessage());
            $errors[] = 'Could not update this build budget. Refresh the page and try again.';
        }
    }
}

$stmt = $pdo->prepare('SELECT project_id, project_name, budget_amount FROM projects WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute(array($userId));
$projects = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT s.*, p.project_name FROM savings_records s LEFT JOIN projects p ON p.project_id = s.project_id WHERE s.user_id = ? ORDER BY s.saving_date DESC, s.saving_id DESC');
$stmt->execute(array($userId));
$records = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM savings_records WHERE user_id = ?');
$stmt->execute(array($userId));
$totalSavings = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(budget_amount),0) FROM projects WHERE user_id = ?');
$stmt->execute(array($userId));
$totalBudget = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(part.price),0) FROM project_build_parts part INNER JOIN projects p ON p.project_id=part.project_id WHERE p.user_id=?');
$stmt->execute(array($userId));
$plannedPartsTotal = (float)$stmt->fetchColumn();

$availableBudget = max(0, $totalBudget - $plannedPartsTotal);

require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <p class="eyebrow">YOUR SAVINGS GOALS</p>
        <h1>Savings Tracker</h1>
        <p>Record money saved for your bicycle build plans.</p>
    </div>
    <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
</div>

<section class="dashboard-stats savings-stats" data-guide="savings-overview">
    <article class="stat-card">
        <span>Total Savings</span>
        <h2><?= money($totalSavings) ?></h2>
        <p>All your recorded savings</p>
    </article>
    <article class="stat-card">
        <span>Combined Build Budgets</span>
        <h2><?= money($totalBudget) ?></h2>
        <p>Includes savings added to your plans</p>
    </article>
    <article class="stat-card">
        <span>Available Build Budget</span>
        <h2><?= money($availableBudget) ?></h2>
        <p>Combined plan budgets less selected part costs</p>
    </article>
</section>

<section class="content-card savings-form-card">
    <h2>Add Savings</h2>
    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endforeach; ?>

    <?php if (!$projects): ?>
        <p>Create a bicycle build plan before recording savings for it.</p>
    <?php else: ?>
        <form method="post" class="form-grid savings-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

            <div class="form-group" data-guide="savings-project">
                <label>Bicycle Build</label>
                <select name="project_id" required>
                    <option value="">Choose build</option>
                    <?php foreach ($projects as $project): ?>
                        <option value="<?= (int)$project['project_id'] ?>"><?= h($project['project_name']) ?> — Allocated budget: <?= money($project['budget_amount']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" data-guide="savings-amount">
                <label>Amount Saved (₱)</label>
                <input type="number" name="amount" min="0.01" max="9999999999.99" step="0.01" required>
            </div>

            <div class="form-group" data-guide="savings-date">
                <label>Date</label>
                <input type="date" name="saving_date" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="form-group" data-guide="savings-notes">
                <label>Notes (Optional)</label>
                <input name="notes" maxlength="255" placeholder="Example: Weekly savings">
            </div>

            <button class="btn savings-submit" type="submit" data-guide="savings-save">Record Savings</button>
        </form>
    <?php endif; ?>
</section>

<section class="dashboard-projects savings-history" data-guide="savings-history">
    <div class="section-heading savings-history-heading">
        <div>
            <h2>Savings History</h2>
            <p>Your recorded savings entries.</p>
        </div>
        <a href="<?= h(url('savings-history.php')) ?>" class="savings-history-full-link">View Full History →</a>
    </div>

    <?php if (!$records): ?>
        <div class="empty-state">No savings records yet.</div>
    <?php else: ?>
        <div class="history-vertical-slider">
            <div class="history-vertical-viewport">
                <div class="history-vertical-track">
                    <?php foreach ($records as $record): ?>
                        <article class="history-vertical-slide">
                            <div class="history-vertical-info">
                                <strong><?= h($record['project_name'] ? $record['project_name'] : 'Unassigned build') ?></strong>
                                <p><?= h($record['notes'] ? $record['notes'] : 'Savings contribution') ?></p>
                                <small><?= h($record['saving_date']) ?></small>
                            </div>
                            <strong class="history-vertical-amount"><?= money($record['amount']) ?></strong>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (count($records) > 1): ?>
                <p class="history-vertical-hint">Scroll up or down to browse your savings records</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
