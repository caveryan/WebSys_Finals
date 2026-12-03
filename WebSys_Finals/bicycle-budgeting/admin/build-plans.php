
<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/helpers.php';
require_admin();

$pageTitle = 'All Build Plans';
$currentPage = 'build-plans.php';

$pdo = require __DIR__ . '/../config/database.php';
ensure_savings_budget_schema($pdo);

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$validStatuses = array('Planning', 'Ongoing', 'Completed', 'Cancelled');
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], $validStatuses, true)
    ? $_GET['status']
    : '';

$conditions = array();
$params = array();
if ($search !== '') {
    $conditions[] = '(
        p.project_name LIKE ?
        OR bp.build_name LIKE ?
        OR bp.bicycle_type LIKE ?
        OR bp.bicycle_brand LIKE ?
        OR u.full_name LIKE ?
        OR u.email LIKE ?
    )';
    $keyword = '%' . $search . '%';
    $params = array($keyword, $keyword, $keyword, $keyword, $keyword, $keyword);
}
if ($statusFilter !== '') {
    $conditions[] = 'p.status = ?';
    $params[] = $statusFilter;
}
$whereSql = !empty($conditions) ? ' WHERE ' . implode(' AND ', $conditions) : '';
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM projects p
    LEFT JOIN users u ON p.user_id = u.user_id
    LEFT JOIN bicycles b ON p.bicycle_id = b.bicycle_id
    LEFT JOIN builder_plans bp ON p.project_id = bp.project_id
" . $whereSql);
$countStmt->execute($params);
$filteredPlans = (int)$countStmt->fetchColumn();

$sortColumns = array(
    'build' => 'COALESCE(bp.build_name, p.project_name)',
    'bicycle' => 'b.bicycle_name',
    'type' => 'bp.bicycle_type',
    'owner' => 'u.full_name',
    'parts' => 'part_count',
    'parts_cost' => 'parts_total',
    'budget' => 'p.budget_amount',
    'status' => 'p.status',
    'created' => 'p.created_at'
);
$requestedSort = isset($_GET['sort']) && is_string($_GET['sort']) ? $_GET['sort'] : '';
$sortKey = isset($sortColumns[$requestedSort]) ? $requestedSort : 'created';
$direction = isset($_GET['direction']) && is_string($_GET['direction']) && strtolower($_GET['direction']) === 'asc' ? 'ASC' : 'DESC';
$pageSize = 25;
$pageCount = max(1, (int)ceil($filteredPlans / $pageSize));
$page = isset($_GET['page']) && !is_array($_GET['page']) ? max(1, min($pageCount, (int)$_GET['page'])) : 1;
$offset = ($page - 1) * $pageSize;
$tableFilters = array();
if ($search !== '') {
    $tableFilters['search'] = $search;
}
if ($statusFilter !== '') {
    $tableFilters['status'] = $statusFilter;
}
$tableFilters['sort'] = $sortKey;
$tableFilters['direction'] = strtolower($direction);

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
$sql .= $whereSql . ' ORDER BY ' . $sortColumns[$sortKey] . ' ' . $direction . ', p.project_id DESC';
$sql .= ' LIMIT ' . (int)$pageSize . ' OFFSET ' . (int)$offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$buildPlans = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total_plans,
        COALESCE(SUM(budget_amount), 0) AS total_budget,
        (SELECT COALESCE(SUM(price), 0) FROM project_build_parts) AS total_parts_cost
    FROM projects
");
$summary = $stmt->fetch();
$totalPartsCost = (float)$summary['total_parts_cost'];

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-reports-page admin-build-plans-page" data-guide="admin-build-plans-page">
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">SYSTEM RECORDS</span>
            <h1>All Build Plans</h1>
            <p>View build plans and budget information from all registered users.</p>
            <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
        </div>
        <div class="admin-heading-icon">▤</div>
    </div>

    <div class="admin-report-grid" data-guide="admin-build-plans-summary">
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

        <form method="GET" action="<?= h(url('admin/build-plans.php')) ?>" class="admin-bicycle-search admin-table-filters" data-guide="admin-build-plans-filters">
            <input
                type="text"
                name="search"
                value="<?= h($search) ?>"
                placeholder="Search build name, bicycle, or owner..."
            >
            <select name="status" aria-label="Filter by plan status">
                <option value="">All statuses</option>
                <?php foreach ($validStatuses as $status): ?>
                    <option value="<?= h($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= h($status) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Search</button>

            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a href="<?= h(url('admin/build-plans.php')) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive" data-guide="admin-build-plans-table">
            <table class="data-table admin-recent-table">
                <thead>
                    <tr>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Build Plan', 'build', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Bicycle', 'bicycle', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Type', 'type', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Owner', 'owner', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Parts', 'parts', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Parts Cost', 'parts_cost', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Planned Budget', 'budget', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Status', 'status', $sortKey, $direction, $tableFilters) ?></th>
                        <th><?= admin_sort_link('admin/build-plans.php', 'Created', 'created', $sortKey, $direction, $tableFilters) ?></th>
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
                                <td><?= !empty($plan['created_at']) ? h(date('M d, Y', strtotime($plan['created_at']))) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9">
                                <?= $search !== '' ? 'No build plans matched your search.' : 'No build plans have been saved yet.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?= admin_pagination_markup('admin/build-plans.php', $page, $pageSize, $filteredPlans, $tableFilters) ?>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
