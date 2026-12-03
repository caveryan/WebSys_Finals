<?php
require_once __DIR__ . '/includes/functions.php';
require_login();

$pageTitle = 'Build Budget';
$pdo = require __DIR__ . '/config/database.php';
ensure_savings_budget_schema($pdo);
ensure_build_plan_history_schema($pdo);
$userId = current_user_id();
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $projectId = max(0, (int)(isset($_POST['project_id']) ? $_POST['project_id'] : 0));
    $direction = isset($_POST['direction']) ? (string)$_POST['direction'] : '';
    $amount = filter_var(isset($_POST['amount']) ? $_POST['amount'] : null, FILTER_VALIDATE_FLOAT);
    $notes = trim((string)(isset($_POST['notes']) ? $_POST['notes'] : ''));

    if (!verify_csrf_token(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        $errors[] = 'Session expired. Refresh and try again.';
    }
    if ($projectId <= 0) $errors[] = 'Choose one of your bike plans.';
    if (!in_array($direction, array('increase', 'decrease'), true)) $errors[] = 'Choose whether to increase or decrease the budget.';
    if ($amount !== false) $amount = round((float)$amount, 2);
    if ($amount === false || $amount <= 0 || $amount > 9999999999.99) $errors[] = 'Enter an amount greater than zero and no more than ₱9,999,999,999.99.';
    if (strlen($notes) > 500) $errors[] = 'Keep the note under 500 characters.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT project_id,project_name,budget_amount FROM projects WHERE project_id=? AND user_id=? FOR UPDATE');
            $stmt->execute(array($projectId, $userId));
            $plan = $stmt->fetch();

            if (!$plan) {
                $pdo->rollBack();
                $errors[] = 'That bike plan is no longer available. Choose another plan.';
            } else {
                $previousBudget = (float)$plan['budget_amount'];
                $change = (float)$amount * ($direction === 'increase' ? 1 : -1);
                $newBudget = round($previousBudget + $change, 2);
                if ($newBudget < 0) {
                    $pdo->rollBack();
                    $errors[] = 'The budget cannot be reduced below ₱0.00.';
                } elseif ($newBudget > 9999999999.99) {
                    $pdo->rollBack();
                    $errors[] = 'This change would exceed the supported maximum budget.';
                } else {
                    $stmt = $pdo->prepare('UPDATE projects SET budget_amount=? WHERE project_id=? AND user_id=?');
                    $stmt->execute(array(number_format($newBudget, 2, '.', ''), $projectId, $userId));
                    $stmt = $pdo->prepare('UPDATE builder_plans SET updated_at=CURRENT_TIMESTAMP WHERE project_id=?');
                    $stmt->execute(array($projectId));
                    $eventType = $direction === 'increase' ? 'budget_increased' : 'budget_decreased';
                    $description = $notes !== '' ? $notes : ($direction === 'increase' ? 'Build budget increased.' : 'Build budget decreased.');
                    record_build_plan_history($pdo, $userId, $projectId, $eventType, $plan['project_name'], $description, $amount, $previousBudget, $newBudget);
                    $pdo->commit();
                    set_flash('success', 'The budget for ' . $plan['project_name'] . ' is now ' . money($newBudget) . '.');
                    redirect('budget-plan.php');
                }
            }
        } catch (Exception $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Build budget update: ' . $error->getMessage());
            $errors[] = 'Could not update this build budget. Refresh and try again.';
        }
    }
}

$stmt = $pdo->prepare('SELECT p.project_id,p.project_name,p.budget_amount,COALESCE(NULLIF(bp.build_name,\'\'),p.project_name) AS build_name FROM projects p LEFT JOIN builder_plans bp ON bp.project_id=p.project_id WHERE p.user_id=? ORDER BY p.created_at DESC,p.project_id DESC');
$stmt->execute(array($userId));
$plans = $stmt->fetchAll();
$totalBudget = array_sum(array_map(function ($plan) { return (float)$plan['budget_amount']; }, $plans));
$stmt = $pdo->prepare('SELECT COALESCE(SUM(part.price),0) FROM project_build_parts part INNER JOIN projects p ON p.project_id=part.project_id WHERE p.user_id=?');
$stmt->execute(array($userId));
$plannedParts = (float)$stmt->fetchColumn();
$availableBudget = $totalBudget - $plannedParts;
$flash = get_flash();

require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <p class="eyebrow">PLAN YOUR BIKE BUDGET</p>
        <h1>Build Budget</h1>
        <p>Choose a bike plan and increase or decrease its allocated budget. Every change is saved in Build History.</p>
    </div>
    <div><button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button> <a class="btn" href="<?= h(url('build-history.php')) ?>" data-guide="budget-history-link">View Build History</a></div>
</div>

<?php if ($flash): ?><div class="alert <?= h($flash['type']) ?>"><?= h($flash['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert error"><?= h($error) ?></div><?php endforeach; ?>

<section class="dashboard-stats" data-guide="savings-overview">
    <article class="stat-card"><span>Plans</span><h2><?= number_format(count($plans)) ?></h2><p>Your saved bike plans</p></article>
    <article class="stat-card"><span>Combined Build Budgets</span><h2><?= money($totalBudget) ?></h2><p>Current budget across your plans</p></article>
    <article class="stat-card"><span>Available Build Budget</span><h2><?= money($availableBudget) ?></h2><p>Combined plan budgets minus selected part costs</p></article>
</section>

<section class="content-card">
    <h2>Adjust a Plan Budget</h2>
    <?php if (!$plans): ?>
        <p>Create a bike plan in the Bicycle Builder before adjusting its budget.</p>
        <a class="btn" href="<?= h(url('builder/index.php')) ?>">Open Bicycle Builder</a>
    <?php else: ?>
        <form method="post" class="form-grid" onsubmit="return confirm('Are you sure you want to update this plan budget?');">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <div class="form-group" data-guide="savings-project">
                <label for="budgetPlan">Bike Plan</label>
                <select id="budgetPlan" name="project_id" required>
                    <option value="">Choose bike plan</option>
                    <?php foreach ($plans as $plan): ?>
                        <option value="<?= (int)$plan['project_id'] ?>" <?= (int)(isset($_POST['project_id']) ? $_POST['project_id'] : 0) === (int)$plan['project_id'] ? 'selected' : '' ?>><?= h($plan['build_name']) ?> — <?= money($plan['budget_amount']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" data-guide="savings-direction">
                <label for="budgetDirection">Budget change</label>
                <select id="budgetDirection" name="direction" required>
                    <option value="increase">Increase budget</option>
                    <option value="decrease" <?= isset($_POST['direction']) && $_POST['direction'] === 'decrease' ? 'selected' : '' ?>>Decrease budget</option>
                </select>
            </div>
            <div class="form-group" data-guide="savings-amount">
                <label for="budgetAmount">Amount (₱)</label>
                <input id="budgetAmount" type="number" name="amount" min="0.01" max="9999999999.99" step="0.01" value="<?= h(isset($_POST['amount']) ? $_POST['amount'] : '') ?>" required>
            </div>
            <div class="form-group" data-guide="savings-notes">
                <label for="budgetNotes">Note (optional)</label>
                <input id="budgetNotes" name="notes" maxlength="500" value="<?= h(isset($_POST['notes']) ? $_POST['notes'] : '') ?>" placeholder="Example: Added money to the frame budget">
            </div>
            <button class="btn" type="submit" data-guide="budget-update">Update Plan Budget</button>
        </form>
    <?php endif; ?>
</section>

<section class="content-card">
    <div class="section-heading"><div><h2>Your Bike Plan Budgets</h2><p>Current allocated budget for each saved plan.</p></div></div>
    <?php if (!$plans): ?>
        <p>No bike plans yet.</p>
    <?php else: ?>
        <div class="table-responsive"><table>
            <thead><tr><th>Bike Plan</th><th>Allocated Budget</th><th></th></tr></thead>
            <tbody><?php foreach ($plans as $plan): ?>
                <tr><td><?= h($plan['build_name']) ?></td><td><?= money($plan['budget_amount']) ?></td><td><a href="<?= h(url('builder/index.php?project_id=' . (int)$plan['project_id'])) ?>">Edit plan</a></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
