
<?php
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pageTitle = 'Reports';
$pdo = require __DIR__ . '/../config/database.php';
ensure_savings_budget_schema($pdo);

$stmt = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM bicycles) AS total_bicycles,
        COUNT(*) AS total_projects,
        COALESCE(SUM(budget_amount), 0) AS total_budget
    FROM projects
");
$reportStats = $stmt->fetch();
$totalUsers = (int)$reportStats['total_users'];
$totalBicycles = (int)$reportStats['total_bicycles'];

$stmt = $pdo->query("
    SELECT user_id, full_name, email, role, created_at
    FROM users
    ORDER BY user_id DESC
    LIMIT 5
");
$recentUsers = $stmt->fetchAll();

$currentPage = 'index.php';

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-reports-page" data-guide="admin-reports-page">
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">SYSTEM OVERVIEW</span>
            <h1>Reports</h1>
            <p>Monitor your Bicycle Budgeting System at a glance.</p>
            <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
        </div>
        <div class="admin-heading-icon">▦</div>
    </div>

    <div class="admin-report-grid" data-guide="admin-reports-summary">
        <a href="<?= h(url('admin/users.php')) ?>" class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon users-icon">♙</span>
                <span class="admin-report-arrow">↗</span>
            </div>
            <span class="admin-report-label">TOTAL USERS</span>
            <strong class="admin-report-number"><?= number_format($totalUsers) ?></strong>
            <span class="admin-report-description">All registered accounts in the system</span>
            <span class="admin-report-link">Go to User Management <span>→</span></span>
        </a>

        <a href="<?= h(url('admin/bicycles.php')) ?>" class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon bicycles-icon">🚲</span>
                <span class="admin-report-arrow">↗</span>
            </div>
            <span class="admin-report-label">TOTAL BICYCLES</span>
            <strong class="admin-report-number"><?= number_format($totalBicycles) ?></strong>
            <span class="admin-report-description">Bicycles registered by all users</span>
            <span class="admin-report-link">View All Bicycles <span>→</span></span>
        </a>

        <a href="<?= h(url('admin/build-plans.php')) ?>" class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon plans-icon">▤</span>
                <span class="admin-report-arrow">↗</span>
            </div>
            <span class="admin-report-label">TOTAL BUILD PLANS</span>
            <strong class="admin-report-number"><?= number_format((int)$reportStats['total_projects']) ?></strong>
            <span class="admin-report-description">Saved build plans from all users</span>
            <span class="admin-report-link">View All Build Plans <span>→</span></span>
        </a>

        <a href="<?= h(url('admin/build-plans.php')) ?>" class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon budget-icon">₱</span>
                <span class="admin-report-arrow">↗</span>
            </div>
            <span class="admin-report-label">TOTAL PLANNED BUDGET</span>
            <strong class="admin-report-number admin-budget-number">₱<?= number_format((float)$reportStats['total_budget'], 2) ?></strong>
            <span class="admin-report-description">Combined planned budget of all users</span>
            <span class="admin-report-link">View Budget Details <span>→</span></span>
        </a>
    </div>

    <section class="admin-recent-panel" data-guide="admin-reports-recent-users">
        <div class="admin-panel-heading">
            <div>
                <span class="admin-eyebrow">LATEST ACTIVITY</span>
                <h2>Recently Registered Users</h2>
                <p>The latest accounts added to the system.</p>
            </div>
            <a href="<?= h(url('admin/users.php')) ?>" class="admin-view-all">View All Users <span>→</span></a>
        </div>

        <div class="table-responsive">
            <table class="data-table admin-recent-table">
                <thead>
                    <tr>
                        <th>USER</th>
                        <th>EMAIL ADDRESS</th>
                        <th>ACCOUNT TYPE</th>
                        <th>DATE REGISTERED</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recentUsers)): ?>
                        <?php foreach ($recentUsers as $user): ?>
                            <tr>
                                <td>
                                    <div class="admin-table-user">
                                        <span class="admin-table-avatar"><?= h(strtoupper(substr($user['full_name'], 0, 1))) ?></span>
                                        <strong><?= h($user['full_name']) ?></strong>
                                    </div>
                                </td>
                                <td><?= h($user['email']) ?></td>
                                <td><span class="admin-role-pill"><?= h(ucfirst($user['role'])) ?></span></td>
                                <td><?= !empty($user['created_at']) ? h(date('M d, Y', strtotime($user['created_at']))) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4">No registered users found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
