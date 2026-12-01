
<?php
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pageTitle = 'All Build Plans';
$currentPage = 'build-plans.php';

$pdo = require __DIR__ . '/../config/database.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$sql = "
    SELECT
        p.project_id,
        p.project_name,
        p.budget_amount,
        p.status,
        p.created_at,
        u.full_name,
        u.email,
        b.bicycle_name,
        bp.build_name,
        bp.bicycle_type,
        bp.bicycle_brand,
        bp.bicycle_model,
        COALESCE(parts.part_count, 0) AS part_count,
        COALESCE(parts.parts_total, 0) AS parts_total
    FROM projects p
    LEFT JOIN users u ON p.user_id = u.user_id
    LEFT JOIN bicycles b ON p.bicycle_id = b.bicycle_id
    LEFT JOIN builder_plans bp ON p.project_id = bp.project_id
    LEFT JOIN (
        SELECT
            project_id,
            COUNT(*) AS part_count,
            SUM(price) AS parts_total
        FROM project_build_parts
        GROUP BY project_id
    ) parts ON p.project_id = parts.project_id
";

$params = array();

if ($search !== '') {
    $sql .= "
        WHERE p.project_name LIKE ?
        OR bp.build_name LIKE ?
        OR bp.bicycle_type LIKE ?
        OR bp.bicycle_brand LIKE ?
        OR u.full_name LIKE ?
        OR u.email LIKE ?
    ";

    $keyword = '%' . $search . '%';

    $params = array(
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );
}

$sql .= " ORDER BY p.project_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$buildPlans = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total_plans,
        COALESCE(SUM(budget_amount), 0) AS total_budget
    FROM projects
");
$summary = $stmt->fetch();

$stmt = $pdo->query("
    SELECT COALESCE(SUM(price), 0)
    FROM project_build_parts
");
$totalPartsCost = (float)$stmt->fetchColumn();

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-reports-page admin-build-plans-page">
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">SYSTEM RECORDS</span>
            <h1>All Build Plans</h1>
            <p>View build plans and budget information from all registered users.</p>
        </div>
        <div class="admin-heading-icon">▤</div>
    </div>

    <div class="admin-report-grid">
        <div class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon plans-icon">▤</span>
            </div>
            <span class="admin-report-label">TOTAL BUILD PLANS</span>
            <strong class="admin-report-number">
                <?= number_format((int)$summary['total_plans']) ?>
            </strong>
            <span class="admin-report-description">All saved build plans</span>
        </div>

        <div class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon budget-icon">₱</span>
            </div>
            <span class="admin-report-label">TOTAL PLANNED BUDGET</span>
            <strong class="admin-report-number admin-budget-number">
                ₱<?= number_format((float)$summary['total_budget'], 2) ?>
            </strong>
            <span class="admin-report-description">Combined budget of all users</span>
        </div>

        <div class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon bicycles-icon">⚙</span>
            </div>
            <span class="admin-report-label">PLANNED PARTS COST</span>
            <strong class="admin-report-number admin-budget-number">
                ₱<?= number_format($totalPartsCost, 2) ?>
            </strong>
            <span class="admin-report-description">Combined cost of selected parts</span>
        </div>
    </div>

    <section class="admin-recent-panel">
        <div class="admin-panel-heading">
            <div>
                <span class="admin-eyebrow">BUILD PLAN DATABASE</span>
                <h2>Registered Build Plans</h2>
                <p>Build details, owners, and planned budgets.</p>
            </div>
        </div>

        <form method="GET" action="<?= h(url('admin/build-plans.php')) ?>" class="admin-bicycle-search">
            <input
                type="text"
                name="search"
                value="<?= h($search) ?>"
                placeholder="Search build name, bicycle, or owner..."
            >
            <button type="submit">Search</button>

            <?php if ($search !== ''): ?>
                <a href="<?= h(url('admin/build-plans.php')) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive">
            <table class="data-table admin-recent-table">
                <thead>
                    <tr>
                        <th>BUILD PLAN</th>
                        <th>BICYCLE</th>
                        <th>TYPE</th>
                        <th>OWNER</th>
                        <th>PARTS</th>
                        <th>PARTS COST</th>
                        <th>PLANNED BUDGET</th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($buildPlans)): ?>
                        <?php foreach ($buildPlans as $plan): ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?= h(!empty($plan['build_name']) ? $plan['build_name'] : $plan['project_name']) ?>
                                    </strong>
                                    <div class="admin-record-subtext">
                                        <?= h($plan['bicycle_brand']) ?>
                                        <?= h($plan['bicycle_model']) ?>
                                    </div>
                                </td>
                                <td>
                                    <?= h(!empty($plan['bicycle_name']) ? $plan['bicycle_name'] : '—') ?>
                                </td>
                                <td>
                                    <?= h(!empty($plan['bicycle_type']) ? $plan['bicycle_type'] : '—') ?>
                                </td>
                                <td>
                                    <strong><?= h(!empty($plan['full_name']) ? $plan['full_name'] : 'Unknown User') ?></strong>
                                    <div class="admin-record-subtext">
                                        <?= h($plan['email']) ?>
                                    </div>
                                </td>
                                <td><?= number_format((int)$plan['part_count']) ?></td>
                                <td>₱<?= number_format((float)$plan['parts_total'], 2) ?></td>
                                <td>
                                    <strong>₱<?= number_format((float)$plan['budget_amount'], 2) ?></strong>
                                </td>
                                <td>
                                    <span class="admin-role-pill">
                                        <?= h(ucfirst($plan['status'])) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8">
                                <?= $search !== '' ? 'No build plans matched your search.' : 'No build plans have been saved yet.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="admin-bicycle-footer">
            Showing <?= number_format(count($buildPlans)) ?>
            <?= count($buildPlans) === 1 ? 'build plan' : 'build plans' ?>.
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
