<?php
require_once __DIR__ . '/includes/functions.php';
require_login();

$pageTitle = 'Build History';
$pdo = require __DIR__ . '/config/database.php';
ensure_savings_budget_schema($pdo);
ensure_build_part_payment_schema($pdo);
ensure_build_plan_history_schema($pdo);
$userId = current_user_id();
$requestedView = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['view']) ? $_POST['view'] : (isset($_GET['view']) ? $_GET['view'] : 'plans');
$view = $requestedView === 'parts' ? 'parts' : 'plans';
$viewQuery = '?view=' . $view;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        set_flash('error', 'Session expired. Refresh and try again.');
        redirect('build-history.php' . $viewQuery);
    }
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    if ($action === 'clear_history') {
        try {
            $pdo->beginTransaction();
            $table = $view === 'parts' ? 'project_build_purchase_history' : 'build_plan_history';
            $stmt = $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=?');
            $stmt->execute(array($userId));
            $pdo->commit();
            set_flash('success', $view === 'parts' ? 'Parts purchase history was cleared.' : 'Plan and budget history was cleared.');
        } catch (Exception $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Build history clear: ' . $error->getMessage());
            set_flash('error', 'Could not clear this history. Refresh and try again.');
        }
    } elseif ($action === 'delete_entry') {
        $historyId = max(0, (int)(isset($_POST['history_id']) ? $_POST['history_id'] : 0));
        $source = isset($_POST['source']) ? (string)$_POST['source'] : '';
        if ($historyId > 0 && $source === 'plan') {
            $stmt = $pdo->prepare('DELETE FROM build_plan_history WHERE history_id=? AND user_id=?');
            $stmt->execute(array($historyId, $userId));
        } elseif ($historyId > 0 && $source === 'purchase') {
            $stmt = $pdo->prepare('DELETE FROM project_build_purchase_history WHERE history_id=? AND user_id=?');
            $stmt->execute(array($historyId, $userId));
        }
        set_flash('success', 'History entry deleted.');
    }
    redirect('build-history.php' . $viewQuery);
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM build_plan_history WHERE user_id=?');
$stmt->execute(array($userId));
$planHistoryCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM project_build_purchase_history WHERE user_id=?');
$stmt->execute(array($userId));
$purchaseHistoryCount = (int)$stmt->fetchColumn();
$planHistory = array();
$purchaseHistory = array();
if ($view === 'plans') {
    $stmt = $pdo->prepare('SELECT * FROM build_plan_history WHERE user_id=? ORDER BY created_at DESC,history_id DESC');
    $stmt->execute(array($userId));
    $planHistory = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare("SELECT h.*,COALESCE(NULLIF(bp.build_name,''),p.project_name,'Deleted bike plan') AS plan_name
        FROM project_build_purchase_history h
        LEFT JOIN projects p ON p.project_id=h.project_id
        LEFT JOIN builder_plans bp ON bp.project_id=p.project_id
        WHERE h.user_id=? ORDER BY h.created_at DESC,h.history_id DESC");
    $stmt->execute(array($userId));
    $purchaseHistory = $stmt->fetchAll();
}
$flash = get_flash();
$eventLabels = array(
    'created' => 'Bike plan created',
    'edited' => 'Bike plan edited',
    'budget_increased' => 'Budget increased',
    'budget_decreased' => 'Budget decreased',
    'deleted' => 'Bike plan deleted'
);
$purchaseLabels = array(
    'paid' => 'Part marked paid',
    'planned' => 'Part returned to planned',
    'completed' => 'Bike build completed',
    'reopened' => 'Bike build reopened'
);

require __DIR__ . '/includes/header.php';
?>
<?php
$activeCount = $view === 'parts' ? $purchaseHistoryCount : $planHistoryCount;
$clearPrompt = $view === 'parts' ? 'Clear all parts purchase history? Your bike plans and purchases will stay unchanged.' : 'Clear all plan and budget history? Your bike plans and budgets will stay unchanged.';
?>
<main class="build-history-page">
    <header class="build-history-toolbar">
        <div class="build-history-toolbar-top">
            <div>
                <p class="eyebrow">PLAN · BUDGET · PURCHASE</p>
                <h1>Build History</h1>
                <p>Choose which activity history to review.</p>
            </div>
            <form method="post" class="build-history-clear" onsubmit="return confirm(<?= h(json_encode($clearPrompt)) ?>);">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="clear_history">
                <input type="hidden" name="view" value="<?= h($view) ?>">
                <button class="btn" type="submit" <?= $activeCount === 0 ? 'disabled' : '' ?>>Clear History</button>
            </form>
        </div>
        <nav class="build-history-tabs" aria-label="Choose history">
            <a href="<?= h(url('build-history.php?view=plans')) ?>" class="<?= $view === 'plans' ? 'active' : '' ?>" <?= $view === 'plans' ? 'aria-current="page"' : '' ?>>
                <span>Plan &amp; Budget History</span><small><?= number_format($planHistoryCount) ?> entries</small>
            </a>
            <a href="<?= h(url('build-history.php?view=parts')) ?>" class="<?= $view === 'parts' ? 'active' : '' ?>" <?= $view === 'parts' ? 'aria-current="page"' : '' ?>>
                <span>Parts Purchase History</span><small><?= number_format($purchaseHistoryCount) ?> entries</small>
            </a>
        </nav>
    </header>

    <?php if ($flash): ?><div class="alert <?= h($flash['type']) ?>"><?= h($flash['message']) ?></div><?php endif; ?>

    <section class="content-card build-history-panel">
        <div class="build-history-panel-heading">
            <div>
                <p class="eyebrow"><?= $view === 'parts' ? 'PARTS ACTIVITY' : 'PLAN ACTIVITY' ?></p>
                <h2><?= $view === 'parts' ? 'Parts Purchase History' : 'Plan & Budget History' ?></h2>
                <p><?= $view === 'parts' ? 'Payment and build-completion updates from Build Purchases.' : 'Bike plan creation, edits, deletions, and budget increases or decreases.' ?></p>
            </div>
            <a class="btn" href="<?= h(url($view === 'parts' ? 'expenses.php' : 'budget-plan.php')) ?>"><?= $view === 'parts' ? 'Open Build Purchases' : 'Manage Build Budget' ?></a>
        </div>

        <div class="build-history-scroll" tabindex="0" aria-label="Scrollable <?= $view === 'parts' ? 'parts purchase' : 'plan and budget' ?> history">
            <div class="build-history-scroll-content">
                <?php if ($activeCount === 0): ?>
                    <div class="build-history-empty"><strong>No history yet</strong><p><?= $view === 'parts' ? 'Mark planned parts as paid to start a purchase history.' : 'Create or update a bike plan, or change its budget, to start a history.' ?></p></div>
                <?php elseif ($view === 'plans'): ?>
                    <ol class="build-history-list">
                        <?php foreach ($planHistory as $entry): ?>
                            <?php $eventType = (string)$entry['event_type']; $eventTime = strtotime($entry['created_at']); ?>
                            <li class="build-history-entry">
                                <div class="build-history-entry-body">
                                    <div class="build-history-entry-title">
                                        <span class="build-status-pill <?= in_array($eventType, array('created','budget_increased'), true) ? 'is-complete' : '' ?>"><?= h(isset($eventLabels[$eventType]) ? $eventLabels[$eventType] : 'Plan update') ?></span>
                                        <h3><?= h($entry['plan_name']) ?></h3>
                                    </div>
                                    <?php if ($entry['description']): ?><p><?= h($entry['description']) ?></p><?php endif; ?>
                                    <?php if ($entry['previous_budget'] !== null && $entry['new_budget'] !== null): ?>
                                        <p class="build-history-detail">Budget: <strong><?= money($entry['previous_budget']) ?> → <?= money($entry['new_budget']) ?></strong><?php if ($entry['amount'] !== null): ?> <span>(<?= $eventType === 'budget_decreased' ? '−' : '+' ?><?= money($entry['amount']) ?>)</span><?php endif; ?></p>
                                    <?php elseif (in_array($eventType, array('budget_increased','budget_decreased'), true) && $entry['amount'] !== null): ?>
                                        <p class="build-history-detail">Budget change: <strong><?= $eventType === 'budget_decreased' ? '−' : '+' ?><?= money($entry['amount']) ?></strong></p>
                                    <?php elseif ($eventType === 'created' && $entry['new_budget'] !== null): ?>
                                        <p class="build-history-detail">Starting budget: <strong><?= money($entry['new_budget']) ?></strong></p>
                                    <?php elseif ($eventType === 'deleted' && $entry['previous_budget'] !== null): ?>
                                        <p class="build-history-detail">Budget when deleted: <strong><?= money($entry['previous_budget']) ?></strong></p>
                                    <?php endif; ?>
                                </div>
                                <aside class="build-history-entry-meta">
                                    <time datetime="<?= h(date('c', $eventTime)) ?>"><?= h(date('M j, Y · g:i A', $eventTime)) ?></time>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_entry">
                                        <input type="hidden" name="source" value="plan">
                                        <input type="hidden" name="history_id" value="<?= (int)$entry['history_id'] ?>">
                                        <input type="hidden" name="view" value="plans">
                                        <button class="btn" type="submit" aria-label="Delete this plan history entry">Delete</button>
                                    </form>
                                </aside>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else: ?>
                    <ol class="build-history-list">
                        <?php foreach ($purchaseHistory as $entry): ?>
                            <?php $eventType = (string)$entry['event_type']; $eventTime = strtotime($entry['created_at']); ?>
                            <li class="build-history-entry">
                                <div class="build-history-entry-body">
                                    <div class="build-history-entry-title">
                                        <span class="build-status-pill <?= in_array($eventType, array('paid','completed'), true) ? 'is-complete' : '' ?>"><?= h(isset($purchaseLabels[$eventType]) ? $purchaseLabels[$eventType] : 'Purchase update') ?></span>
                                        <h3><?= h($entry['plan_name']) ?></h3>
                                    </div>
                                    <?php if ($entry['product_title']): ?><p><strong><?= h($entry['component_label']) ?>:</strong> <?= h($entry['product_title']) ?></p><?php endif; ?>
                                    <?php if ($entry['brand']): ?><p class="build-history-detail">Brand: <?= h($entry['brand']) ?></p><?php endif; ?>
                                    <?php if (in_array($eventType, array('paid','planned'), true)): ?><p class="build-history-detail">Part estimate: <strong><?= money($entry['price']) ?></strong></p><?php endif; ?>
                                </div>
                                <aside class="build-history-entry-meta">
                                    <time datetime="<?= h(date('c', $eventTime)) ?>"><?= h(date('M j, Y · g:i A', $eventTime)) ?></time>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_entry">
                                        <input type="hidden" name="source" value="purchase">
                                        <input type="hidden" name="history_id" value="<?= (int)$entry['history_id'] ?>">
                                        <input type="hidden" name="view" value="parts">
                                        <button class="btn" type="submit" aria-label="Delete this purchase history entry">Delete</button>
                                    </form>
                                </aside>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
