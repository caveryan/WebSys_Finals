<?php
require_once __DIR__ . '/includes/functions.php';
require_login();

$pageTitle = 'Build Purchases';
$pdo = require __DIR__ . '/config/database.php';
ensure_build_part_payment_schema($pdo);
$userId = current_user_id();
$errors = array();
$selectedProjectId = max(0, (int)(isset($_GET['project']) ? $_GET['project'] : 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedProjectId = max(0, (int)(isset($_POST['project_id']) ? $_POST['project_id'] : 0));
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if (!verify_csrf_token(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        $errors[] = 'Session expired. Refresh this page and try again.';
    } elseif ($selectedProjectId <= 0) {
        $errors[] = 'Choose one of your build plans first.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT project_id,status FROM projects WHERE project_id=? AND user_id=? LIMIT 1');
            $stmt->execute(array($selectedProjectId, $userId));
            $ownedProject = $stmt->fetch();

            if (!$ownedProject) {
                $errors[] = 'That build plan was not found in your account.';
            } elseif ($action === 'set_payment') {
                $paymentStatus = isset($_POST['payment_status']) ? (string)$_POST['payment_status'] : '';
                if (!in_array($paymentStatus, array('0', '1'), true)) {
                    $errors[] = 'Choose whether the selected parts are paid or still planned.';
                }
                $paid = $paymentStatus === '1' ? 1 : 0;
                $partIds = isset($_POST['part_ids']) && is_array($_POST['part_ids']) ? $_POST['part_ids'] : array();
                $partIds = array_values(array_unique(array_filter(array_map('intval', $partIds), function ($id) { return $id > 0; })));

                if (!$errors && !$partIds) {
                    $errors[] = 'Select one or more planned parts first.';
                } elseif (!$errors) {
                    $pdo->beginTransaction();
                    $placeholders = implode(',', array_fill(0, count($partIds), '?'));
                    $params = array_merge(array($selectedProjectId), $partIds);
                    $stmt = $pdo->prepare('SELECT build_part_id,component_label,product_title,brand,price,is_paid FROM project_build_parts WHERE project_id=? AND build_part_id IN (' . $placeholders . ') FOR UPDATE');
                    $stmt->execute($params);
                    $selectedParts = $stmt->fetchAll();
                    $ownedPartIds = array_map(function ($part) { return (int)$part['build_part_id']; }, $selectedParts);

                    if (count($ownedPartIds) !== count($partIds)) {
                        throw new RuntimeException('Some selected parts no longer belong to this build.');
                    }

                    $historyInsert = $pdo->prepare('INSERT INTO project_build_purchase_history (user_id,project_id,event_type,component_label,product_title,brand,price) VALUES (?,?,?,?,?,?,?)');
                    foreach ($selectedParts as $part) {
                        if ((int)$part['is_paid'] === $paid) continue;
                        $historyInsert->execute(array(
                            $userId,
                            $selectedProjectId,
                            $paid ? 'paid' : 'planned',
                            $part['component_label'],
                            $part['product_title'],
                            $part['brand'],
                            $part['price']
                        ));
                    }

                    $updateParams = array_merge(array($paid, $paid, $selectedProjectId), $partIds);
                    $stmt = $pdo->prepare(
                        'UPDATE project_build_parts SET is_paid=?, paid_at=CASE WHEN ?=1 THEN COALESCE(paid_at,NOW()) ELSE NULL END WHERE project_id=? AND build_part_id IN (' . $placeholders . ')'
                    );
                    $stmt->execute($updateParams);

                    if ($paid) {
                        $stmt = $pdo->prepare("UPDATE projects SET status=IF(status='Planning','Ongoing',status) WHERE project_id=? AND user_id=?");
                        $stmt->execute(array($selectedProjectId, $userId));
                    } else {
                        $stmt = $pdo->prepare("UPDATE projects SET status='Ongoing', end_date=NULL WHERE project_id=? AND user_id=? AND status='Completed'");
                        $stmt->execute(array($selectedProjectId, $userId));
                        if ($stmt->rowCount() > 0) {
                            $historyInsert->execute(array($userId, $selectedProjectId, 'reopened', null, null, null, 0));
                        }
                    }

                    $pdo->commit();
                    set_flash('success', $paid ? 'Selected parts are now marked as paid.' : 'Selected parts are back in your planned purchases.');
                    redirect('expenses.php?project=' . $selectedProjectId);
                }
            } elseif ($action === 'complete_build') {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT COUNT(*) AS part_count, COALESCE(SUM(is_paid=1),0) AS paid_count FROM project_build_parts WHERE project_id=?');
                $stmt->execute(array($selectedProjectId));
                $progress = $stmt->fetch();

                if ((int)$progress['part_count'] === 0 || (int)$progress['paid_count'] !== (int)$progress['part_count']) {
                    $pdo->rollBack();
                    $errors[] = 'Mark every planned part as paid before completing this build.';
                } else {
                    $stmt = $pdo->prepare("UPDATE projects SET status='Completed', end_date=COALESCE(end_date,CURDATE()) WHERE project_id=? AND user_id=? AND status<>'Completed'");
                    $stmt->execute(array($selectedProjectId, $userId));
                    if ($stmt->rowCount() > 0) {
                        $historyInsert = $pdo->prepare('INSERT INTO project_build_purchase_history (user_id,project_id,event_type) VALUES (?,?,?)');
                        $historyInsert->execute(array($userId, $selectedProjectId, 'completed'));
                    }
                    $pdo->commit();
                    set_flash('success', 'Build marked complete. Congratulations on finishing your bicycle!');
                    redirect('expenses.php?project=' . $selectedProjectId);
                }
            } elseif ($action === 'reopen_build') {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("UPDATE projects SET status='Ongoing', end_date=NULL WHERE project_id=? AND user_id=? AND status='Completed'");
                $stmt->execute(array($selectedProjectId, $userId));
                $buildWasReopened = $stmt->rowCount() > 0;
                if ($buildWasReopened) {
                    $historyInsert = $pdo->prepare('INSERT INTO project_build_purchase_history (user_id,project_id,event_type) VALUES (?,?,?)');
                    $historyInsert->execute(array($userId, $selectedProjectId, 'reopened'));
                }
                $pdo->commit();
                set_flash('success', $buildWasReopened ? 'Build reopened so you can continue updating its purchase progress.' : 'This build is already open.');
                redirect('expenses.php?project=' . $selectedProjectId);
            } else {
                $errors[] = 'Choose a valid build action.';
            }
        } catch (Exception $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Build purchase tracker: ' . $error->getMessage());
            $errors[] = 'Could not update this build. Refresh the page and try again.';
        }
    }
}

$stmt = $pdo->prepare(
    'SELECT p.project_id,p.project_name,p.budget_amount,p.status,p.end_date,
        COALESCE(NULLIF(bp.build_name,\'\'),p.project_name) AS build_name,bp.bicycle_type,
        COUNT(part.build_part_id) AS part_count,
        COALESCE(SUM(CASE WHEN part.is_paid=1 THEN 1 ELSE 0 END),0) AS paid_count,
        COALESCE(SUM(part.price),0) AS planned_total,
        COALESCE(SUM(CASE WHEN part.is_paid=1 THEN part.price ELSE 0 END),0) AS paid_total
     FROM projects p
     LEFT JOIN builder_plans bp ON bp.project_id=p.project_id
     LEFT JOIN project_build_parts part ON part.project_id=p.project_id
     WHERE p.user_id=?
     GROUP BY p.project_id,p.project_name,p.budget_amount,p.status,p.end_date,bp.build_name,bp.bicycle_type
     ORDER BY p.created_at DESC,p.project_id DESC'
);
$stmt->execute(array($userId));
$projects = $stmt->fetchAll();

$selectedProject = null;
foreach ($projects as $project) {
    if ((int)$project['project_id'] === $selectedProjectId) {
        $selectedProject = $project;
        break;
    }
}
if (!$selectedProject && $projects) {
    $selectedProject = $projects[0];
    $selectedProjectId = (int)$selectedProject['project_id'];
}

$parts = array();
$history = array();
if ($selectedProject) {
    $stmt = $pdo->prepare('SELECT * FROM project_build_parts WHERE project_id=? ORDER BY is_paid ASC,component_label ASC,build_part_id ASC');
    $stmt->execute(array($selectedProjectId));
    $parts = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT * FROM project_build_purchase_history WHERE project_id=? AND user_id=? ORDER BY history_id DESC');
    $stmt->execute(array($selectedProjectId, $userId));
    $history = $stmt->fetchAll();
}

$flash = get_flash();
$plannedTotal = $selectedProject ? (float)$selectedProject['planned_total'] : 0;
$paidTotal = $selectedProject ? (float)$selectedProject['paid_total'] : 0;
$partCount = $selectedProject ? (int)$selectedProject['part_count'] : 0;
$paidCount = $selectedProject ? (int)$selectedProject['paid_count'] : 0;
$unpaidTotal = max(0, $plannedTotal - $paidTotal);
$progressPercent = $partCount > 0 ? (int)round(($paidCount / $partCount) * 100) : 0;

function build_purchase_safe_url($value)
{
    $value = trim((string)$value);
    if ($value === '' || !filter_var($value, FILTER_VALIDATE_URL)) return '';
    $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
    return in_array($scheme, array('http', 'https'), true) ? $value : '';
}

require __DIR__ . '/includes/header.php';
?>

<div class="page-header build-purchases-header">
    <div>
        <p class="eyebrow">PLAN · BUY · BUILD</p>
        <h1>Build Purchases</h1>
        <p>Choose a build, mark the parts you have bought, and track when your bicycle is ready.</p>
    </div>
    <a class="btn" href="<?= h(url('builder/index.php')) ?>">Open Bicycle Builder</a>
</div>

<?php if ($flash): ?>
    <div class="alert <?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert error"><?= h($error) ?></div>
<?php endforeach; ?>

<section class="content-card build-purchase-selector">
    <form method="get" class="build-purchase-select-form">
        <div data-guide="expenses-project">
            <label for="purchaseProject">Select a build plan</label>
            <select id="purchaseProject" name="project" required onchange="this.form.submit()" <?= !$projects ? 'disabled' : '' ?>>
                <?php if (!$projects): ?>
                    <option value="">No build plans yet</option>
                <?php else: ?>
                    <?php foreach ($projects as $project): ?>
                        <option value="<?= (int)$project['project_id'] ?>" <?= (int)$project['project_id'] === $selectedProjectId ? 'selected' : '' ?>>
                            <?= h($project['build_name']) ?><?= $project['bicycle_type'] ? ' · ' . h($project['bicycle_type']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
    </form>
    <?php if (!$projects): ?>
        <p class="build-purchase-empty-hint">Save a build plan in Bicycle Builder first. Its selected parts will appear here.</p>
    <?php endif; ?>
</section>

<?php if ($selectedProject): ?>
    <section class="build-purchase-stats" aria-label="Selected build purchase progress" data-guide="expenses-overview">
        <article class="content-card">
            <span>Parts paid</span>
            <strong><?= number_format($paidCount) ?> / <?= number_format($partCount) ?></strong>
            <small>Selected build components</small>
        </article>
        <article class="content-card">
            <span>Paid for parts</span>
            <strong><?= money($paidTotal) ?></strong>
            <small>Parts marked as bought</small>
        </article>
        <article class="content-card">
            <span>Still planned</span>
            <strong><?= money($unpaidTotal) ?></strong>
            <small>Planned parts not yet marked paid</small>
        </article>
        <article class="content-card">
            <span>Build status</span>
            <strong><?= h($selectedProject['status']) ?></strong>
            <small><?= $partCount > 0 ? $progressPercent . '% of planned parts paid' : 'Add parts in Bicycle Builder' ?></small>
        </article>
    </section>

    <section class="content-card build-purchase-progress-card">
        <div class="build-purchase-section-heading">
            <div>
                <p class="eyebrow">BUILD PROGRESS</p>
                <h2><?= h($selectedProject['build_name']) ?></h2>
                <p><?= $selectedProject['bicycle_type'] ? h($selectedProject['bicycle_type']) . ' · ' : '' ?>Mark bought items as paid to keep this plan up to date.</p>
            </div>
            <span class="build-status-pill <?= $selectedProject['status'] === 'Completed' ? 'is-complete' : '' ?>"><?= h($selectedProject['status']) ?></span>
        </div>
        <div class="build-purchase-progress-track" role="progressbar" aria-label="Parts purchased" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $progressPercent ?>">
            <span style="width:<?= $progressPercent ?>%"></span>
        </div>
        <div class="build-purchase-progress-label">
            <span><?= number_format($paidCount) ?> of <?= number_format($partCount) ?> parts paid</span>
            <strong><?= $progressPercent ?>%</strong>
        </div>
    </section>

    <?php if (!$parts): ?>
        <section class="content-card build-purchase-empty">
            <h2>No planned parts in this build yet</h2>
            <p>Use Bicycle Builder to add the frame and other parts you plan to buy. They will show up here automatically.</p>
            <a class="btn" href="<?= h(url('builder/index.php?project=' . $selectedProjectId)) ?>">Add parts to this build</a>
        </section>
    <?php else: ?>
        <form method="post" class="build-parts-manager" data-guide="expenses-selection">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="set_payment">
            <input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">
            <div class="build-parts-toolbar" data-guide="expenses-payment-actions">
                <div>
                    <h2>Planned bicycle parts</h2>
                    <p>Select one or more parts, then mark them paid when you have bought them.</p>
                </div>
                <div class="build-parts-toolbar-actions">
                    <button class="btn build-paid-button" type="submit" name="payment_status" value="1">Mark selected paid</button>
                    <button class="btn build-unpaid-button" type="submit" name="payment_status" value="0">Return to planned</button>
                </div>
            </div>

            <div class="build-parts-list">
                <?php foreach ($parts as $part): ?>
                    <?php $imageUrl = build_purchase_safe_url($part['image_url']); $productUrl = build_purchase_safe_url($part['product_url']); ?>
                    <article class="build-purchase-part <?= (int)$part['is_paid'] === 1 ? 'is-paid' : '' ?>">
                        <label class="build-purchase-check">
                            <input type="checkbox" name="part_ids[]" value="<?= (int)$part['build_part_id'] ?>" aria-label="Select <?= h($part['component_label']) ?>">
                            <span>Select</span>
                        </label>
                        <?php if ($imageUrl): ?>
                            <img class="build-purchase-image" src="<?= h($imageUrl) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <div class="build-purchase-image build-purchase-placeholder" aria-hidden="true">🚲</div>
                        <?php endif; ?>
                        <div class="build-purchase-details">
                            <span class="build-purchase-component"><?= h($part['component_label']) ?></span>
                            <strong><?= h($part['product_title']) ?></strong>
                            <small><?= $part['brand'] ? 'Brand: ' . h($part['brand']) : 'Brand not provided' ?></small>
                            <?php if ($productUrl): ?>
                                <a href="<?= h($productUrl) ?>" target="_blank" rel="noopener noreferrer">View saved listing ↗</a>
                            <?php endif; ?>
                        </div>
                        <div class="build-purchase-part-state">
                            <strong><?= money($part['price']) ?></strong>
                            <?php if ((int)$part['is_paid'] === 1): ?>
                                <span class="build-status-pill is-complete">Paid</span>
                                <small><?= $part['paid_at'] ? 'Bought ' . h(date('M d, Y', strtotime($part['paid_at']))) : 'Marked as bought' ?></small>
                            <?php else: ?>
                                <span class="build-status-pill">Planned</span>
                                <small>Not marked as bought</small>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </form>
    <?php endif; ?>

    <section class="content-card build-completion-card" data-guide="expenses-completion">
        <?php if ($selectedProject['status'] === 'Completed'): ?>
            <div>
                <p class="eyebrow">BIKE BUILD FINISHED</p>
                <h2>Your planned build is marked complete</h2>
                <p>You can reopen it if you still need to update parts or purchase progress.</p>
            </div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">
                <input type="hidden" name="action" value="reopen_build">
                <button class="btn build-unpaid-button" type="submit">Reopen build</button>
            </form>
        <?php else: ?>
            <div>
                <p class="eyebrow">FINISH YOUR BUILD</p>
                <h2>Did you assemble the bicycle?</h2>
                <p>When all planned parts are paid and your bike is built, mark this plan complete.</p>
            </div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">
                <input type="hidden" name="action" value="complete_build">
                <button class="btn build-paid-button" type="submit" <?= !$partCount || $paidCount !== $partCount ? 'disabled' : '' ?>>Mark bike build complete</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="content-card build-purchase-history" data-guide="expenses-history">
        <div class="build-purchase-history-heading">
            <div>
                <p class="eyebrow">BUILD ACTIVITY</p>
                <h2>Purchase and build history</h2>
                <p>See when parts were marked paid or planned, and when this build was completed or reopened.</p>
            </div>
        </div>
        <?php if ($history): ?>
            <ol class="build-purchase-history-list">
                <?php foreach ($history as $entry): ?>
                    <?php
                    $eventLabels = array(
                        'paid' => 'Marked paid',
                        'planned' => 'Returned to planned',
                        'completed' => 'Build completed',
                        'reopened' => 'Build reopened'
                    );
                    $eventType = (string)$entry['event_type'];
                    $eventTime = strtotime($entry['created_at']);
                    ?>
                    <li class="build-purchase-history-entry">
                        <div class="build-purchase-history-details">
                            <span class="build-status-pill <?= in_array($eventType, array('paid','completed'), true) ? 'is-complete' : '' ?>"><?= h(isset($eventLabels[$eventType]) ? $eventLabels[$eventType] : 'Updated') ?></span>
                            <?php if ($entry['product_title']): ?>
                                <strong><?= h($entry['component_label']) ?> · <?= h($entry['product_title']) ?></strong>
                                <?php if ($entry['brand']): ?><small><?= h($entry['brand']) ?></small><?php endif; ?>
                            <?php else: ?>
                                <strong><?= h($selectedProject['build_name']) ?></strong>
                            <?php endif; ?>
                        </div>
                        <div class="build-purchase-history-meta">
                            <?php if (in_array($eventType, array('paid','planned'), true)): ?><strong><?= money($entry['price']) ?></strong><?php endif; ?>
                            <time datetime="<?= h(date('c', $eventTime)) ?>"><?= h(date('M j, Y · g:i A', $eventTime)) ?></time>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php else: ?>
            <p class="build-purchase-history-empty">No activity recorded yet. Part payment and build status updates will appear here.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
