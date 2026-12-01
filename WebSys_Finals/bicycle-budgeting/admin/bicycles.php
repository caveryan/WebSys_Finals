<?php
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pageTitle = 'All Bicycles';
$currentPage = 'bicycles.php';

$pdo = require __DIR__ . '/../config/database.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$sql = "
    SELECT
        b.bicycle_id,
        b.user_id,
        b.bicycle_name,
        b.bicycle_type,
        b.brand,
        b.model,
        u.full_name,
        u.email
    FROM bicycles b
    LEFT JOIN users u ON b.user_id = u.user_id
";

$params = array();

if ($search !== '') {
    $sql .= "
        WHERE b.bicycle_name LIKE ?
        OR b.bicycle_type LIKE ?
        OR b.brand LIKE ?
        OR b.model LIKE ?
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

$sql .= " ORDER BY b.bicycle_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bicycles = $stmt->fetchAll();

$stmt = $pdo->query("SELECT COUNT(*) FROM bicycles");
$totalBicycles = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM bicycles");
$ownersCount = (int)$stmt->fetchColumn();

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-reports-page">
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">SYSTEM RECORDS</span>
            <h1>All Bicycles</h1>
        </div>
        <div class="admin-heading-icon">🚲</div>
    </div>

    <div class="admin-report-grid">
        <div class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon bicycles-icon">🚲</span>
            </div>
            <span class="admin-report-label">TOTAL BICYCLES</span>
            <strong class="admin-report-number">
                <?= number_format($totalBicycles) ?>
            </strong>
            <span class="admin-report-description">All registered bicycles</span>
        </div>

        <div class="admin-report-card">
            <div class="admin-report-card-top">
                <span class="admin-report-icon users-icon">♙</span>
            </div>
            <span class="admin-report-label">BICYCLE OWNERS</span>
            <strong class="admin-report-number">
                <?= number_format($ownersCount) ?>
            </strong>
            <span class="admin-report-description">Users with registered bicycles</span>
        </div>
    </div>

    <section class="admin-recent-panel">
        <div class="admin-panel-heading">
            <div>
                <span class="admin-eyebrow">BICYCLE DATABASE</span>
                <h2>Registered Bicycles</h2>
            </div>
        </div>

        <form method="GET" action="<?= h(url('admin/bicycles.php')) ?>" class="admin-bicycle-search">
            <input
                type="text"
                name="search"
                value="<?= h($search) ?>"
                placeholder="Search bicycle, type, brand, model, or owner..."
            >
            <button type="submit">Search</button>

            <?php if ($search !== ''): ?>
                <a href="<?= h(url('admin/bicycles.php')) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive">
            <table class="data-table admin-recent-table">
                <thead>
                    <tr>
                        <th>BICYCLE</th>
                        <th>TYPE</th>
                        <th>BRAND</th>
                        <th>MODEL</th>
                        <th>OWNER</th>
                        <th>EMAIL ADDRESS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($bicycles)): ?>
                        <?php foreach ($bicycles as $bicycle): ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?= h($bicycle['bicycle_name']) ?>
                                    </strong>
                                </td>
                                <td>
                                    <?= h($bicycle['bicycle_type']) ?>
                                </td>
                                <td>
                                    <?= !empty($bicycle['brand']) ? h($bicycle['brand']) : '—' ?>
                                </td>
                                <td>
                                    <?= !empty($bicycle['model']) ? h($bicycle['model']) : '—' ?>
                                </td>
                                <td>
                                    <div class="admin-table-user">
                                        <span class="admin-table-avatar">
                                            <?= !empty($bicycle['full_name']) ? h(strtoupper(substr($bicycle['full_name'], 0, 1))) : '?' ?>
                                        </span>
                                        <strong>
                                            <?= !empty($bicycle['full_name']) ? h($bicycle['full_name']) : 'Unknown User' ?>
                                        </strong>
                                    </div>
                                </td>
                                <td>
                                    <?= !empty($bicycle['email']) ? h($bicycle['email']) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6">
                                <?= $search !== '' ? 'No bicycles matched your search.' : 'No bicycles have been registered yet.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="admin-bicycle-footer">
            Showing <?= number_format(count($bicycles)) ?>
            <?= count($bicycles) === 1 ? 'bicycle' : 'bicycles' ?>
            <?= $search !== '' ? ' matching your search' : ' in the records' ?>.
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>