
<?php
require_once __DIR__ . '/includes/functions.php';
require_login();

$pageTitle = 'Expenses Tracker';
$pdo = require __DIR__ . '/config/database.php';
$userId = current_user_id();
$errors = array();

$categories = array(
    'Bicycle Parts',
    'Tools & Accessories',
    'Maintenance & Repairs',
    'Safety Gear',
    'Shipping & Delivery',
    'Other'
);

$formData = array(
    'project_id' => '0',
    'category' => 'Bicycle Parts',
    'description' => '',
    'amount' => '',
    'expense_date' => date('Y-m-d')
);

$editingId = 0;

if (isset($_GET['edit'])) {
    $requestedId = (int)$_GET['edit'];

    if ($requestedId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM actual_expenses WHERE expense_id = ? AND user_id = ? LIMIT 1');
        $stmt->execute(array($requestedId, $userId));
        $expenseToEdit = $stmt->fetch();

        if ($expenseToEdit) {
            $editingId = (int)$expenseToEdit['expense_id'];
            $formData = array(
                'project_id' => $expenseToEdit['project_id'] === null ? '0' : (string)$expenseToEdit['project_id'],
                'category' => $expenseToEdit['category'],
                'description' => $expenseToEdit['description'],
                'amount' => $expenseToEdit['amount'],
                'expense_date' => $expenseToEdit['expense_date']
            );
        } else {
            set_flash('error', 'Expense record not found.');
            redirect('expenses.php');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $csrfToken = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null;

    if (!verify_csrf_token($csrfToken)) {
        $errors[] = 'Session expired. Refresh and try again.';
    }

    if ($action === 'delete' && !$errors) {
        $expenseId = isset($_POST['expense_id']) ? (int)$_POST['expense_id'] : 0;

        if ($expenseId <= 0) {
            $errors[] = 'Invalid expense record.';
        } else {
            $stmt = $pdo->prepare('DELETE FROM actual_expenses WHERE expense_id = ? AND user_id = ?');
            $stmt->execute(array($expenseId, $userId));

            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Expense record deleted.');
            } else {
                set_flash('error', 'Expense record not found.');
            }

            redirect('expenses.php');
        }
    }

    if ($action === 'add' || $action === 'update') {
        $editingId = isset($_POST['expense_id']) ? (int)$_POST['expense_id'] : 0;

        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $category = isset($_POST['category']) ? trim((string)$_POST['category']) : '';
        $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
        $amountInput = isset($_POST['amount']) ? $_POST['amount'] : null;
        $amount = filter_var($amountInput, FILTER_VALIDATE_FLOAT);
        $expenseDate = isset($_POST['expense_date']) ? (string)$_POST['expense_date'] : '';

        $formData = array(
            'project_id' => (string)$projectId,
            'category' => $category,
            'description' => $description,
            'amount' => $amountInput,
            'expense_date' => $expenseDate
        );

        if ($action === 'update') {
            $stmt = $pdo->prepare('SELECT expense_id FROM actual_expenses WHERE expense_id = ? AND user_id = ?');
            $stmt->execute(array($editingId, $userId));

            if (!$stmt->fetch()) {
                $errors[] = 'Expense record not found.';
            }
        }

        if ($projectId > 0) {
            $stmt = $pdo->prepare('SELECT project_id FROM projects WHERE project_id = ? AND user_id = ?');
            $stmt->execute(array($projectId, $userId));

            if (!$stmt->fetch()) {
                $errors[] = 'Choose one of your bicycle build plans.';
            }
        }

        if (!in_array($category, $categories, true)) {
            $errors[] = 'Choose a valid expense category.';
        }

        if ($description === '' || strlen($description) > 255) {
            $errors[] = 'Enter an expense description with a maximum of 255 characters.';
        }

        if ($amount === false || $amount <= 0) {
            $errors[] = 'Enter an amount greater than zero.';
        }

        $dateObject = DateTime::createFromFormat('!Y-m-d', $expenseDate);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $expenseDate) {
            $errors[] = 'Enter a valid expense date.';
        }

        if (!$errors) {
            if ($action === 'update') {
                $stmt = $pdo->prepare('UPDATE actual_expenses SET project_id = ?, category = ?, description = ?, amount = ?, expense_date = ? WHERE expense_id = ? AND user_id = ?');
                $stmt->execute(array(
                    $projectId > 0 ? $projectId : null,
                    $category,
                    $description,
                    $amount,
                    $expenseDate,
                    $editingId,
                    $userId
                ));

                set_flash('success', 'Expense record updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO actual_expenses (user_id, project_id, category, description, amount, expense_date) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute(array(
                    $userId,
                    $projectId > 0 ? $projectId : null,
                    $category,
                    $description,
                    $amount,
                    $expenseDate
                ));

                set_flash('success', 'Expense recorded successfully.');
            }

            redirect('expenses.php');
        }
    }
}

$stmt = $pdo->prepare('SELECT project_id, project_name, budget_amount FROM projects WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute(array($userId));
$projects = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM actual_expenses WHERE user_id = ?');
$stmt->execute(array($userId));
$totalExpenses = (float)$stmt->fetchColumn();

$monthStart = date('Y-m-01');
$nextMonth = date('Y-m-01', strtotime('+1 month'));

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM actual_expenses WHERE user_id = ? AND expense_date >= ? AND expense_date < ?');
$stmt->execute(array($userId, $monthStart, $nextMonth));
$monthlyExpenses = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM actual_expenses WHERE user_id = ?');
$stmt->execute(array($userId));
$totalRecords = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('
    SELECT e.expense_id, e.project_id, e.category, e.description, e.amount, e.expense_date, p.project_name
    FROM actual_expenses e
    LEFT JOIN projects p ON p.project_id = e.project_id AND p.user_id = e.user_id
    WHERE e.user_id = ?
    ORDER BY e.expense_date DESC, e.expense_id DESC
');
$stmt->execute(array($userId));
$records = $stmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <p class="eyebrow">TRACK YOUR SPENDING</p>
        <h1>Expenses Tracker</h1>
        <p>Record and monitor the actual expenses for your bicycle build plans.</p>
    </div>
    <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
</div>

<section class="dashboard-stats expenses-stats" data-guide="expenses-overview">
    <article class="stat-card">
        <span>Total Expenses</span>
        <h2><?= money($totalExpenses) ?></h2>
        <p>All recorded expenses</p>
    </article>
    <article class="stat-card">
        <span>This Month</span>
        <h2><?= money($monthlyExpenses) ?></h2>
        <p>Expenses recorded this month</p>
    </article>
    <article class="stat-card">
        <span>Expense Records</span>
        <h2><?= number_format($totalRecords) ?></h2>
        <p>Total recorded transactions</p>
    </article>
</section>

<section class="content-card expenses-form-card">
    <div class="expenses-form-heading">
        <div>
            <h2><?= $editingId > 0 ? 'Edit Expense' : 'Record an Expense' ?></h2>
            <p><?= $editingId > 0 ? 'Update the details of this expense.' : 'Enter the details of your actual bicycle-related spending.' ?></p>
        </div>
        <?php if ($editingId > 0): ?>
            <a href="<?= h(url('expenses.php')) ?>" class="expenses-cancel-link">Cancel Editing</a>
        <?php endif; ?>
    </div>

    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endforeach; ?>

    <form method="post" class="form-grid expenses-form">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editingId > 0 ? 'update' : 'add' ?>">

        <?php if ($editingId > 0): ?>
            <input type="hidden" name="expense_id" value="<?= (int)$editingId ?>">
        <?php endif; ?>

        <div class="form-group" data-guide="expenses-project">
            <label for="expenseProject">Bicycle Build</label>
            <select id="expenseProject" name="project_id">
                <option value="0" <?= (int)$formData['project_id'] === 0 ? 'selected' : '' ?>>General Expense / Not Linked to a Build</option>
                <?php foreach ($projects as $project): ?>
                    <option value="<?= (int)$project['project_id'] ?>" <?= (int)$formData['project_id'] === (int)$project['project_id'] ? 'selected' : '' ?>>
                        <?= h($project['project_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" data-guide="expenses-category">
            <label for="expenseCategory">Expense Category</label>
            <select id="expenseCategory" name="category" required>
                <?php foreach ($categories as $categoryOption): ?>
                    <option value="<?= h($categoryOption) ?>" <?= $formData['category'] === $categoryOption ? 'selected' : '' ?>>
                        <?= h($categoryOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group expenses-description-field" data-guide="expenses-description">
            <label for="expenseDescription">Description</label>
            <input id="expenseDescription" type="text" name="description" maxlength="255" placeholder="Example: Replacement bicycle chain" value="<?= h($formData['description']) ?>" required>
        </div>

        <div class="form-group" data-guide="expenses-amount">
            <label for="expenseAmount">Amount Spent (₱)</label>
            <input id="expenseAmount" type="number" name="amount" min="0.01" step="0.01" placeholder="0.00" value="<?= h($formData['amount']) ?>" required>
        </div>

        <div class="form-group" data-guide="expenses-date">
            <label for="expenseDate">Expense Date</label>
            <input id="expenseDate" type="date" name="expense_date" value="<?= h($formData['expense_date']) ?>" required>
        </div>

        <button class="btn expenses-submit" type="submit" data-guide="expenses-save">
            <?= $editingId > 0 ? 'Update Expense' : 'Save Expense' ?>
        </button>
    </form>
</section>

<section class="dashboard-projects expenses-history" data-guide="expenses-history">
    <div class="section-heading">
        <div>
            <h2>Expense History</h2>
            <p>Your recorded actual expenses, starting with the most recent.</p>
        </div>
    </div>

    <?php if (!$records): ?>
        <div class="empty-state">
            No expense records yet. Add your first expense using the form above.
        </div>
    <?php else: ?>
        <div class="expenses-record-list">
            <?php foreach ($records as $record): ?>
                <article class="expenses-record">
                    <div class="expenses-record-main">
                        <div class="expenses-record-category">
                            <?= h($record['category']) ?>
                        </div>
                        <div class="expenses-record-details">
                            <strong><?= h($record['description']) ?></strong>
                            <p><?= h($record['project_name'] ? $record['project_name'] : 'General Expense / Unassigned Build') ?></p>
                            <small><?= h(date('M d, Y', strtotime($record['expense_date']))) ?> · Record #<?= (int)$record['expense_id'] ?></small>
                        </div>
                    </div>

                    <div class="expenses-record-side">
                        <strong class="expenses-record-amount"><?= money($record['amount']) ?></strong>
                        <div class="expenses-record-actions">
                            <a href="<?= h(url('expenses.php?edit=' . (int)$record['expense_id'])) ?>" class="expenses-edit-button">Edit</a>
                            <form method="post" onsubmit="return confirm('Are you sure you want to delete this expense record?');">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="expense_id" value="<?= (int)$record['expense_id'] ?>">
                                <button type="submit" class="expenses-delete-button">Delete</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="user-guide-backdrop" id="userGuideBackdrop" hidden></div>
<div class="user-guide-panel" id="userGuidePanel" role="dialog" aria-modal="true" aria-labelledby="userGuideTitle" hidden>
    <div class="user-guide-panel-top">
        <div>
            <p class="user-guide-label" id="userGuideCount">HOW TO USE</p>
            <h3 id="userGuideTitle">Expenses Guide</h3>
        </div>
        <button type="button" class="user-guide-close" id="userGuideClose" aria-label="Close guide">×</button>
    </div>
    <p id="userGuideText"></p>
    <div class="user-guide-progress">
        <div class="user-guide-progress-fill" id="userGuideProgress"></div>
    </div>
    <div class="user-guide-panel-actions">
        <span class="user-guide-counter" id="userGuideCounter"></span>
        <div class="user-guide-buttons">
            <button type="button" class="user-guide-button" id="userGuidePrevious">Previous</button>
            <button type="button" class="user-guide-button primary" id="userGuideNext">Next</button>
        </div>
    </div>
</div>

<script src="<?= h(url('assets/js/user-guide.js')) ?>?v=<?= APP_VERSION ?>"></script>

<?php require __DIR__ . '/includes/footer.php'; ?>
