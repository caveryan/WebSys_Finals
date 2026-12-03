
<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/helpers.php';
require_admin();

$pdo = require __DIR__ . '/../config/database.php';

$pageTitle = 'User Management';
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if (!verify_csrf_token($token)) {
        $errors[] = 'Invalid security token. Please refresh the page.';
    } else {
        $action = isset($_POST['action']) ? $_POST['action'] : '';
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

        if ($action === 'disable' || $action === 'enable' || $action === 'delete') {
            if ($userId <= 0) {
                $errors[] = 'Invalid user account.';
            } elseif ($userId === current_user_id()) {
                $errors[] = 'You cannot disable or delete your own administrator account.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("SELECT user_id, role, is_active FROM users WHERE user_id = ? FOR UPDATE");
                    $stmt->execute(array($userId));
                    $target = $stmt->fetch();

                    if (!$target) {
                        $pdo->rollBack();
                        $errors[] = 'User account not found.';
                    } elseif ($action === 'disable' && (int)$target['is_active'] === 0) {
                        $pdo->rollBack();
                        $errors[] = 'This account is already disabled.';
                    } elseif ($action === 'enable' && (int)$target['is_active'] === 1) {
                        $pdo->rollBack();
                        $errors[] = 'This account is already active.';
                    } else {
                        $stmt = $pdo->query("
                            SELECT COUNT(*)
                            FROM users
                            WHERE role = 'admin' AND is_active = 1
                        ");
                        $activeAdmins = (int)$stmt->fetchColumn();

                        if (
                            ($action === 'disable' || $action === 'delete') &&
                            $target['role'] === 'admin' &&
                            $activeAdmins <= 1
                        ) {
                            $pdo->rollBack();
                            $errors[] = 'You cannot disable or delete the last active administrator.';
                        } else {
                            if ($action === 'disable') {
                                $stmt = $pdo->prepare("UPDATE users SET is_active = 0 WHERE user_id = ?");
                                $stmt->execute(array($userId));
                                $successMessage = 'User account disabled successfully.';
                            } elseif ($action === 'enable') {
                                $stmt = $pdo->prepare("UPDATE users SET is_active = 1 WHERE user_id = ?");
                                $stmt->execute(array($userId));
                                $successMessage = 'User account enabled successfully.';
                            } else {
                                $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                                $stmt->execute(array($userId));
                                $successMessage = 'User account deleted successfully.';
                            }

                            $pdo->commit();

                            set_flash('success', $successMessage);
                            redirect('admin/users.php');
                        }
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    if ($action === 'delete') {
                        $errors[] = 'Unable to delete this account. It may be connected to existing records.';
                    } else {
                        $errors[] = 'Unable to update the account status.';
                    }
                }
            }
        }
    }
}

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$roleFilter = isset($_GET['role']) && is_string($_GET['role']) && in_array($_GET['role'], array('admin', 'user'), true) ? $_GET['role'] : '';
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], array('active', 'disabled'), true) ? $_GET['status'] : '';

$conditions = array();
$params = array();

if ($search !== '') {
    $conditions[] = '(full_name LIKE ? OR email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)';
    $term = '%' . $search . '%';
    $params = array_merge($params, array($term, $term, $term, $term));
}
if ($roleFilter !== '') {
    $conditions[] = 'role = ?';
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $conditions[] = 'is_active = ?';
    $params[] = $statusFilter === 'active' ? 1 : 0;
}

$whereSql = !empty($conditions) ? ' WHERE ' . implode(' AND ', $conditions) : '';
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $whereSql);
$countStmt->execute($params);
$filteredUsers = (int)$countStmt->fetchColumn();

$sortColumns = array(
    'name' => 'full_name',
    'email' => 'email',
    'role' => 'role',
    'status' => 'is_active',
    'joined' => 'created_at'
);
$requestedSort = isset($_GET['sort']) && is_string($_GET['sort']) ? $_GET['sort'] : '';
$sortKey = isset($sortColumns[$requestedSort]) ? $requestedSort : 'joined';
$direction = isset($_GET['direction']) && is_string($_GET['direction']) && strtolower($_GET['direction']) === 'asc' ? 'ASC' : 'DESC';
$pageSize = 25;
$pageCount = max(1, (int)ceil($filteredUsers / $pageSize));
$page = isset($_GET['page']) && !is_array($_GET['page']) ? max(1, min($pageCount, (int)$_GET['page'])) : 1;
$offset = ($page - 1) * $pageSize;
$tableFilters = array();
if ($search !== '') {
    $tableFilters['search'] = $search;
}
if ($roleFilter !== '') {
    $tableFilters['role'] = $roleFilter;
}
if ($statusFilter !== '') {
    $tableFilters['status'] = $statusFilter;
}
$tableFilters['sort'] = $sortKey;
$tableFilters['direction'] = strtolower($direction);

$sql = "
    SELECT user_id, first_name, last_name, full_name, email,
           role, is_active, created_at
    FROM users
";
$sql .= $whereSql . ' ORDER BY ' . $sortColumns[$sortKey] . ' ' . $direction . ', user_id DESC';
$sql .= ' LIMIT ' . (int)$pageSize . ' OFFSET ' . (int)$offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT COUNT(*) AS total_users,
        COALESCE(SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END), 0) AS total_admins,
        COALESCE(SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END), 0) AS total_regular_users,
        COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_users,
        COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS disabled_users
    FROM users
");
$userStats = $stmt->fetch();
$totalUsers = (int)$userStats['total_users'];
$totalAdmins = (int)$userStats['total_admins'];
$totalRegularUsers = (int)$userStats['total_regular_users'];
$activeUsers = (int)$userStats['active_users'];
$disabledUsers = (int)$userStats['disabled_users'];

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div data-guide="admin-users-page">
        <h1>User Management</h1>
        <p>Manage registered accounts and control user access.</p>
        <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="alert error"><?= h($error) ?></div>
<?php endforeach; ?>

<div class="dashboard-stats" data-guide="admin-users-summary">
    <div class="stat-card">
        <span>Total Users</span>
        <strong><?= number_format($totalUsers) ?></strong>
    </div>
    <div class="stat-card">
        <span>Administrators</span>
        <strong><?= number_format($totalAdmins) ?></strong>
    </div>
    <div class="stat-card">
        <span>Regular Users</span>
        <strong><?= number_format($totalRegularUsers) ?></strong>
    </div>
    <div class="stat-card">
        <span>Active Accounts</span>
        <strong><?= number_format($activeUsers) ?></strong>
    </div>
    <div class="stat-card">
        <span>Disabled Accounts</span>
        <strong><?= number_format($disabledUsers) ?></strong>
    </div>
</div>

<section class="panel">
    <div class="panel-header">
        <h2>Registered Accounts</h2>
    </div>

    <form method="get" class="search-form admin-table-filters" data-guide="admin-users-filters">
        <input type="search" name="search" value="<?= h($search) ?>" placeholder="Search name or email">
        <select name="role" aria-label="Filter by account type">
            <option value="">All account types</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Administrators</option>
            <option value="user" <?= $roleFilter === 'user' ? 'selected' : '' ?>>Regular users</option>
        </select>
        <select name="status" aria-label="Filter by account status">
            <option value="">All statuses</option>
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="disabled" <?= $statusFilter === 'disabled' ? 'selected' : '' ?>>Disabled</option>
        </select>
        <button type="submit" class="btn btn-primary">Search</button>

        <?php if ($search !== '' || $roleFilter !== '' || $statusFilter !== ''): ?>
            <a href="<?= h(url('admin/users.php')) ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive" data-guide="admin-users-table">
        <table class="data-table">
            <thead>
                <tr>
                    <th><?= admin_sort_link('admin/users.php', 'Account', 'name', $sortKey, $direction, $tableFilters) ?></th>
                    <th><?= admin_sort_link('admin/users.php', 'Email', 'email', $sortKey, $direction, $tableFilters) ?></th>
                    <th><?= admin_sort_link('admin/users.php', 'Role', 'role', $sortKey, $direction, $tableFilters) ?></th>
                    <th><?= admin_sort_link('admin/users.php', 'Account Status', 'status', $sortKey, $direction, $tableFilters) ?></th>
                    <th><?= admin_sort_link('admin/users.php', 'Joined', 'joined', $sortKey, $direction, $tableFilters) ?></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6">No accounts found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php
                        $isCurrentUser = (int)$user['user_id'] === current_user_id();
                        $isActive = (int)$user['is_active'] === 1;
                        ?>
                        <tr>
                            <td>
                                <strong><?= h($user['full_name']) ?></strong>
                                <small>#<?= (int)$user['user_id'] ?></small>
                            </td>

                            <td><?= h($user['email']) ?></td>

                            <td>
                                <span class="status-badge <?= $user['role'] === 'admin' ? 'is-admin' : 'is-user' ?>">
                                    <?= h(ucfirst($user['role'])) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($isActive): ?>
                                    <span class="status-badge is-active">Active</span>
                                <?php else: ?>
                                    <span class="status-badge is-disabled">Disabled</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= !empty($user['created_at']) ? h(date('M d, Y', strtotime($user['created_at']))) : '—' ?>
                            </td>

                            <td>
                                <?php if ($isCurrentUser): ?>
                                    <span>Current Account</span>
                                <?php else: ?>
                                    <div class="user-actions">

                                        <?php if ($isActive): ?>
                                            <form method="post" onsubmit="return confirm('Are you sure you want to disable this account? The user will no longer be able to access the system.');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="disable">
                                                <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">

                                                <button type="submit" class="btn btn-secondary">
                                                    Disable
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" onsubmit="return confirm('Do you want to enable this account again?');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="enable">
                                                <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">

                                                <button type="submit" class="btn btn-primary">
                                                    Enable
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <form method="post" onsubmit="return confirm('Are you sure you want to permanently delete this account? This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">

                                            <button type="submit" class="btn btn-danger">
                                                Delete
                                            </button>
                                        </form>

                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?= admin_pagination_markup('admin/users.php', $page, $pageSize, $filteredUsers, $tableFilters) ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
